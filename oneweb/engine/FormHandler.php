<?php

namespace OneWeb\Engine;

class FormHandler {
    private const MAX_UPLOAD_BYTES = 5242880; // 5 MB

    public static function handlePostRequest(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return;
        }
        self::processPost($_POST, $_FILES, false);
    }

    /**
     * Process a OneWeb form POST payload. Returns result array when $returnResult is true (for tests),
     * or sends HTTP response / redirect and exits during normal web requests.
     */
    public static function processPost(array $post, array $files = [], bool $returnResult = false): ?array {
        $action      = $post['_oneweb_action'] ?? null;
        $table       = $post['_oneweb_table'] ?? '';
        $where       = $post['_oneweb_where'] ?? '';
        $fields      = $post['_oneweb_fields'] ?? '';
        $owner       = $post['_oneweb_owner'] ?? '';
        $allow       = $post['_oneweb_allow'] ?? '';
        $mailTo      = $post['_oneweb_mail_to'] ?? '';
        $mailSubject = $post['_oneweb_mail_subject'] ?? '';
        $gateway     = $post['_oneweb_gateway'] ?? '';
        $amountAttr  = $post['_oneweb_amount'] ?? '';
        $currency    = $post['_oneweb_currency'] ?? '';
        $validate       = $post['_oneweb_validate'] ?? '';
        $successMsgAttr = $post['_oneweb_success_message'] ?? '';
        $ajaxFlag       = !empty($post['_oneweb_ajax']) ? '1' : '';
        $signature      = $post['_oneweb_signature'] ?? null;
        $redirect       = $post['_oneweb_redirect'] ?? '/';

        if (!$action) {
            return null;
        }
        $actionLower = strtolower($action);
        if (!$table && in_array($actionLower, ['login', 'register'], true)) {
            $table = 'users';
        }
        if ($actionLower !== 'logout' && !$table) {
            return null;
        }

        // Security validation: check cryptographic signature covering all form directives, validation & constraints
        $sigExtra = self::buildSignatureExtra(
            $owner, $allow, $mailTo, $mailSubject, $gateway, $amountAttr, $currency,
            (string)$validate, (string)$successMsgAttr, $ajaxFlag
        );
        $expectedSignature = self::generateSignature($action, $table, $where, $fields, $redirect, $sigExtra);
        if (!$signature || !hash_equals($expectedSignature, $signature)) {
            return self::respondForbidden("Form request signature validation failed. Parameter tampering or CSRF detected.", $returnResult);
        }

        $redirect = self::sanitizeRedirect($redirect);

        // Extract user payload (exclude internal _oneweb_* control fields)
        $rawData = [];
        foreach ($post as $key => $value) {
            if (strpos($key, '_oneweb_') !== 0) {
                $rawData[$key] = is_string($value) ? trim($value) : $value;
            }
        }

        // Enforce RBAC / Row Ownership Authorization BEFORE modifying state
        if (in_array($actionLower, ['update', 'delete'], true) && ($owner !== '' || $allow !== '')) {
            $authError = self::authorizeRowAction($table, $where, $owner, $allow);
            if ($authError !== null) {
                return self::respondForbidden($authError, $returnResult);
            }
        }

        // Handle multipart file and image uploads
        $uploadErrors = [];
        if (!empty($files)) {
            $tableClean = preg_replace('/[^a-zA-Z0-9_]/', '', $table ?: 'general');
            $uploadBaseDir = OneWeb::getRootDir() . '/public/uploads/' . $tableClean;
            if (!is_dir($uploadBaseDir)) {
                @mkdir($uploadBaseDir, 0777, true);
            }

            foreach ($files as $fileKey => $fileInfo) {
                if (!isset($fileInfo['error']) || $fileInfo['error'] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                if ($fileInfo['error'] !== UPLOAD_ERR_OK || empty($fileInfo['tmp_name'])) {
                    $uploadErrors[$fileKey] = "File upload failed for '{$fileKey}'.";
                    continue;
                }
                if (($fileInfo['size'] ?? 0) > self::MAX_UPLOAD_BYTES) {
                    $uploadErrors[$fileKey] = "File '{$fileKey}' exceeds the maximum allowed size of 5 MB.";
                    continue;
                }

                $ext = strtolower(pathinfo($fileInfo['name'], PATHINFO_EXTENSION));
                $allowedMimeMap = [
                    'jpg'  => ['image/jpeg', 'image/pjpeg'],
                    'jpeg' => ['image/jpeg', 'image/pjpeg'],
                    'png'  => ['image/png'],
                    'gif'  => ['image/gif'],
                    'webp' => ['image/webp'],
                    'pdf'  => ['application/pdf'],
                    'txt'  => ['text/plain'],
                    'csv'  => ['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'],
                    'zip'  => ['application/zip', 'application/x-zip-compressed'],
                    'doc'  => ['application/msword', 'application/octet-stream'],
                    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
                ];
                if (!isset($allowedMimeMap[$ext])) {
                    $uploadErrors[$fileKey] = "Unsupported file type '.{$ext}' for '{$fileKey}'.";
                    continue;
                }

                if (function_exists('finfo_open')) {
                    $finfo = @finfo_open(FILEINFO_MIME_TYPE);
                    if ($finfo) {
                        $detectedMime = @finfo_file($finfo, $fileInfo['tmp_name']);
                        @finfo_close($finfo);
                        if (!$detectedMime || !in_array(strtolower($detectedMime), $allowedMimeMap[$ext], true)) {
                            $uploadErrors[$fileKey] = "Security violation: File content does not match '.{$ext}' extension for '{$fileKey}'.";
                            continue;
                        }
                    }
                }

                $newFilename = time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                $targetPath = $uploadBaseDir . '/' . $newFilename;
                $moved = false;
                if (is_uploaded_file($fileInfo['tmp_name'])) {
                    $moved = @move_uploaded_file($fileInfo['tmp_name'], $targetPath);
                } elseif (defined('ONEWEB_TEST_MODE')) {
                    $moved = @rename($fileInfo['tmp_name'], $targetPath);
                }

                if ($moved) {
                    $rawData[$fileKey] = '/uploads/' . $tableClean . '/' . $newFilename;
                }
            }
        }

        if (!empty($uploadErrors)) {
            $firstErr = reset($uploadErrors);
            return self::failAndRedirect($firstErr, $uploadErrors, $rawData, $redirect, $post, $returnResult);
        }

        // Mass Assignment Filtering if fields="col1,col2" is specified
        $data = $rawData;
        if (trim($fields) !== '' && in_array($actionLower, ['insert', 'update', 'register', 'pay'], true)) {
            $allowedFields = array_filter(array_map('trim', explode(',', $fields)));
            $data = [];
            foreach ($allowedFields as $allowedCol) {
                if (array_key_exists($allowedCol, $rawData)) {
                    $data[$allowedCol] = $rawData[$allowedCol];
                }
            }
        }

        // Server-side owner injection on @insert / @pay when owner="user_id" is configured
        if (in_array($actionLower, ['insert', 'pay'], true) && $owner !== '') {
            self::ensureSession();
            $currentUserId = $_SESSION['user']['id'] ?? null;
            if (!$currentUserId) {
                return self::respondForbidden("Authentication required to create this record.", $returnResult);
            }
            $ownerCol = preg_replace('/[^a-zA-Z0-9_]/', '', $owner);
            if ($ownerCol !== '') {
                $data[$ownerCol] = $currentUserId;
            }
        }

        // Run validation engine if validate attribute is present
        if (!empty($validate) && !in_array($actionLower, ['delete', 'logout'], true)) {
            [$valError, $fieldErrors] = self::validatePayload($data, $rawData, $validate, $table);
            if ($valError !== null) {
                return self::failAndRedirect($valError, $fieldErrors, $rawData, $redirect, $post, $returnResult);
            }
        }

        // Remove confirmation helper fields before DB insertion/update
        foreach (array_keys($data) as $k) {
            if (str_ends_with($k, '_confirmation')) {
                unset($data[$k]);
            }
        }

        $actionOk = true;
        $actionError = null;

        // Auto-hash password field if present on insert/register/update
        if (in_array($actionLower, ['insert', 'register'], true) && !empty($data['password'])) {
            $data['password'] = password_hash((string)$data['password'], PASSWORD_DEFAULT);
        } elseif ($actionLower === 'update' && array_key_exists('password', $data)) {
            if ($data['password'] === '' || $data['password'] === null) {
                unset($data['password']);
            } else {
                $data['password'] = password_hash((string)$data['password'], PASSWORD_DEFAULT);
            }
        }

        switch ($actionLower) {
            case 'insert':
                $actionOk = Database::insert($table, $data);
                if (!$actionOk) $actionError = "Could not save record to database.";
                break;

            case 'register':
                if (empty($table)) $table = 'users';
                $tableClean = preg_replace('/[^a-zA-Z0-9_]/', '', $table);

                if (!empty($data['email']) && Database::existsValue($tableClean, 'email', $data['email'])) {
                    return self::failAndRedirect("An account with this email already exists.", ['email' => 'Email already registered.'], $rawData, $redirect, $post, $returnResult);
                }
                if (!empty($data['username']) && Database::existsValue($tableClean, 'username', $data['username'])) {
                    return self::failAndRedirect("This username is already taken.", ['username' => 'Username already taken.'], $rawData, $redirect, $post, $returnResult);
                }

                $registered = Database::insert($tableClean, $data);
                if ($registered) {
                    self::ensureSession();
                    if (!headers_sent()) {
                        @session_regenerate_id(true);
                    }
                    $pdo = Database::getPdo();
                    $lastId = $pdo->lastInsertId();
                    $userRecord = $data;
                    if ($lastId) {
                        $userStmt = $pdo->prepare("SELECT * FROM `{$tableClean}` WHERE id = ?");
                        $userStmt->execute([$lastId]);
                        $fetched = $userStmt->fetch();
                        if ($fetched) $userRecord = $fetched;
                    }
                    $_SESSION['user'] = self::sanitizeUserForSession($userRecord);
                } else {
                    $actionOk = false;
                    $actionError = "Registration failed. Please try again.";
                }
                break;

            case 'update':
                if (!empty($where)) {
                    $actionOk = Database::update($table, $data, $where);
                    if (!$actionOk) $actionError = "Could not update record.";
                }
                break;

            case 'delete':
                if (!empty($where)) {
                    $actionOk = Database::delete($table, $where);
                    if (!$actionOk) $actionError = "Could not delete record.";
                }
                break;

            case 'login':
                $loginErr = self::handleLoginAction($table, $rawData);
                if ($loginErr !== null) {
                    return self::failAndRedirect($loginErr, [], $rawData, $redirect, $post, $returnResult);
                }
                break;

            case 'logout':
                self::handleLogoutAction();
                break;

            case 'pay':
                $resolvedAmount = $amountAttr !== '' ? (float)$amountAttr : (float)($data['amount'] ?? ($rawData['amount'] ?? 0));
                if ($resolvedAmount <= 0) {
                    return self::failAndRedirect("Payment amount must be greater than zero.", ['amount' => 'Invalid amount.'], $rawData, $redirect, $post, $returnResult);
                }
                $data['amount'] = $resolvedAmount;
                $inserted = Database::insert($table, $data);
                if (!$inserted) {
                    return self::failAndRedirect("Could not create order record for payment.", [], $rawData, $redirect, $post, $returnResult);
                }
                $orderId = Database::getPdo()->lastInsertId();
                $payRes = Payment::initiate($table, $orderId, $resolvedAmount, $currency ?: 'USD', $gateway ?: 'sandbox', $redirect, $data);
                if (empty($payRes['ok'])) {
                    return self::failAndRedirect($payRes['error'] ?? 'Payment initialization failed.', [], $rawData, $redirect, $post, $returnResult);
                }
                if ($returnResult) {
                    return ['ok' => true, 'status' => 302, 'redirect' => $payRes['checkout_url'], 'tx' => $payRes['tx']];
                }
                if (self::wantsJsonResponse($post)) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['ok' => true, 'checkout_url' => $payRes['checkout_url'], 'tx' => $payRes['tx']]);
                    exit;
                }
                header("Location: " . $payRes['checkout_url']);
                exit;
        }

        if (!$actionOk) {
            $errMsg = $actionError ?? "Action failed.";
            $cfg = Database::loadConfigFromOneFile();
            if (!empty($cfg['debug']) && Database::getLastError()) {
                $errMsg .= ' (' . Database::getLastError() . ')';
            }
            return self::failAndRedirect($errMsg, [], $rawData, $redirect, $post, $returnResult);
        }

        // Send automatic email notification if mail="..." is configured on the form
        if ($mailTo !== '') {
            self::sendFormNotificationEmail($mailTo, $mailSubject, $table, $actionLower, $rawData);
        }

        self::ensureSession();
        unset($_SESSION['_oneweb_old'], $_SESSION['_oneweb_errors']);

        $customSuccess = $post['_oneweb_success_message'] ?? null;
        $successMsg = $customSuccess ?: match($actionLower) {
            'insert'   => 'Record saved successfully!',
            'register' => 'Account created successfully!',
            'update'   => 'Record updated successfully!',
            'delete'   => 'Record deleted successfully!',
            'login'    => 'Signed in successfully!',
            'logout'   => 'Signed out successfully!',
            default    => 'Completed successfully!'
        };
        $_SESSION['_oneweb_flash_success'] = $successMsg;

        if ($returnResult) {
            return ['ok' => true, 'status' => 200, 'message' => $successMsg, 'redirect' => $redirect];
        }

        if (self::wantsJsonResponse($post)) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'message' => $successMsg, 'redirect' => $redirect]);
            exit;
        }

        header("Location: " . $redirect);
        exit;
    }

    private static function authorizeRowAction(string $table, string $where, string $ownerCol, string $allowRule): ?string {
        self::ensureSession();
        $user = $_SESSION['user'] ?? null;
        if (!$user || !is_array($user)) {
            return "Authentication required to perform this action.";
        }

        // Parse rules e.g. allow="role:admin|owner:user_id" or owner="user_id"
        $rules = [];
        if (trim($allowRule) !== '') {
            $rules = array_map('trim', explode('|', $allowRule));
        } elseif ($ownerCol !== '') {
            $rules = ['owner:' . $ownerCol];
        }

        $userRole = strtolower((string)($user['role'] ?? ''));
        $userId = $user['id'] ?? null;

        foreach ($rules as $rule) {
            if (str_starts_with(strtolower($rule), 'role:')) {
                $allowedRoles = array_map(fn($r) => strtolower(trim($r)), explode(',', substr($rule, 5)));
                if ($userRole !== '' && in_array($userRole, $allowedRoles, true)) {
                    return null;
                }
            } elseif (str_starts_with(strtolower($rule), 'owner:')) {
                $col = preg_replace('/[^a-zA-Z0-9_]/', '', substr($rule, 6));
                if ($col !== '' && $userId !== null && $where !== '') {
                    $rows = Database::query($table, $where, null, 20);
                    if (is_array($rows) && !empty($rows)) {
                        $allOwned = true;
                        foreach ($rows as $row) {
                            if ((string)($row[$col] ?? '') !== (string)$userId) {
                                $allOwned = false;
                                break;
                            }
                        }
                        if ($allOwned) {
                            return null;
                        }
                    }
                }
            }
        }

        return "Forbidden: You do not have permission to modify or delete this record.";
    }

    private static function sendFormNotificationEmail(string $to, string $subject, string $table, string $action, array $rawData): void {
        $resolvedSubject = $subject !== '' ? $subject : "New " . ucfirst($action) . " Submission ({$table})";
        $rowsHtml = '';
        foreach ($rawData as $k => $v) {
            if (stripos($k, 'password') !== false) continue;
            $rowsHtml .= "<tr><td style=\"padding:6px 10px;border:1px solid #e2e8f0;font-weight:bold;\">"
                       . htmlspecialchars((string)$k) . "</td><td style=\"padding:6px 10px;border:1px solid #e2e8f0;\">"
                       . htmlspecialchars(is_array($v) ? json_encode($v) : (string)$v) . "</td></tr>";
        }
        $body = "<div style=\"font-family:sans-serif;max-width:600px;\">"
              . "<h2 style=\"color:#0f172a;\">" . htmlspecialchars($resolvedSubject) . "</h2>"
              . "<table style=\"border-collapse:collapse;width:100%;\">{$rowsHtml}</table>"
              . "</div>";
        Mailer::send($to, $resolvedSubject, $body);
    }

    public static function validatePayload(array $data, array $rawData, string $rulesString, string $table = ''): array {
        $fieldGroups = explode(';', $rulesString);
        $fieldErrors = [];
        $firstError = null;

        foreach ($fieldGroups as $group) {
            $group = trim($group);
            if ($group === '') continue;

            $parts = explode('|', $group);
            $field = trim($parts[0]);
            $value = $data[$field] ?? ($rawData[$field] ?? null);
            $label = ucfirst(str_replace('_', ' ', $field));

            for ($i = 1; $i < count($parts); $i++) {
                $rule = trim($parts[$i]);
                $err = null;

                if ($rule === 'required') {
                    if ($value === null || $value === '') {
                        $err = "{$label} is required.";
                    }
                } elseif (strpos($rule, 'min:') === 0) {
                    $min = (int)substr($rule, 4);
                    if ($value !== null && $value !== '' && mb_strlen((string)$value) < $min) {
                        $err = "{$label} must be at least {$min} characters.";
                    }
                } elseif (strpos($rule, 'max:') === 0) {
                    $max = (int)substr($rule, 4);
                    if ($value !== null && mb_strlen((string)$value) > $max) {
                        $err = "{$label} must not exceed {$max} characters.";
                    }
                } elseif ($rule === 'numeric') {
                    if ($value !== null && $value !== '' && !is_numeric($value)) {
                        $err = "{$label} must be a valid number.";
                    }
                } elseif ($rule === 'integer') {
                    if ($value !== null && $value !== '' && filter_var($value, FILTER_VALIDATE_INT) === false) {
                        $err = "{$label} must be a whole integer.";
                    }
                } elseif ($rule === 'email') {
                    if ($value !== null && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                        $err = "{$label} must be a valid email address.";
                    }
                } elseif ($rule === 'confirmed') {
                    $confirmVal = $rawData[$field . '_confirmation'] ?? null;
                    if ($value !== $confirmVal) {
                        $err = "{$label} confirmation does not match.";
                    }
                } elseif (strpos($rule, 'in:') === 0) {
                    $allowed = array_map('trim', explode(',', substr($rule, 3)));
                    if ($value !== null && $value !== '' && !in_array((string)$value, $allowed, true)) {
                        $err = "{$label} must be one of: " . implode(', ', $allowed) . ".";
                    }
                } elseif (strpos($rule, 'unique:') === 0) {
                    $spec = substr($rule, 7);
                    $specParts = array_map('trim', explode(',', $spec));
                    $uTable = $specParts[0] ?: $table;
                    $uCol = preg_replace('/[^a-zA-Z0-9_]/', '', $specParts[1] ?? $field);
                    $exceptId = isset($specParts[2]) && is_numeric($specParts[2]) ? (int)$specParts[2] : null;
                    if ($uTable && $uCol && $value !== null && $value !== '') {
                        if (Database::existsValue($uTable, $uCol, $value, $exceptId)) {
                            $err = "{$label} already exists.";
                        }
                    }
                }

                if ($err !== null) {
                    $fieldErrors[$field] = $err;
                    if ($firstError === null) {
                        $firstError = $err;
                    }
                    break;
                }
            }
        }

        return [$firstError, $fieldErrors];
    }

    public static function buildSignatureExtra(
        string $owner = '',
        string $allow = '',
        string $mailTo = '',
        string $mailSubject = '',
        string $gateway = '',
        string $amount = '',
        string $currency = '',
        string $validate = '',
        string $success = '',
        string $ajax = ''
    ): string {
        $parts = [$owner, $allow, $mailTo, $mailSubject, $gateway, $amount, $currency, $validate, $success, $ajax];
        foreach ($parts as $p) {
            if ($p !== '') {
                return implode('|', $parts);
            }
        }
        return '';
    }

    public static function generateSignature(string $action, string $table, string $where, string $fields = '', string $redirect = '', string $extra = ''): string {
        $secret = self::getSecret();
        $payload = $action . '|' . $table . '|' . $where . '|' . $fields . '|' . $redirect;
        if ($extra !== '') {
            $payload .= '|' . $extra;
        }
        return hash_hmac('sha256', $payload, $secret);
    }

    private static function getSecret(): string {
        self::ensureSession();
        if (empty($_SESSION['_oneweb_secret'])) {
            $_SESSION['_oneweb_secret'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_oneweb_secret'];
    }

    private static function handleLoginAction(string $table, array $data): ?string {
        self::ensureSession();

        $username = $data['username'] ?? $data['email'] ?? null;
        $password = $data['password'] ?? null;

        if (!$username || !$password) {
            return "Username/email and password are required.";
        }

        $pdo = Database::getPdo();
        $tableClean = preg_replace('/[^a-zA-Z0-9_]/', '', $table);

        try {
            $stmt = $pdo->prepare("SELECT * FROM `{$tableClean}` WHERE `username` = :u OR `email` = :u LIMIT 1");
            $stmt->execute([':u' => $username]);
            $user = $stmt->fetch();
        } catch (\PDOException $e) {
            try {
                $col = isset($data['email']) ? 'email' : 'username';
                $stmt = $pdo->prepare("SELECT * FROM `{$tableClean}` WHERE `{$col}` = :u LIMIT 1");
                $stmt->execute([':u' => $username]);
                $user = $stmt->fetch();
            } catch (\PDOException $inner) {
                return "Authentication table or schema not found.";
            }
        }

        if (!$user) {
            return "Invalid credentials.";
        }

        $passwordField = $user['password'] ?? $user['password_hash'] ?? null;
        if (!$passwordField) {
            return "Password configuration missing in users table.";
        }

        $hashInfo = password_get_info((string)$passwordField);
        if (!empty($hashInfo['algo'])) {
            $verified = password_verify((string)$password, (string)$passwordField);
        } else {
            $verified = hash_equals((string)$passwordField, (string)$password);
        }

        if ($verified) {
            if (!headers_sent()) {
                @session_regenerate_id(true);
            }
            $_SESSION['user'] = self::sanitizeUserForSession($user);
            return null;
        }

        return "Invalid credentials.";
    }

    private static function handleLogoutAction(): void {
        self::ensureSession();
        unset($_SESSION['user']);
        if (!headers_sent()) {
            @session_regenerate_id(true);
        }
    }

    private static function sanitizeUserForSession(array $user): array {
        unset($user['password'], $user['password_hash']);
        return $user;
    }

    private static function sanitizeRedirect(string $redirect): string {
        $redirect = trim($redirect);
        if ($redirect === '' || str_starts_with($redirect, '//') || preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $redirect)) {
            return '/';
        }
        $redirect = preg_replace('/\.one$/i', '', $redirect);
        if ($redirect === '/index' || $redirect === 'index') {
            return '/';
        }
        if (!str_starts_with($redirect, '/')) {
            $redirect = '/' . $redirect;
        }
        return $redirect;
    }

    private static function failAndRedirect(string $message, array $fieldErrors, array $rawData, string $redirect, array $post = [], bool $returnResult = false): ?array {
        self::ensureSession();
        $_SESSION['_oneweb_flash_error'] = $message;
        $_SESSION['_oneweb_errors'] = $fieldErrors;

        $old = $rawData;
        unset($old['password'], $old['password_confirmation']);
        $_SESSION['_oneweb_old'] = $old;

        if ($returnResult) {
            return ['ok' => false, 'status' => 422, 'message' => $message, 'errors' => $fieldErrors, 'redirect' => $redirect];
        }

        if (self::wantsJsonResponse($post)) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => $message, 'errors' => $fieldErrors]);
            exit;
        }

        header("Location: " . $redirect);
        exit;
    }

    private static function wantsJsonResponse(array $post = []): bool {
        if (!empty($post['_oneweb_ajax']) || !empty($_POST['_oneweb_ajax'])) return true;
        $xrw = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
        if (strtolower($xrw) === 'xmlhttprequest') return true;
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        return strpos($accept, 'application/json') !== false && strpos($accept, 'text/html') === false;
    }

    private static function ensureSession(): void {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @session_start();
        }
    }

    private static function respondForbidden(string $reason, bool $returnResult = false): ?array {
        if ($returnResult) {
            return ['ok' => false, 'status' => 403, 'message' => $reason];
        }
        http_response_code(403);
        if (self::wantsJsonResponse()) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => $reason]);
            exit;
        }
        echo "<div style='color:#991b1b; font-family:sans-serif; padding:2rem; border:1px solid #fecaca; background:#fef2f2; border-radius:8px; max-width:600px; margin:3rem auto;'>
            <h2 style='margin-top:0;'>Security Violation (403)</h2>
            <p>" . htmlspecialchars($reason) . "</p>
        </div>";
        exit;
    }
}
