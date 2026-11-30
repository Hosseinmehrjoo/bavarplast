<?php
/**
 * Shared Footer Component
 */

require_once __DIR__ . '/../router.php';

$loadOwlCarousel = $loadOwlCarousel ?? false;
$loadCounterUp = $loadCounterUp ?? false;
$loadSiteVideos = $loadSiteVideos ?? ($loadSiteVideos ?? false);
?>
    <!-- Newsletter Start -->
    <div class="container-fluid newsletter py-5">
        <div class="container py-5">
            <div class="row g-5 align-items-center">
                <div class="col-lg-6 wow fadeInUp" data-wow-delay="0.1s">
                    <h3 class="display-5 mb-4"><?= __("newsletter") ?></h3>
                    <p class="mb-0"><?= __("newsletter_desc") ?? 'Subscribe to our newsletter for latest product updates and export news' ?></p>
                </div>
                <div class="col-lg-6 wow fadeInUp" data-wow-delay="0.3s">
                    <form class="input-group" action="#" method="post">
                        <input type="email" class="form-control p-3 border-0 rounded-pill" placeholder="<?= __("email_placeholder_footer") ?>" required name="email">
                        <button class="btn btn-primary border-secondary rounded-pill px-5" type="submit"><?= __("subscribe") ?></button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <!-- Newsletter End -->

    <!-- Footer Start -->
    <div class="container-fluid footer py-5">
        <div class="container py-5">
            <a href="<?= url('') ?>" class="footer-top-logo wow fadeInUp" data-wow-delay="0.05s">
                <img src="<?= htmlspecialchars(ad_logo_url(), ENT_QUOTES, 'UTF-8') ?>" class="site-logo-footer" alt="<?= htmlspecialchars(__('brand'), ENT_QUOTES, 'UTF-8') ?>" width="300" height="96" loading="lazy" decoding="async">
            </a>
            <div class="row g-5">
                <div class="col-lg-4 col-md-6 wow fadeInUp" data-wow-delay="0.1s">
                    <p class="text-white mb-4"><?= __("footer_desc") ?></p>
                    <div class="d-flex flex-wrap gap-2">
                        <a class="btn btn-square btn-outline-light rounded-circle" href="<?= htmlspecialchars(__('telegram_link'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" aria-label="<?= htmlspecialchars(__('telegram'), ENT_QUOTES, 'UTF-8') ?>"><i class="fab fa-telegram-plane fw-normal"></i></a>
                        <a class="btn btn-square btn-outline-light rounded-circle" href="<?= htmlspecialchars(__('whatsapp_link'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" aria-label="<?= htmlspecialchars(__('whatsapp'), ENT_QUOTES, 'UTF-8') ?>"><i class="fab fa-whatsapp fw-normal"></i></a>
                        <a class="btn btn-square btn-outline-light rounded-circle" href="<?= htmlspecialchars(__('bale_link'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" aria-label="<?= htmlspecialchars(__('bale'), ENT_QUOTES, 'UTF-8') ?>"><img class="social-messenger-icon" src="<?= htmlspecialchars(asset_url('img/bale.webp'), ENT_QUOTES, 'UTF-8') ?>" alt="" width="18" height="18" loading="lazy" decoding="async"></a>
                        <a class="btn btn-square btn-outline-light rounded-circle" href="https://rubika.ir/Bavarsupport/" target="_blank" rel="noopener" aria-label="Rubika"><img class="social-messenger-icon" src="<?= htmlspecialchars(asset_url('img/rubika.webp'), ENT_QUOTES, 'UTF-8') ?>" alt="" width="18" height="18" loading="lazy" decoding="async"></a>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6 wow fadeInUp" data-wow-delay="0.3s">
                    <h4 class="text-white mb-4"><?= __("quick_links") ?></h4>
                    <div class="d-flex flex-column justify-content-start">
                        <a class="text-white mb-2" href="<?= url('') ?>"><i class="fas fa-angle-left me-2"></i><?= __("home") ?></a>
                        <a class="text-white mb-2" href="<?= url('about') ?>"><i class="fas fa-angle-left me-2"></i><?= __("about") ?></a>
                        <a class="text-white mb-2" href="<?= url('products') ?>"><i class="fas fa-angle-left me-2"></i><?= __("services") ?></a>
                        <a class="text-white mb-2" href="<?= url('blog') ?>"><i class="fas fa-angle-left me-2"></i><?= __("blog") ?></a>
                        <a class="text-white" href="<?= url('contact') ?>"><i class="fas fa-angle-left me-2"></i><?= __("contact") ?></a>
                    </div>
                </div>
                <div class="col-lg-4 wow fadeInUp" data-wow-delay="0.5s">
                    <h4 class="text-white mb-4"><?= __("contact_info") ?></h4>
                    <p class="text-white mb-3"><i class="fas fa-map-marker-alt me-2"></i><?= __("address") ?></p>
                    <p class="text-white mb-3"><i class="fas fa-phone-alt me-2"></i><a href="<?= htmlspecialchars(ad_phone_href(), ENT_QUOTES, 'UTF-8') ?>" class="text-white"><?= __("phone_number") ?></a></p>
                    <p class="text-white mb-3"><i class="fas fa-envelope me-2"></i><a href="mailto:<?= htmlspecialchars(__('email_address'), ENT_QUOTES, 'UTF-8') ?>" class="text-white"><?= htmlspecialchars(__('email_address'), ENT_QUOTES, 'UTF-8') ?></a></p>
                    <p class="text-white mb-3"><i class="fab fa-whatsapp me-2"></i><a href="<?= htmlspecialchars(__('whatsapp_link'), ENT_QUOTES, 'UTF-8') ?>" class="text-white" target="_blank" rel="noopener"><?= __("whatsapp") ?></a></p>
                    <p class="text-white mb-3"><i class="fab fa-telegram-plane me-2"></i><a href="<?= htmlspecialchars(__('telegram_link'), ENT_QUOTES, 'UTF-8') ?>" class="text-white" target="_blank" rel="noopener"><?= __("telegram") ?></a></p>
                    <p class="text-white mb-3"><img class="social-messenger-icon d-inline-block me-2" src="<?= htmlspecialchars(asset_url('img/bale.webp'), ENT_QUOTES, 'UTF-8') ?>" alt="" width="16" height="16" loading="lazy" decoding="async"><a href="<?= htmlspecialchars(__('bale_link'), ENT_QUOTES, 'UTF-8') ?>" class="text-white" target="_blank" rel="noopener"><?= __("bale") ?></a></p>
                    <p class="text-white mb-0"><img class="social-messenger-icon d-inline-block me-2" src="<?= htmlspecialchars(asset_url('img/rubika.webp'), ENT_QUOTES, 'UTF-8') ?>" alt="" width="16" height="16" loading="lazy" decoding="async"><a href="https://rubika.ir/Bavarsupport/" class="text-white" target="_blank" rel="noopener">Rubica</a></p>

                    <!-- Enamad Trust Seal -->
                    <div class="text-center text-md-start mt-4 pt-3 border-top border-secondary-subtle">
                        <small class="text-white-50 d-block mb-2">مجوزهای سایت</small>
                        <a referrerpolicy="origin" target="_blank" href="https://trustseal.enamad.ir/?id=8985790&Code=njKKw1pFixapU0TV9p20jrIV4TQOjD3A"><img referrerpolicy="origin" src="https://trustseal.enamad.ir/logo.aspx?id=8985790&Code=njKKw1pFixapU0TV9p20jrIV4TQOjD3A" alt="" style="cursor:pointer; max-width: 150px; height: auto;" code="njKKw1pFixapU0TV9p20jrIV4TQOjD3A"></a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- Footer End -->

    <!-- Copyright Start -->
    <div class="container-fluid copyright py-4">
        <div class="container">
            <div class="row g-4 align-items-center">
                <div class="col-md-6 text-center text-md-start">
                    <span class="text-white"><a href="<?= url('') ?>"><i class="fas fa-copyright me-2"></i><?= __("brand") ?></a>, <?= __("all_rights_reserved") ?></span>
                </div>
                <div class="col-md-6 text-center text-md-end">
                    <span class="text-white"><?= __("designed_by") ?> <a class="text-primary" href="https://hosseinmehrjoo.ir" target="_blank" rel="noopener noreferrer"><?= __("designer_name") ?></a></span>
                </div>
            </div>
        </div>
    </div>
    <!-- Copyright End -->

    <?php include __DIR__ . '/floating-contact.php'; ?>

    <script src="<?= htmlspecialchars(asset_url('js/page-skeleton.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <script src="<?= htmlspecialchars(asset_url('js/vendor/jquery-3.7.1.min.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <script src="<?= htmlspecialchars(asset_url('js/vendor/bootstrap.bundle.min.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <?php if ($loadOwlCarousel): ?>
    <script src="<?= root_asset('lib/owlcarousel/owl.carousel.min.js') ?>" defer></script>
    <?php endif; ?>
    <?php if ($loadCounterUp): ?>
    <script src="<?= root_asset('lib/waypoints/waypoints.min.js') ?>" defer></script>
    <script src="<?= root_asset('lib/counterup/counterup.min.js') ?>" defer></script>
    <?php endif; ?>
    <?php if ($loadSiteVideos): ?>
    <script>
      window.SiteVideoDefaultSub = 'fa';
      window.SiteVideoSubLabels = {
        fa: <?= json_encode(__('video_sub_lang_fa'), JSON_UNESCAPED_UNICODE) ?>,
        off: <?= json_encode(__('video_sub_off'), JSON_UNESCAPED_UNICODE) ?>
      };
    </script>
    <script src="<?= htmlspecialchars(asset_url('js/bavarplast-videos.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <?php endif; ?>
    <script src="<?= htmlspecialchars(asset_url('js/main.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <script src="<?= htmlspecialchars(asset_url('js/floating-contact.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <script src="<?= htmlspecialchars(asset_url('js/deferred-animations.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <!-- Goftino live chat -->
    <script type="text/javascript">
      !function(){var i="pmw45m",d=document,g=d.createElement("script"),s="https://www.goftino.com/widget/"+i,l=localStorage.getItem("goftino_"+i);g.type="text/javascript",g.async=!0,g.src=l?s+"?o="+l:s;d.getElementsByTagName("head")[0].appendChild(g);}();
    </script>
</body>

</html>