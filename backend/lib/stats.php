<?php
/**
 * Statistics engine (modeled on WP Statistics 14.x architecture).
 *
 * Tables:
 *   stats_visitor               one row per unique visitor per day
 *   stats_visit                 daily hit counter per visitor (session-ish)
 *   stats_visitor_relationships visitor ↔ page daily counter
 *   stats_pages                 page views per URL per day
 *   stats_search                search engine + search term hits
 *   stats_referrals             external referring domain hits
 *   stats_useronline            online-now table (last 5 minutes)
 *   stats_exclusions            excluded requests (bots, editors, ...)
 *   stats_summary_totals        daily totals (visitors / visits / views)
 *
 * No cookies are set for tracking and raw IPs are never stored: only a
 * salted SHA-256 hash.
 */

require_once __DIR__ . '/db.php';

const AD_STATS_SESSION_GAP = 1800; // seconds of inactivity that start a new visit
const AD_STATS_ONLINE_SECONDS = 300; // "online now" window

function ad_stats_ensure_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $db = ad_db();
    $charset = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    $tables = [
        "CREATE TABLE IF NOT EXISTS `stats_visitor` (
          `ID` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          `last_counter` DATE NOT NULL,
          `referred` VARCHAR(255) NOT NULL DEFAULT '',
          `source_name` VARCHAR(60) NOT NULL DEFAULT '',
          `source_channel` VARCHAR(30) NOT NULL DEFAULT '',
          `agent` VARCHAR(60) NOT NULL DEFAULT '',
          `platform` VARCHAR(60) NOT NULL DEFAULT '',
          `version` VARCHAR(20) NOT NULL DEFAULT '',
          `device` VARCHAR(30) NOT NULL DEFAULT '',
          `model` VARCHAR(60) NOT NULL DEFAULT '',
          `ip` VARCHAR(64) NOT NULL DEFAULT '',
          `location` CHAR(2) NOT NULL DEFAULT '',
          `city` VARCHAR(80) NOT NULL DEFAULT '',
          `region` VARCHAR(80) NOT NULL DEFAULT '',
          `continent` VARCHAR(20) NOT NULL DEFAULT '',
          `user_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
          `UAString` VARCHAR(255) NOT NULL DEFAULT '',
          `hits` INT UNSIGNED NOT NULL DEFAULT 0,
          `first_page` VARCHAR(255) NOT NULL DEFAULT '',
          `first_view` DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
          `last_page` VARCHAR(255) NOT NULL DEFAULT '',
          `last_view` DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
          PRIMARY KEY (`ID`),
          UNIQUE KEY `uq_stats_visitor_day` (`last_counter`,`ip`,`agent`,`platform`,`version`),
          KEY `idx_stats_visitor_last` (`last_view`),
          KEY `idx_stats_visitor_day` (`last_counter`)
        ) $charset",

        "CREATE TABLE IF NOT EXISTS `stats_visit` (
          `ID` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          `last_counter` DATE NOT NULL,
          `ip` VARCHAR(64) NOT NULL DEFAULT '',
          `visit` INT UNSIGNED NOT NULL DEFAULT 0,
          PRIMARY KEY (`ID`),
          UNIQUE KEY `uq_stats_visit` (`last_counter`,`ip`)
        ) $charset",

        "CREATE TABLE IF NOT EXISTS `stats_visitor_relationships` (
          `ID` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          `visitor_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
          `uri` VARCHAR(255) NOT NULL DEFAULT '',
          `last_counter` DATE NOT NULL,
          `count` INT UNSIGNED NOT NULL DEFAULT 0,
          PRIMARY KEY (`ID`),
          UNIQUE KEY `uq_stats_relationship` (`last_counter`,`visitor_id`,`uri`)
        ) $charset",

        "CREATE TABLE IF NOT EXISTS `stats_pages` (
          `ID` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          `uri` VARCHAR(255) NOT NULL DEFAULT '',
          `type` VARCHAR(20) NOT NULL DEFAULT 'page',
          `last_counter` DATE NOT NULL,
          `count` INT UNSIGNED NOT NULL DEFAULT 0,
          PRIMARY KEY (`ID`),
          UNIQUE KEY `uq_stats_page` (`last_counter`,`uri`),
          KEY `idx_stats_page_uri` (`uri`)
        ) $charset",

        "CREATE TABLE IF NOT EXISTS `stats_search` (
          `ID` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          `last_counter` DATE NOT NULL,
          `engine` VARCHAR(40) NOT NULL DEFAULT '',
          `term` VARCHAR(120) NOT NULL DEFAULT '',
          `hits` INT UNSIGNED NOT NULL DEFAULT 0,
          PRIMARY KEY (`ID`),
          UNIQUE KEY `uq_stats_search` (`last_counter`,`engine`,`term`)
        ) $charset",

        "CREATE TABLE IF NOT EXISTS `stats_referrals` (
          `ID` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          `last_counter` DATE NOT NULL,
          `domain` VARCHAR(120) NOT NULL DEFAULT '',
          `uri` VARCHAR(255) NOT NULL DEFAULT '',
          `channel` VARCHAR(30) NOT NULL DEFAULT '',
          `hits` INT UNSIGNED NOT NULL DEFAULT 0,
          PRIMARY KEY (`ID`),
          UNIQUE KEY `uq_stats_referral` (`last_counter`,`domain`)
        ) $charset",

        "CREATE TABLE IF NOT EXISTS `stats_useronline` (
          `ID` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          `ip` VARCHAR(64) NOT NULL DEFAULT '',
          `last_counter` DATE NOT NULL,
          `timestamp` DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
          `referred` VARCHAR(255) NOT NULL DEFAULT '',
          `agent` VARCHAR(60) NOT NULL DEFAULT '',
          `platform` VARCHAR(60) NOT NULL DEFAULT '',
          `version` VARCHAR(20) NOT NULL DEFAULT '',
          `location` CHAR(2) NOT NULL DEFAULT '',
          `page_uri` VARCHAR(255) NOT NULL DEFAULT '',
          `hit_count` INT UNSIGNED NOT NULL DEFAULT 0,
          PRIMARY KEY (`ID`),
          UNIQUE KEY `uq_stats_online` (`ip`),
          KEY `idx_stats_online_ts` (`timestamp`)
        ) $charset",

        "CREATE TABLE IF NOT EXISTS `stats_exclusions` (
          `ID` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          `last_counter` DATE NOT NULL,
          `reason` VARCHAR(40) NOT NULL DEFAULT '',
          `count` INT UNSIGNED NOT NULL DEFAULT 0,
          PRIMARY KEY (`ID`),
          UNIQUE KEY `uq_stats_exclusion` (`last_counter`,`reason`)
        ) $charset",

        "CREATE TABLE IF NOT EXISTS `stats_summary_totals` (
          `ID` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          `date` DATE NOT NULL,
          `visitors` INT UNSIGNED NOT NULL DEFAULT 0,
          `visits` INT UNSIGNED NOT NULL DEFAULT 0,
          `views` INT UNSIGNED NOT NULL DEFAULT 0,
          PRIMARY KEY (`ID`),
          UNIQUE KEY `uq_stats_summary_date` (`date`)
        ) $charset",
    ];

    foreach ($tables as $sql) {
        $db->exec($sql);
    }
}

