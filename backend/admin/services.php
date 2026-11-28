<?php
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
require_once dirname(__DIR__) . '/lib/services.php';
require_once dirname(__DIR__) . '/lib/media.php';
require_once dirname(__DIR__) . '/lib/translate.php';
ad_require_role(['admin']);

ad_services_ensure_schema();
ad_media_ensure_schema();
$db = ad_db();
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$edit = null;

if ($editId > 0) {
    $stmt = $db->prepare('SELECT * FROM services WHERE id = ?');
    $stmt->execute([$editId]);
    $edit = $stmt->fetch() ?: null;
}
$editCoverAlt = $edit && !empty($edit['cover']) ? ad_media_alt((string) $edit['cover']) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!ad_csrf_check($_POST['csrf'] ?? null)) {
        ad_flash_set('err', 'نشست نامعتبر است.');
        header('Location: services.php');
        exit;
    }
    $action = $_POST['action'] ?? 'save';
    try {
        if ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $db->prepare('DELETE FROM services WHERE id = ?')->execute([$id]);
            ad_flash_set('ok', 'محصول حذف شد.');
            header('Location: services.php');
            exit;
        }

        $id = (int) ($_POST['id'] ?? 0);
        $existing = null;
        if ($id > 0) {
            $stmt = $db->prepare('SELECT * FROM services WHERE id = ?');
            $stmt->execute([$id]);
            $existing = $stmt->fetch() ?: null;
            if (!$existing) {
                throw new RuntimeException('محصول یافت نشد.');
            }
        }

        $title = trim((string) ($_POST['title'] ?? ''));
        $slug = trim((string) ($_POST['slug'] ?? ''));
        $summary = trim((string) ($_POST['summary'] ?? ''));
        $content = trim((string) ($_POST['content'] ?? ''));
        $metaTitle = trim((string) ($_POST['meta_title'] ?? ''));
        $metaDescription = trim((string) ($_POST['meta_description'] ?? ''));
        $metaKeywords = trim((string) ($_POST['meta_keywords'] ?? ''));
        $minWeight = $_POST['min_weight'] !== '' ? (float) $_POST['min_weight'] : null;
        $maxWeight = $_POST['max_weight'] !== '' ? (float) $_POST['max_weight'] : null;
        $pricePerKg = $_POST['price_per_kg'] !== '' ? (float) $_POST['price_per_kg'] : null;
        $currency = trim((string) ($_POST['currency'] ?? 'IRR'));
        $availability = trim((string) ($_POST['availability'] ?? 'InStock'));
        $sku = trim((string) ($_POST['sku'] ?? ''));
        $brandName = trim((string) ($_POST['brand_name'] ?? 'Bavarplast'));
        $sort = (int) ($_POST['sort_order'] ?? 0);
        $active = isset($_POST['is_active']) ? 1 : 0;
        $cover = trim((string) ($_POST['cover_path'] ?? ''));
        $coverAlt = trim((string) ($_POST['cover_alt'] ?? ''));

        if ($title === '') {
            throw new RuntimeException('عنوان الزامی است.');
        }

        @set_time_limit(180);

        if ($slug === '') {
            $slug = ad_slugify($title);
        } else {
            $slug = ad_slugify($slug);
        }
        $slug = ad_service_unique_slug($slug, $id);

        if (!empty($_FILES['cover']['name'])) {
            $uploaded = ad_media_upload($_FILES['cover'], 'services', $coverAlt);
            if ($uploaded !== '') {
                $cover = $uploaded;
            }
        } elseif ($cover !== '') {
            ad_media_set_alt($cover, $coverAlt);
        }

        if ($id > 0) {
            $stmt = $db->prepare(
                'UPDATE services SET title=?, slug=?, summary=?, content=?, meta_title=?, meta_description=?, meta_keywords=?, min_weight=?, max_weight=?, price_per_kg=?, currency=?, availability=?, sku=?, brand_name=?, cover=?, sort_order=?, is_active=? WHERE id=?'
            );
            $stmt->execute([
                $title, $slug, $summary, $content, $metaTitle, $metaDescription, $metaKeywords,
                $minWeight, $maxWeight, $pricePerKg, $currency, $availability, $sku, $brandName,
                $cover, $sort, $active, $id,
            ]);
            $msg = 'محصول به‌روزرسانی شد.';
        } else {
            $stmt = $db->prepare(
                'INSERT INTO services (title, slug, summary, content, meta_title, meta_description, meta_keywords, min_weight, max_weight, price_per_kg, currency, availability, sku, brand_name, cover, sort_order, is_active)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([
                $title, $slug, $summary, $content, $metaTitle, $metaDescription, $metaKeywords,
                $minWeight, $maxWeight, $pricePerKg, $currency, $availability, $sku, $brandName,
                $cover, $sort, $active,
            ]);
            $msg = 'محصول افزوده شد.';
        }
        ad_flash_set('ok', $msg);
    } catch (Throwable $e) {
        ad_flash_set('err', $e->getMessage());
    }
    header('Location: services.php');
    exit;
}

