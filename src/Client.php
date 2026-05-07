<?php

namespace MonCashConnect;

use MonCashConnect\Exception\MonCashException;

class Client
{
    private const BASE_URL   = 'https://api.moncashconnect.com/v1';
    private const SDK_VERSION = '1.0.0';

    private string $secretKey;
    private int    $timeout;

    public function __construct(string $secretKey, int $timeout = 20)
    {
        if (strpos($secretKey, 'sk_proj_') !== 0) {
            throw new MonCashException('Secret key must start with "sk_proj_"');
        }
        $this->secretKey = $secretKey;
        $this->timeout   = $timeout;
    }

    /**
     * Create a payment and get the MonCash redirect URL.
     *
     * @param  int    $amount      Amount in HTG (integer, 1–1 000 000).
     * @param  string $referenceId Unique reference [a-zA-Z0-9-_], max 100 chars.
     * @param  array  $options     Optional: return_url, customer_name, customer_email.
     * @return array               ['paymentUrl' => string, 'reference' => string, 'expiresAt' => string]
     * @throws MonCashException
     */
    public function createPayment(int $amount, string $referenceId, array $options = []): array
    {
        $payload = array_filter([
            'amount'        => $amount,
            'referenceId'   => $referenceId,
            'returnUrl'     => $options['return_url']      ?? null,
            'customerName'  => $options['customer_name']   ?? null,
            'customerEmail' => $options['customer_email']  ?? null,
        ], fn($v) => $v !== null);

        return $this->request('POST', '/pay-create', $payload);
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

    private function request(string $method, string $path, ?array $body = null): array
    {
        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL            => self::BASE_URL . $path,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->secretKey,
                'User-Agent: MonCashConnect-PHP-SDK/' . self::SDK_VERSION,
            ],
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
            $message = $data['error'] ?? 'API error';
            throw new MonCashException($message, $httpCode, $data);
        }

        return $data;
    }
}