/* -------------------------------------------------------------------------
 * Helpers
 * ---------------------------------------------------------------------- */

function ad_stats_enabled(): bool
{
    $config = ad_config();
    return !isset($config['stats_enabled']) || (bool) $config['stats_enabled'];
}

function ad_stats_today(): string
{
    return date('Y-m-d');
}

function ad_stats_ip_salt(): string
{
    $config = ad_config();
    if (!empty($config['stats_salt'])) {
        return (string) $config['stats_salt'];
    }
    return hash('sha256', 'ad-stats|' . ($config['db_name'] ?? '') . '|' . ($config['db_pass'] ?? ''));
}

/**
 * Visitor IP, honouring the proxy headers used by the hosting setup.
 */
function ad_stats_client_ip(): string
{
    $candidates = [];
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $candidates[] = $_SERVER['HTTP_CF_CONNECTING_IP'];
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        foreach (explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']) as $part) {
            $candidates[] = $part;
        }
    }
    if (!empty($_SERVER['HTTP_X_REAL_IP'])) {
        $candidates[] = $_SERVER['HTTP_X_REAL_IP'];
    }
    $candidates[] = $_SERVER['REMOTE_ADDR'] ?? '';

    foreach ($candidates as $candidate) {
        $ip = trim((string) $candidate);
        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) !== false) {
            return $ip;
        }
    }
    return '';
}

function ad_stats_ip_hash(string $ip): string
{
    if ($ip === '') {
        return '';
    }
    return hash_hmac('sha256', $ip, ad_stats_ip_salt());
}

