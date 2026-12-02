<?php

namespace OneWeb\Engine;

class Payment {
    /**
     * Initiate a payment session for an order row and return ['ok' => bool, 'checkout_url' => string, 'tx' => string, 'error' => ?string].
     */
    public static function initiate(string $table, int|string $recordId, float $amount, string $currency, string $gateway, string $redirectAfter, array $customer = []): array {
        $appCfg = Database::loadConfigFromOneFile();
        $payCfg = $appCfg['payment'] ?? [];
        $gateway = strtolower(trim($gateway ?: ($payCfg['gateway'] ?? 'sandbox')));
        $currency = strtoupper(trim($currency ?: ($payCfg['currency'] ?? 'USD')));
        $txId = 'OW-' . strtoupper(bin2hex(random_bytes(5)));

        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
        $baseUrl = rtrim((string)($payCfg['base_url'] ?? ($scheme . '://' . $host)), '/');

        // Store initial transaction details on the order record
        Database::update($table, [
            'transaction_id'  => $txId,
            'payment_gateway' => $gateway,
            'payment_status'  => 'pending',
            'currency'        => $currency,
        ], 'id = ' . (int)$recordId);

        if ($gateway === 'stripe') {
            $secret = (string)($payCfg['stripe_secret'] ?? '');
            if ($secret === '') {
                return ['ok' => false, 'checkout_url' => '', 'tx' => $txId, 'error' => 'Stripe secret key is missing in config.one (@payment).'];
            }
            $successUrl = $baseUrl . '/_oneweb/pay/callback?' . http_build_query([
                'gateway'  => 'stripe',
                'table'    => $table,
                'id'       => $recordId,
                'tx'       => $txId,
                'status'   => 'paid',
                'redirect' => $redirectAfter,
                'sig'      => self::signCallback($table, (string)$recordId, $txId, $redirectAfter),
            ]);
            $cancelUrl = $baseUrl . $redirectAfter;
            $postFields = http_build_query([
                'mode'                                        => 'payment',
                'success_url'                                 => $successUrl,
                'cancel_url'                                  => $cancelUrl,
                'line_items[0][price_data][currency]'         => strtolower($currency),
                'line_items[0][price_data][product_data][name]' => ($customer['item'] ?? 'Order #' . $recordId),
                'line_items[0][price_data][unit_amount]'      => (int)round($amount * 100),
                'line_items[0][quantity]'                     => 1,
                'client_reference_id'                         => $txId,
            ]);
            $res = HttpClient::request('POST', 'https://api.stripe.com/v1/checkout/sessions', [
                'Authorization' => 'Bearer ' . $secret,
                'Content-Type'  => 'application/x-www-form-urlencoded',
            ], $postFields);

            $url = $res['json']['url'] ?? null;
            if (!empty($res['ok']) && $url) {
                return ['ok' => true, 'checkout_url' => $url, 'tx' => $txId, 'error' => null];
            }
            return ['ok' => false, 'checkout_url' => '', 'tx' => $txId, 'error' => $res['json']['error']['message'] ?? 'Stripe checkout creation failed.'];
        }

        if ($gateway === 'sslcommerz') {
            $storeId = (string)($payCfg['sslcommerz_store_id'] ?? '');
            $storePass = (string)($payCfg['sslcommerz_store_passwd'] ?? '');
            $isSandbox = !empty($payCfg['sandbox']);
            if ($storeId === '' || $storePass === '') {
                return ['ok' => false, 'checkout_url' => '', 'tx' => $txId, 'error' => 'SSLCommerz store credentials are missing in config.one (@payment).'];
            }
            $endpoint = $isSandbox
                ? 'https://sandbox.sslcommerz.com/gwprocess/v4/api.php'
                : 'https://securepay.sslcommerz.com/gwprocess/v4/api.php';

            $cbBase = $baseUrl . '/_oneweb/pay/callback?' . http_build_query([
                'gateway'  => 'sslcommerz',
                'table'    => $table,
                'id'       => $recordId,
                'tx'       => $txId,
                'redirect' => $redirectAfter,
                'sig'      => self::signCallback($table, (string)$recordId, $txId, $redirectAfter),
            ]);

            $postFields = http_build_query([
                'store_id'         => $storeId,
                'store_passwd'     => $storePass,
                'total_amount'     => number_format($amount, 2, '.', ''),
                'currency'         => $currency,
                'tran_id'          => $txId,
                'success_url'      => $cbBase . '&status=paid',
                'fail_url'         => $cbBase . '&status=failed',
                'cancel_url'       => $cbBase . '&status=cancelled',
                'cus_name'         => $customer['name'] ?? 'Customer',
                'cus_email'        => $customer['email'] ?? 'customer@example.com',
                'cus_phone'        => $customer['phone'] ?? '01700000000',
                'product_name'     => $customer['item'] ?? 'Order #' . $recordId,
                'product_category' => 'General',
                'product_profile'  => 'general',
                'shipping_method'  => 'NO',
            ]);

            $res = HttpClient::request('POST', $endpoint, [
                'Content-Type' => 'application/x-www-form-urlencoded',
            ], $postFields);

            $url = $res['json']['GatewayPageURL'] ?? null;
            if (!empty($res['ok']) && $url) {
                return ['ok' => true, 'checkout_url' => $url, 'tx' => $txId, 'error' => null];
            }
            return ['ok' => false, 'checkout_url' => '', 'tx' => $txId, 'error' => $res['json']['failedreason'] ?? 'SSLCommerz initialization failed.'];
        }

        // Built-in OneWeb Sandbox Checkout (for zero-config local testing & demos)
        $sig = self::signCallback($table, (string)$recordId, $txId, $redirectAfter);
        $sandboxUrl = '/_oneweb/pay?' . http_build_query([
            'table'    => $table,
            'id'       => $recordId,
            'tx'       => $txId,
            'amount'   => number_format($amount, 2, '.', ''),
            'currency' => $currency,
            'redirect' => $redirectAfter,
            'sig'      => $sig,
        ]);

        return ['ok' => true, 'checkout_url' => $sandboxUrl, 'tx' => $txId, 'error' => null];
    }

