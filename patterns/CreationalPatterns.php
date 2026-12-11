<?php
require_once __DIR__ . '/../config/config.php';

class DatabaseSingleton {
    private static ?DatabaseSingleton $instance = null;
    private PDO $pdo;

    private function __construct() {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];

            if (DB_HOST !== 'localhost' && DB_HOST !== '127.0.0.1') {
                if (defined('PDO::MYSQL_ATTR_SSL_CA') && defined('DB_SSL_CA') && DB_SSL_CA !== '' && is_file(DB_SSL_CA)) {
                    $options[PDO::MYSQL_ATTR_SSL_CA] = DB_SSL_CA;
                } elseif (defined('PDO::MYSQL_ATTR_SSL_CIPHER')) {
                    $options[PDO::MYSQL_ATTR_SSL_CIPHER] = 'DEFAULT';
                }
                if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                    $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
                }
            }

            $this->pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (Throwable $e) {
            http_response_code(500);
            header("Content-Type: application/json; charset=utf-8");
            die(json_encode(['success' => false, 'message' => 'Database connection failed: ' . $e->getMessage()]));
        }
    }

    public static function getInstance(): DatabaseSingleton {
        if (self::$instance === null) {
            self::$instance = new DatabaseSingleton();
        }
        return self::$instance;
    }

    public function getConnection(): PDO {
        return $this->pdo;
    }
}

interface UserRoleProfile {
    public function getRole(): string;
    public function getHomeUrl(): string;
    public function getBadgeHtml(): string;
    public function getPermissions(): array;
}

class AdminRoleProfile implements UserRoleProfile {
    public function getRole(): string { return 'admin'; }
    public function getHomeUrl(): string { return 'admin_dashboard.php'; }
    public function getBadgeHtml(): string { return '<span class="pill pill-purple">System Admin</span>'; }
    public function getPermissions(): array {
        return [
            'create_owner_accounts', 'approve_courts', 'view_all_courts', 'delete_courts',
            'view_all_users', 'manage_user_status', 'view_analytics', 'view_all_logs'
        ];
    }
}

class CourtOwnerRoleProfile implements UserRoleProfile {
    public function getRole(): string { return 'owner'; }
    public function getHomeUrl(): string { return 'owner_dashboard.php'; }
    public function getBadgeHtml(): string { return '<span class="pill pill-ok">Court Owner</span>'; }
    public function getPermissions(): array {
        return [
            'view_own_courts', 'submit_additional_courts', 'manage_own_courts',
            'upload_own_photos', 'view_own_bookings', 'process_own_bookings',
            'record_walkins', 'issue_receipts', 'manage_own_sessions', 'view_own_logs'
        ];
    }
}

class PlayerRoleProfile implements UserRoleProfile {
    public function getRole(): string { return 'player'; }
    public function getHomeUrl(): string { return 'player_portal.php'; }
    public function getBadgeHtml(): string { return '<span class="pill pill-info">Player</span>'; }
    public function getPermissions(): array {
        return [
            'view_courts', 'create_bookings', 'view_own_bookings',
            'cancel_own_booking', 'join_sessions', 'leave_sessions',
            'favorite_courts', 'submit_reviews'
        ];
    }
}

class UserRoleFactory {
    public static function create(string $role): UserRoleProfile {
        return match (strtolower($role)) {
            'admin' => new AdminRoleProfile(),
            'owner' => new CourtOwnerRoleProfile(),
            default => new PlayerRoleProfile(),
        };
    }
}
?>