<?php

function calendarParts($mailbox, int $uid, object $part, string $number = ''): array
{
    $result = [];
    if (!empty($part->parts)) {
        foreach ($part->parts as $index => $child) {
            $childNumber = $number === '' ? (string) ($index + 1) : $number . '.' . ($index + 1);
            $result = array_merge($result, calendarParts($mailbox, $uid, $child, $childNumber));
        }
        return $result;
    }
    $name = '';
    foreach (array_merge($part->parameters ?? [], $part->dparameters ?? []) as $parameter) {
        if (in_array(strtolower($parameter->attribute), ['name', 'filename'], true)) {
            $name = $parameter->value;
        }
    }
    $subtype = strtolower($part->subtype ?? '');
    if (!in_array($subtype, ['calendar', 'ics', 'icalendar'], true) && !preg_match('/\.ics$/i', $name)) {
        return [];
    }
    $body = $number === '' ? imap_body($mailbox, $uid, FT_UID | FT_PEEK)
        : imap_fetchbody($mailbox, $uid, $number, FT_UID | FT_PEEK);
    if ($body === false) {
        throw new RuntimeException('Could not read an email attachment.');
    }
    if (($part->encoding ?? 0) === 3) {
        $body = base64_decode($body, true);
        if ($body === false) {
            throw new RuntimeException('Could not decode an email attachment.');
        }
    } elseif (($part->encoding ?? 0) === 4) {
        $body = quoted_printable_decode($body);
    }
    return [$body];
}

function importMailbox(PDO $db, $mailbox, string $mailboxName, string $username, DateTimeZone $timezone): void
{
    $key = hash('sha256', $mailboxName . "\0" . $username);
    $lockName = 'tdb_' . substr($key, 0, 60);
    $lock = $db->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('This mailbox is already being scanned. Please try again later.');
    }
    try {
        $status = imap_status($mailbox, $mailboxName, SA_UIDVALIDITY | SA_UIDNEXT);
        if (!$status || !isset($status->uidvalidity, $status->uidnext)) {
            throw new RuntimeException('Could not read mailbox status.');
        }
        $statement = $db->prepare('SELECT uid_validity, last_uid FROM tdb_mailboxes WHERE mailbox_key = ?');
        $statement->execute([$key]);
        $saved = $statement->fetch(PDO::FETCH_ASSOC);
        $lastUid = $saved && (string) $saved['uid_validity'] === (string) $status->uidvalidity
            ? (int) $saved['last_uid'] : 0;
        $maxUid = (int) $status->uidnext - 1;
        if ($lastUid >= $maxUid) {
            return;
        }
        imap_errors();
        $uids = @imap_search($mailbox, 'UID ' . ($lastUid + 1) . ':' . $maxUid, SE_UID);
        if ($uids === false) {
            if (imap_errors()) {
                throw new RuntimeException('Could not search the mailbox.');
            }
            return;
        }
        sort($uids, SORT_NUMERIC);
        foreach ($uids as $uid) {
            if ($uid <= $lastUid || $uid > $maxUid) {
                continue;
            }
            $structure = imap_fetchstructure($mailbox, $uid, FT_UID);
            if (!$structure) {
                throw new RuntimeException('Could not read an email.');
            }
            $events = [];
            foreach (calendarParts($mailbox, $uid, $structure) as $content) {
                $events = array_merge($events, parseCalendar($content, $timezone));
            }
            $db->beginTransaction();
            try {
                foreach ($events as $event) {
                    saveImportedEvent($db, $event);
                }
                $statement = $db->prepare('INSERT INTO tdb_mailboxes (mailbox_key, uid_validity, last_uid)
                    VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE uid_validity = VALUES(uid_validity), last_uid = VALUES(last_uid)');
                $statement->execute([$key, $status->uidvalidity, $uid]);
                $db->commit();
            } catch (Throwable $e) {
                $db->rollBack();
                throw $e;
            }
        }
    } finally {
        $unlock = $db->prepare('SELECT RELEASE_LOCK(?)');
        $unlock->execute([$lockName]);
    }
}
