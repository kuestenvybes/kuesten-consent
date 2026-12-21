# Küsten Consent 1.0.0

Erstes stabiles Release für WordPress ab 6.7 und PHP ab 8.1.

- 76 Dienstprofile für automatische Erkennung und Vorabblockierung, darunter LinkedIn Insight Tag, Pinterest, Spotify, Calendly und Intercom.
- 2.301 lokale Referenzeinträge aus der Open Cookie Database. Die Suche findet Plattformen, Cookie-Namen und Domains.
- Unbekannte Hosts erhalten eine Prüfpriorität mit Begründung. Browseraktivität, Serveraufrufe und Quelltexthinweise bleiben getrennt.
- **Katalog & Laufzeiten** zeigt HTTP-Vorgaben, blockierte Versuche, JavaScript-Schreibvorgänge und verfügbare Browser-Restlaufzeiten. Cookie-Werte werden im Messbericht ausgelassen.

## Installation und Update

Die Datei **kuesten-consent-1.0.0.zip** unter „Plugins → Plugin hinzufügen → Plugin hochladen“ installieren. Bestehende Installation vorher sichern. Nach dem Update Seiten- und CDN-Caches leeren und den Healthcheck öffnen. Die Versionsänderung löst eine neue Einwilligungsabfrage aus.

Vor der Freigabe Anbieter, Empfänger, Zweck und Speicherdauer prüfen. 55 neue Profile haben bewusst keine pauschale Dauer. Sie bleiben bis zur Ergänzung gesperrt. Unbekannte Hosts werden weder automatisch freigegeben noch pauschal blockiert. Messungen decken nur beobachtbare Vorgänge ab. Externe Frames und abweichende Integrationen können Lücken hinterlassen.

[Einrichtung und Grenzen](https://github.com/kuestenvybes/kuesten-consent/blob/v1.0.0/SETUP.md)
