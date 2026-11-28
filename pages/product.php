<?php
/**
 * Single product page
 */
require_once __DIR__ . '/../backend/lib/db.php';
require_once __DIR__ . '/../backend/lib/helpers.php';
require_once __DIR__ . '/../backend/lib/services.php';
require_once __DIR__ . '/../backend/lib/seo.php';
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

    $tiers = $product['pricing_tiers'] ?? [];
    $currency = trim((string) ($product['currency'] ?? 'IRR'));
    $availability = trim((string) ($product['availability'] ?? 'InStock'));

    // Default tier = the tier with the lowest price per kg (tiers without a price are skipped)
    $defaultTier = null;
    foreach ($tiers as $tierCandidate) {
        $candidatePrice = $tierCandidate['price_per_kg'] !== null && $tierCandidate['price_per_kg'] !== ''
            ? (float) $tierCandidate['price_per_kg']
            : null;
        if ($candidatePrice === null) {
            continue;
        }
        if ($defaultTier === null || $candidatePrice < (float) $defaultTier['price_per_kg']) {
            $defaultTier = $tierCandidate;
        }
    }
    if ($defaultTier === null && $tiers !== []) {
        $defaultTier = $tiers[0];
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

    // Google sees the default (lowest price) tier price
    if ($defaultTier !== null && $defaultTier['price_per_kg'] !== null && $defaultTier['price_per_kg'] !== '') {
        $productSchema['offers'] = [
            '@type' => 'Offer',
            'price' => (float) $defaultTier['price_per_kg'],
            'priceCurrency' => $currency === 'IRR' ? 'IRR' : $currency,
            'availability' => 'https://schema.org/' . $availability,
            'url' => $productUrl,
            'seller' => ['@type' => 'Organization', '@id' => ad_seo_organization_id()],
            'description' => 'قیمت به ازای هر کیلوگرم برای بازه‌های وزنی مختلف.',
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

    if ($ratingValue > 0 && $reviewCount > 0) {
        $productSchema['aggregateRating'] = [
            '@type' => 'AggregateRating',
            'ratingValue' => $ratingValue,
            'reviewCount' => $reviewCount,
            'bestRating' => 5,
            'worstRating' => 1,
        ];
    }

    if ($reviewBody !== '' && $reviewAuthor !== '') {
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
    $tiers = [];
    $currency = 'IRR';
    $availability = 'InStock';
    $defaultTier = null;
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

// Build tier options for the dropdown
$defaultOptionIndex = 0;
$lowestOptionPrice = null;
$tierOptions = [];
foreach ($tiers as $tierIndex => $tier) {
    $min = (float) $tier['min_weight'];
    $max = $tier['max_weight'] !== null && $tier['max_weight'] !== '' ? (float) $tier['max_weight'] : null;
    $price = $tier['price_per_kg'] !== null && $tier['price_per_kg'] !== '' ? (float) $tier['price_per_kg'] : null;
    $rangeLabel = number_format($min, 0, '.', ',') . ' کیلو';
    if ($max !== null) {
        $rangeLabel .= ' تا ' . number_format($max, 0, '.', ',') . ' کیلو';
    } else {
        $rangeLabel .= ' به بالا';
    }
    $priceLabel = $price !== null
        ? number_format($price, 0, '.', ',') . ' تومان هر کیلو'
        : 'تماس بگیرید';
    if ($price !== null && ($lowestOptionPrice === null || $price < $lowestOptionPrice)) {
        $lowestOptionPrice = $price;
        $defaultOptionIndex = $tierIndex;
    }
    $tierOptions[] = [
        'min' => $min,
        'max' => $max,
        'price' => $price,
        'rangeLabel' => $rangeLabel,
        'priceLabel' => $priceLabel,
    ];
}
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
                        <?php if ($tierOptions !== []): ?>
                            <div class="product-single__price mb-4" itemprop="offers" itemscope itemtype="https://schema.org/Offer">
                                <label class="form-label fw-bold mb-2" for="tierSelect">انتخاب بازه وزنی و قیمت</label>
                                <select id="tierSelect" class="form-select form-select-lg mb-3">
                                    <?php foreach ($tierOptions as $i => $opt): ?>
                                        <option
                                            value="<?= $i ?>"
                                            data-min="<?= htmlspecialchars((string) $opt['min']) ?>"
                                            data-max="<?= $opt['max'] !== null ? htmlspecialchars((string) $opt['max']) : '' ?>"
                                            data-price="<?= $opt['price'] !== null ? htmlspecialchars((string) $opt['price']) : '' ?>"
                                            <?= $i === $defaultOptionIndex ? 'selected' : '' ?>
                                        ><?= htmlspecialchars($opt['rangeLabel']) ?> — <?= htmlspecialchars($opt['priceLabel']) ?></option>
                                    <?php endforeach; ?>
                                </select>

                                <div class="p-3 rounded-3 bg-light">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                        <div>
                                            <div class="text-muted small mb-1">بازه وزنی انتخاب شده</div>
                                            <div class="fw-semibold" id="tierRangeDisplay"><?= htmlspecialchars($tierOptions[$defaultOptionIndex]['rangeLabel']) ?></div>
                                        </div>
                                        <div class="text-end">
                                            <div class="text-muted small mb-1">قیمت به ازای هر کیلوگرم</div>
                                            <div class="fw-bold fs-4 text-primary" id="tierPriceDisplay">
                                                <?php if ($tierOptions[$defaultOptionIndex]['price'] !== null): ?>
                                                    <meta itemprop="priceCurrency" content="<?= htmlspecialchars($currency === 'IRR' ? 'IRR' : $currency) ?>">
                                                    <meta itemprop="price" content="<?= htmlspecialchars((string) $tierOptions[$defaultOptionIndex]['price']) ?>">
                                                    <link itemprop="availability" href="https://schema.org/<?= htmlspecialchars($availability) ?>">
                                                    <?= number_format($tierOptions[$defaultOptionIndex]['price'], 0, '.', ',') ?> تومان
                                                <?php else: ?>
                                                    تماس بگیرید
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <?php if ($availability === 'InStock'): ?>
                                    <div class="mt-3">
                                        <span class="text-success"><i class="fas fa-check-circle me-1"></i>موجود</span>
                                    </div>
                                <?php elseif ($availability === 'PreOrder'): ?>
                                    <div class="mt-3">
                                        <span class="text-warning"><i class="fas fa-clock me-1"></i>پیش‌سفارش</span>
                                    </div>
                                <?php else: ?>
                                    <div class="mt-3">
                                        <span class="text-danger"><i class="fas fa-times-circle me-1"></i>ناموجود</span>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <script>
                            document.addEventListener('DOMContentLoaded', function () {
                                var select = document.getElementById('tierSelect');
                                var priceDisplay = document.getElementById('tierPriceDisplay');
                                var rangeDisplay = document.getElementById('tierRangeDisplay');
                                var currency = '<?= htmlspecialchars($currency) ?>';

                                function formatPrice(value) {
                                    var num = parseFloat(value);
                                    if (isNaN(num)) { return 'تماس بگیرید'; }
                                    if (currency === 'IRR') {
                                        return num.toLocaleString('fa-IR') + ' تومان';
                                    }
                                    return num.toLocaleString('fa-IR') + ' ' + currency;
                                }

                                function update() {
                                    var opt = select.options[select.selectedIndex];
                                    var price = opt.getAttribute('data-price');
                                    var min = opt.getAttribute('data-min');
                                    var max = opt.getAttribute('data-max');
                                    var rangeLabel = parseFloat(min).toLocaleString('fa-IR') + ' کیلو';
                                    if (max !== '') {
                                        rangeLabel += ' تا ' + parseFloat(max).toLocaleString('fa-IR') + ' کیلو';
                                    } else {
                                        rangeLabel += ' به بالا';
                                    }
                                    rangeDisplay.textContent = rangeLabel;
                                    priceDisplay.textContent = formatPrice(price);
                                }

                                select.addEventListener('change', update);
                                update();
                            });
                            </script>
                        <?php endif; ?>
                        <?php if ($tierOptions === []): ?>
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
                            <a href="tel:+989306416150" class="btn btn-outline-primary rounded-pill py-3 px-4">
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

                <?php if ($reviewBody !== '' && $reviewAuthor !== ''): ?>
                    <div class="row mt-5 wow fadeInUp">
                        <div class="col-12">
                            <div class="product-single__review bg-light rounded-4 p-4 p-lg-5">
                                <h2 class="h4 text-primary mb-3"><?= htmlspecialchars(__("testimonials")) ?></h2>
                                <blockquote class="mb-0">
                                    <p class="mb-2"><?= nl2br(htmlspecialchars($reviewBody)) ?></p>
                                    <footer class="blockquote-footer text-muted">
                                        <?= htmlspecialchars($reviewAuthor) ?><?php if ($reviewDate !== ''): ?> — <span dir="ltr"><?= htmlspecialchars($reviewDate) ?></span><?php endif; ?>
                                    </footer>
                                </blockquote>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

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