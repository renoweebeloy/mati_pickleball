<?php
require_once __DIR__ . '/middleware.php';

requireApiKey();
$pdo    = DatabaseSingleton::getInstance()->getConnection();
$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        $courtId = (int)($_GET['court_id'] ?? 0);
        $stmt = $pdo->prepare(
            "SELECT r.*, u.full_name AS player_name
             FROM court_reviews r INNER JOIN users u ON r.user_id = u.user_id
             WHERE r.court_id = ? ORDER BY r.review_id DESC LIMIT 30"
        );
        $stmt->execute([$courtId]);
        jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
    }

    if ($method === 'POST') {
        $playerId = requirePlayer();
        $in       = json_decode(file_get_contents('php://input'), true) ?? [];
        $courtId  = (int)($in['court_id'] ?? 0);
        $rating   = max(1, min(5, (int)($in['rating'] ?? 5)));
        $comment  = trim((string)($in['comment'] ?? ''));

        // Verify player has an approved/completed booking at this court
        $vStmt = $pdo->prepare(
            "SELECT booking_id FROM bookings
             WHERE court_id = ? AND user_id = ? AND status IN ('Approved', 'Completed')
             LIMIT 1"
        );
        $vStmt->execute([$courtId, $playerId]);
        $bk = $vStmt->fetch();
        if (!$bk) {
            jsonResponse(['success' => false, 'message' => 'Only players with an approved or completed booking at this court can submit a verified review.'], 403);
        }

        $pdo->prepare(
            "INSERT INTO court_reviews (court_id, user_id, booking_id, rating, comment)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment), created_at = NOW()"
        )->execute([$courtId, $playerId, $bk['booking_id'], $rating, mb_substr($comment, 0, 500)]);

        // Recalculate live rating & reviews_count
        $agg = $pdo->prepare("SELECT ROUND(AVG(rating), 1) AS avg_r, COUNT(*) AS cnt FROM court_reviews WHERE court_id = ?");
        $agg->execute([$courtId]);
        $a = $agg->fetch();
        if ($a && (int)$a['cnt'] > 0) {
            $pdo->prepare("UPDATE courts SET rating = ?, reviews_count = ? WHERE court_id = ?")
                ->execute([$a['avg_r'], $a['cnt'], $courtId]);
        }

        jsonResponse(['success' => true, 'message' => 'Thank you! Your verified court review has been saved.'], 201);
    }

    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
} catch (Throwable $e) {
    handleApiException($e);
}
?>
