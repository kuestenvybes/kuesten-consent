# Küsten Consent 1.4.0

**Mitwirkende iFrames können im Besucherbrowser die Restlaufzeit eigener Cookies melden.** Die Hauptseite benötigt keine Browser-Erweiterung und keinen zusätzlichen Serverprozess. Ein fremder Dienst muss den Meldeweg unterstützen. Ein vollständig isolierter Frame ohne Zugriff auf seinen Speicher kann keine solchen Daten liefern.

- Nach der Einwilligung prüfen Hauptseite und Frame die Empfängeradresse, das Frame-Fenster und die freigegebenen Cookie-Namen. Der Frame liest zugängliche Ablaufzeiten beim Verbinden und bei gemeldeten Änderungen.
- **Healthcheck** und **Katalog & Laufzeiten** trennen diese Browserberichte von HTTP-Vorgaben und Quelltexthinweisen. Cookie-Werte werden nicht im Messbericht übertragen. Die Meldungen ändern weder die Freigabe noch die veröffentlichten Angaben.
- Auf einer eingebetteten WordPress-Seite mit Küsten Consent kann der Betreiber vertrauenswürdige Empfänger unter **Dienste & Einstellungen → Als eingebettete Website melden** festlegen. Der Versand ist standardmäßig aus. Für andere eigene Frames liegt ein eigenständiges Skript bei.

HttpOnly-Cookies und vollständig gesperrter Speicher bleiben unzugänglich. Für externe Anbieter ohne Zusammenarbeit bleibt die bisherige Serveranalyse verfügbar.

Das Plugin-ZIP **kuesten-consent-1.4.0.zip** in WordPress hochladen, die vorhandene Version ersetzen und Seitencaches leeren. Der Versionswechsel löst eine neue Einwilligungsabfrage aus.

[Einrichtung und Grenzen](https://github.com/kuestenvybes/kuesten-consent/blob/v1.4.0/SETUP.md#browsermessung-in-mitwirkenden-frames)
