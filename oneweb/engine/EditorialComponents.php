<?php

namespace OneWeb\Engine;

class EditorialComponents
{
    public static function has(string $cleanName): bool
    {
        return in_array($cleanName, [
            'ticker', 'hero-post', 'post', 'blog-feed', 'byline', 'article',
            'share', 'like', 'bookmark', 'bookmark-badge',
            'comments', 'newsletter', 'trending', 'tags', 'author-box',
            'editor', 'image-picker', 'chart', 'export', 'seo', 'rss', 'sitemap'
        ], true);
    }

    public static function render(string $name, array $attributes, string $childrenHtml, array $context = []): string
    {
        $customClass = trim((string)($attributes['class'] ?? ''));
        $unstyled = self::isTruthy($attributes['unstyled'] ?? false);

        return match ($name) {
            'ticker'         => self::renderTicker($attributes, $customClass, $unstyled),
            'hero-post'      => self::renderHeroPost($attributes, $childrenHtml, $customClass, $unstyled),
            'post'           => self::renderPost($attributes, $childrenHtml, $customClass, $unstyled),
            'blog-feed'      => self::renderBlogFeed($attributes, $customClass, $unstyled, $context),
            'byline'         => self::renderByline($attributes, $customClass, $unstyled),
            'article'        => self::renderArticle($attributes, $childrenHtml, $customClass, $unstyled),
            'share'          => self::renderShare($attributes, $customClass, $unstyled),
            'like'           => self::renderLike($attributes, $customClass, $unstyled),
            'bookmark'       => self::renderBookmark($attributes, $customClass, $unstyled),
            'bookmark-badge' => self::renderBookmarkBadge($attributes, $customClass, $unstyled),
            'comments'       => self::renderComments($attributes, $customClass, $unstyled, $context),
            'newsletter'     => self::renderNewsletter($attributes, $customClass, $unstyled),
            'trending'       => self::renderTrending($attributes, $customClass, $unstyled),
            'tags'           => self::renderTags($attributes, $customClass, $unstyled),
            'author-box'     => self::renderAuthorBox($attributes, $customClass, $unstyled),
            'editor'         => self::renderEditor($attributes, $childrenHtml, $customClass, $unstyled, $context),
            'image-picker'   => self::renderImagePicker($attributes, $customClass, $unstyled, $context),
            'chart'          => self::renderChart($attributes, $customClass, $unstyled),
            'export'         => self::renderExport($attributes, $customClass, $unstyled),
            'seo'            => self::renderSeo($attributes),
            'rss'            => self::renderRss($attributes),
            'sitemap'        => self::renderSitemap($attributes),
            default          => '',
        };
    }

