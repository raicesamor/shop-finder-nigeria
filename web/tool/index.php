<?php
// The tool: find businesses, check their websites, write to them, follow up on replies
declare(strict_types=1);
const APP = 1;
header('X-Robots-Tag: noindex, nofollow'); header('X-Frame-Options: DENY'); header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; frame-ancestors 'none'; form-action 'self'");
if (!is_file(__DIR__ . '/config.php')) { http_response_code(503); exit('Copy config.example.php to config.php and fill it in first.'); }
foreach (['config', 'lib', 'check', 'finder', 'mail', 'setup'] as $f) require __DIR__ . "/$f.php";
date_default_timezone_set(TIMEZONE);
if (!is_dir(__DIR__ . '/data')) mkdir(__DIR__ . '/data', 0700);
session_name('shopfinder'); session_set_cookie_params(['httponly' => true, 'secure' => strpos(BASE_URL, 'https://') === 0, 'samesite' => 'Strict', 'path' => rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/']);
session_start();
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
$do = isset($_POST['csrf']) && is_string($_POST['csrf']) && hash_equals($_SESSION['csrf'], $_POST['csrf']) ? (string)($_POST['do'] ?? '') : '';
$in = function ($k, $max = 200) { $v = $_POST[$k] ?? ''; return is_string($v) ? mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $v)), 0, $max) : ''; };
$good = $bad = ''; $hash = (string)(load('login')['hash'] ?? '');

if ($hash === '' && $do === 'first') {
    sleep(1); $p = (string)($_POST['pw'] ?? '');
    if (too_many_attempts()) $bad = 'Too many wrong attempts. Please wait 15 minutes.';
    elseif (strlen(SETUP_CODE) < 10 || !hash_equals(SETUP_CODE, $in('code'))) { note_attempt(); $bad = 'The setup code is wrong.'; }
    elseif (strlen($p) < 12 || strlen($p) > 72) $bad = 'The password needs 12 to 72 characters.';
    elseif ($p !== ($_POST['pw2'] ?? '')) $bad = 'The two passwords are different.';
    else { $hash = password_hash($p, PASSWORD_BCRYPT); change('login', function (&$l) use ($hash) { $l = ['hash' => $hash]; }); session_regenerate_id(true); $_SESSION['in'] = $hash; $good = 'Password saved. Next: run the setup check.'; $_GET['tab'] = 'settings'; }
} elseif ($hash !== '' && $do === 'login') {
    sleep(1);
    if (too_many_attempts()) $bad = 'Too many wrong attempts. Please wait 15 minutes.';
    elseif (password_verify((string)($_POST['pw'] ?? ''), $hash)) { session_regenerate_id(true); $_SESSION['in'] = $hash; }
    else { note_attempt(); $bad = 'Wrong password.'; }
}
$inside = $hash !== '' && ($_SESSION['in'] ?? '') === $hash; if (!$inside) $do = '';
$tab = (string)($_GET['tab'] ?? 'write');

