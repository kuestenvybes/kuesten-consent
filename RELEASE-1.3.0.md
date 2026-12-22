# Küsten Consent 1.3.0

**Healthcheck** und **Katalog & Laufzeiten** zeigen jetzt die Cookie-Vorgaben isolierter Frames. Die Analyse läuft über den bestehenden WP-Cron ohne offenen Backend-Tab, zusätzlichen Serverprozess oder Browser-Erweiterung.

- Öffentliche Einbettungen, ausgewählte Unterframes und gleichursprüngliche Skripte werden auf Set-Cookie-Header geprüft. Das erfasst auch HttpOnly-Angaben.
- Die lokale Skriptanalyse erkennt einfache Laufzeitangaben in document.cookie, cookieStore.set und Cookies.set. Sie führt keinen fremden Code aus.
- Eindeutige HTTP-Angaben ausgewählter Hauptframes ergänzen den Einwilligungsdialog. Eigene Laufzeitangaben bleiben erhalten.

Die Anbieter sehen die Server-IP und die öffentliche Ressource. Der Scan sendet keine Besucher-Cookies. Eine serverseitige Vorgabe kann von der Speicherung im Besucherbrowser abweichen. Eine fehlende Vorgabe ist kein Nachweis für Cookie-Freiheit.

Zum Update **kuesten-consent-1.3.0.zip** in WordPress hochladen, die vorhandene Version ersetzen und Seitencaches leeren. Die neue Version und Änderungen der veröffentlichten Laufzeiten lösen eine neue Abfrage aus.

[Messverfahren, Quellen und Grenzen](https://github.com/kuestenvybes/kuesten-consent/blob/v1.3.0/SETUP.md#laufzeiten-isolierter-frames)
