<?php
/** Lets the owner (the first admin) add and remove other admins. */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/admin-layout.php';
$admin = require_admin();

if (!is_owner($admin)) {
    flash('Only the owner can add or remove admins.', 'bad');
    redirect('./');
}

$error = '';
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post_text('do');
    if (!csrf_ok()) {
        $error = 'This page was open for too long. Try again.';
    } elseif ($do === 'remove') {
        $other = run('SELECT * FROM admins WHERE id = ?', [(int) post_text('id')])->fetch();
        if ($other && !is_owner($other)) {
            run('DELETE FROM admins WHERE id = ?', [$other['id']]);
            flash("Removed {$other['username']}. They have been logged out.");
        } else {
            flash('That admin cannot be removed.', 'bad');
        }
        redirect('admins.php');
    } elseif ($do === 'add') {
        $username = strtolower(post_text('username'));
        $password = post_password('password');
        if (!preg_match('/^[a-z0-9._-]{3,40}$/', $username)) {
            $error = 'Choose a username of 3 to 40 letters, numbers, dots or dashes.';
        } else {
            $error = password_problem($password, post_password('again'));
        }
        if ($error === '') {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $added = locked(function () use ($username, $hash) {
                if (run('SELECT 1 FROM admins WHERE username = ?', [$username])->fetchColumn()) {
                    return false;
                }
                run('INSERT INTO admins (username, password_hash, session_version) VALUES (?, ?, ?)', [$username, $hash, random_int(1, 1000000000)]);
                return true;
            });
            if ($added) {
                flash("Added $username. Give them their username and password privately.");
                redirect('admins.php');
            }
            $error = 'There is already an admin with that username.';
        }
    }
}
$admins = run('SELECT id, username FROM admins ORDER BY id')->fetchAll();
admin_head('Admins', true);
?>
<main>
  <h1>Admins</h1>
  <p>Admins can see players and approve or reject payments. Only you, the owner, can add or remove admins.</p>
  <?php show_flash(); ?>
  <ul class="admins">
    <?php foreach ($admins as $a): ?>
      <li>
        <strong><?= e($a['username']) ?></strong>
        <?php if (is_owner($a)): ?>
          <span>Owner</span>
        <?php else: ?>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="do" value="remove">
            <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
            <button class="act rejected" type="submit" aria-label="Remove <?= e($a['username']) ?>">Remove</button>
          </form>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>

  <h2>Add an admin</h2>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="do" value="add">
    <label for="username">Username</label>
    <input id="username" name="username" required minlength="3" maxlength="40" autocomplete="off" autocapitalize="none" spellcheck="false" value="<?= e($username) ?>">
    <label for="password">Password (at least 10 characters)</label>
    <input id="password" name="password" type="password" required minlength="10" maxlength="72" autocomplete="new-password">
    <label for="again">Password again</label>
    <input id="again" name="again" type="password" required autocomplete="new-password">
    <p class="error" role="alert"><?= e($error) ?></p>
    <button class="button" type="submit">Add admin</button>
  </form>
  <p class="back">They can choose their own password after logging in, under Change password.</p>
  <p class="back"><a href="./">Back to players</a></p>
</main>
</body></html>
