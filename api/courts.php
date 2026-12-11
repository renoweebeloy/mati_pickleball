<?php
require_once __DIR__ . '/middleware.php';
require_once __DIR__ . '/../services/CourtService.php';

$actor   = requireApiKey();
$service = new CourtService();
$method  = $_SERVER['REQUEST_METHOD'];
$id      = isset($_GET['id']) ? (int)$_GET['id'] : null;

try {
    switch ($method) {
        case 'GET':
            $date  = trim((string)($_GET['date'] ?? date('Y-m-d')));
            $scope = trim((string)($_GET['scope'] ?? 'public'));
            $role  = $_SESSION['role'] ?? 'guest';
            $uid   = (int)($_SESSION['user_id'] ?? 0);
            $rows  = $service->listCourts($scope, $role, $uid, $date);
            jsonResponse(['success' => true, 'date' => $date, 'server_time' => date('H:i:s'), 'data' => $rows]);

        case 'POST':
            $auth = requireOwnerOrAdmin();
            $in   = json_decode(file_get_contents('php://input'), true) ?? [];
            $res  = $service->createCourt($auth, $in, $actor);
            jsonResponse(array_merge(['success' => true], $res), 201);

        case 'PUT':
            $auth = requireOwnerOrAdmin();
            if (!$id) jsonResponse(['success' => false, 'message' => 'Court ID is required.'], 400);
            $in  = json_decode(file_get_contents('php://input'), true) ?? [];
            $res = $service->updateCourt($id, $auth, $in, $actor);
            jsonResponse(array_merge(['success' => true], $res));

        case 'DELETE':
            $auth = requireOwnerOrAdmin();
            if (!$id) jsonResponse(['success' => false, 'message' => 'Court ID is required.'], 400);
            $res = $service->deleteCourt($id, $auth, $actor);
            jsonResponse(array_merge(['success' => true], $res));

        default:
            jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
    }
} catch (Throwable $e) {
    handleApiException($e);
}
?>
