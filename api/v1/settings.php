<?php
/**
 * Repair CRM — Settings API
 * View and update Telegram and system configurations in config.php (admin only)
 */

require_once __DIR__ . '/../../config.php';

/**
 * GET /api/v1/settings
 * Read current config values
 */
function handleGetSettings(): void {
    $user = requireAuth();
    if ($user['role'] !== 'admin') {
        jsonResponse(['error' => 'Тільки адміністратор має доступ до налаштувань'], 403);
    }

    jsonResponse([
        'bot_token' => defined('TELEGRAM_BOT_TOKEN') ? TELEGRAM_BOT_TOKEN : '',
        'chat_mechanic' => defined('TELEGRAM_CHAT_MECHANIC') ? TELEGRAM_CHAT_MECHANIC : '',
        'chat_electrician' => defined('TELEGRAM_CHAT_ELECTRICIAN') ? TELEGRAM_CHAT_ELECTRICIAN : '',
        'chat_kipiya' => defined('TELEGRAM_CHAT_KIPIYA') ? TELEGRAM_CHAT_KIPIYA : '',
        'chat_worker' => defined('TELEGRAM_CHAT_WORKER') ? TELEGRAM_CHAT_WORKER : '',
        'chat_supervisor' => defined('TELEGRAM_CHAT_SUPERVISOR') ? TELEGRAM_CHAT_SUPERVISOR : '',
        'site_url' => defined('SITE_URL') ? SITE_URL : '',
    ]);
}

/**
 * PUT /api/v1/settings
 * Write new config values to config.php
 */
function handleUpdateSettings(): void {
    $user = requireAuth();
    if ($user['role'] !== 'admin') {
        jsonResponse(['error' => 'Тільки адміністратор має доступ до налаштувань'], 403);
    }

    $body = getRequestBody();
    $bot_token = trim($body['bot_token'] ?? '');
    $chat_mechanic = trim($body['chat_mechanic'] ?? '');
    $chat_electrician = trim($body['chat_electrician'] ?? '');
    $chat_kipiya = trim($body['chat_kipiya'] ?? '');
    $chat_worker = trim($body['chat_worker'] ?? '');
    $chat_supervisor = trim($body['chat_supervisor'] ?? '');
    $site_url = trim($body['site_url'] ?? '');

    $configFile = __DIR__ . '/../../config.php';
    if (!is_writable($configFile)) {
        jsonResponse(['error' => 'Файл config.php захищений від запису на сервері. Змініть права доступу на запис.'], 403);
    }

    $content = file_get_contents($configFile);

    $updates = [
        'TELEGRAM_BOT_TOKEN' => $bot_token,
        'TELEGRAM_CHAT_MECHANIC' => $chat_mechanic,
        'TELEGRAM_CHAT_ELECTRICIAN' => $chat_electrician,
        'TELEGRAM_CHAT_KIPIYA' => $chat_kipiya,
        'TELEGRAM_CHAT_WORKER' => $chat_worker,
        'TELEGRAM_CHAT_SUPERVISOR' => $chat_supervisor,
        'SITE_URL' => $site_url,
    ];

    foreach ($updates as $key => $val) {
        $pattern = "/define\s*\(\s*(['\"])(" . preg_quote($key, '/') . ")\\1\s*,\s*(['\"])(.*?)\\3\s*\)/";
        if (preg_match($pattern, $content)) {
            $content = preg_replace($pattern, "define('$key', '" . addslashes($val) . "')", $content);
        }
    }

    if (file_put_contents($configFile, $content) === false) {
        jsonResponse(['error' => 'Не вдалося записати зміни у файл config.php'], 500);
    }

    // Оновити webhook в Telegram якщо змінився токен та вказано URL сайту
    if (!empty($bot_token) && !empty($site_url)) {
        try {
            $webhookUrl = "https://api.telegram.org/bot" . urlencode($bot_token) . "/setWebhook?url=" . urlencode($site_url . "/bot/webhook");
            $ch = curl_init($webhookUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 5);
            curl_exec($ch);
            curl_close($ch);
        } catch (\Exception $e) {
            // ігноруємо помилки вебхуку при збереженні
        }
    }

    jsonResponse(['success' => true, 'message' => 'Налаштування успішно збережено']);
}
