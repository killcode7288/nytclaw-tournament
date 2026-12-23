<?php
/** Creates the admin login, once. Locked afterwards unless config.php allows a reset. */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/admin-layout.php';
start_session();

$exists = admin_exists();
$reset  = $exists && cfg('allow_password_reset') === true;
if ($exists && !$reset) {
    redirect('login.php');
}

$error = '';
$username = post_text('username');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = (string) cfg('setup_code');
    $password = post_password('password');
    if (!csrf_ok()) {
        $error = 'This page was open for too long. Try again.';
    } elseif (too_many('setup', 5, 15)) {
        $error = 'Too many wrong codes. Wait 15 minutes and try again.';
    } elseif (strlen($code) < 8) {
        $error = 'Set a setup_code of at least 8 characters in config.php first.';
    } elseif (!hash_equals($code, post_text('code'))) {
        record_attempt('setup');
        $error = 'That setup code is wrong. Copy it from config.php.';
    } elseif (!preg_match('/^[A-Za-z0-9._-]{3,40}$/', $username)) {
        $error = 'Choose an admin username of 3 to 40 letters, numbers, dots or dashes.';
    } else {
        $error = password_problem($password, post_password('again'));
    }

    if ($error === '') {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $admin = locked(function () use ($username, $hash, $reset) {
            if (!$reset && admin_exists()) {
                return null; // someone finished setup a moment earlier
            }
            $name = strtolower($username);
            $owner = run('SELECT * FROM admins ORDER BY id LIMIT 1')->fetch();
            if ($owner) { // a reset changes the owner's login only; other admins stay
                if (run('SELECT 1 FROM admins WHERE username = ? AND id <> ?', [$name, $owner['id']])->fetchColumn()) {
                    return 'taken';
                }
                run('UPDATE admins SET username = ?, password_hash = ?, session_version = session_version + 1 WHERE id = ?', [$name, $hash, $owner['id']]);
            } else {
                run('INSERT INTO admins (username, password_hash, session_version) VALUES (?, ?, ?)', [$name, $hash, random_int(1, 1000000000)]);
            }
            return run('SELECT * FROM admins WHERE username = ?', [$name])->fetch();
        });
        if (!$admin) {
            redirect('login.php');
        }
        if ($admin === 'taken') {
            $error = 'Another admin already uses that username. Choose a different one.';
        }
    }
    if ($error === '') {
        log_in($admin);
        flash($reset ? 'Password changed. Now set allow_password_reset back to false in config.php.' : 'Your admin login is ready.', $reset ? 'wait' : 'good');
        redirect('./');
    }
}
admin_head($reset ? 'Reset admin login' : 'Create admin login', true);
?>
<main>
  <h1><?= $reset ? 'Reset admin login' : 'Create admin login' ?></h1>
  <p>The setup code is in <strong>config.php</strong>. You only need it here.</p>
  <form method="post">
    <?= csrf_field() ?>
    <label for="code">Setup code</label>
    <input id="code" name="code" required autocomplete="off" value="<?= e(post_text('code')) ?>">
    <label for="username">Admin username</label>
    <input id="username" name="username" required autocomplete="username" autocapitalize="none" value="<?= e($username) ?>">
    <label for="password">Password (at least 10 characters)</label>
    <input id="password" name="password" type="password" required minlength="10" maxlength="72" autocomplete="new-password">
    <label for="again">Password again</label>
    <input id="again" name="again" type="password" required autocomplete="new-password">
    <p class="error" role="alert"><?= e($error) ?></p>
    <button class="button" type="submit"><?= $reset ? 'Reset login' : 'Create login' ?></button>
  </form>
</main>
</body></html>
