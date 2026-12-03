<?php

namespace OneWeb\Engine;

use PDO;
use PDOException;

class Database {
    private static ?PDO $pdo = null;
    private static string $driver = 'mysql';
    private static array $knownTableCols = [];
    private static ?string $lastError = null;

    public static function getLastError(): ?string {
        return self::$lastError;
    }

    public static function resetConnection(): void {
        self::$pdo = null;
        self::$driver = 'mysql';
        self::$knownTableCols = [];
        self::$lastError = null;
    }

    public static function init(array $config): PDO {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $driver = strtolower((string)($config['driver'] ?? 'mysql'));
        $host = $config['host'] ?? '127.0.0.1';
        $port = $config['port'] ?? 3306;
        $dbname = $config['dbname'] ?? 'oneweb_db';
        $user = $config['username'] ?? 'root';
        $pass = $config['password'] ?? '';
        $charset = $config['charset'] ?? 'utf8mb4';
        $sqlitePath = self::resolveSqlitePath($config['database'] ?? 'oneweb.sqlite');

        if ($driver === 'mysql') {
            try {
                $dsnWithDb = "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}";
                self::$pdo = new PDO($dsnWithDb, $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_TIMEOUT => 2,
                ]);
                self::$driver = 'mysql';
            } catch (PDOException $e) {
                // Attempt auto-creating MySQL database once if unknown database (code 1049), otherwise fallback to SQLite
                if (strpos($e->getMessage(), '1049') !== false || stripos($e->getMessage(), 'Unknown database') !== false) {
                    try {
                        $dsnWithoutDb = "mysql:host={$host};port={$port};charset={$charset}";
                        $pdoInit = new PDO($dsnWithoutDb, $user, $pass, [
                            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                            PDO::ATTR_TIMEOUT => 2,
                        ]);
                        $safeDbName = preg_replace('/[^a-zA-Z0-9_]/', '', $dbname);
                        $pdoInit->exec("CREATE DATABASE IF NOT EXISTS `{$safeDbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                        self::$pdo = new PDO("mysql:host={$host};port={$port};dbname={$safeDbName};charset={$charset}", $user, $pass, [
                            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        ]);
                        self::$driver = 'mysql';
                        return self::$pdo;
                    } catch (PDOException $inner) {
                        // Fall through to SQLite fallback
                    }
                }
                self::connectSqlite($sqlitePath);
            }
        } else {
            self::connectSqlite($sqlitePath);
        }

        return self::$pdo;
    }

    private static function resolveSqlitePath(string $dbPath): string {
        if ($dbPath === ':memory:') {
            return ':memory:';
        }
        if (preg_match('/^([a-zA-Z]:[\\\\\/]|\/)/', $dbPath)) {
            return $dbPath;
        }
        return OneWeb::getRootDir() . '/' . ltrim($dbPath, '/\\');
    }

    private static function connectSqlite(string $sqliteFile): void {
        if ($sqliteFile !== ':memory:') {
            $dir = dirname($sqliteFile);
            if (!is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }
            if (!file_exists($sqliteFile)) {
                @touch($sqliteFile);
            }
        }
        self::$pdo = new PDO("sqlite:" . $sqliteFile, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        self::$driver = 'sqlite';
    }

    public static function getDriver(): string {
        return self::$driver;
    }

    public static function loadConfigFromOneFile(): array {
        $configPath = OneWeb::getRootDir() . '/config.one';
        if (!file_exists($configPath)) {
            $defaultConfigContent = <<<EOT
@db
    driver = "sqlite"
    database = "oneweb.sqlite"
@enddb
EOT;
            @file_put_contents($configPath, $defaultConfigContent);
        }

        $default = [
            'driver'      => 'mysql',
            'database'    => 'oneweb.sqlite',
            'host'        => '127.0.0.1',
            'port'        => 3306,
            'dbname'      => 'oneweb_db',
            'username'    => 'root',
            'password'    => '',
            'charset'     => 'utf8mb4',
            'name'        => 'OneWeb Portal',
            'env'         => 'development',
            'debug'       => true,
            'url'         => 'http://oneweb.test',
            'timezone'    => 'Asia/Dhaka',
            'enabled'     => true,
            'lifetime'    => 3600,
            'auto_escape' => true,
            'mail'        => [],
            'payment'     => [],
        ];

        if (file_exists($configPath)) {
            $lines = file($configPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines !== false) {
                $currentSection = 'db';
                foreach ($lines as $line) {
                    $trimmed = trim($line);
                    if ($trimmed === '' || str_starts_with($trimmed, '#') || str_starts_with($trimmed, '//')) {
                        continue;
                    }
                    if (preg_match('/^@(db|app|cache|security|mail|payment)\b/i', $trimmed, $sm)) {
                        $currentSection = strtolower($sm[1]);
                        continue;
                    }
                    if (preg_match('/^@end(db|app|cache|security|mail|payment)\b/i', $trimmed)) {
                        $currentSection = 'global';
                        continue;
                    }
                    if (preg_match('/^([a-zA-Z0-9_]+)\s*=\s*(?:"(?<dq>[^"]*)"|\'(?<sq>[^\']*)\'|(?<bare>[^\s#]+))/', $trimmed, $m, PREG_UNMATCHED_AS_NULL)) {
                        $key = strtolower(trim($m[1]));
                        $val = $m['dq'] ?? $m['sq'] ?? $m['bare'] ?? '';
                        if (is_string($val) && strtolower($val) === 'true') $val = true;
                        elseif (is_string($val) && strtolower($val) === 'false') $val = false;
                        elseif ($key === 'port' || $key === 'lifetime') $val = (int)$val;

                        if (in_array($currentSection, ['mail', 'payment'], true)) {
                            $default[$currentSection][$key] = $val;
                        } else {
                            $default[$key] = $val;
                        }
                    }
                }
            }
        }

        return $default;
    }

    public static function getPdo(): PDO {
        if (self::$pdo === null) {
            $config = self::loadConfigFromOneFile();
            self::init($config);
        }
        return self::$pdo;
    }

    public static function query(string $table, ?string $where = null, ?string $orderBy = null, ?int $limit = null, ?int $offset = null, bool $first = false): array|object|null {
        return self::queryOptions($table, [
            'where'   => $where,
            'orderBy' => $orderBy,
            'limit'   => $limit,
            'offset'  => $offset,
            'first'   => $first,
        ]);
    }

    /**
     * Unified relational query runner supporting select, joins, groupBy, orderBy, limit, offset, first, and paginate.
     */
    public static function queryOptions(string $table, array $opts = [], array $boundParams = []): array|object|null {
        $pdo = self::getPdo();
        $tableClean = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $isFirst = !empty($opts['first']);
        if ($tableClean === '') {
            return $isFirst ? null : [];
        }

        $selectSql = !empty($opts['select']) ? self::sanitizeSelect($opts['select']) : '*';
        $fromSql = "`{$tableClean}`" . self::buildJoinSql($opts['joins'] ?? []);
        $params = $boundParams;

        $whereSql = '';
        if (!empty($opts['where'])) {
            $whereSql = " WHERE " . self::parseWhereClause($opts['where'], $params);
        }

        $groupSql = '';
        if (!empty($opts['groupBy'])) {
            $safeGroup = self::sanitizeGroupBy($opts['groupBy']);
            if ($safeGroup !== '') {
                $groupSql = " GROUP BY " . $safeGroup;
            }
        }

        $orderSql = '';
        if (!empty($opts['orderBy'])) {
            $safeOrder = self::sanitizeOrderBy($opts['orderBy']);
            if ($safeOrder !== '') {
                $orderSql = " ORDER BY " . $safeOrder;
            }
        }

        // Paginated result wrapper
        if (!empty($opts['paginate'])) {
            $perPage = max(1, min(200, (int)$opts['paginate']));
            $page = max(1, (int)($opts['page'] ?? 1));
            $countSql = $groupSql !== ''
                ? "SELECT COUNT(*) as total FROM (SELECT 1 FROM {$fromSql}{$whereSql}{$groupSql}) AS _grp"
                : "SELECT COUNT(*) as total FROM {$fromSql}{$whereSql}";

            try {
                $cntStmt = $pdo->prepare($countSql);
                $cntStmt->execute($params);
                $total = (int)($cntStmt->fetch()['total'] ?? 0);
            } catch (PDOException $e) {
                $total = 0;
            }

            $lastPage = max(1, (int)ceil($total / $perPage));
            $page = min($page, $lastPage);
            $offset = ($page - 1) * $perPage;
            $dataSql = "SELECT {$selectSql} FROM {$fromSql}{$whereSql}{$groupSql}{$orderSql} LIMIT {$perPage} OFFSET {$offset}";

            try {
                $stmt = $pdo->prepare($dataSql);
                $stmt->execute($params);
                $data = $stmt->fetchAll();
            } catch (PDOException $e) {
                $data = [];
            }

            return [
                'data'         => $data,
                'total'        => $total,
                'per_page'     => $perPage,
                'current_page' => $page,
                'last_page'    => $lastPage,
                'has_prev'     => $page > 1,
                'has_next'     => $page < $lastPage,
                'prev_page'    => max(1, $page - 1),
                'next_page'    => min($lastPage, $page + 1),
                'from'         => $total > 0 ? $offset + 1 : 0,
                'to'           => min($total, $offset + count($data)),
            ];
        }

        $sql = "SELECT {$selectSql} FROM {$fromSql}{$whereSql}{$groupSql}{$orderSql}";
        if ($isFirst) {
            $sql .= " LIMIT 1";
        } elseif (!empty($opts['limit']) && (int)$opts['limit'] > 0) {
            $sql .= " LIMIT " . (int)$opts['limit'];
            if (isset($opts['offset']) && (int)$opts['offset'] >= 0) {
                $sql .= " OFFSET " . (int)$opts['offset'];
            }
        }

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            if ($isFirst) {
                return !empty($rows) ? (object)$rows[0] : null;
            }
            return $rows;
        } catch (PDOException $e) {
            return $isFirst ? null : [];
        }
    }

    private static function quoteIdentifier(string $ident): string {
        $parts = explode('.', trim($ident));
        $quoted = [];
        foreach ($parts as $p) {
            if ($p === '*') {
                $quoted[] = '*';
            } else {
                $clean = preg_replace('/[^a-zA-Z0-9_]/', '', $p);
                if ($clean === '') return '';
                $quoted[] = "`{$clean}`";
            }
        }
        return implode('.', $quoted);
    }

    private static function buildJoinSql(array $joins): string {
        $sql = '';
        foreach ($joins as $j) {
            $type = strtoupper((string)($j['type'] ?? 'INNER JOIN'));
            if (!in_array($type, ['INNER JOIN', 'LEFT JOIN'], true)) {
                $type = 'INNER JOIN';
            }
            $jTable = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($j['table'] ?? ''));
            $left = self::quoteIdentifier((string)($j['left'] ?? ''));
            $right = self::quoteIdentifier((string)($j['right'] ?? ''));
            if ($jTable !== '' && $left !== '' && $right !== '') {
                $sql .= " {$type} `{$jTable}` ON {$left} = {$right}";
            }
        }
        return $sql;
    }

    private static function sanitizeSelect(string $select): string {
        $parts = explode(',', $select);
        $safe = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') continue;

            // Match aggregate: COUNT(*), SUM(col), AVG(col), MIN(col), MAX(col) [as alias]
            if (preg_match('/^(COUNT|SUM|AVG|MIN|MAX)\(\s*(\*|[a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)?)\s*\)(?:\s+as\s+([a-zA-Z_][a-zA-Z0-9_]*))?$/i', $part, $am)) {
                $fn = strtoupper($am[1]);
                $arg = $am[2] === '*' ? '*' : self::quoteIdentifier($am[2]);
                $alias = !empty($am[3]) ? ' AS `' . $am[3] . '`' : '';
                if ($arg !== '') {
                    $safe[] = "{$fn}({$arg}){$alias}";
                }
                continue;
            }

            // Match column or table.* with optional AS alias
            if (preg_match('/^(\*|[a-zA-Z_][a-zA-Z0-9_]*\.\*|[a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)?)(?:\s+as\s+([a-zA-Z_][a-zA-Z0-9_]*))?$/i', $part, $cm)) {
                $col = self::quoteIdentifier($cm[1]);
                $alias = !empty($cm[2]) ? ' AS `' . $cm[2] . '`' : '';
                if ($col !== '') {
                    $safe[] = $col . $alias;
                }
            }
        }
        return !empty($safe) ? implode(', ', $safe) : '*';
    }

    private static function sanitizeGroupBy(string $groupBy): string {
        $parts = explode(',', $groupBy);
        $safe = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)?$/', $part)) {
                $q = self::quoteIdentifier($part);
                if ($q !== '') $safe[] = $q;
            }
        }
        return implode(', ', $safe);
    }

    public static function paginate(string $table, ?string $where = null, ?string $orderBy = null, int $perPage = 10, int $page = 1): array {
        $perPage = max(1, min(200, $perPage));
        $page = max(1, $page);
        $total = self::count($table, $where);
        $lastPage = max(1, (int)ceil($total / $perPage));
        if ($page > $lastPage) {
            $page = $lastPage;
        }
        $offset = ($page - 1) * $perPage;
        $data = self::query($table, $where, $orderBy, $perPage, $offset, false);
        if (!is_array($data)) {
            $data = [];
        }

        return [
            'data'         => $data,
            'total'        => $total,
            'per_page'     => $perPage,
            'current_page' => $page,
            'last_page'    => $lastPage,
            'has_prev'     => $page > 1,
            'has_next'     => $page < $lastPage,
            'prev_page'    => max(1, $page - 1),
            'next_page'    => min($lastPage, $page + 1),
            'from'         => $total > 0 ? $offset + 1 : 0,
            'to'           => min($total, $offset + count($data)),
        ];
    }

    public static function exists(string $table, string $where): bool {
        return self::count($table, $where) > 0;
    }

    public static function existsValue(string $table, string $column, mixed $value, ?int $excludeId = null): bool {
        $pdo = self::getPdo();
        $tableClean = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $colClean = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
        if ($tableClean === '' || $colClean === '') {
            return false;
        }
        $sql = "SELECT 1 FROM `{$tableClean}` WHERE `{$colClean}` = :val";
        $params = [':val' => $value];
        if ($excludeId !== null && $excludeId > 0) {
            $sql .= " AND `id` != :eid";
            $params[':eid'] = $excludeId;
        }
        $sql .= " LIMIT 1";
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return (bool)$stmt->fetchColumn();
        } catch (\Throwable $e) {
            self::$lastError = $e->getMessage();
            return false;
        }
    }

    public static function getTables(): array {
        $pdo = self::getPdo();
        $driver = self::getDriver();
        try {
            if ($driver === 'sqlite') {
                $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
                return $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
            }
            $stmt = $pdo->query("SHOW TABLES");
            return $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    private static function sanitizeOrderBy(string $orderBy): string {
        $parts = explode(',', $orderBy);
        $safe = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)?)(?:\s+(ASC|DESC))?$/i', $part, $m)) {
                $dir = isset($m[2]) ? strtoupper($m[2]) : 'ASC';
                $col = self::quoteIdentifier($m[1]);
                if ($col !== '') $safe[] = "{$col} {$dir}";
            }
        }
        return implode(', ', $safe);
    }

    public static function parseWhereClause(string $where, array &$params): string {
        $pattern = '/([a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)?)\s*(=|!=|<>|>=|<=|>|<|LIKE)\s*(?:"(?<dq>[^"]*)"|\'(?<sq>[^\']*)\'|(?<param>:[a-zA-Z0-9_]+)|(?<num>-?[0-9]+(?:\.[0-9]+)?))/i';
        $result = preg_replace_callback($pattern, function($matches) use (&$params) {
            $field = self::quoteIdentifier($matches[1]);
            $op = strtoupper($matches[2]);
            if (isset($matches['param']) && $matches['param'] !== null) {
                return "{$field} {$op} {$matches['param']}";
            }
            if (isset($matches['dq']) && $matches['dq'] !== null) {
                $val = $matches['dq'];
            } elseif (isset($matches['sq']) && $matches['sq'] !== null) {
                $val = $matches['sq'];
            } elseif (isset($matches['num']) && $matches['num'] !== null) {
                $val = strpos($matches['num'], '.') !== false ? (float)$matches['num'] : (int)$matches['num'];
            } else {
                $val = '';
            }
            $paramKey = ":p" . count($params);
            $params[$paramKey] = $val;
            return "{$field} {$op} {$paramKey}";
        }, $where, -1, $count, PREG_UNMATCHED_AS_NULL);

        // Parameterize bare `field IS NULL` / `field IS NOT NULL`
        $result = preg_replace_callback('/\b([a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)?)\s+IS\s+(NOT\s+)?NULL\b/i', function($m) {
            return self::quoteIdentifier($m[1]) . ' IS ' . ($m[2] ?? '') . 'NULL';
        }, (string)$result);

        // Security validation: ensure no unparameterized SQL injection payload remains
        $normalized = str_replace(['(', ')'], [' ( ', ' ) '], trim((string)$result));
        if ($normalized === '') {
            throw new \Exception("Security Violation: Empty WHERE clause.");
        }

        $tokens = preg_split('/\s+/', $normalized);
        $allowedKeywords = ['AND', 'OR', 'LIKE', 'NOT', 'IS', 'NULL', '=', '!=', '>', '<', '>=', '<=', '<>', '(', ')'];

        foreach ($tokens as $token) {
            if ($token === '') continue;
            if (preg_match('/^:[a-zA-Z0-9_]+$/', $token)) continue;
            if (preg_match('/^`[a-zA-Z_][a-zA-Z0-9_]*`(?:\.`[a-zA-Z_][a-zA-Z0-9_]*`)?$/', $token)) continue;
            if (is_numeric($token)) continue;
            if (in_array(strtoupper($token), $allowedKeywords, true)) continue;

            throw new \Exception("Security Violation: Unsafe SQL token detected in WHERE clause: " . htmlspecialchars($token));
        }

        return $result;
    }

    public static function ensureTableExists(string $table, array $data): void {
        $pdo = self::getPdo();
        $tableClean = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        if ($tableClean === '') return;

        $driver = self::getDriver();

        // Check in-memory cache first
        if (!isset(self::$knownTableCols[$tableClean])) {
            $tableExists = false;
            try {
                if ($driver === 'sqlite') {
                    $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name = :t");
                    $stmt->execute([':t' => $tableClean]);
                    $tableExists = (bool)$stmt->fetchColumn();
                } else {
                    $stmt = $pdo->prepare("SHOW TABLES LIKE :t");
                    $stmt->execute([':t' => $tableClean]);
                    $tableExists = (bool)$stmt->fetchColumn();
                }
            } catch (\Throwable $e) {
                $tableExists = false;
            }

            if (!$tableExists) {
                $colDefs = [];
                $createdCols = ['id', 'created_at'];
                if ($driver === 'sqlite') {
                    $colDefs[] = "`id` INTEGER PRIMARY KEY AUTOINCREMENT";
                    $colDefs[] = "`created_at` DATETIME DEFAULT CURRENT_TIMESTAMP";
                    foreach ($data as $key => $val) {
                        $cleanKey = preg_replace('/[^a-zA-Z0-9_]/', '', $key);
                        if ($cleanKey === '' || $cleanKey === 'id' || $cleanKey === 'created_at') continue;
                        $type = is_numeric($val) ? 'REAL' : 'TEXT';
                        $colDefs[] = "`{$cleanKey}` {$type}";
                        $createdCols[] = strtolower($cleanKey);
                    }
                    $sql = "CREATE TABLE IF NOT EXISTS `{$tableClean}` (" . implode(', ', $colDefs) . ")";
                } else {
                    $colDefs[] = "`id` INT AUTO_INCREMENT PRIMARY KEY";
                    $colDefs[] = "`created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP";
                    foreach ($data as $key => $val) {
                        $cleanKey = preg_replace('/[^a-zA-Z0-9_]/', '', $key);
                        if ($cleanKey === '' || $cleanKey === 'id' || $cleanKey === 'created_at') continue;
                        $type = is_numeric($val) ? 'DECIMAL(15,2)' : ((is_string($val) && strlen($val) > 255) ? 'LONGTEXT' : 'TEXT');
                        $colDefs[] = "`{$cleanKey}` {$type}";
                        $createdCols[] = strtolower($cleanKey);
                    }
                    $sql = "CREATE TABLE IF NOT EXISTS `{$tableClean}` (" . implode(', ', $colDefs) . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
                }
                try {
                    $pdo->exec($sql);
                    self::$knownTableCols[$tableClean] = $createdCols;
                } catch (\Throwable $e) {
                    // Ignore if already created concurrently
                }
                return;
            }

            // Load existing columns into cache
            $existingCols = [];
            try {
                if ($driver === 'sqlite') {
                    $colsStmt = $pdo->query("PRAGMA table_info(`{$tableClean}`)");
                    while ($c = $colsStmt->fetch()) {
                        $existingCols[] = strtolower($c['name']);
                    }
                } else {
                    $colsStmt = $pdo->query("SHOW COLUMNS FROM `{$tableClean}`");
                    while ($c = $colsStmt->fetch()) {
                        $existingCols[] = strtolower($c['Field']);
                    }
                }
                self::$knownTableCols[$tableClean] = $existingCols;
            } catch (\Throwable $e) {
                return;
            }
        }

        // Auto-alter any missing columns
        foreach ($data as $key => $val) {
            $cleanKey = preg_replace('/[^a-zA-Z0-9_]/', '', $key);
            if ($cleanKey === '') continue;
            if (!in_array(strtolower($cleanKey), self::$knownTableCols[$tableClean], true)) {
                $type = is_numeric($val) ? ($driver === 'sqlite' ? 'REAL' : 'DECIMAL(15,2)') : 'TEXT';
                try {
                    $pdo->exec("ALTER TABLE `{$tableClean}` ADD COLUMN `{$cleanKey}` {$type}");
                    self::$knownTableCols[$tableClean][] = strtolower($cleanKey);
                } catch (\Throwable $e) {
                    // Ignore
                }
            }
        }
    }

    public static function ensureSchema(string $table, array $columns, array $uniqueKeys = []): void {
        $pdo = self::getPdo();
        $tableClean = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        if ($tableClean === '' || empty($columns)) return;
        $driver = self::getDriver();

        $defs = $driver === 'sqlite'
            ? ['`id` INTEGER PRIMARY KEY AUTOINCREMENT', '`created_at` DATETIME DEFAULT CURRENT_TIMESTAMP']
            : ['`id` INT AUTO_INCREMENT PRIMARY KEY', '`created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP'];

        foreach ($columns as $col => $kind) {
            $cleanCol = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$col);
            if ($cleanCol === '' || $cleanCol === 'id' || $cleanCol === 'created_at') continue;
            $k = strtolower((string)$kind);
            $sqlType = match ($k) {
                'int', 'integer' => $driver === 'sqlite' ? 'INTEGER DEFAULT 0' : 'INT DEFAULT 0',
                'bool', 'boolean' => $driver === 'sqlite' ? 'INTEGER DEFAULT 0' : 'TINYINT(1) DEFAULT 0',
                'decimal', 'money' => $driver === 'sqlite' ? 'REAL DEFAULT 0' : 'DECIMAL(15,2) DEFAULT 0',
                'longtext', 'rich' => $driver === 'sqlite' ? 'TEXT' : 'LONGTEXT',
                'string', 'varchar' => $driver === 'sqlite' ? 'TEXT' : 'VARCHAR(255)',
                default => 'TEXT',
            };
            $defs[] = "`{$cleanCol}` {$sqlType}";
        }

        if ($driver === 'sqlite') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS `{$tableClean}` (" . implode(', ', $defs) . ")");
            foreach ($uniqueKeys as $uk) {
                $ukClean = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$uk);
                if ($ukClean !== '') {
                    try {
                        $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS `idx_{$tableClean}_{$ukClean}_unique` ON `{$tableClean}` (`{$ukClean}`)");
                    } catch (\Throwable $e) {}
                }
            }
        } else {
            foreach ($uniqueKeys as $uk) {
                $ukClean = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$uk);
                if ($ukClean !== '') {
                    $defs[] = "UNIQUE KEY `uq_{$tableClean}_{$ukClean}` (`{$ukClean}`)";
                }
            }
            $pdo->exec("CREATE TABLE IF NOT EXISTS `{$tableClean}` (" . implode(', ', $defs) . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }
        unset(self::$knownTableCols[$tableClean]);
    }

    public static function sum(string $table, string $column, ?string $where = null): float {
        $pdo = self::getPdo();
        $tableClean = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $colClean = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
        if ($tableClean === '' || $colClean === '') return 0.0;

        $sql = "SELECT SUM(`{$colClean}`) as total FROM `{$tableClean}`";
        $params = [];
        if (!empty($where)) {
            $sql .= " WHERE " . self::parseWhereClause($where, $params);
        }
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $res = $stmt->fetch();
            return (float)($res['total'] ?? 0);
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    public static function count(string $table, ?string $where = null): int {
        $pdo = self::getPdo();
        $tableClean = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        if ($tableClean === '') return 0;

        $sql = "SELECT COUNT(*) as total FROM `{$tableClean}`";
        $params = [];
        if (!empty($where)) {
            $sql .= " WHERE " . self::parseWhereClause($where, $params);
        }
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $res = $stmt->fetch();
            return (int)($res['total'] ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public static function insert(string $table, array $data): bool {
        $pdo = self::getPdo();
        $tableClean = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        if ($tableClean === '' || empty($data)) return false;

        self::ensureTableExists($tableClean, $data);

        $cleanFields = [];
        $placeholders = [];
        $params = [];
        foreach ($data as $key => $val) {
            $cleanKey = preg_replace('/[^a-zA-Z0-9_]/', '', $key);
            if ($cleanKey === '') continue;
            $cleanFields[] = "`{$cleanKey}`";
            $placeholders[] = ":{$cleanKey}";
            $params[":{$cleanKey}"] = $val;
        }
        if (empty($cleanFields)) return false;

        $sql = "INSERT INTO `{$tableClean}` (" . implode(', ', $cleanFields) . ") VALUES (" . implode(', ', $placeholders) . ")";

        try {
            self::$lastError = null;
            $stmt = $pdo->prepare($sql);
            return $stmt->execute($params);
        } catch (\Throwable $e) {
            self::$lastError = $e->getMessage();
            return false;
        }
    }

    public static function update(string $table, array $data, string $where): bool {
        $pdo = self::getPdo();
        $tableClean = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        if ($tableClean === '' || empty($data)) return false;

        self::ensureTableExists($tableClean, $data);

        $setParts = [];
        $params = [];
        foreach ($data as $key => $val) {
            $cleanKey = preg_replace('/[^a-zA-Z0-9_]/', '', $key);
            if ($cleanKey === '' || $cleanKey === 'id') continue;
            $paramName = ":set_" . $cleanKey;
            $setParts[] = "`{$cleanKey}` = {$paramName}";
            $params[$paramName] = $val;
        }
        if (empty($setParts)) return false;

        try {
            self::$lastError = null;
            $parsedWhere = self::parseWhereClause($where, $params);
            $sql = "UPDATE `{$tableClean}` SET " . implode(', ', $setParts) . " WHERE " . $parsedWhere;
            $stmt = $pdo->prepare($sql);
            return $stmt->execute($params);
        } catch (\Throwable $e) {
            self::$lastError = $e->getMessage();
            return false;
        }
    }

    public static function delete(string $table, string $where): bool {
        $pdo = self::getPdo();
        $tableClean = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        if ($tableClean === '') return false;

        try {
            self::$lastError = null;
            $params = [];
            $parsedWhere = self::parseWhereClause($where, $params);
            if (empty($parsedWhere)) return false;
            $sql = "DELETE FROM `{$tableClean}` WHERE " . $parsedWhere;
            $stmt = $pdo->prepare($sql);
            return $stmt->execute($params);
        } catch (\Throwable $e) {
            self::$lastError = $e->getMessage();
            return false;
        }
    }
}
