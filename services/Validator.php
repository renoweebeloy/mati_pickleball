<?php
class Validator {
    public static function validatePhPhone(string $phone, bool $required = true): ?string {
        $clean = trim($phone);
        if ($clean === '') {
            if ($required) {
                throw new InvalidArgumentException('Contact number is required (11 digits starting with 09).');
            }
            return null;
        }
        if (preg_match('/[^0-9]/', $clean)) {
            throw new InvalidArgumentException('Contact number must contain digits only (no letters, spaces, or symbols).');
        }
        if (!preg_match('/^09\d{9}$/', $clean)) {
            throw new InvalidArgumentException('Contact number must be exactly 11 digits starting with 09 (e.g., 09171234567).');
        }
        return $clean;
    }

    public static function normalizeTime(string $t, string $fallback = '08:00:00'): string {
        $t = trim($t);
        if ($t === '') return $fallback;
        if (preg_match('/^\d{2}:\d{2}$/', $t)) return $t . ':00';
        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $t)) return $t;
        return $fallback;
    }

    public static function normalizeClosedDays($input): string {
        $valid = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        if (is_array($input)) {
            $days = array_values(array_intersect($valid, array_map('trim', $input)));
            return empty($days) ? 'None' : implode(',', $days);
        }
        $str = trim((string)$input);
        if ($str === '' || strcasecmp($str, 'None') === 0) return 'None';
        $parts = array_map('trim', explode(',', $str));
        $days = array_values(array_intersect($valid, $parts));
        return empty($days) ? 'None' : implode(',', $days);
    }

    public static function normalizeAmenities($input): string {
        if (is_array($input)) {
            $clean = array_values(array_filter(array_map('trim', $input), fn($v) => $v !== ''));
            return empty($clean) ? 'LED Lights,Parking' : implode(',', array_slice($clean, 0, 12));
        }
        $str = trim((string)$input);
        return $str === '' ? 'LED Lights,Parking' : mb_substr($str, 0, 250);
    }
}
?>
