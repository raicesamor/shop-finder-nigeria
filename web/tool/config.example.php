<?php
// Copy this file to config.php and fill it in. config.php stays out of Git.
// Never write passwords here. You choose your password in the browser on the first visit.

// --- Your business ---
const BUSINESS = '';   // e.g. 'Example Web Studio'
const OWNER    = '';   // your full name
const ADDRESS  = '';   // e.g. '1 Example Street, Ikeja, Lagos'
const EMAIL    = '';   // on your own domain, e.g. 'hello@example.com.ng' (not Gmail or Yahoo)
const WHATSAPP = '';   // optional, shown in your emails, e.g. '+234 800 000 0000'

// --- Your website ---
const BASE_URL    = '';   // where you uploaded the "web" folder, no / at the end, e.g. 'https://example.com.ng'
const PRIVACY_URL = '';   // full address of your privacy page

// --- Your offer (shown under the draft and in the email) ---
const PRICE_FROM = '';          // e.g. '₦000,000'
const ACCENT     = '';          // your colour, light enough for black text, e.g. '#ffb52e'

// --- Where to search: city => [latitude, longitude, radius in km] ---
const COUNTRY      = 'Nigeria';
const COUNTRY_CODE = '234';
const TIMEZONE     = 'Africa/Lagos';
const CITIES = [
    'Lagos'         => [6.5244, 3.3792, 20],
    'Abuja'         => [9.0579, 7.4951, 18],
    'Ibadan'        => [7.3775, 3.9470, 14],
    'Port Harcourt' => [4.8156, 7.0498, 14],
    'Kano'          => [12.0022, 8.5920, 14],
    'Benin City'    => [6.3350, 5.6037, 12],
    'Enugu'         => [6.4584, 7.5464, 12],
    'Abeokuta'      => [7.1475, 3.3619, 10],
    'Kaduna'        => [10.5105, 7.4165, 12],
    'Jos'           => [9.8965, 8.8583, 10],
    'Uyo'           => [5.0377, 7.9128, 10],
    'Calabar'       => [4.9757, 8.3417, 10],
    'Owerri'        => [5.4836, 7.0333, 10],
    'Warri'         => [5.5167, 5.7500, 10],
    'Ilorin'        => [8.4966, 4.5421, 10],
    'Akure'         => [7.2571, 5.2058, 8],
    'Onitsha'       => [6.1498, 6.7857, 8],
    'Aba'           => [5.1066, 7.3667, 8],
];

// --- Limits ---
const MAX_PER_DAY = 15;   // 1 to 15. You read every email before it goes out.

// --- First visit only ---
const SETUP_CODE = '';    // make up a code, 10+ characters. Empty it again once your password is set.
