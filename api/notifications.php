<?php
require_once __DIR__ . '/middleware.php';
require_once __DIR__ . '/../services/NotificationService.php';

requireApiKey();
$uid     = requireLoggedInUser();
$service = new NotificationService();
$method  = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        jsonResponse([
            'success'      => true,
            'unread_count' => $service->unreadCount($uid),
            'data'         => $service->listForUser($uid, 30)
        ]);
    }
    if ($method === 'PUT') {
        $in = json_decode(file_get_contents('php://input'), true) ?? [];
        $nid = isset($in['notification_id']) ? (int)$in['notification_id'] : null;
        $service->markRead($uid, $nid);
        jsonResponse(['success' => true, 'unread_count' => $service->unreadCount($uid)]);
    }
    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
} catch (Throwable $e) {
    handleApiException($e);
}
?>
