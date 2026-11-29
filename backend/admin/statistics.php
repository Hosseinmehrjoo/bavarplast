<?php
declare(strict_types=1);

require_once __DIR__ . '/_init.php';
require_once dirname(__DIR__) . '/lib/stats.php';
ad_require_role(['admin']);

ad_stats_ensure_schema();

/* ---------- CSV export ---------- */
if (($_GET['export'] ?? '') === 'csv') {
    $rangeKey = (string) ($_GET['range'] ?? '30');
    $range = ad_stats_range($rangeKey);
    $rows = ad_stats_export_rows($range['from'], $range['to']);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="stats-visitors-' . $range['from'] . '-to-' . $range['to'] . '.csv"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['date', 'last_view', 'first_page', 'last_page', 'hits', 'browser', 'platform', 'device', 'country', 'source', 'channel', 'referrer', 'ip_hash']);
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

/* ---------- Maintenance ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!ad_csrf_check($_POST['csrf'] ?? null)) {
        ad_flash_set('err', 'نشست نامعتبر است.');
        header('Location: statistics.php');
        exit;
    }
    if (($_POST['action'] ?? '') === 'prune') {
        $days = (int) ($_POST['days'] ?? 0);
        if ($days < 1) {
            ad_flash_set('err', 'تعداد روز باید بزرگ‌تر از صفر باشد.');
        } else {
            $removed = ad_stats_prune($days);
            ad_flash_set('ok', 'داده‌های قدیمی‌تر از ' . $days . ' روز پاک شد (' . $removed . ' ردیف).');
        }
    }
    header('Location: statistics.php?range=' . (int) ($_POST['range'] ?? 30));
    exit;
}

$rangeKey = (string) ($_GET['range'] ?? '30');
$range = ad_stats_range($rangeKey);

$totals = ad_stats_totals($range['from'], $range['to']);
$series = ad_stats_series($range['from'], $range['to']);
$online = ad_stats_online_count();
$onlineList = ad_stats_online_list(10);

// Previous period of the same length for the comparison badges.
$prevTo = date('Y-m-d', strtotime($range['from'] . ' -1 day'));
$prevFrom = date('Y-m-d', strtotime($prevTo . ' -' . ($range['days'] - 1) . ' days'));
$prevTotals = ad_stats_totals($prevFrom, $prevTo);

$topPages = ad_stats_top_pages($range['from'], $range['to'], 10);
$referrers = ad_stats_referrers($range['from'], $range['to'], 10);
$searches = ad_stats_searches($range['from'], $range['to'], 10);
$browsers = ad_stats_breakdown('agent', $range['from'], $range['to'], 8);
$platforms = ad_stats_breakdown('platform', $range['from'], $range['to'], 8);
$devices = ad_stats_breakdown('device', $range['from'], $range['to'], 5);
$countries = ad_stats_breakdown('location', $range['from'], $range['to'], 8);
$channels = ad_stats_breakdown('source_channel', $range['from'], $range['to'], 6);
$recent = ad_stats_recent_visitors($range['from'], $range['to'], 25);

$channelLabels = [
    'direct' => 'ورود مستقیم',
    'search' => 'موتور جستجو',
    'social' => 'شبکه اجتماعی',
    'referral' => 'ارجاع از سایت دیگر',
];
$countryNames = [
    'IR' => 'ایران', 'AM' => 'ارمنستان', 'GE' => 'گرجستان', 'AZ' => 'آذربایجان', 'TR' => 'ترکیه',
    'AE' => 'امارات', 'IQ' => 'عراق', 'AF' => 'افغانستان', 'RU' => 'روسیه', 'DE' => 'آلمان',
    'US' => 'آمریکا', 'GB' => 'انگلستان', 'CN' => 'چین', 'IN' => 'هند', 'PK' => 'پاکستان',
];

$maxViews = 0;
foreach ($series as $day) {
    $maxViews = max($maxViews, $day['views'], $day['visitors']);
}

$chart = static function (array $series, int $max): array {
    $width = 720.0;
    $height = 180.0;
    $count = max(1, count($series));
    $step = $count > 1 ? $width / ($count - 1) : 0.0;
    $scale = $max > 0 ? $height / $max : 0.0;

    $viewsPoints = [];
    $visitorPoints = [];
    foreach ($series as $i => $day) {
        $x = 40 + ($i * $step);
        $viewsPoints[] = [$x, 20 + ($height - ($day['views'] * $scale))];
        $visitorPoints[] = [$x, 20 + ($height - ($day['visitors'] * $scale))];
    }
    $toPolyline = static function (array $points): string {
        return implode(' ', array_map(static fn (array $p): string => round($p[0], 1) . ',' . round($p[1], 1), $points));
    };
    $area = '';
    if ($viewsPoints !== []) {
        $area = 'M' . round($viewsPoints[0][0], 1) . ',220 L'
            . implode(' L', array_map(static fn (array $p): string => round($p[0], 1) . ',' . round($p[1], 1), $viewsPoints))
            . ' L' . round($viewsPoints[count($viewsPoints) - 1][0], 1) . ',220 Z';
    }
    return [
        'views' => $toPolyline($viewsPoints),
        'visitors' => $toPolyline($visitorPoints),
        'area' => $area,
    ];
};
$chartData = $chart($series, $maxViews);

$pct = static function (int $current, int $previous): array {
    if ($previous <= 0) {
        return ['text' => $current > 0 ? 'جدید' : '—', 'class' => $current > 0 ? 'up' : 'flat'];
    }
    $change = (($current - $previous) / $previous) * 100;
    $text = ($change >= 0 ? '+' : '') . number_format($change, 1) . '٪';
    return ['text' => $text, 'class' => $change > 0 ? 'up' : ($change < 0 ? 'down' : 'flat')];
};

$avgPages = $totals['visits'] > 0 ? $totals['views'] / $totals['visits'] : 0;
$bounceRate = $totals['visitors'] > 0 ? ($totals['bounce'] / $totals['visitors']) * 100 : 0;

$pageTitle = 'آمار بازدید';
require __DIR__ . '/_layout_top.php';
?>
<style>
  .stats-page .range-nav { display: flex; flex-wrap: wrap; gap: 6px; margin: 0 0 16px; }
  .stats-page .range-nav a { display: inline-block; padding: 5px 12px; border: 1px solid #c3c4c7; border-radius: 4px; background: #fff; color: #2271b1 !important; text-decoration: none !important; font-size: 13px; }
  .stats-page .range-nav a.is-active { background: #2271b1; border-color: #135e96; color: #fff !important; font-weight: 600; }
  .stats-page .stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; margin-bottom: 20px; }
  .stats-page .stat-card { background: #fff; border: 1px solid #c3c4c7; box-shadow: 0 1px 1px rgba(0,0,0,.04); padding: 14px 16px; }
  .stats-page .stat-card .label { font-size: 12px; color: #646970; margin-bottom: 6px; }
  .stats-page .stat-card .value { font-size: 24px; font-weight: 700; color: #1d2327; line-height: 1.2; }
  .stats-page .stat-card .delta { font-size: 12px; margin-top: 4px; }
  .stats-page .delta.up { color: #00733a; }
  .stats-page .delta.down { color: #b32d2e; }
  .stats-page .delta.flat { color: #646970; }
  .stats-page .cols { display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 20px; }
  .stats-page table.stats { width: 100%; border-collapse: collapse; }
  .stats-page table.stats th, .stats-page table.stats td { text-align: start; padding: 7px 8px; border-bottom: 1px solid #f0f0f1; font-size: 13px; vertical-align: middle; }
  .stats-page table.stats th { background: #f6f7f7; font-weight: 600; font-size: 12px; color: #50575e; }
  .stats-page table.stats tr:last-child td { border-bottom: 0; }
  .stats-page .bar { height: 6px; background: #dcdcde; border-radius: 3px; overflow: hidden; min-width: 60px; }
  .stats-page .bar span { display: block; height: 100%; background: #2271b1; }
  .stats-page .uri { direction: ltr; text-align: left; font-size: 12px; color: #50575e; word-break: break-all; }
  .stats-page .empty { color: #646970; font-size: 13px; padding: 10px 0; }
  .stats-page .legend { display: flex; gap: 16px; font-size: 12px; color: #50575e; margin-bottom: 6px; flex-wrap: wrap; }
  .stats-page .legend i { display: inline-block; width: 10px; height: 10px; border-radius: 50%; margin-inline-end: 5px; }
  .stats-page .chart-wrap { background: #fff; border: 1px solid #c3c4c7; padding: 14px 16px 6px; margin-bottom: 20px; }
  .stats-page .chart-wrap svg { width: 100%; height: auto; display: block; }
  .stats-page .toolbar { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-bottom: 14px; }
  .stats-page .muted { color: #646970; font-size: 12px; }
</style>

<div class="stats-page">
  <h1>آمار بازدید</h1>
  <p class="muted" style="margin-top:-8px">
    بازه: <?= ad_e($range['label']) ?> · از <?= ad_e($range['from']) ?> تا <?= ad_e($range['to']) ?>
    · داده‌ها روی سرور خودتان ذخیره می‌شوند و IP بازدیدکننده به‌صورت هش نگهداری می‌شود.
  </p>

  <div class="toolbar">
    <div class="range-nav">
      <?php foreach (['today' => 'امروز', 'yesterday' => 'دیروز', '7' => '۷ روز', '30' => '۳۰ روز', '90' => '۹۰ روز', '365' => '۱ سال'] as $key => $label): ?>
        <a href="statistics.php?range=<?= ad_e((string) $key) ?>" class="<?= (string) $key === $rangeKey ? 'is-active' : '' ?>"><?= ad_e($label) ?></a>
      <?php endforeach; ?>
    </div>
    <a class="btn btn-secondary" href="statistics.php?export=csv&amp;range=<?= ad_e($rangeKey) ?>">دریافت CSV بازدیدکنندگان</a>
    <span class="muted">کاربران آنلاین (۵ دقیقه اخیر): <strong><?= (int) $online ?></strong></span>
  </div>

  <div class="stat-grid">
    <?php
    $cards = [
        ['بازدیدکننده یکتا', $totals['visitors'], $prevTotals['visitors']],
        ['بازدید (نشست)', $totals['visits'], $prevTotals['visits']],
        ['نمایش صفحه', $totals['views'], $prevTotals['views']],
    ];
    foreach ($cards as $card):
        $delta = $pct((int) $card[1], (int) $card[2]);
    ?>
      <div class="stat-card">
        <div class="label"><?= ad_e($card[0]) ?></div>
        <div class="value"><?= number_format((int) $card[1]) ?></div>
        <div class="delta <?= ad_e($delta['class']) ?>"><?= ad_e($delta['text']) ?> نسبت به دوره قبل</div>
      </div>
    <?php endforeach; ?>
    <div class="stat-card">
      <div class="label">میانگین صفحه در هر بازدید</div>
      <div class="value"><?= number_format($avgPages, 2) ?></div>
      <div class="delta flat">نرخ پرش: <?= number_format($bounceRate, 1) ?>٪</div>
    </div>
    <div class="stat-card">
      <div class="label">هم‌اکنون آنلاین</div>
      <div class="value"><?= number_format($online) ?></div>
      <div class="delta flat">در ۵ دقیقه گذشته</div>
    </div>
  </div>

  <div class="chart-wrap">
    <div class="legend">
      <span><i style="background:#2271b1"></i>نمایش صفحه</span>
      <span><i style="background:#d63638"></i>بازدیدکننده یکتا</span>
      <span class="muted">بیشترین مقدار: <?= number_format($maxViews) ?></span>
    </div>
    <svg viewBox="0 0 800 250" role="img" aria-label="نمودار نمایش صفحه و بازدیدکننده">
      <line x1="40" y1="200" x2="760" y2="200" stroke="#dcdcde" stroke-width="1" />
      <line x1="40" y1="20" x2="40" y2="200" stroke="#dcdcde" stroke-width="1" />
      <?php for ($i = 0; $i <= 4; $i++): $y = 200 - ($i * 45); ?>
        <line x1="40" y1="<?= $y ?>" x2="760" y2="<?= $y ?>" stroke="#f0f0f1" stroke-width="1" />
        <text x="34" y="<?= $y + 4 ?>" text-anchor="end" font-size="10" fill="#646970"><?= number_format((int) round($maxViews * $i / 4)) ?></text>
      <?php endfor; ?>
      <?php if ($chartData['area'] !== ''): ?>
        <path d="<?= ad_e($chartData['area']) ?>" fill="rgba(34,113,177,0.12)" />
      <?php endif; ?>
      <polyline points="<?= ad_e($chartData['views']) ?>" fill="none" stroke="#2271b1" stroke-width="2" stroke-linejoin="round" />
      <polyline points="<?= ad_e($chartData['visitors']) ?>" fill="none" stroke="#d63638" stroke-width="2" stroke-dasharray="4 3" stroke-linejoin="round" />
      <?php if ($series !== []): ?>
        <text x="40" y="222" font-size="10" fill="#646970"><?= ad_e($series[0]['date']) ?></text>
        <text x="760" y="222" text-anchor="end" font-size="10" fill="#646970"><?= ad_e($series[count($series) - 1]['date']) ?></text>
      <?php endif; ?>
    </svg>
  </div>

  <div class="cols">
    <div class="card">
      <h2>صفحات پربازدید</h2>
      <div class="inside">
        <?php if ($topPages === []): ?>
          <p class="empty">هنوز بازدیدی ثبت نشده است.</p>
        <?php else:
          $maxPage = max(array_column($topPages, 'count')) ?: 1; ?>
          <table class="stats">
            <thead><tr><th>صفحه</th><th style="width:110px">نمایش</th><th style="width:90px"></th></tr></thead>
            <tbody>
            <?php foreach ($topPages as $page): ?>
              <tr>
                <td>
                  <strong><?= ad_e(ad_stats_page_label($page['uri'])) ?></strong>
                  <div class="uri"><?= ad_e($page['uri']) ?></div>
                </td>
                <td><?= number_format($page['count']) ?></td>
                <td><div class="bar"><span style="width:<?= (int) round($page['count'] / $maxPage * 100) ?>%"></span></div></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <h2>منابع ورودی</h2>
      <div class="inside">
        <?php if ($referrers === []): ?>
          <p class="empty">ارجاع خارجی ثبت نشده است (بیشتر بازدیدها مستقیم بوده‌اند).</p>
        <?php else:
          $maxRef = max(array_column($referrers, 'count')) ?: 1; ?>
          <table class="stats">
            <thead><tr><th>دامنه</th><th>نوع</th><th style="width:80px">بازدید</th><th style="width:80px"></th></tr></thead>
            <tbody>
            <?php foreach ($referrers as $ref): ?>
              <tr>
                <td><?= ad_e($ref['domain']) ?></td>
                <td><?= ad_e($channelLabels[$ref['channel']] ?? $ref['channel']) ?></td>
                <td><?= number_format($ref['count']) ?></td>
                <td><div class="bar"><span style="width:<?= (int) round($ref['count'] / $maxRef * 100) ?>%"></span></div></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <h2>کلمات جستجو</h2>
      <div class="inside">
        <?php if ($searches === []): ?>
          <p class="empty">جستجوی ورودی ثبت نشده است.</p>
        <?php else: ?>
          <table class="stats">
            <thead><tr><th>عبارت</th><th>موتور</th><th style="width:70px"> تعداد</th></tr></thead>
            <tbody>
            <?php foreach ($searches as $search): ?>
              <tr>
                <td><?= ad_e($search['term']) ?></td>
                <td><?= ad_e($search['engine']) ?></td>
                <td><?= number_format($search['count']) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <h2>کانال‌های ورود</h2>
      <div class="inside">
        <?php if ($channels === []): ?>
          <p class="empty">داده‌ای موجود نیست.</p>
        <?php else:
          $maxCh = max(array_column($channels, 'count')) ?: 1; ?>
          <table class="stats">
            <thead><tr><th>کانال</th><th style="width:80px">بازدیدکننده</th><th style="width:90px"></th></tr></thead>
            <tbody>
            <?php foreach ($channels as $channel): ?>
              <tr>
                <td><?= ad_e($channelLabels[$channel['label']] ?? $channel['label']) ?></td>
                <td><?= number_format($channel['count']) ?></td>
                <td><div class="bar"><span style="width:<?= (int) round($channel['count'] / $maxCh * 100) ?>%"></span></div></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <h2>مرورگرها</h2>
      <div class="inside">
        <?php if ($browsers === []): ?>
          <p class="empty">داده‌ای موجود نیست.</p>
        <?php else:
          $maxBr = max(array_column($browsers, 'count')) ?: 1; ?>
          <table class="stats">
            <thead><tr><th>مرورگر</th><th style="width:80px">بازدیدکننده</th><th style="width:90px"></th></tr></thead>
            <tbody>
            <?php foreach ($browsers as $browser): ?>
              <tr>
                <td><?= ad_e($browser['label']) ?></td>
                <td><?= number_format($browser['count']) ?></td>
                <td><div class="bar"><span style="width:<?= (int) round($browser['count'] / $maxBr * 100) ?>%"></span></div></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <h2>سیستم‌عامل</h2>
      <div class="inside">
        <?php if ($platforms === []): ?>
          <p class="empty">داده‌ای موجود نیست.</p>
        <?php else:
          $maxOs = max(array_column($platforms, 'count')) ?: 1; ?>
          <table class="stats">
            <thead><tr><th>سیستم‌عامل</th><th style="width:80px">بازدیدکننده</th><th style="width:90px"></th></tr></thead>
            <tbody>
            <?php foreach ($platforms as $platform): ?>
              <tr>
                <td><?= ad_e($platform['label']) ?></td>
                <td><?= number_format($platform['count']) ?></td>
                <td><div class="bar"><span style="width:<?= (int) round($platform['count'] / $maxOs * 100) ?>%"></span></div></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <h2>نوع دستگاه</h2>
      <div class="inside">
        <?php if ($devices === []): ?>
          <p class="empty">داده‌ای موجود نیست.</p>
        <?php else: ?>
          <table class="stats">
            <thead><tr><th>دستگاه</th><th style="width:90px">بازدیدکننده</th></tr></thead>
            <tbody>
            <?php foreach ($devices as $device): ?>
              <tr><td><?= ad_e($device['label']) ?></td><td><?= number_format($device['count']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <h2>کشورها</h2>
      <div class="inside">
        <?php if ($countries === []): ?>
          <p class="empty">کشورها از هدر GeoIP/CDN خوانده می‌شوند؛ فعلاً داده‌ای نرسیده است.</p>
        <?php else: ?>
          <table class="stats">
            <thead><tr><th>کشور</th><th style="width:90px">بازدیدکننده</th></tr></thead>
            <tbody>
            <?php foreach ($countries as $country): ?>
              <tr>
                <td><?= ad_e($countryNames[$country['label']] ?? $country['label']) ?></td>
                <td><?= number_format($country['count']) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="card" style="margin-top:20px">
    <h2>کاربران آنلاین</h2>
    <div class="inside">
      <?php if ($onlineList === []): ?>
        <p class="empty">در حال حاضر کسی آنلاین نیست.</p>
      <?php else: ?>
        <table class="stats">
          <thead><tr><th>صفحه</th><th>مرورگر</th><th>سیستم</th><th>کشور</th><th>آخرین فعالیت</th></tr></thead>
          <tbody>
          <?php foreach ($onlineList as $row): ?>
            <tr>
              <td><strong><?= ad_e(ad_stats_page_label((string) $row['page_uri'])) ?></strong></td>
              <td><?= ad_e($row['agent']) ?></td>
              <td><?= ad_e($row['platform']) ?></td>
              <td><?= ad_e($countryNames[$row['location']] ?? ($row['location'] !== '' ? $row['location'] : '—')) ?></td>
              <td><?= ad_e(date('H:i', strtotime((string) $row['timestamp']))) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </div>

  <div class="card" style="margin-top:20px">
    <h2>آخرین بازدیدکنندگان</h2>
    <div class="inside">
      <?php if ($recent === []): ?>
        <p class="empty">در این بازه بازدیدکننده‌ای ثبت نشده است.</p>
      <?php else: ?>
        <table class="stats">
          <thead>
            <tr><th>زمان</th><th>صفحه ورود</th><th>آخرین صفحه</th><th>بازدید</th><th>مرورگر / سیستم</th><th>منبع</th><th>کشور</th><th>IP (هش)</th></tr>
          </thead>
          <tbody>
          <?php foreach ($recent as $row): ?>
            <tr>
              <td><?= ad_e(date('Y-m-d H:i', strtotime((string) $row['last_view']))) ?></td>
              <td title="<?= ad_e($row['first_page']) ?>"><?= ad_e(ad_stats_page_label((string) $row['first_page'])) ?></td>
              <td title="<?= ad_e($row['last_page']) ?>"><?= ad_e(ad_stats_page_label((string) $row['last_page'])) ?></td>
              <td><?= (int) $row['hits'] ?></td>
              <td><?= ad_e($row['agent'] . ' / ' . $row['platform']) ?></td>
              <td><?= ad_e($row['source_name'] !== '' ? $row['source_name'] : 'مستقیم') ?></td>
              <td><?= ad_e($countryNames[$row['location']] ?? ($row['location'] !== '' ? $row['location'] : '—')) ?></td>
              <td class="uri"><?= ad_e(substr((string) $row['ip'], 0, 12)) ?>…</td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </div>

  <div class="card" style="margin-top:20px">
    <h2>نگهداری داده‌ها</h2>
    <div class="inside">
      <p class="muted">برای جلوگیری از بزرگ شدن دیتابیس، داده‌های قدیمی‌تر از تعداد روز مشخص را حذف کنید.</p>
      <form method="post" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        <input type="hidden" name="csrf" value="<?= ad_e(ad_csrf_token()) ?>" />
        <input type="hidden" name="action" value="prune" />
        <input type="hidden" name="range" value="<?= ad_e($rangeKey) ?>" />
        <label for="stats-prune-days">حذف داده‌های قدیمی‌تر از</label>
        <input id="stats-prune-days" type="number" name="days" min="30" max="3650" value="365" style="width:90px" />
        <span>روز</span>
        <button type="submit" class="btn">پاک‌سازی</button>
      </form>
    </div>
  </div>
</div>
<?php require __DIR__ . '/_layout_bottom.php'; ?>
