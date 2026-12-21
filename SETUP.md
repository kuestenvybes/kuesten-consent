# Automatische Laufzeitanalyse

## Shared Webhosting

1. Das [Plugin-ZIP](https://github.com/kuestenvybes/kuesten-consent/raw/main/dist/kuesten-consent-0.7.0.zip) über **Plugins → Plugin hinzufügen → Plugin hochladen** installieren, eine vorhandene Version ersetzen und den HTML-Cache leeren.
2. Unter **Einstellungen → Küsten Consent** die Analyse starten. Der Quellcode-Scan sucht nach cURL-Hinweisen. Während WordPress-Aufrufen erfasst das Plugin über die Standard-Hooks http_api_curl und requests-curl.after_request den cURL-Transportstart und die Antwort. PHP-cURL muss im verwendeten PHP verfügbar sein. Anfragen, die vor dem Transport blockiert werden, erscheinen im Kanal WordPress HTTP. Ein Start allein bestätigt keine erfolgreiche Übertragung.
3. Als Administrator die relevanten Seiten aufrufen. Das Plugin erfasst aus direkt zugänglichen Frames externe Ressourcen über die Performance-API. Es überträgt die Hostnamen an die eigene WordPress-Installation. Fremde isolierte Frames benötigen die lokale Erweiterung. Node.js, KVC_FRAME_TOKEN und zusätzliche PHP-Module sind für diesen Betriebsweg entbehrlich.

### Isolierte Frames mit dem lokalen Browser prüfen

Das [Browser-ZIP](https://github.com/kuestenvybes/kuesten-consent/raw/main/dist/kuesten-frame-0.7.0.zip) auf dem eigenen Rechner entpacken. In Chrome unter chrome://extensions den Entwicklermodus einschalten und über **Entpackte Erweiterung laden** den Ordner mit manifest.json auswählen. In Edge steht die Funktion unter edge://extensions bereit. Für die spätere Nutzung muss der Ordner erhalten bleiben.

Im WordPress-Healthcheck auf das Erweiterungssymbol in der Browserleiste klicken. Beim ersten Start die angeforderten Website-Rechte prüfen. Der Browser benötigt Zugriff auf die jeweiligen HTTP- und HTTPS-Ursprünge, um auch unbekannte Frame-Domains auswerten zu können. Die Erweiterung fordert diese Berechtigung erst beim Start an. Der Browser verwaltet und speichert erteilte Rechte. Sie lassen sich über die Erweiterungsverwaltung entziehen.

Der Healthcheck muss geöffnet bleiben. Der Scan besucht die Startseite und bis zu 99 öffentliche Inhalte im Hintergrund in der aktuellen Browsersitzung. Den Prüftab bis zum Abschluss im Hintergrund lassen. Eine separate Browserumgebung für Tests vermeidet Einflüsse anderer Sitzungen. Bereits erteilte Freigaben, der Login und Seiteninhalte können das Ergebnis beeinflussen. Die Erweiterung erteilt keine Einwilligung und klickt keine Seitenfunktionen an. Sie liest Ressourcen-Metadaten aus erreichbaren Unterframes und übermittelt maximal 100 unterschiedliche Hostpaare und Seitenzähler an das geöffnete WordPress-Backend. Die Übermittlung erfordert eine gültige Admin-Sitzung und einen WordPress-Nonce. Ein HAR-Export entfällt. Der Healthcheck lädt sich nach Abschluss neu.

Die Ressourcenliste ist eine Momentaufnahme. Gesperrte Frames, bereits entfernte Dokumente, sehr spät geladene Inhalte, vom Browser verborgene Anfragen und eingeschränkte Website-Rechte können zu Lücken führen. Der Scan besucht echte Seiten, einschließlich ihrer freigegebenen Dienste. Für eine Prüfung vor und nach Einwilligung den Scan mit der jeweiligen Testauswahl wiederholen.

### Direkte PHP-cURL-Aufrufe auf Webhosting

Plugins, die curl_exec außerhalb der WordPress-HTTP-API aufrufen, lösen keine WordPress-Transport-Hooks aus. Eigene Integrationen können den Aufruf durch den mitgelieferten Adapter ersetzen. Er erhält Rückgabewert und Verhalten des PHP-Aufrufs und beobachtet den letzten effektiven Host. Das Beispiel zeigt auch eine vorgelagerte Einwilligungsprüfung für einen optionalen Dienst.

~~~php
if (function_exists('Kueste\Consent\allowed') && \Kueste\Consent\allowed('matomo')) {
    $result = \Kueste\Consent\monitored_curl_exec($handle);
}
~~~

Bei Multi-Transfers ersetzt die Anwendung den Aufruf zum Abholen der Ergebnisse mit der folgenden Funktion.

~~~php
$info = \Kueste\Consent\monitored_curl_multi_info_read($multi, $queued);
~~~

Die Beobachtung erfolgt nach dem Aufruf. Bei unveränderten Fremdplugins mit direktem cURL liefert der automatische Quellcode-Scan Hinweise. Für eine globale Beobachtung solcher Aufrufe sind PHP-Erweiterungen erforderlich. Die nachfolgenden Abschnitte beschreiben zusätzliche Betriebsarten für Umgebungen mit entsprechenden Rechten.

## Optionaler Chromium-Worker für geplante Scans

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

## Optionaler nativer cURL-Beobachter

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

Die lokale Browser-Erweiterung in der Erweiterungsverwaltung entfernen. Bei Nutzung des Workers den Browserdienst oder Zeitplan stoppen und den Schlüssel aus beiden Umgebungen entfernen. Bei Bedarf die PHP-Erweiterung deaktivieren und PHP-Prozesse neu laden. Die WordPress-Deinstallation mit eingeschalteter Datenlöschung entfernt auch gespeicherte Frame-Berichte und cURL-Zuordnungen. Separat installierte Systemkomponenten werden vom Hosting verwaltet.
