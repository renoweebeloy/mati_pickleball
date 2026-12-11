<?php
require_once __DIR__ . '/../patterns/CreationalPatterns.php';
require_once __DIR__ . '/../patterns/BehavioralPatterns.php';
require_once __DIR__ . '/Validator.php';

class OpenPlayService {
    private PDO $pdo;
    private BookingEventSubject $subject;

    public function __construct() {
        $this->pdo     = DatabaseSingleton::getInstance()->getConnection();
        $this->subject = new BookingEventSubject();
        $this->subject->attach(new AuditTrailObserver());
        $this->subject->attach(new NotificationObserver());
    }

    public function listSessions(string $scope, string $role, int $uid): array {
        if ($scope === 'manage' && $role === 'owner') {
            $stmt = $this->pdo->prepare(
                "SELECT op.*, c.court_name, c.barangay, c.barangay_address, c.latitude, c.longitude, c.owner_name,
                        (SELECT COUNT(*) FROM open_play_participants opp WHERE opp.session_id = op.session_id) AS online_joined
                 FROM open_plays op
                 INNER JOIN courts c ON op.court_id = c.court_id
                 WHERE c.owner_id = ?
                 ORDER BY op.session_date ASC, op.start_time ASC"
            );
            $stmt->execute([$uid]);
            $rows = $stmt->fetchAll();

            $pStmt = $this->pdo->prepare(
                "SELECT opp.participant_id, opp.user_id, opp.payment_method, opp.payment_status, opp.joined_at,
                        u.full_name, u.phone, u.skill_level
                 FROM open_play_participants opp
                 INNER JOIN users u ON opp.user_id = u.user_id
                 WHERE opp.session_id = ?
                 ORDER BY opp.joined_at DESC"
            );
            foreach ($rows as &$r) {
                $r['joined_players'] = (int)$r['walkin_players'] + (int)$r['online_joined'];
                $pStmt->execute([(int)$r['session_id']]);
                $r['participants'] = $pStmt->fetchAll();
            }
            return $rows;
        }

        // Public / Player view (approved courts only)
        $rows = $this->pdo->query(
            "SELECT op.*, c.court_name, c.barangay, c.barangay_address, c.latitude, c.longitude, c.owner_name,
                    (SELECT COUNT(*) FROM open_play_participants opp WHERE opp.session_id = op.session_id) AS online_joined
             FROM open_plays op
             INNER JOIN courts c ON op.court_id = c.court_id
             INNER JOIN users u ON c.owner_id = u.user_id
             WHERE c.approval_status = 'approved' AND u.account_status = 'active' AND op.status != 'Cancelled'
             ORDER BY op.session_date ASC, op.start_time ASC"
        )->fetchAll();

        $joinedSet = [];
        if ($uid > 0 && $role === 'player') {
            $jStmt = $this->pdo->prepare("SELECT session_id FROM open_play_participants WHERE user_id = ?");
            $jStmt->execute([$uid]);
            foreach ($jStmt->fetchAll(PDO::FETCH_COLUMN) as $sid) {
                $joinedSet[(int)$sid] = true;
            }
        }

        foreach ($rows as &$r) {
            $accurateCount = (int)$r['walkin_players'] + (int)$r['online_joined'];
            $r['joined_players'] = $accurateCount;
            $r['has_joined']     = isset($joinedSet[(int)$r['session_id']]);
            $r['is_full']        = ($accurateCount >= (int)$r['max_players'] || $r['status'] === 'Full');
        }
        return $rows;
    }

