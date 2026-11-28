<?php

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

function ad_seo_site_root(): string
{
    return dirname(__DIR__, 2);
}

function ad_seo_site_base_url(): string
{
    if (!function_exists('getCanonicalSiteOrigin')) {
        require_once dirname(__DIR__, 2) . '/router.php';
    }
    return getCanonicalSiteOrigin();
}

function ad_seo_absolute_url(string $pathOrUrl): string
{
    $pathOrUrl = trim($pathOrUrl);
    if ($pathOrUrl === '') {
        return ad_seo_site_base_url() . '/';
    }
    if (preg_match('#^https?://#i', $pathOrUrl)) {
        return $pathOrUrl;
    }
    return ad_seo_site_base_url() . '/' . ltrim($pathOrUrl, '/');
}

function ad_seo_robots_path(): string
{
    return ad_seo_site_root() . '/robots.txt';
}

function ad_seo_default_robots(): string
{
    $sitemap = ad_seo_absolute_url('sitemap.xml');
    return "User-agent: *\nAllow: /\nDisallow: /backend/\nDisallow: /backend/admin/\n\nSitemap: {$sitemap}\n";
}

function ad_seo_read_robots(): string
{
    $path = ad_seo_robots_path();
    if (!is_file($path)) {
        return ad_seo_default_robots();
    }
    $raw = file_get_contents($path);
    return $raw === false ? ad_seo_default_robots() : $raw;
}

function ad_seo_write_robots(string $content): void
{
    $content = str_replace("\r\n", "\n", $content);
    $content = trim($content) . "\n";
    $path = ad_seo_robots_path();
    if (file_put_contents($path, $content) === false) {
        throw new RuntimeException('نوشتن robots.txt ممکن نشد. دسترسی فایل را بررسی کنید.');
    }
}

function ad_seo_ensure_robots_file(): void
{
    $path = ad_seo_robots_path();
    if (!is_file($path)) {
        @file_put_contents($path, ad_seo_default_robots());
    }
}

