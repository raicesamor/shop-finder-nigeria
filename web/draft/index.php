<?php
// Website draft for one business. Shows only its name, trade and address; everything else is a marked placeholder.
declare(strict_types=1);
const APP = 1;
header('X-Robots-Tag: noindex, nofollow'); header('Referrer-Policy: no-referrer'); header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; img-src 'self' data:; font-src 'self'; style-src 'self' 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
if (!is_file(__DIR__ . '/../tool/config.php')) { http_response_code(503); exit; }
require __DIR__ . '/../tool/config.php'; require __DIR__ . '/../tool/lib.php'; require __DIR__ . '/../tool/mail.php';
date_default_timezone_set(TIMEZONE);
$accent = preg_match('/^#[0-9a-f]{6}$/i', ACCENT) ? ACCENT : '#dddddd';
function message($code, $h, $p) {
    http_response_code($code);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e(BUSINESS) . '</title><link rel="stylesheet" href="../assets/fonts.css"><style>body{font:400 18px/1.5 Body,sans-serif;max-width:30em;margin:12vh auto;padding:0 20px;color:#1c1a17}h1{font-size:30px;line-height:1.15}button{font:600 18px Body,sans-serif;padding:14px 20px;background:#1c1a17;color:#fff;border:0}</style></head><body><h1>' . e($h) . '</h1>' . $p . '<p><a href="' . e(BASE_URL) . '">' . e(BUSINESS) . '</a></p></body></html>'; exit;
}
$t = is_string($_GET['t'] ?? null) ? $_GET['t'] : ''; $own = isset($_GET['own']); $example = $t === 'example'; $id = ''; $error = ''; $contact = '';
$samples = ['Restaurant' => ['Pepper & Palm', 'Restaurant'], 'Hotel' => ['Harmattan House', 'Hotel'], 'Fashion' => ['Thread & Thimble', 'Fashion'], 'Beauty' => ['Crown Room', 'Beauty'], 'Bakery' => ['First Batch', 'Bakery'], 'Shop' => ['Corner & Co', 'Shop']];
if ($example) {
    $w = is_string($_GET['trade'] ?? null) && isset($samples[$_GET['trade']]) ? $_GET['trade'] : 'Restaurant';
    $b = ['name' => $samples[$w][0], 'trade' => $w, 'street' => '1 Example Street', 'city' => 'Example City'];
} else {
    if (!preg_match('/^[a-f0-9]{16}$/', $t)) message(404, 'This draft does not exist.', '');
    foreach (businesses() as $k => $x) if (($x['token'] ?? '') === $t) { $id = $k; $b = $x; break; }
    if ($id === '' || !empty($b['deleted'])) message(404, 'This draft no longer exists.', '');
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'stop') {
        block($b['email'], $b['host'], $id); update_business($id, ['status' => 'no', 'deleted' => date('Y-m-d'), 'answer' => null]);
        message(200, 'Done.', '<p>The draft is deleted and you will not get another email from me.</p>');
    }
    if (isset($_GET['stop'])) message(200, 'Delete this draft?', '<p>You will not hear from me again.</p><form method="post" action="?t=' . e($t) . '"><input type="hidden" name="do" value="stop"><button>Delete draft, no more emails</button></form>');
    if (strtotime($b['drafted'] ?? 'now') < time() - DRAFT_DAYS * 86400) message(410, 'This draft has expired.', '<p>You are still interested? Write to ' . e(EMAIL) . '.</p>');
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'yes') {
        $contact = is_string($_POST['contact'] ?? null) ? mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $_POST['contact'])), 0, 100) : ''; $digits = strlen(preg_replace('/\D/', '', $contact));
        $thanks = '<p>I will contact you personally at ' . e($contact) . '.</p><p>' . e(OWNER) . '</p>';
        if (!filter_var($contact, FILTER_VALIDATE_EMAIL) && !($digits >= 7 && $digits <= 16 && preg_match('#^[0-9+()/ .-]+$#', $contact))) $error = 'That does not look like a phone number or an email address.';
        elseif ($own || !empty($_POST['company'])) message(200, 'Thank you.', $thanks);   // own preview or spam trap: nothing is saved
        else {
            $r = change('businesses', function (&$d) use ($id, $contact) { $n = (int)($d[$id]['answer']['n'] ?? 0); if (($d[$id]['answer']['contact'] ?? '') === $contact) return 'same'; if ($n >= 5) return 'many'; $d[$id]['answer'] = ['contact' => $contact, 'at' => date('Y-m-d H:i'), 'n' => $n + 1]; if ($d[$id]['status'] === 'sent') $d[$id]['status'] = 'replied'; return 'new'; });
            if ($r === 'many') message(429, 'Too many tries.', '<p>Please write to ' . e(EMAIL) . '.</p>');
            if ($r === 'new') send_plain(EMAIL, 'Reply from ' . $b['name'], "{$b['name']} ({$b['city']}) wants you to get in touch.\n\nContact: $contact\nDraft: " . draft_url($b) . '&own=1');
            message(200, 'Thank you.', $thanks);
        }
    } elseif (!$own && $b['status'] !== 'ready') change('businesses', function (&$d) use ($id) { $d[$id]['views'] = (int)($d[$id]['views'] ?? 0) + 1; });
}

