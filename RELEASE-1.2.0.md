# Küsten Consent 1.2.0

Unter **Einstellungen → Küsten Consent → Katalog & Laufzeiten** gibt es jetzt einen Messstatus für die 14 Profile mit Vergleichswerten. Für die neuen Prüfungen genügen WordPress, WP-Cron und für das Auslesen ein Browser mit Cookie Store API über HTTPS. Kein zusätzlicher Serverprozess, externer Analysedienst oder offener Backend-Tab erforderlich.

- Nach der Einwilligung prüft das Plugin passende, zugängliche Cookies direkt nach einem Schreibvorgang. So können auch vom Browser verkürzte Laufzeiten sichtbar werden.
- Die Inhaltsanalyse prüft automatisch ausgewählte öffentliche Skripte und Einbettungen der Anbieter. Die Anbieter sehen die Server-IP. WordPress sendet dabei keine Besuchercookies. Passende Set-Cookie-Header erscheinen als HTTP-Vorgabe im Dialog.
- Der Messstatus unterscheidet Serverantworten, Schreibversuche, Browserwerte und fehlende Messungen. Eigene Angaben bleiben vorrangig.

Fremde Frames, HttpOnly und nicht ausgeführte Integrationen können Messungen verhindern. Browserberichte ändern keine öffentlichen Angaben. Wo eine belastbare HTTP-Vorgabe fehlt, bleibt der Vergleichswert gekennzeichnet. Die Analyse garantiert keine vollständige Messung aller 14 Dienste.

Zum Aktualisieren **kuesten-consent-1.2.0.zip** über die WordPress-Pluginverwaltung hochladen und Seitencaches leeren. Der Versionswechsel und geänderte öffentliche Laufzeiten lösen eine neue Einwilligungsabfrage aus.

[Messverfahren, Datenflüsse und Grenzen](https://github.com/kuestenvybes/kuesten-consent/blob/v1.2.0/SETUP.md#messstatus-der-14-vergleichsprofile)
