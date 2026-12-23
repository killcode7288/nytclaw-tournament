<?php
/** Shared code: settings, database, sessions, security. */

$CONFIG = require __DIR__ . '/../config.php';

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

const STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'];

/** An error whose message is safe and useful to show to the visitor. */
class UserError extends RuntimeException
{
    public $field;
    public function __construct(string $message, string $field = '')
    {
        parent::__construct($message);
        $this->field = $field;
    }
}

set_exception_handler(function (Throwable $e) {
    error_log('NYT CLAW: ' . $e);
    if (!headers_sent()) {
        http_response_code(500);
        if (wants_json()) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'The site could not save or load data just now. Try again in a minute.']);
            exit;
        }
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!doctype html><meta charset="utf-8"><title>Site problem</title><p style="font:18px sans-serif;margin:3rem">'
        . 'The site could not reach its database. If you run this site, check the database settings in config.php, '
        . 'make sure the data folder is writable, and look in your hosting error log.</p>';
    exit;
});

// ---- Helpers ------------------------------------------------------------

function cfg(string $path)
{
    global $CONFIG;
    $value = $CONFIG;
    foreach (explode('.', $path) as $key) {
        if (!is_array($value) || !array_key_exists($key, $value)) {
            return null;
        }
        $value = $value[$key];
    }
    return $value;
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function wants_json(): bool
{
    return strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
}

function send_json(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function redirect(string $to): void
{
    header('Location: ' . $to, true, 303);
    exit;
}

function post_text(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

/** Asset address that changes when the file changes, so browsers never show an old copy. */
function asset(string $path, string $prefix = ''): string
{
    $time = @filemtime(__DIR__ . '/../assets/' . $path);
    return e($prefix . 'assets/' . $path . '?v=' . ($time ?: 1));
}

function security_headers(): void
{
    header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; object-src 'none'");
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');
}

function event_start(): DateTimeImmutable
{
    return new DateTimeImmutable(cfg('event.starts_at'), new DateTimeZone(cfg('event.timezone')));
}

/** "14:02 GMT" style zone name. Accra reports itself as GMT. */
function show_time(string $utc): string
{
    $date = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    return $date->setTimezone(new DateTimeZone(cfg('event.timezone')))->format('j M Y, g:i A');
}

function utc_now(int $offset = 0): string
{
    return gmdate('Y-m-d H:i:s', time() + $offset);
}

function lower(string $text): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
}

function whatsapp_link(string $message = ''): string
{
    $url = 'https://wa.me/' . preg_replace('/\D/', '', cfg('whatsapp'));
    return $message === '' ? $url : $url . '?text=' . rawurlencode($message);
}

// ---- Database -----------------------------------------------------------

function db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $c = cfg('database');
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    if ($c['driver'] === 'mysql') {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], $c['port'], $c['name']);
        $connection = new PDO($dsn, $c['username'], $c['password'], $options);
    } else {
        $connection = new PDO('sqlite:' . $c['sqlite_file'], null, null, $options);
        $connection->exec('PRAGMA busy_timeout = 8000');
    }
    create_tables($connection, $c['driver'] === 'mysql');
    return $pdo = $connection;
}

function create_tables(PDO $pdo, bool $mysql): void
{
    try {
        $pdo->query('SELECT 1 FROM settings LIMIT 1');
        return; // already set up
    } catch (PDOException $e) {
        // first visit, or first visit since an update: add whatever is missing
    }
    $id  = $mysql ? 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $end = $mysql ? ' DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin' : '';

    $pdo->exec("CREATE TABLE IF NOT EXISTS registrations (
        id $id,
        username VARCHAR(40) NOT NULL,
        username_key VARCHAR(80) NOT NULL,
        payment_method VARCHAR(40) NOT NULL,
        reference VARCHAR(60) NOT NULL,
        reference_key VARCHAR(60) NOT NULL UNIQUE,
        status VARCHAR(10) NOT NULL DEFAULT 'pending',
        created_at DATETIME NOT NULL,
        reviewed_at DATETIME NULL
    )$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS admins (
        id $id,
        username VARCHAR(40) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        session_version INT NOT NULL DEFAULT 1
    )$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS attempts (
        id $id,
        kind VARCHAR(20) NOT NULL,
        ip VARCHAR(45) NOT NULL,
        created_at DATETIME NOT NULL
    )$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS site_lock (id INT NOT NULL PRIMARY KEY, n INT NOT NULL)$end");
    $insert = $mysql ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
    $pdo->exec("$insert INTO site_lock (id, n) VALUES (1, 0)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS scores (
        player_id INT NOT NULL,
        match_no INT NOT NULL,
        placement INT NULL,
        eliminations INT NULL,
        PRIMARY KEY (player_id, match_no)
    )$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (name VARCHAR(40) NOT NULL PRIMARY KEY, value VARCHAR(200) NOT NULL)$end");
    $pdo->exec("$insert INTO settings (name, value) VALUES ('stage', '0')");
}

