## Küsten Consent 1.11.0

- Bereits geschützte Tracking-Plugins behalten bei geändertem PHP-Dateistand unter demselben Katalogpfad ihren Startschutz bis zur Prüfung. Die Automatik berücksichtigt Shop-Ausnahmen und deklarierte Abhängigkeiten.
- Sieben PHP-Dateistände für GA Google Analytics, Hotjar und Fathom Analytics sind hinterlegt.
- Geeignete parallele cURL-Aufrufe werden vor dem Einreihen geprüft. Neue Messpfade umfassen PostHog, Plausible, Pinterest und LinkedIn.
- Verbesserte Cache-Steuerung und schnellere Hostprüfung im HTML-Filter.

**Installation** über die Datei `kuesten-consent-1.11.0.zip`. Bestehende HTML-Caches leeren und automatische Schutzwahl im Healthcheck prüfen. Die Einschränkung von Seitencache und Autoptimize kann die Serverlast erhöhen.

**Geprüft** im Shared Webhosting mit isoliertem WooCommerce-Shop, Überweisung, Kundenkonto und lokalen Webhook-Tests. Eine externe Mollie-Zahlung einschließlich Rückleitung steht aus. Globale cURL-Aufrufe gemischter Plugins sind weiterhin nur an der Quelle zuverlässig kontrollierbar.

[Prüfbericht und Grenzen](https://github.com/kuestenvybes/kuesten-consent/blob/v1.11.0/PRUEFBERICHT-1.11.0.md) · [Einrichtung](https://github.com/kuestenvybes/kuesten-consent/blob/v1.11.0/SETUP.md)
