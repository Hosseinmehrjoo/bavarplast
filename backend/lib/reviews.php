<?php

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

/**
 * Customer reviews for products (services).
 * Anyone can submit a review with a name only; the admin must approve it before it is shown.
 */

function ad_reviews_ensure_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    ad_db()->exec(
        "CREATE TABLE IF NOT EXISTS `product_reviews` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `service_id` INT UNSIGNED NOT NULL,
          `author_name` VARCHAR(120) NOT NULL,
          `rating` TINYINT UNSIGNED NOT NULL DEFAULT 5,
          `body` TEXT NOT NULL,
          `status` ENUM('pending','approved','spam') NOT NULL DEFAULT 'pending',
          `ip_hash` VARCHAR(64) NOT NULL DEFAULT '',
          `user_agent` VARCHAR(255) NOT NULL DEFAULT '',
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_reviews_service_status` (`service_id`, `status`, `created_at`),
          KEY `idx_reviews_status` (`status`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $done = true;
}

function ad_reviews_ip_hash(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if ($ip === '') {
        $ip = '0.0.0.0';
    }

    return hash('sha256', $ip . '|' . (string) (ad_config()['app_key'] ?? 'ana') . '|review');
}

/**
 * @return array<string, mixed>|null
 */
function ad_reviews_get(int $id): ?array
{
    ad_reviews_ensure_schema();
    if ($id < 1) {
        return null;
    }
    $stmt = ad_db()->prepare('SELECT * FROM product_reviews WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    return $row ?: null;
}

/**
 * Approved reviews, newest first.
 *
 * @return list<array<string, mixed>>
 */
function ad_reviews_approved_for_service(int $serviceId, int $limit = 50): array
{
    ad_reviews_ensure_schema();
    if ($serviceId < 1) {
        return [];
    }
    $limit = max(1, min(200, $limit));
    $stmt = ad_db()->prepare(
        "SELECT id, author_name, rating, body, created_at
         FROM product_reviews
         WHERE service_id = ? AND status = 'approved'
         ORDER BY created_at DESC, id DESC
         LIMIT " . $limit
    );
    $stmt->execute([$serviceId]);

    return $stmt->fetchAll() ?: [];
}

/**
 * @return array{count:int,avg:float}
 */
function ad_reviews_summary(int $serviceId): array
{
    ad_reviews_ensure_schema();
    if ($serviceId < 1) {
        return ['count' => 0, 'avg' => 0.0];
    }
    $stmt = ad_db()->prepare(
        "SELECT COUNT(*) AS c, AVG(rating) AS a
         FROM product_reviews
         WHERE service_id = ? AND status = 'approved'"
    );
    $stmt->execute([$serviceId]);
    $row = $stmt->fetch() ?: [];
    $count = (int) ($row['c'] ?? 0);
    $avg = $count > 0 ? round((float) ($row['a'] ?? 0), 1) : 0.0;

    return ['count' => $count, 'avg' => $avg];
}

/**
 * Public submission: name + rating + body only. Always stored as "pending".
 *
 * @return array{id:int,status:string}
 */
function ad_reviews_create(int $serviceId, string $name, int $rating, string $body): array
{
    ad_reviews_ensure_schema();
    if ($serviceId < 1) {
        throw new RuntimeException('محصول معتبر نیست.');
    }

    $stmt = ad_db()->prepare('SELECT id FROM services WHERE id = ? AND is_active = 1 LIMIT 1');
    $stmt->execute([$serviceId]);
    if (!$stmt->fetch()) {
        throw new RuntimeException('محصول یافت نشد.');
    }

    $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    $body = trim($body);
    $rating = (int) $rating;

    if ($name === '' || mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 120) {
        throw new RuntimeException('نام باید بین ۲ تا ۱۲۰ کاراکتر باشد.');
    }
    if ($body === '' || mb_strlen($body, 'UTF-8') < 3 || mb_strlen($body, 'UTF-8') > 2000) {
        throw new RuntimeException('متن نظر باید بین ۳ تا ۲۰۰۰ کاراکتر باشد.');
    }
    if ($rating < 1 || $rating > 5) {
        throw new RuntimeException('امتیاز باید بین ۱ تا ۵ باشد.');
    }

    $ipHash = ad_reviews_ip_hash();
    $recent = ad_db()->prepare(
        'SELECT id FROM product_reviews
         WHERE ip_hash = ? AND created_at >= (NOW() - INTERVAL 1 MINUTE)
         LIMIT 1'
    );
    $recent->execute([$ipHash]);
    if ($recent->fetch()) {
        throw new RuntimeException('لطفاً کمی بعد دوباره تلاش کنید.');
    }

    $ua = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255, 'UTF-8');
    $ins = ad_db()->prepare(
        "INSERT INTO product_reviews (service_id, author_name, rating, body, status, ip_hash, user_agent)
         VALUES (?, ?, ?, ?, 'pending', ?, ?)"
    );
    $ins->execute([$serviceId, $name, $rating, $body, $ipHash, $ua]);

    return [
        'id' => (int) ad_db()->lastInsertId(),
        'status' => 'pending',
    ];
}

/**
 * @return list<array<string, mixed>>
 */
function ad_reviews_admin_list(string $status = ''): array
{
    ad_reviews_ensure_schema();
    $sql = 'SELECT r.*, s.title AS service_title, s.slug AS service_slug
            FROM product_reviews r
            LEFT JOIN services s ON s.id = r.service_id';
    $params = [];
    if ($status !== '' && in_array($status, ['pending', 'approved', 'spam'], true)) {
        $sql .= ' WHERE r.status = ?';
        $params[] = $status;
    }
    $sql .= ' ORDER BY r.created_at DESC, r.id DESC LIMIT 300';
    if ($params) {
        $stmt = ad_db()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll() ?: [];
    }

    return ad_db()->query($sql)->fetchAll() ?: [];
}

function ad_reviews_count_by_status(string $status = ''): int
{
    ad_reviews_ensure_schema();
    if ($status === '') {
        return (int) ad_db()->query('SELECT COUNT(*) FROM product_reviews')->fetchColumn();
    }
    $stmt = ad_db()->prepare('SELECT COUNT(*) FROM product_reviews WHERE status = ?');
    $stmt->execute([$status]);

    return (int) $stmt->fetchColumn();
}

function ad_reviews_set_status(int $id, string $status): void
{
    ad_reviews_ensure_schema();
    if ($id < 1 || !in_array($status, ['pending', 'approved', 'spam'], true)) {
        return;
    }
    ad_db()->prepare('UPDATE product_reviews SET status = ? WHERE id = ?')->execute([$status, $id]);
}

function ad_reviews_delete(int $id): void
{
    ad_reviews_ensure_schema();
    if ($id < 1) {
        return;
    }
    ad_db()->prepare('DELETE FROM product_reviews WHERE id = ?')->execute([$id]);
}
