<?php
use Webklex\PHPIMAP\ClientManager;

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/calendar.inc.php';
require __DIR__ . '/mail.inc.php';
$config = require __DIR__ . '/config.inc.php';
$timezone = new DateTimeZone($config['timezone']);
$utc = new DateTimeZone('UTC');
session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax',
]);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$error = '';
$notice = $_SESSION['notice'] ?? '';
unset($_SESSION['notice']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        http_response_code(403);
        exit('Ungültige Anfrage.');
    }
    $action = $_POST['action'] ?? '';
    if ($action === 'logout') {
        $_SESSION = [];
        session_destroy();
        header('Location: index.php');
        exit;
    }
    if ($action === 'login' && !isset($_SESSION['user'])) {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $client = null;
        if ($username !== '' && $password !== '') {
            try {
                $client = (new ClientManager())->make($config['imap'] + [
                    'username' => $username,
                    'password' => $password,
                ]);
                $client->connect();
            } catch (Throwable $e) {
                $client = null;
                $loginDetail = get_class($e) . ': ' . $e->getMessage();
                error_log('IMAP login failed: ' . $loginDetail);
            }
        }
        if (!$client) {
            $error = 'IMAP-Anmeldung fehlgeschlagen.'
                . (!empty($config['debug']) && isset($loginDetail) ? ' [Debug] ' . $loginDetail : '');
        } else {
            session_regenerate_id(true);
            $_SESSION['user'] = $username;
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            try {
                $db = new PDO($config['db_dsn'], $config['db_user'], $config['db_password'], [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
                importMailbox($db, $client, $config['imap_folder'], $username, $timezone);
            } catch (Throwable $e) {
                $detail = get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
                error_log('Calendar import failed: ' . $detail . "\n" . $e->getTraceAsString());
                $_SESSION['notice'] = 'Der E-Mail-Import ist fehlgeschlagen. Bitte später erneut anmelden.'
                    . (!empty($config['debug']) ? ' [Debug] ' . $detail : '');
            } finally {
                try {
                    $client->disconnect();
                } catch (Throwable $e) {
                    error_log('IMAP disconnect failed: ' . $e->getMessage());
                }
            }
            header('Location: index.php');
            exit;
        }
    }
}

$appointments = [];
if (isset($_SESSION['user'])) {
    try {
        $db ??= new PDO($config['db_dsn'], $config['db_user'], $config['db_password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
            $title = trim((string) ($_POST['title'] ?? ''));
            $location = trim((string) ($_POST['location'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $startText = (string) ($_POST['start'] ?? '');
            $endText = (string) ($_POST['end'] ?? '');
            $start = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $startText, $timezone);
            $end = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $endText, $timezone);
            if ($title === '' || mb_strlen($title) > 255 || mb_strlen($location) > 255
                || strlen($description) > 65535 || !$start || !$end
                || $start->format('Y-m-d\TH:i') !== $startText || $end->format('Y-m-d\TH:i') !== $endText
                || $end <= $start) {
                $error = 'Bitte Titel und einen gültigen Zeitraum mit Ende nach Beginn eingeben.';
            } else {
                $statement = $db->prepare('INSERT INTO tdb_appointments (title, location, description, starts_at, ends_at)
                    VALUES (?, ?, ?, ?, ?)');
                $statement->execute([$title, $location, $description, $start->setTimezone($utc)->format('Y-m-d H:i:s'),
                    $end->setTimezone($utc)->format('Y-m-d H:i:s')]);
                header('Location: index.php?month=' . $start->format('Y-m'));
                exit;
            }
        }
        $monthText = (string) ($_GET['month'] ?? (new DateTimeImmutable('now', $timezone))->format('Y-m'));
        $month = DateTimeImmutable::createFromFormat('!Y-m', $monthText, $timezone);
        if (!$month || $month->format('Y-m') !== $monthText || $month->format('Y') < 1000 || $month->format('Y') > 9998) {
            $month = new DateTimeImmutable('first day of this month midnight', $timezone);
        }
        $nextMonth = $month->modify('+1 month');
        $statement = $db->prepare('SELECT * FROM tdb_appointments WHERE cancelled = 0 AND starts_at < ? AND ends_at > ? ORDER BY starts_at, id');
        $statement->execute([$nextMonth->setTimezone($utc)->format('Y-m-d H:i:s'), $month->setTimezone($utc)->format('Y-m-d H:i:s')]);
        $appointments = $statement->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('Calendar database error: ' . $e->getMessage());
        $error = 'Die Kalenderdatenbank ist nicht verfügbar.';
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Terminkalender</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<nav><strong>Terminkalender</strong>
<?php if (isset($_SESSION['user'])): ?>
<span><?= h($_SESSION['user']) ?></span>
<form method="post"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="logout"><button type="submit">Abmelden</button></form>
<?php endif; ?>
</nav>
<main>
<?php if ($error): ?><p class="alert" role="alert"><?= h($error) ?></p><?php endif; ?>
<?php if ($notice): ?><p class="alert" role="status"><?= h($notice) ?></p><?php endif; ?>
<?php if (!isset($_SESSION['user'])): ?>
<h1>Anmeldung</h1>
<form method="post" class="form">
  <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
  <input type="hidden" name="action" value="login">
  <label>IMAP-Benutzername <input name="username" autocomplete="username" required></label>
  <label>Passwort <input type="password" name="password" autocomplete="current-password" required></label>
  <button type="submit" class="primary">Anmelden</button>
</form>
<?php elseif (isset($month)): ?>
<div class="heading">
  <h1>Termine – <?= h($month->format('m.Y')) ?></h1>
  <div><a class="button" href="?month=<?= h($month->modify('-1 month')->format('Y-m')) ?>">← Vorheriger Monat</a>
  <a class="button" href="index.php">Heute</a>
  <a class="button" href="?month=<?= h($nextMonth->format('Y-m')) ?>">Nächster Monat →</a></div>
</div>
<div class="calendar-wrap"><table class="calendar">
<thead><tr><?php foreach (['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'] as $day): ?><th scope="col"><?= $day ?></th><?php endforeach; ?></tr></thead>
<tbody>
<?php
$day = $month->modify('-' . ($month->format('N') - 1) . ' days');
$last = $nextMonth->modify('+' . (7 - $nextMonth->modify('-1 day')->format('N')) . ' days');
while ($day < $last):
    echo '<tr>';
    for ($i = 0; $i < 7; $i++, $day = $day->modify('+1 day')):
        $dayEnd = $day->modify('+1 day');
?>
<td class="<?= $day->format('m') !== $month->format('m') ? 'outside' : '' ?>">
<time datetime="<?= $day->format('Y-m-d') ?>"><?= $day->format('j') ?></time>
<?php foreach ($appointments as $appointment):
    $eventStart = new DateTimeImmutable($appointment['starts_at'], $utc);
    $eventEnd = new DateTimeImmutable($appointment['ends_at'], $utc);
    if ($eventStart >= $dayEnd || $eventEnd <= $day) continue;
?>
<div class="event">
  <?php if (!$appointment['all_day'] && $eventStart >= $day): ?><span><?= h($eventStart->setTimezone($timezone)->format('H:i')) ?></span> <?php endif; ?>
  <strong><?= h($appointment['title']) ?></strong>
  <?php if ($appointment['location'] !== ''): ?><div><?= h($appointment['location']) ?></div><?php endif; ?>
  <?php if ($appointment['description'] !== ''): ?><details><summary>Details</summary><?= nl2br(h($appointment['description'])) ?></details><?php endif; ?>
</div>
<?php endforeach; ?>
</td>
<?php endfor; echo '</tr>'; endwhile; ?>
</tbody></table></div>
<h2>Neuer Termin</h2>
<form method="post" class="form">
  <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
  <input type="hidden" name="action" value="add">
  <label>Titel <input name="title" maxlength="255" required></label>
  <label>Beginn <input type="datetime-local" name="start" required></label>
  <label>Ende <input type="datetime-local" name="end" required></label>
  <label>Ort <input name="location" maxlength="255"></label>
  <label>Beschreibung <textarea name="description" rows="3"></textarea></label>
  <button class="primary" type="submit">Speichern</button>
</form>
<?php endif; ?>
</main>
</body>
</html>
