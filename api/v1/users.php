<?php
/**
 * Repair CRM — Users API
 * Admin-only user management
 */

require_once __DIR__ . '/../../config.php';

/**
 * Require admin role
 */
function requireAdmin(): array {
    $user = requireAuth();
    if ($user['role'] !== 'admin') {
        jsonResponse(['error' => 'Доступ заборонено. Потрібні права адміністратора'], 403);
    }
    return $user;
}

/**
 * GET /api/v1/users
 * List all users
 */
function handleListUsers(): void {
    requireAdmin();
    $db = getDB();

    $stmt = $db->query('
        SELECT id, name, username, role, telegram_id, created_at 
        FROM users 
        ORDER BY created_at DESC
    ');
    $users = $stmt->fetchAll();

    $result = [];
    foreach ($users as $u) {
        $result[] = [
            'id'          => (int)$u['id'],
            'name'        => $u['name'],
            'username'    => $u['username'],
            'role'        => $u['role'],
            'telegram_id' => $u['telegram_id'] ? (int)$u['telegram_id'] : null,
            'created_at'  => $u['created_at'],
        ];
    }

    jsonResponse(['users' => $result]);
}

/**
 * POST /api/v1/users
 * Create a new user
 */
function handleCreateUser(): void {
    requireAdmin();
    $body = getRequestBody();
    $db = getDB();

    $name = trim($body['name'] ?? '');
    $username = trim($body['username'] ?? '');
    $password = $body['password'] ?? '';
    $role = $body['role'] ?? 'worker';
    $telegramId = !empty($body['telegram_id']) ? (int)$body['telegram_id'] : null;

    // Validation
    if ($name === '' || $username === '' || $password === '') {
        jsonResponse(['error' => "Ім'я, логін та пароль обов'язкові"], 400);
    }

    $validRoles = ['worker', 'mechanic', 'electrician', 'kipiya', 'supervisor', 'admin'];
    if (!in_array($role, $validRoles)) {
        jsonResponse(['error' => 'Невірна роль'], 400);
    }

    if (strlen($password) < 4) {
        jsonResponse(['error' => 'Пароль повинен містити мінімум 4 символи'], 400);
    }

    // Check username uniqueness
    $stmt = $db->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute([$username]);
    if ($stmt->fetch()) {
        jsonResponse(['error' => 'Користувач з таким логіном вже існує'], 409);
    }

    $passwordHash = password_hash($password, PASSWORD_BCRYPT);

    $stmt = $db->prepare('
        INSERT INTO users (name, username, password_hash, role, telegram_id) 
        VALUES (?, ?, ?, ?, ?)
    ');
    $stmt->execute([$name, $username, $passwordHash, $role, $telegramId]);
    $userId = (int)$db->lastInsertId();

    jsonResponse([
        'success' => true,
        'user' => [
            'id'          => $userId,
            'name'        => $name,
            'username'    => $username,
            'role'        => $role,
            'telegram_id' => $telegramId,
        ],
    ], 201);
}

/**
 * PUT /api/v1/users/{id}
 * Update user
 */
function handleUpdateUser(int $userId): void {
    requireAdmin();
    $body = getRequestBody();
    $db = getDB();

    // Verify user exists
    $stmt = $db->prepare('SELECT id, username FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $existing = $stmt->fetch();

    if (!$existing) {
        jsonResponse(['error' => 'Користувача не знайдено'], 404);
    }

    $name = trim($body['name'] ?? '');
    $username = trim($body['username'] ?? '');
    $role = $body['role'] ?? null;
    $telegramId = array_key_exists('telegram_id', $body) ? ($body['telegram_id'] ? (int)$body['telegram_id'] : null) : null;
    $password = $body['password'] ?? null;

    if ($name === '' || $username === '') {
        jsonResponse(['error' => "Ім'я та логін обов'язкові"], 400);
    }

    $validRoles = ['worker', 'mechanic', 'electrician', 'kipiya', 'supervisor', 'admin'];
    if ($role && !in_array($role, $validRoles)) {
        jsonResponse(['error' => 'Невірна роль'], 400);
    }

    // Check username uniqueness (if changed)
    if ($username !== $existing['username']) {
        $stmt = $db->prepare('SELECT id FROM users WHERE username = ? AND id != ?');
        $stmt->execute([$username, $userId]);
        if ($stmt->fetch()) {
            jsonResponse(['error' => 'Користувач з таким логіном вже існує'], 409);
        }
    }

    // Build update
    $fields = ['name = ?', 'username = ?', 'role = ?', 'telegram_id = ?'];
    $params = [$name, $username, $role, $telegramId];

    // Update password if provided
    if ($password !== null && $password !== '') {
        if (strlen($password) < 4) {
            jsonResponse(['error' => 'Пароль повинен містити мінімум 4 символи'], 400);
        }
        $fields[] = 'password_hash = ?';
        $params[] = password_hash($password, PASSWORD_BCRYPT);
    }

    $params[] = $userId;
    $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ?';

    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    jsonResponse([
        'success' => true,
        'user' => [
            'id'          => $userId,
            'name'        => $name,
            'username'    => $username,
            'role'        => $role,
            'telegram_id' => $telegramId,
        ],
    ]);
}

/**
 * DELETE /api/v1/users/{id}
 * Delete user
 */
function handleDeleteUser(int $userId): void {
    $admin = requireAdmin();
    $db = getDB();

    // Prevent self-deletion
    if ((int)$admin['id'] === $userId) {
        jsonResponse(['error' => 'Не можна видалити власний акаунт'], 400);
    }

    // Verify user exists
    $stmt = $db->prepare('SELECT id, name FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();

    if (!$user) {
        jsonResponse(['error' => 'Користувача не знайдено'], 404);
    }

    // Check if user has tasks
    $stmt = $db->prepare('SELECT COUNT(*) FROM tasks WHERE created_by = ? OR accepted_by = ?');
    $stmt->execute([$userId, $userId]);
    $taskCount = (int)$stmt->fetchColumn();

    if ($taskCount > 0) {
        jsonResponse(['error' => "Неможливо видалити користувача, який має {$taskCount} заявок"], 400);
    }

    $stmt = $db->prepare('DELETE FROM users WHERE id = ?');
    $stmt->execute([$userId]);

    jsonResponse([
        'success' => true,
        'message' => "Користувача \"{$user['name']}\" видалено",
    ]);
}
