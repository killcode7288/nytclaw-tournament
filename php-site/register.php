<?php
/** Receives the registration form. Works with or without JavaScript. */
require __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('./#register');
}
start_session();

$input = [
    'username'       => post_text('username'),
    'payment_method' => post_text('payment_method'),
    'reference'      => post_text('reference'),
];

try {
    if (!csrf_ok()) {
        throw new UserError('This page was open for too long. Reload it and register again.');
    }
    if (post_text('website') !== '') { // hidden field that only spam bots fill in
        throw new UserError('Registration was not accepted. Message support on WhatsApp.');
    }
    if (too_many('register', 20, 60)) {
        throw new UserError('There have been too many attempts from this connection. Try again in an hour, or message support on WhatsApp.');
    }
    record_attempt('register');
    $player = register_player($input['username'], $input['payment_method'], $input['reference']);
} catch (UserError $e) {
    if (wants_json()) {
        send_json(['error' => $e->getMessage(), 'field' => $e->field], 422);
    }
    $_SESSION['form'] = ['error' => $e->getMessage(), 'field' => $e->field, 'input' => $input];
    redirect('./#register');
}

$done = [
    'username' => $player['username'],
    'whatsapp' => whatsapp_link(
        "Hello, I have registered for the NYT CLAW tournament.\n"
        . 'Fortnite username: ' . $player['username'] . "\n"
        . 'Paid with: ' . $player['method'] . "\n"
        . 'Transaction reference: ' . $player['reference']
    ),
    'places_left' => max(0, (int) cfg('event.max_players') - places_taken()),
];
if (wants_json()) {
    send_json($done);
}
$_SESSION['done'] = $done;
redirect('./#register');
