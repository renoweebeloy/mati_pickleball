<?php
require_once __DIR__ . '/middleware.php';
require_once __DIR__ . '/../services/OpenPlayService.php';

$actor   = requireApiKey();
$service = new OpenPlayService();
$pdo     = DatabaseSingleton::getInstance()->getConnection();
$method  = $_SERVER['REQUEST_METHOD'];
$id      = isset($_GET['id']) ? (int)$_GET['id'] : null;

try {
    switch ($method) {
        case 'GET':
            $scope = trim((string)($_GET['scope'] ?? 'public'));
            $role  = $_SESSION['role'] ?? 'guest';
            $uid   = (int)($_SESSION['user_id'] ?? 0);
            $rows  = $service->listSessions($scope, $role, $uid);
            jsonResponse(['success' => true, 'data' => $rows]);

        case 'POST':
            $ownerId = requireOwner();
            $in      = json_decode(file_get_contents('php://input'), true) ?? [];
            $res     = $service->createSession($ownerId, $actor, $in);
            jsonResponse(array_merge(['success' => true], $res), 201);

        case 'PUT':
            if (!$id) jsonResponse(['success' => false, 'message' => 'Session ID is required.'], 400);
            $in = json_decode(file_get_contents('php://input'), true) ?? [];

            if (!empty($in['join'])) {
                $playerId = requirePlayer();
                $res = $service->joinSession($id, $playerId, $actor, (string)($in['payment_method'] ?? 'Pay at Venue'));
                jsonResponse(array_merge(['success' => true], $res));
            }
            if (!empty($in['leave'])) {
                $playerId = requirePlayer();
                $res = $service->leaveSession($id, $playerId, $actor);
                jsonResponse(array_merge(['success' => true], $res));
            }
            if (!empty($in['mark_paid_participant_id'])) {
                $ownerId = requireOwner();
                $res = $service->markParticipantPaid((int)$in['mark_paid_participant_id'], $ownerId, $actor);
                jsonResponse(array_merge(['success' => true], $res));
            }

            $ownerId = requireOwner();
            $fee     = max(0, (float)($in['entrance_fee'] ?? 100));
            $status  = in_array($in['status'] ?? '', ['Open', 'Full', 'Cancelled'], true) ? $in['status'] : 'Open';
            $pdo->prepare(
                "UPDATE open_plays op INNER JOIN courts c ON op.court_id = c.court_id
                 SET op.entrance_fee = ?, op.status = ?
                 WHERE op.session_id = ? AND c.owner_id = ?"
            )->execute([$fee, $status, $id, $ownerId]);
            jsonResponse(['success' => true, 'message' => 'Open Play session updated.']);

        case 'DELETE':
            $ownerId = requireOwner();
            if (!$id) jsonResponse(['success' => false, 'message' => 'Session ID is required.'], 400);
            $del = $pdo->prepare("DELETE op FROM open_plays op INNER JOIN courts c ON op.court_id = c.court_id WHERE op.session_id = ? AND c.owner_id = ?");
            $del->execute([$id, $ownerId]);
            if ($del->rowCount() === 0) jsonResponse(['success' => false, 'message' => 'Forbidden or session not found.'], 403);
            jsonResponse(['success' => true, 'message' => 'Open Play session removed.']);

        default:
            jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
    }
} catch (Throwable $e) {
    handleApiException($e);
}
?>
