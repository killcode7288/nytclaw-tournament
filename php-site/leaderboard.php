<?php
/** Just the leaderboard table, for the page to refresh itself with. */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/scores.php';
security_headers();
show_leaderboard();
