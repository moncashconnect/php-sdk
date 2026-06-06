<?php

namespace MonCashConnect;

use MonCashConnect\Exception\MonCashException;

class Client
{
    private const DEFAULT_BASE_URL = 'https://hvlmeoqyxaguzcujpmit.supabase.co/functions/v1';
    private const SDK_VERSION       = '1.1.0';

    private string $secretKey;
    private string $baseUrl;
    private int    $timeout;
    private bool   $sandbox;

    /**
     * @param string $secretKey Project secret key (live `sk_proj_…` or sandbox `sk_test_proj_…`).
     * @param array  $options   Optional: base_url (string), timeout (int, seconds).
     *
     * @throws MonCashException
     */
    public function __construct(string $secretKey, array $options = [])
    {
        $this->sandbox = strpos($secretKey, 'sk_test_proj_') === 0;

        if (!$this->sandbox && strpos($secretKey, 'sk_proj_') !== 0) {
            throw new MonCashException('Secret key must start with "sk_proj_" or "sk_test_proj_"');
        }

        $this->secretKey = $secretKey;
        $this->baseUrl   = rtrim($options['base_url'] ?? self::DEFAULT_BASE_URL, '/');
        $this->timeout   = $options['timeout'] ?? 20;
    }

    /**
     * Whether this client is using a sandbox (test) key.
     */
    public function isSandbox(): bool
    {
        return $this->sandbox;
    }

    /**
     * Create a payment and get the MonCash redirect URL.
     *
     * @param  int         $amount         Amount in HTG (integer, 1–1 000 000).
     * @param  string      $referenceId    Unique reference [a-zA-Z0-9-_], max 100 chars.
     * @param  array       $options        Optional: return_url, customer_name, customer_email.
     * @param  string|null $idempotencyKey Optional Idempotency-Key for safe retries.
     * @return array                       ['paymentUrl' => string, 'reference' => string, 'expiresAt' => string]
     * @throws MonCashException
     */
    public function createPayment(int $amount, string $referenceId, array $options = [], ?string $idempotencyKey = null): array
    {
        $payload = array_filter([
            'amount'        => $amount,
            'referenceId'   => $referenceId,
            'returnUrl'     => $options['return_url']      ?? null,
            'customerName'  => $options['customer_name']   ?? null,
            'customerEmail' => $options['customer_email']  ?? null,
        ], fn($v) => $v !== null);

        $headers = [];
        if ($idempotencyKey !== null) {
            $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
        }

        return $this->request('POST', '/pay-create', $payload, $headers);
    }

    /**
     * Get the status of a payment by your referenceId.
     *
     * @throws MonCashException
     */
    public function getPaymentStatus(string $referenceId): array
    {
        return $this->request('GET', '/pay-status?referenceId=' . rawurlencode($referenceId));
    }

    /**
     * Get your account balance and daily withdrawal cap.
     *
     * @throws MonCashException
     */
    public function getBalance(): array
    {
        return $this->request('GET', '/pay-balance');
    }

    /**
     * @param array $extraHeaders Additional request headers (e.g. ['Idempotency-Key: …']).
     */
    private function request(string $method, string $path, ?array $body = null, array $extraHeaders = []): array
    {
        $ch = curl_init();

        $headers = array_merge([
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->secretKey,
            'User-Agent: MonCashConnect-PHP-SDK/' . self::SDK_VERSION,
        ], $extraHeaders);

        curl_setopt_array($ch, [
            CURLOPT_URL            => $this->baseUrl . $path,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }

        $raw      = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new MonCashException('cURL error: ' . $curlErr);
        }

        $data = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new MonCashException('Invalid JSON response from API.', $httpCode);
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            $message   = $data['error'] ?? 'API error';
            $errorCode = $data['code'] ?? null;
            throw new MonCashException($message, $httpCode, $data, null, $errorCode);
        }

        return $data;
    }
}