function ad_stats_is_bot(string $ua): bool
{
    if ($ua === '') {
        return true; // no user-agent: almost always a script
    }
    $pattern = '/bot\b|crawl|spider|slurp|mediapartners|bingpreview|facebookexternalhit|embedly|quora link preview|headless'
        . '|curl|wget|python|requests|aiohttp|go-http-client|okhttp|java\/|libwww|httpclient|http_request'
        . '|monitor|uptime|pingdom|gtmetrix|lighthouse|pagespeed|ahrefs|semrush|mj12|dotbot|petalbot|bytespider'
        . '|yandex|baidu|sogou|exabot|ia_archiver|archive\.org|zgrab|censys|nmap|masscan|phantomjs|selenium|scrapy'
        . '|feedfetcher|applebot|duckduckbot|telegrambot|whatsapp|slackbot|discordbot|vkshare|preview/i';
    return (bool) preg_match($pattern, $ua);
}

/**
 * Minimal user-agent parser (browser, version, platform, device, model).
 *
 * @return array{agent:string,version:string,platform:string,device:string,model:string}
 */
function ad_stats_parse_ua(string $ua): array
{
    $agent = 'Other';
    $version = '';
    $platform = 'Other';
    $device = 'Desktop';
    $model = '';

    $browsers = [
        'Edge' => '/Edg(?:e|A|iOS)?\/([\d.]+)/',
        'Opera' => '/OPR\/([\d.]+)|Opera\/([\d.]+)/',
        'Samsung Internet' => '/SamsungBrowser\/([\d.]+)/',
        'Yandex' => '/YaBrowser\/([\d.]+)/',
        'Vivaldi' => '/Vivaldi\/([\d.]+)/',
        'Firefox' => '/Firefox\/([\d.]+)/',
        'Chrome' => '/Chrome\/([\d.]+)/',
        'Safari' => '/Version\/([\d.]+).*Safari/',
        'IE' => '/MSIE ([\d.]+)|rv:([\d.]+)\) like Gecko/',
    ];
    foreach ($browsers as $name => $regex) {
        if (preg_match($regex, $ua, $m)) {
            $agent = $name;
            $version = $m[1] !== '' ? $m[1] : ($m[2] ?? '');
            break;
        }
    }

    $platforms = [
        'Windows' => '/Windows NT ([\d.]+)/',
        'Android' => '/Android ([\d.]+)/',
        'iOS' => '/iPhone OS ([\d_]+)|CPU OS ([\d_]+)/',
        'macOS' => '/Mac OS X ([\d_.]+)/',
        'ChromeOS' => '/CrOS/',
        'Linux' => '/Linux|X11/',
    ];
    foreach ($platforms as $name => $regex) {
        if (preg_match($regex, $ua, $m)) {
            $platform = $name;
            if (!empty($m[1])) {
                $version = $version !== '' ? $version : '';
            }
            break;
        }
    }

    if (preg_match('/iPad|Tablet|PlayBook|Silk/', $ua)) {
        $device = 'Tablet';
    } elseif (preg_match('/Mobi|iPhone|iPod|Windows Phone|BlackBerry|Opera Mini/', $ua)) {
        $device = 'Mobile';
    }

    $models = [
        'iPhone' => '/iPhone/',
        'iPad' => '/iPad/',
        'Samsung' => '/SM-[A-Z0-9]+|Galaxy[^;)]*/',
        'Xiaomi' => '/Redmi[^;)]*|Mi \d[^;)]*|POCO[^;)]*/',
        'Huawei' => '/HUAWEI[^;)]*|Honor[^;)]*/',
        'Pixel' => '/Pixel[^;)]*/',
    ];
    foreach ($models as $name => $regex) {
        if (preg_match($regex, $ua, $m)) {
            $model = trim($m[0]);
            break;
        }
    }

    return [
        'agent' => $agent,
        'version' => substr($version, 0, 20),
        'platform' => $platform,
        'device' => $device,
        'model' => substr($model, 0, 60),
    ];
}

/**
 * Classify a referrer URL.
 *
 * @return array{domain:string,source_name:string,source_channel:string,search_term:string,search_engine:string}
 */
