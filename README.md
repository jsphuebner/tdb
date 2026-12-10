# tdb – gemeinsamer Terminkalender

Eine PHP-Webanwendung mit IMAP-Anmeldung, Monatsansicht und gemeinsamem
Terminbestand. Alle angemeldeten Benutzer sehen dieselben Termine.

## Installation

1. PHP 8.2 oder neuer mit den Erweiterungen `pdo_mysql`, `mbstring`, `iconv`,
   `json` und `openssl` sowie [Composer](https://getcomposer.org) und einen
   MySQL-Server installieren. Einen Webserver mit PHP-Unterstützung und HTTPS
   einrichten. Die PHP-Erweiterung `imap` wird nicht benötigt.
2. Im Projektverzeichnis die Abhängigkeiten installieren. Das ist derselbe
   IMAP-Client wie in kdb ([webklex/php-imap](https://github.com/Webklex/php-imap) ^6.0):

   ```sh
   composer install --no-dev
   ```

   Das Verzeichnis `vendor/` wird nicht eingecheckt und muss auf jedem Server
   per `composer install` erzeugt werden. Updates: `composer update`.
3. Eine leere MySQL-Datenbank und einen dafür berechtigten Benutzer anlegen.
   Das Schema importieren:

   ```sh
   mysql -u tdb -p tdb < tdb.sql
   ```

4. In `config.inc.php` den MySQL-DSN, Benutzer und Passwort, die Zeitzone
   (IANA-Zeitzonenname) sowie den IMAP-Server (`imap`: Host, Port,
   Verschlüsselung) und den Ordner (`imap_folder`, Standard `INBOX`) einstellen. TLS und Zertifikatsprüfung für
   IMAP eingeschaltet lassen. Zugangsdaten nicht in die Versionsverwaltung
   einchecken; die Konfiguration auf dem Server vor unbefugtem Zugriff schützen.
5. Das Projekt auf dem Webserver bereitstellen und `index.php` über HTTPS
   öffnen. Mit dem persönlichen IMAP-Benutzernamen und -Passwort anmelden.
   Das Passwort wird nicht in der Sitzung gespeichert. PHP benötigt ein
   beschreibbares Sitzungsverzeichnis.

## Verwendung und Import

Nach jeder erfolgreichen Anmeldung werden neue Nachrichten im konfigurierten
Postfach auf iCalendar-Anhänge (`.ics` oder `text/calendar`) geprüft. Ein
UID-Cursor je Benutzer und Postfach verhindert erneutes Lesen bereits geprüfter
Nachrichten; bei geänderter IMAP-UIDVALIDITY wird das Postfach erneut geprüft.
Mit `debug => true` in `config.inc.php` werden Fehlerdetails zusätzlich auf der Seite angezeigt (immer auch im PHP-Error-Log).
Der Import verändert keine Nachrichten oder Gelesen-Markierungen. Ein Importfehler
wird angezeigt; bei der nächsten Anmeldung wird der Import fortgesetzt.

Termine mit derselben iCalendar-UID werden gemeinsam gespeichert und anhand
der SEQUENCE aktualisiert bzw. storniert. Termine können auch über das Formular
unter der Monatsansicht erstellt werden. Angezeigte und manuell eingegebene
Zeiten verwenden die konfigurierte Zeitzone.

Der Import unterstützt einzelne VEVENTs, Ganztagstermine, UTC-, lokale und
IANA-TZID-Zeiten sowie explizite Einzeländerungen mit RECURRENCE-ID. RRULE,
RDATE, EXDATE und selbstdefinierte VTIMEZONE-Regeln werden nicht expandiert;
bei wiederkehrenden Terminen wird nur das enthaltene ursprüngliche Ereignis
und jede explizit enthaltene Einzeländerung angezeigt. Es werden nur das
konfigurierte Postfach und keine weiteren Ordner durchsucht.
