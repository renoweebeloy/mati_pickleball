<?php
date_default_timezone_set('Asia/Manila');

$env = static function (string $key, $default) {
    $val = getenv($key);
    if ($val === false || trim((string)$val) === '') {
        $val = $_ENV[$key] ?? $_SERVER[$key] ?? '';
    }
    $val = trim((string)$val);
    return $val !== '' ? $val : $default;
};

define('DB_HOST', $env('DB_HOST', 'gateway01.ap-northeast-1.prod.aws.tidbcloud.com'));
define('DB_USER', $env('DB_USER', '3k7UJKthWqCsUtU.root'));
define('DB_PASS', $env('DB_PASS', 'bG9tSxK72NVfFVtK'));
define('DB_NAME', $env('DB_NAME', 'mati_pickleball'));
define('DB_PORT', (int)$env('DB_PORT', 4000));

// Auto-detect TLS/SSL CA certificate for TiDB Cloud on Vercel/Linux
$caCandidates = [
    '/etc/pki/tls/certs/ca-bundle.crt',
    '/etc/ssl/certs/ca-bundle.crt',
    '/etc/ssl/certs/ca-certificates.crt',
];
if (function_exists('openssl_get_cert_locations')) {
    $locs = openssl_get_cert_locations();
    if (!empty($locs['default_cert_file'])) {
        $caCandidates[] = $locs['default_cert_file'];
    }
}
$detectedCa = '';
foreach ($caCandidates as $caPath) {
    if (is_file($caPath)) {
        $detectedCa = $caPath;
        break;
    }
}
define('DB_SSL_CA', $env('DB_SSL_CA', $detectedCa));
unset($env, $caCandidates, $locs, $detectedCa, $caPath);

define('PICKLE_API_KEY', 'MPB-MATI-2026-KEY99');

define('MATI_CITY_NAME', 'City of Mati, Davao Oriental');
define('MATI_DEFAULT_LAT', 6.9551);
define('MATI_DEFAULT_LNG', 126.2166);
// Full City of Mati geographic bounding box covering all 26 barangays
define('MATI_MIN_LAT', 6.6200);
define('MATI_MAX_LAT', 7.1200);
define('MATI_MIN_LNG', 126.0500);
define('MATI_MAX_LNG', 126.4200);

define('GOOGLE_MAP_LIST_URL', 'https://maps.app.goo.gl/gxroZyMPSykUKZ156');
define('NOMINATIM_API_URL', 'https://nominatim.openstreetmap.org/search');
define('OSRM_ROUTE_API_URL', 'https://router.project-osrm.org/route/v1/driving/');
?>