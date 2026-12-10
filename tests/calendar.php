<?php
require __DIR__ . '/../calendar.inc.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$zone = new DateTimeZone('Europe/Berlin');
$ics = "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nUID:test-123\r\n"
    . "DTSTART;TZID=Europe/Berlin:20261210T120000\r\nDTEND:20261210T130000Z\r\n"
    . "SUMMARY:Planning\\, discussion\r\n continued\r\n"
    . "DESCRIPTION:First\\nSecond\r\nEND:VEVENT\r\n"
    . "BEGIN:VEVENT\r\nUID:all-day\r\nDTSTART;VALUE=DATE:20260329\r\nEND:VEVENT\r\n"
    . "BEGIN:VEVENT\r\nUID:bad\r\nDTSTART:invalid\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
$events = parseCalendar($ics, $zone);
check(count($events) === 2, 'Expected valid events only');
check($events[0]['title'] === 'Planning, discussioncontinued', 'Folded text was not decoded');
check($events[0]['description'] === "First\nSecond", 'Escaped text was not decoded');
check($events[0]['start'] === '2026-12-10 11:00:00' && $events[0]['end'] === '2026-12-10 13:00:00', 'Time zone conversion failed');
check($events[1]['all_day'] === 1 && $events[1]['start'] === '2026-03-28 23:00:00'
    && $events[1]['end'] === '2026-03-29 22:00:00', 'All-day DST boundary failed');

$cancel = parseCalendar("BEGIN:VCALENDAR\r\nMETHOD:CANCEL\r\nBEGIN:VEVENT\r\nUID:test-123\r\nSEQUENCE:2\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n", $zone);
check(count($cancel) === 1 && $cancel[0]['cancelled'] && $cancel[0]['import_key'] === $events[0]['import_key'], 'Cancellation failed');

if (getenv('TDB_TEST_DSN')) {
    $db = new PDO(getenv('TDB_TEST_DSN'), getenv('TDB_TEST_USER') ?: 'root', getenv('TDB_TEST_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $events[0]['import_key'] = hash('sha256', random_bytes(32));
    $cancel[0]['import_key'] = $events[0]['import_key'];
    try {
        saveImportedEvent($db, $events[0]);
        saveImportedEvent($db, $cancel[0]);
        saveImportedEvent($db, $events[0]);
        $query = $db->prepare('SELECT cancelled, sequence_number FROM tdb_appointments WHERE import_key = ?');
        $query->execute([$events[0]['import_key']]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        check((int) $row['cancelled'] === 1 && (int) $row['sequence_number'] === 2, 'Older invitation restored a cancellation');
    } finally {
        $query = $db->prepare('DELETE FROM tdb_appointments WHERE import_key = ?');
        $query->execute([$events[0]['import_key']]);
    }
}
echo "Calendar tests passed\n";
