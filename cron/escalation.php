<?php
/**
 * Repair CRM — Escalation Cron Job
 *
 * Finds tasks that have been in 'created' status for longer than ESCALATION_MINUTES
 * and haven't been escalated yet. Sends notifications to supervisors with
 * information about who viewed / didn't view the task.
 *
 * Run via cron every minute:
 * * * * * * /usr/bin/php /path/to/cron/escalation.php >> /var/log/escalation.log 2>&1
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../bot/telegram.php';

// Ensure this runs from CLI or from a trusted source
if (php_sapi_name() !== 'cli') {
    // Allow web access with a secret key for environments without cron
    $secret = $_GET['key'] ?? '';
    if ($secret !== md5(DB_PASS . 'escalation')) {
        http_response_code(403);
        echo 'Forbidden';
        exit;
    }
}

echo "[" . date('Y-m-d H:i:s') . "] Escalation check started\n";

$db = getDB();

// Find tasks that need escalation:
// - status = 'created' (not accepted yet)
// - created more than ESCALATION_MINUTES ago
// - not yet escalated
$stmt = $db->prepare("
    SELECT 
        t.id, t.equipment_id, t.breakdown_type_id, t.description,
        t.status, t.created_at, t.created_by, t.escalated,
        e.name AS equipment_name,
        ec.name AS category_name,
        bt.name AS breakdown_name,
        COALESCE(t.custom_required_roles, bt.required_roles) AS required_roles
    FROM tasks t
    JOIN equipments e ON t.equipment_id = e.id
    JOIN equipment_categories ec ON e.category_id = ec.id
    JOIN breakdown_types bt ON t.breakdown_type_id = bt.id
    WHERE t.status = 'created'
      AND t.escalated = 0
      AND t.created_at < DATE_SUB(NOW(), INTERVAL ? MINUTE)
    ORDER BY t.created_at ASC
");
$stmt->execute([ESCALATION_MINUTES]);
$tasks = $stmt->fetchAll();

if (empty($tasks)) {
    echo "[" . date('Y-m-d H:i:s') . "] No tasks to escalate\n";
    exit;
}

echo "[" . date('Y-m-d H:i:s') . "] Found " . count($tasks) . " task(s) to escalate\n";

foreach ($tasks as $task) {
    $taskId = (int)$task['id'];
    echo "[" . date('Y-m-d H:i:s') . "] Processing task #{$taskId}\n";

    // Get who has viewed this task
    $stmt = $db->prepare('
        SELECT u.id, u.name, u.role, tv.viewed_at
        FROM task_views tv
        JOIN users u ON tv.user_id = u.id
        WHERE tv.task_id = ?
    ');
    $stmt->execute([$taskId]);
    $viewedUsers = $stmt->fetchAll();

    // Get required roles for this breakdown type
    $requiredRoles = json_decode($task['required_roles'], true) ?: [];

    // Get all users with required roles
    $notViewedUsers = [];
    if (!empty($requiredRoles)) {
        $placeholders = implode(',', array_fill(0, count($requiredRoles), '?'));
        $stmt = $db->prepare("
            SELECT id, name, role, telegram_id
            FROM users 
            WHERE role IN ({$placeholders})
        ");
        $stmt->execute($requiredRoles);
        $allTargetUsers = $stmt->fetchAll();

        // Find users who haven't viewed
        $viewedUserIds = array_column($viewedUsers, 'id');
        foreach ($allTargetUsers as $targetUser) {
            if (!in_array($targetUser['id'], $viewedUserIds)) {
                $notViewedUsers[] = $targetUser;
            }
        }
    }

    // Send escalation notification to supervisors
    try {
        TelegramBot::notifyEscalation($task, $viewedUsers, $notViewedUsers);
        echo "[" . date('Y-m-d H:i:s') . "] Escalation sent for task #{$taskId}\n";
    } catch (\Exception $e) {
        echo "[" . date('Y-m-d H:i:s') . "] ERROR sending escalation for task #{$taskId}: " . $e->getMessage() . "\n";
        error_log("Escalation error for task #{$taskId}: " . $e->getMessage());
    }

    // Mark task as escalated
    $stmt = $db->prepare('UPDATE tasks SET escalated = 1 WHERE id = ?');
    $stmt->execute([$taskId]);

    echo "[" . date('Y-m-d H:i:s') . "] Task #{$taskId} marked as escalated\n";
}

echo "[" . date('Y-m-d H:i:s') . "] Escalation check completed\n";
