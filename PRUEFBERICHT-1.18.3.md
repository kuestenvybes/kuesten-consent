# Gravatar auf öffentlichen und privaten Seiten

## Gasttest mit der installierten Version 1.18.1

Bei Zustimmung enthielt keine der 35 geprüften Seiten- und Produktadressen eine Gravatar-Bildadresse. Neun Adressen wurden im Browser mit JavaScript getestet, die übrigen über den HTML-Abruf derselben Sitzung. Für vier Adressen erfolgte zusätzlich ein Browsertest nach Ablehnung.

Im öffentlichen Autorenarchiv wurde ein 60 Pixel breites Profilbild nachgewiesen. Chrome fing externe Anfragen vor dem Versand ab. Geprüft wurde der Ladeversuch, nicht die Auslieferung des Bildes oder das Setzen eines Cookies.

| Entscheidung | Profilbild | Ladeversuch an secure.gravatar.com |
| --- | --- | --- |
| Ablehnung | gesperrt | nein |
| Zustimmung | freigegeben | ja |
| Widerruf | gesperrt | nein |

## Prüfung der Version 1.18.3

Die neue PHP-Zuordnung lief separat im Arbeitsspeicher mit der WordPress-Autorenabfrage und dem Avatar-Markup der geprüften Installation. Sie erkannte die Fundstelle und sperrte das Bild ohne Freigabe. Die Testdaten wurden nicht in das produktive Inventar geschrieben.

Alle 22 PHP-Testdateien liefen auf einer isolierten WordPress-Installation erfolgreich durch. Der Regressionstest `tests/gravatar.php` deckt Gastaufrufe, Autorenarchive, angemeldete Sitzungen, Vorschau, Ressourcenhinweise, Sperre und die Auswahl auf der aktuellen Seite ab.
