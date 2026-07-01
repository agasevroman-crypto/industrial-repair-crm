<?php
/**
 * Repair CRM — Main Router
 * Routes all requests to appropriate handlers
 */

require_once __DIR__ . '/config.php';

// Parse the request
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];

// Remove trailing slash
$uri = rtrim($uri, '/');
if ($uri === '') $uri = '/';

// ============================================================
// API Routes
// ============================================================
if (strpos($uri, '/api/v1/') === 0) {
    header('Content-Type: application/json; charset=utf-8');
    
    // Auth endpoints
    if ($uri === '/api/v1/auth/login' && $method === 'POST') {
        require __DIR__ . '/api/v1/auth.php';
        handleLogin();
        exit;
    }
    
    if ($uri === '/api/v1/auth/logout' && $method === 'POST') {
        require __DIR__ . '/api/v1/auth.php';
        handleLogout();
        exit;
    }
    
    if ($uri === '/api/v1/auth/me' && $method === 'GET') {
        require __DIR__ . '/api/v1/auth.php';
        handleMe();
        exit;
    }
    
    // Equipment endpoints
    if ($uri === '/api/v1/equipment' && $method === 'GET') {
        require __DIR__ . '/api/v1/equipment.php';
        handleGetEquipment();
        exit;
    }

    if ($uri === '/api/v1/equipment/categories' && $method === 'POST') {
        require __DIR__ . '/api/v1/equipment.php';
        handleCreateCategory();
        exit;
    }
    
    if (preg_match('#^/api/v1/equipment/categories/(\d+)$#', $uri, $matches)) {
        $id = (int)$matches[1];
        require __DIR__ . '/api/v1/equipment.php';
        if ($method === 'PUT') handleUpdateCategory($id);
        if ($method === 'DELETE') handleDeleteCategory($id);
        exit;
    }

    if ($uri === '/api/v1/equipment/items' && $method === 'POST') {
        require __DIR__ . '/api/v1/equipment.php';
        handleCreateEquipment();
        exit;
    }
    
    if (preg_match('#^/api/v1/equipment/items/(\d+)$#', $uri, $matches)) {
        $id = (int)$matches[1];
        require __DIR__ . '/api/v1/equipment.php';
        if ($method === 'PUT') handleUpdateEquipment($id);
        if ($method === 'DELETE') handleDeleteEquipment($id);
        exit;
    }

    if ($uri === '/api/v1/equipment/breakdowns' && $method === 'POST') {
        require __DIR__ . '/api/v1/equipment.php';
        handleCreateBreakdown();
        exit;
    }
    
    if (preg_match('#^/api/v1/equipment/breakdowns/(\d+)$#', $uri, $matches)) {
        $id = (int)$matches[1];
        require __DIR__ . '/api/v1/equipment.php';
        if ($method === 'PUT') handleUpdateBreakdown($id);
        if ($method === 'DELETE') handleDeleteBreakdown($id);
        exit;
    }
    
    // Tasks endpoints
    if ($uri === '/api/v1/tasks' && $method === 'GET') {
        require __DIR__ . '/api/v1/tasks.php';
        handleListTasks();
        exit;
    }
    
    if ($uri === '/api/v1/tasks' && $method === 'POST') {
        require __DIR__ . '/api/v1/tasks.php';
        handleCreateTask();
        exit;
    }
    
    if ($uri === '/api/v1/tasks' && $method === 'DELETE') {
        require __DIR__ . '/api/v1/tasks.php';
        handleClearAllTasks();
        exit;
    }

    // Settings endpoints (admin only)
    if ($uri === '/api/v1/settings' && $method === 'GET') {
        require __DIR__ . '/api/v1/settings.php';
        handleGetSettings();
        exit;
    }
    
    if ($uri === '/api/v1/settings' && $method === 'PUT') {
        require __DIR__ . '/api/v1/settings.php';
        handleUpdateSettings();
        exit;
    }
    
    // Stats endpoint
    if ($uri === '/api/v1/stats' && $method === 'GET') {
        require __DIR__ . '/api/v1/stats.php';
        handleGetStats();
        exit;
    }
    
    // Task-specific endpoints: /api/v1/tasks/{id}[/action]
    if (preg_match('#^/api/v1/tasks/(\d+)(/\w+)?$#', $uri, $matches)) {
        $taskId = (int) $matches[1];
        $action = $matches[2] ?? '';
        
        require __DIR__ . '/api/v1/tasks.php';
        
        switch ($action) {
            case '':
                if ($method === 'GET') handleGetTask($taskId);
                break;
            case '/accept':
                if ($method === 'PUT' || $method === 'POST') handleAcceptTask($taskId);
                break;
            case '/complete':
                if ($method === 'PUT' || $method === 'POST') handleCompleteTask($taskId);
                break;
            case '/redirect':
                if ($method === 'POST') handleRedirectTask($taskId);
                break;
            case '/view':
                if ($method === 'POST') handleViewTask($taskId);
                break;
        }
        exit;
    }
    
    // Users management (admin)
    if ($uri === '/api/v1/users' && $method === 'GET') {
        require __DIR__ . '/api/v1/users.php';
        handleListUsers();
        exit;
    }
    
    if ($uri === '/api/v1/users' && $method === 'POST') {
        require __DIR__ . '/api/v1/users.php';
        handleCreateUser();
        exit;
    }
    
    if (preg_match('#^/api/v1/users/(\d+)$#', $uri, $matches)) {
        $userId = (int) $matches[1];
        require __DIR__ . '/api/v1/users.php';
        if ($method === 'PUT') handleUpdateUser($userId);
        if ($method === 'DELETE') handleDeleteUser($userId);
        exit;
    }
    
    // 404 for unknown API routes
    jsonResponse(['error' => 'Not Found'], 404);
}

