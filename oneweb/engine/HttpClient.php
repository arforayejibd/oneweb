<?php

namespace OneWeb\Engine;

class HttpClient {
    private static array $fakes = [];

    public static function fake(string $urlPattern, mixed $responseBody, int $status = 200): void {
        self::$fakes[$urlPattern] = ['body' => $responseBody, 'status' => $status];
    }

    public static function clearFakes(): void {
        self::$fakes = [];
    }

    public static function request(string $method, string $url, array $headers = [], mixed $body = null, int $timeout = 10): array {
        $method = strtoupper(trim($method));

        // Return mocked response in test environments if registered
        foreach (self::$fakes as $pattern => $fake) {
            if ($pattern === '*' || $url === $pattern || str_starts_with($url, $pattern)) {
                $rawBody = is_array($fake['body']) ? json_encode($fake['body']) : (string)$fake['body'];
                $decoded = is_array($fake['body']) ? $fake['body'] : json_decode($rawBody, true);
                return [
                    'ok'     => $fake['status'] >= 200 && $fake['status'] < 300,
                    'status' => $fake['status'],
                    'body'   => $rawBody,
                    'json'   => $decoded,
                ];
            }
        }

        if (!preg_match('/^https?:\/\//i', $url)) {
            return ['ok' => false, 'status' => 0, 'body' => 'Invalid URL scheme', 'json' => null];
        }

        $payload = is_array($body) ? json_encode($body) : ($body !== null ? (string)$body : null);
        $headerLines = [];
        foreach ($headers as $k => $v) {
            $headerLines[] = is_int($k) ? $v : "{$k}: {$v}";
        }

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST  => $method,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_HTTPHEADER     => $headerLines,
            ]);
            if ($payload !== null && in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            }
            $resBody = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $raw = is_string($resBody) ? $resBody : '';
            return [
                'ok'     => $status >= 200 && $status < 300,
                'status' => $status,
                'body'   => $raw,
                'json'   => json_decode($raw, true),
            ];
        }

        $opts = [
            'http' => [
                'method'        => $method,
                'timeout'       => $timeout,
                'ignore_errors' => true,
                'header'        => implode("\r\n", $headerLines),
            ]
        ];
        if ($payload !== null && in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            $opts['http']['content'] = $payload;
        }

        $ctx = stream_context_create($opts);
        $raw = @file_get_contents($url, false, $ctx);
        $status = 0;
        if (isset($http_response_header[0]) && preg_match('/HTTP\/\S+\s+(\d+)/', $http_response_header[0], $hm)) {
            $status = (int)$hm[1];
        }

        $rawStr = is_string($raw) ? $raw : '';
        return [
            'ok'     => $status >= 200 && $status < 300,
            'status' => $status,
            'body'   => $rawStr,
            'json'   => json_decode($rawStr, true),
        ];
    }
}
