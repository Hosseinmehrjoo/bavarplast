<?php
require_once __DIR__ . '/../router.php';

$fabPhone = __('phone_number');
$fabPhoneHref = ad_phone_href();
$fabWhatsapp = __('whatsapp_link');
$fabTelegram = __('telegram_link');
$fabRubika = __('rubika_link');
$fabBale = __('bale_link');
$fabContactFallback = url('contact');
$fabLabelOpen = __('fab_contact_open');
$fabLabelClose = __('fab_contact_close');

$fabRadius = 140;
$fabActions = [
    [
        'href' => $fabPhoneHref,
        'class' => 'fab-contact__item--phone',
        'icon' => 'fas fa-phone-alt',
        'title' => __('phone'),
        'label' => __('call_us') . ' ' . $fabPhone,
        'external' => false,
    ],
    [
        'href' => $fabWhatsapp,
        'class' => 'fab-contact__item--whatsapp',
        'icon' => 'fab fa-whatsapp',
        'title' => 'WhatsApp',
        'label' => 'WhatsApp',
        'external' => true,
    ],
];

if ($fabTelegram !== '' && $fabTelegram !== 'telegram_link') {
    $fabActions[] = [
        'href' => $fabTelegram,
        'class' => 'fab-contact__item--telegram',
        'icon' => 'fab fa-telegram-plane',
        'title' => 'Telegram',
        'label' => 'Telegram',
        'external' => true,
    ];
}

/* Messengers without a Font Awesome glyph use the brand logo files in /img */
$fabMessengers = [
    [
        'href' => ($fabRubika !== '' && $fabRubika !== 'rubika_link') ? $fabRubika : $fabContactFallback,
        'class' => 'fab-contact__item--rubika',
        'image' => 'rubika',
        'title' => 'Rubika',
        'label' => 'روبیکا',
    ],
    [
        'href' => ($fabBale !== '' && $fabBale !== 'bale_link') ? $fabBale : $fabContactFallback,
        'class' => 'fab-contact__item--bale',
        'image' => 'bale',
        'title' => 'Bale',
        'label' => 'بله',
    ],
];
foreach ($fabMessengers as $fabMessenger) {
    $fabMessenger['icon'] = '';
    $fabMessenger['external'] = $fabMessenger['href'] !== $fabContactFallback;
    $fabActions[] = $fabMessenger;
}

$fabCount = count($fabActions);
/* Wide quarter arc (upper-left); items never sit below the toggle center */
$fabArcStart = 90;
$fabArcEnd = 180;
?>
<div class="fab-contact" id="fabContact" data-open="false" style="--fab-radius: <?= (int) $fabRadius ?>px">
    <div class="fab-contact__backdrop" id="fabContactBackdrop" aria-hidden="true"></div>
    <ul class="fab-contact__actions" id="fabContactActions" role="list" aria-hidden="true">
        <?php foreach ($fabActions as $i => $action):
            if ($fabCount === 1) {
                $angle = ($fabArcStart + $fabArcEnd) / 2;
            } else {
                $angle = $fabArcStart + (($fabArcEnd - $fabArcStart) * $i / ($fabCount - 1));
            }
            $rad = deg2rad($angle);
            $fabTx = (int) round(cos($rad) * $fabRadius);
            $fabTy = (int) round(-sin($rad) * $fabRadius);
            if ($fabTy > 0) {
                $fabTy = 0;
            }
            ?>
        <li role="none">
            <a href="<?= htmlspecialchars($action['href'], ENT_QUOTES, 'UTF-8') ?>"
               class="fab-contact__item <?= htmlspecialchars($action['class'], ENT_QUOTES, 'UTF-8') ?>"
               style="--fab-i: <?= (int) $i ?>; --fab-tx: <?= $fabTx ?>px; --fab-ty: <?= $fabTy ?>px"
               title="<?= htmlspecialchars($action['title'], ENT_QUOTES, 'UTF-8') ?>"
               aria-label="<?= htmlspecialchars($action['label'], ENT_QUOTES, 'UTF-8') ?>"
               <?php if ($action['external']): ?>
               target="_blank"
               rel="noopener noreferrer"
               <?php endif; ?>>
                <?php if (!empty($action['image'])): ?>
                <img src="<?= htmlspecialchars(asset_url('img/' . $action['image'] . '.webp'), ENT_QUOTES, 'UTF-8') ?>"
                     alt="" width="30" height="30" loading="lazy" decoding="async" aria-hidden="true">
                <?php else: ?>
                <i class="<?= htmlspecialchars($action['icon'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                <?php endif; ?>
            </a>
        </li>
        <?php endforeach; ?>
    </ul>
    <button type="button"
            class="fab-contact__toggle btn border-0 rounded-circle shadow"
            id="fabContactToggle"
            aria-expanded="false"
            aria-controls="fabContactActions"
            data-label-open="<?= htmlspecialchars($fabLabelOpen, ENT_QUOTES, 'UTF-8') ?>"
            data-label-close="<?= htmlspecialchars($fabLabelClose, ENT_QUOTES, 'UTF-8') ?>">
        <span class="fab-contact__icon fab-contact__icon--open" aria-hidden="true"><i class="fas fa-phone-alt"></i></span>
        <span class="fab-contact__icon fab-contact__icon--close" aria-hidden="true"><i class="fas fa-times"></i></span>
    </button>
</div>
