# Küsten Consent 1.10.0

## Automatische Zuordnung und cURL-Schutz

Die reguläre Analyse bewertet aktive Plugins. Unter **Einstellungen → Küsten Consent → Healthcheck → cURL im Webhosting** die Option **Schutz nach jeder Analyse automatisch auswählen und aktivieren** einmal einschalten und speichern. Die Anwendung ist standardmäßig aus. Vorhandene manuelle Zuordnungen bleiben erhalten.

- Der automatische Startschutz ist auf die geprüften PHP-Dateistände von GA Google Analytics 20261112 und Hotjar 1.0.16 beschränkt. Weitere Versionen, widersprüchliche Hinweise und deklarierte Abhängigkeiten erfordern eine Prüfung.
- In gemischten Plugins werden geeignete unqualifizierte cURL-Aufrufe nach dem Ziel geprüft. Die Automatik verändert keine Weiterleitungsoptionen. Globale, importierte, frühe und parallele Aufrufe können diese Einzelprüfung umgehen.
- Der Healthcheck zeigt die Entscheidung, den Grund und offene Prüfungen. „Normal laden“ nimmt ein Plugin von der Automatik aus. Manuell aktivierte, globale Schutzmodi gelten weiterhin.

Die lokalen Regressionstests mit Chrome, WordPress und einem HTTP-Empfänger wurden bestanden. Die drei Originalpakete wurden statisch klassifiziert. Der Laufzeittest verwendete separate Testplugins. Es gab keinen Einsatz auf einer produktiven Website.

**Update** – kuesten-consent-1.10.0.zip über die Pluginverwaltung hochladen und Caches leeren. Die neue Version sowie geänderte Startschutz-Zuordnungen führen zu einer neuen Abfrage.

[Einrichtung und Grenzen](https://github.com/kuestenvybes/kuesten-consent/blob/v1.10.0/SETUP.md#automatische-schutzwahl) · [Prüfbericht und Entwicklungsstand](https://github.com/kuestenvybes/kuesten-consent/blob/v1.10.0/PRUEFBERICHT-1.10.0.md)
