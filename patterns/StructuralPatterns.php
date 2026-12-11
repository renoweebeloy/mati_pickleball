<?php
require_once __DIR__ . '/CreationalPatterns.php';
require_once __DIR__ . '/../config/MatiBarangays.php';

interface GeoNavigationTarget {
    public function geocodeAddress(string $address, string $barangay = ''): array;
    public function isWithinMatiCity(float $lat, float $lng): bool;
    public function buildDirections(float $fromLat, float $fromLng, float $toLat, float $toLng, string $destinationName): array;
}

class OpenStreetMapClient {
    public function queryNominatim(string $q): ?array {
        $viewbox = MATI_MIN_LNG . ',' . MATI_MAX_LAT . ',' . MATI_MAX_LNG . ',' . MATI_MIN_LAT;
        $url = NOMINATIM_API_URL . '?format=json&limit=1&bounded=1&viewbox=' . urlencode($viewbox) . '&q=' . urlencode($q);

        if (function_exists('curl_init')) {
            try {
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT        => 4,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_HTTPHEADER     => ['User-Agent: MatiPickle-Web-Platform/2.0']
                ]);
                $raw = curl_exec($ch);
                curl_close($ch);
                if ($raw) {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) return $decoded;
                }
            } catch (Throwable $e) {
                return null;
            }
        }
        return null;
    }
}

class MapDirectionsAdapter implements GeoNavigationTarget {
    private OpenStreetMapClient $client;

    public function __construct() {
        $this->client = new OpenStreetMapClient();
    }

    public function isWithinMatiCity(float $lat, float $lng): bool {
        return ($lat >= MATI_MIN_LAT && $lat <= MATI_MAX_LAT && $lng >= MATI_MIN_LNG && $lng <= MATI_MAX_LNG);
    }

    public function geocodeAddress(string $address, string $barangay = ''): array {
        $detectedBarangay = MatiBarangays::detectFromAddress($address, $barangay);
        $query = stripos($address, 'mati') === false ? $address . ', City of Mati, Davao Oriental, Philippines' : $address;
        $res = $this->client->queryNominatim($query);
        if (!empty($res[0]['lat']) && !empty($res[0]['lon'])) {
            $lat = (float)$res[0]['lat'];
            $lng = (float)$res[0]['lon'];
            if ($this->isWithinMatiCity($lat, $lng)) {
                return [
                    'latitude'  => $lat,
                    'longitude' => $lng,
                    'barangay'  => $detectedBarangay,
                    'display'   => $res[0]['display_name']
                ];
            }
        }
        $fallback = MatiBarangays::getCoordinates($detectedBarangay);
        return [
            'latitude'  => $fallback['latitude'],
            'longitude' => $fallback['longitude'],
            'barangay'  => $detectedBarangay,
            'display'   => $fallback['display']
        ];
    }

    public function buildDirections(float $fromLat, float $fromLng, float $toLat, float $toLng, string $destinationName): array {
        $googleMapsUrl = sprintf(
            'https://www.google.com/maps/dir/?api=1&origin=%F,%F&destination=%F,%F&travelmode=driving',
            $fromLat, $fromLng, $toLat, $toLng
        );
        $osrmUrl = sprintf('%s%F,%F;%F,%F?overview=full&geometries=geojson&steps=true', OSRM_ROUTE_API_URL, $fromLng, $fromLat, $toLng, $toLat);
        return [
            'destination'     => $destinationName,
            'google_maps_url' => $googleMapsUrl,
            'osrm_api_url'    => $osrmUrl
        ];
    }
}

class CourtBookingFacade {
    private PDO $pdo;

    public function __construct() {
        $this->pdo = DatabaseSingleton::getInstance()->getConnection();
    }

    public function isClosedOnDate(array $court, string $date): bool {
        if (in_array($court['status'] ?? 'Open', ['Maintenance', 'Closed'], true)) {
            return true;
        }
        $closedRaw = trim((string)($court['closed_days'] ?? 'None'));
        if ($closedRaw === '' || strcasecmp($closedRaw, 'None') === 0) {
            return false;
        }
        $dayShort = date('D', strtotime($date));
        $days = array_map('trim', explode(',', $closedRaw));
        foreach ($days as $d) {
            if (strcasecmp($d, $dayShort) === 0) return true;
        }
        return false;
    }

