<?php
/**
 * Repair CRM — Equipment API
 * Returns the full equipment tree: categories → equipments → breakdown_types
 */

require_once __DIR__ . '/../../config.php';

/**
 * GET /api/v1/equipment
 * Return full equipment hierarchy
 */
function handleGetEquipment(): void {
    requireAuth();

    $db = getDB();

    // Fetch all categories
    $categories = $db->query('
        SELECT id, name, sort_order 
        FROM equipment_categories 
        ORDER BY sort_order, id
    ')->fetchAll();

    // Fetch all equipments
    $equipments = $db->query('
        SELECT id, category_id, name, sort_order 
        FROM equipments 
        ORDER BY sort_order, id
    ')->fetchAll();

    // Fetch all breakdown types
    $breakdownTypes = $db->query('
        SELECT id, equipment_id, name, required_roles, is_custom, sort_order 
        FROM breakdown_types 
        ORDER BY sort_order, id
    ')->fetchAll();

    // Index breakdown types by equipment_id
    $btByEquipment = [];
    foreach ($breakdownTypes as $bt) {
        $bt['id'] = (int)$bt['id'];
        $bt['equipment_id'] = (int)$bt['equipment_id'];
        $bt['is_custom'] = (bool)$bt['is_custom'];
        $bt['sort_order'] = (int)$bt['sort_order'];
        $bt['required_roles'] = json_decode($bt['required_roles'], true) ?: [];
        $btByEquipment[$bt['equipment_id']][] = $bt;
    }

    // Index equipments by category_id, attach breakdown_types
    $eqByCategory = [];
    foreach ($equipments as $eq) {
        $eq['id'] = (int)$eq['id'];
        $eq['category_id'] = (int)$eq['category_id'];
        $eq['sort_order'] = (int)$eq['sort_order'];
        $eq['breakdown_types'] = $btByEquipment[$eq['id']] ?? [];
        $eqByCategory[$eq['category_id']][] = $eq;
    }

    // Build tree
    $tree = [];
    foreach ($categories as $cat) {
        $cat['id'] = (int)$cat['id'];
        $cat['sort_order'] = (int)$cat['sort_order'];
        $cat['equipments'] = $eqByCategory[$cat['id']] ?? [];
        $tree[] = $cat;
    }

    jsonResponse(['categories' => $tree]);
}

/**
 * Helper to check admin permission
 */
function requireAdmin(): array {
    $user = requireAuth();
    if ($user['role'] !== 'admin') {
        jsonResponse(['error' => 'Тільки адміністратор може редагувати структуру обладнання'], 403);
    }
    return $user;
}

/**
 * POST /api/v1/equipment/categories
 */
function handleCreateCategory(): void {
    requireAdmin();
    $body = getRequestBody();
    $name = trim($body['name'] ?? '');
    $sort_order = (int)($body['sort_order'] ?? 0);

    if ($name === '') {
        jsonResponse(['error' => 'Назва категорії обов’язкова'], 400);
    }

    $db = getDB();
    $stmt = $db->prepare('INSERT INTO equipment_categories (name, sort_order) VALUES (?, ?)');
    $stmt->execute([$name, $sort_order]);

    jsonResponse(['success' => true, 'id' => (int)$db->lastInsertId()]);
}

/**
 * PUT /api/v1/equipment/categories/{id}
 */
function handleUpdateCategory(int $id): void {
    requireAdmin();
    $body = getRequestBody();
    $name = trim($body['name'] ?? '');
    $sort_order = (int)($body['sort_order'] ?? 0);

    if ($name === '') {
        jsonResponse(['error' => 'Назва категорії обов’язкова'], 400);
    }

    $db = getDB();
    $stmt = $db->prepare('UPDATE equipment_categories SET name = ?, sort_order = ? WHERE id = ?');
    $stmt->execute([$name, $sort_order, $id]);

    jsonResponse(['success' => true]);
}

/**
 * DELETE /api/v1/equipment/categories/{id}
 */
function handleDeleteCategory(int $id): void {
    requireAdmin();
    $db = getDB();
    $stmt = $db->prepare('DELETE FROM equipment_categories WHERE id = ?');
    $stmt->execute([$id]);
    jsonResponse(['success' => true]);
}

/**
 * POST /api/v1/equipment/items
 */
function handleCreateEquipment(): void {
    requireAdmin();
    $body = getRequestBody();
    $category_id = (int)($body['category_id'] ?? 0);
    $name = trim($body['name'] ?? '');
    $sort_order = (int)($body['sort_order'] ?? 0);

    if ($category_id <= 0 || $name === '') {
        jsonResponse(['error' => 'Некоректні дані обладнання'], 400);
    }

    $db = getDB();
    $stmt = $db->prepare('INSERT INTO equipments (category_id, name, sort_order) VALUES (?, ?, ?)');
    $stmt->execute([$category_id, $name, $sort_order]);

    jsonResponse(['success' => true, 'id' => (int)$db->lastInsertId()]);
}

/**
 * PUT /api/v1/equipment/items/{id}
 */
function handleUpdateEquipment(int $id): void {
    requireAdmin();
    $body = getRequestBody();
    $category_id = (int)($body['category_id'] ?? 0);
    $name = trim($body['name'] ?? '');
    $sort_order = (int)($body['sort_order'] ?? 0);

    if ($category_id <= 0 || $name === '') {
        jsonResponse(['error' => 'Некоректні дані обладнання'], 400);
    }

    $db = getDB();
    $stmt = $db->prepare('UPDATE equipments SET category_id = ?, name = ?, sort_order = ? WHERE id = ?');
    $stmt->execute([$category_id, $name, $sort_order, $id]);

    jsonResponse(['success' => true]);
}

/**
 * DELETE /api/v1/equipment/items/{id}
 */
function handleDeleteEquipment(int $id): void {
    requireAdmin();
    $db = getDB();
    $stmt = $db->prepare('DELETE FROM equipments WHERE id = ?');
    $stmt->execute([$id]);
    jsonResponse(['success' => true]);
}

/**
 * POST /api/v1/equipment/breakdowns
 */
function handleCreateBreakdown(): void {
    requireAdmin();
    $body = getRequestBody();
    $equipment_id = (int)($body['equipment_id'] ?? 0);
    $name = trim($body['name'] ?? '');
    $required_roles = $body['required_roles'] ?? [];
    $is_custom = (int)($body['is_custom'] ?? 0);
    $sort_order = (int)($body['sort_order'] ?? 0);

    if ($equipment_id <= 0 || $name === '') {
        jsonResponse(['error' => 'Некоректні дані поломки'], 400);
    }

    $required_roles_json = json_encode($required_roles, JSON_UNESCAPED_UNICODE);

    $db = getDB();
    $stmt = $db->prepare('INSERT INTO breakdown_types (equipment_id, name, required_roles, is_custom, sort_order) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$equipment_id, $name, $required_roles_json, $is_custom, $sort_order]);

    jsonResponse(['success' => true, 'id' => (int)$db->lastInsertId()]);
}

/**
 * PUT /api/v1/equipment/breakdowns/{id}
 */
function handleUpdateBreakdown(int $id): void {
    requireAdmin();
    $body = getRequestBody();
    $equipment_id = (int)($body['equipment_id'] ?? 0);
    $name = trim($body['name'] ?? '');
    $required_roles = $body['required_roles'] ?? [];
    $is_custom = (int)($body['is_custom'] ?? 0);
    $sort_order = (int)($body['sort_order'] ?? 0);

    if ($equipment_id <= 0 || $name === '') {
        jsonResponse(['error' => 'Некоректні дані поломки'], 400);
    }

    $required_roles_json = json_encode($required_roles, JSON_UNESCAPED_UNICODE);

    $db = getDB();
    $stmt = $db->prepare('UPDATE breakdown_types SET equipment_id = ?, name = ?, required_roles = ?, is_custom = ?, sort_order = ? WHERE id = ?');
    $stmt->execute([$equipment_id, $name, $required_roles_json, $is_custom, $sort_order, $id]);

    jsonResponse(['success' => true]);
}

/**
 * DELETE /api/v1/equipment/breakdowns/{id}
 */
function handleDeleteBreakdown(int $id): void {
    requireAdmin();
    $db = getDB();
    $stmt = $db->prepare('DELETE FROM breakdown_types WHERE id = ?');
    $stmt->execute([$id]);
    jsonResponse(['success' => true]);
}
