<?php
/**
 * Repair CRM — Інсталятор системи
 * Використовуйте для первинного налаштування бази даних та адміністратора.
 * 
 * ВАЖЛИВО: Видаліть цей файл після успішного встановлення!
 */

// Записуємо помилки в лог, але не виводимо
ini_set('display_errors', 0);
error_reporting(E_ALL);

$configFile = __DIR__ . '/config.php';
$schemaFile = __DIR__ . '/db/schema.sql';
$seedFile = __DIR__ . '/db/seed.sql';

// Спробуємо підключити поточний конфіг, якщо він існує
if (file_exists($configFile)) {
    try {
        @include_once $configFile;
    } catch (Throwable $e) {
        // Ігноруємо помилки підключення
    }
}

// Поточні налаштування з конфігу або за замовчуванням
$current_db_host = defined('DB_HOST') ? DB_HOST : 'localhost';
$current_db_name = defined('DB_NAME') ? DB_NAME : 'apgk_zac';
$current_db_user = defined('DB_USER') ? DB_USER : 'apgk_zac';
$current_db_pass = defined('DB_PASS') ? DB_PASS : '';
$current_bot_token = defined('TELEGRAM_BOT_TOKEN') ? TELEGRAM_BOT_TOKEN : '';
$current_site_url = defined('SITE_URL') ? SITE_URL : '';
$current_chat_mechanic = defined('TELEGRAM_CHAT_MECHANIC') ? TELEGRAM_CHAT_MECHANIC : '';
$current_chat_electrician = defined('TELEGRAM_CHAT_ELECTRICIAN') ? TELEGRAM_CHAT_ELECTRICIAN : '';
$current_chat_kipiya = defined('TELEGRAM_CHAT_KIPIYA') ? TELEGRAM_CHAT_KIPIYA : '';
$current_chat_worker = defined('TELEGRAM_CHAT_WORKER') ? TELEGRAM_CHAT_WORKER : '';
$current_chat_supervisor = defined('TELEGRAM_CHAT_SUPERVISOR') ? TELEGRAM_CHAT_SUPERVISOR : '';

if (empty($current_site_url)) {
    $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
    $current_site_url = $protocol . '://' . $_SERVER['HTTP_HOST'];
}

$is_writable = is_writable(file_exists($configFile) ? $configFile : __DIR__);

$step = isset($_POST['action']) ? 'install' : 'form';
$messages = [];
$errors = [];
$config_code_to_copy = '';

