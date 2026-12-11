<?php
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, X-API-KEY, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../patterns/CreationalPatterns.php';

function jsonResponse(array $payload, int $code = 200): void {
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function handleApiException(Throwable $e): void {
    if ($e instanceof InvalidArgumentException) {
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
    }
    if ($e instanceof DomainException) {
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 403);
    }
    if ($e instanceof RuntimeException) {
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 409);
    }
    jsonResponse(['success' => false, 'message' => 'Server error: ' . $e->getMessage()], 500);
}

function requireApiKey(): string {
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $provided = $_SERVER['HTTP_X_API_KEY']
        ?? ($headers['X-API-KEY'] ?? ($headers['x-api-key'] ?? ($_GET['api_key'] ?? '')));

    if (!is_string($provided) || !hash_equals(PICKLE_API_KEY, $provided)) {
        jsonResponse(['success' => false, 'message' => 'Unauthorized: Missing or invalid API key.'], 401);
    }

    return isset($_SESSION['user_id']) ? ($_SESSION['full_name'] ?? 'Authenticated User') : 'Guest';
}

function requireAdmin(): int {
    if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
        jsonResponse(['success' => false, 'message' => 'Forbidden: System Admin access required.'], 403);
    }
    return (int)$_SESSION['user_id'];
}

function requireOwner(): int {
    if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'owner') {
        jsonResponse(['success' => false, 'message' => 'Forbidden: Court Owner access required.'], 403);
    }
    return (int)$_SESSION['user_id'];
}

function requirePlayer(): int {
    if (!isset($_SESSION['user_id'])) {
        jsonResponse(['success' => false, 'message' => 'Please sign in as a Player to perform this action.'], 401);
    }
    if (($_SESSION['role'] ?? '') !== 'player') {
        jsonResponse(['success' => false, 'message' => 'Forbidden: Only Player accounts can book courts or join Open Play. Admins and Court Owners cannot act as Players.'], 403);
    }
    return (int)$_SESSION['user_id'];
}

function requireOwnerOrAdmin(): array {
    $role = $_SESSION['role'] ?? '';
    if (!isset($_SESSION['user_id']) || !in_array($role, ['owner', 'admin'], true)) {
        jsonResponse(['success' => false, 'message' => 'Forbidden: Court Owner or Admin access required.'], 403);
    }
    return ['user_id' => (int)$_SESSION['user_id'], 'role' => $role];
}

function requireLoggedInUser(): int {
    if (!isset($_SESSION['user_id'])) {
        jsonResponse(['success' => false, 'message' => 'Please sign in first to continue.'], 401);
    }
    return (int)$_SESSION['user_id'];
}
?>
