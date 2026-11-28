<?php

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

/**
 * Root-absolute media URLs for front (fixes /ru/product/ relative paths).
 *
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function ad_service_normalize_public_row(array $row): array
{
    foreach (['cover', 'icon'] as $field) {
        $path = trim((string) ($row[$field] ?? ''));
        if ($path !== '') {
            $row[$field] = ad_public_upload_url($path);
        }
    }
    return $row;
}

function ad_services_ensure_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $db = ad_db();

    // Create services table (without old pricing columns)
    $db->exec(
        "CREATE TABLE IF NOT EXISTS `services` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `title` VARCHAR(180) NOT NULL,
          `slug` VARCHAR(200) NOT NULL,
          `summary` TEXT NULL,
          `content` MEDIUMTEXT NULL,
          `cover` VARCHAR(255) NOT NULL DEFAULT '',
          `icon` VARCHAR(255) NOT NULL DEFAULT '',
          `meta_title` VARCHAR(255) NOT NULL DEFAULT '',
          `meta_description` VARCHAR(500) NOT NULL DEFAULT '',
          `meta_keywords` VARCHAR(500) NOT NULL DEFAULT '',
          `currency` CHAR(3) NOT NULL DEFAULT 'IRR',
          `availability` ENUM('InStock','OutOfStock','PreOrder') NOT NULL DEFAULT 'InStock',
          `sku` VARCHAR(80) NOT NULL DEFAULT '',
          `brand_name` VARCHAR(120) NOT NULL DEFAULT 'Bavarplast',
          `rating_value` DECIMAL(2,1) NULL DEFAULT NULL,
          `review_count` INT UNSIGNED NOT NULL DEFAULT 0,
          `review_author` VARCHAR(120) NOT NULL DEFAULT '',
          `review_body` TEXT NULL,
          `review_date` DATE NULL DEFAULT NULL,
          `sort_order` INT NOT NULL DEFAULT 0,
          `is_active` TINYINT(1) NOT NULL DEFAULT 1,
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_services_slug` (`slug`),
          KEY `idx_services_active_sort` (`is_active`, `sort_order`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    // Create service_pricing_tiers table
    $db->exec(
        "CREATE TABLE IF NOT EXISTS `service_pricing_tiers` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `service_id` INT UNSIGNED NOT NULL,
          `min_weight` DECIMAL(10,2) NOT NULL,
          `max_weight` DECIMAL(10,2) NULL DEFAULT NULL,
          `price_per_kg` DECIMAL(15,2) NULL DEFAULT NULL,
          `sort_order` INT NOT NULL DEFAULT 0,
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_spt_service_sort` (`service_id`, `sort_order`),
          CONSTRAINT `fk_spt_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    // Migration: Remove old pricing columns from services if they exist
    $cols = $db->query('SHOW COLUMNS FROM services')->fetchAll(PDO::FETCH_COLUMN);
    $oldCols = ['min_weight', 'max_weight', 'price_per_kg'];
    foreach ($oldCols as $col) {
        if (in_array($col, $cols, true)) {
            $db->exec("ALTER TABLE services DROP COLUMN `$col`");
        }
    }

    // Add additional columns if they don't exist (for existing installations)
    $extraCols = [
        'meta_title' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'meta_description' => "VARCHAR(500) NOT NULL DEFAULT ''",
        'meta_keywords' => "VARCHAR(500) NOT NULL DEFAULT ''",
        'currency' => "CHAR(3) NOT NULL DEFAULT 'IRR'",
        'availability' => "ENUM('InStock','OutOfStock','PreOrder') NOT NULL DEFAULT 'InStock'",
        'sku' => "VARCHAR(80) NOT NULL DEFAULT ''",
        'brand_name' => "VARCHAR(120) NOT NULL DEFAULT 'Bavarplast'",
        'rating_value' => "DECIMAL(2,1) NULL DEFAULT NULL",
        'review_count' => "INT UNSIGNED NOT NULL DEFAULT 0",
        'review_author' => "VARCHAR(120) NOT NULL DEFAULT ''",
        'review_body' => "TEXT NULL",
        'review_date' => "DATE NULL DEFAULT NULL",
    ];
    foreach ($extraCols as $col => $def) {
        if (!in_array($col, $cols, true)) {
            $db->exec("ALTER TABLE services ADD COLUMN `$col` $def");
        }
    }

    // Add multilingual columns if they don't exist
    $langCols = [
        'title_ru' => "VARCHAR(180) NOT NULL DEFAULT ''",
        'title_hy' => "VARCHAR(180) NOT NULL DEFAULT ''",
        'summary_ru' => "TEXT NULL",
        'summary_hy' => "TEXT NULL",
        'content_ru' => "MEDIUMTEXT NULL",
        'content_hy' => "MEDIUMTEXT NULL",
        'slug_ru' => "VARCHAR(200) NOT NULL DEFAULT ''",
        'slug_hy' => "VARCHAR(200) NOT NULL DEFAULT ''",
        'title_ar' => "VARCHAR(180) NOT NULL DEFAULT ''",
        'summary_ar' => "TEXT NULL",
        'content_ar' => "MEDIUMTEXT NULL",
        'slug_ar' => "VARCHAR(200) NOT NULL DEFAULT ''",
        'title_ka' => "VARCHAR(180) NOT NULL DEFAULT ''",
        'summary_ka' => "TEXT NULL",
        'content_ka' => "MEDIUMTEXT NULL",
        'slug_ka' => "VARCHAR(200) NOT NULL DEFAULT ''",
    ];
    foreach ($langCols as $col => $def) {
        if (!in_array($col, $cols, true)) {
            $db->exec("ALTER TABLE services ADD COLUMN `$col` $def");
        }
    }
    $done = true;
}

/**
 * @return list<array<string, mixed>>
 */