if ($step === 'install') {
    $db_host = trim($_POST['db_host'] ?? '');
    $db_name = trim($_POST['db_name'] ?? '');
    $db_user = trim($_POST['db_user'] ?? '');
    $db_pass = $_POST['db_pass'] ?? '';
    
    $admin_name = trim($_POST['admin_name'] ?? 'Адміністратор');
    $admin_user = trim($_POST['admin_user'] ?? 'admin');
    $admin_pass = $_POST['admin_pass'] ?? '';
    
    $bot_token = trim($_POST['bot_token'] ?? '');
    $site_url = trim($_POST['site_url'] ?? '');
    
    $chat_mechanic = trim($_POST['chat_mechanic'] ?? '');
    $chat_electrician = trim($_POST['chat_electrician'] ?? '');
    $chat_kipiya = trim($_POST['chat_kipiya'] ?? '');
    $chat_worker = trim($_POST['chat_worker'] ?? '');
    $chat_supervisor = trim($_POST['chat_supervisor'] ?? '');
    
    $clean_install = isset($_POST['clean_install']);
    
    // Перевірка полів
    if (empty($db_host)) $errors[] = 'Не вказано хост бази даних.';
    if (empty($db_name)) $errors[] = 'Не вказано назву бази даних.';
    if (empty($db_user)) $errors[] = 'Не вказано користувача бази даних.';
    if (empty($admin_user)) $errors[] = 'Не вказано логін адміністратора.';
    if (empty($admin_pass)) $errors[] = 'Не вказано пароль адміністратора.';
    
    if (empty($errors)) {
        $configUpdated = false;
        
        // 1. Спроба оновити config.php
        if (file_exists($configFile)) {
            $configContent = file_get_contents($configFile);
            
            $updates = [
                'DB_HOST' => $db_host,
                'DB_NAME' => $db_name,
                'DB_USER' => $db_user,
                'DB_PASS' => $db_pass,
                'TELEGRAM_BOT_TOKEN' => $bot_token,
                'TELEGRAM_CHAT_MECHANIC' => $chat_mechanic,
                'TELEGRAM_CHAT_ELECTRICIAN' => $chat_electrician,
                'TELEGRAM_CHAT_KIPIYA' => $chat_kipiya,
                'TELEGRAM_CHAT_WORKER' => $chat_worker,
                'TELEGRAM_CHAT_SUPERVISOR' => $chat_supervisor,
                'SITE_URL' => $site_url
            ];
            
            foreach ($updates as $key => $val) {
                // Шукаємо define('KEY', 'value') або define("KEY", "value")
                $pattern = "/define\s*\(\s*(['\"])(" . preg_quote($key, '/') . ")\\1\s*,\s*(['\"])(.*?)\\3\s*\)/";
                if (preg_match($pattern, $configContent)) {
                    $configContent = preg_replace($pattern, "define('$key', '" . addslashes($val) . "')", $configContent);
                }
            }
            
            if ($is_writable) {
                if (file_put_contents($configFile, $configContent) !== false) {
                    $messages[] = '⚙️ Налаштування збережено у файл <code>config.php</code>';
                    $configUpdated = true;
                }
            }
        }
        
        if (!$configUpdated) {
            $messages[] = '⚠️ Файл <code>config.php</code> захищений від запису. Створіть його вручну або оновіть вміст наприкінці встановлення.';
            
            // Код для ручного оновлення
            $config_code_to_copy = "<?php\n"
                                 . "/**\n"
                                 . " * Repair CRM — Configuration\n"
                                 . " */\n\n"
                                 . "define('DB_HOST', '" . addslashes($db_host) . "');\n"
                                 . "define('DB_NAME', '" . addslashes($db_name) . "');\n"
                                 . "define('DB_USER', '" . addslashes($db_user) . "');\n"
                                 . "define('DB_PASS', '" . addslashes($db_pass) . "');\n"
                                 . "define('DB_CHARSET', 'utf8mb4');\n\n"
                                 . "define('TELEGRAM_BOT_TOKEN', '" . addslashes($bot_token) . "');\n"
                                 . "define('TELEGRAM_API_URL', 'https://api.telegram.org/bot' . TELEGRAM_BOT_TOKEN);\n\n"
                                 . "define('TELEGRAM_CHAT_MECHANIC', '" . addslashes($chat_mechanic) . "');\n"
                                 . "define('TELEGRAM_CHAT_ELECTRICIAN', '" . addslashes($chat_electrician) . "');\n"
                                 . "define('TELEGRAM_CHAT_KIPIYA', '" . addslashes($chat_kipiya) . "');\n"
                                 . "define('TELEGRAM_CHAT_WORKER', '" . addslashes($chat_worker) . "');\n"
                                 . "define('TELEGRAM_CHAT_SUPERVISOR', '" . addslashes($chat_supervisor) . "');\n\n"
                                 . "define('ESCALATION_MINUTES', 10);\n"
                                 . "define('SESSION_LIFETIME_DAYS', 30);\n"
                                 . "define('SITE_URL', '" . addslashes($site_url) . "');\n"
                                 . "define('TIMEZONE', 'Europe/Kyiv');\n\n"
                                 . "date_default_timezone_set(TIMEZONE);\n"
                                 . "error_reporting(E_ALL);\n"
                                 . "ini_set('display_errors', 0);\n"
                                 . "ini_set('log_errors', 1);\n\n"
                                 . "function getDB(): PDO {\n"
                                 . "    static \$pdo = null;\n"
                                 . "    if (\$pdo === null) {\n"
                                 . "        \$dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;\n"
                                 . "        \$options = [\n"
                                 . "            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,\n"
                                 . "            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,\n"
                                 . "            PDO::ATTR_EMULATE_PREPARES => false,\n"
                                 . "        ];\n"
                                 . "        \$pdo = new PDO(\$dsn, DB_USER, DB_PASS, \$options);\n"
                                 . "    }\n"
                                 . "    return \$pdo;\n"
                                 . "}\n\n"
                                 . "function jsonResponse(\$data, int \$status = 200): void {\n"
                                 . "    http_response_code(\$status);\n"
                                 . "    header('Content-Type: application/json; charset=utf-8');\n"
                                 . "    echo json_encode(\$data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);\n"
                                 . "    exit;\n"
                                 . "}\n\n"
                                 . "function getAuthUser(): ?array {\n"
                                 . "    \$token = \$_COOKIE['session_token'] ?? \$_SERVER['HTTP_AUTHORIZATION'] ?? null;\n"
                                 . "    if (\$token && strpos(\$token, 'Bearer ') === 0) {\n"
                                 . "        \$token = substr(\$token, 7);\n"
                                 . "    }\n"
                                 . "    if (!\$token) return null;\n"
                                 . "    \$db = getDB();\n"
                                 . "    \$stmt = \$db->prepare('SELECT id, name, role, telegram_id FROM users WHERE session_token = ? AND session_expires > NOW()');\n"
                                 . "    \$stmt->execute([\$token]);\n"
                                 . "    return \$stmt->fetch() ?: null;\n"
                                 . "}\n\n"
                                 . "function requireAuth(): array {\n"
                                 . "    \$user = getAuthUser();\n"
                                 . "    if (!\$user) {\n"
                                 . "        jsonResponse(['error' => 'Unauthorized'], 401);\n"
                                 . "    }\n"
                                 . "    return \$user;\n"
                                 . "}\n\n"
                                 . "function getRequestBody(): array {\n"
                                 . "    \$body = file_get_contents('php://input');\n"
                                 . "    return json_decode(\$body, true) ?: [];\n"
                                 . "}\n";
        }
        
        // 2. Підключення до бази та створення
        try {
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            
            // Підключення спочатку без вказання назви бази даних
            $dsnWithoutDb = "mysql:host=" . $db_host . ";charset=utf8mb4";
            $pdo = new PDO($dsnWithoutDb, $db_user, $db_pass, $options);
            
            if ($clean_install) {
                $pdo->exec("DROP DATABASE IF EXISTS `" . $db_name . "`");
                $messages[] = "🗑️ Видалено стару базу даних `{$db_name}`";
            }
            
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . $db_name . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $messages[] = "✅ Створено базу даних `{$db_name}`";
            
            // Reconnect з базою даних
            $pdo->exec("USE `" . $db_name . "`");
            $db = $pdo;
            
            // 3. Імпорт таблиць
            if (file_exists($schemaFile)) {
                $schemaSql = file_get_contents($schemaFile);
                
                // Очистка коментарів
                $schemaSql = preg_replace('/--.*\n/', '', $schemaSql);
                $schemaSql = preg_replace('/\/\*.*?\*\//s', '', $schemaSql);
                
                $statements = preg_split('/;[ \t]*\r?\n/', $schemaSql);
                $stmtCount = 0;
                foreach ($statements as $stmt) {
                    $stmt = trim($stmt);
                    if (!empty($stmt)) {
                        $db->exec($stmt);
                        $stmtCount++;
                    }
                }
                $messages[] = "✅ Створено таблиці: <b>{$stmtCount}</b> запитів виконано";
            } else {
                throw new Exception("Не знайдено файл структури: db/schema.sql");
            }
            
            // 4. Завантаження seed.sql
            if (file_exists($seedFile)) {
                $seedSql = file_get_contents($seedFile);
                
                // Видаляємо дефолтного адміна
                $seedSql = preg_replace('/INSERT INTO `users`[\s\S]*?;/i', '', $seedSql);
                
                // Очистка коментарів
                $seedSql = preg_replace('/--.*\n/', '', $seedSql);
                $seedSql = preg_replace('/\/\*.*?\*\//s', '', $seedSql);
                
                $statements = preg_split('/;[ \t]*\r?\n/', $seedSql);
                $seedCount = 0;
                foreach ($statements as $stmt) {
                    $stmt = trim($stmt);
                    if (!empty($stmt)) {
                        $db->exec($stmt);
                        $seedCount++;
                    }
                }
                $messages[] = "✅ Завантажено групи обладнання та типи поломок";
            } else {
                throw new Exception("Не знайдено файл початкових даних: db/seed.sql");
            }
            
            // 5. Додавання користувача адміністратора
            $adminPassHash = password_hash($admin_pass, PASSWORD_BCRYPT);
            
            // Очищення адміна з цим нікнеймом якщо раптом є
            $stmt = $db->prepare("DELETE FROM users WHERE username = ?");
            $stmt->execute([$admin_user]);
            
            $stmt = $db->prepare("INSERT INTO users (name, username, password_hash, role) VALUES (?, ?, ?, 'admin')");
            $stmt->execute([$admin_name, $admin_user, $adminPassHash]);
            $messages[] = "👤 Створено обліковий запис адміністратора <b>{$admin_user}</b>";
            
            $step = 'success';
            
        } catch (PDOException $e) {
            $errors[] = 'Помилка з’єднання або виконання запитів: ' . $e->getMessage();
            $step = 'form';
        } catch (Exception $e) {
            $errors[] = 'Помилка: ' . $e->getMessage();
            $step = 'form';
        }
    } else {
        $step = 'form';
    }
}
?>
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Встановлення Repair CRM</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --accent-color: #007AFF;
            --bg-color: #F2F2F7;
            --card-color: #FFFFFF;
            --text-color: #1C1C1E;
            --text-secondary: #8E8E93;
            --border-color: #E5E5EA;
            --error-color: #FF3B30;
            --success-color: #34C759;
            --warning-color: #FF9500;
        }
        
        * {
            box-sizing: border-box;
            outline: none;
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: var(--bg-color);
            color: var(--text-color);
            margin: 0;
            padding: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
        }
        
        .container {
            width: 100%;
            max-width: 640px;
            background: var(--card-color);
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.04);
            padding: 40px;
            border: 1px solid var(--border-color);
            transition: all 0.3s ease;
        }
        
        h1 {
            font-size: 28px;
            font-weight: 700;
            margin: 0 0 8px 0;
            text-align: center;
        }
        
        .subtitle {
            color: var(--text-secondary);
            font-size: 15px;
            text-align: center;
            margin-bottom: 30px;
        }
        
        .section-title {
            font-size: 17px;
            font-weight: 600;
            margin: 24px 0 16px 0;
            padding-bottom: 8px;
            border-bottom: 1px solid var(--border-color);
            color: var(--text-color);
        }
        
        .form-group {
            margin-bottom: 16px;
        }
        
        label {
            display: block;
            font-size: 14px;
            font-weight: 500;
            margin-bottom: 6px;
            color: var(--text-color);
        }
        
        input[type="text"],
        input[type="password"] {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid #D2D2D7;
            border-radius: 10px;
            font-size: 15px;
            font-family: inherit;
            background: #FAFAFC;
            transition: all 0.2s ease;
        }
        
        input[type="text"]:focus,
        input[type="password"]:focus {
            border-color: var(--accent-color);
            background: #FFFFFF;
            box-shadow: 0 0 0 4px rgba(0, 122, 255, 0.15);
        }
        
        .row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }
        
        @media (max-width: 500px) {
            .row {
                grid-template-columns: 1fr;
                gap: 0;
            }
        }
        
        .checkbox-container {
            display: flex;
            align-items: center;
            margin: 20px 0;
            cursor: pointer;
            user-select: none;
            font-size: 14px;
        }
        
        .checkbox-container input {
            margin-right: 10px;
            width: 18px;
            height: 18px;
            accent-color: var(--accent-color);
        }
        
        .btn {
            display: block;
            width: 100%;
            padding: 14px;
            background: var(--accent-color);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            text-align: center;
            text-decoration: none;
            transition: all 0.2s ease;
            box-shadow: 0 4px 12px rgba(0, 122, 255, 0.2);
        }
        
        .btn:hover {
            background: #0062CC;
        }
        
        .btn:active {
            transform: scale(0.98);
        }
        
        .btn-success {
            background: var(--success-color);
            box-shadow: 0 4px 12px rgba(52, 199, 89, 0.2);
        }
        
        .btn-success:hover {
            background: #28a745;
        }
        
        .badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            margin-top: 4px;
        }
        
        .badge-success {
            background: #E8F5E9;
            color: var(--success-color);
        }
        
        .badge-warning {
            background: #FFF3E0;
            color: var(--warning-color);
        }
        
        .error-box {
            background: #FFEBEE;
            border: 1px solid #FFCDD2;
            border-radius: 10px;
            padding: 16px;
            margin-bottom: 24px;
            color: var(--error-color);
        }
        
        .error-box h3 {
            margin: 0 0 8px 0;
            font-size: 15px;
            font-weight: 600;
        }
        
        .error-box ul {
            margin: 0;
            padding-left: 20px;
            font-size: 14px;
        }
        
        .log-item {
            padding: 8px 0;
            border-bottom: 1px solid var(--border-color);
            font-size: 14px;
            display: flex;
            align-items: center;
        }
        
        .log-item:last-child {
            border-bottom: none;
        }
        
        .code-container {
            margin-top: 20px;
        }
        
        pre {
            background: #F8F9FA;
            border: 1px solid var(--border-color);
            padding: 16px;
            border-radius: 10px;
            font-family: monospace;
            font-size: 13px;
            overflow-x: auto;
            max-height: 250px;
            text-align: left;
        }
        
        .success-box {
            text-align: center;
            background: #E8F5E9;
            border: 1px solid #C8E6C9;
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 24px;
            color: #2E7D32;
        }
        
        .success-box h2 {
            margin: 0 0 10px 0;
            font-size: 20px;
        }
        
        .cred-details {
            background: rgba(255, 255, 255, 0.7);
            border-radius: 8px;
            padding: 12px;
            display: inline-block;
            margin: 16px 0;
            text-align: left;
            border: 1px solid rgba(0,0,0,0.05);
        }
        
        .cred-details div {
            margin: 4px 0;
            font-size: 14px;
        }
        
        .red-warning {
            background: #FFF3E0;
            border-left: 4px solid var(--warning-color);
            padding: 12px;
            border-radius: 0 8px 8px 0;
            margin: 20px 0;
            font-size: 13px;
            color: #E65100;
            text-align: left;
        }
    </style>
