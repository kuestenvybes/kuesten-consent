# Küsten Consent 1.12.0 · Prüfbericht

## Live-Prüfung im Shared Webhosting

Geprüft wurde eine WordPress-Installation mit WooCommerce 11.4.1, Mollie 8.2.2, WPForms Lite 2.0.6, Independent Analytics 2.18.0, WooCommerce Cart Abandonment Recovery 2.2.4, Instagram Gallery 5.0.17 und MailPoet 5.48.0. Alle 50 Dateien des ZIP wurden nach der Installation abgeglichen.

Im frischen Chrome-Profil wurden Startseite, Kontakt, Newsletter, Instagram, Kundenkonto, Shop, Produkt, Warenkorb und Checkout geprüft. Der Test fing externe Browseranfragen und ausgewählte Analyseaufrufe vor Versand ab. Ein abgefangener Versuch zählt als Ladeversuch. Er belegt keine Zustellung.

| Dienst | Nach Ablehnung | Gegenprobe |
|---|---|---|
| Independent Analytics | Skript als inaktiv markiert. Leerer POST an den REST-Messweg ergab HTTP 403 mit kvc_no_consent. | Nach Freigabe Skript wieder ausführbar. Das Anbieter-Skript überspringt automatisierte Browser. Keine reale Statistikbuchung geprüft. |
| WPForms Analytics | Analyseskript und Snapshot blieben aus. Direkte AJAX-Aktion ohne Formulardaten ergab 403. | Bei Einzelfreigabe Analyseskript und Snapshot-Versuch, Instagram und Independent Analytics blieben gesperrt. |
| Warenkorbwiederherstellung | Kein Tracking-Skript, Speicheraktion direkt mit 403 abgewiesen. Beim Offline-Test mit synthetischer E-Mail-Adresse kein CartFlows-Speicheraufruf. | Nach Freigabe Tracking-Skript geladen. Keine echte E-Mail übermittelt. |
| Instagram | Kein browserseitiger Feed- oder Medienabruf. Beide lokalen Feed-Routen im REST-Filter abgewiesen. Graph-API-Regel im WordPress-Prozess geprüft. | Nach Freigabe beider Dienste wurden Profil, Beitragsliste und Bildabrufe sichtbar. |
| WordPress Emojis | Kein externer Bildabruf | Nach Freigabe Ladeversuch bei s.w.org |
| MailPoet | Anmeldeformular verfügbar. In der Installation ist die Stufe Basic eingestellt. | Die Freigabe des optionalen Website-Trackings wurde lokal mit simuliertem Plugin-Hook geprüft. |
| WooCommerce | Produkt in den Warenkorb gelegt, Checkout und E-Mail-Feld erreichbar. Nur Einwilligungs-, Warenkorb- und Sitzungscookies im Testprofil. | Nach Widerruf blieben Warenkorb und Checkout erreichbar. Keine Bestellung oder Zahlung ausgeführt. |

Nach Widerruf blieben die geprüften Analysewege auf Instagram-, Kontakt- und Checkout-Seite gesperrt. Das Banner blieb beim Seitenwechsel geschlossen. Der Test hat anonyme WooCommerce-Test-Sitzungen angelegt. Eine vollständige Leerung aller Testwarenkörbe wurde nicht bestätigt.

## Automatische Analyse

Der Quellcode-Scan wurde auf dem Hosting per WP-CLI mit der regulären Stapelfunktion ausgeführt. 25 Komponenten wurden in 13 Durchläufen geprüft. Bei den fünf zuvor unvollständigen Komponenten meldete der zweite Durchgang keine übersprungenen Dateien mehr.

| Komponente | PHP-Dateien |
|---|---:|
| Independent Analytics | 2.873 |
| MailPoet | 4.281 |
| Germanized Pro | 2.538 |
| WooCommerce | 3.843 |
| WPForms Lite | 4.178 |

Diese Zählung beschreibt den statischen Scan. Sie beweist keine vollständige Laufzeitüberwachung. Der tägliche Cron-Zeitpunkt wurde für diesen Test nicht abgewartet.

## Lokale Regression

- Die PHP-Suite einschließlich REST, AJAX-Zuordnung, Cookie-Schutz, Scan-Wiederholung und Belegübernahme bestand.
- Chrome, Firefox und WebKit bestanden je sieben Szenarien und je 29 lokale Browserprüfungen. Direkte anonyme AJAX-Aufrufe ohne Freigabe wurden geprüft.
- Der lokale Test mit simulierten Plugin-Hooks bestätigte die Trennung von Formularfunktion, Statistik und MailPoet-Tracking vor Auswahl, bei Ablehnung, Zustimmung und Widerruf. Die echte Kontaktanfrage und Newsletter-Anmeldung wurden nicht abgesendet.
- Die sechs lokalen Zuordnungsprüfungen bestanden auf dem Hosting. Der Healthcheck unterscheidet Regeltests, registrierte Funktionen, beobachtete Dienste und Sperrmeldungen.

## Grenzen

Ein direkter Aufruf der eigenständigen Klick-PHP-Datei von Independent Analytics läuft außerhalb von WordPress. Der Browserfilter schützt die überwachte Website. Die REST-Sperre gilt für den WordPress-Messendpunkt. Fremde globale cURL-Aufrufe, Hintergrundjobs und andere Netzwerkclients können außerhalb der Kontrolle bleiben. Unbekannte lokale Messmuster erzeugen Prüfhinweise. Die Funktion blockiert keine beliebigen Geschäftsprozesse auf Verdacht. Die Prüfung umfasst keine rechtliche Freigabe.
