<?php
/**
 * Official 26 Barangays of the City of Mati, Davao Oriental.
 */
class MatiBarangays {
    public static function all(): array {
        return [
            ['name' => 'Badas', 'full' => 'Barangay Badas, City of Mati, Davao Oriental', 'lat' => 6.9125, 'lng' => 126.2580],
            ['name' => 'Bobon', 'full' => 'Barangay Bobon, City of Mati, Davao Oriental', 'lat' => 6.8660, 'lng' => 126.2830],
            ['name' => 'Buso', 'full' => 'Barangay Buso, City of Mati, Davao Oriental', 'lat' => 6.9920, 'lng' => 126.2410],
            ['name' => 'Cabuaya', 'full' => 'Barangay Cabuaya, City of Mati, Davao Oriental', 'lat' => 6.7220, 'lng' => 126.2220],
            ['name' => 'Central', 'full' => 'Barangay Central (Poblacion), City of Mati, Davao Oriental', 'lat' => 6.9551, 'lng' => 126.2166],
            ['name' => 'Culian', 'full' => 'Barangay Culian, City of Mati, Davao Oriental', 'lat' => 7.0320, 'lng' => 126.2450],
            ['name' => 'Dahican', 'full' => 'Barangay Dahican, City of Mati, Davao Oriental', 'lat' => 6.9355, 'lng' => 126.2630],
            ['name' => 'Danao', 'full' => 'Barangay Danao, City of Mati, Davao Oriental', 'lat' => 6.9680, 'lng' => 126.1850],
            ['name' => 'Dawan', 'full' => 'Barangay Dawan, City of Mati, Davao Oriental', 'lat' => 6.9190, 'lng' => 126.1590],
            ['name' => 'Don Enrique Lopez', 'full' => 'Barangay Don Enrique Lopez, City of Mati, Davao Oriental', 'lat' => 6.9880, 'lng' => 126.2080],
            ['name' => 'Don Martin Marundan', 'full' => 'Barangay Don Martin Marundan, City of Mati, Davao Oriental', 'lat' => 6.9608, 'lng' => 126.2645],
            ['name' => 'Don Salvador Lopez, Sr.', 'full' => 'Barangay Don Salvador Lopez, Sr., City of Mati, Davao Oriental', 'lat' => 7.0480, 'lng' => 126.2050],
            ['name' => 'Langka', 'full' => 'Barangay Langka, City of Mati, Davao Oriental', 'lat' => 6.9050, 'lng' => 126.1920],
            ['name' => 'Lawigan', 'full' => 'Barangay Lawigan, City of Mati, Davao Oriental', 'lat' => 6.8190, 'lng' => 126.2980],
            ['name' => 'Libudon', 'full' => 'Barangay Libudon, City of Mati, Davao Oriental', 'lat' => 6.9520, 'lng' => 126.1780],
            ['name' => 'Luban', 'full' => 'Barangay Luban, City of Mati, Davao Oriental', 'lat' => 6.6780, 'lng' => 126.2120],
            ['name' => 'Macambol', 'full' => 'Barangay Macambol, City of Mati, Davao Oriental', 'lat' => 6.7740, 'lng' => 126.2010],
            ['name' => 'Mamali', 'full' => 'Barangay Mamali, City of Mati, Davao Oriental', 'lat' => 6.8850, 'lng' => 126.2240],
            ['name' => 'Matiao', 'full' => 'Barangay Matiao, City of Mati, Davao Oriental', 'lat' => 6.9510, 'lng' => 126.2090],
            ['name' => 'Mayo', 'full' => 'Barangay Mayo, City of Mati, Davao Oriental', 'lat' => 7.0150, 'lng' => 126.2780],
            ['name' => 'Sainz', 'full' => 'Barangay Sainz, City of Mati, Davao Oriental', 'lat' => 6.9586, 'lng' => 126.2199],
            ['name' => 'Sanghay', 'full' => 'Barangay Sanghay, City of Mati, Davao Oriental', 'lat' => 6.9420, 'lng' => 126.1880],
            ['name' => 'Tagabakid', 'full' => 'Barangay Tagabakid, City of Mati, Davao Oriental', 'lat' => 7.0220, 'lng' => 126.2620],
            ['name' => 'Tagbinonga', 'full' => 'Barangay Tagbinonga, City of Mati, Davao Oriental', 'lat' => 6.7540, 'lng' => 126.2160],
            ['name' => 'Taguibo', 'full' => 'Barangay Taguibo, City of Mati, Davao Oriental', 'lat' => 7.0410, 'lng' => 126.2290],
            ['name' => 'Tamisan', 'full' => 'Barangay Tamisan, City of Mati, Davao Oriental', 'lat' => 6.8420, 'lng' => 126.2890],
        ];
    }

    public static function detectFromAddress(string $address, string $explicitBarangay = ''): string {
        $all = self::all();
        if ($explicitBarangay !== '') {
            foreach ($all as $b) {
                if (strcasecmp($b['name'], trim($explicitBarangay)) === 0) return $b['name'];
            }
        }
        $lower = strtolower($address);
        usort($all, fn($a, $b) => strlen($b['name']) <=> strlen($a['name']));
        foreach ($all as $b) {
            if (strpos($lower, strtolower($b['name'])) !== false) return $b['name'];
        }
        if (strpos($lower, 'poblacion') !== false || strpos($lower, 'madang') !== false || strpos($lower, 'bilawan') !== false) return 'Central';
        if (strpos($lower, 'martinez') !== false || strpos($lower, 'guang-guang') !== false || strpos($lower, 'bangunay') !== false) return 'Dahican';
        if (strpos($lower, 'kapayas') !== false || strpos($lower, 'capayas') !== false || strpos($lower, 'sudlon') !== false) return 'Matiao';
        if (strpos($lower, 'menzi') !== false || strpos($lower, 'a57') !== false || strpos($lower, 'marundan') !== false) return 'Don Martin Marundan';
        return 'Central';
    }

    public static function getCoordinates(string $barangayName): array {
        foreach (self::all() as $b) {
            if (strcasecmp($b['name'], trim($barangayName)) === 0) {
                return ['latitude' => $b['lat'], 'longitude' => $b['lng'], 'display' => $b['full']];
            }
        }
        return ['latitude' => MATI_DEFAULT_LAT, 'longitude' => MATI_DEFAULT_LNG, 'display' => MATI_CITY_NAME];
    }
}
?>