function ad_stats_parse_referrer(string $referrer): array
{
    $out = [
        'domain' => '',
        'source_name' => '',
        'source_channel' => 'direct',
        'search_term' => '',
        'search_engine' => '',
    ];
    if ($referrer === '') {
        return $out;
    }

    $host = strtolower((string) parse_url($referrer, PHP_URL_HOST));
    if ($host === '') {
        return $out;
    }
    $host = preg_replace('/^www\./', '', $host) ?? $host;
    $out['domain'] = substr($host, 0, 120);

    $searchEngines = [
        'google' => '/^(.*\.)?google\./',
        'bing' => '/^(.*\.)?bing\.com$/',
        'yahoo' => '/^(.*\.)?search\.yahoo\.|^(.*\.)?yahoo\./',
        'duckduckgo' => '/duckduckgo\.com$/',
        'yandex' => '/yandex\./',
        'baidu' => '/baidu\.com$/',
        'ecosia' => '/ecosia\.org$/',
        'brave' => '/search\.brave\.com$/',
        'startpage' => '/startpage\.com$/',
        'qwant' => '/qwant\.com$/',
        'ask' => '/ask\.com$/',
        'aol' => '/search\.aol\./',
        'naver' => '/naver\.com$/',
        'seznam' => '/seznam\.cz$/',
        'sogou' => '/sogou\.com$/',
    ];
    foreach ($searchEngines as $engine => $regex) {
        if (preg_match($regex, $host)) {
            $out['source_name'] = $engine;
            $out['source_channel'] = 'search';
            $out['search_engine'] = $engine;
            parse_str((string) parse_url($referrer, PHP_URL_QUERY), $query);
            foreach (['q', 'query', 'p', 'text', 'wd', 'word', 'keywords', 'keyword', 'search'] as $key) {
                if (!empty($query[$key]) && is_string($query[$key])) {
                    $out['search_term'] = mb_substr(trim($query[$key]), 0, 120, 'UTF-8');
                    break;
                }
            }
            return $out;
        }
    }

    $social = [
        'facebook' => '/(^|\.)facebook\.com$|(^|\.)fb\.me$/',
        'instagram' => '/(^|\.)instagram\.com$/',
        'linkedin' => '/(^|\.)linkedin\.com$/',
        'twitter' => '/(^|\.)twitter\.com$|(^|\.)x\.com$/',
        'telegram' => '/(^|\.)t\.me$|(^|\.)telegram\.(me|org)$/',
        'whatsapp' => '/(^|\.)wa\.me$|(^|\.)whatsapp\.com$/',
        'pinterest' => '/(^|\.)pinterest\./',
        'youtube' => '/(^|\.)youtube\.com$|(^|\.)youtu\.be$/',
        'aparat' => '/(^|\.)aparat\.com$/',
        'rubika' => '/(^|\.)rubika\.ir$/',
        'bale' => '/(^|\.)ble\.ir$/',
        'eitaa' => '/(^|\.)eitaa\.com$/',
    ];
    foreach ($social as $name => $regex) {
        if (preg_match($regex, $host)) {
            $out['source_name'] = $name;
            $out['source_channel'] = 'social';
            return $out;
        }
    }

    $out['source_name'] = $out['domain'];
    $out['source_channel'] = 'referral';
    return $out;
}

function ad_stats_country(string $ip = ''): string
{
    foreach (['HTTP_CF_IPCOUNTRY', 'HTTP_X_COUNTRY_CODE', 'HTTP_X_GEOIP_COUNTRY', 'GEOIP_COUNTRY_CODE'] as $key) {
        $value = strtoupper(trim((string) ($_SERVER[$key] ?? '')));
        if (preg_match('/^[A-Z]{2}$/', $value)) {
            return $value;
        }
    }
    // Optional: PHP geoip extension (if the host has it installed).
    if ($ip !== '' && function_exists('geoip_country_code_by_name')) {
        $code = @geoip_country_code_by_name($ip);
        if (is_string($code) && preg_match('/^[A-Z]{2}$/', strtoupper($code))) {
            return strtoupper($code);
        }
    }
    return '';
}

function ad_stats_human_time(int $seconds): string
{
    if ($seconds < 60) {
        return 'چند لحظه';
    }
    $minutes = (int) floor($seconds / 60);
    if ($minutes < 60) {
        return $minutes . ' دقیقه';
    }
    $hours = (int) floor($minutes / 60);
    $rest = $minutes % 60;
    return $hours . ' ساعت' . ($rest > 0 ? ' و ' . $rest . ' دقیقه' : '');
}

/**
 * Human readable label for a tracked URI.
 */
