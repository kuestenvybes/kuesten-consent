# Küsten Consent 1.6.0

**Gemeinsame Domain-Cookies im Besucherbrowser** sind jetzt unter Healthcheck und Katalog & Laufzeiten sichtbar. Bei unterschiedlichen Subdomains funktioniert das ohne Melde-Skript im Frame, wenn der Browser das Cookie bereits für die Hauptseite zugänglich macht.

Nach Einwilligung prüft das Plugin die passenden Namen beim Laden direkter Frames und bei Cookie-Änderungsereignissen. Dies gilt auch für nachgeladene Frames. WordPress speichert die gemeldete Restlaufzeit getrennt von Mitteilungen des Frame-Betreibers. Cookie-Werte werden im Messbericht ausgelassen. Die Angaben ändern keine Freigaben oder veröffentlichten Laufzeiten.

**Grenze:** Ein gemeinsamer Geltungsbereich beweist nicht, welche Seite das Cookie gesetzt hat. Isolierte Cookies unabhängiger Drittanbieter, HttpOnly-Cookies und Cookies, die nur für den fremden Host gelten, bleiben unzugänglich.

Die Datei **kuesten-consent-1.6.0.zip** in WordPress hochladen, die vorhandene Version ersetzen und den Seitencache leeren. Der Versionswechsel löst eine neue Einwilligungsabfrage aus.

[Messverfahren und Grenzen](https://github.com/kuestenvybes/kuesten-consent/blob/v1.6.0/SETUP.md#gemeinsame-domain-cookies)
