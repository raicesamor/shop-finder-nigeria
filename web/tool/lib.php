<?php
// Storage, login helpers and safe fetching of public websites.
if (!defined('APP')) { http_response_code(404); exit; }

// Trades: OpenStreetMap tag => trade shown in the tool
const TRADES = [
    'amenity=restaurant' => 'Restaurant', 'amenity=fast_food' => 'Restaurant', 'amenity=cafe' => 'Restaurant',
    'tourism=hotel' => 'Hotel', 'tourism=guest_house' => 'Hotel',
    'shop=clothes' => 'Fashion', 'shop=boutique' => 'Fashion', 'shop=tailor' => 'Fashion', 'shop=shoes' => 'Fashion', 'shop=fashion_accessories' => 'Fashion', 'shop=fabric' => 'Fashion',
    'shop=hairdresser' => 'Beauty', 'shop=beauty' => 'Beauty', 'shop=cosmetics' => 'Beauty', 'shop=massage' => 'Beauty',
    'shop=bakery' => 'Bakery', 'shop=pastry' => 'Bakery', 'shop=confectionery' => 'Bakery',
    'shop=furniture' => 'Shop', 'shop=florist' => 'Shop', 'shop=electronics' => 'Shop', 'shop=photo' => 'Shop', 'shop=gift' => 'Shop', 'shop=interior_decoration' => 'Shop', 'shop=jewelry' => 'Shop',
];
const STATUS = ['sent' => 'Sent, no reply yet', 'replied' => 'Replied', 'offer' => 'Wants an offer', 'won' => 'Customer', 'no' => 'Not interested (never contact again)', 'bounced' => 'Email did not arrive'];
const DRAFT_DAYS = 90;    // how long a website draft stays online
const LEAD_DAYS  = 180;   // businesses you never contacted are deleted after this
// Pages on these sites do not count as a website of their own
const PLATFORMS = '/(^|\.)(facebook|fb|instagram|twitter|x|tiktok|linkedin|youtube|booking|tripadvisor|jumia|jiji|google|goo|wa|whatsapp|linktr|hotels|expedia|agoda|yelp|bit|foursquare|vconnect|business)\.(com|ng|me|ee|gl|ly|site|page)(\.ng)?$/i';
const FREEMAIL = '/@(gmail|googlemail|yahoo|ymail|rocketmail|hotmail|outlook|live|icloud|aol|gmx|proton|protonmail|zoho|mail)\.[a-z.]+$/i';

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function url_host($u) { return preg_replace('/^www\./', '', strtolower((string)parse_url(preg_match('#^https?://#i', $u) ? $u : "http://$u", PHP_URL_HOST))); }

// ---- Storage: PHP files that show nothing when opened in a browser, whatever the web server ----
const GUARD = "<?php http_response_code(404); exit; ?>\n";
function data_file($n) { return __DIR__ . "/data/$n.php"; }
function load($n, $fresh = false) {
    static $seen = [];
    if ($fresh || !isset($seen[$n])) { $t = (string)@file_get_contents(data_file($n)); $seen[$n] = json_decode(substr($t, strlen(GUARD)), true) ?: []; }
    return $seen[$n];
}
// Change a file under a lock. $f gets the data by reference; its return value is passed on.
function change($n, callable $f) {
    $l = fopen(data_file("lock_$n"), 'c'); flock($l, LOCK_EX);
    $d = load($n, true); $r = $f($d); $j = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    $tmp = data_file("tmp_$n");
    if ($j === false || file_put_contents($tmp, GUARD . $j) !== strlen(GUARD . $j)) { flock($l, LOCK_UN); throw new RuntimeException('Could not save. Is the disk full or the data folder read-only?'); }
    @chmod($tmp, 0600); rename($tmp, data_file($n)); load($n, true); flock($l, LOCK_UN); fclose($l);
    return $r;
}
function businesses() { return load('businesses'); }
function update_business($id, array $set) { change('businesses', function (&$d) use ($id, $set) { if (isset($d[$id])) $d[$id] = $set + $d[$id]; }); }
function blocked($email, $host = '', $id = '') {
    $b = load('blocked');
    foreach ([$email, $host, $id] as $x) if ($x !== '' && isset($b[strtolower($x)])) return true;
    return false;
}
function block(...$what) { change('blocked', function (&$b) use ($what) { foreach ($what as $x) if ((string)$x !== '') $b[strtolower($x)] = date('Y-m-d'); }); }
function sent_today() { $n = 0; foreach (load('sent') as $s) if (substr($s['at'], 0, 10) === date('Y-m-d')) $n++; return $n; }
function already_contacted($email, $host, $id) {
    foreach (load('sent') as $s) if ($s['id'] === $id || strcasecmp($s['email'], $email) === 0 || ($host !== '' && $s['host'] === $host)) return true;
    return false;
}
function wa_number($p) { $d = preg_replace('/\D/', '', $p); if (strpos($d, '00') === 0) $d = substr($d, 2); return ($d[0] ?? '') === '0' ? COUNTRY_CODE . substr($d, 1) : $d; }

// ---- Login throttle ----
function too_many_attempts() { return count(array_filter(load('attempts'), function ($t) { return $t > time() - 900; })) >= 5; }
function note_attempt() { change('attempts', function (&$a) { $a = array_values(array_filter($a, function ($t) { return $t > time() - 900; })); $a[] = time(); }); }

// ---- Fetch public pages only, never internal addresses ----
function public_ip($ip) {
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) return false;
    return !(filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && (ip2long($ip) & 0xFFC00000) === (ip2long('100.64.0.0') & 0xFFC00000));
}
function fetch($url, $timeout = 10, $follow = true) {
    for ($hop = 0; $hop < 6; $hop++) {   // follow redirects by hand, so that every hop is checked
        $p = parse_url($url); $host = $p['host'] ?? ''; $scheme = strtolower($p['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || $host === '' || (isset($p['port']) && !in_array($p['port'], [80, 443], true))) return null;
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
        if (!public_ip($ip)) return null;
        $body = ''; $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RESOLVE => ["$host:80:$ip", "$host:443:$ip"], CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36', CURLOPT_HTTPHEADER => ['Accept: text/html,*/*;q=0.8', 'Accept-Language: en'],
            CURLOPT_WRITEFUNCTION => function ($c, $t) use (&$body) { $body .= $t; return strlen($body) > 3000000 ? 0 : strlen($t); }]);
        curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $next = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL); $err = curl_errno($ch); curl_close($ch);
        if ($code === 0 || ($err && $err !== CURLE_WRITE_ERROR)) return null;
        if (!$follow || $next === '') { if (!preg_match('//u', $body)) $body = mb_convert_encoding($body, 'UTF-8', 'Windows-1252'); return ['status' => $code, 'body' => $body, 'url' => $url, 'next' => $next]; }
        $url = $next;
    }
    return null;
}
