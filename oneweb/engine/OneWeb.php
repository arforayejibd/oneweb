<?php

namespace OneWeb\Engine;

class OneWeb {
    public const VERSION = '2.0.0';
    private static array $config = [];
    private static ?string $rootDir = null;

    public static function getRootDir(): string {
        if (self::$rootDir === null) {
            $normalizedPath = str_replace('\\', '/', __DIR__);
            if (strpos($normalizedPath, '/vendor/arforayejibd/oneweb/') !== false) {
                $parts = explode('/vendor/arforayejibd/oneweb/', $normalizedPath);
                self::$rootDir = $parts[0];
            } else {
                self::$rootDir = dirname(__DIR__, 2);
            }
        }
        return self::$rootDir;
    }

    public static function boot(array $config): void {
        self::$config = $config;
        if (!empty($config['timezone'])) {
            @date_default_timezone_set((string)$config['timezone']);
        }
        Database::init($config['db'] ?? $config);
        if ($config['handle_forms'] ?? true) {
            FormHandler::handlePostRequest();
        }
    }

    /**
     * Resolve a request URI path to a .one template and extract dynamic route parameters e.g. /blog/[slug].one.
     *
     * @return array{found: bool, view: ?string, params: array<string, string>, status: int}
     */
    public static function resolveRoute(string $rootDir, string $requestUri): array {
        $requestPath = parse_url($requestUri, PHP_URL_PATH) ?: '/';
        $cleanPath = trim($requestPath, '/');
        $publicDir = rtrim($rootDir, '/\\') . '/public';

        if ($cleanPath === '' || $cleanPath === 'index.php') {
            $index = $publicDir . '/index.one';
            return [
                'found'  => file_exists($index),
                'view'   => file_exists($index) ? $index : null,
                'params' => [],
                'status' => file_exists($index) ? 200 : 404,
            ];
        }

        // Normalize optional .one suffix cleanly
        $cleanNoExt = preg_replace('/\.one$/i', '', $cleanPath);
        $segments = array_values(array_filter(explode('/', $cleanNoExt), fn($s) => $s !== ''));

        // Reject hidden/internal segments or traversal attempts
        foreach ($segments as $seg) {
            if ($seg === '..' || $seg === '.' || str_starts_with($seg, '.')) {
                return ['found' => false, 'view' => null, 'params' => [], 'status' => 404];
            }
        }

        $firstSeg = strtolower($segments[0] ?? '');
        if (in_array($firstSeg, ['includes', 'layouts', 'components'], true)) {
            return ['found' => false, 'view' => null, 'params' => [], 'status' => 404];
        }

        // 1. Direct static file matches
        $directCandidates = [
            $publicDir . '/' . $cleanNoExt . '.one',
            $publicDir . '/' . $cleanNoExt . '/index.one',
            rtrim($rootDir, '/\\') . '/views/' . $cleanNoExt . '.one',
        ];
        foreach ($directCandidates as $candidate) {
            if (file_exists($candidate) && !is_dir($candidate)) {
                return [
                    'found'  => true,
                    'view'   => $candidate,
                    'params' => [],
                    'status' => 200,
                ];
            }
        }

        // 2. Dynamic parameterized route matching e.g. public/blog/[slug].one or public/users/[id]/edit.one
        $params = [];
        $matched = self::matchDynamicRoute($publicDir, $segments, 0, $params);
        if ($matched !== null) {
            return [
                'found'  => true,
                'view'   => $matched,
                'params' => $params,
                'status' => 200,
            ];
        }

        // 3. 404 Not Found
        $custom404 = $publicDir . '/404.one';
        return [
            'found'  => false,
            'view'   => file_exists($custom404) ? $custom404 : null,
            'params' => [],
            'status' => 404,
        ];
    }

