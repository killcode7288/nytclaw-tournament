<?php
/**
 * NYT CLAW settings. This is the only file you need to edit.
 * Change the text between the quotes, save, and upload it again.
 */
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'config.php') { http_response_code(404); exit; }

return [

    // ---- Admin setup ---------------------------------------------------
    // You type this code once, at /admin/setup.php, to create the admin login.
    // Change it to something only you know.
    'setup_code' => 'CHANGE-ME-SETUP-CODE',

    // Forgot the admin password? Set this to true, open /admin/setup.php,
    // choose a new password, then set it back to false.
    'allow_password_reset' => false,

    // ---- Database ------------------------------------------------------
    // 'sqlite' needs no setup: it is a single file in the data folder.
    // To use MySQL instead, change 'driver' to 'mysql' and fill in the details.
    'database' => [
        'driver'      => 'sqlite',
        'sqlite_file' => __DIR__ . '/data/tournament-CHANGE-ME.sqlite',

        'host'     => 'localhost',
        'port'     => 3306,
        'name'     => 'nytclaw',
        'username' => 'root',
        'password' => '',
    ],

    // ---- Tournament ----------------------------------------------------
    'event' => [
        'name'        => 'Fortnite Solo Tournament',
        'starts_at'   => '2026-12-27 14:00', // year-month-day hour:minute, 24-hour clock
        'timezone'    => 'Africa/Accra',     // GMT
        'matches'     => 5,
        'max_players' => 50,
        'entry_fee'   => 'GH₵30',
    ],

    'prizes' => [
        ['place' => '1st place', 'amount' => '4,500',   'unit' => 'V-Bucks'],
        ['place' => '2nd place', 'amount' => '2,400',   'unit' => 'V-Bucks'],
        ['place' => '3rd place', 'amount' => '800',     'unit' => 'V-Bucks'],
    ],

    // One line per rule. Add, remove or reword as you like.
    'rules' => [
        'This is a solo tournament. Every player competes alone.',
        'There are five matches. Your points from all five are added together.',
        'The player with the highest total points wins.',
        'Register with your exact Epic display name, and play on that account.',
        'One entry per player, up to 50 players.',
        'Your place is confirmed once your payment has been checked and approved.',
    ],

    // ---- Points --------------------------------------------------------
    // Each number on the left is the LAST place that earns the points on the right,
    // so 10 => 3 after 5 => 5 means 6th to 10th earn 3. Lower places earn 0.
    // Totals update by themselves if you change these.
    'scoring' => [
        'placement'   => [1 => 10, 2 => 8, 3 => 7, 4 => 6, 5 => 5, 10 => 3, 20 => 1],
        'elimination' => 1,
    ],

    // ---- Payment -------------------------------------------------------
    'payment' => [
        'recipient' => 'Recipient Name',
        'methods'   => [
            'MTN MoMo'     => '0XXXXXXXXX',
            'Telecel Cash' => '0XXXXXXXXX',
        ],
    ],

    // ---- Support -------------------------------------------------------
    // International format, digits only: 233 then the number without its first 0.
    'whatsapp' => '233XXXXXXXXX',
];
