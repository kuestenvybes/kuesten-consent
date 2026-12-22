## Einwilligungsprüfung für Klicks und direkte cURL-Aufrufe

- Independent Analytics nutzt im gefilterten Frontend die geschützte WordPress-AJAX-Aktion kvc_iawp_click. Der Healthcheck prüft den direkten Dateizugriff separat.
- Die Schutzautomatik prüft dynamisch übergebene Messziele in geeigneten Namespaces früher und berücksichtigt Mixpanel-Messpfade.
- Isolierte globale Messfunktionen mit festem Ziel können an unterstützten WordPress-Aktionen gezielt ausgelassen werden.

**Installation** über die angehängte Datei `kuesten-consent-1.13.0.zip`. HTML-Caches leeren, die automatische Schutzwahl im Healthcheck prüfen und die ursprüngliche Klickdatei im Webserver sperren. Bestehende Sperren beibehalten.

**Prüfumfang** im Shared Webhosting mit der kostenlosen Ausgabe von Independent Analytics, dem installierten Blocksy-Transport und einem lokalen Testempfänger. Die Pro-Klickspeicherung und beliebige globale cURL-Aufrufe sind nicht abgedeckt.

[Prüfbericht](https://github.com/kuestenvybes/kuesten-consent/blob/v1.13.0/PRUEFBERICHT-1.13.0.md) · [Einrichtung und Grenzen](https://github.com/kuestenvybes/kuesten-consent/blob/v1.13.0/SETUP.md#klickmessung-und-direkte-aufrufe)