function ad_service_get_pricing_tiers(int $serviceId): array
{
    ad_services_ensure_schema();
    $stmt = ad_db()->prepare(
        'SELECT * FROM service_pricing_tiers WHERE service_id = ? ORDER BY sort_order ASC, min_weight ASC'
    );
    $stmt->execute([$serviceId]);
    return $stmt->fetchAll() ?: [];
}

/**
 * @return array<string, mixed>|null
 */
function ad_service_find_by_slug(string $slug): ?array
{
    ad_services_ensure_schema();
    $slug = trim($slug);
    if ($slug === '') {
        return null;
    }
    $stmt = ad_db()->prepare(
        'SELECT * FROM services
         WHERE is_active = 1
           AND (slug = ? OR slug_ru = ? OR slug_hy = ? OR slug_ar = ? OR slug_ka = ?)
         LIMIT 1'
    );
    $stmt->execute([$slug, $slug, $slug, $slug, $slug]);
    $row = $stmt->fetch();
    if ($row) {
        $row = ad_service_normalize_public_row($row);
        $row['pricing_tiers'] = ad_service_get_pricing_tiers((int) $row['id']);
    }
    return $row ?: null;
}

/**
 * @return list<array<string, mixed>>
 */
function ad_service_list_active(int $limit = 0): array
{
    ad_services_ensure_schema();
    $sql = 'SELECT id, title, title_ru, title_hy, title_ar, title_ka, slug, slug_ru, slug_hy, slug_ar, slug_ka,
                   summary, summary_ru, summary_hy, summary_ar, summary_ka, content, content_ru, content_hy, content_ar, content_ka,
                   cover, sort_order, is_active
            FROM services WHERE is_active = 1 ORDER BY sort_order ASC, id ASC';
    if ($limit > 0) {
        $sql .= ' LIMIT ' . (int) $limit;
    }
    $rows = ad_db()->query($sql)->fetchAll() ?: [];
    return array_map('ad_service_normalize_public_row', $rows);
}

function ad_service_localized_field(array $row, string $field, string $lang = ''): string
{
    $lang = $lang ?: getCurrentLanguage();
    $suffix = $lang === 'en' ? '' : '_' . $lang;
    $key = $field . $suffix;
    $value = $row[$key] ?? null;
    if ($value === '' || $value === null) {
        return ad_public_copy((string) ($row[$field] ?? ''), $lang);
    }
    return ad_public_copy((string) $value, $lang);
}

function ad_service_localized_slug(array $row, string $lang = ''): string
{
    unset($lang);

    return trim((string) ($row['slug'] ?? ''));
}

function ad_service_public_url(array $row, string $lang = ''): string
{
    return url('product/' . ad_service_localized_slug($row, $lang), $lang);
}

function ad_service_unique_slug(string $slug, int $excludeId = 0): string
{
    ad_services_ensure_schema();
    $base = ad_slugify($slug);
    $candidate = $base;
    $n = 0;
    $db = ad_db();
    while (true) {
        $stmt = $db->prepare('SELECT id FROM services WHERE slug = ? LIMIT 1');
        $stmt->execute([$candidate]);
        $row = $stmt->fetch();
        if (!$row || (int) $row['id'] === $excludeId) {
            return $candidate;
        }
        $n++;
        $candidate = $base . '-' . $n;
        if (mb_strlen($candidate) > 200) {
            $candidate = mb_substr($base, 0, 190, 'UTF-8') . '-' . $n;
        }
    }
}