# Prüfung der Systeminfos

Die Tests unter `tests/system-info.php` prüfen den Versionsvergleich, die Veröffentlichungsdaten, den Zwischenspeicher und die manuelle Aktualisierung. Simulierte Antworten decken Vorabversionen, ungültige Daten, externe Downloadziele und Verbindungsfehler ab.

Die Versionsprüfung verwendet ausschließlich die öffentliche GitHub-API. Der Download verweist auf das zum Versions-Tag passende Plugin-Paket. Die Zusammenfassung enthält bis zu vier Textauszüge. Der Tab löst keine Installation aus.
