# Automatische Laufzeitanalyse

Die beiden Zusatzkomponenten lassen sich unabhängig voneinander betreiben. Der Healthcheck zeigt ihren Zustand unter **Einstellungen → Küsten Consent**. Das WordPress-ZIP enthält das Plugin. Für die beiden zusätzlichen Prozesse den Quellcode aus diesem Repository verwenden.

## Frame-Scanner

Der Scanner benötigt Node.js ab 22 und Chrome oder Chromium mit aktivierter Sandbox. Er kann auf einem eigenen Rechner laufen, auch wenn das Webhosting keinen Browser unterstützt. Verwende einen eigenen unprivilegierten Systembenutzer und eine isolierte Umgebung mit Zugriff auf öffentliche Websites. Der Browser führt die eingebetteten Inhalte wirklich aus.

1. Je Website einen eigenen zufälligen Schlüssel erzeugen, etwa mit dem folgenden Befehl.

   ~~~sh
   openssl rand -hex 32
   ~~~

2. Den Schlüssel als geschützte Umgebungsvariable KVC_FRAME_TOKEN für WordPress und den Scanner setzen. In wp-config.php vor dem Laden von WordPress einfügen.

   ~~~php
   define('KVC_FRAME_TOKEN', getenv('KVC_FRAME_TOKEN') ?: '');
   ~~~

   Alternativ kann das Hosting den Wert direkt in der privaten wp-config.php hinterlegen. Den Schlüssel aus Versionsverwaltung und öffentlich erreichbaren Verzeichnissen heraushalten. Die Schnittstelle prüft ihn bei jedem Aufruf und gestattet ausschließlich den Abruf der öffentlichen Scanliste und das Schreiben von Frame-Berichten.

3. Im Repository die Abhängigkeit installieren und die URL des WordPress-AJAX-Endpunkts eintragen. Das folgende Beispiel setzt voraus, dass der Schlüssel bereits in der Umgebung des Prozesses bereitsteht.

   ~~~sh
   cd scanner
   npm ci --omit=dev --ignore-scripts
   export KVC_ENDPOINT=https://example.org/wp-admin/admin-ajax.php
   node scan.mjs --watch
   ~~~

   Für Chromium an einem abweichenden Ort zusätzlich die Variable KVC_CHROME auf den absoluten Browserpfad setzen. HTTPS ist außerhalb von Loopback erforderlich. Scanner und Zielseiten müssen denselben Website-Ursprung für Endpunkt und öffentliche Seiten verwenden. Bei einer Installation im Unterordner die Endpunkt-URL entsprechend ergänzen.

4. Der Modus --watch startet sofort und wartet nach jedem Lauf 24 Stunden. Für dauerhaften Betrieb als überwachten Dienst einrichten. Alternativ führt ein externer Zeitplan einmal täglich den Befehl node scan.mjs ohne --watch aus. Bei einem Fehler bleibt der letzte erfolgreiche Bericht mit Zeitstempel im Healthcheck sichtbar.

Der Browser besucht die Startseite und die letzten 99 öffentlichen, ungeschützten Inhalte in jeweils einem frischen Kontext. Er scrollt bis zu 20 Frames je Seite ins Sichtfeld und erfasst auch verschachtelte Dokumente. Er erteilt keine Einwilligung und führt keine Klicks aus. Gesperrte Frames, verspätete Anfragen, WebSockets oder Inhalte hinter einer Anmeldung können daher fehlen. Service Worker sind für den Test gesperrt. Für einen Test bereits freigegebener Medien eine separate Testinstallation mit gezielt bereitgestellten Testinhalten verwenden.

Der Worker meldet bis zu 100 eindeutige Paare aus Frame-Host und Zielhost sowie Seiten- und Fehlerzahlen. Eine Anfrage belegt einen Verbindungsversuch. Die Anzeige sagt nichts über gesetzte Cookies oder die Zulässigkeit der Verarbeitung aus. Auch Subdomains können personenbezogene Angaben enthalten. Der Healthcheck zeigt die Paare des letzten Laufs, während das Inventar Zielhosts bis zum Leeren des Erkennungsprotokolls sammelt.

## Nativer cURL-Beobachter

Die PHP-Erweiterung kvc_curl benötigt PHP ab 8.2, die cURL-Erweiterung, zum Ziel-PHP passende Entwicklungsheader, phpize, php-config, Autoconf, Make und einen C-Compiler. Alle Werkzeuge müssen zur PHP-Version und Architektur des Webservers passen. Auf Hosting ohne eigene PHP-Erweiterungen bleibt der automatische Quellcode-Scan verfügbar.

Im Repository bauen und zunächst nur für einen CLI-Aufruf laden.

~~~sh
mkdir -p native/build
cp native/config.m4 native/kvc_curl.c native/build/
cd native/build
phpize
./configure --enable-kvc-curl
make
php -d extension="$PWD/modules/kvc_curl.so" --ri kvc_curl
~~~

Nach erfolgreicher Prüfung die Datei modules/kvc_curl.so in das PHP-Erweiterungsverzeichnis der Zielinstallation übernehmen und dort in der PHP-Konfiguration aktivieren.

~~~ini
extension=kvc_curl.so
~~~

PHP-Prozesse neu laden und im Healthcheck nach **Nativer KVC-Beobachter aktiv** suchen. Nach einem Wechsel der PHP-ABI neu bauen. Der Beobachter wird erst für den aktuellen Request durch das aktive Plugin eingeschaltet. Er beobachtet curl_exec und abgeschlossene cURL-Multi-Handles, deren Ergebnis die Anwendung mit curl_multi_info_read abholt. Gespeichert werden Zielhost und gegebenenfalls Dienstzuordnung. Fehlerhafte Versuche können ebenfalls erscheinen. Früh gestartete Aufrufe, Zwischenziele von Redirects und andere Prozesse können fehlen. Die Beobachtung greift nach dem Aufruf. Zur Vorabblockierung muss die aufrufende Integration die Einwilligung vor dem Versand prüfen.

Wenn beide PHP-Erweiterungen verfügbar sind, verwendet das Plugin bevorzugt kvc_curl. Die alternative OpenTelemetry-Integration bleibt verfügbar.

## Rückbau

Den Browserdienst oder Zeitplan stoppen und den Schlüssel aus beiden Umgebungen entfernen. Bei Bedarf die PHP-Erweiterung deaktivieren und PHP-Prozesse neu laden. Die WordPress-Deinstallation mit eingeschalteter Datenlöschung entfernt auch gespeicherte Frame-Berichte und cURL-Zuordnungen. Separat installierte Systemkomponenten werden vom Hosting verwaltet.
