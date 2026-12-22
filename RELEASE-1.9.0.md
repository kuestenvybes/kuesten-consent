# Küsten Consent 1.9.0

## Direkte cURL-Aufrufe fremder Plugins

Zwei optionale Verfahren für PHP-Webhosting ohne zusätzliche PHP-Erweiterung, externen Dienst oder Änderungen an fremden Plugin-Dateien.

- **Reines Tracking-Plugin** – Unter Healthcheck → cURL im Webhosting das Plugin dem passenden optionalen Dienst zuordnen. Küsten Consent legt seine mitgelieferte Startdatei im beschreibbaren MU-Verzeichnis einer WordPress-Einzelinstallation ab. Ohne gültige Freigabe lässt WordPress das gesamte zugeordnete Plugin beim regulären Start aus. Das betrifft auch Admin-, AJAX- und Cron-Aufrufe. Keine Shop-, Sicherheits-, Zahlungs- oder sonstigen Basisplugins zuordnen.
- **Gemischtes Plugin** – Nach der Analyse unter Healthcheck → Hintergrundanalyse die Einzelprüfung für erkannte Namespaces wählen. Erreichbare unqualifizierte curl_exec-Aufrufe werden ab init vor dem Versand gegen die Serverregeln geprüft. Die Prüfung deaktiviert automatische Weiterleitungen am Handle auch für zugelassene Ziele. Globale, importierte und parallele Aufrufe sind in diesem Modus nicht abgedeckt.

Beide Optionen sind bei der Erstinstallation aus. Eine allgemeine Kontrolle jedes PHP-Netzwerkaufrufs ist auf dieser Ebene nicht möglich.

## Wirksamkeitstest

Lokales WordPress mit PHP 8.3, Chrome und unabhängigem HTTP-Empfänger. Ein Testplugin sendete direkt beim Laden drei Anfragen über globales cURL, Namespace und cURL Multi. Ohne Entscheidung, nach Ablehnung, bei alleiniger YouTube-Zustimmung sowie nach Widerruf kamen jeweils null an. Mit Analytics-Freigabe erhielt der Empfänger alle drei. Beim gemischten Testplugin erreichte nur der Kontrollaufruf den Empfänger. Der Matomo-Aufruf wurde gestoppt.

Die bestehende Browser-Testmatrix und die PHP-Tests wurden erneut erfolgreich ausgeführt. Es fand kein Test auf einem produktiven Shared-Hosting-Konto statt.

Zum Update kuesten-consent-1.9.0.zip in WordPress hochladen, bisherige Version ersetzen und Caches leeren. Die neue Version sowie geänderte Startschutz-Zuordnungen erfordern eine neue Auswahl.

[Einrichtung, Test und Grenzen](https://github.com/kuestenvybes/kuesten-consent/blob/v1.9.0/SETUP.md#direkte-curl-aufrufe-sperren)
