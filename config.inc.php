<?php

// IMAP settings for Webklex\PHPIMAP\ClientManager (same client as kdb);
// username and password are supplied at login.
return [
    // Show exception details on login/import errors; set to false in production.
    'debug' => true,
    'imap' => [
        'host' => 'mail.example.com',
        'port' => 993,
        'encryption' => 'tls',
        'validate_cert' => true,
        'protocol' => 'imap',
    ],
    'imap_folder' => 'INBOX',
    'db_dsn' => 'mysql:host=localhost;dbname=tdb;charset=utf8mb4',
    'db_user' => 'tdb',
    'db_password' => '',
    'timezone' => 'Europe/Berlin',
];