// ============================================================
// Telegram Bot Webhook
// ============================================================
if ($uri === '/bot/webhook') {
    require __DIR__ . '/bot/webhook.php';
    exit;
}

// ============================================================
// Frontend Routes — Serve SPA
// ============================================================

// Check if user is authenticated
$user = null;
try {
    $user = getAuthUser();
} catch (PDOException $e) {
    // Database connection failed or tables don't exist
    if (file_exists(__DIR__ . '/install.php')) {
        header('Location: /install.php');
        exit;
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<div style="font-family: -apple-system, sans-serif; padding: 40px; text-align: center; background: #F2F2F7; min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center;">';
        echo '<div style="background: white; padding: 32px; border-radius: 16px; box-shadow: 0 4px 14px rgba(0,0,0,0.05); max-width: 500px; width: 100%;">';
        echo '<div style="font-size: 48px; margin-bottom: 16px;">⚠️</div>';
        echo '<h2 style="margin: 0 0 12px 0; color: #1C1C1E;">Помилка бази даних</h2>';
        echo '<p style="color: #8E8E93; font-size: 15px; line-height: 1.5; margin: 0 0 24px 0;">Не вдалося підключитися до бази даних. Будь ласка, перевірте конфігурацію у файлі <code>config.php</code>.</p>';
        echo '<p style="font-size: 13px; color: #FF3B30; background: #FFEBEE; padding: 10px; border-radius: 8px; margin: 0; word-break: break-all;">' . htmlspecialchars($e->getMessage()) . '</p>';
        echo '</div></div>';
        exit;
    }
}

// Task deep link from Telegram: /task/123
if (preg_match('#^/task/(\d+)$#', $uri, $matches)) {
    if (!$user) {
        // Save intended destination and redirect to login
        setcookie('redirect_after_login', $uri, time() + 300, '/');
        require __DIR__ . '/views/login.php';
        exit;
    }
    // Serve SPA — it will read task ID from URL
    require __DIR__ . '/views/app.php';
    exit;
}

// Login page
if ($uri === '/login' || (!$user && $uri !== '/')) {
    require __DIR__ . '/views/login.php';
    exit;
}

// Redirect to login if not authenticated
if (!$user && $uri === '/') {
    require __DIR__ . '/views/login.php';
    exit;
}

// Main SPA shell for authenticated users
require __DIR__ . '/views/app.php';
