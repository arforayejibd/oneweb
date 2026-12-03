<?php

namespace OneWeb\Engine;

class Editorial
{
    private static function ensureSession(): void
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @session_start();
        }
    }

    public static function toggleBookmark(array $item): array
    {
        self::ensureSession();
        if (!isset($_SESSION['_oneweb_bookmarks']) || !is_array($_SESSION['_oneweb_bookmarks'])) {
            $_SESSION['_oneweb_bookmarks'] = [];
        }

        $id = trim((string)($item['id'] ?? ''));
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($item['table'] ?? ''));
        if ($id === '') {
            $id = md5((string)($item['title'] ?? $item['href'] ?? 'post'));
        }

        $key = ($table !== '' ? $table . ':' : 'p:') . $id;

        if (isset($_SESSION['_oneweb_bookmarks'][$key])) {
            unset($_SESSION['_oneweb_bookmarks'][$key]);
            $added = false;
        } else {
            $_SESSION['_oneweb_bookmarks'][$key] = [
                'key'      => $key,
                'id'       => $id,
                'table'    => $table,
                'title'    => trim((string)($item['title'] ?? 'Untitled Article')),
                'slug'     => trim((string)($item['slug'] ?? '')),
                'href'     => trim((string)($item['href'] ?? '')),
                'category' => trim((string)($item['category'] ?? '')),
                'image'    => trim((string)($item['image'] ?? '')),
                'author'   => trim((string)($item['author'] ?? '')),
                'date'     => trim((string)($item['date'] ?? date('Y-m-d'))),
                'excerpt'  => trim((string)($item['excerpt'] ?? '')),
            ];
            $added = true;
        }

        return [
            'added'   => $added,
            'summary' => self::bookmarkSummary(),
        ];
    }

    public static function bookmarkSummary(): array
    {
        self::ensureSession();
        $raw = $_SESSION['_oneweb_bookmarks'] ?? [];
        $items = [];
        $ids = [];
        foreach ($raw as $k => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $entry['key'] = (string)$k;
            $items[] = $entry;
            $ids[] = (string)($entry['id'] ?? '');
        }
        return [
            'items' => $items,
            'count' => count($items),
            'ids'   => $ids,
        ];
    }

    public static function isBookmarked(string $id, string $table = ''): bool
    {
        self::ensureSession();
        $raw = $_SESSION['_oneweb_bookmarks'] ?? [];
        $exactKey = ($table !== '' ? preg_replace('/[^a-zA-Z0-9_]/', '', $table) . ':' : 'p:') . $id;
        if (isset($raw[$exactKey])) {
            return true;
        }
        foreach ($raw as $entry) {
            if (is_array($entry) && (string)($entry['id'] ?? '') === $id && ($table === '' || ($entry['table'] ?? '') === $table)) {
                return true;
            }
        }
        return false;
    }

    public static function clearBookmarks(): void
    {
        self::ensureSession();
        unset($_SESSION['_oneweb_bookmarks']);
    }

    public static function toggleReaction(string $table, string $id, string $column = 'likes', int $fallbackBase = 0): array
    {
        self::ensureSession();
        if (!isset($_SESSION['_oneweb_reacted']) || !is_array($_SESSION['_oneweb_reacted'])) {
            $_SESSION['_oneweb_reacted'] = [];
        }
        if (!isset($_SESSION['_oneweb_static_react_counts']) || !is_array($_SESSION['_oneweb_static_react_counts'])) {
            $_SESSION['_oneweb_static_react_counts'] = [];
        }

        $cleanTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $cleanCol = preg_replace('/[^a-zA-Z0-9_]/', '', $column) ?: 'likes';
        $cleanId = trim($id);
        $reactKey = ($cleanTable !== '' ? $cleanTable : 'static') . ':' . $cleanCol . ':' . $cleanId;

        $alreadyLiked = !empty($_SESSION['_oneweb_reacted'][$reactKey]);
        $newCount = max(0, $fallbackBase);

        if ($cleanTable !== '' && is_numeric($cleanId)) {
            $row = Database::query($cleanTable, 'id = ' . (int)$cleanId, null, null, null, true);
            if ($row) {
                $rowArr = (array)$row;
                $current = isset($rowArr[$cleanCol]) && is_numeric($rowArr[$cleanCol]) ? (int)$rowArr[$cleanCol] : 0;
                $newCount = $alreadyLiked ? max(0, $current - 1) : ($current + 1);
                Database::update($cleanTable, [$cleanCol => $newCount], 'id = ' . (int)$cleanId);
            }
        } else {
            $current = $_SESSION['_oneweb_static_react_counts'][$reactKey] ?? $fallbackBase;
            $newCount = $alreadyLiked ? max(0, (int)$current - 1) : ((int)$current + 1);
            $_SESSION['_oneweb_static_react_counts'][$reactKey] = $newCount;
        }

        if ($alreadyLiked) {
            unset($_SESSION['_oneweb_reacted'][$reactKey]);
            $liked = false;
        } else {
            $_SESSION['_oneweb_reacted'][$reactKey] = true;
            $liked = true;
        }

        return [
            'liked' => $liked,
            'count' => $newCount,
            'key'   => $reactKey,
        ];
    }

    public static function getReactionState(string $table, string $id, string $column = 'likes', int $fallbackBase = 0): array
    {
        self::ensureSession();
        $cleanTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $cleanCol = preg_replace('/[^a-zA-Z0-9_]/', '', $column) ?: 'likes';
        $reactKey = ($cleanTable !== '' ? $cleanTable : 'static') . ':' . $cleanCol . ':' . trim($id);
        $liked = !empty($_SESSION['_oneweb_reacted'][$reactKey]);

        $count = $fallbackBase;
        if ($cleanTable === '' && isset($_SESSION['_oneweb_static_react_counts'][$reactKey])) {
            $count = (int)$_SESSION['_oneweb_static_react_counts'][$reactKey];
        }

        return ['liked' => $liked, 'count' => max(0, $count), 'key' => $reactKey];
    }

    public static function recordView(string $table, mixed $id, string $column = 'views'): ?int
    {
        self::ensureSession();
        $cleanTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $cleanCol = preg_replace('/[^a-zA-Z0-9_]/', '', $column) ?: 'views';
        if ($cleanTable === '' || !is_numeric($id)) {
            return null;
        }

        $intId = (int)$id;
        $viewKey = $cleanTable . ':' . $intId;
        $row = Database::query($cleanTable, 'id = ' . $intId, null, null, null, true);
        if (!$row) {
            return null;
        }

        $rowArr = (array)$row;
        $current = isset($rowArr[$cleanCol]) && is_numeric($rowArr[$cleanCol]) ? (int)$rowArr[$cleanCol] : 0;

        if (!isset($_SESSION['_oneweb_viewed'][$viewKey])) {
            $current++;
            Database::update($cleanTable, [$cleanCol => $current], 'id = ' . $intId);
            $_SESSION['_oneweb_viewed'][$viewKey] = true;
        }

        return $current;
    }

    public static function subscribe(string $table, string $email, string $name = '', string $category = 'general'): array
    {
        $cleanTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table) ?: 'subscribers';
        $cleanEmail = trim(strtolower($email));
        if (!filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Please enter a valid email address.'];
        }

        if (Database::existsValue($cleanTable, 'email', $cleanEmail)) {
            return ['ok' => true, 'already' => true, 'message' => 'You are already subscribed!'];
        }

        $inserted = Database::insert($cleanTable, [
            'email'    => $cleanEmail,
            'name'     => trim($name),
            'category' => trim($category) ?: 'general',
            'status'   => 'active',
        ]);

        if (!$inserted) {
            return ['ok' => false, 'message' => 'Could not save subscription.'];
        }

        return ['ok' => true, 'already' => false, 'message' => 'Subscribed successfully!'];
    }

    public static function readingTime(string $text, int $wpm = 200): string
    {
        $plain = trim(strip_tags($text));
        if ($plain === '') {
            return '1 min read';
        }
        $words = preg_split('/\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY);
        $count = is_array($words) ? count($words) : 0;
        $mins = max(1, (int)ceil($count / max(60, $wpm)));
        return $mins . ' min read';
    }

    public static function excerpt(string $html, int $length = 160): string
    {
        $plain = trim((string)preg_replace('/\s+/u', ' ', strip_tags($html)));
        if ($plain === '' || mb_strlen($plain, 'UTF-8') <= $length) {
            return $plain;
        }
        $cut = mb_substr($plain, 0, max(10, $length), 'UTF-8');
        $lastSpace = mb_strrpos($cut, ' ', 0, 'UTF-8');
        if ($lastSpace !== false && $lastSpace > (int)($length * 0.6)) {
            $cut = mb_substr($cut, 0, $lastSpace, 'UTF-8');
        }
        return rtrim($cut, ".,;:- ") . '...';
    }

    public static function timeAgo(mixed $dateInput): string
    {
        if (empty($dateInput)) {
            return '';
        }
        $ts = is_numeric($dateInput) ? (int)$dateInput : strtotime((string)$dateInput);
        if (!$ts) {
            return (string)$dateInput;
        }
        $diff = time() - $ts;
        if ($diff < 0) {
            return date('d M, Y', $ts);
        }
        if ($diff < 60) {
            return 'Just now';
        }
        if ($diff < 3600) {
            return (int)floor($diff / 60) . 'm ago';
        }
        if ($diff < 86400) {
            return (int)floor($diff / 3600) . 'h ago';
        }
        if ($diff < 2592000) {
            return (int)floor($diff / 86400) . 'd ago';
        }
        return date('d M, Y', $ts);
    }

    public static function sanitizeRichHtml(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        if (!class_exists(\DOMDocument::class)) {
            return nl2br(htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8'));
        }

        $prev = libxml_use_internal_errors(true);
        $doc = new \DOMDocument();
        $wrapped = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body><div id="__ow_root">' . $html . '</div></body></html>';
        $doc->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $doc->getElementById('__ow_root');
        if (!$root) {
            return nl2br(htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8'));
        }

        $allowed = ['p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'h2', 'h3', 'h4', 'blockquote', 'pre', 'code', 'ul', 'ol', 'li', 'a', 'img', 'hr', 'div', 'span'];
        $dropCompletely = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'form', 'input', 'textarea', 'button', 'meta', 'link'];

        self::sanitizeDomNode($root, $allowed, $dropCompletely);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
        return $out;
    }

    private static function sanitizeDomNode(\DOMNode $node, array $allowed, array $dropCompletely): void
    {
        $children = [];
        foreach ($node->childNodes as $c) {
            $children[] = $c;
        }

        foreach ($children as $child) {
            if ($child->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }
            $tag = strtolower($child->nodeName);
            if (in_array($tag, $dropCompletely, true)) {
                $node->removeChild($child);
                continue;
            }

            self::sanitizeDomNode($child, $allowed, $dropCompletely);

            if (!in_array($tag, $allowed, true)) {
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }

            /** @var \DOMElement $child */
            $attrNames = [];
            foreach ($child->attributes as $attr) {
                $attrNames[] = $attr->nodeName;
            }
            foreach ($attrNames as $aName) {
                $aLower = strtolower($aName);
                if ($tag === 'a' && $aLower === 'href') {
                    $href = trim((string)$child->getAttribute($aName));
                    $okProto = str_starts_with($href, '/') || str_starts_with($href, '#') || preg_match('/^https?:\/\//i', $href);
                    if (!$okProto) {
                        $child->removeAttribute($aName);
                    }
                } elseif ($tag === 'a' && $aLower === 'target') {
                    if ($child->getAttribute($aName) !== '_blank') {
                        $child->removeAttribute($aName);
                    } else {
                        $child->setAttribute('rel', 'noopener noreferrer');
                    }
                } elseif ($tag === 'img' && $aLower === 'src') {
                    $src = trim((string)$child->getAttribute($aName));
                    $okSrc = str_starts_with($src, '/') || preg_match('/^https?:\/\//i', $src);
                    if (!$okSrc) {
                        $child->removeAttribute($aName);
                    }
                } elseif ($tag === 'img' && $aLower === 'alt') {
                    // Preserve safe alt attribute
                } else {
                    $child->removeAttribute($aName);
                }
            }
        }
    }

    public static function publishDue(string $table = 'posts'): int
    {
        $cleanTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table) ?: 'posts';
        $published = 0;
        try {
            $rows = Database::query($cleanTable, 'status = "scheduled"', 'id asc', 200);
            $now = time();
            foreach ($rows as $row) {
                $r = (array)$row;
                $pubAt = trim((string)($r['published_at'] ?? ''));
                if ($pubAt === '') continue;
                $ts = is_numeric($pubAt) ? (int)$pubAt : strtotime($pubAt);
                if ($ts && $ts <= $now && !empty($r['id'])) {
                    if (Database::update($cleanTable, ['status' => 'published'], 'id = ' . (int)$r['id'])) {
                        $published++;
                    }
                }
            }
        } catch (\Throwable $e) {
            return 0;
        }
        return $published;
    }
}
