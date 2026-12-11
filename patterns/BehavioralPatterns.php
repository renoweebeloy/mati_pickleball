<?php
require_once __DIR__ . '/CreationalPatterns.php';

interface CourtPricingStrategy {
    public function calculateTotal(float $hourlyRate, float $openPlayFee, int $hours, int $players): float;
    public function getModeName(): string;
}

class StandardHourlyStrategy implements CourtPricingStrategy {
    public function calculateTotal(float $hourlyRate, float $openPlayFee, int $hours, int $players): float {
        return round($hourlyRate * max(1, $hours), 2);
    }
    public function getModeName(): string { return 'standard_hourly'; }
}

class PeakHourRateStrategy implements CourtPricingStrategy {
    public function calculateTotal(float $hourlyRate, float $openPlayFee, int $hours, int $players): float {
        return round(($hourlyRate + 40.00) * max(1, $hours), 2);
    }
    public function getModeName(): string { return 'peak_hourly'; }
}

class OpenPlayPerHeadStrategy implements CourtPricingStrategy {
    public function calculateTotal(float $hourlyRate, float $openPlayFee, int $hours, int $players): float {
        return round($openPlayFee * max(1, $players), 2);
    }
    public function getModeName(): string { return 'open_play_head'; }
}

class PricingStrategyContext {
    public static function resolve(string $bookingType, string $startTime): CourtPricingStrategy {
        if (stripos($bookingType, 'Open Play') !== false) {
            return new OpenPlayPerHeadStrategy();
        }
        $hour = (int)substr($startTime, 0, 2);
        if ($hour >= 17 && $hour <= 20) {
            return new PeakHourRateStrategy();
        }
        return new StandardHourlyStrategy();
    }
}

interface BookingObserver {
    public function onBookingEvent(string $eventType, array $payload, string $actor): void;
}

class AuditTrailObserver implements BookingObserver {
    public function onBookingEvent(string $eventType, array $payload, string $actor): void {
        $pdo = DatabaseSingleton::getInstance()->getConnection();
        $stmt = $pdo->prepare(
            "INSERT INTO audit_logs (court_id, event_type, reference_code, details, actor_name) VALUES (?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            !empty($payload['court_id']) ? (int)$payload['court_id'] : null,
            $eventType,
            $payload['reference_code'] ?? 'SYSTEM',
            $payload['details'] ?? $eventType,
            $actor
        ]);
    }
}

class NotificationObserver implements BookingObserver {
    public function onBookingEvent(string $eventType, array $payload, string $actor): void {
        if (empty($payload['notify_user_ids']) || !is_array($payload['notify_user_ids'])) return;
        $pdo = DatabaseSingleton::getInstance()->getConnection();
        $stmt = $pdo->prepare(
            "INSERT INTO notifications (user_id, type, title, message, reference_code, is_read)
             VALUES (?, ?, ?, ?, ?, 0)"
        );
        $title = $payload['notify_title'] ?? str_replace('_', ' ', ucfirst(strtolower($eventType)));
        $msg   = $payload['notify_message'] ?? ($payload['details'] ?? $eventType);
        $ref   = $payload['reference_code'] ?? null;
        foreach (array_unique(array_map('intval', $payload['notify_user_ids'])) as $uid) {
            if ($uid > 0) {
                $stmt->execute([$uid, strtolower($eventType), $title, $msg, $ref]);
            }
        }
    }
}

class BookingEventSubject {
    private array $observers = [];

    public function attach(BookingObserver $observer): void {
        $this->observers[] = $observer;
    }

    public function notify(string $eventType, array $payload, string $actor): void {
        foreach ($this->observers as $obs) {
            $obs->onBookingEvent($eventType, $payload, $actor);
        }
    }
}
?>