switch ($do) {
case 'logout': session_destroy(); header('Location: ./'); exit;
case 'setup': $tab = 'settings'; run_setup_check() ? $good = 'Everything is fine. You can start.' : $bad = 'Something is still missing, see below.'; break;
case 'testmail': $tab = 'settings'; EMAIL !== '' && send_plain(EMAIL, 'Test from your shop finder', "If you can read this, sending works.\nPlease check that it did not land in spam.") ? $good = 'Test email sent to ' . EMAIL . '. Look in the inbox and in spam.' : $bad = 'The mail server did not accept the test email.'; break;
case 'find':
    $tab = 'find'; @set_time_limit(260); $c = $in('city');
    if (!isset(CITIES[$c])) { $bad = 'This city is not in config.php.'; break; }
    session_write_close(); $why = []; $tags = search_city($c, $why);
    if ($tags === null) $bad = 'The map service is busy (' . implode(', ', $why) . '). Please try again in a few minutes.';
    else { $n = import_city($c, $tags); $good = "$c: " . count($tags) . " businesses on the map, $n new ones with a website or email address."; }
    break;
case 'check': session_write_close(); @set_time_limit(90); $l = fopen(data_file('lock_check'), 'c'); header('Content-Type: application/json'); echo json_encode(flock($l, LOCK_EX | LOCK_NB) ? ['left' => check_waiting()] : ['busy' => true]); exit;
case 'add':
    $tab = 'find'; $src = $in('source'); $b = ['name' => $in('name', 80), 'trade' => $in('trade'), 'street' => $in('street'), 'city' => $in('city', 60), 'website' => $in('website'), 'email' => $in('email'), 'source' => $src];
    if ($src === '' || $b['city'] === '') $bad = 'Please fill in the city and where you found the address.';
    elseif (!in_array($b['trade'], TRADES, true)) $bad = 'Please choose a trade.';
    else add_business($b) !== '' ? $good = $b['name'] . ' added.' . ($b['website'] !== '' ? ' Now press "Check websites".' : '') : $bad = 'Not added: it is already in the list, was contacted before, does not want contact, or has neither website nor email.';
    break;
case 'agree':
    $id = $in('id'); $how = $in('how'); $b = businesses()[$id] ?? null;
    if ($b && $b['status'] === 'ready' && mb_strlen($how) >= 8) { update_business($id, ['agreed' => $how . ', ' . date('j M Y')]); $_SESSION['at'] = $id; $good = 'Noted. You can write to ' . $b['name'] . ' now.'; } else $bad = 'Please write down how and with whom you agreed.';
    break;
case 'skip': $id = $in('id'); if ((businesses()[$id]['status'] ?? '') === 'ready') update_business($id, ['status' => 'skipped']); unset($_SESSION['at']); $good = 'Skipped.'; // next one follows
case 'next':
    unset($_SESSION['at']);
    if (!setup_ok()) { $bad = 'Please run the setup check first.'; $tab = 'settings'; break; }
    $r = array_filter(businesses(), function ($b, $id) { return $b['status'] === 'ready' && not_allowed($id, $b) === ''; }, ARRAY_FILTER_USE_BOTH);
    uasort($r, function ($a, $b) { return [empty($a['agreed']), $a['score'] ?? 50] <=> [empty($b['agreed']), $b['score'] ?? 50]; });
    if ($r) $_SESSION['at'] = array_key_first($r); else $bad = 'No business is ready. Search a city and check the websites.';
    break;
case 'send':
    $id = (string)($_SESSION['at'] ?? ''); $keep = ['subject' => $in('subject', 150), 'text' => str_replace("\r", '', (string)($_POST['text'] ?? ''))];
    if (!setup_ok()) { $bad = 'Please run the setup check first.'; break; }
    if ($id === '' || $id !== $in('id')) { $bad = 'Please press "Next business" first.'; break; }
    if (empty($_POST['read'])) { $bad = 'Please confirm that you looked at the business and read the email.'; break; }
    $n = businesses()[$id]['name'] ?? ''; $bad = send_business_email($id, $keep['subject'], $keep['text']);
    if ($bad === '') { $good = "Sent to $n."; unset($_SESSION['at'], $keep); }
    break;
case 'status':
    $tab = 'replies'; $id = $in('id'); $s = $in('status'); $b = businesses()[$id] ?? null;
    if ($b && isset(STATUS[$s]) && isset(STATUS[$b['status']])) { update_business($id, ['status' => $s]); if ($s === 'no') block($b['email'], $b['host'], $id); $good = $b['name'] . ': ' . STATUS[$s] . '.'; }
    break;
case 'block': $tab = 'settings'; $w = strtolower($in('who')); $w = strpos($w, '@') ? $w : ($w === '' ? '' : url_host($w)); if ($w !== '') { block($w); $good = "$w will never be contacted."; } break;
}
if (!in_array($tab, ['write', 'find', 'replies', 'settings'], true)) $tab = 'write';
$csrf = '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
$form = function ($do, $class = '') use ($csrf) { return "<form method=\"post\" action=\"./\" class=\"$class\">$csrf<input type=\"hidden\" name=\"do\" value=\"$do\">"; };
$all = $inside ? businesses() : [];
$ready = array_filter($all, function ($b, $id) { return $b['status'] === 'ready' && not_allowed($id, $b) === ''; }, ARRAY_FILTER_USE_BOTH);
$ask = array_filter($all, function ($b, $id) { return $b['status'] === 'ready' && $b['email'] !== '' && !is_company_mailbox($b['email']) && empty($b['agreed']) && !blocked($b['email'], $b['host'], $id); }, ARRAY_FILTER_USE_BOTH);
$answered = array_filter($all, function ($b) { return !empty($b['answer']) && in_array($b['status'], ['sent', 'replied'], true); });
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= e(BUSINESS ?: 'Shop finder') ?></title><link rel="stylesheet" href="../assets/fonts.css"><link rel="stylesheet" href="../assets/tool.css"><style>:root{--accent:<?= preg_match('/^#[0-9a-f]{6}$/i', ACCENT) ? ACCENT : '#ddd' ?>}</style></head><body><main>
<?php $notes = ($good !== '' ? '<p class="note good" role="status">' . e($good) . '</p>' : '') . ($bad !== '' ? '<p class="note bad" role="alert">' . e($bad) . '</p>' : ''); ?>
<?php if ($hash === ''): ?><h1>First visit</h1><?= $notes ?>
<?php if (strlen(SETUP_CODE) < 10): ?><p>Put a made-up code with at least 10 characters into SETUP_CODE in <b>tool/config.php</b>, upload it and reload this page.</p>
<?php else: ?><?= $form('first', 'box') ?><label>Setup code from config.php<input name="code" type="password" autocomplete="off" required></label><label>New password, at least 12 characters<input name="pw" type="password" autocomplete="new-password" minlength="12" required></label><label>Repeat the password<input name="pw2" type="password" autocomplete="new-password" required></label><button>Save password</button><p class="small">Only you know this password. Do not share it with anyone, and do not paste it into an AI chat. Forgotten? Delete tool/data/login.php on the server and this page comes back.</p></form><?php endif; ?>
<?php elseif (!$inside): ?><h1><?= e(BUSINESS ?: 'Log in') ?></h1><?= $notes ?><?= $form('login', 'box') ?><label>Password<input name="pw" type="password" autocomplete="current-password" autofocus required></label><button>Log in</button></form>
<?php else: ?>
<header><h1><?= e(BUSINESS ?: 'Shop finder') ?></h1><?= $form('logout') ?><button class="plain">Log out</button></form></header>
<nav><?php foreach (['write' => 'Write', 'find' => 'Find', 'replies' => 'Replies', 'settings' => 'Settings'] as $k => $t): ?><a href="?tab=<?= $k ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= $t ?><?= $k === 'replies' && $answered ? ' <b class="count">' . count($answered) . '</b>' : '' ?></a><?php endforeach; ?></nav>
<?= $notes ?><?php if (SETUP_CODE !== ''): ?><p class="note bad">Please empty SETUP_CODE in config.php and upload it again.</p><?php endif; ?>

