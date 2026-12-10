CREATE TABLE tdb_appointments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    import_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    sequence_number INT NOT NULL DEFAULT 0,
    title VARCHAR(255) NOT NULL,
    location VARCHAR(255) NOT NULL DEFAULT '',
    description TEXT NOT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    all_day TINYINT(1) NOT NULL DEFAULT 0,
    cancelled TINYINT(1) NOT NULL DEFAULT 0,
    UNIQUE KEY tdb_import_key (import_key),
    KEY tdb_dates (starts_at, ends_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tdb_mailboxes (
    mailbox_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    uid_validity BIGINT UNSIGNED NOT NULL,
    last_uid BIGINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
