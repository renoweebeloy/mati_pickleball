<?php
require_once __DIR__ . '/../patterns/CreationalPatterns.php';
require_once __DIR__ . '/../patterns/StructuralPatterns.php';
require_once __DIR__ . '/../patterns/BehavioralPatterns.php';
require_once __DIR__ . '/Validator.php';

class BookingService {
    private PDO $pdo;
    private CourtBookingFacade $facade;
    private BookingEventSubject $subject;

    public function __construct() {
        $this->pdo     = DatabaseSingleton::getInstance()->getConnection();
        $this->facade  = new CourtBookingFacade();
        $this->subject = new BookingEventSubject();
        $this->subject->attach(new AuditTrailObserver());
        $this->subject->attach(new NotificationObserver());
    }

    private function generateBookingRef(): string {
        $year = date('Y');
        $next = (int)$this->pdo->query("SELECT COALESCE(MAX(booking_id), 0) + 1 FROM bookings")->fetchColumn();
        do {
            $ref = 'PB-' . $year . '-' . str_pad((string)$next, 3, '0', STR_PAD_LEFT);
            $chk = $this->pdo->prepare("SELECT 1 FROM bookings WHERE booking_ref = ? LIMIT 1");
            $chk->execute([$ref]);
            if (!$chk->fetch()) return $ref;
            $next++;
        } while (true);
    }

    private function generateReceiptNo(): string {
        $year = date('Y');
        $count = (int)$this->pdo->query("SELECT COUNT(*) FROM bookings WHERE receipt_no IS NOT NULL")->fetchColumn() + 1;
        do {
            $rcpt = 'RCPT-' . $year . '-' . str_pad((string)$count, 4, '0', STR_PAD_LEFT);
            $chk = $this->pdo->prepare("SELECT 1 FROM bookings WHERE receipt_no = ? LIMIT 1");
            $chk->execute([$rcpt]);
            if (!$chk->fetch()) return $rcpt;
            $count++;
        } while (true);
    }

    public function listBookings(string $role, int $uid): array {
        if ($role === 'admin') {
            $sql = "SELECT b.*, c.court_name, c.barangay, c.barangay_address, c.latitude, c.longitude, c.owner_name,
                           COALESCE(b.walkin_customer_name, u.full_name) AS player_name,
                           COALESCE(b.walkin_customer_phone, u.phone) AS player_phone
                    FROM bookings b
                    INNER JOIN courts c ON b.court_id = c.court_id
                    INNER JOIN users u ON b.user_id = u.user_id
                    ORDER BY b.booking_id DESC LIMIT 200";
            return $this->pdo->query($sql)->fetchAll();
        }

        if ($role === 'owner') {
            $stmt = $this->pdo->prepare(
                "SELECT b.*, c.court_name, c.barangay, c.barangay_address, c.latitude, c.longitude, c.owner_name, c.contact_phone AS court_phone,
                        COALESCE(b.walkin_customer_name, u.full_name) AS player_name,
                        COALESCE(b.walkin_customer_phone, u.phone) AS player_phone,
                        u.email AS player_email
                 FROM bookings b
                 INNER JOIN courts c ON b.court_id = c.court_id
                 INNER JOIN users u ON b.user_id = u.user_id
                 WHERE c.owner_id = ?
                 ORDER BY FIELD(b.status,'Pending','Approved','Completed','Rejected','Cancelled'), b.booking_date ASC, b.start_time ASC"
            );
            $stmt->execute([$uid]);
            return $stmt->fetchAll();
        }

        if ($role === 'player' && $uid > 0) {
            $stmt = $this->pdo->prepare(
                "SELECT b.*, c.court_name, c.barangay, c.barangay_address, c.latitude, c.longitude, c.owner_name, c.contact_phone AS court_phone,
                        (SELECT r.rating FROM court_reviews r WHERE r.court_id = b.court_id AND r.user_id = b.user_id LIMIT 1) AS my_rating
                 FROM bookings b
                 INNER JOIN courts c ON b.court_id = c.court_id
                 WHERE b.user_id = ?
                 ORDER BY b.booking_id DESC"
            );
            $stmt->execute([$uid]);
            return $stmt->fetchAll();
        }

        return [];
    }

