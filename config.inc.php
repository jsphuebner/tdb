<?php

// Use a TLS-protected IMAP connection; see PHP's imap_open mailbox syntax.
return [
    'imap_mailbox' => '{mail.example.com:993/imap/ssl}INBOX',
    'db_dsn' => 'mysql:host=localhost;dbname=tdb;charset=utf8mb4',
    'db_user' => 'tdb',
    'db_password' => '',
    'timezone' => 'Europe/Berlin',
];
