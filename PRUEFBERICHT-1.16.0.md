# Küsten Consent 1.16.0 – Wirksamkeitsprüfung

## Befund im Shared Webhosting

Direkte globale cURL-Aufrufe wurden in einer kontrolliert geladenen Plugin-Hauptdatei und einer verschachtelten Hilfsdatei vor dem Versand geprüft. Beide installierten Blocksy-Hilfsdateien wurden ebenfalls mit Prüfung geladen. Die vier zusätzlichen Gegenproben aus einem selbst gestarteten Skript außerhalb des erfassten Ladewegs kamen trotz Ablehnung oder Widerruf an. Eine allgemeine PHP-Sperre besteht damit weiterhin nicht.

### Tatsächlich empfangene Testanfragen

| Entscheidung | IA-Pfad | Matomo-Pfad | Funktionale Kontrolle | Separates Skript mit Matomo-Pfad |
|---|---:|---:|---:|---:|
| Ablehnung | 0/9 | 0/10 | 10/10 | 2/2 |
| Nur Independent Analytics | 9/9 | 0/10 | 10/10 | nicht geprüft |
| Widerruf | 0/9 | 0/10 | 10/10 | 2/2 |

Die 87 Prüfungen der eingebundenen Aufrufstellen setzen sich aus folgenden Versuchen zusammen.

- 24 Versuche mit einer temporären WordPress-Testdatei im isolierten CLI-Prozess. Ein globaler Aufruf direkt während des Plugin-Starts verwendete dasselbe Handle zuerst für eine funktionale Adresse und anschließend für einen Matomo-Pfad. Zwei weitere freie Funktionen testeten jeweils beide Messpfade und eine funktionale Adresse. Geprüft wurden auch die einmalige Ausführung, der globale Gültigkeitsbereich und der ursprüngliche Dateipfad. Das Testplugin wurde nicht dauerhaft aktiviert.
- 18 Versuche mit der freien XML-Ladefunktion und der cURL-Anfrageklasse des installierten Blocksy Companion Pro. Nur für diese Testprozesse war allow_url_fopen ausgeschaltet, damit die freie Funktion den cURL-Zweig auswählte. Der alternative Versand über PHP-Streams ist von diesem Nachweis ausgenommen.
- 45 Versuche mit Mollie, WPForms Lite (Unirest und Stripe), MailPoet (Mixpanel) und WP-Optimize (Closure Compiler). Der Compiler wurde ausdrücklich über den geprüften Lader geladen.

Die öffentliche Einwilligungsschnittstelle speicherte die Entscheidungen. Die PHP-CLI-Prozesse auf dem Hosting luden WordPress mit dem jeweiligen Testbeleg. Für die IA-Pfade wurde die Home-URL nach der Belegprüfung nur im Testprozess auf den lokalen Empfänger abgebildet. Der Empfänger zählte die HTTP-Aufrufe. Die Ziele waren synthetisch. Es gab keine Zahlung und keinen Testversand an einen externen Tracker. Der Versuch belegt keine tatsächliche Nutzung von Matomo oder anderen Anbietern durch die Website.

## Weitere Prüfungen

Alle 55 Paketdateien wurden per SHA-256 abgeglichen. Die Reihenfolge aktiver Plugins blieb erhalten. Startseite, Shop, Konto, Warenkorb, Kontakt, Newsletter und Instagram-Seite antworteten mit HTTP 200.

Im öffentlichen Browserlauf blieb das IA-Skript vor Auswahl, bei Ablehnung und nach Widerruf gesperrt. Die geschützte Klickaktion antwortete mit HTTP 403. Bei gezielter Freigabe und nach Seitenwechsel erreichte eine leere Testanfrage die Eingabeprüfung mit HTTP 422. Die direkte Klickdatei blieb durch die vorhandene Serversperre bei HTTP 403.

Lokale PHP-Tests und jeweils 31 Prüfungen in Chromium, Firefox und WebKit bestanden. Für die Wiederholung auf einem geeigneten eigenen Testshop dienen `tests/entry-transports.sh` und `tests/dynamic-transports.sh` mit KVC_WP_ROOT und KVC_HOST. Der zweite Test wählt mit KVC_BLOCKSY_TEST=1 die beiden Blocksy-Dateien. Jeder Lauf erzeugt drei Einwilligungsbelege.

## Verbleibende Grenzen

Die Erkennung setzt den regulären WordPress-Ladeablauf und ein zuvor geladenes Küsten Consent voraus. Früher geladene Dateien, dynamische Pfade und Funktionsnamen, unbekannte Empfänger, alternative Versandwege und Weiterleitungen können außerhalb der Prüfung bleiben. Die Kontrollmessung aus dem eigenständigen Skript zeigt diese Grenze auch nach Einbindung von WordPress. Solche Messungen müssen im jeweiligen Sender an die Freigabe gebunden oder dort deaktiviert werden.