    public function createPlayerBooking(int $playerId, string $actor, array $in): array {
        $courtId     = (int)($in['court_id'] ?? 0);
        $courtNumber = max(1, (int)($in['court_number'] ?? 1));
        $bookingType = ($in['booking_type'] ?? '') === 'Open Play Entrance' ? 'Open Play Entrance' : 'Court Rental';
        $date        = trim((string)($in['booking_date'] ?? date('Y-m-d')));
        $startTime   = Validator::normalizeTime((string)($in['start_time'] ?? '08:00'));
        $endTime     = Validator::normalizeTime((string)($in['end_time'] ?? '09:00'));
        $players     = max(1, min(16, (int)($in['players_count'] ?? 4)));
        $payMethod   = in_array($in['payment_method'] ?? '', ['Pay at Venue', 'GCash', 'Maya', 'Bank Transfer'], true)
            ? $in['payment_method'] : 'Pay at Venue';
        $payRef      = trim((string)($in['payment_reference'] ?? ''));

        if ($date < date('Y-m-d')) {
            throw new InvalidArgumentException('Cannot reserve a past date.');
        }
        if (strtotime($endTime) <= strtotime($startTime)) {
            throw new InvalidArgumentException('End time must be after start time.');
        }
        if ($payMethod !== 'Pay at Venue' && $payRef === '') {
            throw new InvalidArgumentException("Please enter your $payMethod payment reference number so the Court Owner can verify it.");
        }

        $cStmt = $this->pdo->prepare("SELECT * FROM courts WHERE court_id = ? LIMIT 1");
        $cStmt->execute([$courtId]);
        $court = $cStmt->fetch();

        if (!$court || $court['approval_status'] !== 'approved') {
            throw new InvalidArgumentException('This court is not available for public booking.');
        }
        if ($this->facade->isClosedOnDate($court, $date)) {
            throw new InvalidArgumentException("This court is closed on the selected date (Closed days: {$court['closed_days']}).");
        }
        if ((int)$court['available_courts'] <= 0 || $court['status'] === 'Full') {
            throw new InvalidArgumentException('This court is currently marked Full / Unavailable.');
        }
        if ($startTime < $court['open_time'] || $endTime > $court['close_time']) {
            $openLbl  = date('g:i A', strtotime($court['open_time']));
            $closeLbl = date('g:i A', strtotime($court['close_time']));
            throw new InvalidArgumentException("Selected time is outside court operating hours ($openLbl – $closeLbl).");
        }
        if ($courtNumber > (int)$court['total_courts']) {
            throw new InvalidArgumentException('Selected court number does not exist at this venue.');
        }
        if ($this->facade->hasConflict($courtId, $courtNumber, $date, $startTime, $endTime)) {
            throw new RuntimeException("Court #$courtNumber is already reserved during that time slot.");
        }
        if ($this->facade->exceedsHourlyCapacity($courtId, (int)$court['available_courts'], $date, $startTime, $endTime)) {
            throw new RuntimeException('All open courts at this venue are booked during that hour.');
        }

        $hours       = max(1, (int)ceil((strtotime($endTime) - strtotime($startTime)) / 3600));
        $strategy    = PricingStrategyContext::resolve($bookingType, $startTime);
        $totalAmount = $strategy->calculateTotal((float)$court['hourly_rate'], (float)$court['open_play_fee'], $hours, $players);
        $ref         = $this->generateBookingRef();
        $remarks     = $payMethod === 'Pay at Venue'
            ? 'Pay at Venue selected — Waiting for Court Owner confirmation.'
            : "$payMethod payment (Ref: $payRef) — Waiting for Court Owner verification.";

        $ins = $this->pdo->prepare(
            "INSERT INTO bookings (
                booking_ref, court_id, user_id, court_number, booking_type, pricing_mode,
                booking_date, start_time, end_time, players_count, total_amount,
                payment_method, payment_reference, payment_status, status, owner_remarks
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Unpaid', 'Pending', ?)"
        );
        $ins->execute([
            $ref, $courtId, $playerId, $courtNumber, $bookingType, $strategy->getModeName(),
            $date, $startTime, $endTime, $players, $totalAmount,
            $payMethod, $payRef !== '' ? $payRef : null, $remarks
        ]);

        $timeLabel = substr($startTime, 0, 5) . '-' . substr($endTime, 0, 5);
        $this->subject->notify('BOOKING_REQUESTED', [
            'court_id'        => $courtId,
            'reference_code'  => $ref,
            'details'         => "New $bookingType ($ref) at {$court['court_name']} Court #$courtNumber on $date ($timeLabel) — ₱$totalAmount via $payMethod.",
            'notify_user_ids' => [(int)$court['owner_id']],
            'notify_title'    => 'New Player Booking Request',
            'notify_message'  => "$actor booked {$court['court_name']} (Court #$courtNumber) on $date ($timeLabel) — ₱" . number_format($totalAmount, 2) . " ($payMethod)."
        ], $actor);

        return [
            'booking_ref' => $ref,
            'total_amount'=> $totalAmount,
            'message'     => "Reservation $ref submitted for {$court['court_name']} (Court #$courtNumber). Total: ₱" . number_format($totalAmount, 2) . " ($payMethod)."
        ];
    }

