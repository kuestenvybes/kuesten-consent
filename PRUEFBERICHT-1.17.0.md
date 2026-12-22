# Küsten Consent 1.17.0 – Eigenständige PHP-Skripte

## Prüfung im Shared Webhosting

Der PHP-Startparameter auto_prepend_file ermöglichte die Zielprüfung vor dem Versand in einem eigenständigen Skript. Für HTTPS galt die Regel ausschließlich im temporären Testordner über .user.ini. Für CLI wurde der Parameter mit -d übergeben. Die vorhandene Konfiguration der Website und bestehende Cronjobs blieben unverändert. Alle temporären Testordner wurden aus dem Webstamm entfernt.

### Ohne WordPress

Zwei identische, zugriffsgeschützte PHP-Dateien wurden über HTTPS mit und ohne Startregel aufgerufen. Der lokale HTTP-Empfänger protokollierte die tatsächlich angekommenen Pfade. Beide Dateien antworteten mit HTTP 200. Der CLI-Vergleich nutzte dasselbe Skript jeweils mit und ohne Startparameter. Er enthielt einen direkten Versand und einen parallelen Versand.

| Startweise | Messanfragen angekommen | Funktionale Anfragen angekommen |
|---|---:|---:|
| HTTPS ohne Startregel | 2/2 | 2/2 |
| HTTPS mit Startregel | 0/2 | 2/2 |
| CLI ohne Startregel | 2/2 | 2/2 |
| CLI mit Startregel | 0/2 | 2/2 |

Ohne geladenes WordPress ist keine Prüfung des Einwilligungsregisters möglich. Der Schutz verweigert die erkannten Messaufrufe vorsorglich. Benutzerdefinierte WordPress-Ziele sind in diesem Fall nicht verfügbar.

### Mit WordPress und Testbeleg

Für jeden Lauf wurden über die öffentliche Einwilligungsschnittstelle drei aufeinanderfolgende Testentscheidungen gespeichert. Das gestartete Skript lud vor dem Versand WordPress und verwendete die jeweilige Entscheidung. Die lokale Home-URL wurde im Testprozess nach der Belegprüfung auf den Testempfänger abgebildet. Alle Messpfade waren synthetisch. Der Webtest nutzte HTTPS und eine temporäre Startregel. Die CLI-Prüfung verwendete den bisher ungeschützten direkten Aufruf aus dem vorigen Prüfaufbau.

| Entscheidung | HTTPS IA | HTTPS Matomo | HTTPS Funktion | CLI IA | CLI Matomo | CLI Funktion |
|---|---:|---:|---:|---:|---:|---:|
| Ablehnung | 0/1 | 0/1 | 2/2 | 0/1 | 0/1 | 1/1 |
| Nur Independent Analytics | 1/1 | 0/1 | 2/2 | 1/1 | 0/1 | 1/1 |
| Widerruf | 0/1 | 0/1 | 2/2 | 0/1 | 0/1 | 1/1 |

Insgesamt ergaben die 16 Vergleiche ohne WordPress und 21 Versuche mit Beleg die erwarteten Ergebnisse. Die Kontrollen ohne Startregel belegen ausdrücklich, dass unkonfigurierte Prozesse nicht erfasst werden.

## Regression und Grenzen

- 45 erwartete Ergebnisse mit Mollie, WPForms Lite (Unirest und Stripe), MailPoet (Mixpanel) und WP-Optimize (Closure Compiler, im Test explizit geladen). Keine Zahlung oder Übertragung an echte Trackinganbieter.
- Der öffentliche Browserlauf zeigte vor der Auswahl, nach Ablehnung und nach Widerruf HTTP 403 für die IA-Klickaktion. Bei Freigabe und nach Seitenwechsel erreichte die leere Anfrage die Eingabeprüfung mit HTTP 422. Die direkte Klickdatei blieb bei HTTP 403.
- Sieben öffentliche Seiten lieferten HTTP 200. Alle 57 Paketdateien wurden abgeglichen. Die lokalen PHP-Tests sowie je 31 Prüfungen in Chromium, Firefox und WebKit bestanden.
- Für die Wiederholung der CLI-Tests dienen `bash tests/standalone.sh` sowie auf einem geeigneten eigenen Testshop `KVC_WP_ROOT=/pfad/zu/wordpress KVC_HOST=shop.example bash tests/dynamic-transports.sh`. Der zweite Test erzeugt drei Einwilligungsbelege.

Die Startregel gilt für die jeweilige Hauptdatei bis 1 MiB. Zusätzliche Includes, variable Funktionsnamen, unbekannte Empfänger, Weiterleitungen und alternative Versandwege bleiben mögliche Lücken. Die Startregel vor dem Entfernen des Plugins löschen und die PHP-Cachefrist abwarten.
