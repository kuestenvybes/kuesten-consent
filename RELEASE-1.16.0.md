## Freistehende cURL-Aufrufe beim WordPress-Start

Die Schutzautomatik prüft erkannte Messziele jetzt auch außerhalb von Klassen in später geladenen Plugin-Hauptdateien und passenden lokalen Hilfsdateien. Ein PHP-Lesefilter ergänzt die Prüfung im Arbeitsspeicher. Es ist keine zusätzliche Serverinstallation nötig.

Der Healthcheck zeigt, ob eine Datei mit Zielprüfung geladen oder lediglich ihr Ladeweg erfasst wurde. Die Prüfung hängt vom Ladeablauf in WordPress ab. Nach WordPress- oder Plugin-Updates den Ladestatus kontrollieren.

**Grenze** – Unabhängig geladener PHP-Code, dynamische Includes, Weiterleitungen und unbekannte Trackingziele können außerhalb der Prüfung bleiben. Die Gegenprobe aus einem separaten PHP-Skript erreichte den lokalen Empfänger trotz Ablehnung.

**Update** – Das angehängte Plugin-ZIP installieren, den Seiten-Cache leeren, die automatische Schutzwahl im Healthcheck prüfen und die Inhaltsanalyse für Hilfsdateien abschließen lassen. Küsten Consent muss vor den zu prüfenden Plugins geladen werden.
