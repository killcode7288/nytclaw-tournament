<?php
/** Page frame shared by the admin pages. */

function admin_head(string $title, bool $narrow = false): void
{
    security_headers();
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e($title) ?> | NYT CLAW admin</title>
<link rel="icon" href="<?= asset('icon.svg', '../') ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= asset('base.css', '../') ?>">
<link rel="stylesheet" href="<?= asset('admin.css', '../') ?>">
<script src="<?= asset('admin.js', '../') ?>" defer></script>
</head>
<body<?= $narrow ? ' class="narrow"' : '' ?>>
    <?php
}

/** The owner is the first admin, created at setup. */
function is_owner(array $admin): bool
{
    return (int) $admin['id'] === (int) run('SELECT MIN(id) FROM admins')->fetchColumn();
}

function admin_top(array $admin): void
{
    ?>
<header class="top">
  <p class="brand">NYT CLAW <span>admin</span></p>
  <nav aria-label="Admin">
    <a href="./">Players</a>
    <a href="scores.php">Scores</a>
    <a href="../">View site</a>
    <?php if (is_owner($admin)): ?><a href="admins.php">Admins</a><?php endif; ?>
    <a href="password.php">Change password</a>
    <form method="post" action="logout.php"><?= csrf_field() ?><button type="submit" class="link">Log out</button></form>
  </nav>
</header>
    <?php
}

function flash(string $message, string $kind = 'good'): void
{
    start_session();
    $_SESSION['flash'] = [$kind, $message];
}

function show_flash(): void
{
    start_session();
    [$kind, $message] = $_SESSION['flash'] ?? ['', ''];
    unset($_SESSION['flash']);
    echo '<p class="flash ' . e($kind) . '" id="flash" role="status">' . e($message) . '</p>';
}

/** Returns an error message, or '' when the pair is acceptable. */
function password_problem(string $password, string $again): string
{
    if (strlen($password) < 10) {
        return 'Use a password of at least 10 characters.';
    }
    if (strlen($password) > 72) {
        return 'Use a password of 72 characters or fewer.';
    }
    return $password === $again ? '' : 'The two passwords do not match.';
}

/** Passwords are used exactly as typed, so they are not trimmed. */
function post_password(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}