    private static function renderTicker(array $attrs, string $customClass, bool $unstyled): string
    {
        $label = self::e($attrs['label'] ?? 'Breaking News');
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['table'] ?? ''));
        $limit = isset($attrs['limit']) && is_numeric($attrs['limit']) ? max(1, (int)$attrs['limit']) : 8;
        $where = (string)($attrs['where'] ?? '');
        $order = (string)($attrs['order'] ?? 'id desc');
        $hrefPrefix = (string)($attrs['href-prefix'] ?? '/article/');
        $rawItems = (string)($attrs['items'] ?? '');

        $headlines = [];
        if ($table !== '') {
            $rows = self::safeQuery($table, $where !== '' ? $where : null, $order, $limit);
            foreach ($rows as $row) {
                $r = (array)$row;
                $slug = (string)($r['slug'] ?? $r['id'] ?? '');
                $headlines[] = [
                    'title' => (string)($r['title'] ?? 'Update'),
                    'href'  => rtrim($hrefPrefix, '/') . '/' . ltrim($slug, '/'),
                ];
            }
        } elseif ($rawItems !== '') {
            foreach (array_filter(array_map('trim', explode('|', $rawItems))) as $itemText) {
                $headlines[] = ['title' => $itemText, 'href' => ''];
            }
        }

        if (empty($headlines)) {
            return '';
        }

        $wrapCls = $unstyled
            ? $customClass
            : trim("flex items-center gap-3 px-4 py-2.5 rounded-xl bg-gray-900 text-white text-sm overflow-hidden {$customClass}");
        $badgeCls = self::e($attrs['badge-class'] ?? ($unstyled ? '' : 'shrink-0 inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-rose-600 text-white text-xs font-bold uppercase tracking-wider'));
        $linkCls = $unstyled ? '' : 'hover:underline text-gray-100 whitespace-nowrap';

        $itemsHtml = '';
        foreach ($headlines as $i => $h) {
            if ($i > 0) {
                $itemsHtml .= '<span class="text-gray-500 mx-3 select-none">&bull;</span>';
            }
            $t = self::e($h['title']);
            if ($h['href'] !== '') {
                $href = self::e($h['href']);
                $itemsHtml .= "<a href=\"{$href}\" class=\"{$linkCls}\">{$t}</a>";
            } else {
                $itemsHtml .= "<span class=\"whitespace-nowrap\">{$t}</span>";
            }
        }

        return "<div class=\"{$wrapCls}\" role=\"region\" aria-label=\"{$label}\">\n"
             . "  <span class=\"{$badgeCls}\"><span class=\"w-1.5 h-1.5 rounded-full bg-white animate-pulse\"></span>{$label}</span>\n"
             . "  <div class=\"flex items-center overflow-x-auto no-scrollbar text-xs sm:text-sm\">{$itemsHtml}</div>\n"
             . "</div>";
    }

    private static function renderBlogFeed(array $attrs, string $customClass, bool $unstyled, array $context): string
    {
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['table'] ?? 'posts')) ?: 'posts';
        $status = trim((string)($attrs['status'] ?? 'published'));
        $perPage = isset($attrs['per-page']) && is_numeric($attrs['per-page']) ? max(1, (int)$attrs['per-page']) : 6;
        $cols = (string)($attrs['cols'] ?? '2');
        $showHero = !isset($attrs['hero']) || self::isTruthy($attrs['hero']);
        $catCol = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['category-col'] ?? 'category')) ?: 'category';
        $searchCols = array_values(array_filter(array_map(
            fn($c) => preg_replace('/[^a-zA-Z0-9_.]/', '', trim($c)),
            explode(',', (string)($attrs['search-in'] ?? 'title,excerpt,content,author'))
        )));
        $trendingLimit = isset($attrs['trending-limit']) && is_numeric($attrs['trending-limit']) ? (int)$attrs['trending-limit'] : 5;
        $showSidebar = !isset($attrs['sidebar']) || self::isTruthy($attrs['sidebar']);
        $feedId = htmlspecialchars((string)($attrs['id'] ?? 'blog-feed'), ENT_QUOTES, 'UTF-8');
        $emptyText = self::e($attrs['empty'] ?? 'No published articles match your filter yet.');

        $reqQ = trim((string)($context['request']['q'] ?? $_GET['q'] ?? ''));
        $reqCat = trim((string)($context['request']['category'] ?? $_GET['category'] ?? ''));
        $reqPage = max(1, (int)($context['request']['page'] ?? $_GET['page'] ?? 1));

        $whereParts = [];
        $params = [];
        if ($status !== '') {
            $whereParts[] = 'status = :owbf_st';
            $params[':owbf_st'] = $status;
        }
        if ($reqCat !== '') {
            $whereParts[] = "{$catCol} = :owbf_cat";
            $params[':owbf_cat'] = $reqCat;
        }
        if ($reqQ !== '' && !empty($searchCols)) {
            $orParts = [];
            foreach ($searchCols as $idx => $sCol) {
                $k = ':owbf_s' . $idx;
                $orParts[] = "{$sCol} LIKE {$k}";
                $params[$k] = '%' . $reqQ . '%';
            }
            $whereParts[] = '(' . implode(' OR ', $orParts) . ')';
        }
        $finalWhere = !empty($whereParts) ? implode(' AND ', $whereParts) : null;

        try {
            $pageRes = Database::queryOptions($table, [
                'where'    => $finalWhere,
                'orderBy'  => 'is_featured desc, id desc',
                'paginate' => $perPage,
                'page'     => $reqPage,
            ], $params);
        } catch (\Throwable $e) {
            $pageRes = ['data' => [], 'total' => 0, 'last_page' => 1, 'current_page' => 1];
        }

        $posts = $pageRes['data'] ?? [];
        $hasHeroLead = $showHero && $reqQ === '' && $reqCat === '' && $reqPage === 1 && count($posts) > 0;

        $heroHtml = '';
        $gridPosts = $posts;
        if ($hasHeroLead) {
            $firstArr = (array)$posts[0];
            $heroHtml = self::renderHeroPost([
                'id'        => (string)($firstArr['id'] ?? ''),
                'table'     => $table,
                'title'     => (string)($firstArr['title'] ?? ''),
                'excerpt'   => (string)($firstArr['excerpt'] ?? ''),
                'category'  => (string)($firstArr['category'] ?? ''),
                'author'    => (string)($firstArr['author'] ?? ''),
                'date'      => (string)($firstArr['created_at'] ?? ''),
                'image'     => (string)($firstArr['image'] ?? ''),
                'slug'      => (string)(!empty($firstArr['slug']) ? $firstArr['slug'] : ($firstArr['id'] ?? '')),
                'btn-class' => 'inline-flex items-center gap-2 px-5 py-2.5 rounded-full text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white transition-colors',
            ], '', '', $unstyled) . "\n";
            $gridPosts = array_slice($posts, 1);
        }

        $cardsHtml = '';
        if (!empty($posts)) {
            $postItemsHtml = '';
            foreach ($gridPosts as $pRow) {
                $p = (array)$pRow;
                $postItemsHtml .= self::renderPost([
                    'id'       => (string)($p['id'] ?? ''),
                    'table'    => $table,
                    'title'    => (string)($p['title'] ?? ''),
                    'excerpt'  => (string)($p['excerpt'] ?? ''),
                    'category' => (string)($p['category'] ?? ''),
                    'author'   => (string)($p['author'] ?? ''),
                    'date'     => (string)($p['created_at'] ?? ''),
                    'views'    => (string)($p['views'] ?? '0'),
                    'image'    => (string)($p['image'] ?? ''),
                    'slug'     => (string)(!empty($p['slug']) ? $p['slug'] : ($p['id'] ?? '')),
                ], '', '', $unstyled) . "\n";
            }
            $cardsHtml .= ComponentRegistry::render('grid', ['cols' => $cols, 'gap' => '6'], $postItemsHtml, $context) . "\n";
            $cardsHtml .= "<div class=\"pt-4\">\n" . ComponentRegistry::render('pagination', ['ajax' => 'true', 'target' => "#{$feedId}"], '', ['pagination' => $pageRes]) . "\n</div>\n";
        } else {
            $cardsHtml .= ComponentRegistry::render('card', ['class' => 'text-center py-10'], "<p class=\"text-sm text-neutral-500\">{$emptyText}</p><div class=\"mt-4\">" . ComponentRegistry::render('button', ['href' => '/', 'variant' => 'outline'], 'View All Articles', $context) . "</div>", $context);
        }

        if (!$showSidebar) {
            return "<div id=\"{$feedId}\" class=\"space-y-10 {$customClass}\">\n{$heroHtml}{$cardsHtml}</div>";
        }

        $sidebarHtml = self::renderTrending(['table' => $table, 'where' => 'status = "published"', 'limit' => (string)$trendingLimit, 'title' => 'Most Read'], '', $unstyled) . "\n"
                     . self::renderNewsletter(['table' => 'subscribers', 'title' => 'Morning Briefing', 'subtitle' => 'Get new essays and engineering notes delivered to your inbox.', 'btn-class' => 'px-5 py-2.5 rounded-lg text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white transition-colors cursor-pointer shrink-0'], '', $unstyled);

        return "<div id=\"{$feedId}\" class=\"space-y-10 {$customClass}\">\n"
             . $heroHtml
             . "  <div class=\"grid grid-cols-1 lg:grid-cols-12 gap-8 items-start\">\n"
             . "    <div class=\"lg:col-span-8 space-y-6\">\n{$cardsHtml}    </div>\n"
             . "    <aside class=\"lg:col-span-4 space-y-6\">\n{$sidebarHtml}\n    </aside>\n"
             . "  </div>\n"
             . "</div>";
    }

    private static function renderHeroPost(array $attrs, string $childrenHtml, string $customClass, bool $unstyled): string
    {
        $data = self::resolvePostData($attrs);
        $title = self::e($data['title']);
        $excerpt = self::e($data['excerpt'] !== '' ? $data['excerpt'] : Editorial::excerpt($childrenHtml, 200));
        $category = self::e($data['category']);
        $author = self::e($data['author']);
        $date = self::e($data['date'] !== '' ? date('d M, Y', strtotime($data['date']) ?: time()) : '');
        $readTime = self::e($data['read_time']);
        $image = self::e($data['image']);
        $href = self::e($data['href']);
        $cta = self::e($attrs['button'] ?? 'Read Full Story');

        $wrapCls = $unstyled
            ? $customClass
            : trim("bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-sm grid grid-cols-1 lg:grid-cols-12 {$customClass}");
        $badgeCls = self::e($attrs['badge-class'] ?? ($unstyled ? '' : 'inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold uppercase tracking-wider bg-rose-50 text-rose-700 border border-rose-200'));
        $titleCls = self::e($attrs['title-class'] ?? ($unstyled ? '' : 'text-2xl sm:text-3xl font-extrabold text-gray-900 tracking-tight leading-tight hover:text-blue-700 transition-colors'));
        $btnCls = self::e($attrs['btn-class'] ?? ($unstyled ? '' : 'inline-flex items-center gap-2 px-5 py-2.5 rounded-lg text-sm font-semibold bg-gray-900 hover:bg-blue-700 text-white transition-colors'));

        $mediaHtml = $image !== ''
            ? "<img src=\"{$image}\" alt=\"{$title}\" class=\"w-full h-full min-h-[240px] object-cover\">"
            : "<div class=\"w-full h-full min-h-[240px] bg-gradient-to-br from-slate-100 to-blue-50 flex items-center justify-center text-slate-400\"><i class=\"fa-regular fa-newspaper text-5xl\"></i></div>";

        $html = "<article class=\"{$wrapCls}\">\n";
        if ($href !== '') {
            $html .= "  <a href=\"{$href}\" class=\"lg:col-span-6 block overflow-hidden\">{$mediaHtml}</a>\n";
        } else {
            $html .= "  <div class=\"lg:col-span-6 overflow-hidden\">{$mediaHtml}</div>\n";
        }
        $html .= "  <div class=\"lg:col-span-6 p-6 sm:p-8 flex flex-col justify-between space-y-5\">\n"
               . "    <div class=\"space-y-3\">\n"
               . ($category !== '' ? "      <div><span class=\"{$badgeCls}\">{$category}</span></div>\n" : '')
               . "      <h2 class=\"{$titleCls}\">" . ($href !== '' ? "<a href=\"{$href}\">{$title}</a>" : $title) . "</h2>\n"
               . ($excerpt !== '' ? "      <p class=\"text-gray-600 text-sm sm:text-base leading-relaxed\">{$excerpt}</p>\n" : '')
               . "    </div>\n"
               . "    <div class=\"pt-4 border-t border-gray-100 flex flex-wrap items-center justify-between gap-3\">\n"
               . "      <div class=\"flex flex-wrap items-center gap-3 text-xs text-gray-500\">\n"
               . ($author !== '' ? "        <span class=\"font-semibold text-gray-800\"><i class=\"fa-regular fa-user mr-1\"></i>{$author}</span>\n" : '')
               . ($date !== '' ? "        <span>{$date}</span>\n" : '')
               . ($readTime !== '' ? "        <span>&bull; {$readTime}</span>\n" : '')
               . "      </div>\n"
               . ($href !== '' ? "      <a href=\"{$href}\" class=\"{$btnCls}\">{$cta} <i class=\"fa-solid fa-arrow-right text-xs\"></i></a>\n" : '')
               . "    </div>\n"
               . "  </div>\n"
               . "</article>";
        return $html;
    }

    private static function renderPost(array $attrs, string $childrenHtml, string $customClass, bool $unstyled): string
    {
        $data = self::resolvePostData($attrs, $childrenHtml);
        $layout = strtolower((string)($attrs['layout'] ?? 'card'));
        $showBookmark = !isset($attrs['bookmark']) || self::isTruthy($attrs['bookmark']);
        $title = self::e($data['title']);
        $excerpt = self::e($data['excerpt']);
        $category = self::e($data['category']);
        $author = self::e($data['author']);
        $date = self::e($data['date'] !== '' ? date('d M, Y', strtotime($data['date']) ?: time()) : '');
        $readTime = self::e($data['read_time']);
        $views = $data['views'];
        $image = self::e($data['image']);
        $href = self::e($data['href']);

        $cardCls = self::e($attrs['card-class'] ?? '');
        $titleCls = self::e($attrs['title-class'] ?? ($unstyled ? '' : 'text-lg font-bold text-gray-900 leading-snug hover:text-blue-600 transition-colors'));
        $badgeCls = self::e($attrs['badge-class'] ?? ($unstyled ? '' : 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-blue-50 text-blue-700 border border-blue-200'));
        $imgCls = self::e($attrs['img-class'] ?? ($unstyled ? '' : ($layout === 'horizontal' ? 'w-28 h-24 sm:w-36 sm:h-28 object-cover rounded-lg shrink-0' : 'w-full h-44 object-cover')));
        $metaCls = self::e($attrs['meta-class'] ?? ($unstyled ? '' : 'flex flex-wrap items-center gap-2 text-xs text-gray-500'));

        $bookmarkBtn = $showBookmark ? self::renderBookmark([
            'id'       => $data['id'],
            'table'    => $data['table'],
            'title'    => $data['title'],
            'slug'     => $data['slug'],
            'href'     => $data['href'],
            'category' => $data['category'],
            'image'    => $data['image'],
            'author'   => $data['author'],
            'date'     => $data['date'],
            'excerpt'  => $data['excerpt'],
        ], '', $unstyled) : '';

        if ($layout === 'compact') {
            $wrapCls = $unstyled ? trim("{$cardCls} {$customClass}") : trim("flex items-start justify-between gap-3 py-3 border-b border-gray-100 last:border-b-0 {$cardCls} {$customClass}");
            return "<article class=\"{$wrapCls}\">\n"
                 . "  <div class=\"space-y-1\">\n"
                 . ($category !== '' ? "    <span class=\"{$badgeCls}\">{$category}</span>\n" : '')
                 . "    <h3 class=\"{$titleCls}\">" . ($href !== '' ? "<a href=\"{$href}\">{$title}</a>" : $title) . "</h3>\n"
                 . "    <div class=\"{$metaCls}\">"
                 . ($author !== '' ? "<span class=\"font-medium text-gray-700\">{$author}</span><span>&bull;</span>" : '')
                 . ($date !== '' ? "<span>{$date}</span>" : '')
                 . ($readTime !== '' ? "<span>&bull; {$readTime}</span>" : '')
                 . "</div>\n"
                 . "  </div>\n"
                 . ($bookmarkBtn !== '' ? "  <div class=\"shrink-0\">{$bookmarkBtn}</div>\n" : '')
                 . "</article>";
        }

        if ($layout === 'horizontal') {
            $wrapCls = $unstyled ? trim("{$cardCls} {$customClass}") : trim("bg-white rounded-xl border border-gray-200 p-4 shadow-sm hover:shadow transition-shadow flex gap-4 items-start {$cardCls} {$customClass}");
            $thumb = $image !== ''
                ? "<img src=\"{$image}\" alt=\"{$title}\" class=\"{$imgCls}\">"
                : "<div class=\"{$imgCls} bg-gray-100 flex items-center justify-center text-gray-400\"><i class=\"fa-regular fa-image text-xl\"></i></div>";
            return "<article class=\"{$wrapCls}\">\n"
                 . ($href !== '' ? "  <a href=\"{$href}\" class=\"shrink-0\">{$thumb}</a>\n" : "  <div class=\"shrink-0\">{$thumb}</div>\n")
                 . "  <div class=\"flex-1 min-w-0 space-y-1.5\">\n"
                 . "    <div class=\"flex items-center justify-between gap-2\">\n"
                 . ($category !== '' ? "      <span class=\"{$badgeCls}\">{$category}</span>\n" : '<span></span>')
                 . ($bookmarkBtn !== '' ? "      <div>{$bookmarkBtn}</div>\n" : '')
                 . "    </div>\n"
                 . "    <h3 class=\"{$titleCls}\">" . ($href !== '' ? "<a href=\"{$href}\">{$title}</a>" : $title) . "</h3>\n"
                 . ($excerpt !== '' ? "    <p class=\"text-xs sm:text-sm text-gray-600 line-clamp-2\">{$excerpt}</p>\n" : '')
                 . "    <div class=\"{$metaCls}\">"
                 . ($author !== '' ? "<span class=\"font-medium text-gray-700\">{$author}</span>" : '')
                 . ($date !== '' ? "<span>&bull; {$date}</span>" : '')
                 . ($readTime !== '' ? "<span>&bull; {$readTime}</span>" : '')
                 . ($views !== null ? "<span>&bull; <i class=\"fa-regular fa-eye\"></i> {$views}</span>" : '')
                 . "</div>\n"
                 . "  </div>\n"
                 . "</article>";
        }

        // Default 'card' layout
        $wrapCls = $unstyled
            ? trim("{$cardCls} {$customClass}")
            : trim("bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-sm hover:shadow-md transition-shadow flex flex-col justify-between {$cardCls} {$customClass}");

        $thumb = $image !== ''
            ? "<img src=\"{$image}\" alt=\"{$title}\" class=\"{$imgCls}\">"
            : "<div class=\"w-full h-44 bg-gradient-to-br from-gray-100 to-blue-50 flex items-center justify-center text-gray-400\"><i class=\"fa-regular fa-newspaper text-3xl\"></i></div>";

        $badgePosCls = $unstyled ? $badgeCls : trim("absolute top-3 left-3 {$badgeCls}");
        $bmPosWrap = $unstyled ? "<div>{$bookmarkBtn}</div>" : "<div class=\"absolute top-3 right-3\">{$bookmarkBtn}</div>";

        return "<article class=\"{$wrapCls}\">\n"
             . "  <div class=\"relative\">\n"
             . ($href !== '' ? "    <a href=\"{$href}\" class=\"block\">{$thumb}</a>\n" : $thumb . "\n")
             . ($category !== '' ? "    <span class=\"{$badgePosCls}\">{$category}</span>\n" : '')
             . ($bookmarkBtn !== '' ? "    {$bmPosWrap}\n" : '')
             . "  </div>\n"
             . "  <div class=\"p-5 flex-1 flex flex-col justify-between space-y-3\">\n"
             . "    <div class=\"space-y-2\">\n"
             . "      <h3 class=\"{$titleCls}\">" . ($href !== '' ? "<a href=\"{$href}\">{$title}</a>" : $title) . "</h3>\n"
             . ($excerpt !== '' ? "      <p class=\"text-sm text-gray-600 leading-relaxed\">{$excerpt}</p>\n" : '')
             . "    </div>\n"
             . "    <div class=\"pt-3 border-t border-gray-100 {$metaCls}\">\n"
             . ($author !== '' ? "      <span class=\"font-semibold text-gray-800\">{$author}</span>\n" : '')
             . ($date !== '' ? "      <span>&bull; {$date}</span>\n" : '')
             . ($readTime !== '' ? "      <span>&bull; {$readTime}</span>\n" : '')
             . ($views !== null ? "      <span class=\"ml-auto\"><i class=\"fa-regular fa-eye mr-1\"></i>{$views}</span>\n" : '')
             . "    </div>\n"
             . "  </div>\n"
             . "</article>";
    }

    private static function renderByline(array $attrs, string $customClass, bool $unstyled): string
    {
        $author = trim((string)($attrs['author'] ?? 'Editorial Desk'));
        $role = trim((string)($attrs['role'] ?? ''));
        $dateRaw = (string)($attrs['date'] ?? '');
        $useAgo = self::isTruthy($attrs['ago'] ?? false);
        $fmt = (string)($attrs['format'] ?? 'd M, Y');
        $readTime = trim((string)($attrs['read-time'] ?? ''));
        $views = isset($attrs['views']) && is_numeric($attrs['views']) ? (int)$attrs['views'] : null;
        $avatar = trim((string)($attrs['avatar'] ?? ''));

        $dateStr = '';
        if ($dateRaw !== '') {
            $dateStr = $useAgo ? Editorial::timeAgo($dateRaw) : date($fmt, is_numeric($dateRaw) ? (int)$dateRaw : (strtotime($dateRaw) ?: time()));
        }

        $wrapCls = $unstyled ? $customClass : trim("flex flex-wrap items-center gap-3 text-sm {$customClass}");
        $avCls = self::e($attrs['avatar-class'] ?? ($unstyled ? '' : 'w-10 h-10 rounded-full object-cover bg-blue-600 text-white font-bold flex items-center justify-center text-sm shrink-0'));
        $metaCls = self::e($attrs['meta-class'] ?? ($unstyled ? '' : 'text-xs text-gray-500 flex flex-wrap items-center gap-2'));

        $avHtml = $avatar !== ''
            ? "<img src=\"" . self::e($avatar) . "\" alt=\"" . self::e($author) . "\" class=\"{$avCls}\">"
            : "<span class=\"{$avCls}\">" . self::e(self::initials($author)) . "</span>";

        $metaParts = [];
        if ($role !== '') $metaParts[] = self::e($role);
        if ($dateStr !== '') $metaParts[] = self::e($dateStr);
        if ($readTime !== '') $metaParts[] = self::e($readTime);
        if ($views !== null) $metaParts[] = "<i class=\"fa-regular fa-eye mr-1\"></i>{$views} views";

        return "<div class=\"{$wrapCls}\">\n"
             . "  {$avHtml}\n"
             . "  <div>\n"
             . "    <div class=\"font-bold text-gray-900\">" . self::e($author) . "</div>\n"
             . (!empty($metaParts) ? "    <div class=\"{$metaCls}\">" . implode(' <span>&bull;</span> ', $metaParts) . "</div>\n" : '')
             . "  </div>\n"
             . "</div>";
    }

    private static function renderArticle(array $attrs, string $childrenHtml, string $customClass, bool $unstyled): string
    {
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['table'] ?? ''));
        $id = trim((string)($attrs['id'] ?? ''));
        $row = null;

        if ($table !== '' && $id !== '') {
            if (is_numeric($id)) {
                $row = self::safeQueryRow($table, 'id = ' . (int)$id);
            } else {
                $safeSlug = str_replace('"', '', $id);
                $row = self::safeQueryRow($table, 'slug = "' . $safeSlug . '"');
            }
        }

        $r = $row ? (array)$row : [];
        $resolvedId = (string)($r['id'] ?? $id);
        $trackViews = !isset($attrs['track-views']) || self::isTruthy($attrs['track-views']);
        $views = isset($r['views']) ? (int)$r['views'] : (isset($attrs['views']) && is_numeric($attrs['views']) ? (int)$attrs['views'] : null);
        if ($trackViews && $table !== '' && is_numeric($resolvedId)) {
            $v = Editorial::recordView($table, $resolvedId);
            if ($v !== null) {
                $views = $v;
            }
        }

        $title = (string)($r['title'] ?? $attrs['title'] ?? 'Untitled Article');
        $subtitle = (string)($r['subtitle'] ?? $r['excerpt'] ?? $attrs['subtitle'] ?? '');
        $category = (string)($r['category'] ?? $attrs['category'] ?? '');
        $author = (string)($r['author'] ?? $attrs['author'] ?? 'Editorial Team');
        $role = (string)($r['author_role'] ?? $attrs['role'] ?? 'Staff Writer');
        $date = (string)($r['published_at'] ?? $r['created_at'] ?? $attrs['date'] ?? date('Y-m-d'));
        $image = (string)($r['image'] ?? $attrs['image'] ?? '');
        $caption = (string)($r['image_caption'] ?? $attrs['caption'] ?? '');
        $rawBody = trim((string)($r['content'] ?? $r['body'] ?? $attrs['content'] ?? ''));
        $bodyText = $rawBody !== '' ? $rawBody : trim($childrenHtml);
        $tags = (string)($r['tags'] ?? $attrs['tags'] ?? '');
        $likes = (int)($r['likes'] ?? (is_numeric($attrs['likes'] ?? null) ? $attrs['likes'] : 0));
        $readTime = (string)($attrs['read-time'] ?? Editorial::readingTime($bodyText));
        $allowHtml = self::isTruthy($attrs['raw'] ?? $attrs['rich'] ?? $attrs['allow-html'] ?? false);
        $hasRichTags = (bool)preg_match('/<(p|h[2-4]|strong|b|em|i|ul|ol|li|blockquote|pre|code|a|img)\b/i', $rawBody);

        if (!isset($attrs['seo']) || self::isTruthy($attrs['seo'])) {
            self::renderSeo([
                'title'       => $title,
                'description' => $subtitle !== '' ? $subtitle : Editorial::excerpt($bodyText, 155),
                'image'       => $image,
                'type'        => 'article',
            ]);
        }

        if ($rawBody !== '' && ($allowHtml || $hasRichTags)) {
            $renderedBody = '<div class="space-y-4 leading-relaxed text-gray-800 [&_h2]:text-2xl [&_h2]:font-bold [&_h2]:mt-6 [&_h3]:text-xl [&_h3]:font-bold [&_h3]:mt-4 [&_blockquote]:border-l-4 [&_blockquote]:border-blue-500 [&_blockquote]:pl-4 [&_blockquote]:italic [&_blockquote]:text-gray-600 [&_ul]:list-disc [&_ul]:pl-6 [&_ol]:list-decimal [&_ol]:pl-6 [&_a]:text-blue-600 [&_a]:underline [&_img]:rounded-xl [&_img]:max-w-full [&_img]:my-4 [&_pre]:bg-slate-900 [&_pre]:text-slate-100 [&_pre]:p-4 [&_pre]:rounded-xl [&_pre]:overflow-x-auto">'
                          . Editorial::sanitizeRichHtml($rawBody) . '</div>';
        } elseif ($rawBody !== '') {
            $renderedBody = '<div class="space-y-4 leading-relaxed text-gray-800">' . nl2br(self::e($rawBody)) . '</div>';
        } elseif ($bodyText !== '' && trim($childrenHtml) !== '') {
            $renderedBody = '<div class="space-y-4 leading-relaxed text-gray-800">' . $childrenHtml . '</div>';
        } else {
            $renderedBody = '';
        }

        $wrapCls = $unstyled ? $customClass : trim("bg-white rounded-2xl border border-gray-200 p-6 sm:p-10 shadow-sm space-y-6 {$customClass}");
        $badgeCls = self::e($attrs['badge-class'] ?? ($unstyled ? '' : 'inline-flex items-center px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider bg-blue-50 text-blue-700 border border-blue-200'));
        $titleCls = self::e($attrs['title-class'] ?? ($unstyled ? '' : 'text-3xl sm:text-4xl font-extrabold text-gray-900 tracking-tight leading-tight'));
        $bodyCls = self::e($attrs['body-class'] ?? ($unstyled ? '' : 'text-base sm:text-lg leading-relaxed text-gray-800'));

        $html = "<article class=\"{$wrapCls}\">\n"
              . "  <header class=\"space-y-4\">\n"
              . ($category !== '' ? "    <div><span class=\"{$badgeCls}\">" . self::e($category) . "</span></div>\n" : '')
              . "    <h1 class=\"{$titleCls}\">" . self::e($title) . "</h1>\n"
              . ($subtitle !== '' ? "    <p class=\"text-lg text-gray-600 leading-relaxed\">" . self::e($subtitle) . "</p>\n" : '')
              . "    <div class=\"pt-2 border-t border-gray-100 flex flex-wrap items-center justify-between gap-4\">\n"
              . "      " . self::renderByline([
                    'author'    => $author,
                    'role'      => $role,
                    'date'      => $date,
                    'read-time' => $readTime,
                    'views'     => $views,
                ], '', $unstyled) . "\n"
              . "      <div class=\"flex items-center gap-2\">\n"
              . "        " . self::renderLike(['id' => $resolvedId, 'table' => $table, 'count' => (string)$likes], '', $unstyled) . "\n"
              . "        " . self::renderBookmark(['id' => $resolvedId, 'table' => $table, 'title' => $title, 'category' => $category, 'author' => $author, 'date' => $date, 'image' => $image], '', $unstyled) . "\n"
              . "      </div>\n"
              . "    </div>\n"
              . "  </header>\n";

        if ($image !== '') {
            $html .= "  <figure class=\"space-y-2\">\n"
                   . "    <img src=\"" . self::e($image) . "\" alt=\"" . self::e($title) . "\" class=\"w-full max-h-[460px] object-cover rounded-xl border border-gray-100\">\n"
                   . ($caption !== '' ? "    <figcaption class=\"text-xs text-gray-500 text-center\">" . self::e($caption) . "</figcaption>\n" : '')
                   . "  </figure>\n";
        }

        $html .= "  <div class=\"{$bodyCls}\">{$renderedBody}</div>\n";

        if ($tags !== '') {
            $html .= "  <div class=\"pt-4 border-t border-gray-100\">\n"
                   . "    " . self::renderTags(['items' => $tags, 'href-prefix' => '/news?category='], '', $unstyled) . "\n"
                   . "  </div>\n";
        }

        $html .= "  <footer class=\"pt-4 border-t border-gray-100 flex flex-wrap items-center justify-between gap-4\">\n"
               . "    " . self::renderShare(['title' => $title], '', $unstyled) . "\n"
               . "  </footer>\n"
               . "</article>";

        return $html;
    }

    private static function renderShare(array $attrs, string $customClass, bool $unstyled): string
    {
        $title = rawurlencode((string)($attrs['title'] ?? ''));
        $rawUrl = trim((string)($attrs['url'] ?? ($_SERVER['REQUEST_URI'] ?? '/')));
        $encodedUrl = rawurlencode($rawUrl);
        $label = self::e($attrs['label'] ?? 'Share:');

        $wrapCls = $unstyled ? $customClass : trim("inline-flex flex-wrap items-center gap-2 {$customClass}");
        $btnCls = self::e($attrs['btn-class'] ?? ($unstyled ? '' : 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-200 bg-gray-50 hover:bg-gray-100 text-xs font-semibold text-gray-700 transition-colors cursor-pointer'));

        return "<div class=\"{$wrapCls}\">\n"
             . ($label !== '' ? "  <span class=\"text-xs font-semibold text-gray-500\">{$label}</span>\n" : '')
             . "  <button type=\"button\" data-oneweb-copy-link=\"" . self::e($rawUrl) . "\" class=\"{$btnCls}\"><i class=\"fa-regular fa-copy\"></i> Copy Link</button>\n"
             . "  <a href=\"https://twitter.com/intent/tweet?text={$title}&url={$encodedUrl}\" target=\"_blank\" rel=\"noopener\" class=\"{$btnCls}\"><i class=\"fa-brands fa-x-twitter\"></i> Post</a>\n"
             . "  <a href=\"https://www.facebook.com/sharer/sharer.php?u={$encodedUrl}\" target=\"_blank\" rel=\"noopener\" class=\"{$btnCls}\"><i class=\"fa-brands fa-facebook\"></i> Share</a>\n"
             . "  <a href=\"https://api.whatsapp.com/send?text={$title}%20{$encodedUrl}\" target=\"_blank\" rel=\"noopener\" class=\"{$btnCls}\"><i class=\"fa-brands fa-whatsapp\"></i> WhatsApp</a>\n"
             . "</div>";
    }

    private static function renderLike(array $attrs, string $customClass, bool $unstyled): string
    {
        $id = trim((string)($attrs['id'] ?? 'article-1'));
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['table'] ?? ''));
        $column = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['column'] ?? 'likes')) ?: 'likes';
        $baseCount = is_numeric($attrs['count'] ?? null) ? (int)$attrs['count'] : 0;
        $icon = (string)($attrs['icon'] ?? 'heart');
        $label = self::e($attrs['label'] ?? '');
        $redirect = (string)($attrs['redirect'] ?? ($_SERVER['REQUEST_URI'] ?? '/'));
        $isAjax = !isset($attrs['ajax']) || self::isTruthy($attrs['ajax']);

        $state = Editorial::getReactionState($table, $id, $column, $baseCount);
        $displayCount = ($table !== '') ? $baseCount : $state['count'];
        $iconStyle = $state['liked'] ? 'fa-solid' : 'fa-regular';
        $faIcon = match ($icon) {
            'thumbs-up' => 'fa-thumbs-up',
            'fire'      => 'fa-fire',
            default     => 'fa-heart',
        };

        $sigExtra = FormHandler::buildSignatureExtra('', '', '', '', '', (string)$baseCount, '', '', '', $isAjax ? '1' : '');
        $sig = FormHandler::generateSignature('react', $table, '', '', $redirect, $sigExtra);

        $defaultBtn = $state['liked']
            ? 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full border border-rose-200 bg-rose-50 text-rose-600 text-xs font-bold transition-colors cursor-pointer'
            : 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full border border-gray-200 bg-white hover:bg-gray-50 text-gray-700 text-xs font-semibold transition-colors cursor-pointer';
        $btnCls = self::e($attrs['btn-class'] ?? ($unstyled ? $customClass : trim("{$defaultBtn} {$customClass}")));
        $ajaxAttr = $isAjax ? ' data-oneweb-ajax="1"' : '';

        return "<form method=\"POST\" action=\"\" class=\"inline-block\"{$ajaxAttr}>\n"
             . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"react\">\n"
             . ($table !== '' ? "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"" . self::e($table) . "\">\n" : '')
             . "  <input type=\"hidden\" name=\"_oneweb_amount\" value=\"{$baseCount}\">\n"
             . ($isAjax ? "  <input type=\"hidden\" name=\"_oneweb_ajax\" value=\"1\">\n" : '')
             . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . self::e($sig) . "\">\n"
             . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . self::e($redirect) . "\">\n"
             . "  <input type=\"hidden\" name=\"id\" value=\"" . self::e($id) . "\">\n"
             . "  <input type=\"hidden\" name=\"column\" value=\"" . self::e($column) . "\">\n"
             . "  <button type=\"submit\" data-oneweb-react-btn data-liked=\"" . ($state['liked'] ? '1' : '0') . "\" class=\"{$btnCls}\">"
             . "<i class=\"{$iconStyle} {$faIcon}\"></i>"
             . ($label !== '' ? "<span>{$label}</span>" : '')
             . "<span data-oneweb-react-count>{$displayCount}</span></button>\n"
             . "</form>";
    }

    private static function renderBookmark(array $attrs, string $customClass, bool $unstyled): string
    {
        $id = trim((string)($attrs['id'] ?? ''));
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['table'] ?? ''));
        $title = (string)($attrs['title'] ?? 'Untitled Article');
        $slug = (string)($attrs['slug'] ?? '');
        $href = (string)($attrs['href'] ?? '');
        $category = (string)($attrs['category'] ?? '');
        $image = (string)($attrs['image'] ?? '');
        $author = (string)($attrs['author'] ?? '');
        $date = (string)($attrs['date'] ?? date('Y-m-d'));
        $excerpt = (string)($attrs['excerpt'] ?? '');
        $redirect = (string)($attrs['redirect'] ?? ($_SERVER['REQUEST_URI'] ?? '/'));
        $isAjax = !isset($attrs['ajax']) || self::isTruthy($attrs['ajax']);
        $saved = $id !== '' && Editorial::isBookmarked($id, $table);

        $sigExtra = FormHandler::buildSignatureExtra('', '', '', '', '', '', '', '', '', $isAjax ? '1' : '');
        $sig = FormHandler::generateSignature('bookmark_toggle', $table, '', '', $redirect, $sigExtra);

        $btnCls = self::e($attrs['btn-class'] ?? ($unstyled ? $customClass : trim("inline-flex items-center justify-center w-8 h-8 rounded-full border border-gray-200 bg-white/95 hover:bg-blue-50 transition-colors cursor-pointer shadow-xs {$customClass}")));
        $iconCls = $saved ? 'fa-solid fa-bookmark text-blue-600' : 'fa-regular fa-bookmark text-gray-500';
        $ajaxAttr = $isAjax ? ' data-oneweb-ajax="1"' : '';

        return "<form method=\"POST\" action=\"\" class=\"inline-block\"{$ajaxAttr}>\n"
             . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"bookmark_toggle\">\n"
             . ($table !== '' ? "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"" . self::e($table) . "\">\n" : '')
             . ($isAjax ? "  <input type=\"hidden\" name=\"_oneweb_ajax\" value=\"1\">\n" : '')
             . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . self::e($sig) . "\">\n"
             . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . self::e($redirect) . "\">\n"
             . "  <input type=\"hidden\" name=\"id\" value=\"" . self::e($id) . "\">\n"
             . "  <input type=\"hidden\" name=\"title\" value=\"" . self::e($title) . "\">\n"
             . "  <input type=\"hidden\" name=\"slug\" value=\"" . self::e($slug) . "\">\n"
             . "  <input type=\"hidden\" name=\"href\" value=\"" . self::e($href) . "\">\n"
             . "  <input type=\"hidden\" name=\"category\" value=\"" . self::e($category) . "\">\n"
             . "  <input type=\"hidden\" name=\"image\" value=\"" . self::e($image) . "\">\n"
             . "  <input type=\"hidden\" name=\"author\" value=\"" . self::e($author) . "\">\n"
             . "  <input type=\"hidden\" name=\"date\" value=\"" . self::e($date) . "\">\n"
             . "  <input type=\"hidden\" name=\"excerpt\" value=\"" . self::e($excerpt) . "\">\n"
             . "  <button type=\"submit\" data-oneweb-bookmark-btn aria-label=\"Save article\" class=\"{$btnCls}\"><i class=\"{$iconCls}\"></i></button>\n"
             . "</form>";
    }

    private static function renderBookmarkBadge(array $attrs, string $customClass, bool $unstyled): string
    {
        $href = self::e($attrs['href'] ?? '/saved');
        $label = self::e($attrs['label'] ?? 'Saved');
        $summary = Editorial::bookmarkSummary();
        $count = (int)$summary['count'];

        $wrapCls = $unstyled
            ? $customClass
            : trim("inline-flex items-center gap-2 px-3 py-1.5 rounded-lg text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 transition-colors {$customClass}");
        $pillCls = self::e($attrs['badge-class'] ?? ($unstyled ? '' : 'inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full text-xs font-bold bg-blue-600 text-white'));

        return "<a href=\"{$href}\" class=\"{$wrapCls}\">"
             . "<i class=\"fa-regular fa-bookmark text-sm\"></i>"
             . ($label !== '' ? "<span>{$label}</span>" : '')
             . "<span data-oneweb-bookmark-badge class=\"{$pillCls}\">{$count}</span>"
             . "</a>";
    }

    private static function renderComments(array $attrs, string $customClass, bool $unstyled, array $context): string
    {
        $postId = trim((string)($attrs['post-id'] ?? '1'));
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['table'] ?? 'comments')) ?: 'comments';
        $moderate = self::isTruthy($attrs['moderate'] ?? false);
        $mailTo = (string)($attrs['mail'] ?? '');
        $heading = self::e($attrs['title'] ?? 'Reader Discussion');
        $emptyMsg = self::e($attrs['empty'] ?? 'No comments yet. Share your thoughts below!');
        $redirect = (string)($attrs['redirect'] ?? ($_SERVER['REQUEST_URI'] ?? '/'));
        $isAjax = !isset($attrs['ajax']) || self::isTruthy($attrs['ajax']);

        $safePid = str_replace('"', '', $postId);
        $rows = self::safeQuery($table, 'post_id = "' . $safePid . '" AND status = "approved"', 'id desc', 50);

        $wrapCls = $unstyled ? $customClass : trim("bg-white rounded-2xl border border-gray-200 p-6 sm:p-8 shadow-sm space-y-6 {$customClass}");
        $itemCls = self::e($attrs['item-class'] ?? ($unstyled ? '' : 'p-4 rounded-xl bg-gray-50 border border-gray-100 space-y-1.5'));
        $btnCls = self::e($attrs['btn-class'] ?? ($unstyled ? '' : 'inline-flex items-center gap-2 px-5 py-2.5 rounded-lg text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white transition-colors cursor-pointer'));
        $boxId = 'oneweb-comments-' . preg_replace('/[^a-zA-Z0-9_-]/', '', $postId);

        $whereSig = $moderate ? 'pending' : '';
        $sigExtra = FormHandler::buildSignatureExtra('', '', $mailTo, '', '', '', '', '', '', $isAjax ? '1' : '');
        $sig = FormHandler::generateSignature('comment', $table, $whereSig, '', $redirect, $sigExtra);
        $ajaxAttr = $isAjax ? " data-oneweb-ajax=\"1\" data-oneweb-target=\"#{$boxId}\" data-oneweb-reset=\"1\"" : '';

        $user = $context['auth']['user'] ?? ($_SESSION['user'] ?? null);
        $defName = self::e(is_array($user) ? ($user['name'] ?? '') : '');
        $defEmail = self::e(is_array($user) ? ($user['email'] ?? '') : '');

        $listHtml = '';
        if (empty($rows)) {
            $listHtml = "<p class=\"text-sm text-gray-500 py-2\">{$emptyMsg}</p>";
        } else {
            $byParent = [];
            foreach ($rows as $row) {
                $r = (array)$row;
                $pid = (int)($r['parent_id'] ?? 0);
                $byParent[$pid][] = $r;
            }
            $topLevel = $byParent[0] ?? array_map(fn($x) => (array)$x, $rows);
            foreach ($topLevel as $r) {
                $cid = (int)($r['id'] ?? 0);
                $cName = self::e((string)($r['author_name'] ?? 'Reader'));
                $cBody = nl2br(self::e((string)($r['body'] ?? '')));
                $cAgo = self::e(Editorial::timeAgo($r['created_at'] ?? ''));
                $replies = $cid > 0 ? ($byParent[$cid] ?? []) : [];

                $repliesHtml = '';
                if (!empty($replies)) {
                    $repliesHtml .= "<div class=\"mt-3 pl-4 border-l-2 border-blue-100 space-y-2.5\">\n";
                    foreach (array_reverse($replies) as $rep) {
                        $rName = self::e((string)($rep['author_name'] ?? 'Reader'));
                        $rBody = nl2br(self::e((string)($rep['body'] ?? '')));
                        $rAgo = self::e(Editorial::timeAgo($rep['created_at'] ?? ''));
                        $repliesHtml .= "<div class=\"p-3 rounded-lg bg-white border border-gray-100 space-y-1\">\n"
                                      . "  <div class=\"flex items-center justify-between text-xs\">\n"
                                      . "    <span class=\"font-bold text-gray-900\">{$rName}</span>\n"
                                      . ($rAgo !== '' ? "    <span class=\"text-gray-400\">{$rAgo}</span>\n" : '')
                                      . "  </div>\n"
                                      . "  <p class=\"text-xs sm:text-sm text-gray-700 leading-relaxed\">{$rBody}</p>\n"
                                      . "</div>\n";
                    }
                    $repliesHtml .= "</div>\n";
                }

                $listHtml .= "<div class=\"{$itemCls}\">\n"
                           . "  <div class=\"flex items-center justify-between text-xs\">\n"
                           . "    <span class=\"font-bold text-gray-900\">{$cName}</span>\n"
                           . "    <div class=\"flex items-center gap-3\">\n"
                           . ($cAgo !== '' ? "      <span class=\"text-gray-400\">{$cAgo}</span>\n" : '')
                           . ($cid > 0 ? "      <button type=\"button\" data-oneweb-reply-to=\"{$cid}\" data-oneweb-reply-author=\"{$cName}\" class=\"text-blue-600 hover:underline font-semibold cursor-pointer\">Reply</button>\n" : '')
                           . "    </div>\n"
                           . "  </div>\n"
                           . "  <p class=\"text-sm text-gray-700 leading-relaxed\">{$cBody}</p>\n"
                           . $repliesHtml
                           . "</div>\n";
            }
        }

        return "<section id=\"{$boxId}\" class=\"{$wrapCls}\">\n"
             . "  <div class=\"flex items-center justify-between border-b border-gray-100 pb-3\">\n"
             . "    <h3 class=\"text-lg font-bold text-gray-900\">{$heading}</h3>\n"
             . "    <span class=\"text-xs font-semibold text-gray-500\">" . count($rows) . " comments</span>\n"
             . "  </div>\n"
             . "  <form method=\"POST\" action=\"\" class=\"space-y-3\"{$ajaxAttr}>\n"
             . "    <input type=\"hidden\" name=\"_oneweb_action\" value=\"comment\">\n"
             . "    <input type=\"hidden\" name=\"_oneweb_table\" value=\"" . self::e($table) . "\">\n"
             . ($whereSig !== '' ? "    <input type=\"hidden\" name=\"_oneweb_where\" value=\"" . self::e($whereSig) . "\">\n" : '')
             . ($mailTo !== '' ? "    <input type=\"hidden\" name=\"_oneweb_mail_to\" value=\"" . self::e($mailTo) . "\">\n" : '')
             . ($isAjax ? "    <input type=\"hidden\" name=\"_oneweb_ajax\" value=\"1\">\n" : '')
             . "    <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . self::e($sig) . "\">\n"
             . "    <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . self::e($redirect) . "\">\n"
             . "    <input type=\"hidden\" name=\"post_id\" value=\"" . self::e($postId) . "\">\n"
             . "    <input type=\"hidden\" name=\"parent_id\" value=\"0\" data-oneweb-parent-input>\n"
             . "    <div data-oneweb-reply-banner class=\"hidden items-center justify-between px-3 py-1.5 rounded-lg bg-blue-50 border border-blue-200 text-xs text-blue-700 font-medium\"><span>Replying to <strong data-oneweb-reply-label></strong></span><button type=\"button\" data-oneweb-reply-cancel class=\"text-blue-700 hover:underline cursor-pointer\">Cancel</button></div>\n"
             . "    <div class=\"grid grid-cols-1 sm:grid-cols-2 gap-3\">\n"
             . "      <input type=\"text\" name=\"author_name\" value=\"{$defName}\" placeholder=\"Your name\" required class=\"px-3.5 py-2 border border-gray-300 rounded-lg text-sm\">\n"
             . "      <input type=\"email\" name=\"author_email\" value=\"{$defEmail}\" placeholder=\"Email (optional)\" class=\"px-3.5 py-2 border border-gray-300 rounded-lg text-sm\">\n"
             . "    </div>\n"
             . "    <textarea name=\"body\" rows=\"3\" placeholder=\"Write a thoughtful comment...\" required class=\"w-full px-3.5 py-2 border border-gray-300 rounded-lg text-sm\"></textarea>\n"
             . "    <button type=\"submit\" class=\"{$btnCls}\"><i class=\"fa-regular fa-comment-dots\"></i> Post Comment</button>\n"
             . "  </form>\n"
             . "  <div class=\"space-y-3 pt-2\">{$listHtml}</div>\n"
             . "</section>";
    }

    private static function renderNewsletter(array $attrs, string $customClass, bool $unstyled): string
    {
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['table'] ?? 'subscribers')) ?: 'subscribers';
        $title = self::e($attrs['title'] ?? 'Daily News Briefing');
        $subtitle = self::e($attrs['subtitle'] ?? 'Get top stories and deep-dive articles straight in your inbox.');
        $placeholder = self::e($attrs['placeholder'] ?? 'you@example.com');
        $btnLabel = self::e($attrs['button'] ?? 'Subscribe');
        $category = self::e($attrs['category'] ?? 'general');
        $mailTo = (string)($attrs['mail'] ?? '');
        $layout = strtolower((string)($attrs['layout'] ?? 'card'));
        $redirect = (string)($attrs['redirect'] ?? ($_SERVER['REQUEST_URI'] ?? '/'));
        $isAjax = !isset($attrs['ajax']) || self::isTruthy($attrs['ajax']);

        $sigExtra = FormHandler::buildSignatureExtra('', '', $mailTo, '', '', '', '', '', '', $isAjax ? '1' : '');
        $sig = FormHandler::generateSignature('subscribe', $table, '', '', $redirect, $sigExtra);
        $ajaxAttr = $isAjax ? ' data-oneweb-ajax="1" data-oneweb-reset="1"' : '';

        $wrapCls = $unstyled
            ? $customClass
            : ($layout === 'inline'
                ? trim("p-4 rounded-xl bg-gray-50 border border-gray-200 {$customClass}")
                : trim("bg-gradient-to-br from-blue-50 to-indigo-50 rounded-2xl border border-blue-200 p-6 shadow-sm space-y-4 {$customClass}"));
        $inputCls = self::e($attrs['input-class'] ?? ($unstyled ? '' : 'flex-1 px-3.5 py-2.5 bg-white border border-gray-300 rounded-lg text-sm'));
        $btnCls = self::e($attrs['btn-class'] ?? ($unstyled ? '' : 'px-5 py-2.5 rounded-lg text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white transition-colors cursor-pointer shrink-0'));

        return "<div class=\"{$wrapCls}\">\n"
             . ($layout !== 'inline' ? "  <div class=\"space-y-1\">\n    <h3 class=\"text-lg font-bold text-gray-900\">{$title}</h3>\n    <p class=\"text-xs sm:text-sm text-gray-600\">{$subtitle}</p>\n  </div>\n" : '')
             . "  <form method=\"POST\" action=\"\" class=\"flex flex-col sm:flex-row gap-2\"{$ajaxAttr}>\n"
             . "    <input type=\"hidden\" name=\"_oneweb_action\" value=\"subscribe\">\n"
             . "    <input type=\"hidden\" name=\"_oneweb_table\" value=\"" . self::e($table) . "\">\n"
             . ($mailTo !== '' ? "    <input type=\"hidden\" name=\"_oneweb_mail_to\" value=\"" . self::e($mailTo) . "\">\n" : '')
             . ($isAjax ? "    <input type=\"hidden\" name=\"_oneweb_ajax\" value=\"1\">\n" : '')
             . "    <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . self::e($sig) . "\">\n"
             . "    <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . self::e($redirect) . "\">\n"
             . "    <input type=\"hidden\" name=\"category\" value=\"{$category}\">\n"
             . "    <input type=\"email\" name=\"email\" placeholder=\"{$placeholder}\" required class=\"{$inputCls}\">\n"
             . "    <button type=\"submit\" class=\"{$btnCls}\">{$btnLabel}</button>\n"
             . "  </form>\n"
             . "</div>";
    }

    private static function renderTrending(array $attrs, string $customClass, bool $unstyled): string
    {
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['table'] ?? 'posts'));
        $limit = isset($attrs['limit']) && is_numeric($attrs['limit']) ? max(1, (int)$attrs['limit']) : 5;
        $order = (string)($attrs['order'] ?? 'views desc');
        $where = (string)($attrs['where'] ?? '');
        $title = self::e($attrs['title'] ?? 'Most Read');
        $hrefPrefix = (string)($attrs['href-prefix'] ?? '/article/');

        $rows = $table !== '' ? self::safeQuery($table, $where !== '' ? $where : null, $order, $limit) : [];
        $wrapCls = $unstyled ? $customClass : trim("bg-white rounded-2xl border border-gray-200 p-5 shadow-sm space-y-3 {$customClass}");
        $itemCls = self::e($attrs['item-class'] ?? ($unstyled ? '' : 'flex items-start gap-3 py-2.5 border-b border-gray-100 last:border-b-0'));
        $numCls = self::e($attrs['badge-class'] ?? ($unstyled ? '' : 'w-6 h-6 rounded-md bg-gray-100 text-gray-600 font-mono text-xs font-bold flex items-center justify-center shrink-0 mt-0.5'));

        $listHtml = '';
        if (empty($rows)) {
            $listHtml = "<p class=\"text-xs text-gray-500\">Trending articles will appear once posts are published.</p>";
        } else {
            foreach ($rows as $idx => $row) {
                $r = (array)$row;
                $slug = (string)($r['slug'] ?? $r['id'] ?? '');
                $href = self::e(rtrim($hrefPrefix, '/') . '/' . ltrim($slug, '/'));
                $pTitle = self::e((string)($r['title'] ?? 'Untitled'));
                $cat = self::e((string)($r['category'] ?? ''));
                $views = isset($r['views']) ? (int)$r['views'] : null;

                $listHtml .= "<div class=\"{$itemCls}\">\n"
                           . "  <span class=\"{$numCls}\">" . ($idx + 1) . "</span>\n"
                           . "  <div class=\"min-w-0\">\n"
                           . "    <a href=\"{$href}\" class=\"text-sm font-semibold text-gray-900 hover:text-blue-600 leading-snug block\">{$pTitle}</a>\n"
                           . "    <div class=\"text-[11px] text-gray-500 mt-0.5\">"
                           . ($cat !== '' ? "<span>{$cat}</span>" : '')
                           . ($views !== null ? "<span> &bull; {$views} reads</span>" : '')
                           . "</div>\n"
                           . "  </div>\n"
                           . "</div>\n";
            }
        }

        return "<aside class=\"{$wrapCls}\">\n"
             . "  <h3 class=\"text-base font-extrabold text-gray-900 uppercase tracking-wide border-b border-gray-100 pb-2.5\">{$title}</h3>\n"
             . "  <div>{$listHtml}</div>\n"
             . "</aside>";
    }

    private static function renderTags(array $attrs, string $customClass, bool $unstyled): string
    {
        $raw = (string)($attrs['items'] ?? '');
        $active = strtolower(trim((string)($attrs['active'] ?? '')));
        $prefix = (string)($attrs['href-prefix'] ?? '/news?category=');
        $tags = array_filter(array_map('trim', explode(',', $raw)));
        if (empty($tags)) {
            return '';
        }

        $wrapCls = $unstyled ? $customClass : trim("flex flex-wrap items-center gap-2 {$customClass}");
        $pillCls = self::e($attrs['pill-class'] ?? ($unstyled ? '' : 'px-3 py-1 rounded-full text-xs font-semibold border border-gray-200 bg-white text-gray-700 hover:bg-gray-100 transition-colors'));
        $activeCls = self::e($attrs['active-class'] ?? ($unstyled ? '' : 'px-3 py-1 rounded-full text-xs font-bold border border-blue-600 bg-blue-600 text-white'));

        $html = "<div class=\"{$wrapCls}\">\n";
        foreach ($tags as $tag) {
            $isAct = $active !== '' && strtolower($tag) === $active;
            $cls = $isAct ? $activeCls : $pillCls;
            $href = self::e($prefix . rawurlencode($tag));
            $html .= "  <a href=\"{$href}\" class=\"{$cls}\">" . self::e($tag) . "</a>\n";
        }
        $html .= "</div>";
        return $html;
    }

    private static function renderAuthorBox(array $attrs, string $customClass, bool $unstyled): string
    {
        $name = trim((string)($attrs['name'] ?? 'Editorial Desk'));
        $role = trim((string)($attrs['role'] ?? 'Senior Correspondent'));
        $bio = trim((string)($attrs['bio'] ?? ''));
        $avatar = trim((string)($attrs['avatar'] ?? ''));
        $postsCount = isset($attrs['posts-count']) ? (string)$attrs['posts-count'] : '';
        $href = trim((string)($attrs['href'] ?? ''));

        $wrapCls = $unstyled ? $customClass : trim("bg-gray-50 rounded-2xl border border-gray-200 p-5 flex items-start gap-4 {$customClass}");
        $avCls = self::e($attrs['avatar-class'] ?? ($unstyled ? '' : 'w-14 h-14 rounded-full object-cover bg-gray-900 text-white font-bold flex items-center justify-center text-base shrink-0'));

        $avHtml = $avatar !== ''
            ? "<img src=\"" . self::e($avatar) . "\" alt=\"" . self::e($name) . "\" class=\"{$avCls}\">"
            : "<span class=\"{$avCls}\">" . self::e(self::initials($name)) . "</span>";

        return "<div class=\"{$wrapCls}\">\n"
             . "  {$avHtml}\n"
             . "  <div class=\"space-y-1\">\n"
             . "    <div class=\"flex flex-wrap items-center gap-2\">\n"
             . "      <h4 class=\"text-base font-bold text-gray-900\">" . ($href !== '' ? "<a href=\"" . self::e($href) . "\" class=\"hover:underline\">" . self::e($name) . "</a>" : self::e($name)) . "</h4>\n"
             . ($role !== '' ? "      <span class=\"text-xs font-medium text-blue-700 bg-blue-50 px-2 py-0.5 rounded-full\">" . self::e($role) . "</span>\n" : '')
             . ($postsCount !== '' ? "      <span class=\"text-xs text-gray-500\">&bull; " . self::e($postsCount) . " articles</span>\n" : '')
             . "    </div>\n"
             . ($bio !== '' ? "    <p class=\"text-sm text-gray-600 leading-relaxed\">" . self::e($bio) . "</p>\n" : '')
             . "  </div>\n"
             . "</div>";
    }

    private static function resolvePostData(array $attrs, string $childrenHtml = ''): array
    {
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['table'] ?? ''));
        $id = (string)($attrs['id'] ?? '');
        $row = null;

        if ($table !== '' && is_numeric($id) && empty($attrs['title'])) {
            $row = self::safeQueryRow($table, 'id = ' . (int)$id);
        }
        $r = $row ? (array)$row : [];

        $body = (string)($r['content'] ?? $r['body'] ?? $attrs['content'] ?? $childrenHtml);
        $excerpt = (string)($r['excerpt'] ?? $r['summary'] ?? $attrs['excerpt'] ?? '');
        if ($excerpt === '' && $body !== '') {
            $excerpt = Editorial::excerpt($body, 140);
        }

        $slug = (string)($r['slug'] ?? $attrs['slug'] ?? $id);
        $hrefPrefix = (string)($attrs['href-prefix'] ?? '/article/');
        $href = (string)($attrs['href'] ?? ($slug !== '' ? rtrim($hrefPrefix, '/') . '/' . ltrim($slug, '/') : ''));

        $readTime = (string)($attrs['read-time'] ?? '');
        if ($readTime === '' && ($body !== '' || $excerpt !== '')) {
            $readTime = Editorial::readingTime($body !== '' ? $body : $excerpt);
        }

        return [
            'id'        => (string)($r['id'] ?? $id),
            'table'     => $table,
            'title'     => (string)($r['title'] ?? $attrs['title'] ?? 'Untitled Story'),
            'excerpt'   => $excerpt,
            'category'  => (string)($r['category'] ?? $attrs['category'] ?? ''),
            'author'    => (string)($r['author'] ?? $attrs['author'] ?? ''),
            'date'      => (string)($r['published_at'] ?? $r['created_at'] ?? $attrs['date'] ?? ''),
            'read_time' => $readTime,
            'views'     => isset($r['views']) ? (int)$r['views'] : (isset($attrs['views']) && is_numeric($attrs['views']) ? (int)$attrs['views'] : null),
            'image'     => (string)($r['image'] ?? $attrs['image'] ?? ''),
            'slug'      => $slug,
            'href'      => $href,
        ];
    }

    private static function renderSeo(array $attrs): string
    {
        $GLOBALS['_oneweb_seo'] = array_merge($GLOBALS['_oneweb_seo'] ?? [], array_filter([
            'title'       => isset($attrs['title']) ? trim((string)$attrs['title']) : '',
            'description' => isset($attrs['description']) ? trim((string)$attrs['description']) : '',
            'image'       => isset($attrs['image']) ? trim((string)$attrs['image']) : '',
            'type'        => isset($attrs['type']) ? trim((string)$attrs['type']) : '',
        ], fn($v) => $v !== ''));
        return '';
    }

    private static function renderRss(array $attrs): string
    {
        if (!headers_sent()) {
            header('Content-Type: application/xml; charset=utf-8');
        }
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['table'] ?? 'posts')) ?: 'posts';
        $where = (string)($attrs['where'] ?? 'status = "published"');
        $limit = isset($attrs['limit']) && is_numeric($attrs['limit']) ? max(1, (int)$attrs['limit']) : 25;
        $cfg = Database::loadConfigFromOneFile();
        $baseUrl = rtrim((string)($attrs['base-url'] ?? ($cfg['url'] ?? 'http://localhost')), '/');
        $siteRow = self::safeQueryRow('site_settings', '1=1');
        $siteArr = $siteRow ? (array)$siteRow : [];
        $title = self::e($attrs['title'] ?? ($siteArr['site_name'] ?? ($cfg['name'] ?? 'OneWeb Journal')));
        $desc = self::e($attrs['description'] ?? ($siteArr['tagline'] ?? 'Latest articles and essays.'));
        $prefix = '/' . trim((string)($attrs['href-prefix'] ?? 'article'), '/');

        $rows = self::safeQuery($table, $where !== '' ? $where : null, 'id desc', $limit);
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
             . "<rss version=\"2.0\">\n"
             . "  <channel>\n"
             . "    <title>{$title}</title>\n"
             . "    <link>" . self::e($baseUrl . '/') . "</link>\n"
             . "    <description>{$desc}</description>\n";
        foreach ($rows as $row) {
            $r = (array)$row;
            $slug = (string)($r['slug'] ?? $r['id'] ?? '');
            $link = $baseUrl . $prefix . '/' . ltrim($slug, '/');
            $pubDate = !empty($r['created_at']) ? date('r', strtotime((string)$r['created_at']) ?: time()) : date('r');
            $excerpt = Editorial::excerpt((string)($r['excerpt'] ?? $r['content'] ?? ''), 200);
            $xml .= "    <item>\n"
                  . "      <title>" . self::e($r['title'] ?? 'Untitled') . "</title>\n"
                  . "      <link>" . self::e($link) . "</link>\n"
                  . "      <guid>" . self::e($link) . "</guid>\n"
                  . "      <pubDate>" . self::e($pubDate) . "</pubDate>\n"
                  . "      <description>" . self::e($excerpt) . "</description>\n"
                  . "    </item>\n";
        }
        $xml .= "  </channel>\n</rss>";
        return $xml;
    }

    private static function renderSitemap(array $attrs): string
    {
        if (!headers_sent()) {
            header('Content-Type: application/xml; charset=utf-8');
        }
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['table'] ?? 'posts')) ?: 'posts';
        $where = (string)($attrs['where'] ?? 'status = "published"');
        $limit = isset($attrs['limit']) && is_numeric($attrs['limit']) ? max(1, (int)$attrs['limit']) : 50;
        $cfg = Database::loadConfigFromOneFile();
        $baseUrl = rtrim((string)($attrs['base-url'] ?? ($cfg['url'] ?? 'http://localhost')), '/');
        $prefix = '/' . trim((string)($attrs['href-prefix'] ?? 'article'), '/');

        $rows = self::safeQuery($table, $where !== '' ? $where : null, 'id desc', $limit);
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
             . "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n"
             . "  <url>\n"
             . "    <loc>" . self::e($baseUrl . '/') . "</loc>\n"
             . "    <changefreq>daily</changefreq>\n"
             . "    <priority>1.0</priority>\n"
             . "  </url>\n";
        foreach ($rows as $row) {
            $r = (array)$row;
            $slug = (string)($r['slug'] ?? $r['id'] ?? '');
            $link = $baseUrl . $prefix . '/' . ltrim($slug, '/');
            $lastmod = !empty($r['created_at']) ? date('Y-m-d', strtotime((string)$r['created_at']) ?: time()) : date('Y-m-d');
            $xml .= "  <url>\n"
                  . "    <loc>" . self::e($link) . "</loc>\n"
                  . "    <lastmod>" . self::e($lastmod) . "</lastmod>\n"
                  . "    <changefreq>weekly</changefreq>\n"
                  . "    <priority>0.8</priority>\n"
                  . "  </url>\n";
        }
        $xml .= "</urlset>";
        return $xml;
    }

    private static function renderEditor(array $attrs, string $childrenHtml, string $customClass, bool $unstyled, array $context): string
    {
        $name = self::e($attrs['name'] ?? 'content');
        $rawName = (string)($attrs['name'] ?? 'content');
        $label = isset($attrs['label']) ? self::e($attrs['label']) : null;
        $placeholder = self::e($attrs['placeholder'] ?? 'Write your story...');
        $rawVal = (string)($attrs['value'] ?? ($context['old'][$rawName] ?? ''));
        if ($rawVal === '' && trim($childrenHtml) !== '') {
            $rawVal = $childrenHtml;
        }
        $safeHtmlVal = Editorial::sanitizeRichHtml($rawVal);
        if ($rawVal !== '' && strpos($rawVal, '<') === false) {
            $safeHtmlVal = '<p>' . nl2br(self::e($rawVal)) . '</p>';
        }

        $wrapCls = $unstyled ? $customClass : trim("flex flex-col gap-1.5 mb-4 {$customClass}");
        $boxCls = $unstyled ? '' : 'rounded-xl border border-gray-300 bg-white overflow-hidden focus-within:border-blue-500 focus-within:ring-1 focus-within:ring-blue-500';
        $barCls = self::e($attrs['toolbar-class'] ?? ($unstyled ? '' : 'flex flex-wrap items-center gap-1 px-2.5 py-2 bg-gray-50 border-b border-gray-200'));
        $btnCls = $unstyled ? '' : 'px-2.5 py-1 rounded-md text-xs font-semibold text-gray-700 hover:bg-white hover:shadow-2xs border border-transparent hover:border-gray-200 cursor-pointer';
        $areaCls = self::e($attrs['editor-class'] ?? ($unstyled ? '' : 'min-h-[220px] p-4 text-sm text-gray-900 leading-relaxed focus:outline-none [&_h2]:text-xl [&_h2]:font-bold [&_h3]:text-lg [&_h3]:font-bold [&_blockquote]:border-l-4 [&_blockquote]:border-blue-500 [&_blockquote]:pl-3 [&_blockquote]:italic [&_ul]:list-disc [&_ul]:pl-5 [&_pre]:bg-slate-900 [&_pre]:text-slate-100 [&_pre]:p-3 [&_pre]:rounded-lg [&_a]:text-blue-600 [&_a]:underline'));

        $mediaTable = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['media-table'] ?? 'media')) ?: 'media';
        $uploadSigExtra = FormHandler::buildSignatureExtra('', '', '', '', '', '', '', '', '', '1');
        $uploadSig = FormHandler::generateSignature('media_upload', $mediaTable, '', '', '/', $uploadSigExtra);

        $html = "<div class=\"{$wrapCls}\" data-oneweb-editor data-ow-upload-sig=\"" . self::e($uploadSig) . "\" data-ow-upload-table=\"" . self::e($mediaTable) . "\">\n";
        if ($label !== null) {
            $html .= "  <label class=\"text-sm font-medium text-gray-700\">{$label}</label>\n";
        }
        $html .= "  <div class=\"{$boxCls}\">\n"
               . "    <div class=\"{$barCls}\">\n"
               . "      <button type=\"button\" data-ow-cmd=\"bold\" class=\"{$btnCls}\" title=\"Bold\"><b>B</b></button>\n"
               . "      <button type=\"button\" data-ow-cmd=\"italic\" class=\"{$btnCls}\" title=\"Italic\"><i>I</i></button>\n"
               . "      <button type=\"button\" data-ow-cmd=\"h2\" class=\"{$btnCls}\" title=\"Heading 2\">H2</button>\n"
               . "      <button type=\"button\" data-ow-cmd=\"h3\" class=\"{$btnCls}\" title=\"Heading 3\">H3</button>\n"
               . "      <button type=\"button\" data-ow-cmd=\"ul\" class=\"{$btnCls}\" title=\"Bullet List\"><i class=\"fa-solid fa-list-ul\"></i></button>\n"
               . "      <button type=\"button\" data-ow-cmd=\"quote\" class=\"{$btnCls}\" title=\"Quote\"><i class=\"fa-solid fa-quote-left\"></i></button>\n"
               . "      <button type=\"button\" data-ow-cmd=\"code\" class=\"{$btnCls}\" title=\"Code Block\"><i class=\"fa-solid fa-code\"></i></button>\n"
               . "      <button type=\"button\" data-ow-cmd=\"link\" class=\"{$btnCls}\" title=\"Insert Link\"><i class=\"fa-solid fa-link\"></i></button>\n"
               . "      <button type=\"button\" data-ow-cmd=\"image\" class=\"{$btnCls}\" title=\"Upload Image\"><i class=\"fa-regular fa-image\"></i> Image</button>\n"
               . "      <button type=\"button\" data-ow-cmd=\"clear\" class=\"{$btnCls}\" title=\"Clear Formatting\">Clear</button>\n"
               . "    </div>\n"
               . "    <input type=\"file\" data-oneweb-editor-file accept=\".jpg,.jpeg,.png,.webp,.gif\" class=\"hidden\">\n"
               . "    <div contenteditable=\"true\" data-oneweb-editor-surface data-placeholder=\"{$placeholder}\" class=\"{$areaCls}\">{$safeHtmlVal}</div>\n"
               . "    <textarea name=\"{$name}\" data-oneweb-editor-input class=\"hidden\">" . self::e($safeHtmlVal) . "</textarea>\n"
               . "  </div>\n"
               . "</div>";
        return $html;
    }

    private static function renderImagePicker(array $attrs, string $customClass, bool $unstyled, array $context): string
    {
        $rawName = (string)($attrs['name'] ?? 'image');
        $name = self::e($rawName);
        $label = isset($attrs['label']) ? self::e($attrs['label']) : 'Image';
        $placeholder = self::e($attrs['placeholder'] ?? 'https://... or upload an image');
        $rawVal = (string)($attrs['value'] ?? ($context['old'][$rawName] ?? ''));
        $safePreview = (preg_match('/^(https?:\/\/|\/)/i', trim($rawVal)) === 1) ? self::e(trim($rawVal)) : '';
        $hasPreview = $safePreview !== '';

        $mediaTable = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['media-table'] ?? 'media')) ?: 'media';
        $uploadSigExtra = FormHandler::buildSignatureExtra('', '', '', '', '', '', '', '', '', '1');
        $uploadSig = FormHandler::generateSignature('media_upload', $mediaTable, '', '', '/', $uploadSigExtra);

        $wrapCls = $unstyled ? $customClass : trim("flex flex-col gap-1.5 mb-4 {$customClass}");
        $hiddenCls = $hasPreview ? '' : ' hidden';

        return "<div class=\"{$wrapCls}\" data-oneweb-image-picker data-ow-upload-sig=\"" . self::e($uploadSig) . "\" data-ow-upload-table=\"" . self::e($mediaTable) . "\">\n"
             . "  <label class=\"text-sm font-medium text-gray-700\">{$label}</label>\n"
             . "  <div class=\"flex flex-col sm:flex-row sm:items-center gap-3\">\n"
             . "    <div data-oneweb-picker-preview-wrap class=\"relative shrink-0{$hiddenCls}\">\n"
             . "      <img data-oneweb-picker-preview src=\"{$safePreview}\" alt=\"Preview\" class=\"w-20 h-14 object-cover rounded-lg border border-gray-200 bg-slate-50\" />\n"
             . "    </div>\n"
             . "    <div class=\"flex-1 flex flex-wrap items-center gap-2\">\n"
             . "      <input type=\"text\" name=\"{$name}\" value=\"" . self::e($rawVal) . "\" placeholder=\"{$placeholder}\" data-oneweb-picker-url class=\"flex-1 min-w-[180px] px-3.5 py-2 bg-white border border-gray-300 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 rounded-lg text-sm text-gray-900 placeholder-gray-400 focus:outline-none\" />\n"
             . "      <input type=\"file\" data-oneweb-picker-file accept=\".jpg,.jpeg,.png,.webp,.gif\" class=\"hidden\" />\n"
             . "      <button type=\"button\" data-oneweb-picker-trigger class=\"inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-semibold text-slate-700 cursor-pointer transition-colors\"><i class=\"fa-solid fa-cloud-arrow-up text-blue-600\"></i> Upload</button>\n"
             . "      <button type=\"button\" data-oneweb-picker-clear class=\"px-2.5 py-2 rounded-lg border border-slate-200 bg-white hover:bg-red-50 text-xs font-semibold text-slate-500 hover:text-red-600 cursor-pointer transition-colors\" title=\"Clear\"><i class=\"fa-solid fa-xmark\"></i></button>\n"
             . "    </div>\n"
             . "  </div>\n"
             . "</div>";
    }

    private static function renderExport(array $attrs, string $customClass, bool $unstyled): string
    {
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['table'] ?? ''));
        if ($table === '') {
            return '';
        }
        $fields = (string)($attrs['fields'] ?? '');
        $where = (string)($attrs['where'] ?? '');
        $filename = (string)($attrs['filename'] ?? ($table . '.csv'));
        $label = self::e($attrs['label'] ?? 'Export CSV');
        $redirect = (string)($attrs['redirect'] ?? ($_SERVER['REQUEST_URI'] ?? '/'));
        $sig = FormHandler::generateSignature('export_csv', $table, $where, $fields, $redirect);

        $btnCls = self::e($attrs['btn-class'] ?? ($unstyled ? $customClass : trim("inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-semibold border border-gray-200 bg-white hover:bg-gray-50 text-gray-700 shadow-2xs cursor-pointer {$customClass}")));

        return "<form method=\"POST\" action=\"\" class=\"inline-block\">\n"
             . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"export_csv\">\n"
             . "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"" . self::e($table) . "\">\n"
             . ($where !== '' ? "  <input type=\"hidden\" name=\"_oneweb_where\" value=\"" . self::e($where) . "\">\n" : '')
             . ($fields !== '' ? "  <input type=\"hidden\" name=\"_oneweb_fields\" value=\"" . self::e($fields) . "\">\n" : '')
             . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . self::e($sig) . "\">\n"
             . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . self::e($redirect) . "\">\n"
             . "  <input type=\"hidden\" name=\"filename\" value=\"" . self::e($filename) . "\">\n"
             . "  <button type=\"submit\" class=\"{$btnCls}\"><i class=\"fa-solid fa-file-csv text-emerald-600\"></i> {$label}</button>\n"
             . "</form>";
    }

    private static function renderChart(array $attrs, string $customClass, bool $unstyled): string
    {
        $type = strtolower((string)($attrs['type'] ?? 'bar'));
        $title = self::e($attrs['title'] ?? 'Analytics');
        $color = self::e($attrs['color'] ?? '#2563eb');
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['table'] ?? ''));
        $labelCol = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['label-col'] ?? 'category'));
        $valueCol = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['value-col'] ?? 'views'));
        $agg = strtoupper((string)($attrs['aggregate'] ?? 'SUM'));
        if (!in_array($agg, ['SUM', 'COUNT', 'AVG'], true)) $agg = 'SUM';
        $limit = isset($attrs['limit']) && is_numeric($attrs['limit']) ? max(1, min(12, (int)$attrs['limit'])) : 8;

        $points = [];
        if ($table !== '' && $labelCol !== '') {
            $metricExpr = $agg === 'COUNT' ? 'COUNT(*) as val' : "{$agg}({$valueCol}) as val";
            try {
                $rows = Database::queryOptions($table, [
                    'select'  => "{$labelCol} as lbl, {$metricExpr}",
                    'where'   => !empty($attrs['where']) ? (string)$attrs['where'] : null,
                    'groupBy' => $labelCol,
                    'orderBy' => 'val desc',
                    'limit'   => $limit,
                ]);
                foreach ($rows as $row) {
                    $r = (array)$row;
                    $points[] = [
                        'label' => (string)($r['lbl'] ?? 'Other'),
                        'value' => round((float)($r['val'] ?? 0), 2),
                    ];
                }
            } catch (\Throwable $e) {
                $points = [];
            }
        } else {
            $ls = array_map('trim', explode(',', (string)($attrs['labels'] ?? '')));
            $vs = array_map('trim', explode(',', (string)($attrs['values'] ?? '')));
            foreach ($ls as $i => $l) {
                if ($l === '') continue;
                $points[] = ['label' => $l, 'value' => (float)($vs[$i] ?? 0)];
            }
        }

        $wrapCls = $unstyled ? $customClass : trim("bg-white rounded-2xl border border-gray-200 p-5 shadow-sm space-y-3 {$customClass}");
        if (empty($points)) {
            return "<div class=\"{$wrapCls}\"><h3 class=\"text-sm font-bold text-gray-900\">{$title}</h3><p class=\"text-xs text-gray-500 py-6 text-center\">No chart data available yet.</p></div>";
        }

        $maxVal = max(1.0, ...array_column($points, 'value'));
        $w = 520;
        $h = 190;
        $padL = 28;
        $padR = 16;
        $padT = 18;
        $padB = 34;
        $plotW = $w - $padL - $padR;
        $plotH = $h - $padT - $padB;
        $cnt = count($points);

        $svgBody = "<line x1=\"{$padL}\" y1=\"" . ($padT + $plotH) . "\" x2=\"" . ($w - $padR) . "\" y2=\"" . ($padT + $plotH) . "\" stroke=\"#e5e7eb\" stroke-width=\"1\" />";
        $svgBody .= "<line x1=\"{$padL}\" y1=\"{$padT}\" x2=\"" . ($w - $padR) . "\" y2=\"{$padT}\" stroke=\"#f3f4f6\" stroke-dasharray=\"3 3\" stroke-width=\"1\" />";

        if ($type === 'line') {
            $coords = [];
            $step = $cnt > 1 ? $plotW / ($cnt - 1) : 0;
            foreach ($points as $i => $pt) {
                $cx = round($padL + ($cnt > 1 ? $i * $step : $plotW / 2), 1);
                $cy = round($padT + $plotH - (($pt['value'] / $maxVal) * $plotH), 1);
                $coords[] = [$cx, $cy, $pt];
            }
            $poly = implode(' ', array_map(fn($c) => "{$c[0]},{$c[1]}", $coords));
            $svgBody .= "<polyline fill=\"none\" stroke=\"{$color}\" stroke-width=\"2.5\" points=\"{$poly}\" />";
            foreach ($coords as [$cx, $cy, $pt]) {
                $lbl = self::e(Editorial::excerpt($pt['label'], 10));
                $svgBody .= "<circle cx=\"{$cx}\" cy=\"{$cy}\" r=\"4\" fill=\"{$color}\"><title>{$lbl}: {$pt['value']}</title></circle>";
                $svgBody .= "<text x=\"{$cx}\" y=\"" . ($h - 10) . "\" text-anchor=\"middle\" font-size=\"10\" fill=\"#6b7280\">{$lbl}</text>";
            }
        } else {
            $slotW = $plotW / max(1, $cnt);
            $barW = max(14, min(48, $slotW * 0.56));
            foreach ($points as $i => $pt) {
                $barH = max(2, round(($pt['value'] / $maxVal) * $plotH, 1));
                $bx = round($padL + ($i * $slotW) + (($slotW - $barW) / 2), 1);
                $by = round($padT + $plotH - $barH, 1);
                $tx = round($bx + $barW / 2, 1);
                $lbl = self::e(Editorial::excerpt($pt['label'], 11));
                $svgBody .= "<rect x=\"{$bx}\" y=\"{$by}\" width=\"{$barW}\" height=\"{$barH}\" rx=\"5\" fill=\"{$color}\" opacity=\"0.9\"><title>{$lbl}: {$pt['value']}</title></rect>";
                $svgBody .= "<text x=\"{$tx}\" y=\"" . ($by - 4) . "\" text-anchor=\"middle\" font-size=\"9.5\" font-weight=\"700\" fill=\"#374151\">{$pt['value']}</text>";
                $svgBody .= "<text x=\"{$tx}\" y=\"" . ($h - 10) . "\" text-anchor=\"middle\" font-size=\"10\" fill=\"#6b7280\">{$lbl}</text>";
            }
        }

        return "<div class=\"{$wrapCls}\">\n"
             . "  <div class=\"flex items-center justify-between\">\n"
             . "    <h3 class=\"text-sm font-bold text-gray-900\">{$title}</h3>\n"
             . "    <span class=\"text-[11px] text-gray-400 uppercase font-semibold\">{$agg} &middot; {$valueCol}</span>\n"
             . "  </div>\n"
             . "  <svg viewBox=\"0 0 {$w} {$h}\" class=\"w-full h-auto overflow-visible\" role=\"img\" aria-label=\"{$title}\">{$svgBody}</svg>\n"
             . "</div>";
    }

    public static function renderDataTable(array $attrs, string $customClass, array $context): string
    {
        $from = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['from'] ?? ''));
        $where = isset($attrs['where']) ? trim((string)$attrs['where']) : '';
        $order = (string)($attrs['order'] ?? 'id desc');
        $limit = isset($attrs['limit']) ? (int)$attrs['limit'] : 50;
        $paginate = isset($attrs['paginate']) && is_numeric($attrs['paginate']) ? (int)$attrs['paginate'] : null;
        $allowDelete = self::isTruthy($attrs['delete'] ?? false);
        $deleteConfirm = trim((string)($attrs['delete-confirm'] ?? ''));
        $noDeleteSelf = self::isTruthy($attrs['no-delete-self'] ?? false);
        $editHrefTpl = (string)($attrs['edit-href'] ?? '');
        $editModal = self::isTruthy($attrs['edit-modal'] ?? false);
        $editFieldsRaw = (string)($attrs['edit-fields'] ?? '');
        $viewHrefTpl = (string)($attrs['view-href'] ?? '');
        $toggleSpec = (string)($attrs['toggle'] ?? '');
        $inlineSelectSpec = (string)($attrs['inline-select'] ?? '');
        $bulkSpec = (string)($attrs['bulk'] ?? '');
        $showExport = self::isTruthy($attrs['export'] ?? false);
        $isSearchable = self::isTruthy($attrs['searchable'] ?? false);
        $isSortable = self::isTruthy($attrs['sortable'] ?? false);
        $searchParam = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attrs['search-param'] ?? 'q')) ?: 'q';
        $emptyText = self::e($attrs['empty'] ?? "No records found in table '{$from}'.");
        $columns = isset($attrs['columns']) ? array_values(array_filter(array_map('trim', explode(',', (string)$attrs['columns'])))) : [];
        $redirectUrl = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $tableWrapId = 'ow-tbl-' . substr(md5($from . $where . ($attrs['match'] ?? '')), 0, 6);

        // Build safe parameterized WHERE from where, match="col=val", and search/searchable
        $whereParts = [];
        $boundParams = [];
        if ($where !== '') {
            $whereParts[] = "( {$where} )";
        }
        if (!empty($attrs['match'])) {
            foreach (explode(',', (string)$attrs['match']) as $mIdx => $mPair) {
                if (strpos($mPair, '=') === false) continue;
                [$mColRaw, $mVal] = explode('=', $mPair, 2);
                $mCol = preg_replace('/[^a-zA-Z0-9_.]/', '', trim($mColRaw));
                $mValTrim = trim($mVal);
                if ($mCol !== '' && $mValTrim !== '') {
                    $pKey = ':owm' . $mIdx;
                    $whereParts[] = "{$mCol} = {$pKey}";
                    $boundParams[$pKey] = $mValTrim;
                }
            }
        }
        $searchQuery = trim((string)($attrs['search'] ?? ($isSearchable ? ($context['request'][$searchParam] ?? $_GET[$searchParam] ?? '') : '')));
        if ($searchQuery !== '') {
            $searchColsRaw = !empty($attrs['search-in'])
                ? array_map('trim', explode(',', (string)$attrs['search-in']))
                : $columns;
            $orBranches = [];
            foreach (array_values(array_filter($searchColsRaw)) as $sIdx => $sColRaw) {
                $sCol = preg_replace('/[^a-zA-Z0-9_.]/', '', (string)$sColRaw);
                if ($sCol === '') continue;
                $pKey = ':ows' . $sIdx;
                $orBranches[] = "{$sCol} LIKE {$pKey}";
                $boundParams[$pKey] = '%' . $searchQuery . '%';
            }
            if (!empty($orBranches)) {
                $whereParts[] = '( ' . implode(' OR ', $orBranches) . ' )';
            }
        }
        $finalWhere = !empty($whereParts) ? implode(' AND ', $whereParts) : null;

        // Safe allowlisted sorting
        $reqSort = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($context['request']['sort'] ?? $_GET['sort'] ?? ''));
        $reqDir = strtolower((string)($context['request']['dir'] ?? $_GET['dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        if ($isSortable && $reqSort !== '' && (empty($columns) || in_array($reqSort, $columns, true))) {
            $order = "{$reqSort} {$reqDir}";
        }

        if ($paginate !== null) {
            $pageRes = Database::queryOptions($from, [
                'where'    => $finalWhere,
                'orderBy'  => $order,
                'paginate' => $paginate,
                'page'     => max(1, (int)($context['request']['page'] ?? $_GET['page'] ?? 1)),
            ], $boundParams);
            $records = $pageRes['data'] ?? [];
            $context['_inline_table_page'] = $pageRes;
        } else {
            $records = Database::queryOptions($from, [
                'where'   => $finalWhere,
                'orderBy' => $order,
            ], $boundParams);
            if (!is_array($records)) $records = [];
            if ($limit > 0 && count($records) > $limit) {
                $records = array_slice($records, 0, $limit);
            }
        }

        // Parse toggle definitions e.g. "status:published|draft,is_featured:1|0"
        $toggles = [];
        if ($toggleSpec !== '') {
            foreach (explode(',', $toggleSpec) as $tItem) {
                if (strpos($tItem, ':') !== false && strpos($tItem, '|') !== false) {
                    [$tCol, $tVals] = array_map('trim', explode(':', $tItem, 2));
                    [$vA, $vB] = array_map('trim', explode('|', $tVals, 2));
                    $toggles[$tCol] = [$vA, $vB];
                }
            }
        }

        // Parse inline-select definitions e.g. "role:admin:Admin|editor:Editor|author:Author|reader:Reader"
        $inlineSelects = [];
        if ($inlineSelectSpec !== '') {
            foreach (explode(',', $inlineSelectSpec) as $selItem) {
                if (strpos($selItem, ':') === false) continue;
                [$sCol, $sOptsRaw] = explode(':', trim($selItem), 2);
                $sCol = trim($sCol);
                $opts = [];
                foreach (explode('|', $sOptsRaw) as $oRaw) {
                    $oRaw = trim($oRaw);
                    if ($oRaw === '') continue;
                    if (strpos($oRaw, ':') !== false) {
                        [$ov, $ol] = explode(':', $oRaw, 2);
                        $opts[trim($ov)] = trim($ol);
                    } else {
                        $opts[$oRaw] = ucfirst($oRaw);
                    }
                }
                if ($sCol !== '' && !empty($opts)) {
                    $inlineSelects[$sCol] = $opts;
                }
            }
        }

        $hasBulk = trim($bulkSpec) !== '';
        $hasActionCol = $allowDelete || $editHrefTpl !== '' || $editModal || $viewHrefTpl !== '';

        $html = ($isSearchable || $isSortable) ? "<div id=\"{$tableWrapId}\">\n" : '';

        if ($hasBulk || $showExport || $isSearchable) {
            $html .= "<div class=\"flex flex-wrap items-center justify-between gap-3 mb-3\">\n";
            $html .= "  <div class=\"flex flex-wrap items-center gap-2\">\n";
            if ($isSearchable) {
                $html .= "    <div class=\"relative\">\n"
                       . "      <i class=\"fa-solid fa-magnifying-glass text-xs text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none\"></i>\n"
                       . "      <input type=\"search\" name=\"" . self::e($searchParam) . "\" value=\"" . self::e($searchQuery) . "\" placeholder=\"Search...\" data-oneweb-live=\"#{$tableWrapId}\" class=\"pl-8 pr-3 py-1.5 rounded-lg border border-gray-300 bg-white text-xs text-gray-900 focus:outline-none focus:border-blue-500 w-48 sm:w-60\" />\n"
                       . "    </div>\n";
            }
            if ($hasBulk) {
                $bulkOps = array_values(array_filter(array_map('trim', explode(',', $bulkSpec))));
                $bulkSig = FormHandler::generateSignature('bulk', $from, '', implode(',', $bulkOps), $redirectUrl);
                $optsHtml = '<option value="">Bulk Action...</option>';
                foreach ($bulkOps as $op) {
                    $lbl = ucwords(str_replace([':', '_'], [' -> ', ' '], $op));
                    $optsHtml .= '<option value="' . self::e($op) . '">' . self::e($lbl) . '</option>';
                }
                $html .= "    <form id=\"{$tableWrapId}-bulk\" method=\"POST\" action=\"\" class=\"flex items-center gap-2\">\n"
                       . "      <input type=\"hidden\" name=\"_oneweb_action\" value=\"bulk\">\n"
                       . "      <input type=\"hidden\" name=\"_oneweb_table\" value=\"" . self::e($from) . "\">\n"
                       . "      <input type=\"hidden\" name=\"_oneweb_fields\" value=\"" . self::e(implode(',', $bulkOps)) . "\">\n"
                       . "      <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . self::e($bulkSig) . "\">\n"
                       . "      <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . self::e($redirectUrl) . "\">\n"
                       . "      <select name=\"bulk_op\" class=\"px-3 py-1.5 rounded-lg border border-gray-300 text-xs bg-white\">{$optsHtml}</select>\n"
                       . "      <button type=\"submit\" class=\"px-3.5 py-1.5 rounded-lg bg-gray-900 hover:bg-gray-800 text-white text-xs font-semibold cursor-pointer\">Apply</button>\n"
                       . "    </form>\n";
            }
            $html .= "  </div>\n";
            if ($showExport) {
                $exportCols = !empty($columns) ? $columns : [];
                $html .= "  " . self::renderExport([
                    'table'  => $from,
                    'where'  => $where,
                    'fields' => implode(',', $exportCols),
                ], '', false) . "\n";
            }
            $html .= "</div>\n";
        }

        if (empty($records)) {
            $html .= "<div class=\"rounded-xl border border-gray-200 bg-white p-8 text-center text-gray-500 text-sm {$customClass}\">{$emptyText}</div>\n";
            if ($isSearchable || $isSortable) {
                $html .= "</div>";
            }
            return $html;
        }

        $firstRow = (array)$records[0];
        $displayCols = !empty($columns) ? $columns : array_keys($firstRow);
        $bulkFormId = $tableWrapId . '-bulk';
        $editFields = !empty($editFieldsRaw)
            ? array_values(array_filter(array_map('trim', explode(',', $editFieldsRaw))))
            : array_values(array_filter($displayCols, fn($c) => !in_array(strtolower($c), ['id', 'created_at', 'updated_at'], true)));

        $html .= "<div class=\"overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm {$customClass}\">\n";
        $html .= "  <table class=\"min-w-full divide-y divide-gray-200 text-sm text-left\">\n";
        $html .= "    <thead class=\"bg-gray-50 text-gray-700 font-semibold uppercase text-xs tracking-wider\">\n";
        $html .= "      <tr>\n";
        if ($hasBulk) {
            $html .= "        <th class=\"px-3 py-3 border-b border-gray-200 w-9\"><input type=\"checkbox\" data-oneweb-check-all=\"{$bulkFormId}\" class=\"rounded border-gray-300 cursor-pointer\"></th>\n";
        }
        $curPath = parse_url($redirectUrl, PHP_URL_PATH) ?: '/';
        foreach ($displayCols as $col) {
            $isNum = in_array(strtolower($col), ['amount', 'price', 'debit', 'credit', 'balance', 'total', 'views', 'likes'], true);
            $align = $isNum ? 'text-right' : 'text-left';
            $colLabel = self::e(ucfirst(str_replace('_', ' ', $col)));
            if ($isSortable) {
                $nextDir = ($reqSort === $col && $reqDir === 'asc') ? 'desc' : 'asc';
                $qSort = array_merge($_GET, ['sort' => $col, 'dir' => $nextDir]);
                unset($qSort['page']);
                $sortUrl = self::e($curPath . '?' . http_build_query($qSort));
                $icon = $reqSort === $col
                    ? ($reqDir === 'asc' ? 'fa-sort-up text-blue-600' : 'fa-sort-down text-blue-600')
                    : 'fa-sort text-gray-300';
                $html .= "        <th class=\"px-4 py-3 border-b border-gray-200 {$align}\"><a href=\"{$sortUrl}\" data-oneweb-page-target=\"#{$tableWrapId}\" class=\"inline-flex items-center gap-1 hover:text-blue-700\">{$colLabel} <i class=\"fa-solid {$icon}\"></i></a></th>\n";
            } else {
                $html .= "        <th class=\"px-4 py-3 border-b border-gray-200 {$align}\">{$colLabel}</th>\n";
            }
        }
        if ($hasActionCol) {
            $html .= "        <th class=\"px-4 py-3 border-b border-gray-200 text-right\">Action</th>\n";
        }
        $html .= "      </tr>\n    </thead>\n    <tbody class=\"divide-y divide-gray-100 text-gray-800\">\n";

        $modalsHtml = '';
        $curUserId = (int)($context['auth']['user']['id'] ?? 0);

        foreach ($records as $row) {
            $rowArr = (array)$row;
            $rowId = (int)($rowArr['id'] ?? 0);
            $rowWhere = 'id = ' . $rowId;
            $html .= "      <tr class=\"hover:bg-gray-50/80 transition-colors\">\n";
            if ($hasBulk) {
                $html .= "        <td class=\"px-3 py-3\"><input type=\"checkbox\" form=\"{$bulkFormId}\" name=\"ids[]\" value=\"{$rowId}\" data-oneweb-row-check=\"{$bulkFormId}\" class=\"rounded border-gray-300 cursor-pointer\"></td>\n";
            }

            foreach ($displayCols as $col) {
                $val = $rowArr[$col] ?? '';
                if (isset($inlineSelects[$col]) && $rowId > 0) {
                    $sSig = FormHandler::generateSignature('update', $from, $rowWhere, $col, $redirectUrl);
                    $sOpts = '';
                    foreach ($inlineSelects[$col] as $ov => $ol) {
                        $sel = ((string)$val === (string)$ov) ? ' selected' : '';
                        $sOpts .= '<option value="' . self::e($ov) . '"' . $sel . '>' . self::e($ol) . '</option>';
                    }
                    $html .= "        <td class=\"px-4 py-3\">\n"
                           . "          <form method=\"POST\" action=\"\" class=\"inline-block\">\n"
                           . "            <input type=\"hidden\" name=\"_oneweb_action\" value=\"update\">\n"
                           . "            <input type=\"hidden\" name=\"_oneweb_table\" value=\"" . self::e($from) . "\">\n"
                           . "            <input type=\"hidden\" name=\"_oneweb_where\" value=\"" . self::e($rowWhere) . "\">\n"
                           . "            <input type=\"hidden\" name=\"_oneweb_fields\" value=\"" . self::e($col) . "\">\n"
                           . "            <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . self::e($sSig) . "\">\n"
                           . "            <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . self::e($redirectUrl) . "\">\n"
                           . "            <select name=\"" . self::e($col) . "\" data-oneweb-auto-submit=\"1\" class=\"px-2.5 py-1 rounded-lg border border-gray-300 text-xs bg-white cursor-pointer\">{$sOpts}</select>\n"
                           . "          </form>\n"
                           . "        </td>\n";
                    continue;
                }

                if (isset($toggles[$col]) && $rowId > 0) {
                    [$vA, $vB] = $toggles[$col];
                    $nextVal = ((string)$val === (string)$vA) ? $vB : $vA;
                    $tSig = FormHandler::generateSignature('update', $from, $rowWhere, $col, $redirectUrl);
                    $isPrimary = ((string)$val === (string)$vA || (string)$val === '1' || $val === 'published' || $val === 'approved' || $val === 'active');
                    $pillCls = $isPrimary
                        ? 'px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 cursor-pointer'
                        : 'px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200 cursor-pointer';
                    $html .= "        <td class=\"px-4 py-3\">\n"
                           . "          <form method=\"POST\" action=\"\" class=\"inline-block\">\n"
                           . "            <input type=\"hidden\" name=\"_oneweb_action\" value=\"update\">\n"
                           . "            <input type=\"hidden\" name=\"_oneweb_table\" value=\"" . self::e($from) . "\">\n"
                           . "            <input type=\"hidden\" name=\"_oneweb_where\" value=\"" . self::e($rowWhere) . "\">\n"
                           . "            <input type=\"hidden\" name=\"_oneweb_fields\" value=\"" . self::e($col) . "\">\n"
                           . "            <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . self::e($tSig) . "\">\n"
                           . "            <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . self::e($redirectUrl) . "\">\n"
                           . "            <input type=\"hidden\" name=\"" . self::e($col) . "\" value=\"" . self::e($nextVal) . "\">\n"
                           . "            <button type=\"submit\" class=\"{$pillCls}\">" . self::e((string)$val) . "</button>\n"
                           . "          </form>\n"
                           . "        </td>\n";
                    continue;
                }

                $isMoney = in_array(strtolower($col), ['amount', 'price', 'debit', 'credit', 'balance', 'total'], true);
                if ($isMoney && is_numeric($val)) {
                    $formattedVal = number_format((float)$val, 2, '.', ',');
                    $html .= "        <td class=\"px-4 py-3 text-right font-mono font-medium\">{$formattedVal}</td>\n";
                } elseif (in_array(strtolower($col), ['views', 'likes'], true) && is_numeric($val)) {
                    $html .= "        <td class=\"px-4 py-3 text-right font-mono\">" . (int)$val . "</td>\n";
                } else {
                    $strVal = (string)$val;
                    if (mb_strlen($strVal, 'UTF-8') > 80) {
                        $strVal = mb_substr($strVal, 0, 77, 'UTF-8') . '...';
                    }
                    $html .= "        <td class=\"px-4 py-3 text-left\">" . self::e($strVal) . "</td>\n";
                }
            }

            if ($hasActionCol) {
                $html .= "        <td class=\"px-4 py-3 text-right space-x-1.5 whitespace-nowrap\">\n";
                if ($viewHrefTpl !== '') {
                    $vHref = self::replaceRowTokens($viewHrefTpl, $rowArr);
                    $html .= "          <a href=\"" . self::e($vHref) . "\" class=\"inline-block text-xs font-medium text-gray-700 px-2.5 py-1 rounded border border-gray-200 hover:bg-gray-50\">View</a>\n";
                }
                if ($editHrefTpl !== '') {
                    $eHref = self::replaceRowTokens($editHrefTpl, $rowArr);
                    $html .= "          <a href=\"" . self::e($eHref) . "\" class=\"inline-block text-xs font-medium text-blue-700 px-2.5 py-1 rounded border border-blue-200 bg-blue-50 hover:bg-blue-100\">Edit</a>\n";
                }
                if ($editModal && $rowId > 0 && !empty($editFields)) {
                    $mId = "ow-edit-{$tableWrapId}-{$rowId}";
                    $html .= "          <button type=\"button\" data-oneweb-open=\"{$mId}\" class=\"inline-block text-xs font-medium text-blue-700 px-2.5 py-1 rounded border border-blue-200 bg-blue-50 hover:bg-blue-100 cursor-pointer\">Edit</button>\n";
                    $fCsv = implode(',', $editFields);
                    $eSig = FormHandler::generateSignature('update', $from, $rowWhere, $fCsv, $redirectUrl);
                    $inputsHtml = '';
                    foreach ($editFields as $ef) {
                        $efEsc = self::e($ef);
                        $efLbl = self::e(ucfirst(str_replace('_', ' ', $ef)));
                        $efVal = self::e((string)($rowArr[$ef] ?? ''));
                        $inputsHtml .= "<div class=\"flex flex-col gap-1\">\n"
                                     . "  <label class=\"text-xs font-semibold text-gray-700\">{$efLbl}</label>\n"
                                     . "  <input type=\"text\" name=\"{$efEsc}\" value=\"{$efVal}\" class=\"w-full px-3 py-2 rounded-lg border border-gray-300 text-sm focus:outline-none focus:border-blue-500\" />\n"
                                     . "</div>\n";
                    }
                    $formHtml = "<form method=\"POST\" action=\"\" class=\"space-y-3\">\n"
                              . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"update\">\n"
                              . "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"" . self::e($from) . "\">\n"
                              . "  <input type=\"hidden\" name=\"_oneweb_where\" value=\"" . self::e($rowWhere) . "\">\n"
                              . "  <input type=\"hidden\" name=\"_oneweb_fields\" value=\"" . self::e($fCsv) . "\">\n"
                              . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . self::e($eSig) . "\">\n"
                              . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . self::e($redirectUrl) . "\">\n"
                              . $inputsHtml
                              . "  <div class=\"flex justify-end gap-2 pt-2\">\n"
                              . "    <button type=\"button\" data-oneweb-close=\"{$mId}\" class=\"px-4 py-2 rounded-lg border border-gray-300 text-xs font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer\">Cancel</button>\n"
                              . "    <button type=\"submit\" class=\"px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold cursor-pointer\">Save Changes</button>\n"
                              . "  </div>\n"
                              . "</form>";
                    $modalsHtml .= ComponentRegistry::render('modal', ['id' => $mId, 'title' => 'Edit Record #' . $rowId], $formHtml, $context) . "\n";
                }
                if ($allowDelete && $rowId > 0) {
                    if ($noDeleteSelf && $from === 'users' && $curUserId > 0 && $rowId === $curUserId) {
                        $html .= "          <span class=\"inline-block text-[11px] font-medium text-slate-400 px-2 py-1\">Current</span>\n";
                    } else {
                        $sig = FormHandler::generateSignature('delete', $from, $rowWhere, '', $redirectUrl);
                        $confirmAttr = $deleteConfirm !== '' ? ' data-oneweb-confirm="' . self::e($deleteConfirm) . '"' : '';
                        $html .= "          <form method=\"POST\" action=\"\" class=\"inline-block\">\n"
                               . "            <input type=\"hidden\" name=\"_oneweb_action\" value=\"delete\">\n"
                               . "            <input type=\"hidden\" name=\"_oneweb_table\" value=\"" . self::e($from) . "\">\n"
                               . "            <input type=\"hidden\" name=\"_oneweb_where\" value=\"" . self::e($rowWhere) . "\">\n"
                               . "            <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . self::e($sig) . "\">\n"
                               . "            <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . self::e($redirectUrl) . "\">\n"
                               . "            <button type=\"submit\"{$confirmAttr} class=\"text-xs font-medium text-red-600 hover:text-red-800 px-2.5 py-1 rounded border border-red-200 hover:bg-red-50 transition-colors cursor-pointer\">Delete</button>\n"
                               . "          </form>\n";
                    }
                }
                $html .= "        </td>\n";
            }
            $html .= "      </tr>\n";
        }

        $html .= "    </tbody>\n  </table>\n</div>\n";
        $html .= $modalsHtml;
        if (!empty($context['_inline_table_page'])) {
            $pagAttrs = ($isSearchable || $isSortable) ? ['ajax' => 'true', 'target' => "#{$tableWrapId}"] : [];
            $html .= ComponentRegistry::render('pagination', $pagAttrs, '', ['pagination' => $context['_inline_table_page']]);
        }
        if ($isSearchable || $isSortable) {
            $html .= "</div>";
        }
        return $html;
    }

    private static function replaceRowTokens(string $tpl, array $row): string
    {
        return (string)preg_replace_callback('/\{([a-zA-Z0-9_]+)\}/', function($m) use ($row) {
            $k = $m[1];
            if ($k === 'slug' && empty($row['slug']) && isset($row['id'])) {
                return (string)$row['id'];
            }
            return (string)($row[$k] ?? '');
        }, $tpl);
    }

    private static function safeQuery(string $table, ?string $where, string $orderBy, int $limit): array
    {
        try {
            return Database::query($table, $where, $orderBy, $limit);
        } catch (\Throwable $e) {
            return [];
        }
    }

    private static function safeQueryRow(string $table, string $where): mixed
    {
        try {
            return Database::query($table, $where, null, null, null, true);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
        if (!$parts) {
            return 'ED';
        }
        $first = mb_substr($parts[0], 0, 1, 'UTF-8');
        $last = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1, 'UTF-8') : '';
        return mb_strtoupper($first . $last, 'UTF-8');
    }

    private static function e(mixed $val): string
    {
        return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
    }

    private static function isTruthy(mixed $val): bool
    {
        if (is_bool($val)) return $val;
        $s = strtolower(trim((string)$val));
        return in_array($s, ['1', 'true', 'yes', 'on'], true);
    }
}
