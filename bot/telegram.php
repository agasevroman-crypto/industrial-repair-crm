<?php
/**
 * Repair CRM — Telegram Bot Helper
 * Sends notifications via Telegram Bot API
 */

require_once __DIR__ . '/../config.php';

class TelegramBot {

    /**
     * Send a message via Telegram Bot API
     *
     * @param int|string $chatId  Telegram chat ID
     * @param string     $text    Message text (MarkdownV2 or HTML)
     * @param array|null $replyMarkup  Optional inline keyboard
     * @return array|false  API response or false on failure
     */
    public static function sendMessage($chatId, string $text, ?array $replyMarkup = null) {
        if (empty(TELEGRAM_BOT_TOKEN)) {
            error_log('TelegramBot: BOT_TOKEN is not configured');
            return false;
        }

        $params = [
            'chat_id'    => $chatId,
            'text'       => $text,
            'parse_mode' => 'HTML',
        ];

        if ($replyMarkup !== null) {
            $params['reply_markup'] = json_encode($replyMarkup);
        }

        $url = TELEGRAM_API_URL . '/sendMessage';

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $params,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            error_log("TelegramBot: cURL error: {$error}");
            return false;
        }

        $result = json_decode($response, true);

        if ($httpCode !== 200 || empty($result['ok'])) {
            error_log("TelegramBot: API error: {$response}");
            return false;
        }

