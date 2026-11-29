<?php
/**
 * Single product page
 */
require_once __DIR__ . '/../backend/lib/db.php';
require_once __DIR__ . '/../backend/lib/helpers.php';
require_once __DIR__ . '/../backend/lib/services.php';
require_once __DIR__ . '/../backend/lib/seo.php';
require_once __DIR__ . '/../backend/lib/reviews.php';
require_once __DIR__ . '/../router.php';

$currentLang = getCurrentLanguage();
$slug = trim((string) ($_GET['slug'] ?? ''));
$product = $slug !== '' ? ad_service_find_by_slug($slug) : null;

$others = [];
if ($product !== null) {
    foreach (ad_service_list_active() as $row) {
        if ((int) $row['id'] === (int) $product['id']) {
            continue;
        }
        $others[] = $row;
        if (count($others) >= 3) {
            break;
        }
    }
}

// Customer reviews: anyone can submit with a name only; the admin approves before they show up
$reviewMessage = '';
$reviewMessageType = '';
$reviewForm = ['name' => '', 'rating' => 5, 'body' => ''];
$approvedReviews = [];
$reviewSummary = ['count' => 0, 'avg' => 0.0];

if ($product !== null) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['review_submit'])) {
        $reviewForm['name'] = trim((string) ($_POST['review_name'] ?? ''));
        $reviewForm['rating'] = (int) ($_POST['review_rating'] ?? 5);
        $reviewForm['body'] = trim((string) ($_POST['review_body'] ?? ''));

        // Honeypot: bots fill it, humans never see it
        if (trim((string) ($_POST['website'] ?? '')) !== '') {
            $reviewMessageType = 'ok';
            $reviewMessage = 'نظر شما ثبت شد و پس از تایید مدیر نمایش داده می‌شود.';
            $reviewForm = ['name' => '', 'rating' => 5, 'body' => ''];
        } else {
            try {
                ad_reviews_create(
                    (int) $product['id'],
                    $reviewForm['name'],
                    $reviewForm['rating'],
                    $reviewForm['body']
                );
                $reviewMessageType = 'ok';
                $reviewMessage = 'نظر شما ثبت شد و پس از تایید مدیر نمایش داده می‌شود.';
                $reviewForm = ['name' => '', 'rating' => 5, 'body' => ''];
            } catch (RuntimeException $e) {
                $reviewMessageType = 'err';
                $reviewMessage = $e->getMessage();
            } catch (Throwable $e) {
                $reviewMessageType = 'err';
                $reviewMessage = 'ثبت نظر انجام نشد. لطفاً دوباره تلاش کنید.';
            }
        }
    }

    $approvedReviews = ad_reviews_approved_for_service((int) $product['id']);
    $reviewSummary = ad_reviews_summary((int) $product['id']);
}

