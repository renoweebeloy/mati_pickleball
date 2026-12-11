<?php
date_default_timezone_set('Asia/Manila');

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'mati_pickleball');
define('DB_PORT', 3306);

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
