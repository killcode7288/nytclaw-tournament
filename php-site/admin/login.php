<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/admin-layout.php';
start_session();

if (!admin_exists()) {
    redirect('setup.php');
}
if (current_admin()) {
    redirect('./');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $error = 'This page was open for too long. Try again.';
    } elseif (too_many('login', 6, 15)) {
        $error = 'Too many failed logins. Wait 15 minutes and try again.';
    } else {
        $admin = run('SELECT * FROM admins WHERE username = ?', [strtolower(post_text('username'))])->fetch();
        // Always check a hash, so a wrong username takes as long as a wrong password.
        $hash = $admin ? $admin['password_hash'] : password_hash('no such admin', PASSWORD_DEFAULT);
        if (password_verify(post_password('password'), $hash) && $admin) {
            run("DELETE FROM attempts WHERE kind = 'login' AND ip = ?", [client_ip()]);
            log_in($admin);
            redirect('./');
        }
        record_attempt('login');
        $error = 'Wrong username or password.';
    }
}
admin_head('Log in', true);
?>
<main>
  <h1>NYT CLAW admin</h1>
  <?php show_flash(); ?>
  <form method="post">
    <?= csrf_field() ?>
    <label for="username">Username</label>
    <input id="username" name="username" required autofocus autocomplete="username" autocapitalize="none" value="<?= e(post_text('username')) ?>">
    <label for="password">Password</label>
    <input id="password" name="password" type="password" required autocomplete="current-password">
    <p class="error" role="alert"><?= e($error) ?></p>
    <button class="button" type="submit">Log in</button>
  </form>
  <p class="back"><a href="../">Back to the tournament page</a></p>
</main>
</body></html>
