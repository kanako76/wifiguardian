<?php
require_once __DIR__ . '/config.php';

// Logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: login.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = isset($_POST['username']) ? trim($_POST['username']) : '';
    $pass = isset($_POST['password']) ? $_POST['password'] : '';

    if ($user === WG_ADMIN_USER && password_verify($pass, WG_ADMIN_PASS_HASH)) {
        $_SESSION['wg_user'] = $user;
        header('Location: app.php');
        exit;
    }
    $error = 'Identifiants incorrects';
}

if (isLoggedIn()) {
    header('Location: app.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WiFi Guardian — Login</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: #0f172a; color: #e2e8f0; display: flex; align-items: center; justify-content: center; min-height: 100vh; }
        .login-card { background: #1e293b; border-radius: 16px; padding: 40px; width: 380px; box-shadow: 0 25px 50px rgba(0,0,0,0.4); }
        .logo { text-align: center; margin-bottom: 30px; }
        .logo .icon { font-size: 48px; margin-bottom: 8px; }
        .logo h1 { font-size: 22px; font-weight: 700; color: #38bdf8; }
        .logo p { font-size: 13px; color: #94a3b8; margin-top: 4px; }
        .field { margin-bottom: 20px; }
        .field label { display: block; font-size: 13px; font-weight: 600; color: #94a3b8; margin-bottom: 6px; }
        .field input { width: 100%; padding: 12px 14px; background: #0f172a; border: 1px solid #334155; border-radius: 8px; color: #e2e8f0; font-size: 15px; outline: none; transition: border-color 0.2s; }
        .field input:focus { border-color: #38bdf8; }
        .btn { width: 100%; padding: 12px; background: #0ea5e9; color: white; border: none; border-radius: 8px; font-size: 15px; font-weight: 600; cursor: pointer; transition: background 0.2s; }
        .btn:hover { background: #0284c7; }
        .error { background: #7f1d1d; color: #fca5a5; padding: 10px 14px; border-radius: 8px; font-size: 13px; margin-bottom: 16px; }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="logo">
            <div class="icon">&#128737;</div>
            <h1>WiFi Guardian</h1>
            <p>Controle parental WiFi</p>
        </div>
        <?php if ($error): ?>
            <div class="error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        <form method="POST">
            <div class="field">
                <label>Utilisateur</label>
                <input type="text" name="username" autofocus required>
            </div>
            <div class="field">
                <label>Mot de passe</label>
                <input type="password" name="password" required>
            </div>
            <button type="submit" class="btn">Connexion</button>
        </form>
    </div>
</body>
</html>
