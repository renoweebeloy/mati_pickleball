<?php
require_once __DIR__ . '/middleware.php';
require_once __DIR__ . '/../services/NotificationService.php';

requireApiKey();
$pdo   = DatabaseSingleton::getInstance()->getConnection();
$role  = $_SESSION['role'] ?? 'guest';
$uid   = (int)($_SESSION['user_id'] ?? 0);

try {
    // Lightweight DB state fingerprint so every dashboard updates in real time without page refresh
    $cMeta = $pdo->query("SELECT COUNT(*) AS cnt, COALESCE(MAX(UNIX_TIMESTAMP(updated_at)), 0) AS ts, COALESCE(SUM(available_courts),0) AS av FROM courts")->fetch();
    $bMeta = $pdo->query("SELECT COUNT(*) AS cnt, COALESCE(MAX(UNIX_TIMESTAMP(updated_at)), 0) AS ts, COALESCE(SUM(status='Pending'),0) AS pend, COALESCE(SUM(status='Approved'),0) AS appr FROM bookings")->fetch();
    $sMeta = $pdo->query("SELECT COUNT(*) AS cnt, COALESCE(SUM(joined_players),0) AS jp FROM open_plays")->fetch();
    $uMeta = $pdo->query("SELECT COUNT(*) AS cnt, COALESCE(SUM(account_status='active'),0) AS act FROM users")->fetch();
    $rMeta = $pdo->query("SELECT COUNT(*) AS cnt FROM court_reviews")->fetch();
    $lMeta = $pdo->query("SELECT COALESCE(MAX(log_id), 0) AS max_id FROM audit_logs")->fetch();

    $courtsHash   = md5(json_encode([$cMeta, $bMeta, $rMeta]));
    $bookingsHash = md5(json_encode($bMeta));
    $sessionsHash = md5(json_encode($sMeta));
    $usersHash    = md5(json_encode($uMeta));
    $logsHash     = (string)$lMeta['max_id'];

    $unreadCount = 0;
    $latestNotif = null;
    $notifHash   = '0';
    if ($uid > 0) {
        $ns = new NotificationService();
        $unreadCount = $ns->unreadCount($uid);
        $list = $ns->listForUser($uid, 1);
        if (!empty($list)) {
            $latestNotif = $list[0];
            $notifHash   = $list[0]['notification_id'] . ':' . $unreadCount;
        }
    }

    jsonResponse([
        'success' => true,
        'server_time' => date('Y-m-d H:i:s'),
        'hashes' => [
            'courts'   => $courtsHash,
            'bookings' => $bookingsHash,
            'sessions' => $sessionsHash,
            'users'    => $usersHash,
            'logs'     => $logsHash,
            'notifs'   => $notifHash
        ],
        'unread_notifications' => $unreadCount,
        'latest_notification'  => $latestNotif
    ]);
} catch (Throwable $e) {
    handleApiException($e);
}
?>