function ad_stats_page_label(string $uri): string
{
    $path = trim((string) parse_url($uri, PHP_URL_PATH), '/');
    $static = [
        '' => 'صفحه اصلی',
        'about' => 'درباره ما',
        'products' => 'محصولات',
        'contact' => 'تماس با ما',
        'blog' => 'اخبار و مقالات',
        'feature' => 'ویژگی‌ها',
        'features' => 'ویژگی‌ها',
        'countries' => 'کشورها',
        'training' => 'آموزش',
        'testimonial' => 'نظرات مشتریان',
        'testimonials' => 'نظرات مشتریان',
    ];
    if (isset($static[$path])) {
        return $static[$path];
    }
    if (preg_match('#^product/(.+)$#', $path, $m)) {
        return 'محصول: ' . rawurldecode($m[1]);
    }
    if (preg_match('#^blog-single/(.+)$#', $path, $m)) {
        return 'نوشته: ' . rawurldecode($m[1]);
    }
    if (preg_match('#^blog/(.+)$#', $path, $m)) {
        return 'دسته اخبار: ' . rawurldecode($m[1]);
    }
    return '/' . $path . '/';
}

/* -------------------------------------------------------------------------
 * Tracking
 * ---------------------------------------------------------------------- */

/**
 * Record one page view. Never throws: analytics must not break the site.
 *
 * @param string $path  Clean request path (language prefix removed)
 * @param string $type  page | product | post | category
 */
function ad_stats_track(string $path, string $type = 'page'): void
{
    if (!ad_stats_enabled() || PHP_SAPI === 'cli') {
        return;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return;
    }
    if (!empty($_SERVER['HTTP_DNT']) && $_SERVER['HTTP_DNT'] === '1') {
        return;
    }
    // Never count the admin panel sessions (editors browsing the public site).
    if (!empty($_COOKIE['ad_user_sess'])) {
        return;
    }

    $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

    try {
        ad_stats_ensure_schema();
        $db = ad_db();
        $today = ad_stats_today();
        $now = date('Y-m-d H:i:s');

        if (ad_stats_is_bot($ua)) {
            $stmt = $db->prepare(
                'INSERT INTO stats_exclusions (last_counter, reason, count) VALUES (?, ?, 1)
                 ON DUPLICATE KEY UPDATE count = count + 1'
            );
            $stmt->execute([$today, 'bot']);
            return;
        }

        $ip = ad_stats_client_ip();
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            $stmt = $db->prepare(
                'INSERT INTO stats_exclusions (last_counter, reason, count) VALUES (?, ?, 1)
                 ON DUPLICATE KEY UPDATE count = count + 1'
            );
            $stmt->execute([$today, 'invalid_ip']);
            return;
        }

        $ipHash = ad_stats_ip_hash($ip);
        $parsed = ad_stats_parse_ua($ua);
        $uri = '/' . trim($path, '/') . (trim($path, '/') === '' ? '' : '/');

        $referrer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $ownHost = strtolower((string) parse_url((string) (ad_config()['site_url'] ?? ''), PHP_URL_HOST));
        $ownHost = preg_replace('/^www\./', '', (string) $ownHost) ?? '';
        $refHost = strtolower((string) parse_url($referrer, PHP_URL_HOST));
        $refHost = preg_replace('/^www\./', '', $refHost) ?? '';
        if ($refHost !== '' && $ownHost !== '' && $refHost === $ownHost) {
            $referrer = ''; // internal navigation is not a source
        }
        $ref = ad_stats_parse_referrer($referrer);
        $country = ad_stats_country($ip);

        // 1) Visitor row for today
        $stmt = $db->prepare(
            'SELECT ID, last_view FROM stats_visitor
             WHERE last_counter = ? AND ip = ? AND agent = ? AND platform = ? AND version = ?
             LIMIT 1'
        );
        $stmt->execute([$today, $ipHash, $parsed['agent'], $parsed['platform'], $parsed['version']]);
        $visitor = $stmt->fetch() ?: null;

        $newSession = true;
        if ($visitor) {
            $lastView = strtotime((string) $visitor['last_view']) ?: 0;
            $newSession = (time() - $lastView) > AD_STATS_SESSION_GAP;
            $visitorId = (int) $visitor['ID'];
            $db->prepare(
                'UPDATE stats_visitor SET hits = hits + 1, last_view = ?, last_page = ? WHERE ID = ?'
            )->execute([$now, $uri, $visitorId]);
        } else {
            $db->prepare(
                'INSERT INTO stats_visitor
                 (last_counter, referred, source_name, source_channel, agent, platform, version, device, model, ip,
                  location, city, region, continent, user_id, UAString, hits, first_page, first_view, last_page, last_view)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            )->execute([
                $today,
                substr($referrer, 0, 255),
                substr($ref['source_name'], 0, 60),
                substr($ref['source_channel'], 0, 30),
                substr($parsed['agent'], 0, 60),
                substr($parsed['platform'], 0, 60),
                substr($parsed['version'], 0, 20),
                substr($parsed['device'], 0, 30),
                substr($parsed['model'], 0, 60),
                $ipHash,
                $country,
                '',
                '',
                '',
                0,
                $ua,
                1,
                $uri,
                $now,
                $uri,
                $now,
            ]);
            $visitorId = (int) $db->lastInsertId();
        }

        // 2) Daily visit counter per visitor
        $db->prepare(
            'INSERT INTO stats_visit (last_counter, ip, visit) VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE visit = visit + 1'
        )->execute([$today, $ipHash]);

        // 3) Page counter
        $db->prepare(
            'INSERT INTO stats_pages (uri, type, last_counter, count) VALUES (?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE count = count + 1'
        )->execute([$uri, $type, $today]);

        // 4) Visitor ↔ page relationship
        if ($visitorId > 0) {
            $db->prepare(
                'INSERT INTO stats_visitor_relationships (visitor_id, uri, last_counter, count) VALUES (?, ?, ?, 1)
                 ON DUPLICATE KEY UPDATE count = count + 1'
            )->execute([$visitorId, $uri, $today]);
        }

        // 5) Online now
        $db->prepare(
            'INSERT INTO stats_useronline (ip, last_counter, timestamp, referred, agent, platform, version, location, page_uri, hit_count)
             VALUES (?,?,?,?,?,?,?,?,?,1)
             ON DUPLICATE KEY UPDATE timestamp = VALUES(timestamp), page_uri = VALUES(page_uri), hit_count = hit_count + 1'
        )->execute([$ipHash, $today, $now, substr($referrer, 0, 255), $parsed['agent'], $parsed['platform'], $parsed['version'], $country, $uri]);

        // 6) Sources
        if ($ref['domain'] !== '') {
            $db->prepare(
                'INSERT INTO stats_referrals (last_counter, domain, uri, channel, hits) VALUES (?,?,?,?,1)
                 ON DUPLICATE KEY UPDATE hits = hits + 1'
            )->execute([$today, $ref['domain'], substr($referrer, 0, 255), $ref['source_channel']]);
        }
        if ($ref['search_engine'] !== '' && $ref['search_term'] !== '') {
            $db->prepare(
                'INSERT INTO stats_search (last_counter, engine, term, hits) VALUES (?,?,?,1)
                 ON DUPLICATE KEY UPDATE hits = hits + 1'
            )->execute([$today, $ref['search_engine'], $ref['search_term']]);
        }

        // Opportunistic cleanup of stale "online" rows (no cron needed).
        if (random_int(1, 20) === 1) {
            $db->prepare('DELETE FROM stats_useronline WHERE timestamp < ?')
                ->execute([date('Y-m-d H:i:s', time() - 86400)]);
        }

        // 7) Daily totals
        $db->prepare(
            'INSERT INTO stats_summary_totals (date, visitors, visits, views) VALUES (?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE visitors = visitors + VALUES(visitors), visits = visits + VALUES(visits), views = views + 1'
        )->execute([$today, $visitor ? 0 : 1, $newSession ? 1 : 0]);
    } catch (Throwable $e) {
        // Silent: statistics must never break a page.
        if (function_exists('error_log')) {
            error_log('[stats] ' . $e->getMessage());
        }
    }
}

