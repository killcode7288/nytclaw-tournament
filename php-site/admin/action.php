<?php
/** Approve, reject, or return a payment to pending, or delete a rejected entry. */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/admin-layout.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('./');
}
$filter = post_text('filter');
$back = './' . (isset(STATUSES[$filter]) ? '?status=' . $filter : '');

try {
    if (!csrf_ok()) {
        throw new UserError('This page was open for too long. Reload it and try again.');
    }
    $status = post_text('status');
    $id = (int) post_text('id');
    $player = $status === 'delete' ? delete_player($id) : set_status($id, $status);
    $done = [
        'approved' => "Approved {$player['username']}.",
        'rejected' => "Rejected {$player['username']}. Their place is open again.",
        'delete'   => "Deleted {$player['username']}.",
        'pending'  => "Moved {$player['username']} back to pending.",
    ][$status];
} catch (UserError $e) {
    if (wants_json()) {
        send_json(['error' => $e->getMessage()], 422);
    }
    flash($e->getMessage(), 'bad');
    redirect($back);
}
if (wants_json()) {
    send_json(['message' => $done]);
}
flash($done);
redirect($back);
