<?php
/**
 * Language Detection and Routing System
 * 
 * URL Structure:
 * - domain.com/ (default: Persian/Farsi)
 */

// Supported languages
const SUPPORTED_LANGUAGES = ['fa'];
const DEFAULT_LANGUAGE = 'fa';

/**
 * Apply security headers
 */
function ad_security_headers(): void
{
    $csp = [
        "default-src 'self'",
        "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://code.jquery.com https://cdn.jsdelivr.net https://use.fontawesome.com https://cdn.ckeditor.com https://*.clarity.ms https://c.bing.com https://*.goftino.com",
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://use.fontawesome.com https://cdn.jsdelivr.net https://cdn.ckeditor.com https://*.goftino.com",
        "font-src 'self' data: https://fonts.gstatic.com https://use.fontawesome.com https://*.goftino.com",
        "img-src 'self' data: https: https://*.clarity.ms https://c.bing.com",
        "media-src 'self' https: blob: data:",
        "connect-src 'self' https://wa.me https://*.clarity.ms https://c.bing.com https://*.goftino.com wss://*.goftino.com",
        "worker-src 'self' blob:",
        "frame-src https://www.google.com https://*.goftino.com",
        "frame-ancestors 'none'",
        "base-uri 'self'",
        "form-action 'self' https://wa.me",
    ];
    header('Content-Security-Policy: ' . implode('; ', $csp));
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
    }
}

/**
 * Get current language from URL prefix only (SEO + switcher must match the address bar).
 * / = fa, /fa/ = fa (normalized to /)
 */
function getCurrentLanguage(): string
{
    return DEFAULT_LANGUAGE;
}

/**
 * Get language prefix for URLs
 */
function getLanguagePrefix(string $lang): string
{
    return $lang === DEFAULT_LANGUAGE ? '' : '/' . $lang;
}

/**
 * Build localized URL
 */
function url(string $path, string $lang = ''): string
{
    $lang = $lang ?: getCurrentLanguage();
    $prefix = getLanguagePrefix($lang);
    $path = ltrim($path, '/');
    
    // Remove .php extension for cleaner URLs
    $path = preg_replace('/\.php$/', '', $path);
    
    // Handle root
    if ($path === '' || $path === 'index') {
        return $prefix . '/';
    }

    $parts = array_map(static function (string $segment): string {
        return rawurlencode(rawurldecode($segment));
    }, explode('/', $path));

    return $prefix . '/' . implode('/', $parts) . '/';
}

/**
 * Canonical public origin (https + www). Used for canonical, hreflang, sitemap.
 */
function getCanonicalSiteOrigin(): string
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $default = 'https://www.bavarplast.ir';
    $configFile = __DIR__ . '/backend/config.php';
    if (!is_file($configFile)) {
        $cached = $default;
        return $cached;
    }
    /** @var array<string, mixed> $config */
    $config = require $configFile;
    $url = trim((string) ($config['site_url'] ?? ''));
    if ($url === '') {
        $cached = $default;
        return $cached;
    }
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['host'])) {
        $cached = $default;
        return $cached;
    }
    $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
    if ($scheme !== 'https' && $scheme !== 'http') {
        $scheme = 'https';
    }
    if ($scheme === 'http') {
        $scheme = 'https';
    }
    $host = strtolower((string) $parts['host']);
    if (!str_starts_with($host, 'www.')) {
        $host = 'www.' . preg_replace('/^www\./', '', $host);
    }
    $cached = $scheme . '://' . $host;
    return $cached;
}

/**
 * Build one absolute canonical URL for a language path (no query string).
 */
function buildCanonicalUrl(string $langPrefixPath, string $pathWithoutLang = ''): string
{
    $origin = getCanonicalSiteOrigin();
    $pathWithoutLang = trim($pathWithoutLang, '/');
    $pathWithoutLang = preg_replace('/\.php$/', '', $pathWithoutLang);
    $langPrefixPath = trim($langPrefixPath, '/');
    if ($langPrefixPath === '' && $pathWithoutLang === '') {
        return $origin . '/';
    }
    if ($langPrefixPath === '') {
        return $origin . '/' . $pathWithoutLang . '/';
    }
    if ($pathWithoutLang === '') {
        return $origin . '/' . $langPrefixPath . '/';
    }

    return $origin . '/' . $langPrefixPath . '/' . $pathWithoutLang . '/';
}

