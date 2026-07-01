<?php
/**
 * Repair CRM — Tasks API
 * Task CRUD, accept/complete, and view tracking
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../bot/telegram.php';

/**
 * GET /api/v1/tasks
 * List tasks filtered by user role, status, and page
 *
 * Query params:
 *   ?status=created|in_progress|completed
 *   ?page=1 (20 per page)
 *   ?equipment_id=N
 */
function handleListTasks(): void {
    $user = requireAuth();
    $db = getDB();

    $status = $_GET['status'] ?? null;
    $page = max(1, (int)($_GET['page'] ?? 1));
    $equipmentId = $_GET['equipment_id'] ?? null;
    $perPage = 20;
    $offset = ($page - 1) * $perPage;

    // Base query with joins
    $sql = "
        SELECT 
            t.id, t.equipment_id, t.breakdown_type_id, t.description,
            t.status, t.created_at, t.accepted_at, t.completed_at,
            t.completion_comment, t.time_spent_minutes,
            t.created_by, t.accepted_by, t.escalated,
            e.name AS equipment_name,
            ec.name AS category_name,
            bt.name AS breakdown_name,
            COALESCE(t.custom_required_roles, bt.required_roles) AS required_roles,
            creator.name AS created_by_name,
            acceptor.name AS accepted_by_name
        FROM tasks t
        JOIN equipments e ON t.equipment_id = e.id
        JOIN equipment_categories ec ON e.category_id = ec.id
        JOIN breakdown_types bt ON t.breakdown_type_id = bt.id
        JOIN users creator ON t.created_by = creator.id
        LEFT JOIN users acceptor ON t.accepted_by = acceptor.id
    ";

    $where = [];
    $params = [];

    // Role-based filtering
    $role = $user['role'];
    if ($role === 'worker') {
        // Workers see only their own tasks
        $where[] = 't.created_by = ?';
        $params[] = $user['id'];
    } elseif (in_array($role, ['mechanic', 'electrician', 'kipiya'])) {
        // Specialists see tasks where their role is in required_roles, OR tasks they accepted
        $where[] = '(JSON_CONTAINS(COALESCE(t.custom_required_roles, bt.required_roles), ?) OR t.accepted_by = ?)';
        $params[] = json_encode($role);
        $params[] = $user['id'];
    }
    // supervisor and admin see all tasks — no filter

    // Status filter
    if ($status && in_array($status, ['created', 'in_progress', 'completed'])) {
        $where[] = 't.status = ?';
        $params[] = $status;
    }

    // Equipment filter
    if ($equipmentId) {
        $where[] = 't.equipment_id = ?';
        $params[] = (int)$equipmentId;
    }

    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    // Count total for pagination
    $countSql = "SELECT COUNT(*) FROM ({$sql}) AS cnt";
    $countStmt = $db->prepare($countSql);
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    // Order and paginate
    $sql .= ' ORDER BY t.created_at DESC LIMIT ? OFFSET ?';
    $params[] = $perPage;
    $params[] = $offset;

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $tasks = $stmt->fetchAll();

    // Format tasks
    $result = [];
    foreach ($tasks as $task) {
        $result[] = formatTaskListItem($task);
    }

    jsonResponse([
        'tasks' => $result,
        'pagination' => [
            'page'       => $page,
            'per_page'   => $perPage,
            'total'      => $total,
            'total_pages' => (int)ceil($total / $perPage),
        ],
    ]);
}

/**
 * POST /api/v1/tasks
 * Create a new task
 */
