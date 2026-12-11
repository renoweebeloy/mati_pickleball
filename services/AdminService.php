<?php
require_once __DIR__ . '/../patterns/CreationalPatterns.php';
require_once __DIR__ . '/../patterns/StructuralPatterns.php';
require_once __DIR__ . '/../patterns/BehavioralPatterns.php';
require_once __DIR__ . '/Validator.php';
require_once __DIR__ . '/CourtService.php';
require_once __DIR__ . '/../config/MatiBarangays.php';

class AdminService {
    private PDO $pdo;
    private MapDirectionsAdapter $geo;
    private CourtService $courtService;
    private BookingEventSubject $subject;

    public function __construct() {
        $this->pdo          = DatabaseSingleton::getInstance()->getConnection();
        $this->geo          = new MapDirectionsAdapter();
        $this->courtService = new CourtService();
        $this->subject      = new BookingEventSubject();
        $this->subject->attach(new AuditTrailObserver());
        $this->subject->attach(new NotificationObserver());
    }

    private function generateOwnerCode(): string {
        $codes = $this->pdo->query("SELECT owner_code FROM users WHERE owner_code IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
        $max = 0;
        foreach ($codes as $c) {
            if (preg_match('/OWN-(\d+)/', (string)$c, $m)) $max = max($max, (int)$m[1]);
        }
        $next = $max + 1;
        do {
            $cand = 'OWN-' . str_pad((string)$next, 2, '0', STR_PAD_LEFT);
            $chk = $this->pdo->prepare("SELECT 1 FROM users WHERE owner_code = ? LIMIT 1");
            $chk->execute([$cand]);
            if (!$chk->fetch()) return $cand;
            $next++;
        } while (true);
    }

    /**
     * System Admin creates a brand-new Court Owner account + their initial verified court.
     */
    public function createCourtOwnerAccount(int $adminId, string $actor, array $in): array {
        $ownerName = trim((string)($in['owner_name'] ?? ''));
        $email     = trim((string)($in['email'] ?? ''));
        $password  = (string)($in['password'] ?? '');
        $phone     = Validator::validatePhPhone((string)($in['phone'] ?? ''), true);

        $courtName = trim((string)($in['court_name'] ?? ''));
        $address   = trim((string)($in['barangay_address'] ?? ''));
        $barangay  = MatiBarangays::detectFromAddress($address, (string)($in['barangay'] ?? ''));
        $surface   = trim((string)($in['surface_type'] ?? 'Covered Acrylic Court')) ?: 'Covered Acrylic Court';
        $total     = max(1, min(30, (int)($in['total_courts'] ?? 2)));
        $hourly    = max(0, (float)($in['hourly_rate'] ?? 180));
        $openFee   = max(0, (float)($in['open_play_fee'] ?? 100));
        $openTime  = Validator::normalizeTime((string)($in['open_time'] ?? '08:00'), '08:00:00');
        $closeTime = Validator::normalizeTime((string)($in['close_time'] ?? '22:00'), '22:00:00');
        $closed    = Validator::normalizeClosedDays($in['closed_days'] ?? 'None');
        $amenities = Validator::normalizeAmenities($in['amenities'] ?? 'LED Lights,Parking,Drinking Water');

        if ($ownerName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            throw new InvalidArgumentException('Unique Court Owner Name, valid email, and password (min 6 chars) are required.');
        }
        if ($courtName === '' || $address === '') {
            throw new InvalidArgumentException('Initial Court Name and Barangay / Address in Mati City are required.');
        }

        // Enforce unique email & unique owner_name (acts as business primary key)
        $chkEmail = $this->pdo->prepare("SELECT user_id FROM users WHERE email = ? LIMIT 1");
        $chkEmail->execute([$email]);
        if ($chkEmail->fetch()) {
            throw new RuntimeException('That email address is already registered.');
        }

        $chkOwner = $this->pdo->prepare("SELECT user_id FROM users WHERE LOWER(owner_name) = LOWER(?) LIMIT 1");
        $chkOwner->execute([$ownerName]);
        if ($chkOwner->fetch()) {
            throw new RuntimeException("Court Owner Name '$ownerName' already exists. Owner names must be unique.");
        }

        $lat = isset($in['latitude']) && $in['latitude'] !== '' ? (float)$in['latitude'] : null;
        $lng = isset($in['longitude']) && $in['longitude'] !== '' ? (float)$in['longitude'] : null;
        if ($lat !== null && $lng !== null) {
            if (!$this->geo->isWithinMatiCity($lat, $lng)) {
                throw new InvalidArgumentException('Pinpointed court location must be inside the City of Mati, Davao Oriental.');
            }
        } else {
            $coords = $this->geo->geocodeAddress($address, $barangay);
            $lat = $coords['latitude'];
            $lng = $coords['longitude'];
        }

        $ownerCode = $this->generateOwnerCode();
        $courtCode = $this->courtService->generateUniqueCourtCode();
        $hash      = password_hash($password, PASSWORD_BCRYPT);

        $this->pdo->beginTransaction();
        try {
            $uStmt = $this->pdo->prepare(
                "INSERT INTO users (owner_code, owner_name, full_name, email, password_hash, role, account_status, phone, skill_level)
                 VALUES (?, ?, ?, ?, ?, 'owner', 'active', ?, 'All Levels')"
            );
            $uStmt->execute([$ownerCode, $ownerName, $ownerName, $email, $hash, $phone]);
            $newOwnerId = (int)$this->pdo->lastInsertId();

            $cStmt = $this->pdo->prepare(
                "INSERT INTO courts (
                    owner_id, owner_name, court_code, court_name, barangay, barangay_address,
                    contact_phone, latitude, longitude, surface_type, amenities,
                    total_courts, available_courts, hourly_rate, open_play_fee,
                    open_time, close_time, closed_days, approval_status, status, updated_by
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'approved', 'Open', ?)"
            );
            $cStmt->execute([
                $newOwnerId, $ownerName, $courtCode, $courtName, $barangay, $address,
                $phone, $lat, $lng, $surface, $amenities,
                $total, $total, $hourly, $openFee,
                $openTime, $closeTime, $closed, $adminId
            ]);
            $newCourtId = (int)$this->pdo->lastInsertId();

            $this->pdo->prepare(
                "INSERT INTO court_photos (court_id, file_path, caption, is_cover, uploaded_by) VALUES (?, ?, ?, 1, ?)"
            )->execute([$newCourtId, 'uploads/courts/court_indoor_1.jpg', $courtName . ' Main Court', $adminId]);

            $this->subject->notify('ADMIN_CREATED_OWNER_ACCOUNT', [
                'court_id'        => $newCourtId,
                'reference_code'  => $ownerCode,
                'details'         => "Admin created Court Owner '$ownerName' ($ownerCode) and published initial venue '$courtName' ($courtCode, Brgy. $barangay).",
                'notify_user_ids' => [$newOwnerId],
                'notify_title'    => 'Welcome to MatiPickle Court Owner Portal',
                'notify_message'  => "Your Court Owner account ($ownerCode) and initial court '$courtName' ($courtCode) are now active and live!"
            ], $actor);

            $this->pdo->commit();
            return [
                'owner_id'   => $newOwnerId,
                'owner_code' => $ownerCode,
                'court_id'   => $newCourtId,
                'court_code' => $courtCode,
                'message'    => "Court Owner '$ownerName' ($ownerCode) & court '$courtName' ($courtCode) created and published live!"
            ];
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function updateUserStatus(int $targetUserId, string $newStatus, int $adminId, string $actor): array {
        if ($targetUserId === $adminId) {
            throw new InvalidArgumentException('You cannot change your own Admin account status.');
        }
        if (!in_array($newStatus, ['active', 'suspended', 'declined'], true)) {
            throw new InvalidArgumentException('Invalid account status.');
        }
        $uStmt = $this->pdo->prepare("SELECT user_id, full_name, role FROM users WHERE user_id = ? LIMIT 1");
        $uStmt->execute([$targetUserId]);
        $user = $uStmt->fetch();
        if (!$user || $user['role'] === 'admin') {
            throw new InvalidArgumentException('Target user cannot be modified.');
        }
        $this->pdo->prepare("UPDATE users SET account_status = ? WHERE user_id = ?")->execute([$newStatus, $targetUserId]);
        $this->subject->notify('ADMIN_USER_STATUS_CHANGED', [
            'court_id'        => null,
            'reference_code'  => 'USR-' . $targetUserId,
            'details'         => "Admin changed {$user['full_name']} ({$user['role']}) status to " . strtoupper($newStatus) . ".",
            'notify_user_ids' => [$targetUserId],
            'notify_title'    => 'Account Status Updated',
            'notify_message'  => "Your MatiPickle account status was set to " . ucfirst($newStatus) . " by the System Admin."
        ], $actor);
        return ['message' => "{$user['full_name']} status updated to " . ucfirst($newStatus) . "."];
    }

    public function getPlatformStats(): array {
        $pendingCourts  = (int)$this->pdo->query("SELECT COUNT(*) FROM courts WHERE approval_status = 'pending'")->fetchColumn();
        $activeOwners   = (int)$this->pdo->query("SELECT COUNT(*) FROM users WHERE role = 'owner' AND account_status = 'active'")->fetchColumn();
        $liveCourts     = (int)$this->pdo->query("SELECT COUNT(*) FROM courts WHERE approval_status = 'approved'")->fetchColumn();
        $totalPlayers   = (int)$this->pdo->query("SELECT COUNT(*) FROM users WHERE role = 'player'")->fetchColumn();
        $totalBookings  = (int)$this->pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn();
        $paidVolume     = (float)$this->pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM bookings WHERE payment_status = 'Paid'")->fetchColumn();
        $byBarangay     = $this->pdo->query(
            "SELECT barangay, COUNT(*) AS courts_count, SUM(total_courts) AS playable_units
             FROM courts WHERE approval_status = 'approved'
             GROUP BY barangay ORDER BY courts_count DESC, barangay ASC"
        )->fetchAll();

        return [
            'pending_approvals' => $pendingCourts,
            'accepted_owners'   => $activeOwners,
            'live_courts'       => $liveCourts,
            'total_players'     => $totalPlayers,
            'total_bookings'    => $totalBookings,
            'paid_volume'       => $paidVolume,
            'by_barangay'       => $byBarangay
        ];
    }
}
?>