    public function createSession(int $ownerId, string $actor, array $in): array {
        $courtId = (int)($in['court_id'] ?? 0);
        $title   = trim((string)($in['title'] ?? ''));
        $skill   = in_array($in['skill_level'] ?? '', ['All Levels', 'Beginner', 'Intermediate', 'Advanced'], true) ? $in['skill_level'] : 'All Levels';
        $date    = trim((string)($in['session_date'] ?? date('Y-m-d')));
        $start   = Validator::normalizeTime((string)($in['start_time'] ?? '17:00'), '17:00:00');
        $end     = Validator::normalizeTime((string)($in['end_time'] ?? '21:00'), '21:00:00');
        $fee     = max(0, (float)($in['entrance_fee'] ?? 100));
        $maxPl   = max(4, min(80, (int)($in['max_players'] ?? 24)));

        $cStmt = $this->pdo->prepare("SELECT owner_id, approval_status, court_name FROM courts WHERE court_id = ? LIMIT 1");
        $cStmt->execute([$courtId]);
        $court = $cStmt->fetch();
        if (!$court || (int)$court['owner_id'] !== $ownerId) {
            throw new DomainException('You can only post Open Play sessions for your own court.');
        }
        if ($court['approval_status'] !== 'approved') {
            throw new InvalidArgumentException('Your court must be approved by the Admin before hosting Open Play sessions.');
        }
        if ($title === '') {
            throw new InvalidArgumentException('Session title is required.');
        }
        if (strtotime($end) <= strtotime($start)) {
            throw new InvalidArgumentException('End time must be after start time.');
        }

        $this->pdo->prepare(
            "INSERT INTO open_plays (court_id, title, skill_level, session_date, start_time, end_time, entrance_fee, max_players, walkin_players, joined_players, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 0, 'Open')"
        )->execute([$courtId, $title, $skill, $date, $start, $end, $fee, $maxPl]);

        $sid = (int)$this->pdo->lastInsertId();
        $this->subject->notify('OPEN_PLAY_CREATED', [
            'court_id'       => $courtId,
            'reference_code' => 'OP-' . $sid,
            'details'        => "Published Open Play '$title' at {$court['court_name']} on $date (₱$fee/player)."
        ], $actor);

        return ['session_id' => $sid, 'message' => "Open Play session '$title' published!"];
    }

