<?php
require_once __DIR__ . '/../patterns/CreationalPatterns.php';
require_once __DIR__ . '/../patterns/StructuralPatterns.php';
require_once __DIR__ . '/../patterns/BehavioralPatterns.php';
require_once __DIR__ . '/Validator.php';
require_once __DIR__ . '/NotificationService.php';
require_once __DIR__ . '/../config/MatiBarangays.php';

class CourtService {
    private PDO $pdo;
    private CourtBookingFacade $facade;
    private MapDirectionsAdapter $geo;
    private NotificationService $notif;
    private BookingEventSubject $subject;

    public function __construct() {
        $this->pdo     = DatabaseSingleton::getInstance()->getConnection();
        $this->facade  = new CourtBookingFacade();
        $this->geo     = new MapDirectionsAdapter();
        $this->notif   = new NotificationService();
        $this->subject = new BookingEventSubject();
        $this->subject->attach(new AuditTrailObserver());
        $this->subject->attach(new NotificationObserver());
    }

    public function generateUniqueCourtCode(): string {
        $stmt = $this->pdo->query("SELECT court_code FROM courts");
        $codes = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $max = 0;
        foreach ($codes as $c) {
            if (preg_match('/MPB-(\d+)/', (string)$c, $m)) {
                $max = max($max, (int)$m[1]);
            }
        }
        $next = $max + 1;
        do {
            $candidate = 'MPB-' . str_pad((string)$next, 2, '0', STR_PAD_LEFT);
            $chk = $this->pdo->prepare("SELECT 1 FROM courts WHERE court_code = ? LIMIT 1");
            $chk->execute([$candidate]);
            if (!$chk->fetch()) return $candidate;
            $next++;
        } while (true);
    }

    public function computeLiveStatus(array $court, int $activeBookedNow): array {
        $todayShort = date('D');
        $nowTime    = date('H:i:s');
        $closedRaw  = trim((string)($court['closed_days'] ?? 'None'));
        $closedDays = ($closedRaw === '' || strcasecmp($closedRaw, 'None') === 0)
            ? []
            : array_map('trim', explode(',', $closedRaw));

        $opensStr  = date('g:i A', strtotime($court['open_time']));
        $closesStr = ($court['close_time'] === '23:59:00') ? '12:00 AM' : date('g:i A', strtotime($court['close_time']));

        if ($court['approval_status'] === 'pending') {
            return ['code' => 'Pending', 'label' => 'Pending Admin Approval', 'short' => 'Pending', 'pin_color' => '#eab308', 'free_now' => 0, 'closes_at' => $closesStr, 'opens_at' => $opensStr];
        }
        if ($court['approval_status'] === 'declined') {
            return ['code' => 'Declined', 'label' => 'Declined by Admin', 'short' => 'Declined', 'pin_color' => '#94a3b8', 'free_now' => 0, 'closes_at' => $closesStr, 'opens_at' => $opensStr];
        }
        if ($court['status'] === 'Maintenance') {
            return ['code' => 'Maintenance', 'label' => 'Under Maintenance', 'short' => 'Maintenance', 'pin_color' => '#64748b', 'free_now' => 0, 'closes_at' => $closesStr, 'opens_at' => $opensStr];
        }
        if ($court['status'] === 'Closed') {
            return ['code' => 'Closed', 'label' => "Temporarily Closed • Opens $opensStr", 'short' => 'Closed', 'pin_color' => '#dc2626', 'free_now' => 0, 'closes_at' => $closesStr, 'opens_at' => $opensStr];
        }
        foreach ($closedDays as $d) {
            if (strcasecmp($d, $todayShort) === 0) {
                return ['code' => 'Closed', 'label' => "Closed Today ($closedRaw)", 'short' => 'Closed Today', 'pin_color' => '#dc2626', 'free_now' => 0, 'closes_at' => $closesStr, 'opens_at' => $opensStr];
            }
        }
        if ($nowTime < $court['open_time'] || $nowTime >= $court['close_time']) {
            return ['code' => 'Closed', 'label' => "Closed Now • Hours $opensStr – $closesStr", 'short' => 'Closed', 'pin_color' => '#dc2626', 'free_now' => 0, 'closes_at' => $closesStr, 'opens_at' => $opensStr];
        }

        $operational = min((int)$court['total_courts'], max(0, (int)$court['available_courts']));
        $freeNow     = max(0, $operational - $activeBookedNow);

        if ($freeNow === 0 || $court['status'] === 'Full') {
            return ['code' => 'Full', 'label' => "Full / Fully Booked • Closes $closesStr", 'short' => 'Full', 'pin_color' => '#dc2626', 'free_now' => 0, 'closes_at' => $closesStr, 'opens_at' => $opensStr];
        }
        $occ = $operational > 0 ? ($activeBookedNow / $operational) : 1.0;
        if ($court['status'] === 'Busy' || $occ >= 0.5) {
            return ['code' => 'Busy', 'label' => "Busy ($freeNow/$operational free) • Closes $closesStr", 'short' => 'Busy', 'pin_color' => '#f59e0b', 'free_now' => $freeNow, 'closes_at' => $closesStr, 'opens_at' => $opensStr];
        }
        return ['code' => 'Open', 'label' => "Open ($freeNow/$operational free) • Closes $closesStr", 'short' => 'Open', 'pin_color' => '#16a34a', 'free_now' => $freeNow, 'closes_at' => $closesStr, 'opens_at' => $opensStr];
    }