/* -------------------------------------------------------------------------
 * Reporting
 * ---------------------------------------------------------------------- */

/**
 * @return array{from:string,to:string,label:string,days:int}
 */
function ad_stats_range(string $range): array
{
    $today = ad_stats_today();
    switch ($range) {
        case 'today':
            return ['from' => $today, 'to' => $today, 'label' => 'امروز', 'days' => 1];
        case 'yesterday':
            $day = date('Y-m-d', strtotime('-1 day'));
            return ['from' => $day, 'to' => $day, 'label' => 'دیروز', 'days' => 1];
        case '7':
            return ['from' => date('Y-m-d', strtotime('-6 days')), 'to' => $today, 'label' => '۷ روز گذشته', 'days' => 7];
        case '90':
            return ['from' => date('Y-m-d', strtotime('-89 days')), 'to' => $today, 'label' => '۹۰ روز گذشته', 'days' => 90];
        case '365':
            return ['from' => date('Y-m-d', strtotime('-364 days')), 'to' => $today, 'label' => '۱ سال گذشته', 'days' => 365];
        case '30':
        default:
            return ['from' => date('Y-m-d', strtotime('-29 days')), 'to' => $today, 'label' => '۳۰ روز گذشته', 'days' => 30];
    }
}

/**
 * @return array{visitors:int,visits:int,views:int,bounce:int}
 */