<?php if ($tab === 'write'): $today = sent_today(); $id = (string)($_SESSION['at'] ?? ''); $b = $all[$id] ?? null; if ($b && ($b['status'] !== 'ready' || not_allowed($id, $b) !== '')) $b = null; ?>
<section class="box lead"><h2><?= $today ?> of <?= MAX_PER_DAY ?> emails today</h2><p><?= count($ready) ?> businesses are ready.</p><?php if (!$b): ?><?= $form('next') ?><button class="main"<?= $today >= MAX_PER_DAY || !$ready ? ' disabled' : '' ?>>Next business</button></form><?php endif; ?></section>
<?php if ($b): if (empty($b['token'])) { $b['token'] = bin2hex(random_bytes(8)); update_business($id, ['token' => $b['token'], 'drafted' => date('Y-m-d')]); } [$sub, $txt] = email_text($b); $sub = $keep['subject'] ?? $sub; $txt = $keep['text'] ?? $txt; ?>
<section class="box"><h2><?= e($b['name']) ?></h2><p><?= e(implode(', ', array_filter([$b['trade'], $b['street'], $b['city']]))) ?></p><p><?php if ($b['website'] !== ''): ?><a href="<?= e(preg_match('#^https?://#i', $b['website']) ? $b['website'] : 'http://' . $b['website']) ?>" target="_blank" rel="noopener noreferrer">Their website</a> (<?= (int)$b['score'] ?> of 100 points) · <?php endif; ?><a href="<?= e(draft_url($b)) ?>&amp;own=1" target="_blank" rel="noopener">Your draft</a> · <a href="https://www.google.com/search?q=<?= rawurlencode($b['name'] . ' ' . $b['city']) ?>" target="_blank" rel="noopener noreferrer">Google</a></p>
<?= $form('send') ?><input type="hidden" name="id" value="<?= e($id) ?>"><p>To: <b><?= e($b['email']) ?></b></p><label>Subject<input name="subject" value="<?= e($sub) ?>" maxlength="150" required></label><label>Text<textarea name="text" rows="19" required><?= e($txt) ?></textarea></label><details><summary>Added below the text automatically</summary><pre><?= e(email_footer($b)) ?></pre></details>
<label class="tick"><input type="checkbox" name="read" value="1" required> I looked at this business, and everything in the email is true.</label><button class="main">Send this email</button></form><?= $form('skip') ?><input type="hidden" name="id" value="<?= e($id) ?>"><button class="plain">Skip</button></form></section><?php endif; ?>
<?php if ($ask): ?><section class="box"><h2>Ask first (<?= count($ask) ?>)</h2><p>These addresses may belong to a person, for example Gmail. Nigerian data protection rules ask for consent before advertising to people. Visit them or ask in person, then write down the answer here.</p><?php foreach (array_slice($ask, 0, 25, true) as $id => $x): ?><details><summary><?= e($x['name']) ?>, <?= e(trim($x['street'] . ' ' . $x['city'])) ?></summary><p><?= e($x['email']) ?></p><?= $form('agree') ?><input type="hidden" name="id" value="<?= e($id) ?>"><label>How did they agree?<input name="how" placeholder="In the shop, spoke with the manager" minlength="8" maxlength="120" required></label><button>They agreed</button></form><?= $form('skip') ?><input type="hidden" name="id" value="<?= e($id) ?>"><button class="plain">Remove</button></form></details><?php endforeach; ?></section><?php endif; ?>
<?php endif; ?>