    public function listCourts(string $scope, string $role, int $userId, string $date): array {
        if ($scope === 'manage' && $role === 'owner') {
            $stmt = $this->pdo->prepare(
                "SELECT c.*, COALESCE(NULLIF(u.owner_name, ''), u.full_name) AS owner_display_name,
                        u.owner_code, u.email AS owner_email, u.phone AS owner_phone, u.account_status AS owner_status
                 FROM courts c
                 INNER JOIN users u ON c.owner_id = u.user_id
                 WHERE c.owner_id = ?
                 ORDER BY FIELD(c.approval_status,'pending','approved','declined'), c.court_id DESC"
            );
            $stmt->execute([$userId]);
            $rows = $stmt->fetchAll();
        } elseif ($scope === 'manage' && $role === 'admin') {
            $rows = $this->pdo->query(
                "SELECT c.*, COALESCE(NULLIF(u.owner_name, ''), u.full_name) AS owner_display_name,
                        u.owner_code, u.email AS owner_email, u.phone AS owner_phone, u.account_status AS owner_status
                 FROM courts c
                 INNER JOIN users u ON c.owner_id = u.user_id
                 ORDER BY FIELD(c.approval_status,'pending','approved','declined'), c.court_id DESC"
            )->fetchAll();
        } else {
            $stmt = $this->pdo->prepare(
                "SELECT c.*, COALESCE(NULLIF(u.owner_name, ''), u.full_name) AS owner_display_name, u.owner_code
                 FROM courts c
                 INNER JOIN users u ON c.owner_id = u.user_id
                 WHERE c.approval_status = 'approved' AND u.account_status = 'active'
                   AND c.latitude BETWEEN ? AND ?
                   AND c.longitude BETWEEN ? AND ?
                 ORDER BY c.court_id ASC"
            );
            $stmt->execute([MATI_MIN_LAT, MATI_MAX_LAT, MATI_MIN_LNG, MATI_MAX_LNG]);
            $rows = $stmt->fetchAll();
        }

        // Favorites for logged-in player
        $favMap = [];
        if ($userId > 0 && $role === 'player') {
            $fStmt = $this->pdo->prepare("SELECT court_id FROM favorite_courts WHERE user_id = ?");
            $fStmt->execute([$userId]);
            foreach ($fStmt->fetchAll(PDO::FETCH_COLUMN) as $fid) {
                $favMap[(int)$fid] = true;
            }
        }

        $photoStmt = $this->pdo->prepare(
            "SELECT photo_id, file_path, caption, is_cover FROM court_photos WHERE court_id = ? ORDER BY is_cover DESC, photo_id ASC"
        );
        $nowDate = date('Y-m-d');
        $nowTime = date('H:i:s');
        $activeNowStmt = $this->pdo->prepare(
            "SELECT COUNT(DISTINCT court_number) FROM bookings
             WHERE court_id = ? AND booking_date = ? AND status IN ('Pending','Approved')
               AND start_time <= ? AND end_time > ?"
        );
        $todayBookingsStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM bookings WHERE court_id = ? AND booking_date = ? AND status IN ('Pending','Approved')"
        );

