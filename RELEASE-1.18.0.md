## Automatische Startregeln für PHP-Skripte und HTTP-Cronjobs

Die cURL-Schutzautomatik verwaltet die PHP-Startregeln in kvc-scripts und kvc-cron direkt unter dem WordPress-Stamm. Der tägliche WordPress-Lauf stellt fehlende Regeln wieder her. Der Healthcheck zeigt den Dateistatus, passende Aufrufadressen und separate CLI-Befehle. Vorhandene Skriptordner scripts, cron und cronjobs lassen sich gezielt auswählen.

**Einrichtung** – Das Plugin-ZIP installieren und im Healthcheck die cURL-Schutzautomatik aktivieren. Eigene Skripte und deren Zugriffsrechte separat verwalten. Fremde Konfigurationen bleiben erhalten. Vor dem Löschen des Plugins die Automatik für Startregeln ausschalten und die PHP-Cachefrist abwarten.

**Prüfung** – 32 erwartete Ergebnisse bei HTTPS-Aufrufen in beiden verwalteten Ordnern im Shared Webhosting. Die automatische Wiederherstellung einer fehlenden Regel wurde geprüft. Kein bestehender Zeitplan wurde geändert. Der Test umfasst den HTTPS-Aufruf und keinen zeitgesteuerten Start durch den Webhoster.