    public static function verifyAndCompleteCallback(array $query): array {
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($query['table'] ?? ''));
        $id = (int)($query['id'] ?? 0);
        $tx = (string)($query['tx'] ?? '');
        $redirect = (string)($query['redirect'] ?? '/');
        $status = strtolower((string)($query['status'] ?? 'paid'));
        $sig = (string)($query['sig'] ?? '');

        if (!in_array($status, ['paid', 'failed', 'cancelled'], true)) {
            $status = 'failed';
        }

        if ($table === '' || $id <= 0 || !hash_equals(self::signCallback($table, (string)$id, $tx, $redirect), $sig)) {
            return ['ok' => false, 'status' => 'invalid', 'redirect' => '/'];
        }

        Database::update($table, [
            'payment_status' => $status,
            'paid_at'        => $status === 'paid' ? date('Y-m-d H:i:s') : null,
        ], 'id = ' . $id);

        return ['ok' => true, 'status' => $status, 'tx' => $tx, 'redirect' => $redirect];
    }

    public static function signCallback(string $table, string $id, string $tx, string $redirect): string {
        $secret = self::getCallbackSecret();
        return hash_hmac('sha256', $table . '|' . $id . '|' . $tx . '|' . $redirect, $secret);
    }

    private static function getCallbackSecret(): string {
        $keyFile = OneWeb::getRootDir() . '/oneweb/storage/.paykey';
        if (file_exists($keyFile)) {
            $key = trim((string)file_get_contents($keyFile));
            if ($key !== '') return $key;
        }
        $dir = dirname($keyFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        $newKey = bin2hex(random_bytes(32));
        @file_put_contents($keyFile, $newKey, LOCK_EX);
        return $newKey;
    }
}