        foreach ($rows as &$r) {
            $cid = (int)$r['court_id'];
            $r['owner_name'] = $r['owner_name'] ?: $r['owner_display_name'];
            $r['slots']      = $this->facade->getCourtScheduleSlots($cid, $date);
            $r['directions'] = $this->geo->buildDirections(MATI_DEFAULT_LAT, MATI_DEFAULT_LNG, (float)$r['latitude'], (float)$r['longitude'], $r['court_name']);

            $activeNowStmt->execute([$cid, $nowDate, $nowTime, $nowTime]);
            $activeNow = (int)$activeNowStmt->fetchColumn();
            $todayBookingsStmt->execute([$cid, $date]);
            $r['date_bookings_count'] = (int)$todayBookingsStmt->fetchColumn();
            $r['active_bookings_now'] = $activeNow;
            $r['live_status']         = $this->computeLiveStatus($r, $activeNow);

            $photoStmt->execute([$cid]);
            $photos = $photoStmt->fetchAll();
            $r['photos']       = $photos;
            $r['cover_photo']  = !empty($photos) ? $photos[0]['file_path'] : 'uploads/courts/court_indoor_1.jpg';
            $r['is_favorite']  = isset($favMap[$cid]);
            $r['amenities_list'] = array_values(array_filter(array_map('trim', explode(',', (string)$r['amenities']))));
        }

