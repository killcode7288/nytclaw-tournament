<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/admin-layout.php';
$admin = require_admin();

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = post_password('password');
    if (!csrf_ok()) {
        $error = 'This page was open for too long. Try again.';
    } elseif (too_many('password', 6, 15)) {
        $error = 'Too many wrong passwords. Wait 15 minutes and try again.';
    } elseif (!password_verify(post_password('current'), $admin['password_hash'])) {
        record_attempt('password');
        $error = 'Your current password is wrong.';
    } else {
        $error = password_problem($password, post_password('again'));
    }
    if ($error === '') {
        run('UPDATE admins SET password_hash = ?, session_version = session_version + 1 WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $admin['id']]);
        log_in(run('SELECT * FROM admins WHERE id = ?', [$admin['id']])->fetch());
        flash('Password changed. Other devices have been logged out.');
        redirect('./');
    }
}
admin_head('Change password', true);
?>
<main>
  <h1>Change password</h1>
  <form method="post">
    <?= csrf_field() ?>
    <input type="text" name="username" value="<?= e($admin['username']) ?>" autocomplete="username" hidden>
    <label for="current">Current password</label>
    <input id="current" name="current" type="password" required autocomplete="current-password">
    <label for="password">New password (at least 10 characters)</label>
    <input id="password" name="password" type="password" required minlength="10" maxlength="72" autocomplete="new-password">
    <label for="again">New password again</label>
    <input id="again" name="again" type="password" required autocomplete="new-password">
    <p class="error" role="alert"><?= e($error) ?></p>
    <button class="button" type="submit">Change password</button>
  </form>
  <p class="back"><a href="./">Back to players</a></p>
</main>
</body></html>
