<?php
/**
 * Repair CRM — Telegram Bot Webhook Handler
 * Receives updates from Telegram Bot API
 *
 * Setup: Set webhook URL via Telegram API:
 * https://api.telegram.org/bot{TOKEN}/setWebhook?url={SITE_URL}/bot/webhook
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/telegram.php';

// Read incoming update
$input = file_get_contents('php://input');
$update = json_decode($input, true);

if (!$update) {
    http_response_code(200);
    exit;
}

// Log incoming update for debugging
error_log('Telegram webhook update: ' . $input);

// Handle callback queries (inline button presses)
if (isset($update['callback_query'])) {
    $callbackQuery = $update['callback_query'];
    $data = $callbackQuery['data'] ?? '';
    $chatId = $callbackQuery['message']['chat']['id'] ?? null;

    // Acknowledge callback
    if (!empty(TELEGRAM_BOT_TOKEN)) {
        $url = TELEGRAM_API_URL . '/answerCallbackQuery';
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => ['callback_query_id' => $callbackQuery['id']],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 5,
        ]);
        curl_exec($ch);
        curl_close($ch);
    }
}

// Handle regular messages
if (isset($update['message'])) {
    $message = $update['message'];
    $chatId = $message['chat']['id'] ?? null;
    $text = trim($message['text'] ?? '');

    if ($chatId && $text === '/start') {
        // Welcome message with instructions
        $db = getDB();
        $stmt = $db->prepare('SELECT id, name, role FROM users WHERE telegram_id = ?');
        $stmt->execute([$chatId]);
        $user = $stmt->fetch();

        if ($user) {
            TelegramBot::sendMessage($chatId,
                "✅ Ви вже зареєстровані як <b>{$user['name']}</b>.\n\n" .
                "Ви будете отримувати сповіщення про нові заявки відповідно до вашої ролі.\n\n" .
                "🌐 <a href=\"" . SITE_URL . "\">Відкрити CRM</a>"
            );
        } else {
            TelegramBot::sendMessage($chatId,
                "👋 Вітаю! Це бот CRM ремонтів.\n\n" .
                "Ваш Telegram ID: <code>{$chatId}</code>\n\n" .
                "Передайте цей ID адміністратору, щоб прив'язати ваш акаунт та отримувати сповіщення."
            );
        }
    }

    if ($chatId && $text === '/myid') {
        TelegramBot::sendMessage($chatId, "Ваш Telegram ID: <code>{$chatId}</code>");
    }
}

// Always respond 200 to Telegram
http_response_code(200);
echo 'OK';