        return $result;
    }

    /**
     * Notify relevant mechanics/specialists about a new task
     *
     * @param array $task  Task data with joined equipment/category/breakdown info
     */
    public static function notifyMechanics(array $task): void {
        $db = getDB();

        // Get required roles from the breakdown type
        $requiredRoles = $task['required_roles'] ?? [];
        if (is_string($requiredRoles)) {
            $requiredRoles = json_decode($requiredRoles, true) ?: [];
        }

        if (empty($requiredRoles)) {
            return;
        }

        // Find users with matching roles who have telegram_id set
        $placeholders = implode(',', array_fill(0, count($requiredRoles), '?'));
        $stmt = $db->prepare("
            SELECT id, name, role, telegram_id 
            FROM users 
            WHERE role IN ({$placeholders}) 
              AND telegram_id IS NOT NULL
        ");
        $stmt->execute($requiredRoles);
        $users = $stmt->fetchAll();

        $chatIds = [];

        // 1. Add role-based group chats if configured in config.php
        $roleChats = [
            'mechanic' => defined('TELEGRAM_CHAT_MECHANIC') ? TELEGRAM_CHAT_MECHANIC : '',
            'electrician' => defined('TELEGRAM_CHAT_ELECTRICIAN') ? TELEGRAM_CHAT_ELECTRICIAN : '',
            'kipiya' => defined('TELEGRAM_CHAT_KIPIYA') ? TELEGRAM_CHAT_KIPIYA : '',
        ];

        foreach ($requiredRoles as $role) {
            if (!empty($roleChats[$role])) {
                $chatIds[] = $roleChats[$role];
            }
        }

        // 2. Add individual users' Telegram IDs
        foreach ($users as $user) {
            $chatIds[] = $user['telegram_id'];
        }

        // Deduplicate and filter out empty values
        $chatIds = array_unique(array_filter($chatIds));

        if (empty($chatIds)) {
            return;
        }

        // Build notification message
        $categoryName = $task['category_name'] ?? '';
        $equipmentName = $task['equipment_name'] ?? '';
        $breakdownName = $task['breakdown_name'] ?? '';
        $description = $task['description'] ?? '';
        $createdAt = $task['created_at'] ?? date('Y-m-d H:i:s');
        $taskId = $task['id'];
        
        $isRedirect = $task['is_redirect'] ?? false;
        $redirectComment = $task['redirect_comment'] ?? '';

        $text = $isRedirect ? "🔄 <b>Перенаправлена заявка!</b>\n\n" : "🔴 <b>Нова заявка!</b>\n\n";
        $text .= "🔧 <b>Обладнання:</b> {$categoryName} ({$equipmentName})\n";
        $text .= "⚠️ <b>Проблема:</b> {$breakdownName}\n";
        if (!empty($description)) {
            $text .= "📝 <b>Опис:</b> {$description}\n";
        }
        if ($isRedirect && !empty($redirectComment)) {
            $text .= "\n💬 <b>Коментар перенаправлення:</b> " . htmlspecialchars($redirectComment) . "\n";
        }
        $text .= "🕐 <b>Час створення:</b> {$createdAt}\n";

        $replyMarkup = [
            'inline_keyboard' => [
                [
                    [
                        'text' => '✅ Прийняти в роботу',
                        'url'  => SITE_URL . '/task/' . $taskId,
                    ]
                ]
            ]
        ];

        // Send to each matching chat ID (groups and/or individual users)
        foreach ($chatIds as $chatId) {
            self::sendMessage($chatId, $text, $replyMarkup);
        }
    }

    /**
     * Send escalation notification to supervisors
     *
     * @param array $task            Task data
     * @param array $viewedUsers     Users who viewed the task
     * @param array $notViewedUsers  Users who should have viewed but didn't
     */
    public static function notifyEscalation(array $task, array $viewedUsers, array $notViewedUsers): void {
        $db = getDB();

        // Find supervisors and admins with telegram_id
        $stmt = $db->prepare("
            SELECT id, name, role, telegram_id 
            FROM users 
            WHERE role IN ('supervisor', 'admin') 
              AND telegram_id IS NOT NULL
        ");
        $stmt->execute();
        $supervisors = $stmt->fetchAll();

        $chatIds = [];

        // 1. Add supervisor group chat if configured
        if (defined('TELEGRAM_CHAT_SUPERVISOR') && !empty(TELEGRAM_CHAT_SUPERVISOR)) {
            $chatIds[] = TELEGRAM_CHAT_SUPERVISOR;
        }

        // 2. Add individual supervisors/admins Telegram IDs
        foreach ($supervisors as $sup) {
            $chatIds[] = $sup['telegram_id'];
        }

        $chatIds = array_unique(array_filter($chatIds));

        if (empty($chatIds)) {
            return;
        }

        $categoryName = $task['category_name'] ?? '';
        $equipmentName = $task['equipment_name'] ?? '';
        $breakdownName = $task['breakdown_name'] ?? '';
        $createdAt = $task['created_at'] ?? '';
        $taskId = $task['id'];

        $minutesAgo = ESCALATION_MINUTES;

        $text = "🟡 <b>Ескалація!</b>\n\n";
        $text .= "Заявка не прийнята протягом {$minutesAgo} хв.\n\n";
        $text .= "🔧 <b>Обладнання:</b> {$categoryName} ({$equipmentName})\n";
        $text .= "⚠️ <b>Проблема:</b> {$breakdownName}\n";
        $text .= "🕐 <b>Час створення:</b> {$createdAt}\n\n";

        if (!empty($viewedUsers)) {
            $viewedNames = array_map(function ($u) { return $u['name']; }, $viewedUsers);
            $text .= "👁 <b>Переглянули:</b> " . implode(', ', $viewedNames) . "\n";
        } else {
            $text .= "👁 <b>Переглянули:</b> Ніхто\n";
        }

        if (!empty($notViewedUsers)) {
            $notViewedNames = array_map(function ($u) { return $u['name']; }, $notViewedUsers);
            $text .= "❌ <b>Не переглянули:</b> " . implode(', ', $notViewedNames) . "\n";
        }

        $replyMarkup = [
            'inline_keyboard' => [
                [
                    [
                        'text' => '📋 Переглянути заявку',
                        'url'  => SITE_URL . '/task/' . $taskId,
                    ]
                ]
            ]
        ];

        foreach ($chatIds as $chatId) {
            self::sendMessage($chatId, $text, $replyMarkup);
        }
    }

    /**
     * Send completion report to supervisors, workers group, and optionally the creator
     *
     * @param int $taskId
     */
    public static function notifyCompletion(int $taskId): void {
        $db = getDB();
        $stmt = $db->prepare('
            SELECT 
                t.id, 
                t.description,
                t.completion_comment,
                t.time_spent_minutes,
                t.created_at,
                t.accepted_at,
                t.completed_at,
                eq.name as equipment_name,
                cat.name as category_name,
                bt.name as breakdown_name,
                u_creator.name as creator_name,
                u_creator.telegram_id as creator_telegram_id,
                u_accepted.name as completer_name
            FROM tasks t
            JOIN equipments eq ON t.equipment_id = eq.id
            JOIN equipment_categories cat ON eq.category_id = cat.id
            JOIN breakdown_types bt ON t.breakdown_type_id = bt.id
            JOIN users u_creator ON t.created_by = u_creator.id
            LEFT JOIN users u_accepted ON t.accepted_by = u_accepted.id
            WHERE t.id = ?
        ');
        $stmt->execute([$taskId]);
        $task = $stmt->fetch();

        if (!$task) {
            return;
        }

        // Build message
        $categoryName = $task['category_name'];
        $equipmentName = $task['equipment_name'];
        $breakdownName = $task['breakdown_name'];
        $description = $task['description'] ?? '';
        $completionComment = $task['completion_comment'] ?? '';
        $timeSpent = $task['time_spent_minutes'] ?? 0;
        $creatorName = $task['creator_name'];
        $completerName = $task['completer_name'] ?? 'Адміністратор';
        $createdAt = $task['created_at'];
        $completedAt = $task['completed_at'] ?? date('Y-m-d H:i:s');

        // Calculate total time
        $createdTime = strtotime($createdAt);
        $completedTime = strtotime($completedAt);
        $elapsedSec = $completedTime - $createdTime;
        $elapsedHours = floor($elapsedSec / 3600);
        $elapsedMins = floor(($elapsedSec % 3600) / 60);
        $elapsedText = '';
        if ($elapsedHours > 0) {
            $elapsedText .= "{$elapsedHours} год ";
        }
        $elapsedText .= "{$elapsedMins} хв";

        $text = "✅ <b>Заявку виконано!</b>\n\n";
        $text .= "#️⃣ <b>Номер заявки:</b> #{$taskId}\n";
        $text .= "🔧 <b>Обладнання:</b> {$categoryName} ({$equipmentName})\n";
        $text .= "⚠️ <b>Поломка:</b> {$breakdownName}\n";
        if (!empty($description)) {
            $text .= "📝 <b>Опис:</b> {$description}\n";
        }
        $text .= "👤 <b>Створив:</b> {$creatorName}\n";
        $text .= "🛠️ <b>Виконав:</b> {$completerName}\n";
        $text .= "\n💬 <b>Коментар виконавця:</b> " . htmlspecialchars($completionComment) . "\n";
        $text .= "⏱️ <b>Фактичний час роботи:</b> {$timeSpent} хв\n";
        $text .= "⏳ <b>Загальний час з моменту створення:</b> {$elapsedText}\n";

        // Recipients
        $chatIds = [];

        // 1. Workers group chat (TELEGRAM_CHAT_WORKER)
        if (defined('TELEGRAM_CHAT_WORKER') && !empty(TELEGRAM_CHAT_WORKER)) {
            $chatIds[] = TELEGRAM_CHAT_WORKER;
        }

        // 2. Supervisor group chat (TELEGRAM_CHAT_SUPERVISOR)
        if (defined('TELEGRAM_CHAT_SUPERVISOR') && !empty(TELEGRAM_CHAT_SUPERVISOR)) {
            $chatIds[] = TELEGRAM_CHAT_SUPERVISOR;
        }

        // 3. Individual supervisors / admins Telegram IDs
        $stmtSupervisors = $db->query("
            SELECT telegram_id 
            FROM users 
            WHERE role IN ('supervisor', 'admin') 
              AND telegram_id IS NOT NULL
        ");
        while ($row = $stmtSupervisors->fetch()) {
            $chatIds[] = $row['telegram_id'];
        }

        // 4. Optionally also notify the creator (worker) directly
        if (!empty($task['creator_telegram_id'])) {
            $chatIds[] = $task['creator_telegram_id'];
        }

        // Deduplicate and filter out empty values
        $chatIds = array_unique(array_filter($chatIds));

        foreach ($chatIds as $chatId) {
            self::sendMessage($chatId, $text);
        }
    }
}
