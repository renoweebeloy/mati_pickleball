<?php
require_once __DIR__ . '/middleware.php';
require_once __DIR__ . '/../services/AdminService.php';

$actor   = requireApiKey();
$pdo     = DatabaseSingleton::getInstance()->getConnection();
$service = new AdminService();
$method  = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'POST') {
        $adminId = requireAdmin();
        $in = json_decode(file_get_contents('php://input'), true) ?? [];
        $action = $in['action'] ?? '';
        if ($action === 'create_owner') {
            $res = $service->createCourtOwnerAccount($adminId, $actor, $in);
            jsonResponse(array_merge(['success' => true], $res), 201);
        }
        jsonResponse(['success' => false, 'message' => 'Invalid admin action.'], 400);
    }

    if ($method === 'PUT') {
        $adminId = requireAdmin();
        $in = json_decode(file_get_contents('php://input'), true) ?? [];
        if (($in['action'] ?? '') === 'user_status') {
            $res = $service->updateUserStatus((int)($in['user_id'] ?? 0), (string)($in['account_status'] ?? ''), $adminId, $actor);
            jsonResponse(array_merge(['success' => true], $res));
        }
        jsonResponse(['success' => false, 'message' => 'Invalid update action.'], 400);
    }

    if ($method === 'GET') {
        $auth = requireOwnerOrAdmin();
        $type = trim((string)($_GET['type'] ?? 'logs'));

        if ($type === 'stats' && $auth['role'] === 'admin') {
            jsonResponse(['success' => true, 'data' => $service->getPlatformStats()]);
        }

        if ($type === 'owners' && $auth['role'] === 'admin') {
            $owners = $pdo->query(
                "SELECT u.user_id, u.owner_code, COALESCE(NULLIF(u.owner_name,''), u.full_name) AS owner_name,
                        u.email, u.phone, u.account_status, u.created_at,
                        (SELECT COUNT(*) FROM courts c WHERE c.owner_id = u.user_id) AS courts_count
                 FROM users u WHERE u.role = 'owner' ORDER BY u.user_id DESC"
            )->fetchAll();
            jsonResponse(['success' => true, 'data' => $owners]);
        }

        if ($type === 'users' && $auth['role'] === 'admin') {
            $users = $pdo->query(
                "SELECT u.user_id, u.owner_code, u.owner_name, u.full_name, u.email, u.role, u.account_status, u.phone, u.skill_level, u.created_at,
                        (SELECT COUNT(*) FROM courts c WHERE c.owner_id = u.user_id) AS courts_count
                 FROM users u
                 ORDER BY FIELD(u.role,'admin','owner','player'), u.user_id DESC"
            )->fetchAll();
            jsonResponse(['success' => true, 'data' => $users]);
        }

        if ($auth['role'] === 'admin') {
            $logs = $pdo->query("SELECT * FROM audit_logs ORDER BY log_id DESC LIMIT 80")->fetchAll();
        } else {
            $stmt = $pdo->prepare(
                "SELECT al.*
                 FROM audit_logs al
                 INNER JOIN courts c ON al.court_id = c.court_id
                 WHERE c.owner_id = ?
                 ORDER BY al.log_id DESC LIMIT 60"
            );
            $stmt->execute([$auth['user_id']]);
            $logs = $stmt->fetchAll();
        }
        jsonResponse(['success' => true, 'data' => $logs]);
    }

    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
} catch (Throwable $e) {
    handleApiException($e);
}
?>