    public function joinSession(int $sessionId, int $playerId, string $actor, string $paymentMethod = 'Pay at Venue'): array {
        $method = in_array($paymentMethod, ['Pay at Venue', 'GCash', 'Maya', 'Bank Transfer'], true) ? $paymentMethod : 'Pay at Venue';
        $this->pdo->beginTransaction();
        try {
            $sStmt = $this->pdo->prepare(
                "SELECT op.*, c.court_name, c.owner_id
                 FROM open_plays op INNER JOIN courts c ON op.court_id = c.court_id
                 WHERE op.session_id = ? FOR UPDATE"
            );
            $sStmt->execute([$sessionId]);
            $sess = $sStmt->fetch();
            if (!$sess || $sess['status'] !== 'Open') {
                throw new InvalidArgumentException('This Open Play session is not open for joining.');
            }

            // Strict 1-join-per-account check (anti-spam)
            $dup = $this->pdo->prepare("SELECT participant_id FROM open_play_participants WHERE session_id = ? AND user_id = ? LIMIT 1");
            $dup->execute([$sessionId, $playerId]);
            if ($dup->fetch()) {
                throw new RuntimeException('You have already joined this Open Play session.');
            }

            $cntStmt = $this->pdo->prepare("SELECT COUNT(*) FROM open_play_participants WHERE session_id = ?");
            $cntStmt->execute([$sessionId]);
            $currentTotal = (int)$sess['walkin_players'] + (int)$cntStmt->fetchColumn();
            if ($currentTotal >= (int)$sess['max_players']) {
                throw new InvalidArgumentException('This Open Play session is already full.');
            }

            $this->pdo->prepare(
                "INSERT INTO open_play_participants (session_id, user_id, payment_method, payment_status)
                 VALUES (?, ?, ?, 'Unpaid')"
            )->execute([$sessionId, $playerId, $method]);

            $newCount  = $currentTotal + 1;
            $newStatus = ($newCount >= (int)$sess['max_players']) ? 'Full' : 'Open';
            $this->pdo->prepare("UPDATE open_plays SET joined_players = ?, status = ? WHERE session_id = ?")
                ->execute([$newCount, $newStatus, $sessionId]);

            $this->subject->notify('OPEN_PLAY_JOINED', [
                'court_id'        => $sess['court_id'],
                'reference_code'  => 'OP-' . $sessionId,
                'details'         => "$actor joined '{$sess['title']}' ($newCount/{$sess['max_players']} players).",
                'notify_user_ids' => [(int)$sess['owner_id']],
                'notify_title'    => 'Player Joined Open Play',
                'notify_message'  => "$actor joined '{$sess['title']}' at {$sess['court_name']} ($newCount/{$sess['max_players']} players)."
            ], $actor);

            $this->pdo->commit();
            return ['message' => "Joined '{$sess['title']}' ($newCount/{$sess['max_players']}). Fee: ₱{$sess['entrance_fee']} ($method)."];
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function leaveSession(int $sessionId, int $playerId, string $actor): array {
        $this->pdo->beginTransaction();
        try {
            $sStmt = $this->pdo->prepare(
                "SELECT op.*, c.court_name, c.owner_id
                 FROM open_plays op INNER JOIN courts c ON op.court_id = c.court_id
                 WHERE op.session_id = ? FOR UPDATE"
            );
            $sStmt->execute([$sessionId]);
            $sess = $sStmt->fetch();
            if (!$sess) throw new RuntimeException('Open Play session not found.');

            $del = $this->pdo->prepare("DELETE FROM open_play_participants WHERE session_id = ? AND user_id = ?");
            $del->execute([$sessionId, $playerId]);
            if ($del->rowCount() === 0) {
                throw new InvalidArgumentException('You are not currently registered in this session.');
            }

            $cntStmt = $this->pdo->prepare("SELECT COUNT(*) FROM open_play_participants WHERE session_id = ?");
            $cntStmt->execute([$sessionId]);
            $newCount  = (int)$sess['walkin_players'] + (int)$cntStmt->fetchColumn();
            $newStatus = ($sess['status'] === 'Full' && $newCount < (int)$sess['max_players']) ? 'Open' : $sess['status'];

            $this->pdo->prepare("UPDATE open_plays SET joined_players = ?, status = ? WHERE session_id = ?")
                ->execute([$newCount, $newStatus, $sessionId]);

            $this->subject->notify('OPEN_PLAY_LEFT', [
                'court_id'        => $sess['court_id'],
                'reference_code'  => 'OP-' . $sessionId,
                'details'         => "$actor left '{$sess['title']}' ($newCount/{$sess['max_players']} players).",
                'notify_user_ids' => [(int)$sess['owner_id']],
                'notify_title'    => 'Player Left Open Play',
                'notify_message'  => "$actor withdrew from '{$sess['title']}' ($newCount/{$sess['max_players']} players)."
            ], $actor);

            $this->pdo->commit();
            return ['message' => "You have left '{$sess['title']}'. Spot released."];
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function markParticipantPaid(int $participantId, int $ownerId, string $actor): array {
        $stmt = $this->pdo->prepare(
            "SELECT opp.*, op.title, c.owner_id, c.court_id, c.court_name
             FROM open_play_participants opp
             INNER JOIN open_plays op ON opp.session_id = op.session_id
             INNER JOIN courts c ON op.court_id = c.court_id
             WHERE opp.participant_id = ? LIMIT 1"
        );
        $stmt->execute([$participantId]);
        $row = $stmt->fetch();
        if (!$row || (int)$row['owner_id'] !== $ownerId) {
            throw new DomainException('Forbidden: Not your Open Play session.');
        }

        $this->pdo->prepare("UPDATE open_play_participants SET payment_status = 'Paid' WHERE participant_id = ?")->execute([$participantId]);
        $this->subject->notify('OPEN_PLAY_PAID', [
            'court_id'        => $row['court_id'],
            'reference_code'  => 'OP-' . $row['session_id'],
            'details'         => "Confirmed Open Play payment for participant #$participantId in '{$row['title']}'.",
            'notify_user_ids' => [(int)$row['user_id']],
            'notify_title'    => 'Open Play Payment Confirmed',
            'notify_message'  => "Your entrance fee for '{$row['title']}' at {$row['court_name']} has been marked Paid."
        ], $actor);

        return ['message' => 'Participant marked as Paid.'];
    }
}
?>
