<?php
require_once __DIR__ . '/middleware.php';
require_once __DIR__ . '/../services/BookingService.php';

$actor   = requireApiKey();
$service = new BookingService();
$method  = $_SERVER['REQUEST_METHOD'];
$id      = isset($_GET['id']) ? (int)$_GET['id'] : null;

try {
    switch ($method) {
        case 'GET':
            $role = $_SESSION['role'] ?? 'guest';
            $uid  = (int)($_SESSION['user_id'] ?? 0);
            $rows = $service->listBookings($role, $uid);
            jsonResponse(['success' => true, 'data' => $rows]);

        case 'POST':
            $in = json_decode(file_get_contents('php://input'), true) ?? [];
            if (!empty($in['walkin'])) {
                // Court Owner recording a walk-in customer at their own court
                $ownerId = requireOwner();
                $res = $service->createWalkInBooking($ownerId, $actor, $in);
                jsonResponse(array_merge(['success' => true], $res), 201);
            }
            // Strictly Players ONLY can book courts online
            $playerId = requirePlayer();
            $res = $service->createPlayerBooking($playerId, $actor, $in);
            jsonResponse(array_merge(['success' => true], $res), 201);

        case 'PUT':
            if (!$id) jsonResponse(['success' => false, 'message' => 'Booking ID is required.'], 400);
            $in   = json_decode(file_get_contents('php://input'), true) ?? [];
            $role = $_SESSION['role'] ?? '';
            $uid  = (int)($_SESSION['user_id'] ?? 0);

            if ($role === 'owner') {
                // Strictly Court Owner processes bookings for their own venues
                $res = $service->ownerProcessBooking($id, $uid, $actor, $in);
                jsonResponse(array_merge(['success' => true], $res));
            }
            if ($role === 'player') {
                // Player cancelling their own reservation
                $res = $service->playerCancelBooking($id, $uid, $actor, (string)($in['cancel_reason'] ?? ''));
                jsonResponse(array_merge(['success' => true], $res));
            }
            jsonResponse(['success' => false, 'message' => 'Forbidden: System Admins do not process player bookings. Court Owners handle their own venue reservations.'], 403);

        default:
            jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
    }
} catch (Throwable $e) {
    handleApiException($e);
}
?>
