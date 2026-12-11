<?php
header("Content-Type: application/json; charset=utf-8");
if (session_status() === PHP_SESSION_NONE) session_start();

require_once __DIR__ . '/../patterns/CreationalPatterns.php';
require_once __DIR__ . '/../services/Validator.php';

$pdo    = DatabaseSingleton::getInstance()->getConnection();
$input  = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $input['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

try {
    if ($action === 'login') {
        $email    = trim((string)($input['email'] ?? ''));
        $password = (string)($input['password'] ?? '');
        $remember = !empty($input['remember']);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Valid email address and password are required.']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Invalid email address or password.']);
            exit;
        }

        if (in_array($user['account_status'], ['declined', 'suspended'], true)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Your account is currently ' . $user['account_status'] . '. Please contact the MatiPickle System Admin.']);
            exit;
        }

        $profile = UserRoleFactory::create($user['role']);

        session_regenerate_id(true);
        $_SESSION['user_id']        = (int)$user['user_id'];
        $_SESSION['full_name']      = $user['full_name'];
        $_SESSION['owner_name']     = $user['owner_name'] ?? null;
        $_SESSION['owner_code']     = $user['owner_code'] ?? null;
        $_SESSION['email']          = $user['email'];
        $_SESSION['role']           = $profile->getRole();
        $_SESSION['account_status'] = $user['account_status'];
        $_SESSION['skill_level']    = $user['skill_level'];

        setcookie('pickle_last_login', date('M d, Y h:i A'), time() + (86400 * 30), '/');
        setcookie('pickle_skill_level', $user['skill_level'], time() + (86400 * 30), '/');
        if ($remember) {
            setcookie('pickle_remember_email', $user['email'], time() + (86400 * 30), '/');
        } else {
            setcookie('pickle_remember_email', '', time() - 3600, '/');
        }

        echo json_encode([
            'success'  => true,
            'message'  => 'Welcome back, ' . $user['full_name'] . '!',
            'redirect' => $profile->getHomeUrl()
        ]);
        exit;
    }

    // Self-registration is strictly for Players.
    // Prospective Court Owners apply directly to the System Admin who creates their official account.
    if ($action === 'register') {
        $fullName = trim((string)($input['full_name'] ?? ''));
        $email    = trim((string)($input['email'] ?? ''));
        $phone    = Validator::validatePhPhone((string)($input['phone'] ?? ''), true);
        $skill    = in_array($input['skill_level'] ?? '', ['Beginner', 'Intermediate', 'Advanced', 'All Levels'], true)
            ? $input['skill_level'] : 'Intermediate';
        $password = (string)($input['password'] ?? '');

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Full Name, valid email, 11-digit contact number, and password (min 6 chars) are required.']);
            exit;
        }

        $chk = $pdo->prepare("SELECT user_id FROM users WHERE email = ? LIMIT 1");
        $chk->execute([$email]);
        if ($chk->fetch()) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Email address is already registered.']);
            exit;
        }

        $hash = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $pdo->prepare(
            "INSERT INTO users (full_name, email, password_hash, role, account_status, phone, skill_level)
             VALUES (?, ?, ?, 'player', 'active', ?, ?)"
        );
        $stmt->execute([$fullName, $email, $hash, $phone, $skill]);

        http_response_code(201);
        echo json_encode(['success' => true, 'message' => 'Player account created successfully! You can now sign in.']);
        exit;
    }

    if ($action === 'save_cookies') {
        $skill = trim((string)($input['skill_level'] ?? 'All Levels'));
        setcookie('pickle_skill_level', $skill, time() + (86400 * 30), '/');
        echo json_encode(['success' => true, 'message' => 'Skill level filter saved.']);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid action.']);
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Authentication error: ' . $e->getMessage()]);
}
?>
