<?php
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
require_once dirname(__DIR__) . '/lib/reviews.php';
ad_require_capability('services');
ad_reviews_ensure_schema();

$statusFilter = trim((string) ($_GET['status'] ?? ''));
if (!in_array($statusFilter, ['', 'pending', 'approved', 'spam'], true)) {
    $statusFilter = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!ad_csrf_check($_POST['csrf'] ?? null)) {
        ad_flash_set('err', 'نشست نامعتبر است.');
        header('Location: reviews.php');
        exit;
    }
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $returnStatus = trim((string) ($_POST['return_status'] ?? $statusFilter));
    $redirect = 'reviews.php' . ($returnStatus !== '' ? '?status=' . rawurlencode($returnStatus) : '');

    try {
        if ($action === 'approve' && $id > 0) {
            ad_reviews_set_status($id, 'approved');
            ad_flash_set('ok', 'نظر تایید و در سایت نمایش داده می‌شود.');
        } elseif ($action === 'pending' && $id > 0) {
            ad_reviews_set_status($id, 'pending');
            ad_flash_set('ok', 'نظر به حالت در انتظار برگشت.');
        } elseif ($action === 'spam' && $id > 0) {
            ad_reviews_set_status($id, 'spam');
            ad_flash_set('ok', 'نظر به‌عنوان اسپم علامت خورد.');
        } elseif ($action === 'delete' && $id > 0) {
            ad_reviews_delete($id);
            ad_flash_set('ok', 'نظر حذف شد.');
        }
    } catch (Throwable $e) {
        ad_flash_set('err', 'عملیات انجام نشد.');
    }

    header('Location: ' . $redirect);
    exit;
}

$rows = ad_reviews_admin_list($statusFilter);
$counts = [
    'all' => ad_reviews_count_by_status(''),
    'pending' => ad_reviews_count_by_status('pending'),
    'approved' => ad_reviews_count_by_status('approved'),
    'spam' => ad_reviews_count_by_status('spam'),
];

$pageTitle = 'نظرات محصولات';
require __DIR__ . '/_layout_top.php';
?>
<div class="page-toolbar">
  <div>
    <h1>نظرات محصولات</h1>
    <p class="muted" style="margin:0.35rem 0 0">کاربران فقط با وارد کردن نام نظر می‌دهند؛ هر نظر تا زمانی که شما تایید نکنید در سایت نمایش داده نمی‌شود.</p>
  </div>
</div>

<nav class="subsubsub" style="margin:0 0 1rem;display:flex;flex-wrap:wrap;gap:0.75rem;font-size:13px">
  <a href="reviews.php"<?= $statusFilter === '' ? ' style="font-weight:700"' : '' ?>>همه (<?= (int) $counts['all'] ?>)</a>
  <a href="reviews.php?status=pending"<?= $statusFilter === 'pending' ? ' style="font-weight:700"' : '' ?>>در انتظار (<?= (int) $counts['pending'] ?>)</a>
  <a href="reviews.php?status=approved"<?= $statusFilter === 'approved' ? ' style="font-weight:700"' : '' ?>>تاییدشده (<?= (int) $counts['approved'] ?>)</a>
  <a href="reviews.php?status=spam"<?= $statusFilter === 'spam' ? ' style="font-weight:700"' : '' ?>>اسپم (<?= (int) $counts['spam'] ?>)</a>
</nav>

<div class="card">
  <h2>لیست نظرات</h2>
  <table>
    <thead>
      <tr>
        <th>وضعیت</th>
        <th>نویسنده</th>
        <th>امتیاز</th>
        <th>محصول</th>
        <th>متن نظر</th>
        <th>تاریخ</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
    <?php if (!$rows): ?>
      <tr><td colspan="7" class="muted">نظری ثبت نشده است.</td></tr>
    <?php endif; ?>
    <?php foreach ($rows as $row):
        $status = (string) ($row['status'] ?? 'pending');
        $rating = max(1, min(5, (int) ($row['rating'] ?? 5)));
        ?>
      <tr>
        <td>
          <?php if ($status === 'approved'): ?>
            <span class="badge">تاییدشده</span>
          <?php elseif ($status === 'spam'): ?>
            <span class="badge" style="background:#fcf0f1;color:#b32d2e">اسپم</span>
          <?php else: ?>
            <span class="badge badge-unread">در انتظار</span>
          <?php endif; ?>
        </td>
        <td><strong><?= ad_e((string) $row['author_name']) ?></strong></td>
        <td style="white-space:nowrap"><span style="color:#dba617"><?= str_repeat('★', $rating) ?></span><?= str_repeat('☆', 5 - $rating) ?></td>
        <td>
          <?php if (!empty($row['service_slug'])): ?>
            <a href="/product/<?= ad_e(rawurlencode((string) $row['service_slug'])) ?>" target="_blank" rel="noopener"><?= ad_e((string) ($row['service_title'] ?: $row['service_slug'])) ?></a>
          <?php else: ?>
            <?= ad_e((string) ($row['service_title'] ?: '—')) ?>
          <?php endif; ?>
        </td>
        <td style="max-width:420px;white-space:pre-wrap"><?= ad_e((string) $row['body']) ?></td>
        <td style="white-space:nowrap"><?= ad_e((string) $row['created_at']) ?></td>
        <td class="row-actions" style="white-space:nowrap">
          <?php if ($status !== 'approved'): ?>
            <form method="post" style="display:inline">
              <input type="hidden" name="csrf" value="<?= ad_e(ad_csrf_token()) ?>" />
              <input type="hidden" name="id" value="<?= (int) $row['id'] ?>" />
              <input type="hidden" name="action" value="approve" />
              <input type="hidden" name="return_status" value="<?= ad_e($statusFilter) ?>" />
              <button type="submit">تایید</button>
            </form>
          <?php endif; ?>
          <?php if ($status !== 'pending'): ?>
            <form method="post" style="display:inline">
              <input type="hidden" name="csrf" value="<?= ad_e(ad_csrf_token()) ?>" />
              <input type="hidden" name="id" value="<?= (int) $row['id'] ?>" />
              <input type="hidden" name="action" value="pending" />
              <input type="hidden" name="return_status" value="<?= ad_e($statusFilter) ?>" />
              <button type="submit">انتظار</button>
            </form>
          <?php endif; ?>
          <?php if ($status !== 'spam'): ?>
            <form method="post" style="display:inline">
              <input type="hidden" name="csrf" value="<?= ad_e(ad_csrf_token()) ?>" />
              <input type="hidden" name="id" value="<?= (int) $row['id'] ?>" />
              <input type="hidden" name="action" value="spam" />
              <input type="hidden" name="return_status" value="<?= ad_e($statusFilter) ?>" />
              <button type="submit">اسپم</button>
            </form>
          <?php endif; ?>
          <form method="post" style="display:inline" onsubmit="return confirm('این نظر حذف شود؟');">
            <input type="hidden" name="csrf" value="<?= ad_e(ad_csrf_token()) ?>" />
            <input type="hidden" name="id" value="<?= (int) $row['id'] ?>" />
            <input type="hidden" name="action" value="delete" />
            <input type="hidden" name="return_status" value="<?= ad_e($statusFilter) ?>" />
            <button type="submit">حذف</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php require __DIR__ . '/_layout_bottom.php'; ?>