</head>
<body>

<div class="container">
    <h1>🔧 Repair CRM</h1>
    <div class="subtitle">Майстер встановлення та налаштування бази даних</div>
    
    <?php if (!empty($errors)): ?>
        <div class="error-box">
            <h3>Помилка встановлення:</h3>
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?= htmlspecialchars($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($step === 'form'): ?>
        <form method="post" action="">
            <input type="hidden" name="action" value="install">
            
            <div class="section-title">
                1. Підключення до бази даних (MySQL)
                <?php if ($is_writable): ?>
                    <span class="badge badge-success">config.php доступний для запису</span>
                <?php else: ?>
                    <span class="badge badge-warning">config.php тільки для читання</span>
                <?php endif; ?>
            </div>
            
            <div class="row">
                <div class="form-group">
                    <label for="db_host">Хост бази даних *</label>
                    <input type="text" id="db_host" name="db_host" value="<?= htmlspecialchars($current_db_host) ?>" required>
                </div>
                <div class="form-group">
                    <label for="db_name">Назва бази даних *</label>
                    <input type="text" id="db_name" name="db_name" value="<?= htmlspecialchars($current_db_name) ?>" required>
                </div>
            </div>
            
            <div class="row">
                <div class="form-group">
                    <label for="db_user">Користувач БД *</label>
                    <input type="text" id="db_user" name="db_user" value="<?= htmlspecialchars($current_db_user) ?>" required>
                </div>
                <div class="form-group">
                    <label for="db_pass">Пароль БД</label>
                    <input type="password" id="db_pass" name="db_pass" value="<?= htmlspecialchars($current_db_pass) ?>">
                </div>
            </div>
            
            <div class="section-title">2. Обліковий запис адміністратора</div>
            
            <div class="form-group">
                <label for="admin_name">Ім'я адміністратора (для відображення)</label>
                <input type="text" id="admin_name" name="admin_name" value="Адміністратор" required>
            </div>
            
            <div class="row">
                <div class="form-group">
                    <label for="admin_user">Логін адміністратора *</label>
                    <input type="text" id="admin_user" name="admin_user" value="admin" required>
                </div>
                <div class="form-group">
                    <label for="admin_pass">Пароль адміністратора *</label>
                    <input type="text" id="admin_pass" name="admin_pass" value="admin123" required>
                </div>
            </div>
            
            <div class="section-title">3. Додаткові налаштування</div>
            
            <div class="form-group">
                <label for="site_url">URL сайту (без слішу в кінці)</label>
                <input type="text" id="site_url" name="site_url" value="<?= htmlspecialchars($current_site_url) ?>">
            </div>
            
            <div class="form-group">
                <label for="bot_token">Токен Telegram-бота (опціонально)</label>
                <input type="text" id="bot_token" name="bot_token" value="<?= htmlspecialchars($current_bot_token) ?>" placeholder="123456789:ABCdefGhIJKlmNoPQRsTUVwxyZ">
            </div>

            <div class="section-title">4. Telegram-групи для сповіщень (опціонально)</div>
            <p style="font-size: 13px; color: var(--text-secondary); margin-bottom: 16px; text-align: left;">
                Вкажіть ID спільних Telegram-груп (починаються з мінуса, наприклад <code>-100123456789</code>), куди надсилатимуться заявки для відповідних спеціалістів.
            </p>
            
            <div class="row">
                <div class="form-group">
                    <label for="chat_mechanic">Група Налагоджувальників</label>
                    <input type="text" id="chat_mechanic" name="chat_mechanic" value="<?= htmlspecialchars($current_chat_mechanic) ?>" placeholder="-100...">
                </div>
                <div class="form-group">
                    <label for="chat_electrician">Група Електриків</label>
                    <input type="text" id="chat_electrician" name="chat_electrician" value="<?= htmlspecialchars($current_chat_electrician) ?>" placeholder="-100...">
                </div>
            </div>

            <div class="row">
                <div class="form-group">
                    <label for="chat_kipiya">Група КВПіА</label>
                    <input type="text" id="chat_kipiya" name="chat_kipiya" value="<?= htmlspecialchars($current_chat_kipiya) ?>" placeholder="-100...">
                </div>
                <div class="form-group">
                    <label for="chat_worker">Група Робітників (звіти)</label>
                    <input type="text" id="chat_worker" name="chat_worker" value="<?= htmlspecialchars($current_chat_worker) ?>" placeholder="-100...">
                </div>
            </div>

            <div class="row">
                <div class="form-group">
                    <label for="chat_supervisor">Група Керівництва (ескалація)</label>
                    <input type="text" id="chat_supervisor" name="chat_supervisor" value="<?= htmlspecialchars($current_chat_supervisor) ?>" placeholder="-100...">
                </div>
                <div class="form-group">
                    <!-- Empty for layout -->
                </div>
            </div>
            
            <label class="checkbox-container">
                <input type="checkbox" name="clean_install" value="1">
                <span>⚠️ Очистити базу перед встановленням (видалити існуючі таблиці)</span>
            </label>
            
            <button type="submit" class="btn" style="margin-top: 20px;">Запустити встановлення</button>
        </form>
        
    <?php elseif ($step === 'success'): ?>
        
        <div class="success-box">
            <h2>🎉 Встановлення завершено!</h2>
            <p>Базу даних налаштовано, структури та початкові дані успішно завантажені.</p>
            
            <div class="cred-details">
                <div>🔑 <b>Логін адміністратора:</b> <?= htmlspecialchars($admin_user) ?></div>
                <div>🔒 <b>Пароль адміністратора:</b> <?= htmlspecialchars($admin_pass) ?></div>
            </div>
            
            <div class="red-warning">
                <b>ВАЖЛИВО:</b> Заради безпеки вашого сервера негайно <b>видаліть файл <code>install.php</code></b> з каталогу сайту після перевірки входу!
            </div>
        </div>
        
        <div style="text-align: left; margin-bottom: 24px;">
            <div class="section-title" style="margin-top:0;">Логи встановлення:</div>
            <?php foreach ($messages as $msg): ?>
                <div class="log-item"><?= $msg ?></div>
            <?php endforeach; ?>
        </div>
        
        <?php if (!empty($config_code_to_copy)): ?>
            <div class="code-container">
                <div class="section-title">⚠️ Ручне налаштування config.php</div>
                <p style="font-size: 14px; color: var(--text-secondary); text-align: left;">
                    Файл <code>config.php</code> не вдалося зберегти автоматично через обмеження прав доступу на сервері. 
                    Будь ласка, скопіюйте код нижче та замініть ним вміст вашого файлу <code>config.php</code>:
                </p>
                <pre><?= htmlspecialchars($config_code_to_copy) ?></pre>
            </div>
        <?php endif; ?>
        
        <a href="/" class="btn btn-success" style="margin-top: 20px;">Перейти до входу в CRM</a>
        
    <?php endif; ?>
</div>

</body>
</html>
