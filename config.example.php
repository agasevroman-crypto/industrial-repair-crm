<?php
/**
 * Repair CRM — Configuration Template
 * Copy this file to config.php and fill in your settings.
 */

// Database Configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'your_database_name');
define('DB_USER', 'your_database_user');
define('DB_PASS', 'your_database_password');
define('DB_CHARSET', 'utf8mb4');

// Telegram Bot Configuration
define('TELEGRAM_BOT_TOKEN', ''); // Set your bot token from @BotFather
define('TELEGRAM_API_URL', 'https://api.telegram.org/bot' . TELEGRAM_BOT_TOKEN);

// Telegram Shared Group Chat IDs for Roles (leave empty if not using)
define('TELEGRAM_CHAT_MECHANIC', '');
define('TELEGRAM_CHAT_ELECTRICIAN', '');
define('TELEGRAM_CHAT_KIPIYA', '');
define('TELEGRAM_CHAT_WORKER', ''); // For completions/updates to workers
define('TELEGRAM_CHAT_SUPERVISOR', ''); // For escalations

// System Settings
define('ESCALATION_MINUTES', 10); // Minutes before escalation to supervisors
define('SESSION_LIFETIME_DAYS', 30); // Session duration in days
define('SITE_URL', 'https://yourdomain.com');
define('TIMEZONE', 'Europe/Kyiv');

// Set timezone
date_default_timezone_set(TIMEZONE);

// Error reporting (disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

/**
 * Get PDO database connection
 */
function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        
        // Auto-migration: ensure custom_required_roles column exists in tasks table
        try {
            $pdo->query("SELECT custom_required_roles FROM tasks LIMIT 1");
        } catch (PDOException $e) {
            try {
                $pdo->exec("ALTER TABLE tasks ADD COLUMN custom_required_roles JSON DEFAULT NULL AFTER escalated");
            } catch (PDOException $ex) {
                // Silently ignore if migration fails
            }
        }

        // Auto-migration: ensure user_sessions table exists
        try {
            $pdo->query("SELECT 1 FROM user_sessions LIMIT 1");
        } catch (PDOException $e) {
            try {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS `user_sessions` (
                        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        `user_id` INT UNSIGNED NOT NULL,
                        `token` VARCHAR(128) NOT NULL UNIQUE,
                        `expires` DATETIME NOT NULL,
                        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
                        INDEX `idx_token` (`token`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            } catch (PDOException $ex) {
                // Silently ignore if migration fails
            }
        }
    }
    return $pdo;
}

/**
 * Send JSON response
 */
function jsonResponse($data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

/**
 * Get authenticated user from session token
 */
function getAuthUser(): ?array {
    $token = $_COOKIE['session_token'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? null;
    
    if ($token && strpos($token, 'Bearer ') === 0) {
        $token = substr($token, 7);
    }
    
    if (!$token) return null;
    
    $db = getDB();

    // 1. Try checking the user_sessions table first
    try {
        $stmt = $db->prepare('
            SELECT u.id, u.name, u.role, u.telegram_id 
            FROM user_sessions s
            JOIN users u ON s.user_id = u.id
            WHERE s.token = ? AND s.expires > NOW()
        ');
        $stmt->execute([$token]);
        $user = $stmt->fetch();
        if ($user) {
            return $user;
        }
    } catch (PDOException $e) {
        // Table might not exist yet or query failed, fall back
    }

    // 2. Fallback to legacy single-session users table column
    try {
        $stmt = $db->prepare('SELECT id, name, role, telegram_id FROM users WHERE session_token = ? AND session_expires > NOW()');
        $stmt->execute([$token]);
        return $stmt->fetch() ?: null;
    } catch (PDOException $e) {
        return null;
    }
}

/**
 * Require authentication — returns user or sends 401
 */
function requireAuth(): array {
    $user = getAuthUser();
    if (!$user) {
        jsonResponse(['error' => 'Unauthorized'], 401);
    }
    return $user;
}

/**
 * Get request body as JSON
 */
function getRequestBody(): array {
    $body = file_get_contents('php://input');
    return json_decode($body, true) ?: [];
}
