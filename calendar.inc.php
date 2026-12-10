<?php

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function calendarText(string $value): string
{
    return preg_replace_callback('/\\\\([nN\\\\,;])/', static function ($match) {
        return strtolower($match[1]) === 'n' ? "\n" : $match[1];
    }, $value);
}

function calendarDate(string $value, array $parameters, DateTimeZone $defaultZone): array
{
    $allDay = ($parameters['VALUE'] ?? '') === 'DATE' || preg_match('/^\d{8}$/', $value);
    $zone = $defaultZone;
    if (!$allDay && isset($parameters['TZID'])) {
        $zone = new DateTimeZone($parameters['TZID']);
    }
    if (!$allDay && str_ends_with($value, 'Z')) {
        $zone = new DateTimeZone('UTC');
    }
    $format = $allDay ? '!Ymd' : (str_ends_with($value, 'Z') ? '!Ymd\THis\Z' : '!Ymd\THis');
    $date = DateTimeImmutable::createFromFormat($format, $value, $zone);
    $errors = DateTimeImmutable::getLastErrors();
    if (!$date || ($errors && ($errors['warning_count'] || $errors['error_count']))) {
        throw new InvalidArgumentException('Invalid calendar date');
    }
    return [$date, (bool) $allDay];
}

function parseCalendar(string $content, DateTimeZone $timezone): array
{
    $content = preg_replace("/\r?\n[ \t]/", '', $content);
    $lines = preg_split('/\r\n|\n|\r/', $content);
    $events = [];
    $event = null;
    $depth = 0;
    $method = '';
    foreach ($lines as $line) {
        if ($event === null && str_starts_with(strtoupper($line), 'METHOD:')) {
            $method = strtoupper(substr($line, 7));
        }
        if (strtoupper($line) === 'BEGIN:VEVENT') {
            $event = [];
            $depth = 0;
            continue;
        }
        if ($event === null) {
            continue;
        }
        if (strtoupper($line) === 'END:VEVENT') {
            try {
                if (!isset($event['UID'])) {
                    continue;
                }
                $cancelled = strtoupper($event['STATUS'][0] ?? '') === 'CANCELLED' || $method === 'CANCEL';
                $uid = $event['UID'][0];
                $recurrence = $event['RECURRENCE-ID'][0] ?? '';
                if ($uid === '') {
                    continue;
                }
                if ($cancelled && !isset($event['DTSTART'])) {
                    $events[] = [
                        'import_key' => hash('sha256', $uid . "\0" . $recurrence),
                        'sequence' => max(0, (int) ($event['SEQUENCE'][0] ?? 0)),
                        'cancelled' => true, 'title' => '', 'location' => '', 'description' => '',
                        'start' => '1970-01-01 00:00:00', 'end' => '1970-01-01 00:00:00', 'all_day' => 0,
                    ];
                    continue;
                }
                if (!isset($event['DTSTART'])) {
                    continue;
                }
                [$start, $allDay] = calendarDate($event['DTSTART'][0], $event['DTSTART'][1], $timezone);
                if (isset($event['DTEND'])) {
                    [$end, $endAllDay] = calendarDate($event['DTEND'][0], $event['DTEND'][1], $timezone);
                    if ($allDay !== $endAllDay) {
                        continue;
                    }
                } elseif (isset($event['DURATION'])) {
                    $end = $start->add(new DateInterval($event['DURATION'][0]));
                } else {
                    $end = $allDay ? $start->modify('+1 day') : $start->modify('+1 second');
                }
                if ($end <= $start) {
                    continue;
                }
                $events[] = [
                    'import_key' => hash('sha256', $uid . "\0" . $recurrence),
                    'sequence' => max(0, (int) ($event['SEQUENCE'][0] ?? 0)),
                    'cancelled' => $cancelled,
                    'title' => mb_substr(calendarText($event['SUMMARY'][0] ?? '(Untitled)'), 0, 255),
                    'location' => mb_substr(calendarText($event['LOCATION'][0] ?? ''), 0, 255),
                    'description' => calendarText($event['DESCRIPTION'][0] ?? ''),
                    'start' => $start->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                    'end' => $end->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                    'all_day' => $allDay ? 1 : 0,
                ];
            } catch (Exception $e) {
                // Skip malformed events without discarding other events in the attachment.
            } finally {
                $event = null;
            }
            continue;
        }
        if (str_starts_with(strtoupper($line), 'BEGIN:')) {
            $depth++;
            continue;
        }
        if (str_starts_with(strtoupper($line), 'END:')) {
            $depth--;
            continue;
        }
        if ($depth !== 0 || !str_contains($line, ':')) {
            continue;
        }
        [$name, $value] = explode(':', $line, 2);
        $parts = explode(';', $name);
        $name = strtoupper(array_shift($parts));
        $parameters = [];
        foreach ($parts as $part) {
            if (str_contains($part, '=')) {
                [$key, $parameter] = explode('=', $part, 2);
                $parameters[strtoupper($key)] = trim($parameter, '"');
            }
        }
        $event[$name] = [$value, $parameters];
    }
    return $events;
}

function saveImportedEvent(PDO $db, array $event): void
{
    $statement = $db->prepare('INSERT INTO tdb_appointments
        (import_key, sequence_number, title, location, description, starts_at, ends_at, all_day, cancelled)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
        title = IF(VALUES(sequence_number) >= sequence_number, VALUES(title), title),
        location = IF(VALUES(sequence_number) >= sequence_number, VALUES(location), location),
        description = IF(VALUES(sequence_number) >= sequence_number, VALUES(description), description),
        starts_at = IF(VALUES(sequence_number) >= sequence_number, VALUES(starts_at), starts_at),
        ends_at = IF(VALUES(sequence_number) >= sequence_number, VALUES(ends_at), ends_at),
        all_day = IF(VALUES(sequence_number) >= sequence_number, VALUES(all_day), all_day),
        cancelled = IF(VALUES(sequence_number) >= sequence_number, VALUES(cancelled), cancelled),
        sequence_number = GREATEST(sequence_number, VALUES(sequence_number))');
    $statement->execute([$event['import_key'], $event['sequence'], $event['title'], $event['location'],
        $event['description'], $event['start'], $event['end'], $event['all_day'], (int) $event['cancelled']]);
}