/**
 * 301 to canonical host (www) and default Persian URL (/ not /fa/) when needed.
 */
function enforceCanonicalRequest(): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $path = parse_url($requestUri, PHP_URL_PATH) ?: '/';
    $query = parse_url($requestUri, PHP_URL_QUERY);
    $qs = $query !== null && $query !== '' ? '?' . $query : '';

    $origin = getCanonicalSiteOrigin();
    $canonicalHost = parse_url($origin, PHP_URL_HOST);
    $requestHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    $target = null;

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (string) $_SERVER['SERVER_PORT'] === '443')
        || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    if ($canonicalHost && $requestHost === strtolower((string) $canonicalHost) && !$isHttps) {
        $target = $origin . $path . $qs;
    }

    if ($canonicalHost && $requestHost !== '' && strcasecmp($requestHost, $canonicalHost) !== 0) {
        $reqBare = preg_replace('/^www\./', '', $requestHost);
        $canBare = preg_replace('/^www\./', '', (string) $canonicalHost);
        if ($reqBare === $canBare) {
            $target = $origin . $path . $qs;
        }
    }

    if ($target === null && preg_match('#^/fa(/.*)?$#', $path, $m)) {
        $rest = $m[1] ?? '';
        if ($rest === '' || $rest === '/') {
            $newPath = '/';
        } else {
            $newPath = $rest;
            if (!str_ends_with($newPath, '/')) {
                $newPath .= '/';
            }
        }
        $target = $origin . $newPath . $qs;
    }

    if ($target !== null) {
        header('Location: ' . $target, true, 301);
        exit;
    }
}

/**
 * Load translation file
 */
function loadTranslations(string $lang): array
{
    $file = __DIR__ . "/lang/{$lang}.php";
    if (is_file($file)) {
        return require $file;
    }
    return require __DIR__ . "/lang/" . DEFAULT_LANGUAGE . ".php";
}

/**
 * Translation function
 */
function __($key, string $lang = ''): string
{
    static $translations = [];
    
    $lang = $lang ?: getCurrentLanguage();
    
    if (!isset($translations[$lang])) {
        $translations[$lang] = loadTranslations($lang);
    }
    
    return $translations[$lang][$key] ?? $key;
}

/**
 * Get current language info
 */
function getLanguageInfo(): array
{
    $current = getCurrentLanguage();
    return [
        'current' => $current,
        'prefix' => getLanguagePrefix($current),
        'supported' => SUPPORTED_LANGUAGES,
        'default' => DEFAULT_LANGUAGE,
    ];
}

/**
 * Root-absolute asset URL with cache-busting (?v=filemtime) for CSS/JS.
 */
function asset_url(string $path): string
{
    $path = ltrim($path, '/');
    $full = __DIR__ . '/' . $path;
    $v = is_file($full) ? (string) filemtime($full) : '0';
    return '/' . $path . '?v=' . $v;
}

/** Root-absolute path for static assets (works on /fa/ pages). */
function root_asset(string $path): string
{
    return '/' . ltrim($path, '/');
}

/** Short HTML cache for CDN (dynamic PHP pages). */
function ad_send_html_cache_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('Cache-Control: public, max-age=3600, stale-while-revalidate=86400');
}

/** Long cache + Last-Modified for static files served via index.php. */
function ad_send_static_file_headers(string $absolutePath): void
{
    if (headers_sent() || !is_file($absolutePath)) {
        return;
    }
    header('Cache-Control: public, max-age=31536000, immutable');
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', filemtime($absolutePath)) . ' GMT');
    header('ETag: "' . dechex(filesize($absolutePath)) . '-' . dechex(filemtime($absolutePath)) . '"');
}