<?php if ($tab === 'find'): $left = count(array_filter($all, function ($b) { return $b['status'] === 'new'; })); ?>
<section class="box"><h2>1. Search a city</h2><?= $form('find') ?><label>City<select name="city"><?php foreach (array_keys(CITIES) as $c): ?><option><?= e($c) ?></option><?php endforeach; ?></select></label><button class="main" data-wait="Searching, this can take 2 minutes">Search</button></form><p class="small">Map data © OpenStreetMap contributors (ODbL). Many Nigerian businesses are not on the map yet, so add more by hand below.</p></section>
<section class="box"><h2>2. Check websites</h2><p id="left"><?= $left ? "$left websites are waiting." : 'Nothing is waiting.' ?></p><button id="go" class="main"<?= $left ? '' : ' disabled' ?> data-csrf="<?= e($_SESSION['csrf']) ?>">Check websites</button></section>
<section class="box"><details<?= $do === 'add' && $bad ? ' open' : '' ?>><summary><h2>Add a business by hand</h2></summary><?= $form('add') ?><label>Name<input name="name" maxlength="80" required></label><label>Trade<select name="trade"><?php foreach (array_unique(TRADES) as $t): ?><option><?= $t ?></option><?php endforeach; ?></select></label><label>Street (optional)<input name="street"></label><label>City<input name="city" required></label><label>Website (optional)<input name="website"></label><label>Email (optional if there is a website)<input name="email" type="email"></label><label>Where did you find the address?<input name="source" placeholder="their Instagram page" required></label><button>Add</button></form></details></section>
<?php $un = array_filter($all, function ($b) { return $b['status'] === 'unusable'; }); if ($un): ?><section class="box"><details><summary>Not used (<?= count($un) ?>)</summary><table><?php foreach (array_slice($un, 0, 80) as $x): ?><tr><td><?= e($x['name']) ?></td><td><?= e($x['why'] ?? '') ?></td></tr><?php endforeach; ?></table></details></section><?php endif; endif; ?>

