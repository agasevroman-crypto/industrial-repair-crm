<?php
/**
 * Repair CRM — Auth API
 * Handles login, logout, and current user retrieval
 */

require_once __DIR__ . '/../../config.php';

/**
 * POST /api/v1/auth/login
 * Authenticate user with username/password, generate session token
 */
function handleLogin(): void {
    $body = getRequestBody();

    $username = trim($body['username'] ?? '');
    $password = $body['password'] ?? '';

    if ($username === '' || $password === '') {
        jsonResponse(['error' => 'Введіть логін та пароль'], 400);
    }

    $db = getDB();

    // Find user by username
    $stmt = $db->prepare('SELECT id, name, username, password_hash, role, telegram_id FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        jsonResponse(['error' => 'Невірний логін або пароль'], 401);
    }

    // Generate secure session token
    $token = bin2hex(random_bytes(64));
    $expires = date('Y-m-d H:i:s', time() + SESSION_LIFETIME_DAYS * 86400);

    // Save session token to database
    try {
        $stmt = $db->prepare('INSERT INTO user_sessions (user_id, token, expires) VALUES (?, ?, ?)');
        $stmt->execute([$user['id'], $token, $expires]);
    } catch (PDOException $e) {
        // Fallback to legacy single-session behavior in users table
        $stmt = $db->prepare('UPDATE users SET session_token = ?, session_expires = ? WHERE id = ?');
        $stmt->execute([$token, $expires, $user['id']]);
    }

    // Set cookie for 30 days
    setcookie('session_token', $token, [
        'expires'  => time() + SESSION_LIFETIME_DAYS * 86400,
        'path'     => '/',
        'secure'   => true,
        'httponly'  => true,
        'samesite' => 'Lax',
    ]);

    jsonResponse([
        'success' => true,
        'user' => [
            'id'          => (int)$user['id'],
            'name'        => $user['name'],
            'username'    => $user['username'],
            'role'        => $user['role'],
            'telegram_id' => $user['telegram_id'] ? (int)$user['telegram_id'] : null,
        ],
        'token' => $token,
    ]);
}

/**
 * POST /api/v1/auth/logout
 * Clear user session
 */
function handleLogout(): void {
    $token = $_COOKIE['session_token'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? null;
    if ($token && strpos($token, 'Bearer ') === 0) {
        $token = substr($token, 7);
    }

    if ($token) {
        $db = getDB();
        try {
            $stmt = $db->prepare('DELETE FROM user_sessions WHERE token = ?');
            $stmt->execute([$token]);
        } catch (PDOException $e) {
            // Fallback: clear session token in users table
            $user = getAuthUser();
            if ($user) {
                $stmt = $db->prepare('UPDATE users SET session_token = NULL, session_expires = NULL WHERE id = ?');
                $stmt->execute([$user['id']]);
            }
        }
    }

    // Clear cookie
    setcookie('session_token', '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'secure'   => true,
        'httponly'  => true,
        'samesite' => 'Lax',
    ]);

    jsonResponse(['success' => true, 'message' => 'Вихід виконано']);
}

/**
 * GET /api/v1/auth/me
 * Return current authenticated user
 */
function handleMe(): void {
    $user = requireAuth();

    jsonResponse([
        'user' => [
            'id'          => (int)$user['id'],
            'name'        => $user['name'],
            'role'        => $user['role'],
            'telegram_id' => $user['telegram_id'] ? (int)$user['telegram_id'] : null,
        ],
    ]);
}