function run(string $sql, array $params = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($params);
    return $statement;
}

/**
 * Runs $work alone: anyone else calling locked() waits their turn. This is what
 * stops two people taking the 50th place at the same moment.
 */
function locked(callable $work)
{
    $pdo = db();
    // Some free hosts only offer MySQL tables without transactions (MyISAM),
    // so MySQL also takes a named lock, which works with every table type.
    $name = null;
    if (cfg('database.driver') === 'mysql') {
        $name = 'nytclaw_' . substr(sha1((string) cfg('database.name')), 0, 16);
        if ((int) run('SELECT GET_LOCK(?, 15)', [$name])->fetchColumn() !== 1) {
            throw new UserError('The site is very busy. Try again in a moment.');
        }
    }
    $pdo->beginTransaction();
    try {
        $pdo->exec('UPDATE site_lock SET n = n + 1 WHERE id = 1');
        $result = $work();
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    } finally {
        if ($name !== null) {
            run('SELECT RELEASE_LOCK(?)', [$name])->fetchColumn();
        }
    }
}

// ---- Limits on repeated attempts ----------------------------------------

function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? 'unknown', 0, 45);
}

function too_many(string $kind, int $limit, int $minutes): bool
{
    $count = run(
        'SELECT COUNT(*) FROM attempts WHERE kind = ? AND ip = ? AND created_at > ?',
        [$kind, client_ip(), utc_now(-60 * $minutes)]
    )->fetchColumn();
    return (int) $count >= $limit;
}

function record_attempt(string $kind): void
{
    run('DELETE FROM attempts WHERE created_at < ?', [utc_now(-86400)]);
    run('INSERT INTO attempts (kind, ip, created_at) VALUES (?, ?, ?)', [$kind, client_ip(), utc_now()]);
}

// ---- Sessions and form tokens -------------------------------------------

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    ini_set('session.use_strict_mode', '1');
    session_name('nytclaw');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_ok(): bool
{
    return hash_equals(csrf_token(), post_text('csrf'));
}

// ---- Admin login --------------------------------------------------------

function admin_exists(): bool
{
    return (int) run('SELECT COUNT(*) FROM admins')->fetchColumn() > 0;
}

function current_admin(): ?array
{
    start_session();
    if (empty($_SESSION['admin_id'])) {
        return null;
    }
    $idle = time() - ($_SESSION['admin_seen'] ?? 0);
    $admin = run('SELECT * FROM admins WHERE id = ?', [$_SESSION['admin_id']])->fetch();
    if (!$admin || $idle > 7200 || (int) $admin['session_version'] !== ($_SESSION['admin_version'] ?? 0)) {
        unset($_SESSION['admin_id'], $_SESSION['admin_seen'], $_SESSION['admin_version']);
        return null;
    }
    $_SESSION['admin_seen'] = time();
    return $admin;
}

function log_in(array $admin): void
{
    start_session();
    session_regenerate_id(true);
    unset($_SESSION['csrf']);
    $_SESSION['admin_id'] = (int) $admin['id'];
    $_SESSION['admin_version'] = (int) $admin['session_version'];
    $_SESSION['admin_seen'] = time();
}

function require_admin(): array
{
    $admin = current_admin();
    if (!$admin) {
        if (wants_json()) {
            send_json(['error' => 'You have been logged out. Log in again.', 'login' => true], 401);
        }
        redirect('login.php');
    }
    return $admin;
}

// ---- Registrations ------------------------------------------------------

/** Rejected entries give their place back; pending and approved ones hold it. */
function places_taken(): int
{
    return (int) run("SELECT COUNT(*) FROM registrations WHERE status <> 'rejected'")->fetchColumn();
}