<?php if ($tab === 'replies'): ?>
<?php if ($answered): ?><section class="box lead"><h2>Please contact (<?= count($answered) ?>)</h2><?php foreach ($answered as $id => $x): $c = $x['answer']['contact']; $m = strpos($c, '@') !== false; ?><div class="row"><p><b><?= e($x['name']) ?></b><br><?php if ($m): ?><a href="mailto:<?= e($c) ?>"><?= e($c) ?></a><?php else: ?><?= e($c) ?><br><a href="https://wa.me/<?= e(wa_number($c)) ?>" target="_blank" rel="noopener noreferrer">WhatsApp</a> · <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $c)) ?>">Call</a><?php endif; ?></p><?= $form('status') ?><input type="hidden" name="id" value="<?= e($id) ?>"><button name="status" value="offer">Wants an offer</button> <button name="status" value="no" class="plain">Not interested</button></form></div><?php endforeach; ?></section><?php endif; ?>
<?php $done = array_filter($all, function ($b) { return isset(STATUS[$b['status']]); }); $c = array_count_values(array_column($done, 'status')); ?>
<section class="box"><h2><?= count($done) ?> emails sent</h2><p><?php foreach (STATUS as $k => $t) if (!empty($c[$k])) echo e($t) . ': <b>' . $c[$k] . '</b><br>'; ?></p><p class="small">Replies by email arrive in your normal inbox. Set the status here so that nobody is contacted twice.</p><?php foreach (array_reverse($done, true) as $id => $x): ?><div class="row"><p><b><?= e($x['name']) ?></b><br><span class="small"><?= e($x['sent_at'] ?? '') ?> · draft opened <?= (int)($x['views'] ?? 0) ?> times</span></p><?= $form('status', 'inline') ?><input type="hidden" name="id" value="<?= e($id) ?>"><select name="status" aria-label="Status"><?php foreach (STATUS as $k => $t): ?><option value="<?= $k ?>"<?= $x['status'] === $k ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select><button class="plain">Save</button></form></div><?php endforeach; ?></section>
<?php endif; ?>

<?php if ($tab === 'settings'): $s = load('setup'); $points = setup_gaps() ? array_map(function ($g) { return ['ok' => false, 't' => $g, 'fix' => '']; }, setup_gaps()) : ($s['points'] ?? []); ?>
<section class="box<?= setup_ok() ? '' : ' lead' ?>"><h2>Setup check</h2><p><?= setup_ok() ? 'Everything is fine (' . e($s['at']) . ').' : 'Not finished. Until then no emails are sent.' ?></p><?php foreach ($points as $x): ?><p><b class="<?= $x['ok'] ? 'yes' : 'no' ?>"><?= $x['ok'] ? 'OK' : 'Fix' ?></b> <?= e($x['t']) ?><?= $x['fix'] !== '' ? '<br><span class="small">' . e($x['fix']) . '</span>' : '' ?></p><?php endforeach; ?><?= $form('setup') ?><button class="main" data-wait="Checking">Run setup check</button></form><?= $form('testmail') ?><button class="plain"<?= EMAIL === '' ? ' disabled' : '' ?>>Send a test email to myself</button></form></section>
<section class="box"><h2>Never contact</h2><p>Someone said no? Add the email address or website. Clicks on the opt-out link are added automatically.</p><?= $form('block') ?><label>Email or website<input name="who" required></label><button>Block</button></form></section>
<?php endif; ?>
<script src="../assets/tool.js"></script>
<?php endif; ?></main></body></html>
