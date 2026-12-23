<?php
require __DIR__ . '/../includes/bootstrap.php';
start_session();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $_SESSION = [];
    session_regenerate_id(true);
}
redirect('login.php');
