# Küsten Consent 1.11.0 · Prüfbericht

## Ergebnis für WooCommerce

Im Shared Webhosting liefen die Tests in einer neu angelegten, abgeschotteten WordPress-Installation. Der Shop verwendete WordPress 7.2, Storefront, SQLite Database Integration 3.2.1, WooCommerce 11.4.1, Germanized 4.2.2 und Mollie Payments for WooCommerce 8.2.2. Die Tests liefen über einen lokalen PHP-Webserver auf dem Hostingkonto. Alle Bestellungen und Kunden waren synthetisch. Externe WordPress-HTTP-Aufrufe und der Mailversand waren gesperrt oder abgefangen.

| Prüfung | Beobachtung |
|---|---|
| WP-Optimize 4.7.2 und WP Super Cache 3.1.7 | Jeweils separat mit aktiviertem Seitencache und installiertem Autoptimize 3.1.18 geprüft. Startseite und Warenkorb lieferten no-store, HTML und Content Security Policy entsprechend der Auswahl. |
| WooCommerce Store API | Nach Ablehnung Artikel hinzugefügt, Analytics freigegeben und widerrufen. Sitzung und Artikel blieben erhalten. |
| Testbestellung per Überweisung | Checkout erfolgreich, Bestellung im Status on-hold, Bestätigungsseite erreichbar, Warenkorb anschließend leer. |
| Anmeldung | Testkunde konnte nach Ablehnung sein Konto aufrufen. Analytics blieb gesperrt. |
| Webhooks | Signierten ausgehenden WooCommerce-Aufruf vor dem Versand aufgefangen. Mollies lokale Testfunktion bestätigte den authentifizierten Webhook. Ohne Authentifizierung kam HTTP 401. Rückkehrfunktion registriert. |
| Mail und Cron | Mailaufrufe lokal aufgefangen. Täglicher Scan geplant und einmal per WP-CLI ausgelöst. |

**Grenzen der Shopprüfung.** Es gab keine Zahlung über Mollie, keine Rückleitung durch einen externen Zahlungsanbieter und keine Zustellung über einen öffentlichen Webhook oder Mailserver. Für die Zahlungsabnahme fehlen eine freigegebene HTTPS-Testinstanz mit Mollie-Testzugang und ein externer Rückruf. Öffentliches Apache-Caching, MariaDB, automatisch ausgelöste Cron-Läufe und die individuelle Shopkonfiguration bleiben separat zu prüfen. Für WP Rocket und LiteSpeed liegen keine Integrationstests vor.

## Startschutz und direkte Übertragungen

Im Shared Webhosting wurden die Originalplugins GA Google Analytics 20261108, Hotjar 1.0.15 und Fathom Analytics 3.3.1 aktiviert. Ein separates Testmodul prüfte die tatsächlich eingebundenen PHP-Dateien auf der Startseite. Unter PHP 8.3 und 8.4 blieb die Liste bei Ablehnung leer. Bei gezielter Freigabe erschien nur GA Google Analytics. Nach Widerruf blieb die Liste wieder leer. Das prüft den Pluginstart ohne Anbieterzugänge. Weitere hinterlegte Versionen sind anhand ihres PHP-Dateistands zugeordnet. Plausible 2.6.5 erhielt keine automatische Startsperre.

Lokal blieb bei einer simulierten Änderung des PHP-Fingerabdrucks der bisherige Startschutz mit Prüfhinweis erhalten. Ausschlüsse für Shopkomponenten, Abhängigkeiten und geteilte Namespaces wurden in Regeltests geprüft. Beim Testplugin mit Startschutz trafen ohne Freigabe null, mit Freigabe drei und nach Widerruf null Anfragen ein. Bei der gemischten Komponente erreichten die normalen Kontrollaufrufe den Empfänger. Die Matomo-Aufrufe wurden auch vor dem Einreihen in den parallelen Transfer abgewiesen.

Der selektive Schutz erfasst passende unqualifizierte Aufrufe in unterstützten Namespaces. Globale, importierte oder früh gebundene Aufrufe in gemischten Plugins erfordern weiterhin eine Prüfung an der Quelle. Die Automatik prüft das ursprüngliche Ziel. Nachgelagerte Weiterleitungen und serverseitige Proxys können weitere Ziele aufrufen.

## Browser und Leistung

Lokal liefen WordPress 7.1.5 und PHP 8.3. Chrome, Firefox und WebKit bestanden je sieben Szenarien in tests/enforcement.mjs. Vor Auswahl, bei Ablehnung, nach erneutem Laden, nach Widerruf und nach erneutem Aufruf gab es jeweils null abgefangene externe Anfragen. Die YouTube-Auswahl ergab zwei und die vollständige Freigabe je nach Browser 17 bis 21 Anfragen. Die Testumgebung fing sie vor Versand ab.

Safari auf macOS wurde separat mit den Frontend-Skripten, simuliertem Einwilligungsserver und lokalem Empfänger geprüft. Die vier Phasen vor Auswahl, Ablehnung, Zustimmung und Widerruf ergaben 0, 0, 1 und 0 Treffer. Dieser Test umfasst keinen vollständigen Safari-Checkout.

Sechs gleichzeitige lokale Browserprofile erhielten 48 korrekt zugeordnete Antworten. Der Median betrug 744 ms, das 95. Perzentil 1487 ms. Der isolierte HTML-Filter benötigte für 10.000 synthetische Bild-Tags lokal vor der Optimierung 440,5 ms und danach 226 ms. Im Shared Webhosting wurden für 200, 2.000 und 10.000 Tags 5,7 ms, 72,6 ms und 387,9 ms gemessen. Jeweils Median aus drei Durchläufen von tests/load.php. Die Messwerte beschreiben die Testumgebung.

## Vor dem Einsatz

Alle Seiten- und CDN-Caches leeren. Im Healthcheck die automatische Schutzwahl aktivieren und offene Zuordnungen prüfen. Auf einer HTTPS-Testkopie alle verwendeten Zahlungsarten einschließlich Rückkehr und Webhook mit Testzugängen prüfen. Ein CDN kann schon vor dem Start von WordPress antworten. Ausgesetzte Seitenoptimierung kann die Serverlast erhöhen.