if ($product) {
    $title = ad_service_localized_field($product, 'title');
    $metaTitle = trim((string) ($product['meta_title'] ?? ''));
    $pageTitle = ($metaTitle !== '' ? $metaTitle : $title) . ' | ' . __("brand");

    $metaDescription = trim((string) ($product['meta_description'] ?? ''));
    if ($metaDescription === '') {
        $metaDescription = ad_service_localized_field($product, 'summary') ?: __("meta_description_default");
    }

    $metaKeywords = trim((string) ($product['meta_keywords'] ?? ''));

    $currentPath = 'product/' . ad_service_localized_slug($product);
    $ogImage = trim((string) ($product['cover'] ?? ''));
    if ($ogImage !== '') {
        $ogImage = ad_public_upload_url($ogImage);
    }
    $productUrl = ad_seo_page_url($currentPath);

    $currency = trim((string) ($product['currency'] ?? 'IRR'));
    $availability = trim((string) ($product['availability'] ?? 'InStock'));
    $price = ($product['price'] !== null && $product['price'] !== '') ? (float) $product['price'] : null;
    if ($price !== null && $price <= 0) {
        $price = null;
    }

    // Build Product schema with all available fields
    $productSchema = [
        'name' => $title,
        'description' => ad_service_localized_field($product, 'summary'),
        // Google requires an image for Product rich results; fall back to the site logo
        'image' => $ogImage !== '' ? $ogImage : ad_logo_url(),
        'sku' => trim((string) ($product['sku'] ?? '')) ?: ad_service_localized_slug($product),
        'url' => $productUrl,
        'brand' => ['@type' => 'Brand', 'name' => trim((string) ($product['brand_name'] ?? 'Bavarplast'))],
    ];

    if ($price !== null) {
        $productSchema['offers'] = [
            '@type' => 'Offer',
            'price' => $price,
            'priceCurrency' => $currency === 'IRR' ? 'IRR' : $currency,
            'availability' => 'https://schema.org/' . $availability,
            'url' => $productUrl,
            'seller' => ['@type' => 'Organization', '@id' => ad_seo_organization_id()],
        ];
    }

    // Customer rating / review markup (only when filled in the admin panel)
    $ratingValue = ($product['rating_value'] !== null && $product['rating_value'] !== '')
        ? (float) $product['rating_value']
        : 0.0;
    $reviewCount = (int) ($product['review_count'] ?? 0);
    $reviewAuthor = trim((string) ($product['review_author'] ?? ''));
    $reviewBody = trim((string) ($product['review_body'] ?? ''));
    $reviewDate = trim((string) ($product['review_date'] ?? ''));
    if ($ratingValue < 0) {
        $ratingValue = 0.0;
    }
    if ($ratingValue > 5) {
        $ratingValue = 5.0;
    }

    // Approved customer reviews (real data from the site) take precedence over the manual values
    $schemaReviews = [];
    foreach (array_slice($approvedReviews, 0, 10) as $approvedReview) {
        $schemaReviews[] = [
            '@type' => 'Review',
            'author' => ['@type' => 'Person', 'name' => (string) $approvedReview['author_name']],
            'reviewRating' => [
                '@type' => 'Rating',
                'ratingValue' => (int) $approvedReview['rating'],
                'bestRating' => 5,
                'worstRating' => 1,
            ],
            'reviewBody' => (string) $approvedReview['body'],
            'datePublished' => mb_substr((string) ($approvedReview['created_at'] ?? ''), 0, 10),
        ];
    }

    if ($reviewSummary['count'] > 0) {
        $ratingValue = (float) $reviewSummary['avg'];
        $reviewCount = (int) $reviewSummary['count'];
    }

    if ($ratingValue > 0 && $reviewCount > 0) {
        $productSchema['aggregateRating'] = [
            '@type' => 'AggregateRating',
            'ratingValue' => $ratingValue,
            'reviewCount' => $reviewCount,
            'bestRating' => 5,
            'worstRating' => 1,
        ];
    }

    if ($schemaReviews !== []) {
        $productSchema['review'] = $schemaReviews;
    } elseif ($reviewBody !== '' && $reviewAuthor !== '') {
        $productSchema['review'] = [
            [
                '@type' => 'Review',
                'author' => ['@type' => 'Person', 'name' => $reviewAuthor],
                'reviewRating' => [
                    '@type' => 'Rating',
                    'ratingValue' => $ratingValue > 0 ? $ratingValue : 5,
                    'bestRating' => 5,
                    'worstRating' => 1,
                ],
                'reviewBody' => $reviewBody,
                'datePublished' => $reviewDate !== '' ? $reviewDate : gmdate('Y-m-d'),
            ],
        ];
    }

    $schemaLdNodes = [
        ad_seo_schema_product($productSchema),
        ad_seo_schema_breadcrumb([
            ['name' => __('home'), 'path' => ''],
            ['name' => __('services'), 'path' => 'products'],
            ['name' => $title],
        ], $currentPath),
    ];
} else {
    $pageTitle = __("page_not_found") . ' | ' . __("brand");
    $metaDescription = __("page_not_found_desc");
    $metaKeywords = '';
    $metaRobots = 'noindex, follow';
    $currentPath = 'product/' . $slug;
    $ogImage = '';
    $currency = 'IRR';
    $availability = 'InStock';
    $price = null;
}

if (!$product) {
    http_response_code(404);
}

include __DIR__ . '/../includes/header.php';