function ad_redirects_ensure_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    ad_db()->exec(
        "CREATE TABLE IF NOT EXISTS `redirects` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `source_path` VARCHAR(500) NOT NULL,
          `target_url` VARCHAR(1000) NOT NULL,
          `status_code` SMALLINT UNSIGNED NOT NULL DEFAULT 301,
          `is_active` TINYINT(1) NOT NULL DEFAULT 1,
          `note` VARCHAR(255) NOT NULL DEFAULT '',
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_redirect_source` (`source_path`),
          KEY `idx_redirect_active` (`is_active`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $done = true;
}

function ad_redirects_normalize_source(string $source): string
{
    $source = trim($source);
    if ($source === '') {
        throw new RuntimeException('مسیر مبدأ الزامی است.');
    }
    // Keep query string if present; normalize path part
    $parts = parse_url($source);
    if ($parts === false) {
        throw new RuntimeException('مسیر مبدأ نامعتبر است.');
    }
    $path = $parts['path'] ?? $source;
    $path = '/' . ltrim($path, '/');
    if (isset($parts['query']) && $parts['query'] !== '') {
        return $path . '?' . $parts['query'];
    }
    // If original had ? without parse_url catching (relative weirdness)
    if (strpos($source, '?') !== false && strpos($path, '?') === false) {
        $q = substr($source, strpos($source, '?'));
        return $path . $q;
    }
    return $path;
}

/**
 * @return list<array<string, mixed>>
 */
function ad_redirects_list(): array
{
    ad_redirects_ensure_schema();
    return ad_db()->query(
        'SELECT * FROM redirects ORDER BY updated_at DESC, id DESC LIMIT 500'
    )->fetchAll();
}

/**
 * @return array<string, mixed>|null
 */
function ad_redirects_get(int $id): ?array
{
    ad_redirects_ensure_schema();
    if ($id < 1) {
        return null;
    }
    $stmt = ad_db()->prepare('SELECT * FROM redirects WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * @return array<string, mixed>
 */
function ad_redirects_create(string $source, string $target, int $code = 301, string $note = '', bool $active = true): array
{
    ad_redirects_ensure_schema();
    $source = ad_redirects_normalize_source($source);
    $target = trim($target);
    $note = trim($note);
    if ($target === '') {
        throw new RuntimeException('آدرس مقصد الزامی است.');
    }
    if (!in_array($code, [301, 302, 307, 308], true)) {
        $code = 301;
    }
    if (mb_strlen($source) > 500 || mb_strlen($target) > 1000 || mb_strlen($note) > 255) {
        throw new RuntimeException('طول فیلدها بیش از حد مجاز است.');
    }
    $stmt = ad_db()->prepare(
        'INSERT INTO redirects (source_path, target_url, status_code, is_active, note)
         VALUES (?, ?, ?, ?, ?)'
    );
    try {
        $stmt->execute([$source, $target, $code, $active ? 1 : 0, $note]);
    } catch (PDOException $e) {
        throw new RuntimeException('این مسیر مبدأ قبلاً ثبت شده است.');
    }
    $id = (int) ad_db()->lastInsertId();
    ad_redirects_sync_htaccess();
    $row = ad_redirects_get($id);
    if (!$row) {
        throw new RuntimeException('ایجاد ریدایرکت ممکن نشد.');
    }
    return $row;
}

function ad_redirects_update(int $id, string $source, string $target, int $code = 301, string $note = '', bool $active = true): void
{
    ad_redirects_ensure_schema();
    if (!ad_redirects_get($id)) {
        throw new RuntimeException('ریدایرکت یافت نشد.');
    }
    $source = ad_redirects_normalize_source($source);
    $target = trim($target);
    $note = trim($note);
    if ($target === '') {
        throw new RuntimeException('آدرس مقصد الزامی است.');
    }
    if (!in_array($code, [301, 302, 307, 308], true)) {
        $code = 301;
    }
    try {
        $stmt = ad_db()->prepare(
            'UPDATE redirects SET source_path=?, target_url=?, status_code=?, is_active=?, note=? WHERE id=?'
        );
        $stmt->execute([$source, $target, $code, $active ? 1 : 0, $note, $id]);
    } catch (PDOException $e) {
        throw new RuntimeException('این مسیر مبدأ قبلاً ثبت شده است.');
    }
    ad_redirects_sync_htaccess();
}

function ad_redirects_delete(int $id): void
{
    ad_redirects_ensure_schema();
    if ($id < 1) {
        return;
    }
    ad_db()->prepare('DELETE FROM redirects WHERE id = ?')->execute([$id]);
    ad_redirects_sync_htaccess();
}

function ad_redirects_htaccess_path(): string
{
    return ad_seo_site_root() . '/.htaccess';
}

/**
 * Build Apache rewrite rules for active redirects.
 */
function ad_redirects_build_htaccess_block(): string
{
    ad_redirects_ensure_schema();
    $rows = ad_db()->query(
        'SELECT source_path, target_url, status_code FROM redirects WHERE is_active = 1 ORDER BY id ASC'
    )->fetchAll();
    $lines = [
        '# BEGIN ANA-REDIRECTS',
        '# Generated automatically — do not edit by hand',
    ];
    if (!$rows) {
        $lines[] = '# (no active redirects)';
        $lines[] = '# END ANA-REDIRECTS';
        return implode("\n", $lines) . "\n";
    }
    foreach ($rows as $row) {
        $source = (string) $row['source_path'];
        $target = (string) $row['target_url'];
        $code = (int) $row['status_code'];
        if ($code < 300 || $code > 399) {
            $code = 301;
        }
        // Relative targets get site-root leading slash unless absolute URL
        if (!preg_match('#^https?://#i', $target)) {
            $target = '/' . ltrim($target, '/');
        }
        $qPos = strpos($source, '?');
        if ($qPos !== false) {
            $path = substr($source, 0, $qPos);
            $query = substr($source, $qPos + 1);
            $path = ltrim($path, '/');
            $pathQuoted = preg_quote($path, '#');
            $queryQuoted = preg_quote($query, '#');
            $lines[] = 'RewriteCond %{QUERY_STRING} ^' . $queryQuoted . '$';
            $lines[] = 'RewriteRule ^' . $pathQuoted . '$ ' . $target . ' [R=' . $code . ',L,QSD]';
        } else {
            $path = ltrim($source, '/');
            $pathQuoted = preg_quote($path, '#');
            $lines[] = 'RewriteRule ^' . $pathQuoted . '/?$ ' . $target . ' [R=' . $code . ',L]';
        }
    }
    $lines[] = '# END ANA-REDIRECTS';
    return implode("\n", $lines) . "\n";
}

function ad_redirects_sync_htaccess(): void
{
    $path = ad_redirects_htaccess_path();
    $block = ad_redirects_build_htaccess_block();
    $existing = is_file($path) ? (string) file_get_contents($path) : "";
    if ($existing === '' && !is_file($path)) {
        $existing = "# آنا دولوپر — تنظیمات ریشه سایت\nOptions -Indexes\n\n"
            . "<IfModule mod_rewrite.c>\n  RewriteEngine On\n</IfModule>\n\n";
    }

    if (preg_match('/# BEGIN ANA-REDIRECTS.*?# END ANA-REDIRECTS\n?/s', $existing)) {
        $new = preg_replace('/# BEGIN ANA-REDIRECTS.*?# END ANA-REDIRECTS\n?/s', $block, $existing, 1);
    } else {
        // Insert inside mod_rewrite if possible, else append
        if (preg_match('/(<IfModule mod_rewrite\.c>\s*RewriteEngine On\s*)/i', $existing, $m, PREG_OFFSET_CAPTURE)) {
            $pos = $m[0][1] + strlen($m[0][0]);
            $new = substr($existing, 0, $pos) . "\n" . $block . substr($existing, $pos);
        } else {
            $new = rtrim($existing) . "\n\n" . $block;
        }
    }

    if (file_put_contents($path, $new) === false) {
        throw new RuntimeException('به‌روزرسانی .htaccess برای ریدایرکت‌ها ممکن نشد.');
    }
}

/**
 * Apply matching redirect for current request (PHP fallback).
 */
function ad_redirects_apply_request(): void
{
    ad_redirects_ensure_schema();
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $path = parse_url($uri, PHP_URL_PATH) ?: '/';
    $query = parse_url($uri, PHP_URL_QUERY);
    $candidates = [$path];
    if ($query) {
        $candidates[] = $path . '?' . $query;
    }
    foreach ($candidates as $candidate) {
        $stmt = ad_db()->prepare(
            'SELECT target_url, status_code FROM redirects
             WHERE is_active = 1 AND source_path = ? LIMIT 1'
        );
        $stmt->execute([$candidate]);
        $row = $stmt->fetch();
        if (!$row) {
            // try without leading slash variants already normalized with /
            continue;
        }
        $target = (string) $row['target_url'];
        $code = (int) $row['status_code'];
        if ($code < 300 || $code > 399) {
            $code = 301;
        }
        if (!preg_match('#^https?://#i', $target)) {
            $target = ad_seo_absolute_url($target);
        }
        header('Location: ' . $target, true, $code);
        exit;
    }
}

/**
 * @return list<array{loc:string,lastmod:?string,changefreq:string,priority:string,title:string}>
 */
/**
 * @return list<string>
 */
function ad_seo_langs(): array
{
    return ad_supported_languages();
}

function ad_seo_lang_path(string $path, string $lang): string
{
    $path = ltrim($path, '/');
    $prefix = function_exists('getLanguagePrefix') ? trim(getLanguagePrefix($lang), '/') : '';
    $segment = $path === '' ? '' : rtrim($path, '/') . '/';
    return $prefix === '' ? $segment : $prefix . '/' . $segment;
}

function ad_seo_static_pages(): array
{
    $pages = [
        ['path' => '', 'title' => 'خانه', 'changefreq' => 'weekly', 'priority' => '1.0'],
        ['path' => 'about', 'title' => 'درباره ما', 'changefreq' => 'monthly', 'priority' => '0.8'],
        ['path' => 'products', 'title' => 'محصولات', 'changefreq' => 'weekly', 'priority' => '0.9'],
        ['path' => 'contact', 'title' => 'تماس', 'changefreq' => 'monthly', 'priority' => '0.8'],
        ['path' => 'blog', 'title' => 'اخبار', 'changefreq' => 'weekly', 'priority' => '0.7'],
        ['path' => 'feature', 'title' => 'ویژگی‌ها', 'changefreq' => 'monthly', 'priority' => '0.5'],
        ['path' => 'countries', 'title' => 'بازارهای صادراتی', 'changefreq' => 'monthly', 'priority' => '0.6'],
    ];
    $root = ad_seo_site_root();
    $out = [];
    foreach ($pages as $p) {
        $mtime = null;
        if ($p['path'] === '') {
            $candidates = [$root . '/pages/home.php', $root . '/index.php'];
        } else {
            $candidates = [$root . '/pages/' . $p['path'] . '.php', $root . '/' . $p['path'] . '.html'];
        }
        foreach ($candidates as $file) {
            if (is_file($file)) {
                $mtime = filemtime($file) ?: null;
                break;
            }
        }
        foreach (ad_seo_langs() as $lang) {
            $out[] = [
                'loc' => ad_seo_absolute_url(ad_seo_lang_path($p['path'], $lang)),
                'lastmod' => $mtime ? gmdate('Y-m-d', $mtime) : null,
                'changefreq' => $p['changefreq'],
                'priority' => $lang === DEFAULT_LANGUAGE ? $p['priority'] : '0.85',
                'title' => $p['title'],
            ];
        }
    }
    return $out;
}

/**
 * @return list<array{loc:string,lastmod:?string,changefreq:string,priority:string,title:string,excerpt:string}>
 */
function ad_seo_service_urls(): array
{
    try {
        require_once __DIR__ . '/services.php';
        ad_services_ensure_schema();
        $rows = ad_db()->query(
            'SELECT title, title_ru, title_hy, title_ar, title_ka, slug, slug_ru, slug_hy, slug_ar, slug_ka, summary, updated_at, created_at
             FROM services WHERE is_active = 1 ORDER BY sort_order ASC, id ASC'
        )->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    $out = [];
    foreach ($rows as $row) {
        $last = (string) ($row['updated_at'] ?? $row['created_at'] ?? '');
        $lastmod = $last !== '' ? gmdate('Y-m-d', strtotime($last) ?: time()) : null;
        $excerpt = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($row['summary'] ?? ''))) ?? '');
        $baseSlug = trim((string) ($row['slug'] ?? ''));
        if ($baseSlug === '') {
            continue;
        }
        foreach (ad_seo_langs() as $lang) {
            $titleKey = $lang === DEFAULT_LANGUAGE ? 'title' : 'title_' . $lang;
            $title = trim((string) ($row[$titleKey] ?? ''));
            if ($title === '') {
                $title = (string) ($row['title'] ?? $baseSlug);
            }
            $out[] = [
                'loc' => ad_seo_absolute_url(ad_seo_lang_path('product/' . rawurlencode($baseSlug), $lang)),
                'lastmod' => $lastmod,
                'changefreq' => 'weekly',
                'priority' => '0.8',
                'title' => $title,
                'excerpt' => $excerpt,
            ];
        }
    }
    return $out;
}

/**
 * @return list<array{loc:string,lastmod:?string,changefreq:string,priority:string,title:string,excerpt:string}>
 */
function ad_seo_blog_urls(): array
{
    try {
        require_once __DIR__ . '/blog.php';
        ad_blog_ensure_schema();
        $rows = ad_db()->query(
            "SELECT title, title_ru, title_hy, title_ar, title_ka, slug, slug_ru, slug_hy, slug_ar, slug_ka, excerpt, published_at, updated_at
             FROM blog_posts
             WHERE status = 'published'
             ORDER BY published_at DESC, id DESC"
        )->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    $out = [];
    foreach ($rows as $row) {
        $last = (string) ($row['updated_at'] ?? $row['published_at'] ?? '');
        $lastmod = $last !== '' ? gmdate('Y-m-d', strtotime($last) ?: time()) : null;
        $excerpt = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($row['excerpt'] ?? ''))) ?? '');
        $baseSlug = trim((string) ($row['slug'] ?? ''));
        if ($baseSlug === '') {
            continue;
        }
        foreach (ad_seo_langs() as $lang) {
            $titleKey = $lang === DEFAULT_LANGUAGE ? 'title' : 'title_' . $lang;
            $title = trim((string) ($row[$titleKey] ?? ''));
            if ($title === '') {
                $title = (string) ($row['title'] ?? $baseSlug);
            }
            $out[] = [
                'loc' => ad_seo_absolute_url(ad_seo_lang_path('blog-single/' . rawurlencode($baseSlug), $lang)),
                'lastmod' => $lastmod,
                'changefreq' => 'weekly',
                'priority' => '0.7',
                'title' => $title,
                'excerpt' => $excerpt,
            ];
        }
    }
    return $out;
}

/**
 * @return list<array{loc:string,lastmod:?string,changefreq:string,priority:string,title:string,excerpt:string}>
 */
function ad_seo_portfolio_urls(): array
{
    try {
        require_once __DIR__ . '/portfolio.php';
        ad_portfolio_ensure_schema();
        $rows = ad_db()->query(
            "SELECT title, slug, meta_description, description, updated_at, created_at
             FROM portfolio_items
             WHERE is_active = 1 AND slug <> ''
             ORDER BY sort_order ASC, id DESC"
        )->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    $out = [];
    foreach ($rows as $row) {
        $slug = (string) ($row['slug'] ?? '');
        if ($slug === '') {
            continue;
        }
        $last = (string) ($row['updated_at'] ?? $row['created_at'] ?? '');
        $lastmod = $last !== '' ? gmdate('Y-m-d', strtotime($last) ?: time()) : null;
        $excerpt = trim((string) ($row['meta_description'] ?? ''));
        if ($excerpt === '') {
            $excerpt = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($row['description'] ?? ''))) ?? '');
        }
        $out[] = [
            'loc' => ad_seo_absolute_url('work.html?slug=' . rawurlencode($slug)),
            'lastmod' => $lastmod,
            'changefreq' => 'monthly',
            'priority' => '0.6',
            'title' => (string) ($row['title'] ?? $slug),
            'excerpt' => $excerpt,
        ];
    }
    return $out;
}

/**
 * @return list<array{loc:string,lastmod:?string,changefreq:string,priority:string,title:string,excerpt:string}>
 */
function ad_seo_team_urls(): array
{
    try {
        require_once __DIR__ . '/team.php';
        ad_team_ensure_schema();
        $rows = ad_db()->query(
            "SELECT name, slug, meta_description, bio, role, updated_at, created_at
             FROM team_members
             WHERE is_active = 1 AND slug <> ''
             ORDER BY sort_order ASC, id ASC"
        )->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    $out = [];
    foreach ($rows as $row) {
        $slug = (string) ($row['slug'] ?? '');
        if ($slug === '') {
            continue;
        }
        $last = (string) ($row['updated_at'] ?? $row['created_at'] ?? '');
        $lastmod = $last !== '' ? gmdate('Y-m-d', strtotime($last) ?: time()) : null;
        $excerpt = trim((string) ($row['meta_description'] ?? ''));
        if ($excerpt === '') {
            $excerpt = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($row['bio'] ?? ''))) ?? '');
        }
        if ($excerpt === '') {
            $excerpt = trim((string) ($row['role'] ?? ''));
        }
        $out[] = [
            'loc' => ad_seo_absolute_url('member.html?slug=' . rawurlencode($slug)),
            'lastmod' => $lastmod,
            'changefreq' => 'monthly',
            'priority' => '0.5',
            'title' => (string) ($row['name'] ?? $slug),
            'excerpt' => $excerpt,
        ];
    }
    return $out;
}

function ad_seo_build_sitemap_xml(): string
{
    $urls = array_merge(
        ad_seo_static_pages(),
        ad_seo_service_urls(),
        ad_seo_blog_urls()
    );
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($urls as $u) {
        $xml .= "  <url>\n";
        $xml .= '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1 | ENT_COMPAT, 'UTF-8') . "</loc>\n";
        if (!empty($u['lastmod'])) {
            $xml .= '    <lastmod>' . htmlspecialchars((string) $u['lastmod'], ENT_XML1 | ENT_COMPAT, 'UTF-8') . "</lastmod>\n";
        }
        $xml .= '    <changefreq>' . htmlspecialchars($u['changefreq'], ENT_XML1 | ENT_COMPAT, 'UTF-8') . "</changefreq>\n";
        $xml .= '    <priority>' . htmlspecialchars($u['priority'], ENT_XML1 | ENT_COMPAT, 'UTF-8') . "</priority>\n";
        $xml .= "  </url>\n";
    }
    $xml .= "</urlset>\n";
    return $xml;
}

function ad_seo_build_llms_txt(): string
{
    $config = ad_config();
    $siteName = (string) ($config['site_name'] ?? 'باور پلاست');
    $base = ad_seo_site_base_url();
    $lines = [
        '# ' . $siteName,
        '> تولیدکننده و تأمین‌کننده نخ بسته‌بندی عدل پلی‌پروپیلن — ایران.',
        '',
        'Site: ' . $base,
        'Sitemap: ' . ad_seo_absolute_url('sitemap.xml'),
        'Contact: hosseinmehrjoo1@gmail.com',
        '',
        '## صفحه‌های اصلی',
    ];
    $mainPages = [
        ['', 'خانه'],
        ['about/', 'درباره ما'],
        ['products/', 'محصولات'],
        ['contact/', 'تماس'],
        ['blog/', 'اخبار'],
    ];
    foreach ($mainPages as [$path, $label]) {
        $lines[] = '- [' . $label . '](' . ad_seo_absolute_url($path) . ')';
    }
    $products = ad_seo_service_urls();
    $lines[] = '';
    $lines[] = '## محصولات';
    if (!$products) {
        $lines[] = '- فهرست کامل محصولات در آرشیو محصولات موجود است.';
        $lines[] = '- [' . 'محصولات' . '](' . ad_seo_absolute_url('products/') . ')';
    } else {
        foreach ($products as $p) {
            $extra = $p['excerpt'] !== '' ? ': ' . mb_substr($p['excerpt'], 0, 160) : '';
            $lines[] = '- [' . $p['title'] . '](' . $p['loc'] . ')' . $extra;
        }
    }
    $posts = ad_seo_blog_urls();
    $lines[] = '';
    $lines[] = '## اخبار';
    if (!$posts) {
        $lines[] = '- هنوز مقاله‌ای منتشر نشده است.';
    } else {
        foreach ($posts as $p) {
            $extra = $p['excerpt'] !== '' ? ': ' . mb_substr($p['excerpt'], 0, 160) : '';
            $lines[] = '- [' . $p['title'] . '](' . $p['loc'] . ')' . $extra;
        }
    }
    $lines[] = '';
    $lines[] = '## توضیح';
    $lines[] = 'این فایل به‌صورت خودکار از محتوای منتشرشده سایت ساخته می‌شود.';
    return implode("\n", $lines) . "\n";
}

function ad_seo_output_sitemap(): void
{
    header('Content-Type: application/xml; charset=utf-8');
    header('X-Robots-Tag: noindex');
    echo ad_seo_build_sitemap_xml();
    exit;
}

function ad_seo_output_llms(): void
{
    header('Content-Type: text/plain; charset=utf-8');
    echo ad_seo_build_llms_txt();
    exit;
}

/**
 * Write cached static copies (optional boost) — always regenerates from live data.
 */
function ad_seo_refresh_public_files(): void
{
    $root = ad_seo_site_root();
    // Remove legacy static copies so nginx/apache serves dynamic sitemap via index.php
    foreach (['sitemap.xml', 'llms.txt'] as $legacy) {
        $path = $root . '/' . $legacy;
        if (is_file($path)) {
            @unlink($path);
        }
    }
    ad_seo_ensure_robots_file();
}

/** Call after blog publish/update/delete */
function ad_seo_on_content_change(): void
{
    try {
        ad_seo_refresh_public_files();
    } catch (Throwable $e) {
        // non-fatal
    }
}

function ad_seo_organization_id(): string
{
    return rtrim(ad_seo_site_base_url(), '/') . '/#organization';
}

/**
 * @param array<int, mixed> $data
 * @return array<int, mixed>
 */
function ad_seo_schema_clean(array $data): array
{
    $out = [];
    foreach ($data as $key => $value) {
        if ($value === null || $value === '') {
            continue;
        }
        if (is_array($value)) {
            $value = ad_seo_schema_clean($value);
            if ($value === []) {
                continue;
            }
        }
        $out[$key] = $value;
    }

    return $out;
}

/**
 * @param array<int, array<string, mixed>> $nodes
 * @return array<string, mixed>
 */
function ad_seo_json_ld_document(array $nodes): array
{
    $nodes = array_values(array_filter($nodes));
    if ($nodes === []) {
        return [];
    }
    if (count($nodes) === 1) {
        return ad_seo_schema_clean(array_merge(['@context' => 'https://schema.org'], $nodes[0]));
    }

    return ad_seo_schema_clean([
        '@context' => 'https://schema.org',
        '@graph' => $nodes,
    ]);
}

function ad_seo_page_url(string $routePath = '', ?string $lang = null): string
{
    if (!function_exists('url')) {
        require_once dirname(__DIR__, 2) . '/router.php';
    }
    $lang = $lang ?? getCurrentLanguage();

    return ad_seo_absolute_url(url($routePath, $lang));
}

function ad_seo_schema_organization(): array
{
    $logoPath = function_exists('ad_logo_url') ? ad_logo_url() : '/img/logo.webp';
    $phone = function_exists('ad_phone_href') ? preg_replace('/^tel:/', '', ad_phone_href()) : '+989306416150';

    return ad_seo_schema_clean([
        '@type' => 'Organization',
        '@id' => ad_seo_organization_id(),
        'name' => __('brand'),
        'alternateName' => 'Bavarplast',
        'url' => ad_seo_site_base_url() . '/',
        'logo' => [
            '@type' => 'ImageObject',
            'url' => ad_seo_absolute_url($logoPath),
        ],
        'email' => __('email_address'),
        'telephone' => $phone,
        'address' => [
            '@type' => 'PostalAddress',
            'addressCountry' => 'IR',
        ],
    ]);
}

function ad_seo_schema_website(): array
{
    return ad_seo_schema_clean([
        '@type' => 'WebSite',
        '@id' => rtrim(ad_seo_site_base_url(), '/') . '/#website',
        'name' => __('brand'),
        'url' => ad_seo_site_base_url() . '/',
        'publisher' => ['@id' => ad_seo_organization_id()],
        'inLanguage' => defined('SUPPORTED_LANGUAGES') ? SUPPORTED_LANGUAGES : ['fa'],
    ]);
}

/**
 * @param list<array{name: string, path?: string}> $crumbs path = route segment for url(); omit on last item to use $currentPath
 */
function ad_seo_schema_breadcrumb(array $crumbs, string $currentPath = ''): array
{
    $items = [];
    $pos = 1;

    foreach ($crumbs as $i => $crumb) {
        $name = trim((string) ($crumb['name'] ?? ''));

        if ($name === '') {
            continue;
        }

        $path = array_key_exists('path', $crumb)
            ? (string) $crumb['path']
            : '';

        if ($path === '' && $i === array_key_last($crumbs) && $currentPath !== '') {
            $path = $currentPath;
        }

        $item = [
            '@type' => 'ListItem',
            'position' => $pos++,
            'name' => $name,
            'item' => ad_seo_page_url($path),
        ];

        $items[] = $item;
    }

    return ad_seo_schema_clean([
        '@type' => 'BreadcrumbList',
        'itemListElement' => $items,
    ]);
}

/**
 * @param array{headline?: string, description?: string, image?: string, datePublished?: string, inLanguage?: string, url?: string} $opts
 */
function ad_seo_schema_article(array $opts): array
{
    $canonical = trim((string) ($opts['url'] ?? ''));

    $schema = [
        '@type' => 'Article',
        'headline' => $opts['headline'] ?? '',
        'description' => $opts['description'] ?? '',
        'datePublished' => $opts['datePublished'] ?? '',
        'author' => ['@id' => ad_seo_organization_id()],
        'publisher' => ['@id' => ad_seo_organization_id()],
        'inLanguage' => $opts['inLanguage'] ?? 'fa',
    ];
    if ($canonical !== '') {
        $schema['url'] = $canonical;
        $schema['mainEntityOfPage'] = ['@type' => 'WebPage', '@id' => $canonical];
    }
    $image = trim((string) ($opts['image'] ?? ''));
    if ($image !== '') {
        $schema['image'] = ad_seo_absolute_url($image);
    }

    return ad_seo_schema_clean($schema);
}

/**
 * @param array{
 *   name?: string,
 *   description?: string,
 *   image?: string,
 *   sku?: string,
 *   url?: string,
 *   brand?: array{@type: string, name: string},
 *   offers?: array{@type: string, price: float, priceCurrency: string, availability: string, url: string, seller: array},
 *   aggregateRating?: array{@type: string, ratingValue: float, reviewCount: int, bestRating: int, worstRating: int},
 *   review?: list<array<string, mixed>>
 * } $opts
 */
function ad_seo_schema_product(array $opts): array
{
    $canonical = trim((string) ($opts['url'] ?? ''));
    $schema = [
        '@type' => 'Product',
        'name' => $opts['name'] ?? '',
        'description' => $opts['description'] ?? '',
        'sku' => $opts['sku'] ?? '',
    ];
    if ($canonical !== '') {
        $schema['url'] = $canonical;
    }
    $image = trim((string) ($opts['image'] ?? ''));
    if ($image !== '') {
        $schema['image'] = ad_seo_absolute_url($image);
    }
    if (!empty($opts['brand']) && is_array($opts['brand'])) {
        $schema['brand'] = $opts['brand'];
    } else {
        $schema['brand'] = ['@type' => 'Brand', 'name' => __('brand')];
    }
    if (!empty($opts['offers']) && is_array($opts['offers'])) {
        $schema['offers'] = $opts['offers'];
    }
    if (!empty($opts['aggregateRating']) && is_array($opts['aggregateRating'])) {
        $schema['aggregateRating'] = $opts['aggregateRating'];
    }
    if (!empty($opts['review']) && is_array($opts['review'])) {
        $schema['review'] = $opts['review'];
    }

    return ad_seo_schema_clean($schema);
}
