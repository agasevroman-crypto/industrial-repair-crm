<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=no">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="theme-color" content="#F2F2F7">
    <meta name="format-detection" content="telephone=no">
    <title>Repair CRM — Вхід</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/public/css/style.css?v=<?= filemtime(__DIR__ . '/../public/css/style.css') ?>">
</head>
<body>
    <div class="login-page" role="main">
        <div class="login-card">
            <!-- Logo -->
            <div class="login-logo">
                <div class="login-logo__icon" aria-hidden="true">🔧</div>
                <h1 class="login-logo__title">Repair CRM</h1>
                <p class="login-logo__subtitle">Система управління ремонтами</p>
            </div>

            <!-- Error message -->
            <div class="login-error" id="login-error" role="alert">
                <span>⚠️</span>
                <span id="login-error-text"></span>
            </div>

            <!-- Login form -->
            <form id="login-form" novalidate>
                <div class="form-group">
                    <label for="username" class="form-label">Логін</label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        class="form-input"
                        placeholder="Введіть логін"
                        autocomplete="username"
                        autocapitalize="none"
                        autocorrect="off"
                        spellcheck="false"
                        required
                        aria-required="true"
                    >
                </div>

                <div class="form-group">
                    <label for="password" class="form-label">Пароль</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="form-input"
                        placeholder="Введіть пароль"
                        autocomplete="current-password"
                        required
                        aria-required="true"
                    >
                </div>

                <button type="submit" class="btn btn-primary btn-lg btn-block" id="login-btn">
                    Увійти
                </button>
            </form>
        </div>
    </div>

    <script>
    (function() {
        'use strict';

        const form = document.getElementById('login-form');
        const errorBox = document.getElementById('login-error');
        const errorText = document.getElementById('login-error-text');
        const submitBtn = document.getElementById('login-btn');
        const usernameInput = document.getElementById('username');
        const passwordInput = document.getElementById('password');

        function showError(message) {
            errorText.textContent = message;
            errorBox.classList.add('visible');
        }

        function hideError() {
            errorBox.classList.remove('visible');
        }

        function setLoading(loading) {
            if (loading) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner spinner--inline" style="border-top-color: #fff; border-color: rgba(255,255,255,0.3); border-top-color: #fff;"></span> Вхід...';
            } else {
                submitBtn.disabled = false;
                submitBtn.textContent = 'Увійти';
            }
        }

        form.addEventListener('submit', async function(e) {
            e.preventDefault();
            hideError();

            const username = usernameInput.value.trim();
            const password = passwordInput.value;

            if (!username) {
                showError('Введіть логін');
                usernameInput.focus();
                usernameInput.classList.add('error');
                return;
            }

            if (!password) {
                showError('Введіть пароль');
                passwordInput.focus();
                passwordInput.classList.add('error');
                return;
            }

            usernameInput.classList.remove('error');
            passwordInput.classList.remove('error');

            setLoading(true);

            try {
                const response = await fetch('/api/v1/auth/login', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ username, password }),
                    credentials: 'same-origin',
                });

                const data = await response.json();

                if (!response.ok) {
                    throw new Error(data.error || 'Невірний логін або пароль');
                }

                // Token should be set as cookie by the server
                // Check for redirect cookie
                const redirectMatch = document.cookie.match(/(?:^|;\s*)redirect_after_login=([^;]*)/);
                if (redirectMatch) {
                    const redirectUrl = decodeURIComponent(redirectMatch[1]);
                    // Clear the cookie
                    document.cookie = 'redirect_after_login=; Max-Age=0; path=/;';
                    window.location.href = redirectUrl;
                } else {
                    window.location.href = '/';
                }

            } catch (err) {
                setLoading(false);
                showError(err.message || 'Помилка з\'єднання з сервером');
                passwordInput.value = '';
                passwordInput.focus();
            }
        });

        // Clear error styling on input
        [usernameInput, passwordInput].forEach(function(input) {
            input.addEventListener('input', function() {
                this.classList.remove('error');
                hideError();
            });
        });

        // Auto-focus username field
        usernameInput.focus();
    })();
    </script>
</body>
</html>