$contactUrl = url('contact');
$productKey = strtolower(trim((string) ($product['slug'] ?? '')));
if ($productKey === 'rose') {
    $productKey = 'red';
}
if (in_array($productKey, ['red', 'black', 'blue'], true)) {
    $contactUrl .= '?product=' . rawurlencode($productKey);
}
$whatsapp = __('whatsapp_link');

$priceLabel = $price !== null
    ? number_format($price, 0, '.', ',') . ($currency === 'IRR' ? ' تومان' : ' ' . $currency)
    : '';
?>

    <div class="container-fluid bg-breadcrumb">
        <div class="container text-center py-5" style="max-width: 900px;">
            <<?= $product ? 'h3' : 'h1' ?> class="text-white display-3 mb-4 wow fadeInDown" data-wow-delay="0.1s"><?= $product ? htmlspecialchars($title) : __("page_not_found") ?></<?= $product ? 'h3' : 'h1' ?>>
            <ol class="breadcrumb justify-content-center text-white mb-0 wow fadeInDown" data-wow-delay="0.3s">
                <li class="breadcrumb-item"><a href="<?= url('') ?>" class="text-white"><?= __("home") ?></a></li>
                <li class="breadcrumb-item"><a href="<?= url('products') ?>" class="text-white"><?= __("services") ?></a></li>
                <li class="breadcrumb-item active text-secondary"><?= $product ? htmlspecialchars($title) : __("page_not_found") ?></li>
            </ol>
        </div>
    </div>

    <section class="container-fluid product-single py-5">
        <div class="container py-5">
            <?php if (!$product): ?>
                <div class="text-center py-5 wow fadeInUp">
                    <i class="fas fa-exclamation-triangle fa-4x text-warning mb-3"></i>
                    <h2 class="h4 text-secondary"><?= __("page_not_found") ?></h2>
                    <p class="text-muted"><?= __("page_not_found_desc") ?></p>
                    <a href="<?= url('products') ?>" class="btn btn-primary border-secondary rounded-pill py-3 px-5"><?= __("back_to_products") ?></a>
                </div>
            <?php else: ?>
                <?php
                $summary = ad_service_localized_field($product, 'summary');
                $content = ad_service_localized_field($product, 'content');
                $cover = trim((string) ($product['cover'] ?? ''));
                if ($cover !== '') {
                    $cover = ad_public_upload_url($cover);
                }
                ?>
                <div class="row g-5 align-items-start">
                    <div class="col-lg-6 wow fadeInLeft">
                        <div class="product-single__media rounded-4 overflow-hidden shadow-sm">
                            <?php if ($cover !== ''): ?>
                                <img src="<?= htmlspecialchars($cover) ?>" class="img-fluid w-100" alt="<?= htmlspecialchars($title) ?>">
                            <?php else: ?>
                                <div class="product-card__media-placeholder product-card__media-placeholder--lg">
                                    <i class="fas fa-seedling fa-3x"></i>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-lg-6 wow fadeInRight">
                        <?php if ($price !== null): ?>
                            <div class="product-single__price mb-4" itemprop="offers" itemscope itemtype="https://schema.org/Offer">
                                <div class="p-3 rounded-3 bg-light">
                                    <meta itemprop="priceCurrency" content="<?= htmlspecialchars($currency === 'IRR' ? 'IRR' : $currency) ?>">
                                    <meta itemprop="price" content="<?= htmlspecialchars((string) $price) ?>">
                                    <link itemprop="availability" href="https://schema.org/<?= htmlspecialchars($availability) ?>">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                        <div>
                                            <div class="text-muted small mb-1">قیمت محصول</div>
                                            <div class="fw-bold fs-4 text-primary"><?= htmlspecialchars($priceLabel) ?></div>
                                            <div class="text-muted small mt-1">به ازای هر کیلوگرم</div>
                                        </div>
                                        <div>
                                            <?php if ($availability === 'InStock'): ?>
                                                <span class="text-success"><i class="fas fa-check-circle me-1"></i>موجود</span>
                                            <?php elseif ($availability === 'PreOrder'): ?>
                                                <span class="text-warning"><i class="fas fa-clock me-1"></i>پیش‌سفارش</span>
                                            <?php else: ?>
                                                <span class="text-danger"><i class="fas fa-times-circle me-1"></i>ناموجود</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php else: ?>
                            <span class="badge bg-secondary text-white mb-3 px-3 py-2 rounded-pill"><?= __("product_no_price") ?></span>
                        <?php endif; ?>
                        <h1 class="display-5 mb-4"><?= htmlspecialchars($title) ?></h1>
                        <?php if ($ratingValue > 0 && $reviewCount > 0): ?>
                            <div class="product-single__rating d-flex flex-wrap align-items-center gap-2 mb-3">
                                <span class="text-warning">
                                    <?php for ($star = 1; $star <= 5; $star++): ?>
                                        <i class="<?= $star <= round($ratingValue) ? 'fas' : 'far' ?> fa-star"></i>
                                    <?php endfor; ?>
                                </span>
                                <span class="fw-bold text-dark"><?= htmlspecialchars(number_format($ratingValue, 1, '.', '')) ?></span>
                                <span class="text-muted small">از <?= htmlspecialchars(number_format($reviewCount, 0, '.', ',')) ?> نظر مشتریان</span>
                            </div>
                        <?php endif; ?>
                        <?php if ($summary !== ''): ?>
                            <p class="lead text-muted mb-4"><?= nl2br(htmlspecialchars($summary)) ?></p>
                        <?php endif; ?>
                        <div class="product-single__inquiry p-4 rounded-4 mb-4">
                            <h5 class="text-primary mb-2"><?= __("product_inquiry_title") ?></h5>
                            <p class="mb-0 text-muted"><?= __("product_inquiry_desc") ?></p>
                        </div>
                        <div class="d-flex flex-wrap gap-3">
                            <a href="<?= htmlspecialchars($contactUrl) ?>" class="btn btn-primary border-secondary rounded-pill py-3 px-5">
                                <i class="fas fa-envelope me-2"></i><?= __("send_message") ?>
                            </a>
                            <a href="<?= htmlspecialchars(ad_phone_href(), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-primary rounded-pill py-3 px-4">
                                <i class="fas fa-phone-alt me-2"></i><?= __("phone_number") ?>
                            </a>
                            <a href="<?= htmlspecialchars($whatsapp) ?>" class="btn btn-outline-success rounded-pill py-3 px-4" target="_blank" rel="noopener noreferrer">
                                <i class="fab fa-whatsapp me-2"></i><?= __("whatsapp") ?>
                            </a>
                        </div>
                    </div>
                </div>

                <?php if ($content !== ''): ?>
                    <div class="row mt-5 wow fadeInUp">
                        <div class="col-12">
                            <div class="product-single__content bg-light rounded-4 p-4 p-lg-5">
                                <h2 class="h4 text-primary mb-4"><?= __("product_details") ?></h2>
                                <div class="product-single__body">
                                    <?php if (preg_match('/<\/?[a-z][\s\S]*>/i', $content)): ?>
                                        <?= $content ?>
                                    <?php else: ?>
                                        <?= nl2br(htmlspecialchars($content)) ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="row g-4 mt-5 wow fadeInUp" id="reviews">
                    <div class="col-lg-8">
                        <div class="product-single__reviews bg-light rounded-4 p-4 p-lg-5 h-100">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <h2 class="h4 text-primary mb-0"><?= htmlspecialchars(__("testimonials")) ?></h2>
                                <?php if ($reviewSummary['count'] > 0): ?>
                                    <span class="text-muted small">
                                        <span class="text-warning">
                                            <?php for ($star = 1; $star <= 5; $star++): ?>
                                                <i class="<?= $star <= round((float) $reviewSummary['avg']) ? 'fas' : 'far' ?> fa-star"></i>
                                            <?php endfor; ?>
                                        </span>
                                        <?= htmlspecialchars(number_format((float) $reviewSummary['avg'], 1, '.', '')) ?> از ۵
                                        · <?= htmlspecialchars(number_format((int) $reviewSummary['count'], 0, '.', ',')) ?> نظر تاییدشده
                                    </span>
                                <?php endif; ?>
                            </div>

                            <?php if ($reviewMessage !== ''): ?>
                                <div class="alert <?= $reviewMessageType === 'ok' ? 'alert-success' : 'alert-danger' ?> py-2 px-3 small" role="status"><?= htmlspecialchars($reviewMessage) ?></div>
                            <?php endif; ?>

                            <?php if ($approvedReviews !== []): ?>
                                <div class="d-flex flex-column gap-3">
                                    <?php foreach ($approvedReviews as $approvedReview): ?>
                                        <?php $approvedRating = max(1, min(5, (int) $approvedReview['rating'])); ?>
                                        <div class="bg-white rounded-3 p-3 border">
                                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                                <strong><?= htmlspecialchars((string) $approvedReview['author_name']) ?></strong>
                                                <span class="text-warning small">
                                                    <?php for ($star = 1; $star <= 5; $star++): ?>
                                                        <i class="<?= $star <= $approvedRating ? 'fas' : 'far' ?> fa-star"></i>
                                                    <?php endfor; ?>
                                                </span>
                                            </div>
                                            <p class="mb-1"><?= nl2br(htmlspecialchars((string) $approvedReview['body'])) ?></p>
                                            <div class="text-muted small" dir="ltr"><?= htmlspecialchars(mb_substr((string) $approvedReview['created_at'], 0, 10)) ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php elseif ($reviewBody !== '' && $reviewAuthor !== ''): ?>
                                <blockquote class="mb-0">
                                    <p class="mb-2"><?= nl2br(htmlspecialchars($reviewBody)) ?></p>
                                    <footer class="blockquote-footer text-muted">
                                        <?= htmlspecialchars($reviewAuthor) ?><?php if ($reviewDate !== ''): ?> — <span dir="ltr"><?= htmlspecialchars($reviewDate) ?></span><?php endif; ?>
                                    </footer>
                                </blockquote>
                            <?php else: ?>
                                <p class="text-muted mb-0">هنوز نظری برای این محصول ثبت نشده است. اولین نفری باشید که نظر می‌دهد.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="bg-white border rounded-4 p-4 h-100">
                            <h3 class="h5 text-primary mb-1">ثبت نظر شما</h3>
                            <p class="text-muted small mb-3">فقط نام خود را وارد کنید؛ نظر پس از تایید مدیر نمایش داده می‌شود.</p>
                            <form method="post" action="<?= htmlspecialchars($productUrl) ?>#reviews" class="d-flex flex-column gap-3">
                                <div>
                                    <label class="form-label small fw-bold" for="review_name">نام شما</label>
                                    <input type="text" class="form-control" id="review_name" name="review_name" maxlength="120" required value="<?= htmlspecialchars((string) $reviewForm['name']) ?>" />
                                </div>
                                <div>
                                    <label class="form-label small fw-bold" for="review_rating">امتیاز</label>
                                    <select class="form-select" id="review_rating" name="review_rating">
                                        <?php foreach ([5 => '۵ — عالی', 4 => '۴ — خوب', 3 => '۳ — متوسط', 2 => '۲ — ضعیف', 1 => '۱ — خیلی ضعیف'] as $value => $label): ?>
                                            <option value="<?= (int) $value ?>"<?= (int) $reviewForm['rating'] === (int) $value ? ' selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label small fw-bold" for="review_body">متن نظر</label>
                                    <textarea class="form-control" id="review_body" name="review_body" rows="4" maxlength="2000" required><?= htmlspecialchars((string) $reviewForm['body']) ?></textarea>
                                </div>
                                <div style="position:absolute;left:-9999px" aria-hidden="true">
                                    <label for="review_website">وب‌سایت</label>
                                    <input type="text" id="review_website" name="website" tabindex="-1" autocomplete="off" />
                                </div>
                                <input type="hidden" name="review_submit" value="1" />
                                <button type="submit" class="btn btn-primary border-secondary rounded-pill py-3 px-4">
                                    <i class="fas fa-paper-plane me-2"></i>ارسال نظر
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <?php if ($others !== []): ?>
                    <div class="mt-5 pt-5 border-top">
                        <h3 class="display-6 mb-4 text-center"><?= __("related_products") ?></h3>
                        <div class="row g-4">
                            <?php foreach ($others as $index => $row): ?>
                                <?php $product = $row; include __DIR__ . '/../includes/partials/product-card.php'; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>

<?php
include __DIR__ . '/../includes/footer.php';