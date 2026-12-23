<?php
/** Lets a player check whether their payment has been approved. */
require __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('./#status');
}
start_session();

if (!csrf_ok()) {
    $reply = ['error' => 'This page was open for too long. Reload it and check again.'];
} elseif (too_many('status', 40, 60)) {
    $reply = ['error' => 'There have been too many checks from this connection. Try again in an hour.'];
} else {
    record_attempt('status');
    $row = run(
        'SELECT username, status FROM registrations WHERE reference_key = ? AND username_key = ?',
        [reference_key(post_text('reference')), username_key(post_text('username'))]
    )->fetch();
    $messages = [
        'pending'  => 'is registered. Payment is still pending, so check again later.',
        'approved' => 'is confirmed. Payment is approved and your place is secured.',
        'rejected' => 'was not accepted because the payment could not be verified. Message support on WhatsApp.',
    ];
    $reply = $row
        ? ['status' => $row['status'], 'message' => $row['username'] . ' ' . $messages[$row['status']]]
        : ['error' => 'No registration matches that username and reference. Check both and try again.'];
}
if (wants_json()) {
    send_json($reply, isset($reply['error']) ? 422 : 200);
}
$_SESSION['status_reply'] = $reply;
redirect('./#status');
