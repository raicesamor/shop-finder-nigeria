<?php
// Checks a public website the way a customer on a phone would see it. Only clear, provable points may go into an email.
if (!defined('APP')) { http_response_code(404); exit; }

function same_site($url, $host) { $h = url_host($url); return $h === $host || substr($h, -strlen($host) - 1) === ".$host"; }
function full_url($href, $base) {
    $href = html_entity_decode($href);
    if (preg_match('#^https?://#i', $href)) return $href;
    $p = parse_url($base); if (strpos($href, '//') === 0) return $p['scheme'] . ':' . $href;
    $root = $p['scheme'] . '://' . $p['host'];
    return ($href[0] ?? '') === '/' ? $root . $href : $root . preg_replace('#/[^/]*$#', '/', $p['path'] ?? '/') . $href;
}
function find_emails($html) {
    $out = []; $t = html_entity_decode(strip_tags(str_replace('<', ' <', preg_replace('#<(script|style)\b.*?</\1>#is', '', $html) ?? '')));
    $t = preg_replace('/\s*[(\[{]\s*at\s*[)\]}]\s*/i', '@', $t); $t = preg_replace('/\s*[(\[{]\s*dot\s*[)\]}]\s*/i', '.', $t);
    if (preg_match_all('/mailto:([^"\'?> ]+)/i', $html, $m)) foreach ($m[1] as $x) $out[] = rawurldecode($x);
    if (preg_match_all('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $t, $m)) $out = array_merge($out, $m[0]);
    $out = array_map(function ($x) { return strtolower(trim($x, " .;,")); }, $out);
    return array_values(array_unique(array_filter($out, function ($x) {
        return filter_var($x, FILTER_VALIDATE_EMAIL) && !preg_match('/\.(png|jpe?g|gif|webp|svg)$|example\.|sentry|wixpress|@2x|domain\.com$|yourdomain|^(user|name|you|your|test|email|someone|noreply|no-reply)@/i', $x);
    })));
}
// own = the shop's domain, free = Gmail and the like, other = another company (e.g. the web designer)
function email_kind($email, $host) {
    $d = substr(strrchr($email, '@'), 1);
    if ($host !== '' && ($d === $host || substr($d, -strlen($host) - 1) === ".$host")) return 'own';
    return preg_match(FREEMAIL, $email) ? 'free' : 'other';
}

function check_website($website) {
    $host = url_host($website);
    if (!preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $host)) return ['error' => 'This is not a valid address.'];
    $page = fetch(preg_match('#^https?://#i', $website) ? $website : "http://$website") ?? fetch("https://www.$host") ?? fetch("https://$host");
    if (!$page || $page['status'] !== 200 || strlen($page['body']) < 300) return ['error' => 'The website could not be opened.'];
    $html = $page['body']; $base = $page['url'];
    if (!same_site($base, $host)) { if (preg_match(PLATFORMS, url_host($base))) return ['error' => 'The address leads to a social media page.']; $host = url_host($base); }
    if (preg_match('/just a moment\.\.\.|cf-chl|captcha|account (has been )?suspended|domain (is )?for sale|parked|coming soon|under construction/i', mb_substr($html, 0, 20000))) return ['error' => 'Only a placeholder or a security check is shown.'];

    // http and https
    $tls = fetch("https://$host", 8) ?? fetch("https://www.$host", 8); $tls_ok = $tls && $tls['status'] < 400;
    $plain = fetch("http://$host", 8, false); $upgraded = strpos($base, 'https://') === 0 || ($plain && stripos($plain['next'], 'https://') === 0);

    // Contact page for the email address
    $emails = find_emails($html);
    if (preg_match_all('#<a\b[^>]*href=["\']?([^"\' >]+)[^>]*>(.*?)</a>#is', $html, $m, PREG_SET_ORDER)) foreach ($m as $a) {
        if (!preg_match('/contact|about|reach/i', $a[1] . strip_tags($a[2]))) continue;
        $u = full_url($a[1], $base); if (!same_site($u, $host) || $u === $base) continue;
        if ($c = fetch($u, 8)) $emails = array_values(array_unique(array_merge($emails, find_emails($c['body'])))); break;
    }
    $emails = array_values(array_filter($emails, function ($x) use ($host) { return email_kind($x, $host) !== 'other'; }));
    usort($emails, function ($a, $b) use ($host) { return (email_kind($a, $host) === 'own' ? 0 : 1) <=> (email_kind($b, $host) === 'own' ? 0 : 1); });

    $text = html_entity_decode(strip_tags(preg_replace('#<(script|style)\b.*?</\1>#is', '', $html) ?? ''));
    $mobile = (bool)preg_match('/<meta[^>]+name=["\']?viewport/i', $html); $redirects = (bool)preg_match('/isMobile|navigator\.userAgent.{0,600}location/is', $html);
    $frames = (bool)preg_match('/<frameset|<frame\s/i', $html); $flash = (bool)preg_match('/<(embed|object)\b[^>]*\.swf/i', $html);
    $year = null; if (preg_match_all('/(?:©|copyright)[^0-9]{0,25}((?:19|20)\d\d)(?:\s*[-–]\s*((?:19|20)\d\d))?/iu', $text, $m, PREG_SET_ORDER)) foreach ($m as $x) $year = max($year ?? 0, (int)(($x[2] ?? '') ?: $x[1]));
    $tap = (bool)preg_match('#href=["\']?(tel:|https?://(wa\.me|api\.whatsapp\.com))#i', $html); $title = preg_match('#<title[^>]*>([^<]*)#i', $html, $m) ? trim(html_entity_decode($m[1])) : '';
    $desc = (bool)preg_match('/<meta[^>]+name=["\']?description["\']?[^>]+content=["\'][^"\']{20,}/i', $html);

    // points, maximum, clear enough for an email?, text for the tool, sentence for the email
    $F = [
        ['Works on phones', $mobile ? 30 : 0, 30, !$mobile && !$redirects, $mobile ? 'Set up for phones.' : 'Not set up for phones.', 'On a phone the page appears in desktop size, so visitors have to zoom and swipe.'],
        ['Secure connection', $tls_ok && $upgraded ? 25 : ($tls_ok ? 12 : 0), 25, !($tls_ok && $upgraded), $tls_ok ? ($upgraded ? 'Opens securely (https).' : 'https works, but the page opens without it.') : 'No secure connection (https).', 'The page opens without a secure connection, so browsers mark it as "Not secure".'],
        ['Modern build', $frames || $flash ? 0 : 15, 15, $frames || $flash, $frames ? 'Built with frames.' : ($flash ? 'Uses Flash.' : 'Nothing outdated found.'), $flash ? 'Part of the page uses Flash, which no browser has shown since 2021.' : 'The page is built with frames, an old technique that phones and Google handle badly.'],
        ['Up to date', $year !== null && $year < (int)date('Y') - 2 ? 0 : 10, 10, $year !== null && $year < (int)date('Y') - 2, $year ? "Copyright year on the page: $year." : 'No year found.', "The page still says © $year, which makes it look abandoned."],
        ['One tap to call or WhatsApp', $tap ? 10 : 0, 10, false, $tap ? 'Phone or WhatsApp link found.' : 'No phone or WhatsApp link in the code (phones sometimes add one).', ''],
        ['Google preview', ($title !== '' ? 5 : 0) + ($desc ? 5 : 0), 10, false, ($title !== '' ? 'Title found' : 'No title') . ($desc ? ', description found.' : ', no description.'), ''],
    ];
    return ['host' => $host, 'url' => $base, 'score' => array_sum(array_column($F, 1)), 'findings' => $F, 'clear' => array_values(array_column(array_filter($F, function ($f) { return $f[3]; }), 5)), 'emails' => $emails];
}
