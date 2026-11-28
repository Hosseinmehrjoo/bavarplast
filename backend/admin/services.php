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
$editTiers = $edit ? ad_service_get_pricing_tiers((int) $edit['id']) : [];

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

        // Collect pricing tiers
        $tiers = [];
        $tierMins = $_POST['tier_min'] ?? [];
        $tierMaxes = $_POST['tier_max'] ?? [];
        $tierPrices = $_POST['tier_price'] ?? [];
        $tierUnlimited = $_POST['tier_unlimited'] ?? [];
        if (is_array($tierMins)) {
            foreach ($tierMins as $i => $minRaw) {
                $minRaw = trim((string) $minRaw);
                if ($minRaw === '') {
                    continue;
                }
                $maxRaw = trim((string) ($tierMaxes[$i] ?? ''));
                $priceRaw = trim((string) ($tierPrices[$i] ?? ''));
                $isUnlimited = !empty($tierUnlimited[$i]);
                $tiers[] = [
                    'min' => (float) $minRaw,
                    'max' => $isUnlimited ? null : ($maxRaw !== '' ? (float) $maxRaw : null),
                    'price' => $priceRaw !== '' ? (float) $priceRaw : null,
                ];
            }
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
                'UPDATE services SET title=?, slug=?, summary=?, content=?, meta_title=?, meta_description=?, meta_keywords=?, currency=?, availability=?, sku=?, brand_name=?, cover=?, sort_order=?, is_active=? WHERE id=?'
            );
            $stmt->execute([
                $title, $slug, $summary, $content, $metaTitle, $metaDescription, $metaKeywords,
                $currency, $availability, $sku, $brandName,
                $cover, $sort, $active, $id,
            ]);
            $serviceId = $id;
            $msg = 'محصول به‌روزرسانی شد.';
        } else {
            $stmt = $db->prepare(
                'INSERT INTO services (title, slug, summary, content, meta_title, meta_description, meta_keywords, currency, availability, sku, brand_name, cover, sort_order, is_active)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([
                $title, $slug, $summary, $content, $metaTitle, $metaDescription, $metaKeywords,
                $currency, $availability, $sku, $brandName,
                $cover, $sort, $active,
            ]);
            $serviceId = (int) $db->lastInsertId();
            $msg = 'محصول افزوده شد.';
        }

        // Replace pricing tiers
        $db->prepare('DELETE FROM service_pricing_tiers WHERE service_id = ?')->execute([$serviceId]);
        $ins = $db->prepare(
            'INSERT INTO service_pricing_tiers (service_id, min_weight, max_weight, price_per_kg, sort_order) VALUES (?,?,?,?,?)'
        );
        foreach ($tiers as $order => $tier) {
            $ins->execute([$serviceId, $tier['min'], $tier['max'], $tier['price'], $order]);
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
      <h3 class="form-section__title">بازه‌های قیمتی (وزن — قیمت به ازای هر کیلوگرم)</h3>
      <p class="muted" style="margin-top:-4px">برای هر بازه، حداقل وزن، حداکثر وزن و قیمت هر کیلوگرم را وارد کنید. اگر قیمت هر کیلو را خالی بگذارید، در سایت «تماس بگیرید» نمایش داده می‌شود. برای بازه آخر، گزینه «به بالا» را فعال کنید.</p>
      <div id="tierRows" class="tier-rows">
        <?php
        $tierList = $editTiers;
        if ($tierList === []) {
            // Default four empty rows
            $tierList = [
                ['min_weight' => '', 'max_weight' => '', 'price_per_kg' => ''],
                ['min_weight' => '', 'max_weight' => '', 'price_per_kg' => ''],
                ['min_weight' => '', 'max_weight' => '', 'price_per_kg' => ''],
                ['min_weight' => '', 'max_weight' => '', 'price_per_kg' => ''],
            ];
        }
        foreach ($tierList as $i => $tier):
            $isUnlimited = $tier['max_weight'] === null && trim((string) ($tier['min_weight'] ?? '')) !== '';
        ?>
        <div class="tier-row" data-tier-row>
          <div class="tier-row__fields">
            <div class="field">
              <label>حداقل وزن (کیلوگرم)</label>
              <input type="number" name="tier_min[<?= $i ?>]" step="0.01" min="0" value="<?= ad_e($tier['min_weight'] ?? '') ?>" placeholder="مثال: 1000" />
            </div>
            <div class="field">
              <label>حداکثر وزن (کیلوگرم)</label>
              <input type="number" name="tier_max[<?= $i ?>]" step="0.01" min="0" value="<?= ad_e($tier['max_weight'] ?? '') ?>" placeholder="مثال: 5000" />
              <label class="tier-unlimited">
                <input type="checkbox" name="tier_unlimited[<?= $i ?>]" value="1" data-tier-unlimited <?= $isUnlimited ? 'checked' : '' ?> />
                به بالا (بدون سقف)
              </label>
            </div>
            <div class="field">
              <label>قیمت هر کیلوگرم (تومان)</label>
              <input type="number" name="tier_price[<?= $i ?>]" step="0.01" min="0" value="<?= ad_e($tier['price_per_kg'] ?? '') ?>" placeholder="مثال: 270000 — خالی = تماس بگیرید" />
            </div>
            <div class="field tier-row__remove">
              <label>&nbsp;</label>
              <button type="button" class="btn btn-secondary" data-tier-remove>حذف ردیف</button>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <div class="actions" style="margin-top:12px">
        <button type="button" class="btn btn-secondary" id="tierAddBtn">+ افزودن ردیف</button>
      </div>
    </div>

    <div class="form-section">
      <h3 class="form-section__title">اطلاعات محصول (برای اسکیمای گوگل)</h3>
      <div class="form-grid">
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

<style>
.tier-row { margin-bottom: 12px; padding: 12px; border: 1px solid #e3e6ea; border-radius: 10px; background: #fafbfc; }
.tier-row__fields { display: grid; grid-template-columns: 1fr 1fr 1fr auto; gap: 12px; align-items: start; }
.tier-row__fields .field { margin: 0; }
.tier-unlimited { display: flex; align-items: center; gap: 6px; margin-top: 8px; font-size: 13px; font-weight: normal; }
.tier-row__remove .btn { white-space: nowrap; }
@media (max-width: 900px) { .tier-row__fields { grid-template-columns: 1fr; } }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var rows = document.getElementById('tierRows');
  var addBtn = document.getElementById('tierAddBtn');
  var nextIndex = rows.querySelectorAll('[data-tier-row]').length;

  function bindRow(row) {
    var unlimited = row.querySelector('[data-tier-unlimited]');
    var maxInput = row.querySelector('input[name^="tier_max"]');
    if (unlimited && maxInput) {
      var sync = function () {
        maxInput.disabled = unlimited.checked;
        if (unlimited.checked) { maxInput.value = ''; }
      };
      unlimited.addEventListener('change', sync);
      sync();
    }
    var removeBtn = row.querySelector('[data-tier-remove]');
    if (removeBtn) {
      removeBtn.addEventListener('click', function () {
        if (rows.querySelectorAll('[data-tier-row]').length > 1) {
          row.remove();
        }
      });
    }
  }

  rows.querySelectorAll('[data-tier-row]').forEach(bindRow);

  addBtn.addEventListener('click', function () {
    var template = rows.querySelector('[data-tier-row]');
    var clone = template.cloneNode(true);
    clone.querySelectorAll('input').forEach(function (input) {
      input.value = '';
      if (input.type === 'checkbox') { input.checked = false; }
      var name = input.getAttribute('name');
      if (name) {
        input.setAttribute('name', name.replace(/\[\d+\]/, '[' + nextIndex + ']'));
      }
    });
    nextIndex++;
    rows.appendChild(clone);
    bindRow(clone);
  });
});
</script>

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