    public function createWalkInBooking(int $ownerId, string $actor, array $in): array {
        $courtId     = (int)($in['court_id'] ?? 0);
        $courtNumber = max(1, (int)($in['court_number'] ?? 1));
        $date        = trim((string)($in['booking_date'] ?? date('Y-m-d')));
        $startTime   = Validator::normalizeTime((string)($in['start_time'] ?? date('H:00')));
        $endTime     = Validator::normalizeTime((string)($in['end_time'] ?? date('H:00', strtotime('+1 hour'))));
        $custName    = trim((string)($in['customer_name'] ?? ''));
        $custPhone   = Validator::validatePhPhone((string)($in['customer_phone'] ?? ''), false);
        $players     = max(1, min(16, (int)($in['players_count'] ?? 4)));
        $payMethod   = in_array($in['payment_method'] ?? '', ['Pay at Venue', 'GCash', 'Maya', 'Bank Transfer'], true)
            ? $in['payment_method'] : 'Pay at Venue';

        if ($custName === '') {
            throw new InvalidArgumentException('Walk-in customer name is required.');
        }
        if (strtotime($endTime) <= strtotime($startTime)) {
            throw new InvalidArgumentException('End time must be after start time.');
        }

        $cStmt = $this->pdo->prepare("SELECT * FROM courts WHERE court_id = ? AND owner_id = ? LIMIT 1");
        $cStmt->execute([$courtId, $ownerId]);
        $court = $cStmt->fetch();
        if (!$court) {
            throw new DomainException('Forbidden: You can only record walk-ins for your own courts.');
        }
        if ($this->facade->hasConflict($courtId, $courtNumber, $date, $startTime, $endTime)) {
            throw new RuntimeException("Court #$courtNumber already has a booking in that slot.");
        }

        $hours       = max(1, (int)ceil((strtotime($endTime) - strtotime($startTime)) / 3600));
        $strategy    = PricingStrategyContext::resolve('Court Rental', $startTime);
        $totalAmount = $strategy->calculateTotal((float)$court['hourly_rate'], (float)$court['open_play_fee'], $hours, $players);
        $ref         = $this->generateBookingRef();
        $rcpt        = $this->generateReceiptNo();

        $ins = $this->pdo->prepare(
            "INSERT INTO bookings (
                booking_ref, receipt_no, court_id, user_id, court_number, booking_type, pricing_mode,
                booking_date, start_time, end_time, players_count, total_amount,
                payment_method, payment_reference, payment_status, paid_at, status,
                walkin_customer_name, walkin_customer_phone, owner_remarks
             ) VALUES (?, ?, ?, ?, ?, 'Walk-In Rental', ?, ?, ?, ?, ?, ?, ?, 'WALKIN-DESK', 'Paid', NOW(), 'Approved', ?, ?, 'Walk-in customer paid at venue desk.')"
        );
        $ins->execute([
            $ref, $rcpt, $courtId, $ownerId, $courtNumber, $strategy->getModeName(),
            $date, $startTime, $endTime, $players, $totalAmount,
            $payMethod, $custName, $custPhone
        ]);

