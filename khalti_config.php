<?php
/*=============================================================
 *  KHALTI PAYMENT CONFIGURATION
 *  
 *  Add your keys here from:
 *    Sandbox  → https://test-admin.khalti.com
 *    Live     → https://admin.khalti.com
 *=============================================================*/

// ── Environment: 'sandbox' or 'live' ──
define('KHALTI_ENVIRONMENT', 'sandbox');

// ── Your Secret Key (live_secret_key from dashboard) ──
define('KHALTI_SECRET_KEY', 'e35fae7fcc2044819dd028076e74a5d6');

// ── Your Public Key (live_public_key from dashboard) ──
define('KHALTI_PUBLIC_KEY', 'e1896f1a95be4a419fe6c4b727bf3dfd');

// ── API Base URL (auto-set based on environment) ──
if (KHALTI_ENVIRONMENT === 'sandbox') {
    define('KHALTI_BASE_URL', 'https://dev.khalti.com/api/v2');
} else {
    define('KHALTI_BASE_URL', 'https://khalti.com/api/v2');
}

// ── Your website URL (used in payment requests) ──
define('KHALTI_WEBSITE_URL', 'http://localhost/php%20pro');

/*
 *  SANDBOX TEST CREDENTIALS:
 *  ─────────────────────────
 *  Test Khalti IDs : 9800000000 to 9800000005
 *  Test MPIN       : 1111
 *  Test OTP        : 987654
 */
