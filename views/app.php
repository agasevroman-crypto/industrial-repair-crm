<?php
/**
 * Repair CRM — SPA Shell
 * Main application view served to authenticated users
 */

// $user should already be set by index.php via getAuthUser()
if (!isset($user) || !$user) {
    header('Location: /login');
    exit;
}

// Extract task ID from URL for deep links (e.g., /task/123)
$taskId = null;
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/task/(\d+)$#', $uri, $m)) {
    $taskId = (int) $m[1];
}
?>
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=no">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="theme-color" content="#F2F2F7">
    <meta name="format-detection" content="telephone=no">
    <meta name="description" content="Repair CRM — Система управління ремонтами обладнання">
    <title>Repair CRM — Управління ремонтами</title>

    <!-- Google Fonts: Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- App Styles -->
    <link rel="stylesheet" href="/public/css/style.css?v=<?= filemtime(__DIR__ . '/../public/css/style.css') ?>">

    <!-- Splash screen / loading colors -->
    <style>
        /* Prevent FOUC */
        #app:empty {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 80vh;
        }
        #app:empty::after {
            content: '';
            width: 40px;
            height: 40px;
            border: 3px solid #E5E5EA;
            border-top-color: #007AFF;
            border-radius: 50%;
            animation: _spin 0.8s linear infinite;
        }
        @keyframes _spin { to { transform: rotate(360deg); } }
    </style>
</head>
<body>
    <!-- SPA App Container -->
    <main id="app" role="main" aria-label="Головний контент"></main>

    <!-- Toast notification container -->
    <div class="toast-container" aria-live="polite" aria-atomic="true"></div>

    <!-- Pass server data to JavaScript -->
    <script>
        window.__USER__ = <?php echo json_encode([
            'id'          => (int) $user['id'],
            'name'        => $user['name'],
            'role'        => $user['role'],
            'telegram_id' => $user['telegram_id'] ?? null,
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;

        <?php if ($taskId): ?>
        window.__TASK_ID__ = <?php echo $taskId; ?>;
        <?php endif; ?>
    </script>

    <!-- App JavaScript -->
    <script src="/public/js/app.js?v=<?= filemtime(__DIR__ . '/../public/js/app.js') ?>"></script>
</body>
</html>
