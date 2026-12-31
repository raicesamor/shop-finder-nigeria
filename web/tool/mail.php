<?php
// Who may be written to, the email text, and sending. One email per business, ever.
if (!defined('APP')) { http_response_code(404); exit; }

// A shared company mailbox that names no person, e.g. info@shop.com.ng
function is_company_mailbox($email) {
    return !preg_match(FREEMAIL, $email) && (bool)preg_match('/^(info|contact(us)?|hello|hi|sales|office|enquir(y|ies)|inquir(y|ies)|support|help|reservations?|bookings?|reception|frontdesk|front\.desk|orders?|admin|mail|shop|store|customer(service|care|support)|care|service|team|marketing)\d*@/i', $email);
}
// '' = may be written to; otherwise the reason why not
function not_allowed($id, $b) {
    if ($b['email'] === '') return 'There is no email address.';
    if (blocked($b['email'], $b['host'], $id)) return 'This business does not want to be contacted.';
    if (already_contacted($b['email'], $b['host'], $id)) return 'This business already got an email.';
    if (preg_match('/\.(de|at|ch|eu|uk|fr|it|es|nl)$/i', substr(strrchr($b['email'], '@'), 1))) return 'This address is in another country with other rules.';
    if (!is_company_mailbox($b['email']) && empty($b['agreed'])) return 'This address may belong to a person. They must agree first.';
    return '';
}
function draft_url($b) { return BASE_URL . '/draft/?t=' . $b['token']; }
function email_text($b) {
    $us = OWNER . ' from ' . BUSINESS;
    $t = "Good day,\n\n" . (empty($b['agreed']) ? "my name is $us. I build websites for local businesses in {$b['city']}." : "this is $us. Thank you for letting me send you this.") . "\n\n";
    if ($b['host'] !== '' && $b['clear']) {
        $t .= "I looked at {$b['host']} the way a phone shows it, and noticed:\n\n";
        foreach (array_slice($b['clear'], 0, 3) as $x) $t .= "- $x\n";
        $t .= "\nSo I made a first draft of how a new website for {$b['name']} could look:\n";
    } else $t .= "I could not find a website for {$b['name']}, so I made a first draft of how one could look:\n";
    $t .= draft_url($b) . "\n\nThe draft is free. If you like it, I finish it with your photos and prices, from " . PRICE_FROM . ".\n\nJust reply to this email" . (WHATSAPP !== '' ? ' or write to me on WhatsApp: ' . WHATSAPP : '') . ".\n\nKind regards\n" . OWNER;
    return ["A website draft for {$b['name']}", $t];
}
function email_footer($b) {
    $src = !empty($b['agreed']) ? 'You agreed to this email: ' . $b['agreed'] : 'Where I found your address: ' . $b['source'];
    return "--\n" . OWNER . ' · ' . BUSINESS . "\n" . ADDRESS . "\n" . BASE_URL . "\n\n$src. I use it for this one email only.\nYou do not want this? Delete the draft here and you will not hear from me again:\n" . draft_url($b) . "&stop=1\nPrivacy: " . PRIVACY_URL;
}
function send_plain($to, $subject, $text, $extra = '') {
    $h = 'From: =?UTF-8?B?' . base64_encode(OWNER . ' | ' . BUSINESS) . '?= <' . EMAIL . ">\r\nReply-To: " . EMAIL . "\r\n{$extra}MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64";
    return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', chunk_split(base64_encode(str_replace("\n", "\r\n", str_replace("\r", '', $text)))), $h, '-f' . EMAIL);
}
// Sends one email that the user has read. Returns '' or the reason why it was not sent.
function send_business_email($id, $subject, $text) {
    $b = businesses()[$id] ?? null;
    if (!$b || $b['status'] !== 'ready' || empty($b['token'])) return 'Please press "Next business" first.';
    if (($no = not_allowed($id, $b)) !== '') return $no;
    if ($subject === '' || preg_match('/[\r\n]/', $subject) || mb_strlen($subject) > 150 || trim($text) === '' || mb_strlen($text) > 5000) return 'Subject or text is empty or too long.';
    if (strpos($text, draft_url($b)) === false) return 'The link to the draft is missing from the text.';
    if ($b['host'] !== '') {   // look again right before sending, so that nothing wrong is claimed
        $r = check_website($b['website']);
        if (isset($r['error']) || $r['clear'] !== $b['clear']) { update_business($id, ['status' => 'new']); return 'The website has changed since the check. It will be checked again first.'; }
    }
    // Reserve the place first: two clicks at the same time can never send two emails
    $ok = change('sent', function (&$s) use ($id, $b) {
        $n = 0; foreach ($s as $x) { if ($x['id'] === $id || strcasecmp($x['email'], $b['email']) === 0) return false; if (substr($x['at'], 0, 10) === date('Y-m-d')) $n++; }
        if ($n >= min(15, max(1, MAX_PER_DAY))) return false;
        $s[] = ['at' => date('Y-m-d H:i'), 'id' => $id, 'email' => $b['email'], 'host' => $b['host']]; return true;
    });
    if (!$ok) return 'Daily limit reached, or this business already got an email.';
    $stop = 'List-Unsubscribe: <' . draft_url($b) . "&stop=1>\r\n";
    if (!send_plain($b['email'], $subject, $text . "\n\n" . email_footer($b), $stop)) {
        change('sent', function (&$s) use ($id) { $s = array_values(array_filter($s, function ($x) use ($id) { return $x['id'] !== $id; })); });
        return 'The mail server did not accept the email. Please try again later.';
    }
    update_business($id, ['status' => 'sent', 'sent_at' => date('Y-m-d H:i')]);
    return '';
}
