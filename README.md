# tdb – gemeinsamer Terminkalender

Eine PHP-Webanwendung mit IMAP-Anmeldung, Monatsansicht und gemeinsamem
Terminbestand. Alle angemeldeten Benutzer sehen dieselben Termine.

## Installation

1. PHP 8.1 oder neuer mit den Erweiterungen `imap`, `pdo_mysql` und `mbstring`
   sowie einen MySQL-Server installieren. Einen Webserver mit PHP-Unterstützung
   und HTTPS einrichten (bei PHP 8.4 muss die IMAP-Erweiterung separat
   installiert werden).
2. Eine leere MySQL-Datenbank und einen dafür berechtigten Benutzer anlegen.
   Das Schema importieren:

   ```sh
   mysql -u tdb -p tdb < tdb.sql
   ```

3. In `config.inc.php` den MySQL-DSN, Benutzer und Passwort, die Zeitzone
   (IANA-Zeitzonenname) und das IMAP-Postfach einstellen. Beispiel:
   `{mail.example.com:993/imap/ssl}INBOX`. TLS und Zertifikatsprüfung für
   IMAP eingeschaltet lassen. Zugangsdaten nicht in die Versionsverwaltung
   einchecken; die Konfiguration auf dem Server vor unbefugtem Zugriff schützen.
4. Das Projekt auf dem Webserver bereitstellen und `index.php` über HTTPS
   öffnen. Mit dem persönlichen IMAP-Benutzernamen und -Passwort anmelden.
   Das Passwort wird nicht in der Sitzung gespeichert. PHP benötigt ein
   beschreibbares Sitzungsverzeichnis.

## Verwendung und Import

Nach jeder erfolgreichen Anmeldung werden neue Nachrichten im konfigurierten
Postfach auf iCalendar-Anhänge (`.ics` oder `text/calendar`) geprüft. Ein
UID-Cursor je Benutzer und Postfach verhindert erneutes Lesen bereits geprüfter
Nachrichten; bei geänderter IMAP-UIDVALIDITY wird das Postfach erneut geprüft.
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
