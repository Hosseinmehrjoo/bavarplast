<?php
/**
 * Price Calculator page - محاسبه قیمت نخ بیلر باورپلاست
 */
require_once __DIR__ . '/../backend/lib/db.php';
require_once __DIR__ . '/../backend/lib/helpers.php';
require_once __DIR__ . '/../backend/lib/seo.php';
require_once __DIR__ . '/../router.php';

$currentLang = getCurrentLanguage();
$langInfo = getLanguageInfo();

$pageTitle = 'محاسبه قیمت نخ بیلر باورپلاست | ' . __("brand");
$metaDescription = 'محاسبه آنلاین قیمت نخ بیلر باکیفیت باور پلاست بر اساس مقدار سفارش. حداقل سفارش ۲۰۰۰ کیلوگرم (۲ تن).';
$currentPath = 'price-calculator';

$schemaLdNodes = [
    ad_seo_schema_breadcrumb([
        ['name' => __('home'), 'path' => ''],
        ['name' => 'محاسبه قیمت'],
    ], $currentPath),
];

include __DIR__ . '/../includes/header.php';
?>

    <!-- Header Start -->
    <div class="container-fluid bg-breadcrumb">
        <div class="container text-center py-5" style="max-width: 900px;">
            <h3 class="text-white display-3 mb-4 wow fadeInDown" data-wow-delay="0.1s">محاسبه قیمت نخ بیلر باورپلاست</h3>
            <ol class="breadcrumb justify-content-center text-white mb-0 wow fadeInDown" data-wow-delay="0.3s">
                <li class="breadcrumb-item"><a href="<?= url('') ?>" class="text-white"><?= __("home") ?></a></li>
                <li class="breadcrumb-item active text-secondary">محاسبه قیمت</li>
            </ol>
        </div>
    </div>
    <!-- Header End -->

    <!-- Price Calculator Start -->
    <div class="container-fluid price-calculator py-5">
        <div class="container py-5">
            <!-- Warning Message -->
            <div id="minOrderWarning" class="alert alert-warning alert-dismissible fade show mb-4 wow fadeInDown" role="alert" style="border-radius: 20px; border: none; box-shadow: 0 4px 20px rgba(255, 193, 7, 0.15);">
                <div class="d-flex align-items-center">
                    <i class="fas fa-exclamation-triangle fa-2x text-warning me-3" aria-hidden="true"></i>
                    <div>
                        <h5 class="alert-heading mb-1 fw-bold">کاربر عزیز</h5>
                        <p class="mb-0">زیر ۲۰۰۰ کیلوگرم ( ۲ تن ) امکان فروش وجود ندارد</p>
                    </div>
                </div>
            </div>

            <div class="row g-5">
                <!-- Calculator Card -->
                <div class="col-lg-7 mx-auto wow fadeInUp" data-wow-delay="0.1s">
                    <div class="card shadow-sm border-0" style="border-radius: 20px;">
                        <div class="card-header bg-primary text-white text-center py-4" style="border-radius: 20px 20px 20px 20px;">
                            <h4 class="mb-0 fw-bold"><i class="fas fa-calculator me-2"></i>محاسبه‌گر قیمت</h4>
                            <p class="mb-0 mt-2 opacity-75">مقدار خرید را به کیلوگرم وارد کنید</p>
                        </div>
                        <div class="card-body p-5">
                            <div class="row g-4 mb-4">
                                <div class="col-12">
                                    <label for="quantityInput" class="form-label fw-bold fs-5">مقدار سفارش (کیلوگرم)</label>
                                    <div class="input-group input-group-lg">
                                        <input type="number" class="form-control form-control-lg text-center fw-bold" id="quantityInput" placeholder="مثلا: 3000" min="2000" step="100" aria-label="مقدار سفارش به کیلوگرم" inputmode="numeric">
                                        <span class="input-group-text bg-light fw-bold">کیلوگرم</span>
                                    </div>
                                    <div class="form-text text-muted mt-2">حداقل سفارش: ۲۰۰۰ کیلوگرم (۲ تن)</div>
                                </div>
                            </div>

                            <!-- Price Result -->
                            <div id="priceResult" class="card bg-light border-0 p-4 text-center" style="border-radius: 20px; display: none;">
                                <div class="row g-3">
                                    <div class="col-6">
                                        <div class="p-3 bg-white rounded-3 shadow-sm h-100">
                                            <div class="text-muted small mb-1">مقدار سفارش</div>
                                            <div class="fw-bold fs-4 text-primary" id="resultQuantity">0</div>
                                            <div class="text-muted small">کیلوگرم</div>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="p-3 bg-white rounded-3 shadow-sm h-100">
                                            <div class="text-muted small mb-1">تخمین قیمت کل</div>
                                            <div class="fw-bold fs-4 text-success" id="resultPrice">۰ تومان</div>
                                            <div class="text-muted small">شامل مالیات و حمل به مقصد</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="mt-3">
                                    <p class="text-muted small mb-2"><i class="fas fa-info-circle me-1"></i>فروش فقط به صورت نقدی انجام میشود . در حال حاظر شرایط فروش موجود نیست</p>
                                    <p class="text-warning small mb-2"><i class="fas fa-truck me-1"></i>هزینه ارسال با مشتری بوده و در این محاسبه گر محاسبه نشده است</p>
                                    <a href="<?= url('contact') ?>" class="btn btn-primary border-secondary rounded-pill py-3 px-5 fw-bold">
                                        <i class="fas fa-envelope me-2"></i>درخواست قیمت دقیق
                                    </a>
                                </div>
                            </div>

                            <!-- Info Box -->
                            <div class="alert alert-info border-0 mt-4" style="border-radius: 20px; background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%);">
                                <div class="d-flex align-items-start">
                                    <i class="fas fa-info-circle fa-2x text-primary me-3 mt-1" aria-hidden="true"></i>
                                    <div>
                                        <h6 class="fw-bold mb-2">مشخصات محصول:</h6>
                                        <ul class="mb-0 small text-dark">
                                            <li>نخ بیلر پلی‌پروپیلن (PP) ۱۰۰٪</li>
                                            <li>وزن هر قرقره: حدود ۶ تا ۶.۵ کیلوگرم</li>
                                            <li>قدرت شکست: تا ۷۰ کیلوگرم</li>
                                            <li>پوشش: ۷۰۰ تا ۸۰۰ عدل در هر جفت</li>
                                            <li>رنگ‌ها: سیاه، قرمز، آبی، سفارشی</li>
                                            <li>مقاوم در برابر UV، رطوبت و پوسیدگی</li>
                                            <li>تولید ایران - ارسال سراسری و صادرات</li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Contact Methods -->
            <div class="row g-4 mt-5 wow fadeInUp" data-wow-delay="0.3s">
                <div class="col-12">
                    <div class="section-title text-center mb-5">
                        <div class="sub-style">
                            <h5 class="sub-title text-primary px-3">راه‌های ارتباطی</h5>
                        </div>
                        <h2 class="display-5 mb-2">برای سفارش و مشاوره با ما تماس بگیرید</h2>
                        <p class="text-muted mb-0">تیم ما در تمام ساعات اداری پاسخگوی شما است</p>
                    </div>
                </div>

                <div class="col-md-6 col-lg-4">
                    <a href="<?= htmlspecialchars(ad_phone_href(), ENT_QUOTES, 'UTF-8') ?>" class="contact-card d-block h-100 p-4 text-center text-decoration-none">
                        <div class="contact-icon mb-3">
                            <i class="fas fa-phone-alt fa-3x text-primary"></i>
                        </div>
                        <h5 class="fw-bold mb-2">تلفن</h5>
                        <p class="text-secondary fs-5 mb-0" dir="ltr"><?= __("phone_number") ?></p>
                        <small class="text-muted">تماس رایگان از سراسر ایران</small>
                    </a>
                </div>

                <div class="col-md-6 col-lg-4">
                    <a href="mailto:<?= htmlspecialchars(__('email_address'), ENT_QUOTES, 'UTF-8') ?>" class="contact-card d-block h-100 p-4 text-center text-decoration-none">
                        <div class="contact-icon mb-3">
                            <i class="fas fa-envelope fa-3x text-primary"></i>
                        </div>
                        <h5 class="fw-bold mb-2">پست الکترونیک</h5>
                        <p class="text-secondary fs-5 mb-0"><?= __("email_address") ?></p>
                        <small class="text-muted">پاسخ در کمتر از ۲۴ ساعت</small>
                    </a>
                </div>

                <div class="col-md-6 col-lg-4 mx-auto">
                    <a href="<?= htmlspecialchars(__('whatsapp_link'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="contact-card d-block h-100 p-4 text-center text-decoration-none">
                        <div class="contact-icon mb-3">
                            <i class="fab fa-whatsapp fa-3x text-success"></i>
                        </div>
                        <h5 class="fw-bold mb-2">واتساپ</h5>
                        <p class="text-secondary fs-5 mb-0">چت آنلاین</p>
                        <small class="text-muted">پاسخ سریع در ساعات اداری</small>
                    </a>
                </div>
            </div>
        </div>
    </div>
    <!-- Price Calculator End -->

    <style>
    .contact-card {
        background: #fff;
        border: 1px solid #e9ecef;
        border-radius: 20px;
        transition: all 0.3s ease;
        box-shadow: 0 2px 10px rgba(0,0,0,0.04);
    }
    .contact-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 12px 30px rgba(0,0,0,0.1);
        border-color: #0d6efd;
        text-decoration: none;
    }
    .contact-card:hover .contact-icon i {
        transform: scale(1.1);
    }
    .contact-icon i {
        transition: transform 0.3s ease;
    }
    #quantityInput:focus {
        box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
        border-color: #0d6efd;
    }
    .input-group-lg .form-control {
        font-size: 1.25rem;
        height: auto;
        padding: 0.75rem 1rem;
    }
    .input-group-lg .input-group-text {
        font-size: 1.25rem;
        padding: 0.75rem 1.5rem;
    }
    </style>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const quantityInput = document.getElementById('quantityInput');
        const priceResult = document.getElementById('priceResult');
        const resultQuantity = document.getElementById('resultQuantity');
        const resultPrice = document.getElementById('resultPrice');
        const minOrderWarning = document.getElementById('minOrderWarning');

        // Base price per kg (example - will be replaced with actual price logic)
        const BASE_PRICE_PER_KG = 185000; // تومان per kg

        function formatNumber(num) {
            return new Intl.NumberFormat('fa-IR').format(num);
        }

        function calculatePrice(kg) {
            const total = kg * BASE_PRICE_PER_KG;
            return formatNumber(total) + ' تومان';
        }

        function updateCalculator() {
            const value = parseInt(quantityInput.value, 10);
            
            // Show/hide minimum order warning
            if (value >= 2000) {
                minOrderWarning.style.display = 'none';
            } else {
                minOrderWarning.style.display = 'block';
            }

            if (value >= 2000 && !isNaN(value)) {
                resultQuantity.textContent = formatNumber(value);
                resultPrice.textContent = calculatePrice(value);
                priceResult.style.display = 'block';
            } else {
                priceResult.style.display = 'none';
            }
        }

        // Live calculation on input
        quantityInput.addEventListener('input', updateCalculator);
        
        // Also update on change (for arrow keys, etc.)
        quantityInput.addEventListener('change', updateCalculator);

        // Initialize
        updateCalculator();
    });
    </script>

<?php
include __DIR__ . '/../includes/footer.php';