        $this->subject->notify('WALKIN_BOOKING_RECORDED', [
            'court_id'       => $courtId,
            'reference_code' => $ref,
            'details'        => "Recorded walk-in '$custName' at {$court['court_name']} Court #$courtNumber ($date, Receipt $rcpt, ₱$totalAmount Paid)."
        ], $actor);

        return [
            'booking_ref' => $ref,
            'receipt_no'  => $rcpt,
            'message'     => "Walk-in booking $ref recorded & paid! Official Receipt: $rcpt."
        ];
    }

    public function ownerProcessBooking(int $bookingId, int $ownerId, string $actor, array $in): array {
        $bStmt = $this->pdo->prepare(
            "SELECT b.*, c.court_name, c.owner_id, c.owner_name, u.full_name AS player_name
             FROM bookings b
             INNER JOIN courts c ON b.court_id = c.court_id
             INNER JOIN users u ON b.user_id = u.user_id
             WHERE b.booking_id = ? LIMIT 1"
        );
        $bStmt->execute([$bookingId]);
        $booking = $bStmt->fetch();
        if (!$booking) throw new RuntimeException('Booking not found.');

        if ((int)$booking['owner_id'] !== $ownerId) {
            throw new DomainException('Forbidden: Only the owning Court Owner can process this reservation.');
        }

        $newStatus = trim((string)($in['status'] ?? ''));
        $remarks   = trim((string)($in['owner_remarks'] ?? ''));
        if (!in_array($newStatus, ['Approved', 'Rejected', 'Cancelled', 'Completed'], true)) {
            throw new InvalidArgumentException('Invalid booking status.');
        }

        $payStatus = $booking['payment_status'];
        $receiptNo = $booking['receipt_no'];
        $paidAt    = $booking['paid_at'];

        if ($newStatus === 'Approved' || $newStatus === 'Completed') {
            $payStatus = 'Paid';
            if (empty($receiptNo)) $receiptNo = $this->generateReceiptNo();
            if (empty($paidAt)) $paidAt = date('Y-m-d H:i:s');
        } elseif ($newStatus === 'Rejected' || $newStatus === 'Cancelled') {
            $payStatus = ($booking['payment_status'] === 'Paid') ? 'Refunded' : 'Unpaid';
        }

        $defaultRemark = match ($newStatus) {
            'Approved'  => "Approved & Paid ({$booking['payment_method']}). Receipt $receiptNo issued. Court #{$booking['court_number']} is ready.",
            'Completed' => "Session completed. Thank you for playing at {$booking['court_name']}!",
            'Rejected'  => "Declined by Court Owner.",
            default     => "Cancelled by Court Owner."
        };
        $finalRemark = $remarks !== '' ? $remarks : $defaultRemark;

        $this->pdo->prepare(
            "UPDATE bookings SET status = ?, payment_status = ?, receipt_no = ?, paid_at = ?, owner_remarks = ? WHERE booking_id = ?"
        )->execute([$newStatus, $payStatus, $receiptNo, $paidAt, $finalRemark, $bookingId]);

        $notifyTitle = match ($newStatus) {
            'Approved'  => 'Booking Approved & Receipt Ready!',
            'Completed' => 'Game Completed — Leave a Review',
            'Rejected'  => 'Booking Declined by Court Owner',
            default     => 'Booking Cancelled by Court Owner'
        };
        $notifyMsg = match ($newStatus) {
            'Approved'  => "{$booking['owner_name']} approved your reservation {$booking['booking_ref']} at {$booking['court_name']} (Court #{$booking['court_number']}). Official Receipt: $receiptNo.",
            'Completed' => "Your game ({$booking['booking_ref']}) at {$booking['court_name']} is complete. You can now rate the court!",
            'Rejected'  => "{$booking['owner_name']} declined reservation {$booking['booking_ref']} at {$booking['court_name']}. Remarks: $finalRemark",
            default     => "{$booking['owner_name']} cancelled reservation {$booking['booking_ref']}. Remarks: $finalRemark"
        };

        $notifyIds = ((int)$booking['user_id'] !== $ownerId) ? [(int)$booking['user_id']] : [];
        $this->subject->notify('BOOKING_' . strtoupper($newStatus), [
            'court_id'        => $booking['court_id'],
            'reference_code'  => $booking['booking_ref'],
            'details'         => "{$booking['booking_ref']} marked $newStatus at {$booking['court_name']} (Payment: $payStatus" . ($receiptNo ? ", Receipt: $receiptNo" : "") . ").",
            'notify_user_ids' => $notifyIds,
            'notify_title'    => $notifyTitle,
            'notify_message'  => $notifyMsg
        ], $actor);

        return [
            'receipt_no' => $receiptNo,
            'message'    => "Booking {$booking['booking_ref']} marked as $newStatus" . ($receiptNo ? " (Receipt: $receiptNo)" : "") . "."
        ];
    }

    public function playerCancelBooking(int $bookingId, int $playerId, string $actor, string $reason = ''): array {
        $bStmt = $this->pdo->prepare(
            "SELECT b.*, c.court_name, c.owner_id
             FROM bookings b INNER JOIN courts c ON b.court_id = c.court_id
             WHERE b.booking_id = ? LIMIT 1"
        );
        $bStmt->execute([$bookingId]);
        $booking = $bStmt->fetch();
        if (!$booking) throw new RuntimeException('Booking not found.');

        if ((int)$booking['user_id'] !== $playerId) {
            throw new DomainException('Forbidden: You can only cancel your own reservations.');
        }
        if (!in_array($booking['status'], ['Pending', 'Approved'], true)) {
            throw new InvalidArgumentException('This booking can no longer be cancelled.');
        }

        // Prevent cancelling after game start time has already passed
        $startTs = strtotime($booking['booking_date'] . ' ' . $booking['start_time']);
        if ($booking['status'] === 'Approved' && $startTs < time()) {
            throw new InvalidArgumentException('Cannot cancel an approved booking whose start time has already passed.');
        }

        $cleanReason = trim($reason) !== '' ? trim($reason) : 'Player changed plans';
        $payStatus   = ($booking['payment_status'] === 'Paid') ? 'Refunded' : 'Unpaid';
        $remark      = "Cancelled by player ($cleanReason)";

        $this->pdo->prepare(
            "UPDATE bookings SET status = 'Cancelled', payment_status = ?, cancel_reason = ?, owner_remarks = ? WHERE booking_id = ?"
        )->execute([$payStatus, $cleanReason, $remark, $bookingId]);

        $this->subject->notify('BOOKING_CANCELLED_BY_PLAYER', [
            'court_id'        => $booking['court_id'],
            'reference_code'  => $booking['booking_ref'],
            'details'         => "$actor cancelled booking {$booking['booking_ref']} at {$booking['court_name']} ($cleanReason).",
            'notify_user_ids' => [(int)$booking['owner_id']],
            'notify_title'    => 'Player Cancelled Reservation',
            'notify_message'  => "$actor cancelled booking {$booking['booking_ref']} at {$booking['court_name']} (Court #{$booking['court_number']} on {$booking['booking_date']}). Reason: $cleanReason."
        ], $actor);

        return ['message' => "Booking {$booking['booking_ref']} has been cancelled. The time slot is now released."];
    }
}
?>