function registration_state(): string
{
    $stage = (int) run("SELECT value FROM settings WHERE name = 'stage'")->fetchColumn();
    if ($stage > 0 || time() >= event_start()->getTimestamp()) {
        return 'closed';
    }
    return places_taken() >= (int) cfg('event.max_players') ? 'full' : 'open';
}

/** "ab-12 34" and "AB1234" are the same reference. */
function reference_key(string $reference): string
{
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $reference));
}

function username_key(string $username): string
{
    return lower(preg_replace('/\s+/u', ' ', trim($username)));
}

function register_player(string $username, string $method, string $reference): array
{
    $username = trim((string) preg_replace('/\s+/u', ' ', $username));
    if ($username === '' || !preg_match('/^[^\p{C}<>]{3,40}$/u', $username)) {
        throw new UserError('Enter your Epic display name, between 3 and 40 characters.', 'username');
    }
    if (!array_key_exists($method, cfg('payment.methods'))) {
        throw new UserError('Choose how you paid.', 'payment_method');
    }
    $key = reference_key($reference);
    if (!preg_match('/^[A-Za-z0-9 .\/_-]{4,60}$/', $reference) || strlen($key) < 4) {
        throw new UserError('Enter the transaction reference from your payment message. It uses letters and numbers only.', 'reference');
    }

    return locked(function () use ($username, $method, $reference, $key) {
        $state = registration_state();
        if ($state === 'closed') {
            throw new UserError('Registration has closed because the tournament has started.');
        }
        if ($state === 'full') {
            throw new UserError('All ' . cfg('event.max_players') . ' places are taken. If you have already paid, message support on WhatsApp.');
        }
        if (run('SELECT 1 FROM registrations WHERE reference_key = ?', [$key])->fetchColumn()) {
            throw new UserError('This transaction reference has already been used. Check it, or message support on WhatsApp.', 'reference');
        }
        if (run("SELECT 1 FROM registrations WHERE username_key = ? AND status <> 'rejected'", [username_key($username)])->fetchColumn()) {
            throw new UserError('This Fortnite username is already registered.', 'username');
        }
        run(
            'INSERT INTO registrations (username, username_key, payment_method, reference, reference_key, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$username, username_key($username), $method, $reference, $key, 'pending', utc_now()]
        );
        return ['username' => $username, 'method' => $method, 'reference' => $reference];
    });
}

function set_status(int $id, string $status): array
{
    if (!isset(STATUSES[$status])) {
        throw new UserError('Choose approve, reject or pending.');
    }
    return locked(function () use ($id, $status) {
        $player = run('SELECT * FROM registrations WHERE id = ?', [$id])->fetch();
        if (!$player) {
            throw new UserError('That registration no longer exists. Refresh the list.');
        }
        if ($player['status'] === 'rejected' && $status !== 'rejected') {
            if (places_taken() >= (int) cfg('event.max_players')) {
                throw new UserError('All ' . cfg('event.max_players') . ' places are taken. Reject another entry before restoring ' . $player['username'] . '.');
            }
            $again = run(
                "SELECT 1 FROM registrations WHERE username_key = ? AND status <> 'rejected' AND id <> ?",
                [$player['username_key'], $id]
            )->fetchColumn();
            if ($again) {
                throw new UserError($player['username'] . ' has registered again since this entry was rejected. Review the newer entry instead.');
            }
        }
        run('UPDATE registrations SET status = ?, reviewed_at = ? WHERE id = ?', [$status, $status === 'pending' ? null : utc_now(), $id]);
        return $player;
    });
}

/** Removes a rejected entry for good, with any scores. Its reference and username can be used again. */
function delete_player(int $id): array
{
    return locked(function () use ($id) {
        $player = run('SELECT * FROM registrations WHERE id = ?', [$id])->fetch();
        if (!$player) {
            throw new UserError('That registration no longer exists. Refresh the list.');
        }
        if ($player['status'] !== 'rejected') {
            throw new UserError('Reject ' . $player['username'] . ' before deleting them.');
        }
        run('DELETE FROM scores WHERE player_id = ?', [$id]);
        run('DELETE FROM registrations WHERE id = ?', [$id]);
        return $player;
    });
}