function ad_stats_totals(string $from, string $to): array
{
    ad_stats_ensure_schema();
    $db = ad_db();
    $stmt = $db->prepare(
        'SELECT COALESCE(SUM(visitors),0) AS visitors, COALESCE(SUM(visits),0) AS visits, COALESCE(SUM(views),0) AS views
         FROM stats_summary_totals WHERE date BETWEEN ? AND ?'
    );
    $stmt->execute([$from, $to]);
    $row = $stmt->fetch() ?: [];

    $bounce = $db->prepare(
        'SELECT COUNT(*) FROM stats_visitor WHERE last_counter BETWEEN ? AND ? AND hits <= 1'
    );
    $bounce->execute([$from, $to]);

    return [
        'visitors' => (int) ($row['visitors'] ?? 0),
        'visits' => (int) ($row['visits'] ?? 0),
        'views' => (int) ($row['views'] ?? 0),
        'bounce' => (int) $bounce->fetchColumn(),
    ];
}

/**
 * Daily series, gaps filled with zeros.
 *
 * @return list<array{date:string,visitors:int,visits:int,views:int}>
 */
function ad_stats_series(string $from, string $to): array
{
    ad_stats_ensure_schema();
    $stmt = ad_db()->prepare(
        'SELECT date, visitors, visits, views FROM stats_summary_totals WHERE date BETWEEN ? AND ? ORDER BY date ASC'
    );
    $stmt->execute([$from, $to]);
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[(string) $row['date']] = $row;
    }

    $series = [];
    $cursor = strtotime($from);
    $end = strtotime($to);
    while ($cursor !== false && $cursor <= $end) {
        $day = date('Y-m-d', $cursor);
        $row = $rows[$day] ?? null;
        $series[] = [
            'date' => $day,
            'visitors' => (int) ($row['visitors'] ?? 0),
            'visits' => (int) ($row['visits'] ?? 0),
            'views' => (int) ($row['views'] ?? 0),
        ];
        $cursor = strtotime('+1 day', $cursor);
    }
    return $series;
}

/**
 * @return list<array{uri:string,count:int}>
 */
function ad_stats_top_pages(string $from, string $to, int $limit = 10): array
{
    ad_stats_ensure_schema();
    $stmt = ad_db()->prepare(
        'SELECT uri, SUM(count) AS count FROM stats_pages WHERE last_counter BETWEEN ? AND ?
         GROUP BY uri ORDER BY count DESC LIMIT ' . max(1, $limit)
    );
    $stmt->execute([$from, $to]);
    return array_map(static fn (array $r): array => ['uri' => (string) $r['uri'], 'count' => (int) $r['count']], $stmt->fetchAll());
}

/**
 * @return list<array{domain:string,channel:string,count:int}>
 */
function ad_stats_referrers(string $from, string $to, int $limit = 10): array
{
    ad_stats_ensure_schema();
    $stmt = ad_db()->prepare(
        'SELECT domain, MAX(channel) AS channel, SUM(hits) AS count FROM stats_referrals WHERE last_counter BETWEEN ? AND ?
         GROUP BY domain ORDER BY count DESC LIMIT ' . max(1, $limit)
    );
    $stmt->execute([$from, $to]);
    return array_map(static fn (array $r): array => [
        'domain' => (string) $r['domain'],
        'channel' => (string) $r['channel'],
        'count' => (int) $r['count'],
    ], $stmt->fetchAll());
}

/**
 * @return list<array{engine:string,term:string,count:int}>
 */
function ad_stats_searches(string $from, string $to, int $limit = 10): array
{
    ad_stats_ensure_schema();
    $stmt = ad_db()->prepare(
        'SELECT engine, term, SUM(hits) AS count FROM stats_search WHERE last_counter BETWEEN ? AND ?
         GROUP BY engine, term ORDER BY count DESC LIMIT ' . max(1, $limit)
    );
    $stmt->execute([$from, $to]);
    return array_map(static fn (array $r): array => [
        'engine' => (string) $r['engine'],
        'term' => (string) $r['term'],
        'count' => (int) $r['count'],
    ], $stmt->fetchAll());
}

/**
 * Breakdown of visitors by a whitelisted column.
 *
 * @return list<array{label:string,count:int}>
 */