// Look per trade: background, ink, second colour, third colour, font, offer, button
$L = [
    'Restaurant' => ['#f4c430', '#3a1208', '#c8371b', '#fff4d2', 'Sign', ['Rice dishes', 'Soups and swallow', 'Grills', 'Drinks'], 'Order now', 'Menu'],
    'Hotel'      => ['#123c3a', '#f3e6cc', '#e58a4a', '#0b2726', 'Slab', ['Standard room', 'Double room', 'Suite', 'Events'], 'Check a date', 'Rooms'],
    'Fashion'    => ['#e9e2f2', '#231240', '#5b2bd1', '#ff6b3d', 'Sign', ['New in', 'Made to measure', 'Occasion wear', 'Alterations'], 'Ask for your size', 'Collection'],
    'Beauty'     => ['#f3b9a7', '#3b0f1e', '#8c1d40', '#ffe9df', 'Slab', ['Braids', 'Cut and style', 'Make-up', 'Nails'], 'Book a time', 'Services'],
    'Bakery'     => ['#fff6e6', '#4a240c', '#d9822b', '#f5d6a4', 'Slab', ['Fresh bread', 'Meat pies', 'Birthday cakes', 'Small chops'], 'Order a cake', 'From the oven'],
    'Shop'       => ['#cfe3d6', '#10261b', '#0f6b46', '#f2ff8a', 'Sign', ['New arrivals', 'Best sellers', 'Gifts', 'Delivery'], 'Ask if it is in stock', 'In the shop'],
];
$tr = isset($L[$b['trade']]) ? $b['trade'] : 'Shop'; [$bg, $ink, $c2, $c3, $font, $offer, $act, $head] = $L[$tr];
// Drawn motif per trade: no photos to load, no rights to clear
function motif($tr, $a, $b, $c) {
    $s = '';
    if ($tr === 'Restaurant') { foreach ([[90, 150, 118], [300, 90, 84], [352, 250, 66]] as [$x, $y, $r]) $s .= "<circle cx=\"$x\" cy=\"$y\" r=\"$r\" fill=\"$c\"/><circle cx=\"$x\" cy=\"$y\" r=\"" . $r * .74 . "\" fill=\"$a\"/><circle cx=\"" . ($x - $r * .16) . "\" cy=\"" . ($y + $r * .1) . "\" r=\"" . $r * .42 . "\" fill=\"$b\"/>"; }
    elseif ($tr === 'Hotel') { for ($i = 0; $i < 8; $i++) for ($j = 0; $j < 5; $j++) { $x = 14 + $i * 47; $y = 16 + $j * 58; $s .= "<path d=\"M$x " . ($y + 44) . "V" . ($y + 16) . "a16 16 0 0 1 32 0v28z\" fill=\"" . (($i * 5 + $j * 3) % 7 < 2 ? $a : $c) . '"/>'; } }
    elseif ($tr === 'Fashion') { for ($i = 0; $i < 9; $i++) for ($j = 0; $j < 7; $j++) { $x = $i * 50; $y = $j * 50; $s .= ($i + $j) % 2 ? "<path d=\"M$x " . ($y + 25) . 'l25-25 25 25-25 25z" fill="' . ($j % 3 ? $a : $c) . '"/>' : "<path d=\"M" . ($x + 8) . ' ' . ($y + 25) . 'h34M' . ($x + 25) . ' ' . ($y + 8) . "v34\" stroke=\"$b\" stroke-width=\"5\"/>"; } }
    elseif ($tr === 'Beauty') { for ($i = 0; $i < 8; $i++) { $x = 10 + $i * 50; $l = str_repeat('c0 25 28 25 28 50c0 25-28 25-28 50', 4); $r = str_repeat('c0 25-28 25-28 50c0 25 28 25 28 50', 4); $s .= "<path d=\"M$x -25$l\" stroke=\"$a\" stroke-width=\"14\" fill=\"none\"/><path d=\"M" . ($x + 28) . " -25$r\" stroke=\"$b\" stroke-width=\"14\" fill=\"none\"/>"; } }
    elseif ($tr === 'Bakery') { foreach ([[30, 210, 1.25], [175, 120, 1], [255, 250, 1.1], [20, 70, .8], [300, 40, .7]] as [$x, $y, $k]) $s .= "<g transform=\"translate($x $y) scale($k)\"><path d=\"M0 40C0-18 130-18 130 40c0 26-130 26-130 0z\" fill=\"$a\"/><path d=\"M28 10l14 26M56 2l14 30M84 4l12 28\" stroke=\"$c\" stroke-width=\"9\" stroke-linecap=\"round\"/></g>"; }
    else { $w = [38, 62, 30, 50, 74, 34, 56, 44]; for ($j = 0; $j < 3; $j++) { $x = 8; for ($i = 0; $i < 7; $i++) { $q = $w[($i * 3 + $j * 2) % 8]; $h = 34 + ($i * 17 + $j * 23) % 46; $s .= "<rect x=\"$x\" y=\"" . (96 + $j * 98 - $h) . "\" width=\"$q\" height=\"$h\" fill=\"" . [$a, $b, $c][($i + $j) % 3] . '"/>'; $x += $q + 9; } $s .= '<rect x="0" y="' . (96 + $j * 98) . "\" width=\"400\" height=\"7\" fill=\"$b\"/>"; } }
    return '<svg viewBox="0 0 390 300" preserveAspectRatio="xMidYMid slice" aria-hidden="true">' . $s . '</svg>';
}
$len = max(array_map('mb_strlen', preg_split('/\s+/u', $b['name']))); $size = min($font === 'Sign' ? 22 : 17, ($font === 'Sign' ? 150 : 130) / max(4, $len)); if (mb_strlen($b['name']) > 28) $size = min($size, 11.5);
$addr = implode(', ', array_filter([$b['street'], $b['city']])); $q = '?t=' . e($t) . ($own ? '&amp;own=1' : '');
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Draft for <?= e($b['name']) ?></title><link rel="stylesheet" href="../assets/fonts.css"><style>
*{box-sizing:border-box;margin:0}html{scroll-behavior:smooth}body{font:400 17px/1.5 Body,sans-serif;background:<?= $bg ?>;color:<?= $ink ?>;overflow-x:hidden}a{color:inherit}ul{list-style:none;padding:0}
.from{background:#fff;color:#1c1a17;font-size:14px;line-height:1.4;padding:10px 18px;display:flex;gap:14px;justify-content:space-between;align-items:center}.from a{flex:none;background:<?= e($accent) ?>;padding:10px 14px;font-weight:700;text-decoration:none}
h1,h2,.offer li b,.place address{font-family:<?= $font ?>,sans-serif;font-weight:<?= $font === 'Sign' ? '800;font-stretch:74%' : '400' ?>}
h1{font-size:clamp(34px,<?= round($size, 1) ?>vw,<?= round($size * 7.4) ?>px);line-height:<?= $font === 'Sign' ? '.9' : '1' ?>;letter-spacing:-.02em;overflow-wrap:break-word}h2{font-size:clamp(28px,8vw,44px);line-height:1;letter-spacing:-.015em}
.pic svg{display:block;width:100%;height:100%}.pic{overflow:hidden}.hero .t{padding:30px 18px 26px}.hero p{margin:14px 0 20px;font-size:18px}.act{display:inline-block;background:<?= $c2 ?>;color:<?= $tr === 'Hotel' ? '#1b0f07' : '#fff' ?>;font-weight:700;font-size:18px;padding:16px 22px;text-decoration:none}
.offer{padding:52px 18px}.offer li{display:flex;justify-content:space-between;align-items:baseline;gap:14px;padding:16px 0;border-top:2px solid}.offer ul{margin-top:24px;border-bottom:2px solid}.offer li b{font-size:clamp(23px,6.4vw,34px);line-height:1.1}.offer li span,.hours span{opacity:.75;flex:none}
.place{padding:52px 18px;background:<?= $c3 ?>;color:<?= $tr === 'Hotel' ? '#f3e6cc' : ($tr === 'Fashion' ? '#231240' : $ink) ?>}.place address{font-style:normal;font-size:clamp(24px,7vw,40px);line-height:1.1;margin:18px 0}.hours{margin:0 0 26px}.hours li{display:flex;justify-content:space-between;padding:8px 0}
<?= ['Restaurant' => '.pic{height:62vw;max-height:520px}', 'Hotel' => '.hero{display:flex;flex-direction:column-reverse}.pic{height:74vw;max-height:560px}', 'Fashion' => '.hero .t{background:#231240;color:#fff}.pic{height:48vw;max-height:440px}.offer ul{display:grid;grid-template-columns:1fr 1fr;border:0;gap:10px}.offer li{flex-direction:column;border:2px solid;padding:16px 14px;min-height:150px}', 'Beauty' => '.hero{display:flex;flex-direction:column-reverse}.hero .t{padding:28px 18px 10px}.pic{height:52vw;max-height:460px}', 'Bakery' => '.hero .t{text-align:center;padding:44px 18px 36px}.pic{height:56vw;max-height:480px;background:#f5d6a4}.offer h2{text-align:center}', 'Shop' => '.hero{display:flex;flex-direction:column-reverse}.pic{height:58vw;max-height:460px;background:#fff}'][$tr] ?>

.maker{background:#1c1a17;color:#fff;padding:52px 18px 40px}.maker h2{font:700 30px/1.15 Body,sans-serif}.maker p{margin:14px 0;max-width:36em}.maker label{display:block;font-weight:600;margin:22px 0 8px}.maker input[type=text]{width:100%;font:400 18px Body,sans-serif;padding:15px;border:0;background:#fff;color:#1c1a17}.maker button{font:700 18px Body,sans-serif;width:100%;padding:16px;margin-top:10px;border:0;background:<?= e($accent) ?>;color:#1c1a17;cursor:pointer}.maker form{max-width:440px}.maker .err{background:#fff;color:#a82c14;padding:10px 14px}.maker small{display:block;margin-top:30px;color:#c6c0b5;font-size:14px;max-width:44em}.trap{position:absolute;left:-9999px}:focus-visible{outline:3px solid currentColor;outline-offset:3px}
@media(min-width:800px){h1{font-size:min(<?= round($size * .5, 1) ?>vw,<?= round($size * 7.4) ?>px)}.hero{display:grid!important;grid-template-columns:1fr 1fr!important;min-height:70vh}.hero .t{align-self:stretch;display:flex;flex-direction:column;justify-content:center;align-items:flex-start;padding:60px 6vw!important;text-align:left!important}.pic{height:auto!important;max-height:none!important;min-height:0!important;position:relative}.pic svg{position:absolute!important;inset:0}.offer,.place,.maker{padding:90px 6vw}.offer h2{text-align:left!important}.place{display:grid;grid-template-columns:1fr 1fr;gap:60px}}
@media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}}
</style></head><body>
<div class="from"><span><?= $example ? '<b>Made-up example by ' . e(BUSINESS) . '.</b> This business does not exist.' : '<b>Draft by ' . e(BUSINESS) . '</b>, not the official website of ' . e($b['name']) . '.' ?></span><a href="#yes">I like it</a></div>
<div class="hero"><div class="t"><h1><?= e($b['name']) ?></h1><p><?= e($tr === 'Shop' ? $addr : "$tr, $addr") ?></p><a class="act" href="#yes"><?= e($act) ?></a></div><div class="pic"><?= motif($tr, $c2, $ink, $c3) ?></div></div>
<section class="offer"><h2><?= e($head) ?></h2><ul><?php foreach ($offer as $x): ?><li><b><?= e($x) ?></b><span>your price</span></li><?php endforeach; ?></ul></section>
<section class="place"><div><h2>Opening hours</h2><ul class="hours" style="margin-top:18px"><?php foreach (['Monday to Friday', 'Saturday', 'Sunday'] as $x): ?><li><?= $x ?><span>your hours</span></li><?php endforeach; ?></ul></div><div><h2>Find us</h2><address><?= e($addr) ?></address><p><a href="https://www.google.com/maps/search/?api=1&amp;query=<?= rawurlencode($b['name'] . ', ' . $addr) ?>" target="_blank" rel="noopener noreferrer">Show the way</a></p><p>WhatsApp and phone: your number</p></div></section>
<section class="maker" id="yes"><h2>This could be the website of <?= e($b['name']) ?>.</h2><p>I am <?= e(OWNER) ?> from <?= e(BUSINESS) ?>. The offer, prices and hours are placeholders. I finish it with your photos, your real prices and a WhatsApp button, from <?= e(PRICE_FROM) ?>.</p>
<?php if (!$example): ?><form method="post" action="<?= $q ?>#yes"><?php if ($error): ?><p class="err" role="alert"><?= e($error) ?></p><?php endif; ?><input type="hidden" name="do" value="yes"><div class="trap" aria-hidden="true"><input name="company" tabindex="-1" autocomplete="off"></div><label for="c">Your WhatsApp number or email</label><input type="text" id="c" name="contact" maxlength="100" value="<?= e($contact) ?>" required><button>Contact me</button></form>
<small>Free and without obligation. I use your contact only to reply about this draft. <a href="<?= e(PRIVACY_URL) ?>">Privacy</a>. The draft is deleted on <?= date('j F Y', strtotime($b['drafted'] ?? 'now') + DRAFT_DAYS * 86400) ?>. Not interested? <a href="?t=<?= e($t) ?>&amp;stop=1">Delete it now</a>.<br>Address source: <?= e($b['source']) ?><?= $b['source'] === 'OpenStreetMap' ? ' (© OpenStreetMap contributors, ODbL)' : '' ?>.</small><?php else: ?><small><a href="mailto:<?= e(EMAIL) ?>"><?= e(EMAIL) ?></a> · <a href="<?= e(PRIVACY_URL) ?>">Privacy</a></small><?php endif; ?></section>
</body></html>
