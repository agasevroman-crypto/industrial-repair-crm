<?php
/**
 * Repair CRM — Stats API
 * Dashboard statistics and analytics
 */

require_once __DIR__ . '/../../config.php';

/**
 * GET /api/v1/stats
 * Return dashboard statistics
 *
 * Query params:
 *   ?from=YYYY-MM-DD   (start date filter)
 *   ?to=YYYY-MM-DD     (end date filter)
 *   ?equipment_id=N    (filter by equipment)
 */
function handleGetStats(): void {
    $user = requireAuth();

    // Only specialists, supervisors and admin can view stats
    if (!in_array($user['role'], ['mechanic', 'electrician', 'kipiya', 'supervisor', 'admin'])) {
        jsonResponse(['error' => 'Недостатньо прав для перегляду статистики'], 403);
    }

    $db = getDB();

    $from = $_GET['from'] ?? null;
    $to = $_GET['to'] ?? null;
    $equipmentId = $_GET['equipment_id'] ?? null;

    // Build WHERE clause for date/equipment filters
    $where = [];
    $params = [];

    if ($from) {
        $where[] = 't.created_at >= ?';
        $params[] = $from . ' 00:00:00';
    }
    if ($to) {
        $where[] = 't.created_at <= ?';
        $params[] = $to . ' 23:59:59';
    }
    if ($equipmentId) {
        $where[] = 't.equipment_id = ?';
        $params[] = (int)$equipmentId;
    }

    $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    // 1. Total tasks by status
    $sql = "
        SELECT 
            COUNT(*) AS total,
            SUM(CASE WHEN t.status = 'created' THEN 1 ELSE 0 END) AS created,
            SUM(CASE WHEN t.status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress,
            SUM(CASE WHEN t.status = 'completed' THEN 1 ELSE 0 END) AS completed
        FROM tasks t
        {$whereClause}
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $statusCounts = $stmt->fetch();

    // 2. Tasks per day (last 30 days or within range)
    $dailySql = "
        SELECT DATE(t.created_at) AS date, COUNT(*) AS count
        FROM tasks t
        {$whereClause}
        GROUP BY DATE(t.created_at)
        ORDER BY date DESC
        LIMIT 30
    ";
    $stmt = $db->prepare($dailySql);
    $stmt->execute($params);
    $tasksPerDay = $stmt->fetchAll();

    // 3. Average response time (time from created to accepted, in minutes)
    $avgResponseSql = "
        SELECT 
            AVG(TIMESTAMPDIFF(MINUTE, t.created_at, t.accepted_at)) AS avg_response_minutes,
            MIN(TIMESTAMPDIFF(MINUTE, t.created_at, t.accepted_at)) AS min_response_minutes,
            MAX(TIMESTAMPDIFF(MINUTE, t.created_at, t.accepted_at)) AS max_response_minutes
        FROM tasks t
        {$whereClause}
    ";
    // Add condition for accepted tasks
    $responseWhere = !empty($where) ? $whereClause . ' AND t.accepted_at IS NOT NULL' : 'WHERE t.accepted_at IS NOT NULL';
    $avgResponseSql = "
        SELECT 
            AVG(TIMESTAMPDIFF(MINUTE, t.created_at, t.accepted_at)) AS avg_response_minutes,
            MIN(TIMESTAMPDIFF(MINUTE, t.created_at, t.accepted_at)) AS min_response_minutes,
            MAX(TIMESTAMPDIFF(MINUTE, t.created_at, t.accepted_at)) AS max_response_minutes
        FROM tasks t
        {$responseWhere}
    ";
    $stmt = $db->prepare($avgResponseSql);
    $stmt->execute($params);
    $responseTime = $stmt->fetch();

    // 4. Tasks per mechanic/specialist
    $mechanicSql = "
        SELECT 
            u.id, u.name, u.role,
            COUNT(t.id) AS tasks_accepted,
            SUM(CASE WHEN t.status = 'completed' THEN 1 ELSE 0 END) AS tasks_completed,
            AVG(TIMESTAMPDIFF(MINUTE, t.accepted_at, t.completed_at)) AS avg_completion_minutes,
            AVG(t.time_spent_minutes) AS avg_time_spent
        FROM users u
        LEFT JOIN tasks t ON t.accepted_by = u.id
    ";

    $mechanicWhere = [];
    $mechanicParams = [];

    // Only include specialist roles
    $mechanicWhere[] = "u.role IN ('mechanic', 'electrician', 'kipiya')";

    if ($from) {
        $mechanicWhere[] = '(t.created_at >= ? OR t.id IS NULL)';
        $mechanicParams[] = $from . ' 00:00:00';
    }
    if ($to) {
        $mechanicWhere[] = '(t.created_at <= ? OR t.id IS NULL)';
        $mechanicParams[] = $to . ' 23:59:59';
    }
    if ($equipmentId) {
        $mechanicWhere[] = '(t.equipment_id = ? OR t.id IS NULL)';
        $mechanicParams[] = (int)$equipmentId;
    }

    $mechanicSql .= ' WHERE ' . implode(' AND ', $mechanicWhere);
    $mechanicSql .= ' GROUP BY u.id, u.name, u.role ORDER BY tasks_accepted DESC';

    $stmt = $db->prepare($mechanicSql);
    $stmt->execute($mechanicParams);
    $mechanicStats = $stmt->fetchAll();

    $mechanicResult = [];
    foreach ($mechanicStats as $ms) {
        $mechanicResult[] = [
            'id'                     => (int)$ms['id'],
            'name'                   => $ms['name'],
            'role'                   => $ms['role'],
            'tasks_accepted'         => (int)$ms['tasks_accepted'],
            'tasks_completed'        => (int)$ms['tasks_completed'],
            'avg_completion_minutes' => $ms['avg_completion_minutes'] !== null ? round((float)$ms['avg_completion_minutes'], 1) : null,
            'avg_time_spent'         => $ms['avg_time_spent'] !== null ? round((float)$ms['avg_time_spent'], 1) : null,
        ];
    }

    // 5. Equipment breakdown frequency
    $equipmentSql = "
        SELECT 
            e.id AS equipment_id,
            e.name AS equipment_name,
            ec.name AS category_name,
            COUNT(t.id) AS task_count,
            SUM(CASE WHEN t.status = 'created' THEN 1 ELSE 0 END) AS active_tasks
        FROM equipments e
        JOIN equipment_categories ec ON e.category_id = ec.id
        LEFT JOIN tasks t ON t.equipment_id = e.id
    ";

    $eqWhere = [];
    $eqParams = [];

    if ($from) {
        $eqWhere[] = '(t.created_at >= ? OR t.id IS NULL)';
        $eqParams[] = $from . ' 00:00:00';
    }
    if ($to) {
        $eqWhere[] = '(t.created_at <= ? OR t.id IS NULL)';
        $eqParams[] = $to . ' 23:59:59';
    }
    if ($equipmentId) {
        $eqWhere[] = 'e.id = ?';
        $eqParams[] = (int)$equipmentId;
    }

    if (!empty($eqWhere)) {
        $equipmentSql .= ' WHERE ' . implode(' AND ', $eqWhere);
    }

    $equipmentSql .= ' GROUP BY e.id, e.name, ec.name ORDER BY task_count DESC LIMIT 20';

    $stmt = $db->prepare($equipmentSql);
    $stmt->execute($eqParams);
    $equipmentStats = $stmt->fetchAll();

    $equipmentResult = [];
    foreach ($equipmentStats as $es) {
        $equipmentResult[] = [
            'equipment_id'   => (int)$es['equipment_id'],
            'equipment_name' => $es['equipment_name'],
            'category_name'  => $es['category_name'],
            'task_count'     => (int)$es['task_count'],
            'active_tasks'   => (int)$es['active_tasks'],
        ];
    }

    // 6. Escalation stats
    $escalationSql = "
        SELECT 
            COUNT(*) AS total_escalated,
            AVG(TIMESTAMPDIFF(MINUTE, t.created_at, t.accepted_at)) AS avg_response_after_escalation
        FROM tasks t
        WHERE t.escalated = 1
    ";
    if ($from) {
        $escalationSql .= ' AND t.created_at >= ?';
    }
    if ($to) {
        $escalationSql .= ' AND t.created_at <= ?';
    }
    $escParams = [];
    if ($from) $escParams[] = $from . ' 00:00:00';
    if ($to) $escParams[] = $to . ' 23:59:59';

    $stmt = $db->prepare($escalationSql);
    $stmt->execute($escParams);
    $escalationStats = $stmt->fetch();

    // 7. Recent tasks
    $recentSql = "
        SELECT 
            t.id, 
            t.status, 
            t.created_at,
            eq.name as equipment_name,
            cat.name as category_name,
            bt.name as breakdown_name
        FROM tasks t
        JOIN equipments eq ON t.equipment_id = eq.id
        JOIN equipment_categories cat ON eq.category_id = cat.id
        JOIN breakdown_types bt ON t.breakdown_type_id = bt.id
        ORDER BY t.id DESC
        LIMIT 5
    ";
    $recentTasks = $db->query($recentSql)->fetchAll();

    // 8. Stats by department (role)
    $deptSql = "
        SELECT 
            u.role,
            COUNT(t.id) AS tasks_accepted,
            SUM(CASE WHEN t.status = 'completed' THEN 1 ELSE 0 END) AS tasks_completed,
            AVG(TIMESTAMPDIFF(MINUTE, t.created_at, t.accepted_at)) AS avg_acceptance_minutes,
            AVG(TIMESTAMPDIFF(MINUTE, t.accepted_at, t.completed_at)) AS avg_completion_minutes
        FROM tasks t
        JOIN users u ON t.accepted_by = u.id
        WHERE u.role IN ('mechanic', 'electrician', 'kipiya')
    ";

    $deptWhere = [];
    $deptParams = [];

    if ($from) {
        $deptWhere[] = 't.created_at >= ?';
        $deptParams[] = $from . ' 00:00:00';
    }
    if ($to) {
        $deptWhere[] = 't.created_at <= ?';
        $deptParams[] = $to . ' 23:59:59';
    }
    if ($equipmentId) {
        $deptWhere[] = 't.equipment_id = ?';
        $deptParams[] = (int)$equipmentId;
    }

    if (!empty($deptWhere)) {
        $deptSql .= ' AND ' . implode(' AND ', $deptWhere);
    }
    $deptSql .= ' GROUP BY u.role';

    $stmt = $db->prepare($deptSql);
    $stmt->execute($deptParams);
    $deptStats = $stmt->fetchAll();

    $deptResult = [];
    $rolesToKeys = [
        'mechanic' => 'Налагоджувальники', 
        'electrician' => 'Електрики', 
        'kipiya' => 'КВПіА'
    ];
    
    foreach ($rolesToKeys as $role => $label) {
        $found = false;
        foreach ($deptStats as $ds) {
            if ($ds['role'] === $role) {
                $deptResult[] = [
                    'role' => $role,
                    'label' => $label,
                    'tasks_accepted' => (int)$ds['tasks_accepted'],
                    'tasks_completed' => (int)$ds['tasks_completed'],
                    'avg_acceptance_minutes' => $ds['avg_acceptance_minutes'] !== null ? round((float)$ds['avg_acceptance_minutes'], 1) : null,
                    'avg_completion_minutes' => $ds['avg_completion_minutes'] !== null ? round((float)$ds['avg_completion_minutes'], 1) : null,
                ];
                $found = true;
                break;
            }
        }
        if (!$found) {
            $deptResult[] = [
                'role' => $role,
                'label' => $label,
                'tasks_accepted' => 0,
                'tasks_completed' => 0,
                'avg_acceptance_minutes' => null,
                'avg_completion_minutes' => null,
            ];
        }
    }

    // 9. Stats by worker (creator)
    $workerSql = "
        SELECT 
            u.id, u.name,
            COUNT(t.id) AS tasks_created
        FROM users u
        LEFT JOIN tasks t ON t.created_by = u.id
    ";

    $workerWhere = [];
    $workerParams = [];

    $workerWhere[] = "u.role = 'worker'";

    if ($from) {
        $workerWhere[] = '(t.created_at >= ? OR t.id IS NULL)';
        $workerParams[] = $from . ' 00:00:00';
    }
    if ($to) {
        $workerWhere[] = '(t.created_at <= ? OR t.id IS NULL)';
        $workerParams[] = $to . ' 23:59:59';
    }
    if ($equipmentId) {
        $workerWhere[] = '(t.equipment_id = ? OR t.id IS NULL)';
        $workerParams[] = (int)$equipmentId;
    }

    $workerSql .= ' WHERE ' . implode(' AND ', $workerWhere);
    $workerSql .= ' GROUP BY u.id, u.name ORDER BY tasks_created DESC';

    $stmt = $db->prepare($workerSql);
    $stmt->execute($workerParams);
    $workerStats = $stmt->fetchAll();

    $workerResult = [];
    foreach ($workerStats as $ws) {
        $workerResult[] = [
            'id'            => (int)$ws['id'],
            'name'          => $ws['name'],
            'tasks_created' => (int)$ws['tasks_created'],
        ];
    }

    jsonResponse([
        'stats' => [
            'tasks_by_status' => [
                'total'       => (int)$statusCounts['total'],
                'created'     => (int)$statusCounts['created'],
                'in_progress' => (int)$statusCounts['in_progress'],
                'completed'   => (int)$statusCounts['completed'],
            ],
            'tasks_per_day'   => array_map(function ($d) {
                return [
                    'date'  => $d['date'],
                    'count' => (int)$d['count'],
                ];
            }, $tasksPerDay),
            'response_time'   => [
                'avg_minutes' => $responseTime['avg_response_minutes'] !== null ? round((float)$responseTime['avg_response_minutes'], 1) : null,
                'min_minutes' => $responseTime['min_response_minutes'] !== null ? (int)$responseTime['min_response_minutes'] : null,
                'max_minutes' => $responseTime['max_response_minutes'] !== null ? (int)$responseTime['max_response_minutes'] : null,
            ],
            'per_mechanic'    => $mechanicResult,
            'per_equipment'   => $equipmentResult,
            'per_department'  => $deptResult,
            'per_worker'      => $workerResult,
            'escalation'      => [
                'total_escalated'                => (int)$escalationStats['total_escalated'],
                'avg_response_after_escalation'  => $escalationStats['avg_response_after_escalation'] !== null ? round((float)$escalationStats['avg_response_after_escalation'], 1) : null,
            ],
            'recent_tasks'    => $recentTasks,
        ],
        'filters' => [
            'from'         => $from,
            'to'           => $to,
            'equipment_id' => $equipmentId ? (int)$equipmentId : null,
        ],
    ]);
}
