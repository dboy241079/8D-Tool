<?php
require_once __DIR__ . '/auth.php';

$returnTo = safe_login_return_to($_POST['return_to'] ?? ($_GET['return'] ?? ($_SESSION['login_return_to'] ?? 'dashboard.php')));

if (current_user()) {
    redirect($returnTo);
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    $stmt = pdo()->prepare('SELECT * FROM users WHERE email = ? AND active = 1 LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];

        $returnTo = safe_login_return_to($_POST['return_to'] ?? ($_SESSION['login_return_to'] ?? 'dashboard.php'));
        unset($_SESSION['login_return_to']);

        redirect($returnTo);
    }

    $error = 'E-Mail oder Passwort ist falsch.';
}
?>
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login · <?= e(APP_NAME) ?></title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/style.css" rel="stylesheet">

    <style>
        :root {
            --card-bg: rgba(255, 255, 255, 0.12);
            --card-border: rgba(255, 255, 255, 0.22);
            --text-light: #ffffff;
            --text-soft: rgba(255, 255, 255, 0.78);
            --dark-blue: #0b1f36;
            --accent-blue: #0d6efd;
            --shadow: 0 24px 60px rgba(0, 0, 0, 0.35);
        }

        html, body {
            min-height: 100%;
        }

        body {
            margin: 0;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            color: var(--text-light);
            background:
                linear-gradient(100deg, rgba(6, 18, 36, 0.88) 0%, rgba(6, 18, 36, 0.72) 38%, rgba(6, 18, 36, 0.35) 100%),
                url('assets/img/login-bg-8d.png') center center / cover no-repeat fixed;
            overflow-x: hidden;
        }

        .login-shell {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 32px 18px;
        }

        .login-wrapper {
            width: 100%;
            max-width: 1320px;
        }

        .login-grid {
            display: grid;
            grid-template-columns: 1.15fr 470px;
            gap: 42px;
            align-items: center;
            min-height: calc(100vh - 64px);
        }

        .login-info {
            padding: 24px 10px 24px 8px;
            max-width: 720px;
        }

        .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 10px 16px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.10);
            border: 1px solid rgba(255, 255, 255, 0.18);
            color: #fff;
            font-size: 0.95rem;
            font-weight: 600;
            margin-bottom: 20px;
            backdrop-filter: blur(8px);
        }

        .login-info h1 {
            font-size: clamp(2.4rem, 4vw, 4.5rem);
            font-weight: 800;
            line-height: 1.03;
            margin-bottom: 18px;
            text-shadow: 0 14px 40px rgba(0, 0, 0, 0.35);
        }

        .login-info p {
            font-size: 1.08rem;
            line-height: 1.65;
            color: var(--text-soft);
            max-width: 620px;
            margin-bottom: 28px;
        }

        .feature-list {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
            max-width: 620px;
        }

        .feature-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px 16px;
            border-radius: 16px;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.12);
            backdrop-filter: blur(6px);
            color: #fff;
            font-weight: 500;
        }

        .feature-dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #4ade80;
            box-shadow: 0 0 0 6px rgba(74, 222, 128, 0.14);
            flex: 0 0 auto;
        }

        .login-panel {
            width: 100%;
        }

        .login-card {
            border-radius: 28px;
            padding: 34px 30px 28px;
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            box-shadow: var(--shadow);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
        }

        .login-card h2 {
            font-size: 2rem;
            font-weight: 800;
            margin-bottom: 6px;
            color: #fff;
        }

        .login-card .subline {
            color: var(--text-soft);
            margin-bottom: 26px;
        }

        .form-label {
            color: #fff;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .form-control {
            min-height: 50px;
            border-radius: 14px;
            border: 1px solid rgba(255, 255, 255, 0.18);
            background: rgba(255, 255, 255, 0.12);
            color: #fff;
            padding: 12px 14px;
        }

        .form-control::placeholder {
            color: rgba(255, 255, 255, 0.55);
        }

        .form-control:focus {
            color: #fff;
            background: rgba(255, 255, 255, 0.16);
            border-color: rgba(13, 110, 253, 0.7);
            box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.18);
        }

        .btn-login {
            min-height: 52px;
            border-radius: 14px;
            font-weight: 700;
            font-size: 1rem;
            border: 0;
            background: linear-gradient(135deg, #0d6efd, #0b5ed7);
            box-shadow: 0 14px 30px rgba(13, 110, 253, 0.32);
            transition: transform .18s ease, box-shadow .18s ease;
        }

        .btn-login:hover {
            transform: translateY(-1px);
            box-shadow: 0 18px 34px rgba(13, 110, 253, 0.38);
        }

        .alert {
            border-radius: 14px;
        }

        .login-footer-note {
            margin-top: 18px;
            text-align: center;
            color: rgba(255, 255, 255, 0.65);
            font-size: 0.92rem;
        }

        @media (max-width: 1100px) {
            .login-grid {
                grid-template-columns: 1fr 430px;
                gap: 28px;
            }

            .feature-list {
                grid-template-columns: 1fr;
                max-width: 520px;
            }
        }

        @media (max-width: 991.98px) {
            .login-grid {
                grid-template-columns: 1fr;
                min-height: auto;
                gap: 26px;
            }

            .login-info {
                padding: 0;
                max-width: 100%;
                text-align: center;
            }

            .login-info p {
                margin-left: auto;
                margin-right: auto;
            }

            .feature-list {
                margin: 0 auto;
            }

            .login-panel {
                max-width: 520px;
                margin: 0 auto;
            }
        }

        @media (max-width: 575.98px) {
            .login-shell {
                padding: 18px 14px;
            }

            .login-card {
                padding: 26px 20px 22px;
                border-radius: 22px;
            }

            .login-info h1 {
                font-size: 2rem;
            }

            .eyebrow {
                font-size: 0.85rem;
                padding: 8px 14px;
            }

            .feature-item {
                font-size: 0.95rem;
            }
        }
    </style>
</head>
<body>
    <main class="login-shell">
        <div class="login-wrapper">
            <div class="login-grid">

                <div class="login-info">
                    <div class="eyebrow">
                        <span>8D Reklamationstool</span>
                    </div>

                    <h1>Qualität sichern.<br>Probleme nachhaltig lösen.</h1>

                    <p>
                        Verwalte Reklamationen, Maßnahmen, Nachweise und 8D-Schritte
                        zentral in einem modernen System. Melde dich an und arbeite
                        strukturiert an Ursachen, Lösungen und Verbesserungen.
                    </p>

                    <div class="feature-list">
                        <div class="feature-item">
                            <span class="feature-dot"></span>
                            <span>Reklamationen zentral verwalten</span>
                        </div>
                        <div class="feature-item">
                            <span class="feature-dot"></span>
                            <span>8D-Schritte sauber dokumentieren</span>
                        </div>
                        <div class="feature-item">
                            <span class="feature-dot"></span>
                            <span>Maßnahmen und Fristen überwachen</span>
                        </div>
                        <div class="feature-item">
                            <span class="feature-dot"></span>
                            <span>Bilder, Dateien und Nachweise bündeln</span>
                        </div>
                    </div>
                </div>

                <div class="login-panel">
                    <div class="login-card">
                        <h2>Login</h2>
                        <p class="subline">Bitte mit deinen Zugangsdaten anmelden</p>

                        <?php if ($returnTo !== 'dashboard.php'): ?>
                            <div class="alert alert-info py-2">
                                Du wirst nach dem Login direkt weitergeleitet.
                            </div>
                        <?php endif; ?>

                        <?php if ($error): ?>
                            <div class="alert alert-danger"><?= e($error) ?></div>
                        <?php endif; ?>

                        <form method="post" autocomplete="off">
                            <?= csrf_field() ?>
                            <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">

                            <div class="mb-3">
                                <label class="form-label">E-Mail</label>
                                <input
                                    type="email"
                                    name="email"
                                    class="form-control"
                                    required
                                    value="<?= e($_POST['email'] ?? '') ?>"
                                    placeholder="deine@email.de"
                                >
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Passwort</label>
                                <input
                                    type="password"
                                    name="password"
                                    class="form-control"
                                    required
                                    placeholder="Passwort eingeben"
                                >
                            </div>

                            <button class="btn btn-primary btn-login w-100 mt-2">Einloggen</button>
                        </form>

                        <div class="login-footer-note">
                            <?= e(APP_NAME) ?>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </main>
</body>
</html>