        return $rows;
    }

    public function createCourt(array $auth, array $in, string $actor): array {
        $name      = trim((string)($in['court_name'] ?? ''));
        $address   = trim((string)($in['barangay_address'] ?? ''));
        $barangay  = MatiBarangays::detectFromAddress($address, (string)($in['barangay'] ?? ''));
        $phone     = Validator::validatePhPhone((string)($in['contact_phone'] ?? ''), true);
        $surface   = trim((string)($in['surface_type'] ?? 'Indoor Acrylic Court')) ?: 'Indoor Acrylic Court';
        $category  = trim((string)($in['category'] ?? 'Pickleball Court')) ?: 'Pickleball Court';
        $amenities = Validator::normalizeAmenities($in['amenities'] ?? 'LED Lights,Parking,Drinking Water');
        $closed    = Validator::normalizeClosedDays($in['closed_days'] ?? 'None');
        $total     = max(1, min(30, (int)($in['total_courts'] ?? 2)));
        $avail     = min($total, max(0, (int)($in['available_courts'] ?? $total)));
        $hourly    = max(0, (float)($in['hourly_rate'] ?? 180));
        $openFee   = max(0, (float)($in['open_play_fee'] ?? 100));
        $openTime  = Validator::normalizeTime((string)($in['open_time'] ?? '08:00'), '08:00:00');
        $closeTime = Validator::normalizeTime((string)($in['close_time'] ?? '22:00'), '22:00:00');

        if ($name === '' || $address === '') {
            throw new InvalidArgumentException('Court Name and Barangay / Address in City of Mati are required.');
        }

        // Determine Owner ID & canonical Owner Name
        $ownerId = ($auth['role'] === 'admin' && !empty($in['owner_id'])) ? (int)$in['owner_id'] : (int)$auth['user_id'];
        $oStmt = $this->pdo->prepare("SELECT user_id, role, full_name, owner_name FROM users WHERE user_id = ? LIMIT 1");
        $oStmt->execute([$ownerId]);
        $ownerRow = $oStmt->fetch();
        if (!$ownerRow || $ownerRow['role'] !== 'owner') {
            throw new InvalidArgumentException('A valid Court Owner account must be assigned to this court.');
        }
        $ownerName = trim((string)($ownerRow['owner_name'] ?: $ownerRow['full_name']));
        if ($auth['role'] === 'owner' && !empty($in['owner_name'])) {
            // Keep canonical unique owner name consistent
            $ownerName = trim((string)($ownerRow['owner_name'] ?: $ownerRow['full_name']));
        }

        // Require explicit pinpoint or safe barangay coordinate within Mati City
        $lat = isset($in['latitude']) && $in['latitude'] !== '' ? (float)$in['latitude'] : null;
        $lng = isset($in['longitude']) && $in['longitude'] !== '' ? (float)$in['longitude'] : null;

        if ($lat !== null && $lng !== null) {
            if (!$this->geo->isWithinMatiCity($lat, $lng)) {
                throw new InvalidArgumentException('Pinpointed location must be inside the City of Mati, Davao Oriental.');
            }
        } else {
            $coords = $this->geo->geocodeAddress($address, $barangay);
            $lat = $coords['latitude'];
            $lng = $coords['longitude'];
        }

        $approvalStatus = ($auth['role'] === 'admin') ? 'approved' : 'pending';
        $code = $this->generateUniqueCourtCode();

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                "INSERT INTO courts (
                    owner_id, owner_name, court_code, court_name, category, barangay, barangay_address,
                    contact_phone, latitude, longitude, surface_type, amenities, total_courts, available_courts,
                    hourly_rate, open_play_fee, open_time, close_time, closed_days, approval_status, status, updated_by
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Open', ?)"
            );
            $stmt->execute([
                $ownerId, $ownerName, $code, $name, $category, $barangay, $address,
                $phone, $lat, $lng, $surface, $amenities, $total, $avail,
                $hourly, $openFee, $openTime, $closeTime, $closed, $approvalStatus, $auth['user_id']
            ]);
            $newCourtId = (int)$this->pdo->lastInsertId();

            $this->pdo->prepare(
                "INSERT INTO court_photos (court_id, file_path, caption, is_cover, uploaded_by) VALUES (?, ?, ?, 1, ?)"
            )->execute([$newCourtId, 'uploads/courts/court_indoor_1.jpg', $name . ' Court View', $auth['user_id']]);

            $this->subject->notify($approvalStatus === 'approved' ? 'COURT_PUBLISHED' : 'COURT_SUBMITTED_FOR_APPROVAL', [
                'court_id'       => $newCourtId,
                'reference_code' => $code,
                'details'        => ($approvalStatus === 'approved'
                    ? "Admin published '$name' ($barangay) for owner '$ownerName'."
                    : "Court Owner '$ownerName' submitted new court '$name' ($barangay) for Admin approval.")
            ], $actor);

            if ($approvalStatus === 'pending') {
                $this->notif->sendToAdmins(
                    'court_pending',
                    'New Court Submission Pending Approval',
                    "$ownerName submitted '$name' in Barangay $barangay for verification.",
                    $code
                );
            } else {
                $this->notif->send(
                    $ownerId,
                    'court_approved',
                    'New Court Published by Admin',
                    "System Admin added and published '$name' ($code) to your Court Owner account.",
                    $code
                );
            }

            $this->pdo->commit();
            return [
                'court_id'        => $newCourtId,
                'court_code'      => $code,
                'approval_status' => $approvalStatus,
                'message'         => ($approvalStatus === 'approved')
                    ? "$name ($code) has been published live on the City of Mati map."
                    : "$name ($code) submitted! It will appear publicly once approved by the System Admin."
            ];
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function updateCourt(int $id, array $auth, array $in, string $actor): array {
        $curStmt = $this->pdo->prepare("SELECT * FROM courts WHERE court_id = ? LIMIT 1");
        $curStmt->execute([$id]);
        $cur = $curStmt->fetch();
        if (!$cur) throw new RuntimeException('Court not found.');

        if ($auth['role'] === 'owner' && (int)$cur['owner_id'] !== (int)$auth['user_id']) {
            throw new DomainException('Forbidden: You can only manage your own courts.');
        }

        // Admin approval status update
        if ($auth['role'] === 'admin' && isset($in['approval_status']) && in_array($in['approval_status'], ['approved', 'pending', 'declined'], true)) {
            $newApproval = $in['approval_status'];
            $this->pdo->prepare("UPDATE courts SET approval_status = ?, updated_by = ? WHERE court_id = ?")
                ->execute([$newApproval, $auth['user_id'], $id]);

            if ($newApproval === 'approved') {
                $this->pdo->prepare("UPDATE users SET account_status = 'active' WHERE user_id = ? AND role = 'owner'")
                    ->execute([$cur['owner_id']]);
            }

            $evt = $newApproval === 'approved' ? 'ADMIN_ACCEPTED_COURT' : ($newApproval === 'declined' ? 'ADMIN_DECLINED_COURT' : 'ADMIN_SET_PENDING');
            $this->subject->notify($evt, [
                'court_id'        => $id,
                'reference_code'  => $cur['court_code'],
                'details'         => "Admin updated {$cur['court_name']} approval status to " . strtoupper($newApproval) . ".",
                'notify_user_ids' => [(int)$cur['owner_id']],
                'notify_title'    => $newApproval === 'approved' ? 'Court Approved & Live!' : 'Court Approval Status Updated',
                'notify_message'  => $newApproval === 'approved'
                    ? "Your court '{$cur['court_name']}' ({$cur['court_code']}) has been approved by the Admin and is now live on the Mati City map."
                    : "Your court '{$cur['court_name']}' ({$cur['court_code']}) status was changed to " . ucfirst($newApproval) . " by the Admin."
            ], $actor);

            return [
                'message' => $newApproval === 'approved'
                    ? "{$cur['court_name']} has been approved and is now live on the City of Mati map."
                    : "{$cur['court_name']} approval status updated to " . ucfirst($newApproval) . "."
            ];
        }

        // Court details / rates / hours / pinpoint update
        $courtName = isset($in['court_name']) && trim((string)$in['court_name']) !== '' ? trim((string)$in['court_name']) : $cur['court_name'];
        $address   = isset($in['barangay_address']) && trim((string)$in['barangay_address']) !== '' ? trim((string)$in['barangay_address']) : $cur['barangay_address'];
        $barangay  = isset($in['barangay']) || isset($in['barangay_address'])
            ? MatiBarangays::detectFromAddress($address, (string)($in['barangay'] ?? ''))
            : $cur['barangay'];

        $phone = array_key_exists('contact_phone', $in)
            ? Validator::validatePhPhone((string)$in['contact_phone'], false)
            : $cur['contact_phone'];

        $lat = isset($in['latitude']) && $in['latitude'] !== '' ? (float)$in['latitude'] : (float)$cur['latitude'];
        $lng = isset($in['longitude']) && $in['longitude'] !== '' ? (float)$in['longitude'] : (float)$cur['longitude'];
        if (!$this->geo->isWithinMatiCity($lat, $lng)) {
            throw new InvalidArgumentException('Coordinates must be inside the City of Mati, Davao Oriental.');
        }

        $total     = isset($in['total_courts']) ? max(1, min(30, (int)$in['total_courts'])) : (int)$cur['total_courts'];
        $avail     = isset($in['available_courts']) ? min($total, max(0, (int)$in['available_courts'])) : min($total, (int)$cur['available_courts']);
        $hourly    = isset($in['hourly_rate']) ? max(0, (float)$in['hourly_rate']) : (float)$cur['hourly_rate'];
        $openFee   = isset($in['open_play_fee']) ? max(0, (float)$in['open_play_fee']) : (float)$cur['open_play_fee'];
        $openT     = isset($in['open_time']) && $in['open_time'] !== '' ? Validator::normalizeTime((string)$in['open_time'], $cur['open_time']) : $cur['open_time'];
        $closeT    = isset($in['close_time']) && $in['close_time'] !== '' ? Validator::normalizeTime((string)$in['close_time'], $cur['close_time']) : $cur['close_time'];
        $closed    = array_key_exists('closed_days', $in) ? Validator::normalizeClosedDays($in['closed_days']) : $cur['closed_days'];
        $amenities = array_key_exists('amenities', $in) ? Validator::normalizeAmenities($in['amenities']) : $cur['amenities'];
        $surface   = isset($in['surface_type']) && trim((string)$in['surface_type']) !== '' ? trim((string)$in['surface_type']) : $cur['surface_type'];

        $allowedStatus = ['Open', 'Busy', 'Full', 'Closed', 'Maintenance'];
        $status = in_array($in['status'] ?? '', $allowedStatus, true) ? $in['status'] : $cur['status'];
        if ($avail === 0 && $status === 'Open') $status = 'Full';

        $upd = $this->pdo->prepare(
            "UPDATE courts
             SET court_name = ?, barangay = ?, barangay_address = ?, contact_phone = ?, latitude = ?, longitude = ?,
                 surface_type = ?, amenities = ?, total_courts = ?, available_courts = ?, hourly_rate = ?,
                 open_play_fee = ?, open_time = ?, close_time = ?, closed_days = ?, status = ?, updated_by = ?
             WHERE court_id = ?"
        );
        $upd->execute([
            $courtName, $barangay, $address, $phone, $lat, $lng,
            $surface, $amenities, $total, $avail, $hourly,
            $openFee, $openT, $closeT, $closed, $status, $auth['user_id'], $id
        ]);

        $this->subject->notify('COURT_UPDATED', [
            'court_id'       => $id,
            'reference_code' => $cur['court_code'],
            'details'        => "Updated $courtName ($barangay): ₱$hourly/hr, Open: $avail/$total, Status: $status, Closed Days: $closed."
        ], $actor);

        return ['message' => "$courtName updated successfully."];
    }

    public function deleteCourt(int $id, array $auth, string $actor): array {
        $cStmt = $this->pdo->prepare("SELECT * FROM courts WHERE court_id = ? LIMIT 1");
        $cStmt->execute([$id]);
        $cur = $cStmt->fetch();
        if (!$cur) throw new RuntimeException('Court not found.');

        if ($auth['role'] === 'owner' && (int)$cur['owner_id'] !== (int)$auth['user_id']) {
            throw new DomainException('Forbidden: You can only remove your own court.');
        }

        $this->pdo->prepare("DELETE FROM courts WHERE court_id = ?")->execute([$id]);
        $this->subject->notify('COURT_REMOVED', [
            'court_id'       => null,
            'reference_code' => $cur['court_code'],
            'details'        => "Removed court listing '{$cur['court_name']}' ({$cur['court_code']})."
        ], $actor);
        return ['message' => "Court '{$cur['court_name']}' removed."];
    }
}
?>