function ad_stats_breakdown(string $column, string $from, string $to, int $limit = 8): array
{
    $allowed = ['agent', 'platform', 'device', 'location', 'source_channel', 'source_name'];
    if (!in_array($column, $allowed, true)) {
        return [];
    }
    ad_stats_ensure_schema();
    $stmt = ad_db()->prepare(
        "SELECT `$column` AS label, COUNT(*) AS count FROM stats_visitor WHERE last_counter BETWEEN ? AND ?
         GROUP BY `$column` ORDER BY count DESC LIMIT " . max(1, $limit)
    );
    $stmt->execute([$from, $to]);
    return array_map(static fn (array $r): array => [
        'label' => (string) ($r['label'] !== '' ? $r['label'] : 'نامشخص'),
        'count' => (int) $r['count'],
    ], $stmt->fetchAll());
}

function ad_stats_online_count(): int
{
    ad_stats_ensure_schema();
    $stmt = ad_db()->prepare('SELECT COUNT(*) FROM stats_useronline WHERE timestamp >= ?');
    $stmt->execute([date('Y-m-d H:i:s', time() - AD_STATS_ONLINE_SECONDS)]);
    return (int) $stmt->fetchColumn();
}

/**
 * @return list<array<string,mixed>>
 */
function ad_stats_online_list(int $limit = 20): array
{
    ad_stats_ensure_schema();
    $stmt = ad_db()->prepare(
        'SELECT * FROM stats_useronline WHERE timestamp >= ? ORDER BY timestamp DESC LIMIT ' . max(1, $limit)
    );
    $stmt->execute([date('Y-m-d H:i:s', time() - AD_STATS_ONLINE_SECONDS)]);
    return $stmt->fetchAll();
}

/**
 * @return list<array<string,mixed>>
 */
function ad_stats_recent_visitors(string $from, string $to, int $limit = 25): array
{
    ad_stats_ensure_schema();
    $stmt = ad_db()->prepare(
        'SELECT * FROM stats_visitor WHERE last_counter BETWEEN ? AND ? ORDER BY last_view DESC LIMIT ' . max(1, $limit)
    );
    $stmt->execute([$from, $to]);
    return $stmt->fetchAll();
}

/**
 * Delete rows older than N days (0 disables).
 */
function ad_stats_prune(int $days): int
{
    if ($days < 1) {
        return 0;
    }
    ad_stats_ensure_schema();
    $db = ad_db();
    $cutoff = date('Y-m-d', strtotime('-' . $days . ' days'));
    $deleted = 0;
    $queries = [
        'DELETE FROM stats_visitor WHERE last_counter < ?',
        'DELETE FROM stats_visit WHERE last_counter < ?',
        'DELETE FROM stats_visitor_relationships WHERE last_counter < ?',
        'DELETE FROM stats_pages WHERE last_counter < ?',
        'DELETE FROM stats_search WHERE last_counter < ?',
        'DELETE FROM stats_referrals WHERE last_counter < ?',
        'DELETE FROM stats_exclusions WHERE last_counter < ?',
        'DELETE FROM stats_summary_totals WHERE date < ?',
    ];
    foreach ($queries as $sql) {
        $stmt = $db->prepare($sql);
        $stmt->execute([$cutoff]);
        $deleted += $stmt->rowCount();
    }
    $db->prepare('DELETE FROM stats_useronline WHERE timestamp < ?')
        ->execute([date('Y-m-d H:i:s', time() - AD_STATS_ONLINE_SECONDS)]);
    return $deleted;
}

/**
 * Rows for CSV export.
 *
 * @return list<array<int,string|int>>
 */
function ad_stats_export_rows(string $from, string $to): array
{
    ad_stats_ensure_schema();
    $stmt = ad_db()->prepare(
        'SELECT last_counter, last_view, first_page, last_page, hits, agent, platform, device, location,
                source_name, source_channel, referred, ip
         FROM stats_visitor WHERE last_counter BETWEEN ? AND ? ORDER BY last_view DESC'
    );
    $stmt->execute([$from, $to]);
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[] = [
            (string) $row['last_counter'],
            (string) $row['last_view'],
            (string) $row['first_page'],
            (string) $row['last_page'],
            (int) $row['hits'],
            (string) $row['agent'],
            (string) $row['platform'],
            (string) $row['device'],
            (string) $row['location'],
            (string) $row['source_name'],
            (string) $row['source_channel'],
            (string) $row['referred'],
            substr((string) $row['ip'], 0, 16),
        ];
    }
    return $rows;
}
