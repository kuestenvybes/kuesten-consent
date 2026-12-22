# Küsten Consent 1.15.0 – Wirksamkeitsprüfung

**Die Klassenprüfung erweitert den Schutz. Eine universelle Sperre ist auf der geprüften Installation nicht erreicht.** Ein freistehender nativer cURL-Aufruf aus dem Testskript erreichte trotz Ablehnung und nach Widerruf jeweils einmal den lokalen Empfänger. Diese Gegenprobe liegt außerhalb der geschützten Klassen und belegt keine tatsächliche Übertragung an einen Trackinganbieter.

## Shared Webhosting mit WordPress und WooCommerce

Alle 54 Paketdateien wurden per SHA-256 abgeglichen. Der erneute Scan der sieben regulären Plugins mit bisherigen cURL-Funden ergab 27 mögliche Versandstellen und 17 Klassen. Davon waren 14 zusätzliche Kandidaten für die automatische Prüfung. Das sind Quellcodefunde, keine Zahl aktiver Tracker. Unter den zusätzlichen Kandidaten bestätigte der kontrollierte Versuch die automatische Klassenprüfung für den Mollie-Adapter. Bei den übrigen fehlte im untersuchten CLI-Kontext die passende Composer-Auflösung oder die Klasse war schon geladen. Andere Schutzwege wie Namespace-Prüfungen werden separat bewertet.

### Beim lokalen Empfänger eingegangene Anfragen

| Testentscheidung | IA-Pfad | Matomo-Pfad | Funktionale Kontrolle | Freier globaler Matomo-Aufruf |
|---|---:|---:|---:|---:|
| Ablehnung | 0/5 | 0/5 | 5/5 | 1/1 |
| Nur Independent Analytics | 5/5 | 0/5 | 5/5 | nicht geprüft |
| Widerruf | 0/5 | 0/5 | 5/5 | 1/1 |

45 von 45 Erwartungen an die fünf eingebundenen Transporte erfüllt. Beide zusätzlichen freien Aufrufe blieben ungesperrt. Getestet wurden WPForms Lite (Unirest und Stripe), MailPoet (Mixpanel), WP-Optimize (Closure Compiler) und Mollie. Für den Compiler wurde der bereits vorhandene feste Lader im Test explizit aufgerufen. Die Prüfungen verwendeten synthetische URLs, keine Zahlung, keine Anmeldung und keinen externen Trackingempfänger.

Die öffentliche Einwilligungsschnittstelle speicherte die Entscheidungen. Pro Entscheidung lud ein eigener PHP-CLI-Prozess auf dem Hosting die installierte WordPress-Website mit dem zugehörigen Testbeleg. Nach Prüfung des Belegs wurde die Home-URL ausschließlich im Testprozess auf den lokalen Empfänger abgebildet. Die Ergebnismessung zählte eingegangene HTTP-Anfragen. Sie erfasst keine fremden Hintergrundprozesse oder alle Webserver-Anfragen. Wiederholung auf einem eigenen geeigneten Testshop über `KVC_WP_ROOT=/pfad/zu/wordpress KVC_HOST=shop.example bash tests/dynamic-transports.sh` erzeugt drei Einwilligungsbelege.

## Weitere Prüfungen

- Öffentlicher Browserlauf mit Version 1.15.0. Vor Auswahl, bei Ablehnung und nach Widerruf blieb das IA-Skript gesperrt. Die geschützte Klickaktion antwortete mit HTTP 403. Bei gezielter Freigabe und nach Seitenwechsel erreichte eine leere Testanfrage die Eingabeprüfung mit HTTP 422. Die direkte Klickdatei blieb durch die vorhandene Serversperre bei HTTP 403.
- Startseite, Shop, Konto, Warenkorb, Kontakt, Newsletter und Instagram-Seite antworteten mit HTTP 200.
- Lokale PHP-Tests einschließlich Alias, globaler Schreibweise, benannter Argumente, geänderter Datei und später Zieländerung vor Multi-Versand bestanden. Chromium, Firefox und WebKit jeweils 31 von 31 lokalen Prüfungen bestanden.

Für nicht erfasste Messungen ist eine Prüfung direkt vor dem Versand in der jeweiligen Integration erforderlich. Bei unbekannten Diensten, Weiterleitungen, eigenen Klassenladern und bereits geladenen Dateien besteht keine generelle Sperrgarantie.
