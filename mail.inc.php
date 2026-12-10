<?php

use Webklex\PHPIMAP\IMAP;

function calendarParts($message): array
{
    $result = [];
    foreach ($message->getAttachments() as $attachment) {
        $type = strtolower((string) $attachment->getMimeType());
        if ($type !== 'text/calendar' && !preg_match('/\.ics$/i', (string) $attachment->getName())) {
            continue;
        }
        $result[] = (string) $attachment->getContent();
    }
    return $result;
}

function importMailbox(PDO $db, $client, string $folderPath, string $username, DateTimeZone $timezone): void
{
    $key = hash('sha256', $folderPath . "\0" . $username);
    $lockName = 'tdb_' . substr($key, 0, 60);
    $lock = $db->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('This mailbox is already being scanned. Please try again later.');
    }
    try {
        $folder = $client->getFolderByPath($folderPath);
        if (!$folder) {
            throw new RuntimeException('Mailbox folder not found.');
        }
        $status = $folder->getStatus();
        $uidValidity = $status['uidvalidity'] ?? null;
        $uidNext = $status['uidnext'] ?? null;
        if ($uidValidity === null || $uidNext === null) {
            throw new RuntimeException('Could not read mailbox status.');
        }
        $statement = $db->prepare('SELECT uid_validity, last_uid FROM tdb_mailboxes WHERE mailbox_key = ?');
        $statement->execute([$key]);
        $saved = $statement->fetch(PDO::FETCH_ASSOC);
        $lastUid = $saved && (string) $saved['uid_validity'] === (string) $uidValidity
            ? (int) $saved['last_uid'] : 0;
        $maxUid = (int) $uidNext - 1;
        if ($lastUid >= $maxUid) {
            return;
        }
        $query = $folder->query()->leaveUnread();
        // Webklex quotes non-numeric search values ("UID "5:9"" is rejected by servers),
        // so the UID range search goes through the protocol directly.
        $uids = $client->getConnection()
            ->search(['UID ' . ($lastUid + 1) . ':' . $maxUid], IMAP::ST_UID)->validatedData();
        $uids = array_map('intval', $uids);
        sort($uids, SORT_NUMERIC);
        foreach ($uids as $uid) {
            if ($uid <= $lastUid || $uid > $maxUid) {
                continue;
            }
            $message = $query->getMessageByUid($uid);
            $events = [];
            foreach (calendarParts($message) as $content) {
                $events = array_merge($events, parseCalendar($content, $timezone));
            }
            $db->beginTransaction();
            try {
                foreach ($events as $event) {
                    saveImportedEvent($db, $event);
                }
                $statement = $db->prepare('INSERT INTO tdb_mailboxes (mailbox_key, uid_validity, last_uid)
                    VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE uid_validity = VALUES(uid_validity), last_uid = VALUES(last_uid)');
                $statement->execute([$key, $uidValidity, $uid]);
                $db->commit();
            } catch (Throwable $e) {
                $db->rollBack();
                throw $e;
            }
        }
        $statement = $db->prepare('INSERT INTO tdb_mailboxes (mailbox_key, uid_validity, last_uid)
            VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE uid_validity = VALUES(uid_validity), last_uid = VALUES(last_uid)');
        $statement->execute([$key, $uidValidity, $maxUid]);
    } finally {
        $unlock = $db->prepare('SELECT RELEASE_LOCK(?)');
        $unlock->execute([$lockName]);
    }
}
