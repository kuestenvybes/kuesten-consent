# Küsten Consent 1.5.0

**Fremde Frames im Server-Testclient** vergleicht die HTTP-Vorgabe mit der vom cURL-Testclient gespeicherten Restlaufzeit. Der Vergleich läuft während der bestehenden automatischen Frame-Analyse. Es sind keine Änderungen beim Anbieter und keine zusätzlichen Netzwerkabrufe erforderlich.

- Die Ergebnisse stehen unter **Healthcheck** und **Katalog & Laufzeiten** sowie im Analyseexport.
- Der Testclient unterscheidet Sitzung, Ablaufzeit, abweichende Laufzeiten gleichnamiger Cookies und fehlende Speicherung. Ist der Cookie-Speicher nicht auslesbar, erscheint das getrennt.
- Voraussetzung ist der WordPress-cURL-Transport mit Cookie-Unterstützung. Sonst bleibt die bisherige Headeranalyse aktiv. Der Test verwendet keine Besucher-Cookies und schreibt keine Cookie-Dateien.

Die Messung gilt ausschließlich für den Server-Testclient. Ohne Mitwirkung eines fremden Frames ist die tatsächlich im Besucherbrowser gespeicherte Laufzeit für die Hauptseite nicht zugänglich. Der Vergleich ändert keine Freigaben oder veröffentlichten Angaben.

Zum Update **kuesten-consent-1.5.0.zip** in WordPress hochladen, die vorhandene Version ersetzen und Seitencaches leeren. Die neue Version löst eine erneute Einwilligungsabfrage aus.

[Messverfahren und Grenzen](https://github.com/kuestenvybes/kuesten-consent/blob/v1.5.0/SETUP.md#fremde-frames-im-server-testclient)
