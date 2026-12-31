<?php
// Setup check. No emails are sent until every point is fine.
if (!defined('APP')) { http_response_code(404); exit; }
function setup_gaps() {
    $g = []; foreach (['BUSINESS', 'OWNER', 'ADDRESS', 'EMAIL', 'BASE_URL', 'PRIVACY_URL', 'PRICE_FROM', 'ACCENT'] as $k) if (trim((string)constant($k)) === '') $g[] = "$k is empty in config.php.";
    foreach (['BUSINESS', 'OWNER', 'ADDRESS', 'EMAIL', 'BASE_URL', 'PRIVACY_URL', 'WHATSAPP'] as $k) if (preg_match('/[\r\n<>"]/', (string)constant($k))) $g[] = "$k contains characters that are not allowed.";
    if (EMAIL !== '' && (!filter_var(EMAIL, FILTER_VALIDATE_EMAIL) || preg_match(FREEMAIL, EMAIL))) $g[] = 'EMAIL must be an address on your own domain, not Gmail or Yahoo.';
    if (BASE_URL !== '' && !preg_match('#^(https://[^/]+|http://(127\.0\.0\.1|localhost)(:\d+)?)(/[^?\#]*[^/?\#])?$#', BASE_URL)) $g[] = 'BASE_URL must start with https:// and must not end with /.';
    if (ACCENT !== '') { if (!preg_match('/^#[0-9a-f]{6}$/i', ACCENT)) $g[] = 'ACCENT must look like #ffb52e.'; else { [$r, $gr, $b] = array_map('hexdec', str_split(substr(ACCENT, 1), 2)); if (.299 * $r + .587 * $gr + .114 * $b < 140) $g[] = 'ACCENT is too dark for black text.'; } }
    if (MAX_PER_DAY < 1 || MAX_PER_DAY > 15) $g[] = 'MAX_PER_DAY must be between 1 and 15.';
    return $g;
}
function setup_state() { return sha1(json_encode([BUSINESS, OWNER, ADDRESS, EMAIL, WHATSAPP, BASE_URL, PRIVACY_URL, PRICE_FROM, ACCENT])); }
function setup_ok() { $s = load('setup'); return !setup_gaps() && !empty($s['ok']) && $s['state'] === setup_state(); }
function own_page($url) {   // only for addresses from config.php
    $c = curl_init($url); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 4, CURLOPT_TIMEOUT => 12, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'Mozilla/5.0 (setup check)']);
    $t = (string)curl_exec($c); $s = (int)curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c); return [$s, $t];
}
function dns_txt($name) { $o = []; foreach (@dns_get_record($name, DNS_TXT) ?: [] as $r) $o[] = $r['txt'] ?? ''; return $o; }
function run_setup_check() {
    $l = []; $p = function ($ok, $t, $fix) use (&$l) { $l[] = ['ok' => (bool)$ok, 't' => $t, 'fix' => $ok ? '' : $fix]; };
    foreach (setup_gaps() as $g) $p(false, $g, 'Change config.php and upload it again.');
    foreach (['curl', 'mbstring', 'json'] as $x) $p(extension_loaded($x), "PHP extension $x", 'Switch it on in your hosting panel.');
    $p(PHP_VERSION_ID >= 80000, 'PHP ' . PHP_VERSION, 'Choose PHP 8.1 or newer in your hosting panel.');
    if (BASE_URL !== '') {
        [$s, $t] = own_page(BASE_URL . '/draft/?t=example'); $p($s === 200 && strpos($t, e(BUSINESS)) !== false, 'Example draft can be opened', "Answer $s. Is BASE_URL right and the draft folder uploaded?");
        [$s, $t] = own_page(BASE_URL . '/tool/data/setup.php'); $p($s >= 400 && strpos($t, '{') === false, 'Saved data cannot be read from outside', "Answer $s. The data folder is open. Do not continue before this is fixed.");
    }
    if (PRIVACY_URL !== '') { [$s, $t] = own_page(PRIVACY_URL); $p($s === 200 && stripos($t, 'OpenStreetMap') !== false && stripos(html_entity_decode($t), OWNER) !== false, 'Privacy page is online, names you and OpenStreetMap', "Answer $s. Use the text from docs/privacy-section.md."); }
    if (EMAIL !== '' && strpos(EMAIL, '@')) {
        $d = substr(strrchr(EMAIL, '@'), 1);
        $p(count(preg_grep('/^v=spf1/i', dns_txt($d))) === 1, "SPF record for $d", 'Switch on SPF (and DKIM) under "Email Deliverability" in your hosting panel. Without it your emails land in spam.');
        $p((bool)preg_grep('/^v=DMARC1/i', dns_txt("_dmarc.$d")), "DMARC record for $d", "Add a TXT record _dmarc.$d with the value: v=DMARC1; p=none");
    }
    $ok = !array_filter($l, function ($x) { return !$x['ok']; });
    change('setup', function (&$s) use ($ok, $l) { $s = ['ok' => $ok, 'state' => setup_state(), 'at' => date('Y-m-d H:i'), 'points' => $l]; });
    return $ok;
}