$rows = $db->query('SELECT * FROM services ORDER BY sort_order ASC, id ASC')->fetchAll();
$pageTitle = 'محصولات';
require __DIR__ . '/_layout_top.php';
?>
<h1>مدیریت محصولات</h1>
<p class="muted"><a href="/products/" target="_blank" rel="noopener">آرشیو محصولات (سایت)</a><?php if ($edit && !empty($edit['slug'])): ?> · <a href="/product/<?= ad_e(rawurlencode((string) $edit['slug'])) ?>/" target="_blank" rel="noopener">پیش‌نمایش محصول</a><?php endif; ?> · متن را به <strong>فارسی</strong> وارد کنید.</p>

<div class="card">
  <h2><?= $edit ? 'ویرایش محصول' : 'افزودن محصول' ?></h2>
  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?= ad_e(ad_csrf_token()) ?>" />
    <input type="hidden" name="action" value="save" />
    <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>" />

    <div class="form-section">
      <h3 class="form-section__title">اطلاعات محصول</h3>
      <div class="form-grid">
        <div class="field field--span-2">
          <label>عنوان (فارسی — الزامی)</label>
          <input type="text" name="title" required value="<?= ad_e($edit['title'] ?? '') ?>" />
        </div>
        <div class="field">
          <label>اسلاگ (خالی = خودکار از عنوان)</label>
          <input type="text" name="slug" value="<?= ad_e($edit['slug'] ?? '') ?>" />
        </div>
        <div class="field field--span-3">
          <label>خلاصه</label>
          <textarea name="summary" rows="3"><?= ad_e($edit['summary'] ?? '') ?></textarea>
        </div>
        <div class="field field--span-3">
          <label>محتوا</label>
          <textarea name="content" style="min-height:180px"><?= ad_e($edit['content'] ?? '') ?></textarea>
        </div>
      </div>
    </div>

    <div class="form-section">
      <h3 class="form-section__title">SEO و متاتگ‌ها</h3>
      <div class="form-grid">
        <div class="field field--span-3">
          <label>متا تایتل (Meta Title) — برای گوگل، حداکثر ۶۰ کاراکتر</label>
          <input type="text" name="meta_title" maxlength="255" value="<?= ad_e($edit['meta_title'] ?? '') ?>" placeholder="خالی = از عنوان محصول استفاده می‌شود" />
        </div>
        <div class="field field--span-3">
          <label>متا دیسکریپشن (Meta Description) — برای گوگل، حداکثر ۱۶۰ کاراکتر</label>
          <textarea name="meta_description" rows="3" maxlength="500" placeholder="خالی = از خلاصه محصول استفاده می‌شود"><?= ad_e($edit['meta_description'] ?? '') ?></textarea>
        </div>
        <div class="field field--span-3">
          <label>متا کیوردها (Meta Keywords) — جدا شده با کاما</label>
          <input type="text" name="meta_keywords" maxlength="500" value="<?= ad_e($edit['meta_keywords'] ?? '') ?>" placeholder="مثال: نخ بسته‌بندی, نخ پلی‌پروپیلن, باور پلاست" />
        </div>
      </div>
    </div>

    <div class="form-section">
      <h3 class="form-section__title">اطلاعات قیمت و موجودی (برای اسکیمای گوگل)</h3>
      <div class="form-grid">
        <div class="field">
          <label>حداقل وزن (کیلوگرم) — وزن اول</label>
          <input type="number" name="min_weight" step="0.01" min="0" value="<?= ad_e($edit['min_weight'] ?? '') ?>" placeholder="مثال: 1000" />
        </div>
        <div class="field">
          <label>حداکثر وزن (کیلوگرم) — وزن دوم</label>
          <input type="number" name="max_weight" step="0.01" min="0" value="<?= ad_e($edit['max_weight'] ?? '') ?>" placeholder="مثال: 5000" />
        </div>
        <div class="field">
          <label>قیمت به ازای هر کیلوگرم (تومان)</label>
          <input type="number" name="price_per_kg" step="0.01" min="0" value="<?= ad_e($edit['price_per_kg'] ?? '') ?>" placeholder="مثال: 270000" />
        </div>
        <div class="field">
          <label>واحد پول</label>
          <select name="currency">
            <option value="IRR" <?= ($edit['currency'] ?? 'IRR') === 'IRR' ? 'selected' : '' ?>>ریال (IRR)</option>
            <option value="USD" <?= ($edit['currency'] ?? '') === 'USD' ? 'selected' : '' ?>>دلار (USD)</option>
            <option value="EUR" <?= ($edit['currency'] ?? '') === 'EUR' ? 'selected' : '' ?>>یورو (EUR)</option>
          </select>
        </div>
        <div class="field">
          <label>موجودی</label>
          <select name="availability">
            <option value="InStock" <?= ($edit['availability'] ?? 'InStock') === 'InStock' ? 'selected' : '' ?>>موجود (InStock)</option>
            <option value="OutOfStock" <?= ($edit['availability'] ?? '') === 'OutOfStock' ? 'selected' : '' ?>>ناموجود (OutOfStock)</option>
            <option value="PreOrder" <?= ($edit['availability'] ?? '') === 'PreOrder' ? 'selected' : '' ?>>پیش‌سفارش (PreOrder)</option>
          </select>
        </div>
        <div class="field field--span-2">
          <label>SKU / کد محصول</label>
          <input type="text" name="sku" maxlength="80" value="<?= ad_e($edit['sku'] ?? '') ?>" placeholder="کد منحصر به فرد محصول" />
        </div>
        <div class="field field--span-2">
          <label>برند</label>
          <input type="text" name="brand_name" maxlength="120" value="<?= ad_e($edit['brand_name'] ?? 'Bavarplast') ?>" />
        </div>
      </div>
    </div>

    <div class="form-section">
      <h3 class="form-section__title">تصویر و انتشار</h3>
      <div class="form-grid">
        <div class="field field--span-2">
          <label>مسیر کاور</label>
          <input type="text" name="cover_path" value="<?= ad_e($edit['cover'] ?? '') ?>" />
        </div>
        <div class="field">
          <label>متن جایگزین (alt)</label>
          <input type="text" name="cover_alt" maxlength="255" value="<?= ad_e($editCoverAlt) ?>" placeholder="توضیح کوتاه تصویر کاور" />
        </div>
        <div class="field">
          <label>آپلود کاور</label>
          <input type="file" name="cover" accept="image/*" />
          <div class="media-field-actions">
            <button type="button" class="btn btn-secondary" data-media-picker data-media-target="cover_path" data-media-alt-target="cover_alt">انتخاب از رسانه</button>
          </div>
        </div>
        <div class="field">
          <label>ترتیب</label>
          <input type="number" name="sort_order" value="<?= (int) ($edit['sort_order'] ?? 0) ?>" />
        </div>
        <div class="field field--check">
          <label><input type="checkbox" name="is_active" <?= !isset($edit) || !empty($edit['is_active']) ? 'checked' : '' ?> /> فعال</label>
        </div>
      </div>
    </div>

    <div class="actions">
      <button class="btn" type="submit">ذخیره</button>
      <?php if ($edit): ?><a class="btn btn-secondary" href="services.php">انصراف</a><?php endif; ?>
    </div>
  </form>
</div>

<div class="card">
  <h2>لیست محصولات</h2>
  <table>
    <thead><tr><th>عنوان</th><th>اسلاگ</th><th>ترتیب</th><th>وضعیت</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
      <tr>
        <td><?= ad_e($row['title']) ?></td>
        <td><a href="/product/<?= ad_e(rawurlencode((string) $row['slug'])) ?>/" target="_blank" rel="noopener"><?= ad_e($row['slug']) ?></a></td>
        <td><?= (int) $row['sort_order'] ?></td>
        <td><?= $row['is_active'] ? 'فعال' : 'غیرفعال' ?></td>
        <td class="row-actions">
          <a href="services.php?edit=<?= (int) $row['id'] ?>">ویرایش</a>
          <form method="post" style="display:inline" onsubmit="return confirm('حذف شود؟');">
            <input type="hidden" name="csrf" value="<?= ad_e(ad_csrf_token()) ?>" />
            <input type="hidden" name="action" value="delete" />
            <input type="hidden" name="id" value="<?= (int) $row['id'] ?>" />
            <button type="submit">حذف</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php require __DIR__ . '/_layout_bottom.php'; ?>
