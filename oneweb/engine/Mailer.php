<?php

namespace OneWeb\Engine;

class Mailer {
    private static array $testInbox = [];
    private static ?string $forcedDriver = null;

    public static function setTestMode(bool $enabled = true): void {
        self::$forcedDriver = $enabled ? 'array' : null;
        if ($enabled) {
            self::$testInbox = [];
        }
    }

    public static function getSentEmails(): array {
        return self::$testInbox;
    }

    public static function send(string $to, string $subject, string $htmlBody, array $overrideConfig = []): bool {
        $to = trim($to);
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $appCfg = Database::loadConfigFromOneFile();
        $cfg = array_merge($appCfg['mail'] ?? [], $overrideConfig);
        $driver = strtolower((string)(self::$forcedDriver ?? ($cfg['driver'] ?? 'log')));
        $fromEmail = (string)($cfg['from_email'] ?? $cfg['from'] ?? 'noreply@oneweb.local');
        $fromName = (string)($cfg['from_name'] ?? ($appCfg['name'] ?? 'OneWeb'));

        if ($driver === 'array') {
            self::$testInbox[] = [
                'to'        => $to,
                'from'      => $fromEmail,
                'from_name' => $fromName,
                'subject'   => $subject,
                'body'      => $htmlBody,
                'sent_at'   => date('c'),
            ];
            return true;
        }

        if ($driver === 'smtp') {
            return self::sendViaSmtp($to, $fromEmail, $fromName, $subject, $htmlBody, $cfg);
        }

        if ($driver === 'mail') {
            $headers = "MIME-Version: 1.0\r\n"
                     . "Content-Type: text/html; charset=UTF-8\r\n"
                     . "From: {$fromName} <{$fromEmail}>\r\n";
            return @mail($to, $subject, $htmlBody, $headers);
        }

        // Default 'log' driver for effortless local development
        $logDir = OneWeb::getRootDir() . '/oneweb/storage';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0777, true);
        }
        $logEntry = str_repeat('=', 60) . "\n"
                  . "Date: " . date('c') . "\n"
                  . "From: {$fromName} <{$fromEmail}>\n"
                  . "To: {$to}\n"
                  . "Subject: {$subject}\n"
                  . str_repeat('-', 60) . "\n"
                  . $htmlBody . "\n\n";
        return @file_put_contents($logDir . '/mail.log', $logEntry, FILE_APPEND | LOCK_EX) !== false;
    }

    private static function sendViaSmtp(string $to, string $fromEmail, string $fromName, string $subject, string $htmlBody, array $cfg): bool {
        $host = (string)($cfg['host'] ?? '127.0.0.1');
        $port = (int)($cfg['port'] ?? 587);
        $user = (string)($cfg['username'] ?? '');
        $pass = (string)($cfg['password'] ?? '');
        $enc = strtolower((string)($cfg['encryption'] ?? 'tls'));

        $transport = ($enc === 'ssl') ? "ssl://{$host}:{$port}" : "tcp://{$host}:{$port}";
        $socket = @stream_socket_client($transport, $errno, $errstr, 10);
        if (!$socket) {
            return false;
        }

        $read = fn() => fgets($socket, 512) ?: '';
        $cmd = function(string $line) use ($socket, $read): string {
            fwrite($socket, $line . "\r\n");
            $resp = '';
            while (($chunk = $read()) !== '') {
                $resp .= $chunk;
                if (isset($chunk[3]) && $chunk[3] === ' ') break;
            }
            return $resp;
        };

        $read(); // banner
        $cmd("EHLO localhost");

        if ($enc === 'tls') {
            $resp = $cmd("STARTTLS");
            if (str_starts_with($resp, '220')) {
                @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                $cmd("EHLO localhost");
            }
        }

        if ($user !== '') {
            $cmd("AUTH LOGIN");
            $cmd(base64_encode($user));
            $authResp = $cmd(base64_encode($pass));
            if (!str_starts_with($authResp, '235')) {
                fclose($socket);
                return false;
            }
        }

        $cmd("MAIL FROM:<{$fromEmail}>");
        $rcpt = $cmd("RCPT TO:<{$to}>");
        if (!str_starts_with($rcpt, '250') && !str_starts_with($rcpt, '251')) {
            fclose($socket);
            return false;
        }

        $cmd("DATA");
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $message = "From: {$fromName} <{$fromEmail}>\r\n"
                 . "To: <{$to}>\r\n"
                 . "Subject: {$encodedSubject}\r\n"
                 . "MIME-Version: 1.0\r\n"
                 . "Content-Type: text/html; charset=UTF-8\r\n\r\n"
                 . str_replace("\n.", "\n..", $htmlBody) . "\r\n.";
        $dataResp = $cmd($message);
        $cmd("QUIT");
        fclose($socket);

        return str_starts_with($dataResp, '250');
    }
}
