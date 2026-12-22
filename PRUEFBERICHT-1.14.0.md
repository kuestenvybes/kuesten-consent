# Küsten Consent 1.14.0 – Wirksamkeitsprüfung

## Shared Webhosting mit WordPress und WooCommerce

Die Installation lieferte Version 1.14.0 aus. Alle 53 Paketdateien stimmten mit den bereitgestellten Dateien überein. Küsten Consent lud zuerst, die übrigen regulären Plugins behielten ihre relative Reihenfolge.

Über die öffentliche Einwilligungsschnittstelle wurden drei aufeinanderfolgende Entscheidungen gespeichert. Je ein separater PHP-CLI-Prozess lud den Shop mit dem jeweiligen Testbeleg und prüfte die Auswahl. Die installierten Bibliotheken erhielten zur Laufzeit zusammengesetzte URLs. Ein lokaler HTTP-Empfänger zählte die tatsächlich eingegangenen Anfragen. Für das lokale IA-Muster wurde die Home-URL nach der Belegprüfung ausschließlich im Testprozess auf diesen Empfänger abgebildet.

| Entscheidung | Independent-Analytics-Pfad | Matomo-Pfad | Funktionskontrolle |
|---|---:|---:|---:|
| Ablehnung | 0/4 | 0/4 | 4/4 |
| Nur Independent Analytics | 4/4 | 0/4 | 4/4 |
| Widerruf | 0/4 | 0/4 | 4/4 |

Alle 36 Ergebnisse entsprachen der Erwartung. Getestet wurden WPForms Lite mit Unirest und Stripe, MailPoet mit dem parallelen Mixpanel-Client und WP-Optimize mit dem Closure Compiler. Für den Compiler wurde der geprüfte Lader explizit aufgerufen, weil die Klasse im Testshop nicht automatisch aufgelöst wurde. Die Prüfung greift dort vor der Transportwahl. Die Messziele waren synthetisch. Der Versuch belegt weder eine reguläre Nutzung aller vier Clients noch eine reale Zahlung oder einen Newsletterversand. Er misst die installierten Klassen im PHP-CLI-Prozess. Andere PHP-Lader und Webserver-Konfigurationen können abweichen.

Für einen Testshop mit passenden Klassen, aktivierter Automatik und IA-Auswahl lässt sich der Versuch über `KVC_WP_ROOT=/pfad/zu/wordpress KVC_HOST=shop.example bash tests/dynamic-transports.sh` wiederholen. Er erzeugt drei Einwilligungsbelege.

## Browser und Regression

- Öffentlicher Browserlauf mit isoliertem Profil. Vor Auswahl, bei Ablehnung und nach Widerruf war das IA-Skript gesperrt. Die geschützte Klickaktion antwortete mit HTTP 403. Bei gezielter Freigabe und nach Seitenwechsel erreichte die leere Testanfrage die Eingabeprüfung mit HTTP 422. Die direkte Klickdatei blieb durch die vorhandene Serversperre durchgehend bei HTTP 403.
- Startseite, Shop, Konto, Warenkorb, Kontakt, Newsletter und Instagram-Seite antworteten mit HTTP 200.
- Lokale PHP-Tests und Syntaxprüfungen erfolgreich. Je 31 von 31 lokalen Browserprüfungen in Chromium, WebKit und Firefox bestanden.

## Grenzen

Die zusätzliche Kontrolle gilt für bekannte Messziele und exakt geprüfte Klassendateien. Bereits geladene Klassen, geänderte Dateien, andere Transportbibliotheken, nachträgliche Weiterleitungen und unabhängige Prozesse sind dadurch nicht pauschal geschützt. Nach Plugin-Updates den Ladestatus im Healthcheck prüfen.