function handleCreateTask(): void {
    $user = requireAuth();
    $body = getRequestBody();
    $db = getDB();

    // Validate required fields
    $equipmentId = (int)($body['equipment_id'] ?? 0);
    $breakdownTypeId = (int)($body['breakdown_type_id'] ?? 0);
    $description = trim($body['description'] ?? '');

    if (!$equipmentId || !$breakdownTypeId) {
        jsonResponse(['error' => 'Виберіть обладнання та тип поломки'], 400);
    }

    // Verify equipment exists
    $stmt = $db->prepare('SELECT id FROM equipments WHERE id = ?');
    $stmt->execute([$equipmentId]);
    if (!$stmt->fetch()) {
        jsonResponse(['error' => 'Обладнання не знайдено'], 404);
    }

    // Verify breakdown type exists and belongs to the equipment
    $stmt = $db->prepare('
        SELECT bt.id, bt.name, bt.required_roles, bt.is_custom,
               e.name AS equipment_name,
               ec.name AS category_name
        FROM breakdown_types bt
        JOIN equipments e ON bt.equipment_id = e.id
        JOIN equipment_categories ec ON e.category_id = ec.id
        WHERE bt.id = ? AND bt.equipment_id = ?
    ');
    $stmt->execute([$breakdownTypeId, $equipmentId]);
    $breakdownType = $stmt->fetch();

    if (!$breakdownType) {
        jsonResponse(['error' => 'Тип поломки не знайдено для цього обладнання'], 404);
    }

    // If custom breakdown type, description is required
    if ($breakdownType['is_custom'] && $description === '') {
        jsonResponse(['error' => 'Для типу "Інше" необхідно вказати опис'], 400);
    }

    // Create the task
    $stmt = $db->prepare('
        INSERT INTO tasks (equipment_id, breakdown_type_id, description, status, created_by)
        VALUES (?, ?, ?, \'created\', ?)
    ');
    $stmt->execute([
        $equipmentId,
        $breakdownTypeId,
        $description ?: null,
        $user['id'],
    ]);

    $taskId = (int)$db->lastInsertId();

    // Build task data for Telegram notification
    $taskData = [
        'id'             => $taskId,
        'category_name'  => $breakdownType['category_name'],
        'equipment_name' => $breakdownType['equipment_name'],
        'breakdown_name' => $breakdownType['name'],
        'description'    => $description,
        'required_roles' => $breakdownType['required_roles'],
        'created_at'     => date('Y-m-d H:i:s'),
    ];

    // Send Telegram notification to relevant specialists
    try {
        TelegramBot::notifyMechanics($taskData);
    } catch (\Exception $e) {
        error_log('Telegram notification failed: ' . $e->getMessage());
    }

    // Return created task
    $stmt = $db->prepare('
        SELECT t.*, 
               e.name AS equipment_name,
               ec.name AS category_name,
               bt.name AS breakdown_name,
               bt.required_roles,
               creator.name AS created_by_name
        FROM tasks t
        JOIN equipments e ON t.equipment_id = e.id
        JOIN equipment_categories ec ON e.category_id = ec.id
        JOIN breakdown_types bt ON t.breakdown_type_id = bt.id
        JOIN users creator ON t.created_by = creator.id
        WHERE t.id = ?
    ');
    $stmt->execute([$taskId]);
    $task = $stmt->fetch();

    jsonResponse(['success' => true, 'task' => formatTaskListItem($task)], 201);
}

/**
 * GET /api/v1/tasks/{id}
 * Get task with full details, views, and notified users
 */
function handleGetTask(int $taskId): void {
    $user = requireAuth();
    $db = getDB();

    // Fetch task with joins
    $stmt = $db->prepare('
        SELECT t.*,
               e.name AS equipment_name,
               ec.name AS category_name,
               ec.id AS category_id,
               bt.name AS breakdown_name,
               COALESCE(t.custom_required_roles, bt.required_roles) AS required_roles,
               bt.is_custom,
               creator.name AS created_by_name,
               acceptor.name AS accepted_by_name
        FROM tasks t
        JOIN equipments e ON t.equipment_id = e.id
        JOIN equipment_categories ec ON e.category_id = ec.id
        JOIN breakdown_types bt ON t.breakdown_type_id = bt.id
        JOIN users creator ON t.created_by = creator.id
        LEFT JOIN users acceptor ON t.accepted_by = acceptor.id
        WHERE t.id = ?
    ');
    $stmt->execute([$taskId]);
    $task = $stmt->fetch();

    if (!$task) {
        jsonResponse(['error' => 'Заявку не знайдено'], 404);
    }

    // Get views
    $stmt = $db->prepare('
        SELECT tv.viewed_at, u.id AS user_id, u.name, u.role
        FROM task_views tv
        JOIN users u ON tv.user_id = u.id
        WHERE tv.task_id = ?
        ORDER BY tv.viewed_at ASC
    ');
    $stmt->execute([$taskId]);
    $views = $stmt->fetchAll();

    // Get notified users (users who match required_roles)
    $requiredRoles = json_decode($task['required_roles'], true) ?: [];
    $notifiedUsers = [];

    if (!empty($requiredRoles)) {
        $placeholders = implode(',', array_fill(0, count($requiredRoles), '?'));
        $stmt = $db->prepare("
            SELECT id, name, role, telegram_id 
            FROM users 
            WHERE role IN ({$placeholders})
        ");
        $stmt->execute($requiredRoles);
        $notifiedUsers = $stmt->fetchAll();

        // Mark if they have telegram configured
        foreach ($notifiedUsers as &$nu) {
            $nu['id'] = (int)$nu['id'];
            $nu['has_telegram'] = !empty($nu['telegram_id']);
            $nu['telegram_id'] = $nu['telegram_id'] ? (int)$nu['telegram_id'] : null;
        }
        unset($nu);
    }

    // Format response
    $result = [
        'id'                  => (int)$task['id'],
        'equipment_id'        => (int)$task['equipment_id'],
        'equipment_name'      => $task['equipment_name'],
        'category_id'         => (int)$task['category_id'],
        'category_name'       => $task['category_name'],
        'breakdown_type_id'   => (int)$task['breakdown_type_id'],
        'breakdown_name'      => $task['breakdown_name'],
        'required_roles'      => $requiredRoles,
        'is_custom'           => (bool)$task['is_custom'],
        'description'         => $task['description'],
        'status'              => $task['status'],
        'created_at'          => $task['created_at'],
        'accepted_at'         => $task['accepted_at'],
        'completed_at'        => $task['completed_at'],
        'completion_comment'  => $task['completion_comment'],
        'time_spent_minutes'  => $task['time_spent_minutes'] !== null ? (int)$task['time_spent_minutes'] : null,
        'created_by'          => (int)$task['created_by'],
        'created_by_name'     => $task['created_by_name'],
        'accepted_by'         => $task['accepted_by'] ? (int)$task['accepted_by'] : null,
        'accepted_by_name'    => $task['accepted_by_name'],
        'escalated'           => (bool)$task['escalated'],
        'views'               => array_map(function ($v) {
            return [
                'user_id'   => (int)$v['user_id'],
                'user_name' => $v['name'],
                'role'      => $v['role'],
                'viewed_at' => $v['viewed_at'],
            ];
        }, $views),
        'notified_users'      => $notifiedUsers,
    ];

    jsonResponse(['task' => $result]);
}

/**
 * PUT/POST /api/v1/tasks/{id}/accept
 * Accept task — set status to in_progress
 */
function handleAcceptTask(int $taskId): void {
    $user = requireAuth();
    $db = getDB();

    // Only specialists can accept tasks
    if (!in_array($user['role'], ['mechanic', 'electrician', 'kipiya', 'admin'])) {
        jsonResponse(['error' => 'Тільки спеціалісти можуть приймати заявки'], 403);
    }

    // Fetch task
    $stmt = $db->prepare('SELECT id, status, breakdown_type_id FROM tasks WHERE id = ?');
    $stmt->execute([$taskId]);
    $task = $stmt->fetch();

    if (!$task) {
        jsonResponse(['error' => 'Заявку не знайдено'], 404);
    }

    if ($task['status'] !== 'created') {
        jsonResponse(['error' => 'Заявка вже прийнята або завершена'], 400);
    }

    // Verify user's role matches required_roles (unless admin)
    if ($user['role'] !== 'admin') {
        $stmt = $db->prepare('
            SELECT COALESCE(t.custom_required_roles, bt.required_roles) AS required_roles
            FROM tasks t
            JOIN breakdown_types bt ON t.breakdown_type_id = bt.id
            WHERE t.id = ?
        ');
        $stmt->execute([$taskId]);
        $bt = $stmt->fetch();
        $requiredRoles = json_decode($bt['required_roles'] ?? '[]', true) ?: [];

        if (!in_array($user['role'], $requiredRoles)) {
            jsonResponse(['error' => 'Ваша роль не відповідає цій заявці'], 403);
        }
    }

    // Accept the task
    $stmt = $db->prepare('
        UPDATE tasks 
        SET status = \'in_progress\', accepted_at = NOW(), accepted_by = ?
        WHERE id = ? AND status = \'created\'
    ');
    $stmt->execute([$user['id'], $taskId]);

    if ($stmt->rowCount() === 0) {
        jsonResponse(['error' => 'Не вдалося прийняти заявку'], 409);
    }

    jsonResponse([
        'success' => true,
        'message' => 'Заявку прийнято в роботу',
        'task' => [
            'id'          => $taskId,
            'status'      => 'in_progress',
            'accepted_at' => date('Y-m-d H:i:s'),
            'accepted_by' => (int)$user['id'],
            'accepted_by_name' => $user['name'],
        ],
    ]);
}

/**
 * PUT/POST /api/v1/tasks/{id}/complete
 * Complete task
 */
function handleCompleteTask(int $taskId): void {
    $user = requireAuth();
    $body = getRequestBody();
    $db = getDB();

    // Fetch task
    $stmt = $db->prepare('SELECT id, status, accepted_by FROM tasks WHERE id = ?');
    $stmt->execute([$taskId]);
    $task = $stmt->fetch();

    if (!$task) {
        jsonResponse(['error' => 'Заявку не знайдено'], 404);
    }

    if ($task['status'] !== 'in_progress') {
        jsonResponse(['error' => 'Заявка повинна бути в статусі "В роботі"'], 400);
    }

    // Only the user who accepted or admin can complete
    if ($user['role'] !== 'admin' && (int)$task['accepted_by'] !== (int)$user['id']) {
        jsonResponse(['error' => 'Завершити може тільки виконавець або адмін'], 403);
    }

    $completionComment = trim($body['completion_comment'] ?? '');
    $timeSpent = isset($body['time_spent_minutes']) ? (int)$body['time_spent_minutes'] : null;

    $stmt = $db->prepare('
        UPDATE tasks 
        SET status = \'completed\', 
            completed_at = NOW(), 
            completion_comment = ?,
            time_spent_minutes = ?
        WHERE id = ? AND status = \'in_progress\'
    ');
    $stmt->execute([
        $completionComment ?: null,
        $timeSpent,
        $taskId,
    ]);

    if ($stmt->rowCount() === 0) {
        jsonResponse(['error' => 'Не вдалося завершити заявку'], 409);
    }

    // Trigger Telegram notification
    try {
        TelegramBot::notifyCompletion($taskId);
    } catch (\Throwable $e) {
        error_log('TelegramBot notifyCompletion error: ' . $e->getMessage());
    }

    jsonResponse([
        'success' => true,
        'message' => 'Заявку завершено',
        'task' => [
            'id'                 => $taskId,
            'status'             => 'completed',
            'completed_at'       => date('Y-m-d H:i:s'),
            'completion_comment' => $completionComment ?: null,
            'time_spent_minutes' => $timeSpent,
        ],
    ]);
}

/**
 * POST /api/v1/tasks/{id}/view
 * Track that user has viewed the task
 */
function handleViewTask(int $taskId): void {
    $user = requireAuth();
    $db = getDB();

    // Verify task exists
    $stmt = $db->prepare('SELECT id FROM tasks WHERE id = ?');
    $stmt->execute([$taskId]);
    if (!$stmt->fetch()) {
        jsonResponse(['error' => 'Заявку не знайдено'], 404);
    }

    // Insert view record, ignore if already exists
    $stmt = $db->prepare('
        INSERT INTO task_views (task_id, user_id, viewed_at)
        VALUES (?, ?, NOW())
        ON DUPLICATE KEY UPDATE task_id = task_id
    ');
    $stmt->execute([$taskId, $user['id']]);

    jsonResponse(['success' => true]);
}

/**
 * POST /api/v1/tasks/{id}/redirect
 * Redirect/reassign task to other roles, return to created status
 */
function handleRedirectTask(int $taskId): void {
    $user = requireAuth();
    $body = getRequestBody();
    $db = getDB();

    // Only specialists can redirect tasks
    if (!in_array($user['role'], ['mechanic', 'electrician', 'kipiya', 'admin'])) {
        jsonResponse(['error' => 'Тільки спеціалісти можуть перенаправляти заявки'], 403);
    }

    // Fetch task
    $stmt = $db->prepare('SELECT id, status, accepted_by, description, created_at FROM tasks WHERE id = ?');
    $stmt->execute([$taskId]);
    $task = $stmt->fetch();

    if (!$task) {
        jsonResponse(['error' => 'Заявку не знайдено'], 404);
    }

    if ($task['status'] !== 'in_progress') {
        jsonResponse(['error' => 'Тільки прийняту в роботу заявку можна перенаправити'], 400);
    }

    // Only the user who accepted or admin can redirect
    if ($user['role'] !== 'admin' && (int)$task['accepted_by'] !== (int)$user['id']) {
        jsonResponse(['error' => 'Перенаправити може тільки виконавець або адмін'], 403);
    }

    $comment = trim($body['comment'] ?? '');
    $targetRoles = $body['target_roles'] ?? [];

    if (empty($comment)) {
        jsonResponse(['error' => 'Вкажіть причину перенаправлення (коментар)'], 400);
    }

    if (empty($targetRoles) || !is_array($targetRoles)) {
        jsonResponse(['error' => 'Вкажіть хоча б одну спеціалізацію для перенаправлення'], 400);
    }

    // Validate that roles are valid specialist roles
    $validRoles = ['mechanic', 'electrician', 'kipiya'];
    foreach ($targetRoles as $role) {
        if (!in_array($role, $validRoles)) {
            jsonResponse(['error' => 'Невідома роль для перенаправлення: ' . $role], 400);
        }
    }

    // Helper for Ukrainian role name
    $roleMap = [
        'mechanic' => 'Налагоджувальник',
        'electrician' => 'Електрик',
        'kipiya' => 'КВПіА',
        'admin' => 'Адміністратор'
    ];
    $userRoleUk = $roleMap[$user['role']] ?? $user['role'];

    // Format redirection message to append to description
    $formattedComment = "\n\n🔄 [Перенаправлено з " . $userRoleUk . " (" . $user['name'] . ") " . date('d.m.Y H:i') . "]: " . $comment;

    // Perform update
    $stmt = $db->prepare('
        UPDATE tasks 
        SET status = \'created\', 
            accepted_by = NULL, 
            accepted_at = NULL, 
            escalated = 0,
            custom_required_roles = ?,
            description = CONCAT(COALESCE(description, \'\'), ?)
        WHERE id = ? AND status = \'in_progress\'
    ');
    $stmt->execute([
        json_encode($targetRoles),
        $formattedComment,
        $taskId
    ]);

    if ($stmt->rowCount() === 0) {
        jsonResponse(['error' => 'Не вдалося перенаправити заявку'], 409);
    }

    // Fetch full updated task data for Telegram notification
    $stmt = $db->prepare('
        SELECT t.*, 
               e.name AS equipment_name,
               ec.name AS category_name,
               bt.name AS breakdown_name
        FROM tasks t
        JOIN equipments e ON t.equipment_id = e.id
        JOIN equipment_categories ec ON e.category_id = ec.id
        JOIN breakdown_types bt ON t.breakdown_type_id = bt.id
        WHERE t.id = ?
    ');
    $stmt->execute([$taskId]);
    $updatedTask = $stmt->fetch();

    // Send Telegram notification
    $taskData = [
        'id'               => $taskId,
        'category_name'    => $updatedTask['category_name'],
        'equipment_name'   => $updatedTask['equipment_name'],
        'breakdown_name'   => $updatedTask['breakdown_name'],
        'description'      => $updatedTask['description'],
        'required_roles'   => $targetRoles,
        'created_at'       => $updatedTask['created_at'],
        'is_redirect'      => true,
        'redirect_comment' => $comment,
    ];

    try {
        TelegramBot::notifyMechanics($taskData);
    } catch (\Exception $e) {
        error_log('Telegram redirect notification failed: ' . $e->getMessage());
    }

    jsonResponse([
        'success' => true,
        'message' => 'Заявку успішно перенаправлено',
        'task'    => [
            'id'                  => $taskId,
            'status'              => 'created',
            'custom_required_roles' => $targetRoles,
            'description'         => $updatedTask['description']
        ]
    ]);
}

/**
 * Format a task row for the list response
 */
function formatTaskListItem(array $task): array {
    $requiredRoles = $task['required_roles'] ?? '[]';
    if (is_string($requiredRoles)) {
        $requiredRoles = json_decode($requiredRoles, true) ?: [];
    }

    return [
        'id'                  => (int)$task['id'],
        'equipment_id'        => (int)$task['equipment_id'],
        'equipment_name'      => $task['equipment_name'],
        'category_name'       => $task['category_name'],
        'breakdown_type_id'   => (int)$task['breakdown_type_id'],
        'breakdown_name'      => $task['breakdown_name'],
        'required_roles'      => $requiredRoles,
        'description'         => $task['description'] ?? null,
        'status'              => $task['status'],
        'created_at'          => $task['created_at'],
        'accepted_at'         => $task['accepted_at'] ?? null,
        'completed_at'        => $task['completed_at'] ?? null,
        'completion_comment'  => $task['completion_comment'] ?? null,
        'time_spent_minutes'  => isset($task['time_spent_minutes']) && $task['time_spent_minutes'] !== null ? (int)$task['time_spent_minutes'] : null,
        'created_by'          => (int)$task['created_by'],
        'created_by_name'     => $task['created_by_name'],
        'accepted_by'         => !empty($task['accepted_by']) ? (int)$task['accepted_by'] : null,
        'accepted_by_name'    => $task['accepted_by_name'] ?? null,
        'escalated'           => (bool)($task['escalated'] ?? false),
    ];
}

/**
 * DELETE /api/v1/tasks/{id}
 * Delete a specific task (admin only)
 */
function handleDeleteTask(int $taskId): void {
    $user = requireAuth();
    if ($user['role'] !== 'admin') {
        jsonResponse(['error' => 'Тільки адміністратор може видаляти заявки'], 403);
    }

    $db = getDB();

    // Verify task exists
    $stmt = $db->prepare('SELECT id FROM tasks WHERE id = ?');
    $stmt->execute([$taskId]);
    if (!$stmt->fetch()) {
        jsonResponse(['error' => 'Заявку не знайдено'], 404);
    }

    // Delete task (views are automatically deleted by ON DELETE CASCADE)
    $stmt = $db->prepare('DELETE FROM tasks WHERE id = ?');
    $stmt->execute([$taskId]);

    jsonResponse(['success' => true, 'message' => 'Заявку видалено']);
}

/**
 * DELETE /api/v1/tasks
 * Clear all tasks and views from database (admin only)
 */
function handleClearAllTasks(): void {
    $user = requireAuth();
    if ($user['role'] !== 'admin') {
        jsonResponse(['error' => 'Тільки адміністратор може очистити заявки'], 403);
    }

    $db = getDB();

    // Delete all records
    $db->exec('DELETE FROM task_views');
    $db->exec('DELETE FROM tasks');
    $db->exec('ALTER TABLE tasks AUTO_INCREMENT = 1');

    jsonResponse(['success' => true, 'message' => 'Усі заявки очищено']);
}