    private static function matchDynamicRoute(string $currentDir, array $segments, int $index, array &$params): ?string {
        if (!is_dir($currentDir)) {
            return null;
        }

        $seg = $segments[$index];
        $isLast = ($index === count($segments) - 1);

        if ($isLast) {
            // Exact file
            $exactFile = $currentDir . '/' . $seg . '.one';
            if (file_exists($exactFile) && !is_dir($exactFile)) {
                return $exactFile;
            }
            // Directory index.one
            $dirIndex = $currentDir . '/' . $seg . '/index.one';
            if (file_exists($dirIndex) && !is_dir($dirIndex)) {
                return $dirIndex;
            }
        } else {
            // Exact directory traversal
            $exactDir = $currentDir . '/' . $seg;
            if (is_dir($exactDir)) {
                $res = self::matchDynamicRoute($exactDir, $segments, $index + 1, $params);
                if ($res !== null) return $res;
            }
        }

        // Scan for [param].one or [param]/ directory
        $entries = @scandir($currentDir);
        if (!$entries) return null;

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') continue;

            if ($isLast && preg_match('/^\[([a-zA-Z_][a-zA-Z0-9_]*)\]\.one$/', $entry, $m)) {
                $params[$m[1]] = $seg;
                return $currentDir . '/' . $entry;
            }

            if (is_dir($currentDir . '/' . $entry) && preg_match('/^\[([a-zA-Z_][a-zA-Z0-9_]*)\]$/', $entry, $m)) {
                $nestedParams = $params;
                $nestedParams[$m[1]] = $seg;
                if ($isLast) {
                    $dynIndex = $currentDir . '/' . $entry . '/index.one';
                    if (file_exists($dynIndex) && !is_dir($dynIndex)) {
                        $params = $nestedParams;
                        return $dynIndex;
                    }
                } else {
                    $res = self::matchDynamicRoute($currentDir . '/' . $entry, $segments, $index + 1, $nestedParams);
                    if ($res !== null) {
                        $params = $nestedParams;
                        return $res;
                    }
                }
            }
        }

