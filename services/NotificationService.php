<?php
require_once __DIR__ . '/../patterns/CreationalPatterns.php';

class NotificationService {
    private PDO $pdo;

    public function __construct() {
        $this->pdo = DatabaseSingleton::getInstance()->getConnection();
    }

    public function send(int $userId, string $type, string $title, string $message, ?string $ref = null): void {
        if ($userId <= 0) return;
        $stmt = $this->pdo->prepare(
            "INSERT INTO notifications (user_id, type, title, message, reference_code, is_read)
             VALUES (?, ?, ?, ?, ?, 0)"
        );
        $stmt->execute([$userId, $type, $title, $message, $ref]);
    }

    public function sendToAdmins(string $type, string $title, string $message, ?string $ref = null): void {
        $admins = $this->pdo->query("SELECT user_id FROM users WHERE role = 'admin' AND account_status = 'active'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($admins as $aid) {
            $this->send((int)$aid, $type, $title, $message, $ref);
        }
    }

    public function listForUser(int $userId, int $limit = 25): array {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM notifications WHERE user_id = ? ORDER BY notification_id DESC LIMIT ?"
        );
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function unreadCount(int $userId): int {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$userId]);
        return (int)$stmt->fetchColumn();
    }

    public function markRead(int $userId, ?int $notificationId = null): void {
        if ($notificationId !== null && $notificationId > 0) {
            $stmt = $this->pdo->prepare("UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?");
            $stmt->execute([$notificationId, $userId]);
        } else {
            $stmt = $this->pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
            $stmt->execute([$userId]);
        }
    }
}
?>
