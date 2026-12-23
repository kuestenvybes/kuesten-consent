# Update aus den Systeminfos

## Installationstest

Eine isolierte WordPress-Kopie mit eigener SQLite-Datenbank und eigenem Plugin-Verzeichnis enthielt den neuen Updater mit der simulierten Ausgangsversion 1.19.99. Die Testantwort lieferte das unveränderte ZIP der Version 1.20.0. Das Formular mit der von WordPress erzeugten Nonce rief die Update-Aktion auf. Der WordPress-Updater ersetzte die Dateien. Nach einem Neustart von WP-CLI war das Plugin mit Version 1.20.0 aktiv und der Wartungsmodus beendet.

Die Prüfung der WordPress.org-Dienste meldete im isolierten Test erwartungsgemäß Verbindungswarnungen wegen der externen HTTP-Sperre. Die GitHub-Antwort und der Download wurden für diesen Durchlauf lokal bereitgestellt.

## Kontrollfälle

- Ohne Update-Rechte, bei fehlender Prüfsumme, fremden Paketadressen oder veralteten Release-Daten wird keine direkte Installation angeboten.
- Abweichende Prüfsummen und zwischenzeitlich geänderte Releases verhindern den Austausch.
- Der Systembereich enthält allgemeine Installationsdaten und keine Angaben zu Shop-Erweiterungen.
- Das Update wird nur auf Anforderung durchgeführt. Die tägliche Versionsprüfung bleibt unabhängig davon aktiv.

Die bestehende Version 1.19.0 hat noch keinen eigenen Installationsbutton. Das erste Update auf 1.20.0 erfolgt wie bisher über ein ZIP.
