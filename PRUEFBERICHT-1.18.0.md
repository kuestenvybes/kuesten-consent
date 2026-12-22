# Küsten Consent 1.18.0 – Automatische Startregeln

Die WordPress-Installation im Shared Webhosting verwendete eine bestehende PHP-Sperre unter wp-content. Der erste Versuch dort lieferte HTTP 403. Die Sperre blieb unverändert. Die finale Version verwendet zwei eigene Verzeichnisse direkt unter dem WordPress-Stamm. Die Prüfung per HTTPS bestätigte für beide vom Plugin erzeugten Regeln den automatischen Start der Vorabprüfung. Weder am PHP-Server noch an bestehenden Zeitplänen wurden globale Änderungen vorgenommen.

## HTTPS-Prüfung

Temporäre zugriffsgeschützte Testskripte in kvc-scripts und kvc-cron verwendeten feste Ziele auf einem lokalen HTTP-Empfänger. Die .user.ini wurde jeweils durch das Plugin angelegt. Kein Startparameter wurde an die Webanfragen angehängt. Die Tabelle enthält die tatsächlich empfangenen Anfragen beider Ordner zusammen.

| Entscheidung | IA-Pfad | Matomo-Pfad | Funktionale Kontrolle |
|---|---:|---:|---:|
| Ohne WordPress und ohne Beleg | 0/2 | 0/2 | 4/4 |
| Ablehnung | 0/2 | 0/2 | 4/4 |
| Nur Independent Analytics | 2/2 | 0/2 | 4/4 |
| Widerruf | 0/2 | 0/2 | 4/4 |

Alle 32 erwarteten Ergebnisse wurden erreicht. Die drei Entscheidungen wurden über die öffentliche Einwilligungsschnittstelle gespeichert. Für den lokalen IA-Pfad wurde die Home-URL nach der Belegprüfung ausschließlich im jeweiligen Testprozess auf das lokale Ziel abgebildet. Die Testskripte wurden anschließend entfernt. Beide Ordner enthalten nur .htaccess und .user.ini. Verzeichnislisten sowie direkter Zugriff auf .user.ini lieferten jeweils HTTP 403.

## Automatik und Regression

- Der tägliche WordPress-Termin und der registrierte Abgleich wurden bestätigt. Der separat aufgerufene Abgleich erkannte die zuvor gesicherte und entfernte Regel im leeren Cron-Ordner und stellte sie bytegleich wieder her. Ein nachgelagerter Rücksicherungscheck im Testskript verwendete nach einem Verzeichniswechsel einen falschen relativen Pfad. Der anschließende Vergleich am absoluten Zielpfad bestätigte die Wiederherstellung und alle 58 Paketdateien.
- Lokale Tests deckten die erstmalige Einrichtung, wiederholte Ausführung, Konflikte, symbolische Links, Reparatur, Deaktivierung und Rückbau ab. Die PHP-Tests und je 31 Prüfungen in Chromium, WebKit und Firefox bestanden.
- Sieben öffentliche Seiten lieferten HTTP 200. Die geschützte Klickaktion lehnte vor der Wahl, nach Ablehnung und nach Widerruf mit HTTP 403 ab. Bei Freigabe und nach Seitenwechsel erreichte die leere Testanfrage die Eingabeprüfung mit HTTP 422. Die direkte Klickdatei blieb bei HTTP 403.

## Reichweite

Die Zieladresse des Cronjobs wurde über HTTPS getestet. Ein zeitgesteuerter Start durch den Webhoster wurde nicht beobachtet. Das Plugin erstellt keine Cronjobs und ändert keine externen Zeitpläne. CLI-Befehle und eigenständige Prozesse außerhalb der verwalteten Verzeichnisse benötigen weiterhin eine passende Startregel. Ohne geladenes WordPress sind individuelle Belege nicht verfügbar. Erkannte Messziele bleiben dann gesperrt. Die Grenzen für dynamische Includes, indirekte Aufrufe, Weiterleitungen und unbekannte Ziele bleiben bestehen.
