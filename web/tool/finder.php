<?php
// Finds businesses in OpenStreetMap (© OpenStreetMap contributors, ODbL)
if (!defined('APP')) { http_response_code(404); exit; }
const OVERPASS = ['https://overpass-api.de/api/interpreter', 'https://overpass.private.coffee/api/interpreter'];

function overpass_query($city) {
    [$lat, $lon, $km] = CITIES[$city]; $dy = $km / 111; $dx = $km / (111 * cos(deg2rad($lat)));
    $by = []; foreach (array_keys(TRADES) as $t) { [$k, $v] = explode('=', $t); $by[$k][] = $v; }
    $q = ''; foreach ($by as $k => $v) $q .= "nwr[\"$k\"~\"^(" . implode('|', $v) . ")$\"][\"name\"][!\"brand\"];";
    return sprintf('[out:json][timeout:50][bbox:%.4F,%.4F,%.4F,%.4F];(%s);out tags;', $lat - $dy, $lon - $dx, $lat + $dy, $lon + $dx, $q);
}
// Returns a list of tag sets, or null if the map service is busy
function search_city($city, &$why) {
    $why = [];
    foreach ([0, 1] as $round) foreach (OVERPASS as $ep) {
        if ($round) sleep(6);
        $ch = curl_init($ep);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['data' => overpass_query($city)]), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 55, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_USERAGENT => 'LocalShopFinder/1.0 (+' . BASE_URL . ')']);
        $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        $j = $raw ? json_decode($raw, true) : null;
        if ($code === 200 && isset($j['elements']) && empty($j['remark'])) return array_map(function ($x) { return $x['tags'] ?? []; }, $j['elements']);
        $why[] = parse_url($ep, PHP_URL_HOST) . ' ' . ($code ?: 'no answer');
    }
    return null;
}
function trade_of($t) { foreach (TRADES as $k => $n) { [$a, $b] = explode('=', $k); if (($t[$a] ?? '') === $b) return $n; } return 'Shop'; }
function business_id($name, $street, $city, $host) { return $host !== '' ? $host : 'b' . substr(sha1(mb_strtolower("$name|$street|$city")), 0, 12); }

// Adds one business. Returns its id, or '' if there is no way to reach it or it must not be contacted.
function add_business($b) {
    $host = $b['website'] !== '' ? url_host($b['website']) : '';
    if ($host === '' || preg_match(PLATFORMS, $host)) { $b['social'] = $host !== '' ? $b['website'] : ''; $b['website'] = $host = ''; }
    $b['email'] = filter_var($b['email'], FILTER_VALIDATE_EMAIL) ? strtolower($b['email']) : '';
    if (trim($b['name']) === '' || ($host === '' && $b['email'] === '')) return '';
    $id = business_id($b['name'], $b['street'], $b['city'], $host);
    if (blocked($b['email'], $host, $id) || ($b['email'] !== '' && already_contacted($b['email'], $host, $id))) return '';
    return change('businesses', function (&$d) use ($b, $id, $host) {
        if (isset($d[$id])) return '';
        foreach ($d as $x) if ($b['email'] !== '' && $x['email'] === $b['email']) return '';
        $d[$id] = $b + ['host' => $host, 'status' => $host === '' ? 'ready' : 'new', 'score' => null, 'clear' => [], 'found' => date('Y-m-d')];
        return $id;
    });
}
function import_city($city, $tags) {
    change('businesses', function (&$d) { $old = date('Y-m-d', time() - LEAD_DAYS * 86400); $d = array_filter($d, function ($b) use ($old) { return $b['found'] > $old || in_array($b['status'], array_keys(STATUS), true); }); });
    $n = 0;
    foreach ($tags as $t) {
        $g = function (...$k) use ($t) { foreach ($k as $x) if (!empty($t[$x])) return trim(explode(';', $t[$x])[0]); return ''; };
        if (add_business(['name' => mb_substr($g('name'), 0, 80), 'trade' => trade_of($t), 'street' => trim($g('addr:housenumber') . ' ' . $g('addr:street')), 'city' => $city, 'website' => $g('website', 'contact:website'), 'email' => $g('email', 'contact:email'), 'source' => 'OpenStreetMap']) !== '') $n++;
    }
    return $n;
}
// Checks waiting websites for a few seconds. The browser calls this again until nothing is left.
function check_waiting($seconds = 12) {
    $end = time() + $seconds;
    foreach (businesses() as $id => $b) {
        if ($b['status'] !== 'new') continue;
        if (time() >= $end) break;
        $r = check_website($b['website']);
        if (isset($r['error'])) $set = ['status' => 'unusable', 'why' => $r['error']];
        else {
            $email = $r['emails'][0] ?? ($b['email'] !== '' && email_kind($b['email'], $r['host']) !== 'other' ? $b['email'] : '');
            $on_site = $email !== '' && in_array($email, $r['emails'], true);
            $why = $r['score'] >= 70 ? 'Website is already good.' : (count($r['clear']) < 2 ? 'Too few clear points.' : ($email === '' ? 'No email address found.' : ''));
            $set = ['status' => $why === '' ? 'ready' : 'unusable', 'why' => $why, 'score' => $r['score'], 'clear' => $r['clear'], 'email' => $email, 'source' => $on_site ? 'your website' : $b['source']];
        }
        update_business($id, $set);
    }
    $left = 0; foreach (businesses() as $b) if ($b['status'] === 'new') $left++;
    return $left;
}