    public function getCourtScheduleSlots(int $courtId, string $date): array {
        $cStmt = $this->pdo->prepare("SELECT * FROM courts WHERE court_id = ? LIMIT 1");
        $cStmt->execute([$courtId]);
        $court = $cStmt->fetch();
        if (!$court) return [];

        $bStmt = $this->pdo->prepare(
            "SELECT court_number, start_time, end_time, status, booking_type
             FROM bookings
             WHERE court_id = ? AND booking_date = ? AND status IN ('Pending', 'Approved')"
        );
        $bStmt->execute([$courtId, $date]);
        $bookings = $bStmt->fetchAll();

        $openHour      = (int)substr($court['open_time'], 0, 2);
        $closeHour     = (int)substr($court['close_time'], 0, 2);
        $closeMin      = (int)substr($court['close_time'], 3, 2);
        if ($closeHour <= $openHour) $closeHour = 23;
        if ($closeHour === 23 && $closeMin >= 55) $closeHour = 24;

        $totalCourts   = max(1, (int)$court['total_courts']);
        $availCourts   = min($totalCourts, max(0, (int)$court['available_courts']));
        $closedOnDate  = $this->isClosedOnDate($court, $date);
        $isOperational = (!$closedOnDate && $court['approval_status'] === 'approved' && $availCourts > 0 && $court['status'] !== 'Full');

        $isToday = ($date === date('Y-m-d'));
        $nowHour = (int)date('H');

        $slots = [];
        for ($h = $openHour; $h < $closeHour; $h++) {
            $slotStart = sprintf('%02d:00:00', $h);
            $slotEnd   = ($h + 1 === 24) ? '23:59:00' : sprintf('%02d:00:00', $h + 1);
            $labelEnd  = ($h + 1 === 24) ? '12:00 AM' : date('g:i A', strtotime($slotEnd));
            $label     = date('g:i A', strtotime($slotStart)) . ' - ' . $labelEnd;

            $busyNums = [];
            foreach ($bookings as $b) {
                if ($b['start_time'] < $slotEnd && $b['end_time'] > $slotStart) {
                    $busyNums[(int)$b['court_number']] = true;
                }
            }

            $isPastSlot = ($isToday && $h < $nowHour);
            $freeCourtNums = [];
            if ($isOperational && !$isPastSlot) {
                for ($cn = 1; $cn <= $totalCourts; $cn++) {
                    if (!isset($busyNums[$cn]) && count($freeCourtNums) < $availCourts) {
                        $freeCourtNums[] = $cn;
                    }
                }
            }

            $slots[] = [
                'start_time'      => $slotStart,
                'end_time'        => $slotEnd,
                'label'           => $label,
                'free_courts'     => count($freeCourtNums),
                'free_court_nums' => $freeCourtNums,
                'booked_courts'   => count($busyNums),
                'total_courts'    => $totalCourts,
                'is_available'    => count($freeCourtNums) > 0,
                'is_past'         => $isPastSlot,
                'is_peak'         => ($h >= 17 && $h <= 20)
            ];
        }
        return $slots;
    }

    public function hasConflict(int $courtId, int $courtNumber, string $date, string $startTime, string $endTime, ?int $excludeBookingId = null): bool {
        $sql = "SELECT COUNT(*) FROM bookings
                WHERE court_id = ? AND court_number = ? AND booking_date = ?
                  AND status IN ('Pending', 'Approved')
                  AND start_time < ? AND end_time > ?";
        $params = [$courtId, $courtNumber, $date, $endTime, $startTime];
        if ($excludeBookingId !== null) {
            $sql .= " AND booking_id != ?";
            $params[] = $excludeBookingId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return ((int)$stmt->fetchColumn()) > 0;
    }

    public function exceedsHourlyCapacity(int $courtId, int $availableCourts, string $date, string $startTime, string $endTime): bool {
        $startH = (int)substr($startTime, 0, 2);
        $endH   = (int)ceil((strtotime($endTime) - strtotime('00:00:00')) / 3600);
        if ($endH <= $startH) $endH = $startH + 1;
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(DISTINCT court_number) FROM bookings
             WHERE court_id = ? AND booking_date = ?
               AND status IN ('Pending', 'Approved')
               AND start_time < ? AND end_time > ?"
        );
        for ($h = $startH; $h < $endH; $h++) {
            $s = sprintf('%02d:00:00', $h);
            $e = ($h + 1 >= 24) ? '23:59:00' : sprintf('%02d:00:00', $h + 1);
            $stmt->execute([$courtId, $date, $e, $s]);
            if ((int)$stmt->fetchColumn() >= $availableCourts) {
                return true;
            }
        }
        return false;
    }
}
?>
