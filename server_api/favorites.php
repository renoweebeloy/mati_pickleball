<?php
require_once __DIR__ . '/middleware.php';

requireApiKey();
$pdo    = DatabaseSingleton::getInstance()->getConnection();
$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'POST') {
        $playerId = requirePlayer();
        $in       = json_decode(file_get_contents('php://input'), true) ?? [];
        $courtId  = (int)($in['court_id'] ?? 0);
        if ($courtId <= 0) jsonResponse(['success' => false, 'message' => 'Invalid court ID.'], 422);

        $chk = $pdo->prepare("SELECT fav_id FROM favorite_courts WHERE user_id = ? AND court_id = ? LIMIT 1");
        $chk->execute([$playerId, $courtId]);
        if ($chk->fetch()) {
            $pdo->prepare("DELETE FROM favorite_courts WHERE user_id = ? AND court_id = ?")->execute([$playerId, $courtId]);
            jsonResponse(['success' => true, 'is_favorite' => false, 'message' => 'Removed from Favorite Courts.']);
        } else {
            $pdo->prepare("INSERT INTO favorite_courts (user_id, court_id) VALUES (?, ?)")->execute([$playerId, $courtId]);
            jsonResponse(['success' => true, 'is_favorite' => true, 'message' => 'Added to Favorite Courts!'], 201);
        }
    }
    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
} catch (Throwable $e) {
    handleApiException($e);
}
?>
