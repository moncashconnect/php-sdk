<?php

namespace MonCashConnect;

use MonCashConnect\Exception\MonCashException;

class Webhook
{
    /**
     * Verify that a webhook came from MonCashConnect.
     *
     * @param  string $rawBody   Raw request body — read BEFORE any json_decode().
     * @param  string $signature Value of the X-MCC-Signature header (sha256=<hex>).
     * @param  string $timestamp Value of the X-MCC-Timestamp header (Unix seconds).
     * @param  string $secret    Your project's webhook secret (whsec_…).
     */
    public static function verify(
        string $rawBody,
        string $signature,
        string $timestamp,
        string $secret
    ): bool {
        if ($rawBody === '' || $signature === '' || $timestamp === '' || $secret === '') {
            return false;
        }

        // Reject webhooks older than 5 minutes
        if (abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $secret);
        return hash_equals($expected, $signature);
    }

    /**
     * Verify and decode a webhook event.
     *
     * Read X-MCC-Signature and X-MCC-Timestamp from the request headers.
     *
     * @return array  ['event' => string, 'reference' => string, 'amount' => int, ...]
     * @throws MonCashException  If signature verification fails or JSON is invalid.
     */
    public static function constructEvent(
        string $rawBody,
        string $signature,
        string $timestamp,
        string $secret
    ): array {
        if (!self::verify($rawBody, $signature, $timestamp, $secret)) {
            throw new MonCashException('Webhook signature verification failed.', 401);
        }

        $event = json_decode($rawBody, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($event)) {
            throw new MonCashException('Invalid webhook payload.', 400);
        }

        return $event;
    }
}