        return null;
    }

    public static function render(string $viewPath, array $context = []): string {
        if (!file_exists($viewPath)) {
            return "<div style='color:#991b1b; font-family:sans-serif; padding:2rem;'>
                <h2>OneWeb Engine Error</h2>
                <p>Template file not found: <strong>" . htmlspecialchars($viewPath) . "</strong></p>
            </div>";
        }

        $viewsDir = self::$config['views_dir'] ?? dirname($viewPath);
        $cacheDir = self::getRootDir() . '/oneweb/cache';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0777, true);
        }

        $fileMtime = filemtime($viewPath);
        $cacheKey = md5(self::VERSION . '_' . $viewPath . '_' . $fileMtime);
        $cacheFile = $cacheDir . '/' . $cacheKey . '.ast';

        $debug = self::$config['debug'] ?? true;

        if (!$debug && file_exists($cacheFile)) {
            $ast = unserialize(file_get_contents($cacheFile));
        } else {
            $source = file_get_contents($viewPath);
            $tokens = Lexer::tokenize($source);
            $ast = Parser::parse($tokens);
            if (!$debug) {
                @file_put_contents($cacheFile, serialize($ast), LOCK_EX);
            }
        }

        $renderer = new Renderer($viewsDir);
        $output = $renderer->renderNodes($ast, $context);

        if ($renderer->isJsonResponse()) {
            return $output;
        }

        return self::injectEngineAssets($output);
    }

    private static function injectEngineAssets(string $html): string {
        $trimmed = ltrim($html);
        if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
            return $html;
        }
        if (strpos($html, 'cdn.tailwindcss.com') !== false) {
            return $html;
        }

        $assets = "    <script src=\"https://cdn.tailwindcss.com\"></script>\n"
                . "    <script>\n"
                . "        tailwind.config = {\n"
                . "            theme: {\n"
                . "                extend: {\n"
                . "                    fontFamily: {\n"
                . "                        sans: ['Plus Jakarta Sans', 'Inter', 'system-ui', 'sans-serif'],\n"
                . "                        mono: ['Fira Code', 'monospace'],\n"
                . "                    },\n"
                . "                }\n"
                . "            }\n"
                . "        };\n"
                . "    </script>\n"
                . "    <link rel=\"stylesheet\" href=\"https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css\">\n"
                . "    <link rel=\"preconnect\" href=\"https://fonts.googleapis.com\">\n"
                . "    <link rel=\"preconnect\" href=\"https://fonts.gstatic.com\" crossorigin>\n"
                . "    <link href=\"https://fonts.googleapis.com/css2?family=Fira+Code:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap\" rel=\"stylesheet\">\n"
                . "    <style>\n"
                . "        body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; background-color: #ffffff; color: #0f172a; min-height: 100vh; }\n"
                . "    </style>\n";

        $spaScript = "<script>\n"
                   . "document.addEventListener('DOMContentLoaded', () => {\n"
                   . "    // Declarative HTML Client State Runtime (one-state, one-click, one-text, one-value, one-model, one-show, one-disabled)\n"
                   . "    function evalExpr(state, expr) {\n"
                   . "        try {\n"
                   . "            return (new Function('state', 'with (state) { return (' + expr + '); }'))(state);\n"
                   . "        } catch (e) { return undefined; }\n"
                   . "    }\n"
                   . "    function execAction(state, code, evt) {\n"
                   . "        try {\n"
                   . "            (new Function('state', '\$event', 'with (state) { ' + code + '; }'))(state, evt);\n"
                   . "        } catch (e) {}\n"
                   . "    }\n"
                   . "    function renderStateScope(root) {\n"
                   . "        const scope = root.__oneScope;\n"
                   . "        if (!scope) return;\n"
                   . "        const st = scope.state;\n"
                   . "        const nodes = [root, ...root.querySelectorAll('[one-text],[one-value],[one-model],[one-show],[one-disabled]')];\n"
                   . "        nodes.forEach(el => {\n"
                   . "            if (el !== root && el.closest('[one-state]') !== root) return;\n"
                   . "            if (el.hasAttribute('one-text')) {\n"
                   . "                const v = evalExpr(st, el.getAttribute('one-text'));\n"
                   . "                el.textContent = v === undefined || v === null ? '' : String(v);\n"
                   . "            }\n"
                   . "            if (el.hasAttribute('one-value')) {\n"
                   . "                const v = evalExpr(st, el.getAttribute('one-value'));\n"
                   . "                el.value = v === undefined || v === null ? '' : String(v);\n"
                   . "            }\n"
                   . "            if (el.hasAttribute('one-model')) {\n"
                   . "                const k = el.getAttribute('one-model');\n"
                   . "                if (el.type === 'checkbox') el.checked = !!st[k];\n"
                   . "                else if (el.value !== String(st[k] ?? '')) el.value = st[k] ?? '';\n"
                   . "            }\n"
                   . "            if (el.hasAttribute('one-show')) {\n"
                   . "                const vis = !!evalExpr(st, el.getAttribute('one-show'));\n"
                   . "                el.style.display = vis ? '' : 'none';\n"
                   . "            }\n"
                   . "            if (el.hasAttribute('one-disabled')) {\n"
                   . "                el.disabled = !!evalExpr(st, el.getAttribute('one-disabled'));\n"
                   . "            }\n"
                   . "        });\n"
                   . "    }\n"
                   . "    function mountOneState(container = document) {\n"
                   . "        container.querySelectorAll('[one-state]').forEach(root => {\n"
                   . "            if (!root.__oneScope) {\n"
                   . "                const raw = (root.getAttribute('one-state') || '').trim();\n"
                   . "                let initObj = {};\n"
                   . "                try {\n"
                   . "                    initObj = raw.startsWith('{') ? JSON.parse(raw) : (new Function('return ({ ' + raw + ' })'))();\n"
                   . "                } catch (e) { initObj = {}; }\n"
                   . "                root.__oneScope = { state: initObj };\n"
                   . "            }\n"
                   . "            renderStateScope(root);\n"
                   . "        });\n"
                   . "    }\n"
                   . "    mountOneState();\n"
                   . "    document.addEventListener('oneweb:navigated', () => mountOneState());\n\n"
                   . "    document.addEventListener('click', e => {\n"
                   . "        const actEl = e.target.closest('[one-click]');\n"
                   . "        if (actEl) {\n"
                   . "            const root = actEl.closest('[one-state]');\n"
                   . "            if (root && root.__oneScope) {\n"
                   . "                execAction(root.__oneScope.state, actEl.getAttribute('one-click'), e);\n"
                   . "                renderStateScope(root);\n"
                   . "            }\n"
                   . "        }\n"
                   . "    });\n\n"
                   . "    function handleModelUpdate(e) {\n"
                   . "        const mEl = e.target.closest('[one-model]');\n"
                   . "        if (!mEl) return;\n"
                   . "        const root = mEl.closest('[one-state]');\n"
                   . "        if (!root || !root.__oneScope) return;\n"
                   . "        const key = mEl.getAttribute('one-model');\n"
                   . "        root.__oneScope.state[key] = mEl.type === 'checkbox' ? mEl.checked : (mEl.type === 'number' && mEl.value !== '' ? Number(mEl.value) : mEl.value);\n"
                   . "        renderStateScope(root);\n"
                   . "    }\n"
                   . "    document.addEventListener('input', handleModelUpdate);\n"
                   . "    document.addEventListener('change', handleModelUpdate);\n\n"
                   . "    function showToast(msg, ok = true) {\n"
                   . "        const old = document.getElementById('oneweb-toast');\n"
                   . "        if (old) old.remove();\n"
                   . "        const el = document.createElement('div');\n"
                   . "        el.id = 'oneweb-toast';\n"
                   . "        el.className = 'fixed top-5 right-5 z-50 flex items-center gap-3 px-4 py-3 rounded-xl border shadow-lg text-sm font-medium ' + (ok ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-red-200 bg-red-50 text-red-900');\n"
                   . "        el.textContent = msg;\n"
                   . "        document.body.appendChild(el);\n"
                   . "        setTimeout(() => { el.style.opacity = '0'; setTimeout(() => el.remove(), 300); }, 3500);\n"
                   . "    }\n\n"
                   . "    function swapSelector(url, selector, push = false) {\n"
                   . "        return fetch(url).then(r => r.text()).then(html => {\n"
                   . "            const doc = new DOMParser().parseFromString(html, 'text/html');\n"
                   . "            const fresh = doc.querySelector(selector);\n"
                   . "            const cur = document.querySelector(selector);\n"
                   . "            if (fresh && cur) {\n"
                   . "                cur.innerHTML = fresh.innerHTML;\n"
                   . "                document.dispatchEvent(new CustomEvent('oneweb:navigated'));\n"
                   . "            }\n"
                   . "            if (push) history.replaceState({}, '', url);\n"
                   . "        });\n"
                   . "    }\n\n"
                   . "    // Modal open / close & backdrop dismiss\n"
                   . "    document.addEventListener('click', e => {\n"
                   . "        const opener = e.target.closest('[data-oneweb-open]');\n"
                   . "        if (opener) {\n"
                   . "            const m = document.getElementById(opener.getAttribute('data-oneweb-open'));\n"
                   . "            if (m) m.classList.remove('hidden');\n"
                   . "            return;\n"
                   . "        }\n"
                   . "        const closer = e.target.closest('[data-oneweb-close]');\n"
                   . "        if (closer) {\n"
                   . "            const m = document.getElementById(closer.getAttribute('data-oneweb-close'));\n"
                   . "            if (m) m.classList.add('hidden');\n"
                   . "            return;\n"
                   . "        }\n"
                   . "        if (e.target.matches('[data-oneweb-modal]')) {\n"
                   . "            e.target.classList.add('hidden');\n"
                   . "        }\n"
                   . "    });\n\n"
                   . "    // AJAX Form Submissions (<form @insert=... ajax target=\"#list\" reset>)\n"
                   . "    document.addEventListener('submit', e => {\n"
                   . "        const form = e.target.closest('form[data-oneweb-ajax=\"1\"]');\n"
                   . "        if (!form) return;\n"
                   . "        e.preventDefault();\n"
                   . "        const fd = new FormData(form);\n"
                   . "        fetch(location.href, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })\n"
                   . "            .then(r => r.json())\n"
                   . "            .then(data => {\n"
                   . "                if (data.checkout_url) { window.location.href = data.checkout_url; return; }\n"
                   . "                showToast(data.message || (data.ok ? 'Saved!' : 'Error'), !!data.ok);\n"
                   . "                if (data.ok) {\n"
                   . "                    if (form.getAttribute('data-oneweb-reset') === '1') form.reset();\n"
                   . "                    const tgt = form.getAttribute('data-oneweb-target') || 'main';\n"
                   . "                    swapSelector(location.href, tgt);\n"
                   . "                }\n"
                   . "            })\n"
                   . "            .catch(() => showToast('Request failed.', false));\n"
                   . "    });\n\n"
                   . "    // Debounced Live Search Inputs (<one-input name=\"q\" live-target=\"#results\" />)\n"
                   . "    let liveTimer = null;\n"
                   . "    document.addEventListener('input', e => {\n"
                   . "        const inp = e.target.closest('[data-oneweb-live]');\n"
                   . "        if (!inp) return;\n"
                   . "        const tgt = inp.getAttribute('data-oneweb-live');\n"
                   . "        const param = inp.getAttribute('name') || 'q';\n"
                   . "        clearTimeout(liveTimer);\n"
                   . "        liveTimer = setTimeout(() => {\n"
                   . "            const u = new URL(location.href);\n"
                   . "            if (inp.value) u.searchParams.set(param, inp.value); else u.searchParams.delete(param);\n"
                   . "            u.searchParams.delete('page');\n"
                   . "            swapSelector(u.pathname + u.search, tgt, true);\n"
                   . "        }, 250);\n"
                   . "    });\n\n"
                   . "    if (!document.querySelector('main')) return;\n"
                   . "    const pBar = document.createElement('div');\n"
                   . "    pBar.id = 'oneweb-progress';\n"
                   . "    pBar.style.cssText = 'position:fixed;top:0;left:0;height:3px;width:0%;background:linear-gradient(90deg,#2563eb,#6366f1);z-index:9999;transition:width 0.3s ease, opacity 0.3s ease;opacity:0;';\n"
                   . "    document.body.appendChild(pBar);\n\n"
                   . "    function loadPage(url, push = true) {\n"
                   . "        pBar.style.opacity = '1';\n"
                   . "        pBar.style.width = '40%';\n"
                   . "        fetch(url)\n"
                   . "            .then(res => {\n"
                   . "                if (!res.ok) throw new Error('HTTP ' + res.status);\n"
                   . "                return res.text();\n"
                   . "            })\n"
                   . "            .then(html => {\n"
                   . "                const parser = new DOMParser();\n"
                   . "                const doc = parser.parseFromString(html, 'text/html');\n"
                   . "                const newMain = doc.querySelector('main');\n"
                   . "                const currentMain = document.querySelector('main');\n"
                   . "                if (!newMain || !currentMain) {\n"
                   . "                    window.location.href = url;\n"
                   . "                    return;\n"
                   . "                }\n"
                   . "                pBar.style.width = '90%';\n"
                   . "                if (doc.title) document.title = doc.title;\n"
                   . "                currentMain.style.opacity = '0';\n"
                   . "                setTimeout(() => {\n"
                   . "                    currentMain.innerHTML = newMain.innerHTML;\n"
                   . "                    const scripts = currentMain.querySelectorAll('script');\n"
                   . "                    scripts.forEach(s => {\n"
                   . "                        const ns = document.createElement('script');\n"
                   . "                        Array.from(s.attributes).forEach(a => ns.setAttribute(a.name, a.value));\n"
                   . "                        ns.appendChild(document.createTextNode(s.innerHTML));\n"
                   . "                        s.parentNode.replaceChild(ns, s);\n"
                   . "                    });\n"
                   . "                    document.dispatchEvent(new CustomEvent('oneweb:navigated'));\n"
                   . "                    currentMain.style.opacity = '1';\n"
                   . "                }, 100);\n"
                   . "                if (push) history.pushState({}, '', url);\n"
                   . "                pBar.style.width = '100%';\n"
                   . "                setTimeout(() => { pBar.style.opacity = '0'; pBar.style.width = '0%'; }, 200);\n"
                   . "                if (url.includes('#')) {\n"
                   . "                    const hash = url.split('#')[1];\n"
                   . "                    const target = document.getElementById(hash);\n"
                   . "                    if (target) target.scrollIntoView({ behavior: 'smooth' });\n"
                   . "                } else {\n"
                   . "                    window.scrollTo({ top: 0, behavior: 'smooth' });\n"
                   . "                }\n"
                   . "            })\n"
                   . "            .catch(() => {\n"
                   . "                pBar.style.opacity = '0';\n"
                   . "                window.location.href = url;\n"
                   . "            });\n"
                   . "    }\n\n"
                   . "    document.addEventListener('click', e => {\n"
                   . "        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;\n"
                   . "        const link = e.target.closest('a');\n"
                   . "        if (!link) return;\n"
                   . "        const pageTarget = link.getAttribute('data-oneweb-page-target');\n"
                   . "        if (pageTarget) {\n"
                   . "            e.preventDefault();\n"
                   . "            swapSelector(link.getAttribute('href'), pageTarget, true);\n"
                   . "            return;\n"
                   . "        }\n"
                   . "        if (link.hasAttribute('download') || link.hasAttribute('data-no-spa') || link.getAttribute('target') === '_blank') return;\n"
                   . "        const href = link.getAttribute('href');\n"
                   . "        if (!href || href.startsWith('#') || href.startsWith('/_oneweb/') || href.startsWith('http') || href.startsWith('//') || href.startsWith('mailto:') || href.startsWith('tel:') || href.startsWith('javascript:')) return;\n"
                   . "        if (/\\.(png|jpe?g|gif|webp|svg|pdf|zip|csv|docx?|xlsx?)$/i.test(href.split('?')[0])) return;\n"
                   . "        e.preventDefault();\n"
                   . "        loadPage(href);\n"
                   . "    });\n\n"
                   . "    window.addEventListener('popstate', () => {\n"
                   . "        loadPage(location.pathname + location.search + location.hash, false);\n"
                   . "    });\n"
                   . "});\n"
                   . "</script>\n";

        $headPos = stripos($html, '</head>');
        if ($headPos !== false) {
            $html = substr_replace($html, "{$assets}</head>", $headPos, 7);
        } else {
            $html = $assets . $html;
        }

        $bodyPos = stripos($html, '</body>');
        if ($bodyPos !== false) {
            $html = substr_replace($html, "{$spaScript}</body>", $bodyPos, 7);
        } else {
            $html .= $spaScript;
        }

        return $html;
    }
}
