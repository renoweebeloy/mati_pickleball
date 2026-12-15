<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$role = $_SESSION['role'] ?? 'player';
$fullName = $_SESSION['full_name'] ?? 'User';
$backUrl = $role === 'admin'
    ? 'admin_dashboard.php'
    : ($role === 'owner' ? 'owner_dashboard.php' : 'player_portal.php');

$confirmed = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_logout']))
    || (isset($_GET['confirm']) && $_GET['confirm'] === '1');

if ($confirmed) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
    header("Location: login.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Confirm Logout | MatiPickle</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="icon" type="image/jpeg" href="assets/img/favicon.jpg?v=3">
    <link rel="apple-touch-icon" href="assets/img/favicon.jpg?v=3">
    <style>
        body {
            min-height: 100vh;
            margin: 0;
            display: grid;
            place-items: center;
            background:
                linear-gradient(155deg, rgba(11, 27, 63, 0.52) 0%, rgba(16, 38, 85, 0.42) 55%, rgba(11, 27, 63, 0.62) 100%),
                url('assets/img/logout_bg.jpg') center center / cover no-repeat fixed;
            font-family: 'Plus Jakarta Sans', sans-serif;
            padding: 20px;
        }
        .logout-card {
            width: 100%;
            max-width: 420px;
            background: rgba(255, 255, 255, 0.94);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.45);
            border-radius: 24px;
            padding: 34px 28px;
            text-align: center;
            box-shadow: 0 24px 55px rgba(11, 27, 63, 0.42);
            animation: cardPop 0.28s ease-out;
        }
        @keyframes cardPop {
            from { opacity: 0; transform: translateY(14px) scale(0.97); }
            to   { opacity: 1; transform: translateY(0) scale(1); }
        }
        .logout-icon {
            width: 64px;
            height: 64px;
            border-radius: 18px;
            background: #fee2e2;
            color: #dc2626;
            display: inline-grid;
            place-items: center;
            font-size: 1.8rem;
            margin-bottom: 16px;
        }
    </style>
</head>
<body>
    <div class="logout-card">
        <div class="logout-icon">
            <i class="bi bi-box-arrow-right"></i>
        </div>
        <h4 class="fw-bold text-dark mb-2">Are you sure you want to log out?</h4>
        <p class="text-muted small mb-4">
            You are currently signed in as <strong><?= htmlspecialchars($fullName) ?></strong>. You will need to sign in again to access your account.
        </p>
        <form method="POST" action="logout.php" class="d-flex gap-2">
            <a href="<?= htmlspecialchars($backUrl) ?>" class="btn btn-light border flex-fill py-2 fw-semibold rounded-3">
                Cancel
            </a>
            <button type="submit" name="confirm_logout" value="1" class="btn btn-danger flex-fill py-2 fw-semibold rounded-3">
                <i class="bi bi-box-arrow-right me-1"></i> Yes, Log Out
            </button>
        </form>
    </div>
</body>
</html>
