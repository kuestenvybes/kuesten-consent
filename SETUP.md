# Automatische Laufzeitanalyse

## Shared Webhosting

1. Das [Plugin-ZIP](https://github.com/kuestenvybes/kuesten-consent/releases/download/v1.18.1/kuesten-consent-1.18.1.zip) über **Plugins → Plugin hinzufügen → Plugin hochladen** installieren, eine vorhandene Version ersetzen und den HTML-Cache leeren.
2. Die Inhaltsanalyse wird täglich durch WP-Cron angestoßen. Auf wenig besuchten Websites kann sich der Start verzögern. Der Quellcode-Scan sucht nach cURL-Hinweisen. Während WordPress-Aufrufen erfasst das Plugin über die Standard-Hooks http_api_curl und requests-curl.after_request den cURL-Transportstart und die Antwort. PHP-cURL muss im verwendeten PHP verfügbar sein. Anfragen, die vor dem Transport blockiert werden, erscheinen im Kanal WordPress HTTP. Ein Start allein bestätigt keine erfolgreiche Übertragung.
3. Unter **Dienste & Einstellungen** bei Bedarf zusätzliche vertrauenswürdige öffentliche Frame-Hosts eintragen. Im selben Tab das Symbol für die Cookie-Einstellungen platzieren, speichern und die Seite ausgeloggt testen.
4. Im Healthcheck unter **Frame-HTML** die erkannten Hostpaare und die Anzahl übersprungener Dokumente prüfen. Beim Seitenbesuch als Administrator erfasst das Plugin zusätzlich Ressourcen in direkt zugänglichen Frames über die Performance-API.

### Automatische Schutzwahl

1. **Einstellungen → Küsten Consent → Healthcheck → cURL im Webhosting → Automatische Zuordnung und cURL-Schutz** aufrufen. Die reguläre Analyse bewertet die Plugins bereits ohne Freigabe. Quellcodehinweise sind keine Nachweise für tatsächlich versendete Daten.
2. **Schutz nach jeder Analyse automatisch auswählen und aktivieren** einmal einschalten und **Schutz speichern** wählen. Bestehende manuelle Zuordnungen bleiben bestehen. Neue Plugins stehen auf „Automatisch entscheiden“. Die Anwendung ist bei der Installation aus, weil sie eine Startdatei anlegen und die Ausführung fremder Plugins beeinflussen kann.
3. Im Healthcheck nach Abschluss der Analyse den Status je Plugin kontrollieren. WP-Cron startet die Analyse täglich und nach Änderungen an Plugins. „Normal laden“ nimmt ein Plugin von der automatischen Zuordnung aus. Die allgemeine Hintergrundoption „Automatik aus“ unterbindet die selektive Namespace-Prüfung. Bei der älteren manuellen Option „Einzelaufrufe in erkannten Namespaces vor Versand prüfen“ gelten weiterhin die umfassenderen Eingriffe des Einzeladapters. Für den selektiven Betrieb „Globale Handles“ als Hintergrundoption verwenden.
4. Zum Ausschalten das Häkchen entfernen und speichern. Manuelle Einzelzuordnungen gelten weiter. Wenn keine Startregeln mehr bestehen, entfernt Küsten Consent die eigene unveränderte Startdatei.

| Automatische Auswahl | Bedingung und Reichweite |
| --- | --- |
| Startschutz | Eindeutiges Profil, vollständiger Scan, passender Pluginpfad und PHP-Dateistand, keine von aktiven Plugins deklarierte Abhängigkeit. Geprüfte PHP-Dateistände für GA Google Analytics 20260810, 20261108 und 20261112, Hotjar 1.0.14 bis 1.0.16 und Fathom Analytics 3.3.1. |
| Einzelprüfung | Eindeutiger PHP-Namespace mit passender Fundstelle. Ab plugins_loaded werden geeignete unqualifizierte Aufrufe von curl_exec und curl_multi_add_handle an bis zu 40 Funktionsnamen geprüft. Die Automatik prüft den ursprünglichen Zielpfad und die Einwilligung für unterstützte Analytics-, Matomo-, Meta-, TikTok-, PostHog-, Plausible-, LinkedIn-, Pinterest- oder Clarity-Messziele. Sie lässt die ursprünglichen Weiterleitungsoptionen unverändert. |
| Prüfung offen | Unter anderem unbekannter Versionsstand, deklarierte Abhängigkeit, Scanlimit, Namenskonflikt oder kein kontrollierbarer Aufruf. Hier wird keine neue automatische Startsperre angelegt. |
| Normaler Start | Kein passender Messhinweis oder ausdrückliche Ausnahme. Die bisherigen WordPress- und Browserregeln sind unabhängig davon wirksam. |

Details und Grenzen stehen im [Prüfbericht](https://github.com/kuestenvybes/kuesten-consent/blob/v1.11.0/PRUEFBERICHT-1.11.0.md). Nach einem WordPress-Update des Plugins prüft die aktive Automatik bekannte Pakete und zuvor einzeln geprüfte Integrationen erneut. Bei einem unbekannten PHP-Dateistand bleibt ein bisheriger Startschutz für denselben Katalogpfad bis zur Prüfung erhalten. Deklarierte Abhängigkeiten und Shop-Ausnahmen haben bei der automatischen Auswahl Vorrang. Geänderte Pfade, neue Plugins und Einzelprüfungen können Schutzlücken aufweisen. Manuell installierte Dateien außerhalb der WordPress-Updateverwaltung werden erst beim nächsten Scan berücksichtigt.

**Entwicklungstest der Automatik.** Für eine isolierte Installation wie unten die Testdatei kvc-curl-demo.php stattdessen als wp-content/plugins/ga-google-analytics/fixture.php ablegen. Das Verzeichnis muss vorher frei sein. Beide Testplugins aktivieren. Nur die automatische Schutzwahl aktivieren, keine Einzelzuordnungen vornehmen. wp eval-file tests/fixtures/auto-scan.php ergänzt für den Scanprozess eine Signatur für das Testplugin. Danach den lokalen Empfängertest wie unten ausführen. wp eval-file tests/guard-plan.php prüft die Entscheidung getrennt. KVC_REFERENCE_DIR kann auf ein Verzeichnis mit entpackten Originalpaketen der drei im Prüfbericht angegebenen Versionen zeigen.

### Direkte cURL-Aufrufe sperren

**Eigenständiges Tracking-Plugin.** Unter Einstellungen → Küsten Consent → Healthcheck → cURL im Webhosting → Automatische Zuordnung und cURL-Schutz das aktive Plugin dem vollständigen optionalen Dienstprofil zuordnen und speichern. Der Dienst erscheint auch dann im Dialog, wenn das zugehörige Plugin zurückgehalten wird. Das Sperrprotokoll zeigt den Kanal „Plugin-Start“. Der Eintrag besagt, dass ein Plugin ausgelassen wurde. Er zählt keine einzelnen Übertragungen.

Die Zuordnung ist eine Entscheidung über das gesamte Plugin. Nur für eigenständige, optionale Plugins mit einem Zweck verwenden. Nicht für Abhängigkeiten, Warenkorb, Zahlung, Sicherheit oder eine Kombination mehrerer Zwecke einsetzen. Ohne Besuchereinwilligung fehlen auch deren Shortcodes, Adminseiten, REST-Endpunkte und Hintergrundaufgaben. Backend-, AJAX- und Cron-Anfragen ohne gültigen Beleg sind eingeschlossen. Beim Speichern einer Auswahl werden zugeordnete Plugins auch mit dem bisherigen Beleg zurückgehalten.

Voraussetzungen sind eine Einzelinstallation, der Pluginpfad kuesten-consent/kuesten-consent.php, Rechte zur Plugininstallation und ein beschreibbares WordPress-MU-Verzeichnis. Küsten Consent kopiert beim ersten Zuordnen die mitgelieferte Datei includes/gate-loader.php nach wp-content/mu-plugins/kuesten-consent-gate.php. [WordPress lädt MU-Dateien vor den regulären Plugins](https://developer.wordpress.org/advanced-administration/plugins/mu-plugins/). Der Filter gilt beim regulären Aufruf von wp_get_active_and_valid_plugins. Die gespeicherte Liste aktiver Plugins bleibt unverändert. Die Startdatei prüft den aktuellen Beleg über Küsten Consent. Bei Freigabe lädt WordPress das Plugin auf dem normalen Weg.

Nach dem Speichern den Status im Healthcheck kontrollieren. Fremde Dateien werden nicht überschrieben. Zum Ausschalten alle Zuordnungen auf „Normal laden“ setzen und speichern. Die eigene unveränderte Startdatei wird auch bei Deaktivierung und Deinstallation entfernt. Bei Reaktivierung mit gespeicherten Zuordnungen wird sie wieder angelegt. Im Notfall deaktiviert die Konstante KVC_DISABLE_GATE mit dem Wert true in wp-config.php die Sperre. Das gibt die Plugins wieder frei. Auch im Wiederherstellungsmodus, bei fehlender Startdatei und deaktiviertem Küsten Consent besteht kein Startschutz. Umbenannte Plugin-Dateien erneut zuordnen. Andere MU-Plugins, separat eingebundene Dateien oder eigenständige PHP-Prozesse werden nicht erfasst.

**Gemischtes Plugin.** Die Inhaltsanalyse abschließen lassen. Unter Healthcheck → Hintergrundanalyse → cURL für die gesamte Website „Einzelaufrufe in erkannten Namespaces vor Versand prüfen“ wählen. Diese Option benötigt keine Startdatei. Pro Anfrage werden bis zu 40 ermittelte, freie curl_exec-Namen ab init registriert. Die Prüfung verwendet die [PHP-Namensauflösung](https://www.php.net/manual/de/language.namespaces.fallback.php). Nur erreichbare unqualifizierte Aufrufe werden an den Einzeladapter übergeben. Er erkennt die eingerichteten optionalen Ziele und Messpfade. Unbekannte API-Ziele bleiben grundsätzlich verfügbar. Weiterleitungen werden am Handle auch bei zugelassenen Zielen deaktiviert. Auch curl_multi_add_handle kann vor dem Einreihen geprüft werden. Explizit globale, bereits gebundene, importierte und frühe Aufrufe umgehen diese Einzelprüfung. Spät geladene gleichnamige Funktionen können Konflikte verursachen. Vorher auf einer Testseite prüfen. KVC_DISABLE_PROBES mit dem Wert true deaktiviert diese Technik. Die Beobachtungsmodi bleiben unabhängig vom Startschutz.

**Entwicklungstest.** Nur in einer isolierten lokalen Testinstallation mit der unten beschriebenen Browser-Testumgebung durchführen. Die beiden Testplugins kvc-curl-demo.php und kvc-mixed-demo.php aus tests/fixtures direkt unter wp-content/plugins ablegen und aktivieren. Mit php -S 127.0.0.1:8917 tests/fixtures/receiver.php einen lokalen Empfänger starten. Die Seite auf Port 8899 mit /?gate_test=1 und /?mixed_test=1 aufrufen und drei bzw. zwei Einträge in tests/fixtures/gate.log kontrollieren. Das erste Testplugin Google Analytics zuordnen, das zweite normal laden. Analyse und Namespace-Einzelprüfung aktivieren. KVC_GATE_LOG=tests/fixtures/gate.log node tests/gate.mjs prüft die tatsächlichen Eingänge während der Dialogentscheidungen. Anschließend Zuordnungen entfernen, den vorherigen Beobachtungsmodus wiederherstellen und die Testplugins entfernen. Keine Testdateien auf die Live-Website kopieren.

### Sperren und Wirksamkeit

Ab 1.11.0 setzt das Plugin für geschützte Seiten DONOTCACHEPAGE und sendet Cache-Ausschlüsse an unterstützte Plugins. Die Optimierung durch Autoptimize wird ausgesetzt, damit die Reihenfolge der Skripte erhalten bleibt. Das kann die Ladezeit erhöhen. Bereits vor WordPress ausgelieferte Cache-Treffer können diese Regeln umgehen. Nach der Installation alle HTML-Caches leeren und mit zwei getrennten Browserprofilen prüfen.

Seit 1.8.0 begrenzt eine zusätzliche [Content Security Policy](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Content-Security-Policy) externe Ressourcen in gefilterten HTML-Antworten entsprechend der Auswahl. Bestehende Richtlinien gelten weiter. Beim Update die vollständige Seitenzwischenspeicherung für diese Antworten deaktivieren oder Einwilligungszustände zuverlässig trennen. Auch bei CDN und Reverse Proxy müssen die Header erhalten bleiben. Das Laufzeitskript von verzögertem Laden und Bündelung ausschließen.

1. Bei **Dienste & Einstellungen** unbekannte externe Ressourcen nach Zweck zuordnen. Auch „Alles akzeptieren“ öffnet keine unbekannten Hosts. Externe Ressourcen über HTTPS bereitstellen. Unbedingt erforderliche Ressourcen über die Kategorie Erforderlich mit genauem Host und Pfad einrichten. Reguläre Links bleiben anklickbar.
2. Unter **Healthcheck → Wirksamkeit der Sperren** den lokalen Selbsttest kontrollieren. Er prüft beim Öffnen die produktiven Browser-Hooks mit synthetischen Testregeln in einem leeren Frame. Dafür setzt und löscht er kurzlebige Testcookies im Adminbrowser. Die Cookie Store API wird nur bei Verfügbarkeit geprüft. Der Test erfasst weder eine komplette Website noch das Verhalten eines Drittanbieters.
3. Das Protokoll speichert bis zu 100 Kombinationen von Dienst und Kanal mit letztem Sperrzeitpunkt, höchstens einmal pro Minute je Kombination. WP-Cron entfernt Einträge nach 30 Tagen. Browserberichte können unvollständig oder fehlerhaft sein. Richtlinienverstöße können auch durch andere CSP-Header entstehen. Der Analyseexport enthält die Einträge unter blocks.
4. Abgemeldet in einem frischen Profil testen. Erstaufruf, Ablehnung, erneuter Aufruf, Teilzustimmung, Vollzustimmung und Widerruf einschließlich zweitem Tab vergleichen. Netzwerk und Cookie-Speicher in den Entwicklerwerkzeugen kontrollieren. Insbesondere auf abweichende Ports, CDN-Bilder, Kartenzahlung und andere externe Widgets achten.

Der Widerruf sperrt weitere erfasste Aufrufe, bricht laufende erfasste Anfragen ab und lädt das Dokument neu. Andere Tabs benötigen Unterstützung für BroadcastChannel. Frühere Übermittlungen, fremde Cookies und Vorgänge innerhalb zugelassener fremder Frames lassen sich nicht zurückholen. Gleichursprüngliche Skripte und Server-Proxys benötigen bei unbekannten Diensten eigene Regeln. Unbekannte First-Party-Cookies werden nicht pauschal gelöscht. WordPress- und WooCommerce-Sitzungsfunktionen müssen verfügbar bleiben.

**Reproduzierbarer Entwicklungstest.** Nur in einer isolierten WordPress-Testinstallation die Datei tests/fixtures/kvc-fixture.php nach wp-content/mu-plugins kopieren. Sie enthält simulierte Tracking-Einbindungen und gehört weder in das Plugin-ZIP noch auf eine Live-Seite. Mit aktiviertem Plugin und installiertem Chrome im Repository npm ci --prefix scanner ausführen. Die Testseite muss unter http://127.0.0.1:8899 erreichbar sein oder über KVC_TEST_SITE auf 127.0.0.1 konfiguriert werden. node tests/enforcement.mjs prüft die Dialogentscheidungen mit abgefangenen externen Anfragen. wp eval-file tests/enforcement.php prüft die Serverfilter. Diese Entwicklungswerkzeuge sind für den normalen Pluginbetrieb nicht erforderlich.

### Player-Referenz

Ab 1.7.0 zeigen **Healthcheck** und **Katalog & Laufzeiten** die Tabelle **YouTube und Vimeo · Browser-Referenz**. Das ZIP enthält eine Messung in data/players.json. Eine Markierung zeigt, ob der betreffende Host im letzten Dokumentenscan vorkam. Die Referenz selbst aktiviert keine Dienste und ändert weder Einwilligungen noch veröffentlichte Speicherdauern. Der Analyseexport enthält die Daten unter player_reference.

Der [wöchentliche GitHub-Test](https://github.com/kuestenvybes/kuesten-consent/actions/workflows/players.yml) lädt für jeden Player ein separates frisches Chrome-Profil mit einer synthetischen Hauptseite. Die festen öffentlichen Beispielvideos sind M7lc1UVf-VE (YouTube mit und ohne erweiterten Datenschutz) und 76979871 (Vimeo). Acht Sekunden nach dem Laden prüft der Test über [Playwright](https://playwright.dev/docs/api/class-browsercontext#browser-context-cookies) den Cookiespeicher der drei Anbieterdomains. Er veröffentlicht nur Metadaten, keine Cookie-Werte. Die Sekunden geben die beim Auslesen verbleibende Zeit bis zum gespeicherten Ablauf an. Sitzungscookies haben keinen festen Ablauf. Der Test klickt keine Einwilligung und startet keine Wiedergabe. Spätere Änderungen, Region, individuelle Browsereinstellungen, Anmeldungen und andere Videos können das Ergebnis ändern. Auch ein geladenes Dokument garantiert keinen abspielbaren Player.

**Optionaler Abgleich.** In der Tabelle den Abgleich aktivieren und speichern. WordPress fragt sofort und danach über den täglichen WP-Cron die feste JSON-Datei im Branch player-data bei raw.githubusercontent.com ab. GitHub sieht die Server-IP. Die Anfrage enthält keine Seitenadressen, Video-IDs oder Besucherdaten deiner Installation. Bei gesperrtem Netzwerk, ungültigen oder über 15 Tage alten Daten bleibt der letzte gültige Stand erhalten. Ausschalten entfernt die abgerufene Kopie und verwendet wieder das mitgelieferte Ergebnis. Ohne Abgleich gibt es für diese Funktion keine externen Abrufe durch WordPress.

### Katalog und Cookie-Laufzeiten

Öffne **Einstellungen → Küsten Consent → Katalog & Laufzeiten**. Suche nach Domain, Cookie-Name oder Dienst. Der Bereich „Automatische Erkennung“ enthält die technischen Profile. Die separate Referenztabelle enthält auch Speicherschlüssel, Beispiele und mehrdeutige Zuordnungen. Vergleiche deshalb Anbieter und Domain mit dem tatsächlichen Einsatz.

- **HTTP** wertet sichtbare Set-Cookie-Header der WordPress-Antwort aus, auch bei HttpOnly. Max-Age hat Vorrang vor Expires. Blockierte Vorgaben werden getrennt angezeigt. Löschungen erzeugen keine neue Laufzeit.
- **JavaScript** beobachtet Zuweisungen an document.cookie ab Start des Laufzeitskripts. Die Browser-Quelle übernimmt bei verfügbaren Cookie-Store-Änderungsereignissen die Restlaufzeit. Ein Schreibversuch beweist keine Speicherung. Eine Sitzung hat kein festes Enddatum.
- **Chromium** ergänzt beim optionalen aktualisierten Worker die Restlaufzeiten aus seinem frischen Testprofil einschließlich dort sichtbarer Frame-Cookies. Er prüft höchstens 40 Kombinationen aus Domain und Cookie-Name pro Bericht. Der normale lokale Betrieb benötigt diesen Worker nicht.
- Bereits vorhandene Cookies ohne erneuten Schreibvorgang, fremde Frames, Browsergrenzen, frühzeitige Löschung und Erneuerung können das Ergebnis beeinflussen. Eine Messung belegt weder die gesamte Lebensdauer noch die serverseitige Aufbewahrung.

Die Messung speichert Name oder Muster, Quelle, Sekunden oder Sitzungskennung als Zahlenwert −1 und Zeitpunkt, beim Worker zusätzlich die Cookie-Domain. Cookie-Werte und Pfade sind nicht Teil des Laufzeitberichts. Namen können personenbezogene Bestandteile enthalten. Bekannte Präfixe werden nach Möglichkeit zusammengefasst. Das Plugin führt je Quelle bis zu 60 letzte Einträge, bereinigt nach 30 Tagen im täglichen Cron und berücksichtigt die Einträge beim Analyseexport und Zurücksetzen. Unveränderte Werte werden höchstens stündlich aktualisiert. Browserberichte sind unbestätigt und ändern weder Freigaben noch veröffentlichte Speicherdauern.

Für die 55 zuvor unvollständigen Dienste stehen ab Version 1.1.0 sofort Laufzeitangaben zur Verfügung. Unter **Katalog & Laufzeiten** zeigt die letzte Spalte die verwendete Angabe samt Quelle. Die Werte kommen aus dem installierten Plugin. Ein externer Abgleich im Hintergrund findet nicht statt.

Der tägliche WordPress-Cron übernimmt für diese Profile pro Cookie die letzte eindeutige Vorgabe aus HTTP-Headern der eigenen Website einschließlich blockierter Versuche. Er berücksichtigt exakte Namen der letzten 30 Tage und bei den 14 Vergleichsprofilen ausgewählte maskierte Namensmuster. Mehrdeutige Zuordnungen, sonstige Präfixmuster, Browserberichte und Restlaufzeiten des optionalen Scanners bleiben von der automatischen Veröffentlichung ausgenommen. Fehlt ein aktueller Messwert, bleibt die Referenz sichtbar. Protokollfristen und Zuordnungsfenster sind gesondert bezeichnet. Die tatsächliche Dauer kann abweichen.

**Dienste & Einstellungen** zeigt den wirksamen Text neben der editierbaren Vorgabe. Ein eigener abweichender Text hat Vorrang. Feld leeren und speichern aktiviert wieder die Automatik. Ändert sich eine wirksame Laufzeit, fragt das Plugin die Auswahl erneut ab. Alte Belege behalten den damaligen Stand.

Namensbestandteile wie „metrics“ und mögliche Messpfade sind Hinweise. Ein Entwurf für einen unbekannten Anbieter muss vor dem Speichern geprüft und vervollständigt werden.

### Messstatus der 14 Vergleichsprofile

Unter **Katalog & Laufzeiten** zeigt die erste Tabelle Microsoft UET, Pinterest Tag, X Ads, Criteo, Awin, The Trade Desk, Mailchimp Popup, Brevo Tracker, SoundCloud, X Posts, Bandcamp, ProvenExpert, Userlike und Calendly. Die Prüfung startet automatisch. Sie benötigt keinen externen Analysedienst und kein geöffnetes Backend.

**Besucherbrowser.** Nach der jeweiligen Einwilligung prüft das Laufzeitskript auf HTTPS-Seiten benannte Cookies direkt nach dem Schreiben über document.cookie oder die Cookie Store API. Es liest gezielt einen Namen aus, sofern der Browser dies für die eigene Website zulässt. Änderungsereignisse können verkürzte Ablaufzeiten sichtbar machen. Bei gleichnamigen Cookies, fehlenden Ereignissen oder bereits vorhandenen Cookies ist eine eindeutige Messung nicht immer möglich. Eine gemessene Ablaufzeit ist keine Garantie für die spätere Löschung. Erneuerung, Widerruf und vorzeitige Löschung können die Speicherdauer verändern.

Die Besucherberichte enthalten für die Laufzeitmessung Name oder Muster, Sekunden oder Sitzungsstatus und Quelle. Die Prüfungen übertragen keine Cookie-Werte. Die Meldungen können manipuliert werden und dienen der internen Analyse. Das generische client_id wird nur im Kontext einer passenden Bandcamp-Antwort zugeordnet. Ein fremdes iframe oder ein HttpOnly-Cookie ist dem Seitenskript nicht direkt zugänglich. [Cookie Store API](https://developer.mozilla.org/en-US/docs/Web/API/CookieStore/getAll) und [Grenzen von Änderungsereignissen](https://developer.mozilla.org/en-US/docs/Web/API/CookieChangeEvent).

**Anbieterabruf.** Der Inhalts-Scan sucht in veröffentlichten, ungeschützten Beiträgen und Seiten nach passenden script- und iframe-Tags. Bei einer passenden Adresse prüft WordPress über HTTPS je Profil höchstens eine Fundstelle pro Durchlauf mit mindestens 20 Stunden Abstand. Ein Arbeitsschritt ruft maximal eine Ressource ab, mit vier Sekunden Zeitlimit und 8 KiB Antwortlimit. Die Warteschlange enthält Beitrags-ID und URL-Prüfsumme. Bevor der Abruf beginnt, wird die Fundstelle erneut geprüft.

Nur festgelegte Hosts und Pfadmuster sind zugelassen. Die Anbieter sehen die IP des Webservers und die angeforderte öffentliche Ressource. Besucher-Cookies, Anmeldedaten und ursprüngliche Abfrageparameter werden nicht weitergeleitet. Für SoundCloud wird die Playeradresse aus einer öffentlich eingebetteten numerischen Track- oder Playlist-ID neu aufgebaut. Der Prüfer folgt keinen Weiterleitungen und führt keine externen Skripte aus. Diese Abrufe sind unabhängig von der zusätzlichen Hostliste des allgemeinen Frame-Scans. Die Datenflüsse bei der Dokumentation der Website berücksichtigen.

**Auswertung.** Der letzte Abruf pro Profil wird bis zu 30 Tage berücksichtigt. Der Scan wertet nur zum Profil passende Set-Cookie-Header aus. Max-Age hat Vorrang, Expires wird möglichst relativ zum Serverdatum berechnet. Sind nur optionale Zusatzcookies sichtbar, bleibt die Referenz des Hauptcookies erhalten. HTTP-Vorgaben belegen keine Speicherung im Besucherbrowser. Bei fehlenden Headern, reinen JavaScript-Abläufen, dynamisch erzeugten Frames oder nicht unterstützten Pfaden kann ein Vergleichswert bestehen bleiben. Im Analyseexport stehen die Ergebnisse unter provider_ttls. Das Zurücksetzen der Analyse löscht sie.

### Automatische Dienstbewertung

Nach dem Update werden bisherige Funde ohne Zeitstempel neu bewertet. Ab 1.11.1 bleibt eine gespeicherte Entscheidung beim Seitenwechsel erhalten. Ein passender Beleg aus 1.11.0 wird übernommen. Neu erkannte Dienste und Dienste mit geändertem Profil erhalten keine automatische Freigabe. Das Symbol öffnet die Auswahl jederzeit. Bei geändertem Informationsstand, geänderten globalen Datenschutzangaben oder geänderter Registerdauer wird erneut gefragt. Dies gilt auch bei fehlendem Cookie oder abgelaufenem Beleg. Die öffentliche Seitenausgabe, erkannte HTTP-Header, geeignete Messendpunkte und Browserberichte aktualisieren die aktiven Dienste. Ein erkannter Ladeversuch kann bereits vor dem Versand blockiert sein. Ein aktiver Eintrag belegt daher weder eine erfolgreiche Übertragung noch ein gesetztes Cookie.

Zusätzlich prüft WP-Cron täglich die Startseite und wechselnd bis zu zwei öffentliche Beiträge, Seiten oder Produkte. Der Abruf bleibt auf dem eigenen Ursprung, ohne URL-Parameter, Anmeldecookies oder Weiterleitungen. Pro Seite werden höchstens 1 MiB HTML gelesen. Ein blockierter interner Abruf wird in der Diensteliste ausgewiesen. Dynamisches JavaScript wird dabei nicht ausgeführt.

Nach 30 Tagen ohne neues Signal fällt ein automatisch geführter Dienst bei der nächsten Auswertung aus der aktiven Auswahl. Eigene Dienstdefinitionen bleiben aktiv. Änderungen an Katalogangaben bleiben für eine spätere Wiedererkennung gespeichert. Vorlagenwerte sind keine Messung der tatsächlichen Aufbewahrung beim Anbieter. Kontrolliere sie bei abweichenden Dienstkonfigurationen.

Installierte Plugins, einfache Links, in Bibliotheken enthaltene API-Adressen und die lokale Skriptanalyse liefern Hinweise. Reine Zahlungs-, Mail-, Update- und Lizenz-APIs bekommen daraus keine automatische Host-Sperre. Unbekannte Browserziele bleiben zur Prüfung sichtbar. Hostnamen allein erlauben keine verlässliche Bestimmung des Zwecks oder der Empfänger. Eine Integration kann trotzdem datenschutzrechtlich relevant sein.

### Lokaler Standardbetrieb bei geschlossenem Backend

Die tägliche Inhaltsanalyse läuft mit WordPress und PHP. Für die lokale Variante sind kein Scanner-Konto, keine Browsererweiterung und keine offene Administratorsitzung erforderlich. Bisherige Cloud-Verbindungen aus Version 0.11 bleiben gespeichert und pausieren bis zur erneuten Freigabe. Wer ausschließlich die lokale Analyse möchte, lässt den externen Browser ausgeschaltet und deaktiviert gegebenenfalls die bisher aktivierte persönliche Browserprüfung. Bei wenig Verkehr kann in der Hosting-Verwaltung ein regelmäßiger Aufruf der eigenen wp-cron.php eingerichtet werden, sofern der Tarif Cronjobs enthält.

Unter **Healthcheck → Lokale JavaScript-Analyse für Frames** stehen Zähler, offene Ausdrücke und Hinweise auf mögliche Verbindungsziele. Der Scanner ruft die freigegebenen öffentlichen Einbettungen sowie je Dokument höchstens zwei gleichursprüngliche JavaScript-Dateien mit der Endung .js oder .mjs ab. Er sendet keine Besucher-Cookies, entfernt URL-Parameter, folgt keinen Weiterleitungen und kontaktiert keine aus Skriptausdrücken abgeleiteten Messziele. Die abgerufenen Anbieter sehen die Server-IP und die jeweiligen Pfade.

Die Analyse berücksichtigt höchstens 40 Skripte pro Frame und begrenzt Datenmenge, Rekursion und Rechenschritte. Sie berechnet beispielsweise Zeichenketten, einfache Vorlagen, Variablen und Argumente benannter Funktionen in Timer-Aufrufen. Sie sucht unter anderem Ziele von fetch, sendBeacon, XMLHttpRequest, WebSocket und src-Zuweisungen. Sie führt keine beliebigen fremden Programme auf dem Server aus. Browserzustand, Klicks, verzweigte Abläufe, Fremd-CDNs, nachgeladene Konfiguration und verschleierter Code können zu fehlenden oder überzähligen Hinweisen führen. Die Angaben sind keine Nachweise von Verbindungen, Cookies oder Einwilligungspflichten.

### Optionaler Cloud-Betrieb bei geschlossenem Backend

1. Im Cloudflare-Konto die Konto-ID kopieren und ein [API-Token](https://dash.cloudflare.com/profile/api-tokens) für genau dieses Konto mit **Browser Run – Edit** anlegen. Die Funktion verwendet die [Browser Run Script API](https://developers.cloudflare.com/browser-run/script/) in der Betaphase. [Kontingente und Kosten prüfen](https://developers.cloudflare.com/browser-run/pricing/).
2. Im HTTPS-Backend unter **Einstellungen → Küsten Consent → Healthcheck → Optionaler externer Browser** Konto-ID und Token eintragen. Das Plugin verschlüsselt den Token mit PHP-Sodium und einem aus WordPress-Salts abgeleiteten Schlüssel. Nach einem Wechsel dieser Salts den Token erneut speichern. Der Bericht enthält keine Zugangsdaten.
3. Das Tageslimit von 1 bis 30 Startversuchen festlegen, die Datenübermittlung bestätigen und die Automatik speichern. Die Voreinstellung ist 10 pro UTC-Tag. Auch Fehlversuche zählen. Das Limit begrenzt die Anzahl der Starts, die Abrechnung hängt vom Anbieter ab. Mit **Pausieren** den Cloud-Betrieb aussetzen. **Zugangsdaten entfernen** löscht die lokale Verbindung. Bei Bedarf das Token auch in Cloudflare widerrufen. Beim Löschen des Plugins werden diese Zugangsdaten immer entfernt.
4. WP-Cron arbeitet bei Seitenaufrufen. Auf wenig besuchten Websites kann ein Cronjob des Webhosters regelmäßig die öffentliche wp-cron.php der eigenen WordPress-Installation aufrufen, falls im Tarif verfügbar. Dafür ist keine zusätzliche Software erforderlich. Der Healthcheck zeigt den Zeitplan, Fehler und das Tagesbudget.

Bei aktiver Cloud-Prüfung pausiert die automatische Prüfung im Admin-Tab. Bei Deaktivierung greift die bisherige persönliche Einstellung. Pro Lauf wird eine öffentliche, weiterhin freigegebene HTTPS-Einbettung aus der Inhaltsanalyse überprüft. Die Cloud-Prüfung kann auch bei fehlgeschlagenem statischem Abruf starten. Zuletzt geprüfte Frames rücken ans Ende der Warteschlange. Erfolgreiche Einbettungen werden nach frühestens 24 Stunden erneut geprüft. Bei Fehlern gibt es Wartezeiten und erneute Versuche. Bei einem zu niedrigen Tageslimit kann ein vollständiger Durchlauf mehrere Tage dauern.

Cloudflare erhält die öffentliche Frame-Adresse mit Pfad ohne Parameter, keine Besucher-Cookies und keine Admin-Anmeldung. Der Browser lädt die Einbettung in einem isolierten Testdokument, führt Skripte aus und kann reale Anfragen an Dritte senden. Nur unkritische öffentliche Pfade zulassen. Der Test beobachtet nach dem DOM-Laden sechs Sekunden lang auch verschachtelte Frames. Pro Lauf werden bis zu 100 HTTP(S)-Zielhosts gemeldet. Die Verbindungsübersicht enthält bis zu 100 zuletzt beobachtete Hostpaare. Eine Anfrage belegt keine erfolgreiche Datenübertragung oder Cookie-Nutzung. Einbettungsverbote, Bot-Schutz, entfernte Parameter, abweichender Kontext, Interaktionen und spätere Anfragen können Ergebnisse verändern.

### Lokale Hintergrundanalyse und cURL

Unter **Einstellungen → Küsten Consent → Healthcheck → Hintergrundanalyse** die gewünschten Optionen auswählen und **Automatik speichern** anklicken. Die Einzeltests darunter bleiben optional.

- **Frame-Kopien** werden mit deiner persönlichen Freigabe auf normalen WordPress-Adminseiten in einem kompatiblen Browser ausgeführt. Die Freigabe gilt für alle im Plugin freigegebenen Frame-Hosts einschließlich späterer Ergänzungen. Das Plugin speichert dafür die WordPress-Benutzer-ID. Bei diesem Lauf kann der Anbieter die IP-Adresse des Admin-Browsers sehen. Die Prüfung wird auf Besucherseiten nicht geladen.
- Ein offener Backend-Tab prüft fällige Kopien nacheinander. Ohne geeigneten Tab warten sie bis zum nächsten Backend-Aufruf. Nach Erfolg ist dieselbe Kopie frühestens nach 24 Stunden erneut fällig. Eine abgebrochene Prüfung wird nach fünf Minuten, ein gemeldeter Fehler nach einer Stunde erneut versucht. Die Warteschlange wird zwischen Tabs geteilt. Für lange Sitzungen nach Ablauf der WordPress-Anmeldung oder des Sicherheitscodes die Seite erneut öffnen.
- **Globale Handles** sind standardmäßig aktiviert. **Globale Handles und erkannte Namespaces** ergänzt die automatische Registrierung von bis zu 40 erkannten Funktionen aus der Quellcodeanalyse pro WordPress-Anfrage ab init, auch bei Cronjobs. Nur tatsächlich ausgeführte Codepfade liefern Laufzeitbefunde. Vorab auf einer Testseite prüfen. Bei Konflikten deaktiviert die Konstante `KVC_DISABLE_PROBES` mit dem Wert `true` in wp-config.php die Namespace-Prüfung. Bei aktivem nativem Beobachter oder OpenTelemetry entfällt die automatische Umleitung.
- Mit **Automatik aus** entfallen automatische Namespace- und Handle-Prüfungen. Die bisherigen WordPress-HTTP-Hooks, optionale native Beobachter und ausdrücklich gestartete Einzeltests arbeiten unabhängig davon. Die Frame-Freigabe lässt sich durch Entfernen des Häkchens widerrufen.

### Gemeinsame Domain-Cookies

Ab 1.6.0 misst Küsten Consent nach Einwilligung direkt im Besucherbrowser die Restlaufzeit eines für Hauptseite und Frame zugänglichen Domain-Cookies. Für diesen Sonderfall braucht der Frame kein Melde-Skript. Das Plugin nutzt ausschließlich Cookies, die die Hauptseite selbst über die [Cookie Store API](https://developer.mozilla.org/en-US/docs/Web/API/CookieStore/getAll) lesen darf.

Ein Beispiel sind eine Hauptseite unter `www.beispiel.de` und ein Frame unter `player.beispiel.de`. Ein vorhandenes Cookie mit `Domain=beispiel.de` und `Path=/` kann beiden zugänglich sein. Ein nur für `player.beispiel.de` gültiges Cookie bleibt für die Hauptseite unsichtbar. Erweitere den Geltungsbereich von Cookies nicht für die Analyse. [Cookie-Geltungsbereich und HttpOnly](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Set-Cookie)

- Erforderlich sind HTTPS, ein direkter Frame, eine eindeutige Dienstregel mit konkretem Cookie-Namen und die zugehörige Einwilligung. Bei mehreren passenden Diensten, mehrdeutigen Cookie-Namen, fehlender Domainangabe, partitionierten Cookies, Credentialless-Frames oder einer Sandbox mit undurchsichtigem Ursprung erfolgt keine Zuordnung.
- Beim Laden statischer und nachgeladener Frames und bei gemeldeten Änderungen liest das Plugin die Laufzeit. Pro Seite gelten Grenzen von 20 beobachteten Frames, 80 Lesevorgängen und insgesamt 40 Meldungen über den gemeinsamen Browserkanal. Fehlende Änderungsereignisse und frühes Verlassen der Seite können Lücken verursachen.
- Unter **Healthcheck** und **Katalog & Laufzeiten** steht die Messung getrennt von Berichten mitwirkender Frames. **Restlaufzeit** bezeichnet die Zeit zwischen Beobachtung und Ablauf. Weder der ursprüngliche Setzzeitpunkt noch der Urheber sind damit bekannt. Der Ablauf kann später verlängert oder das Cookie gelöscht werden.
- Im Analyseexport stehen die Daten unter `frame_browser` mit der Quelle `shared`. Neben dem Frame-Host wird die gemeinsame Cookie-Domain gespeichert. Es gelten dieselben Aufbewahrungs- und Löschregeln wie für Berichte mitwirkender Frames. Browserangaben sind unbestätigt und beeinflussen weder die öffentliche Speicherdauer noch die Einwilligung.

Ein Frame auf einer unabhängigen Domain stellt keinen solchen gemeinsamen Speicher bereit. Das Plugin kann auf den isolierten Cookie-Speicher im fremden Frame nicht zugreifen. Ein leerer Bericht bedeutet daher nicht, dass keine Cookies gesetzt wurden.

### Fremde Frames im Server-Testclient

Ab Version 1.5.0 zeigt **Healthcheck → Fremde Frames im Server-Testclient** nach einem vollständigen Inhalts-Scan die HTTP-Vorgabe und den Ablaufzeitpunkt, den der Server-Testclient beim Abruf tatsächlich in seinen temporären Cookie-Speicher übernommen hat. Die zweite Spalte mit Laufzeiten zeigt die verbleibende Zeit zum Messzeitpunkt. Der Vergleich ist auch unter **Katalog & Laufzeiten** sichtbar. Er startet automatisch über den bestehenden WP-Cron und erfordert keine Mitarbeit des Frame-Anbieters.

Voraussetzung ist, dass WordPress den cURL-Transport mit Cookie-Funktionen benutzt. Die Auswertung nutzt den [WordPress-Hook http_api_curl](https://developer.wordpress.org/reference/hooks/http_api_curl/) und den vorhandenen anonymen HTTPS-Abruf. Sie aktiviert einen [temporären Cookie-Speicher](https://curl.se/libcurl/c/CURLOPT_COOKIEFILE.html) nur für die markierte Anfrage und liest die [gespeicherten Ablaufzeitpunkte](https://curl.se/libcurl/c/CURLINFO_COOKIELIST.html) unmittelbar danach aus. Der Speicher wird geleert. Es gibt keine Cookie-Datei und keine Weitergabe von Cookies an den nächsten Abruf. Die Auswertung betrifft geeignete Hauptframes, Unterframes, Player und bereits geprüfte Skriptressourcen. Die vorhandenen Freigaben, Größenlimits und Zeitpläne bleiben bestehen.

- **Sitzung** bedeutet, dass der Testclient keinen festen Ablaufzeitpunkt gespeichert hat.
- **Nicht im Speicher** bedeutet, dass ein Header vorlag, aber zum Messzeitpunkt kein entsprechender Eintrag gefunden wurde.
- **Mehrere Laufzeiten** kennzeichnet unterschiedliche Ablaufzeiten für denselben Namen oder dasselbe maskierte Muster.
- **Ohne auslesbaren Speicher** kann zum Beispiel bei einem anderen WordPress-Transport auftreten. Die Headeranalyse bleibt dann verfügbar.

Der Bericht speichert maximal 100 zusammengefasste Befunde des letzten vollständigen Scans mit Host, Ressourcenart, Cookie-Name oder Muster, Vorgabe, gemessener Restlaufzeit und Status. Er enthält keine Cookie-Werte, Pfade oder Besucherkennungen aus Cookie-Inhalten. Der JSON-Export enthält den Abschnitt `frame_html.client`. Analyse zurücksetzen entfernt die Ergebnisse. Der Vergleich beeinflusst keine Einwilligungsentscheidung oder öffentliche Laufzeitangabe.

Der Testclient führt kein JavaScript aus. Er bildet weder die Drittanbieterregeln des Besucherbrowsers noch dessen Speicherpartitionierung ab. Ein Ablaufzeitpunkt belegt keine spätere Löschung. Die Hauptseite kann auch mit dieser Methode den Speicher eines nicht mitwirkenden fremden Frames im Besucherbrowser nicht lesen.

### Browsermessung in mitwirkenden Frames

Die [Same-Origin-Policy](https://developer.mozilla.org/en-US/docs/Web/Security/Defenses/Same-origin_policy) trennt den Speicher verschiedener Websites. Ab 1.4.0 kann ein eingebetteter Dienst freiwillig die im eigenen Browserkontext sichtbaren Restlaufzeiten melden. Die Hauptseite liest das fremde Dokument nicht aus. Ein Eintrag auf der Hauptseite allein kann externe Anbieter wie YouTube oder Vimeo nicht zur Mitarbeit veranlassen.

**Hauptseite.** Der direkte HTTPS-Frame muss genau einem optionalen Dienst mit passender Host- und Pfadregel zugeordnet sein. Beispiel für einen eigenen Dienst sind die Regel `player.beispiel.de/embed` und die konkreten Cookie-Namen `player_id` und `player_session`. Die Namen im Dienst sind auch Sperrregeln für die eigene Website. Prüfe deshalb, ob dort gleichnamige Cookies verwendet werden. Die Hauptseite öffnet den Meldekanal erst nach Einwilligung für den Dienst. Die normale Serveranalyse ist davon unabhängig.

**Eingebettete Seite mit Küsten Consent.** Auf der eingebetteten Seite unter **Dienste & Einstellungen → Als eingebettete Website melden** pro Zeile einen vertrauenswürdigen Empfänger und seine freigegebenen Cookie-Namen eintragen. Im Beispiel ist die einbettende Hauptseite `www.beispiel.de`.

```text
https://www.beispiel.de player_id player_session
```

Höchstens acht Empfänger mit jeweils zwölf Namen sind möglich. Verwende genaue HTTPS-Ursprünge ohne Pfad, Port oder Platzhalter. Wähle nur vertrauenswürdige Websites, die eine wirksame Einwilligung einholen. Ein fremder Frame kann die Einwilligung der übergeordneten Website nicht selbst verifizieren. Beachte auch die eigenen Informations- und Einwilligungsanforderungen der eingebetteten Seite. Die WordPress-Integration sendet nur für abgemeldete Besucher. Zum Deaktivieren das Feld leeren, speichern und den Seitencache leeren.

**Eigene Frames ohne WordPress.** Der Betreiber kann die Datei `assets/frame-reporter.js` auf der Frame-Domain bereitstellen und nach der erforderlichen Freigabe in die eingebettete Seite einbinden. Es ist kein zusätzliches Serverprogramm nötig. Die Datei enthält ausschließlich den Meldeweg. Sie setzt keine Cookies.

```html
<script src="/assets/frame-reporter.js"
        data-kvc-parents='{"https://www.beispiel.de":["player_id","player_session"]}'></script>
```

**Messung.** Beide Seiten müssen per HTTPS über den Standardport laufen. Das Skript meldet seine Bereitschaft über [postMessage](https://developer.mozilla.org/en-US/docs/Web/API/Window/postMessage) an einen ausdrücklich freigegebenen Ursprung. Die Hauptseite prüft das zugehörige Frame-Fenster und die Einwilligung. Der Frame prüft den Empfänger und verarbeitet über einen separaten MessageChannel nur die Schnittmenge der freigegebenen Namen. Der Browser muss die [Cookie Store API](https://developer.mozilla.org/en-US/docs/Web/API/CookieStore/getAll) unterstützen. Es wird weder eine zusätzliche Speicherberechtigung angefordert noch eine Sandbox gelockert.

**Auswertung.** Unter **Katalog & Laufzeiten** und im **Healthcheck** erscheint die verbleibende Zeit bis zum gemeldeten Ablauf oder „Sitzung“. Ein beim Verbinden vorhandenes Cookie kann bereits älter sein. Bei einer Änderung wird erneut gelesen, sofern der Browser ein Änderungsereignis liefert. Ersetzungen können ohne Ereignis bleiben. Die Beobachtung sagt nichts über eine spätere Verlängerung oder frühere Löschung aus.

Das Plugin speichert Dienstkennung, Host, Cookie-Name, Restlaufzeit, Messanlass und Zeitpunkt für bis zu 30 Tage mit höchstens 100 Einträgen. Der erste Messwert beim Verbinden wird pro Kombination höchstens stündlich aktualisiert. Die Laufzeitberichte enthalten keine Cookie-Werte oder vollständigen Frame-URLs. Sie sind unbestätigt und werden weder als Einwilligung noch als öffentliche Laufzeitangabe übernommen. Der Analyseexport enthält `frame_browser`. Das Zurücksetzen der Analyse entfernt die Messungen.

**Grenzen.** Ein Frame ohne eigenes Skript, mit undurchsichtigem Ursprung (z. B. Sandbox ohne `allow-same-origin`), blockiertem Speicher oder ohne Cookie Store API bleibt ohne Bericht. HttpOnly-Cookies, mehrdeutige gleichnamige Cookies und indirekt verschachtelte Frames werden nicht ausgelesen. Die Schutzfunktionen des Browsers bleiben aktiv. Eine fehlende Meldung belegt keine Cookie-Freiheit.

### Laufzeiten isolierter Frames

Ab 1.3.0 wertet der bestehende tägliche Inhalts-Scan die HTTP-Antworten öffentlicher Einbettungen aus. Der letzte abgeschlossene Lauf erscheint unter **Healthcheck** und **Katalog & Laufzeiten**. Der JSON-Export enthält die Ergebnisse unter frame_html.lifetimes. „Analyse zurücksetzen“ löscht den Bericht. Der nächste vollständige Durchlauf ersetzt ihn. Auf wenig besuchten Seiten kann sich [WP-Cron](https://developer.wordpress.org/plugins/cron/) verzögern. Ausgehende HTTPS-Abrufe müssen für den jeweiligen Anbieter möglich sein.

- Für die reguläre Frame-Liste gelten die unten genannten Grenzen. Zusätzlich prüft WordPress je Hauptframe höchstens einen geeigneten Unterframe, insgesamt maximal sechs pro Scan und nur eine weitere Ebene tief. Das Zeitlimit pro Unterframe beträgt drei Sekunden.
- Für Spotify, Dailymotion, Wistia, TikTok und Instagram gibt es eng begrenzte öffentliche Player-Pfade. Pro zusätzlichem Host wird höchstens eine Fundstelle geprüft, mit maximal vier Sekunden und 512 KiB. Für diese Zusatzprüfungen und Unterframes werden nur eingebettete Skripte lokal analysiert. Sie erweitern die Berechtigungen für Browser- oder Cloud-Tests nicht. Bei den Vergleichsprofilen werden passende iframe-Antworten der separaten Anbieterprüfung mitgenutzt.
- Externe Anbieter sehen die Anfrage des Servers einschließlich Server-IP und öffentlicher Ressourcenkennung. Die Prüfung folgt keinen Weiterleitungen, leitet keine Besucher-Cookies weiter und übernimmt keine Cookie-Werte in den Bericht. Der Server führt kein fremdes JavaScript aus. Nicht freigegebene Hosts, dynamisch erst im Besucherbrowser erzeugte Frames und Inhalte hinter einer Anmeldung können fehlen.
- **HTTP** bedeutet, dass beim separaten Abruf ein Set-Cookie-Header vorlag. Die Auswertung berücksichtigt Max-Age vor Expires und verwendet für Expires möglichst das Antwortdatum. Die Anzeige „Sitzung“ bedeutet, dass keine feste Ablaufzeit angegeben war. Löschanweisungen sind keine neue Laufzeit. Pro Antwort werden maximal 40 Header ausgewertet, pro Bericht bis zu 100 unterschiedliche Befunde.
- **JavaScript** bezeichnet eine mögliche Vorgabe aus dem Quelltext. Unterstützt werden unter anderem einfache Zeichenketten, Variablen und Zeitgeber bei document.cookie, numerische expires-Tage bei Cookies.set sowie einfache Cookie-Store-Optionen. Solche Hinweise belegen keine tatsächliche Schreiboperation.
- Nur fest zugeordnete Cookie-Namen aus direkten HTTP-Antworten von YouTube, Vimeo, Spotify, Dailymotion, Wistia und TikTok kommen für die automatische Übernahme in die Anzeige infrage. Sie müssen pro Host und Name eindeutig und höchstens 30 Tage alt sein. Eigene Laufzeiten haben Vorrang. Skripte und Unterframes liefern ausschließlich Hinweise für das Backend.

Die [Same-Origin-Policy](https://developer.mozilla.org/en-US/docs/Web/Security/Defenses/Same-origin_policy) schützt den Speicher einer fremden Einbettung vor der umgebenden Seite. Auch ein [Set-Cookie-Header](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Set-Cookie) beim Serverabruf belegt keine tatsächlich gespeicherte Laufzeit im Besucherbrowser. Abweichungen sind unter anderem bei Drittanbietersperren, partitionierten Cookies, regionalen Varianten und individueller Einwilligung möglich.

### Isolierte Frames ohne Erweiterung

Die manuelle und tägliche Inhaltsanalyse prüft iframe-Tags mit src oder data-src in veröffentlichten, ungeschützten Beiträgen sowie typische eigenständige YouTube- und Vimeo-Links. Für YouTube, Vimeo und Google Maps gelten vorgegebene Einbettungspfade. Jeder weitere freigegebene Host erlaubt dem Scanner öffentliche HTTPS-Pfade auf diesem Host. Beim Abruf erhält der Anbieter unter anderem die Server-IP und den angeforderten Pfad. Nur Hosts mit öffentlichen, unkritischen Pfaden eintragen.

Der Scan ruft höchstens 30 verschiedene Dokumente pro Durchlauf ab, jeweils mit fünf Sekunden Timeout und maximal 512 KiB. Er übermittelt keine Besucher-Cookies, entfernt URL-Parameter und folgt keinen Weiterleitungen. Parameterabhängige Inhalte können daher fehlen. Er speichert bis zu 100 Hostpaare aus HTML-Verweisen. Die lokale Skriptanalyse wird separat ausgewiesen. Diese Hinweise belegen keine tatsächliche Verbindung oder Cookie-Nutzung. Der reine HTML-Befund bildet JavaScript und dynamisch erzeugte Frames nicht ab. Für Laufzeitprüfungen stehen der integrierte Browser-Test, der Chromium-Worker und die Browser-Erweiterung zur Verfügung.

### Optionaler Browser-Einzeltest ohne Installation

1. Im Healthcheck unter **Isolierte Frames und Netzwerkverkehr** nach dem Inhalts-Scan eine vertrauenswürdige Einbettung anhand von Host, Beitrag und Position auswählen.
2. In einem HTTPS-Adminbereich mit einem Browser, der [credentialless-Frames](https://developer.mozilla.org/en-US/docs/Web/HTTP/Guides/IFrame_credentialless) unterstützt, **Browser-Test starten** wählen. Das Fenster acht Sekunden offen lassen.
3. Der Server prüft die Fundstelle erneut und liefert eine Kopie des HTML an den Browser. Die Kopie führt fremde Skripte in einer Sandbox mit undurchsichtigem Ursprung aus. Dabei können reale HTTPS-Anfragen entstehen. Die Anbieter erhalten unter anderem die IP-Adresse des prüfenden Browsers. Keine vertraulichen oder zustandsändernden Einbettungen testen.
4. Ein PerformanceObserver meldet bis zu 100 HTTPS-Zielhosts aus dem Testdokument. Die WordPress-Installation speichert Hostnamen und Zeitpunkt des letzten Laufs sowie kumulierte Ziele im Kanal **Frame · Testlauf**.

Diese Messung enthält statische und nachgeladene Ressourcen. Fehlgeschlagene Anfragen können enthalten sein. Der Test reproduziert die Besuchersitzung nur teilweise. Ursprungsprüfungen, Cookies, entfernte URL-Parameter, abweichende Sicherheitsrichtlinien, Benutzerinteraktionen, weitere Unterframes, WebSockets oder späte Aufrufe können zu Abweichungen führen. Ein leerer Bericht belegt keine Trackingfreiheit.

### Optionaler Browserlauf mit Erweiterung

Das [Browser-ZIP](https://github.com/kuestenvybes/kuesten-consent/raw/main/dist/kuesten-frame-0.7.0.zip) auf dem eigenen Rechner entpacken. In Chrome unter chrome://extensions den Entwicklermodus einschalten und über **Entpackte Erweiterung laden** den Ordner mit manifest.json auswählen. In Edge steht die Funktion unter edge://extensions bereit. Für die spätere Nutzung muss der Ordner erhalten bleiben.

Im WordPress-Healthcheck auf das Erweiterungssymbol in der Browserleiste klicken. Beim ersten Start die angeforderten Website-Rechte prüfen. Der Browser benötigt Zugriff auf die jeweiligen HTTP- und HTTPS-Ursprünge, um auch unbekannte Frame-Domains auswerten zu können. Die Erweiterung fordert diese Berechtigung erst beim Start an. Der Browser verwaltet und speichert erteilte Rechte. Sie lassen sich über die Erweiterungsverwaltung entziehen.

Der Healthcheck muss geöffnet bleiben. Der Scan besucht die Startseite und bis zu 99 öffentliche Inhalte im Hintergrund in der aktuellen Browsersitzung. Den Prüftab bis zum Abschluss im Hintergrund lassen. Eine separate Browserumgebung für Tests vermeidet Einflüsse anderer Sitzungen. Bereits erteilte Freigaben, der Login und Seiteninhalte können das Ergebnis beeinflussen. Die Erweiterung erteilt keine Einwilligung und klickt keine Seitenfunktionen an. Sie liest Ressourcen-Metadaten aus erreichbaren Unterframes und übermittelt maximal 100 unterschiedliche Hostpaare und Seitenzähler an das geöffnete WordPress-Backend. Die Übermittlung erfordert eine gültige Admin-Sitzung und einen WordPress-Nonce. Ein HAR-Export entfällt. Der Healthcheck lädt sich nach Abschluss neu.

Die Ressourcenliste ist eine Momentaufnahme. Gesperrte Frames, bereits entfernte Dokumente, sehr spät geladene Inhalte, vom Browser verborgene Anfragen und eingeschränkte Website-Rechte können zu Lücken führen. Der Scan besucht echte Seiten, einschließlich ihrer freigegebenen Dienste. Für eine Prüfung vor und nach Einwilligung den Scan mit der jeweiligen Testauswahl wiederholen.

### Optionaler Einzeltest direkter PHP-cURL-Aufrufe

1. Inhaltsanalyse erneut ausführen. Im Healthcheck unter **Direkte Aufrufe testen** eine erkannte Funktion auswählen oder **Nur globale Handles** beibehalten.
2. **10-Minuten-Test starten** und in derselben angemeldeten Admin-Sitzung die relevante Funktion des Fremdplugins auslösen. Anschließend den Healthcheck erneut öffnen und den Test beenden. Die Anzeige sammelt Ziele mehrerer Tests bis zum Leeren des Erkennungsprotokolls.
3. Im Kanal **cURL · Namespace-Test** erscheinen aufgerufene HTTP(S)-Ziele, einschließlich fehlgeschlagener Versuche. **cURL · erhaltenes Handle** zeigt Ziele mit HTTP-Antwort, deren cURL-Handle beim WordPress-Shutdown direkt als globale Variable vorliegt. Die Herkunft dieser Handles ist nicht eindeutig.

Ab init registriert der Test eine Funktion im gewählten PHP-Namespace für die aktuelle Anfrage. Die Funktion verwendet den originalen PHP-Aufruf und reicht das Ergebnis zurück. Die Implementierung verwendet eval mit festem Funktionskörper und einem auf PHP-Bezeichner beschränkten Namespace. Sie ändert keine Plugindateien. Gleichnamige, später geladene Funktionen können zu Konflikten führen. Zuerst auf einem Testsystem prüfen. Bei Problemen eine neue Sitzung verwenden oder das Ende der zehn Minuten abwarten.

Die [PHP-Namensauflösung](https://www.php.net/manual/de/language.namespaces.fallback.php) hilft bei unqualifiziertem curl_exec und beim Auslesen von curl_multi_info_read. Explizites \curl_exec, importierte Funktionen, Aufrufe außerhalb von Namespaces, bereits gebundene Aufrufstellen, Hintergrundjobs und andere Sitzungen können dem Test entgehen. Globale Handles decken nur einen Teil davon ab. Der Test blockiert keine Übertragungen.

Plugins, die curl_exec außerhalb der WordPress-HTTP-API aufrufen, lösen keine WordPress-Transport-Hooks aus. Eigene Integrationen können den Aufruf durch den mitgelieferten Adapter ersetzen. Ab 1.8.0 prüft der Einzeladapter das Ziel vor dem Aufruf. Er gibt bei gesperrtem oder fehlendem Ziel false zurück und deaktiviert automatische Weiterleitungen am Handle. Bei erlaubten Zielen reicht er das Ergebnis weiter. Direkte Aufrufe ohne Adapter bleiben außerhalb dieser Sperre. Das Beispiel zeigt auch eine vorgelagerte Einwilligungsprüfung für einen optionalen Dienst.

~~~php
if (function_exists('Kueste\Consent\allowed') && \Kueste\Consent\allowed('matomo')) {
    $result = \Kueste\Consent\monitored_curl_exec($handle);
}
~~~

Für eine Prüfung vor dem Einreihen in eigenen Integrationen steht `\Kueste\Consent\monitored_curl_multi_add_handle($multi, $handle)` bereit. Bei einer Sperre wird CURLM_BAD_EASY_HANDLE zurückgegeben. Rückgabewert vor dem Warten auf Ergebnisse prüfen.

Zur reinen Beobachtung bei Multi-Transfers ersetzt die Anwendung den Aufruf zum Abholen der Ergebnisse mit der folgenden Funktion.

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


## Lokale Messungen

Ab Version 1.12.0 sind die integrierten Regeln ohne Einrichtung eines MU-Plugins aktiv. Nach einem Update den HTML- und CDN-Cache leeren. Neue optionale Dienste bleiben bei vorhandener Entscheidung gesperrt. Besucher können sie über das Symbol einzeln freigeben. Bei geänderten Datenschutzhinweisen den Informationsstand im Backend anpassen.

| Funktion | Kontrollierte Wege |
|---|---|
| Independent Analytics | Skript, REST-Seitenaufrufe, Klickaufrufe im Browser, ausgewählte WooCommerce-Zuordnungen |
| WPForms Analytics | Analyseskript, AJAX-Snapshots und Statistik beim Formularversand |
| Warenkorbwiederherstellung | CartFlows-Tracking-Skript, Speicheraktion und Zuordnungscookie |
| MailPoet | Cookie-Tracking auf der Website. Eine deaktivierte MailPoet-Einstellung bleibt vorrangig. Die Newsletter-Anmeldung wird separat verarbeitet. |
| Instagram | Besucherbezogene Feed-Abfragen über QuadLayers und die WordPress-HTTP-API sowie getrennte Freigabe externer Medien |

Die automatische Erkennung nutzt beobachtete Skripte und aktive Schnittstellen. Bei unbekannten lokalen Messpfaden und AJAX-Aktionen erscheinen nur allgemeine Hinweise, keine Formularwerte. Der Healthcheck trennt simulierte Regeln, beobachtete Sperren und unvollständige Scans. Der tägliche WordPress-Cron prüft lokale Zuordnungen. Beim Öffnen des Healthchecks führt der Browser zusätzliche Tests mit simuliertem Versand aus. Große Komponenten werden einmal pro Scan mit erweitertem Limit erneut geprüft. Übersprungene Dateien bleiben sichtbar.

Direkte Anfragen an eigenständige PHP-Dateien wie iawp-click-endpoint.php laufen außerhalb von WordPress. Die Browserregeln schützen die eingebundene Seite. Für eine serverseitige Sperre solcher Direktaufrufe ist eine Integration im Zielskript oder Webserver erforderlich. Serverseitige Hintergrundaufgaben, Zugriffe anderer HTTP-Clients und Newsletter-Öffnungen in Mailprogrammen sind nicht vollständig kontrollierbar. Der Widerruf stoppt künftige erfasste Messungen. Er löscht keine vorhandenen Fremddaten und storniert keine bereits geplanten E-Mails. Vor dem Einsatz Speicherfristen und die separate Erlaubnis für Erinnerungsmails prüfen.


## Klickmessung und direkte Aufrufe

Die neue WordPress-AJAX-Aktion `kvc_iawp_click` nimmt POST-Anfragen des gefilterten Independent-Analytics-Skripts entgegen. Sie prüft Einwilligungsbeleg und Herkunft. Ohne gültige Freigabe für Independent Analytics antwortet WordPress mit HTTP 403. Die kostenlose Ausgabe speichert über diese Route keine Klicks. Die Übergabe an einen Pro-Handler erfordert einen passenden PHP-Dateistand, dieselbe Website und konfliktfreie Funktionsnamen. Unbekannte Handler werden nicht ausgeführt. Die Freigabe einer neuen Handler-Version erfordert eine Kompatibilitätsprüfung.

Die bisherige Datei läuft außerhalb von WordPress. Den direkten Zugriff darauf am Webserver gesperrt lassen. Der Healthcheck zeigt das Ergebnis eines leeren anonymen POST beim öffentlichen Seitencheck. Bei HTTP 200 die Sperre auf dem Hosting prüfen. Unter Apache mit mod_rewrite kann oberhalb des WordPress-Blocks in der .htaccess der Website eine Regel für den tatsächlichen Installationspfad verwendet werden. Vorher sichern und vorhandene Verbote beibehalten.

~~~apache
RewriteEngine On
RewriteRule ^wp-content/plugins/independent-analytics/iawp-click-endpoint\.php(?:/.*)?$ - [F,NC,L]
~~~

Unter **Healthcheck → cURL** die automatische Schutzwahl aktivieren und nach dem Scan die registrierten Namespaces prüfen. Die selektive Prüfung benötigt keine zusätzliche Installation. Sie lässt unbekannte Ziele und Weiterleitungsoptionen unverändert. Eine Ablehnung gilt für erkannte Messziele auch dann, wenn die URL erst beim Aufruf übergeben wird. Die Automatik prüft das anfängliche Ziel. Shop- und Zahlungsplugins sind von der automatischen Start- und Namespace-Auswahl ausgenommen.

Für explizite globale Aufrufe erkennt der Scan zusätzlich isolierte Messfunktionen mit festem Ziel und einer einzelnen Übertragung. Die Laufzeitprüfung gleicht die Datei mit dem Scan ab und entfernt eine solche Funktion bei fehlender Freigabe nur für die aktuelle Anfrage. Unterstützt sind init, wp_loaded, wp, template_redirect, wp_head, wp_footer und shutdown. Die Funktion muss bei Beginn der Aktion bereits registriert sein. Unbekannte oder gemischte Callback-Funktionen, bereits gebundene Aufrufstellen, globale Aufrufe außerhalb der geprüften Transportklassen und unabhängige PHP-Prozesse bleiben Grenzen. Für diese Fälle den Versand an der Quelle steuern oder nur bei reinen Tracking-Plugins den Startschutz verwenden.

### Dynamische globale Aufrufe ab 1.14.0

Im Healthcheck die automatische Schutzwahl einmal speichern. Bei passender MailPoet-Datei rückt Küsten Consent an den Anfang der aktiven Standardplugins, damit die Mixpanel-Klasse rechtzeitig geprüft wird. Die Reihenfolge aller anderen Plugins bleibt erhalten. Die Position kann nach Abschalten der Automatik bestehen bleiben. „Normal laden“ nimmt ein Plugin aus dieser Prüfung aus.

Bei WPForms Lite kontrolliert Küsten Consent das aktuelle Ziel im Unirest- und Stripe-Handle unmittelbar vor dem Versand. Bei MailPoet erfolgt die Prüfung vor der Auswahl des Mixpanel-Versandwegs einschließlich paralleler Übertragungen. Der Closure Compiler in WP-Optimize behält bei gesperrtem Ziel das ursprüngliche JavaScript. Diese Klasse wird nur bei passender Composer-Auflösung automatisch erfasst. Eine vorhandene Datei belegt keine Nutzung.

Ein PHP-Lesefilter ergänzt beim Laden ausschließlich Klassen mit passender SHA-256-Prüfsumme im Arbeitsspeicher. Fremddateien bleiben unverändert. Im Healthcheck bedeutet „Mit Prüfung geladen“, dass die Klasse in dieser Anfrage über den Filter geladen wurde. Bei Updates, bereits geladenen Klassen oder abweichenden Ladern die Abdeckung erneut prüfen. Keine allgemeine Sperre für PHP, Multisite, Weiterleitungsziele oder unbekannte Messdienste. Unabhängige Hintergrundaufträge ohne Besucherbeleg erhalten keine optionale Freigabe.

### Automatische Klassenprüfung ab 1.15.0

Nach dem Update die Inhaltsanalyse abschließen lassen. Bei aktiver Schutzautomatik verarbeitet der Scan reguläre Plugin-Dateien bis 1 MiB mit genau einer benannten Klasse und einfachem Namespace oder globalem Gültigkeitsbereich. Auch Klassen in Shop-Plugins können so geprüft werden. Der Startschutz für ganze Shop-Plugins bleibt ausgeschlossen. Die Einstellung „Normal laden“ nimmt das jeweilige Plugin von der automatischen Klassenprüfung aus.

Der Scan speichert pro Komponente bis zu 120 Klassennamen mit relativen Dateinamen und SHA-256-Prüfsummen. Erst wenn Composer den passenden Pfad auflöst und die Datei unverändert ist, ergänzt der PHP-Lesefilter die Aufrufe im Arbeitsspeicher. Er erfasst direkte Funktionsnamen einschließlich expliziter globaler Schreibweise und einfacher Funktionsimporte mit Alias. Bei abgewiesenem Einzelaufruf erhält der Aufrufer false, beim Einreihen CURLM_BAD_EASY_HANDLE. Wenn auch der Multi-Versand über die Prüfung läuft, werden nachträglich gesperrte Handles vor dem Versand entfernt. Bibliotheken können dies als Übertragungsfehler melden. Eigene optionale Hostregeln für Statistik und Marketing sollten bei gemischt verwendeten Hosts einen genauen Pfad enthalten.

Im Healthcheck die aufklappbaren Klassenlisten prüfen. Nicht erfasste Fälle bleiben möglich, etwa freistehende PHP-Funktionen, andere Lader, frühe Includes, variable Funktionsnamen, unbekannte Ziele, automatische Weiterleitungen und Prozesse außerhalb von WordPress. Die Klassenprüfung kann nur das aktuell erkannte Ziel beurteilen. Für verbleibende Messungen die Integration an der Quelle deaktivieren oder deren Versand an die Einwilligung binden.

### Freistehende globale Aufrufe ab 1.16.0

Die automatische Schutzwahl im Healthcheck aktiviert die Prüfung für später geladene reguläre Plugin-Hauptdateien. Küsten Consent muss in der Ladereihenfolge vor dem betreffenden Plugin stehen. Die Reihenfolge für andere Plugins wird durch diese Prüfung nicht geändert. Nach Updates die Inhaltsanalyse für Hilfsdateien abschließen lassen. Mit „Normal laden“ lässt sich ein inkompatibles Plugin ausnehmen. Bei ausgeschalteter Hintergrundautomatik bleibt die Prüfung aus.

Beim Lesen der Plugin-Header prüft Küsten Consent, ob WordPress gerade im regulären Startvorgang die betreffende aktive Datei lädt. Nur bei passenden Aufrufen oder Ladewegen wird der Dateipfad für das folgende include_once vorübergehend durch einen PHP-Lesefilter geleitet. Der Filter stellt den ursprünglichen Pfad vor der ersten Anweisung wieder her und prüft den Dateiinhalt erneut. PHP-Dateien auf dem Server bleiben unverändert. Dieses Verfahren hängt vom WordPress-Ladeablauf ab. Nach Core-Updates den Ladestatus kontrollieren.

Erfasst werden direkte cURL-Aufrufe, auch außerhalb von Klassen, in Dateien bis 1 MiB. Bei erkannten Hilfsdateien folgt die Prüfung bis zu drei lokalen Einbindungen mit festem PHP-Dateinamen und __DIR__ oder einer Pfadkonstante mit Endung _DIR oder _PATH. Als Zwischenstationen werden plugin.php, bootstrap.php, init.php und loader.php erkannt. Hilfsdateien benötigen einen passenden Scan mit cURL-Initialisierung und Versand. Fremde Verzeichnisse, vendor und vendor_prefixed bleiben von diesem Ladeweg ausgeschlossen.

„Nur Ladeweg erfasst“ bedeutet, dass die Datei einen möglichen Verweis enthält. „Mit Prüfung geladen“ bestätigt die ergänzte Zielprüfung in dieser Anfrage. Beide Angaben belegen keine tatsächliche Übertragung. Frühere Plugins, variable Funktionsnamen, unbekannte Ziele, Weiterleitungen, beliebige dynamische Includes sowie eigenständige PHP-Skripte bleiben mögliche Lücken. Messungen dort direkt beim Anbieter oder im Quellplugin deaktivieren oder an die Einwilligung binden.

### Eigenständige PHP-Skripte ab 1.17.0

Unabhängige PHP-Prozesse starten ohne WordPress-Plugin-Hooks. Für einen dedizierten Ordner oder einen CLI-Job kann PHP die mitgelieferte Datei standalone.php automatisch vor der eigentlichen Skriptdatei ausführen. Der Healthcheck zeigt den absoluten Pfad dieser Installation. Keine PHP-Erweiterung erforderlich. Die Startregel gilt unabhängig von der WordPress-Pluginaktivierung.

**Web** – Nur in einem eigenen, vertrauenswürdigen Skriptverzeichnis auf CGI/FastCGI mit aktivierter .user.ini verwenden. Niemals pauschal in der Website-Wurzel, in Uploads oder in Verzeichnissen fremder Anwendungen setzen. Eine bestehende auto_prepend_file-Regel darf nicht überschrieben werden. Den absoluten Pfad in der folgenden Zeile anpassen.

~~~ini
auto_prepend_file="/absoluter/pfad/wp-content/plugins/kuesten-consent/standalone.php"
~~~

**CLI und Cron** – Für jeden betreffenden Startbefehl den Pfad anpassen. Andere PHP-Prozesse übernehmen diese Option nicht.

~~~sh
php -d 'auto_prepend_file=/absoluter/pfad/wp-content/plugins/kuesten-consent/standalone.php' /pfad/zum/skript.php
~~~

**Einwilligung** – Hat das Skript beim Versand bereits WordPress mit aktivem Küsten Consent geladen, prüft die Erweiterung den Beleg und die hinterlegten Ziele. Ohne WordPress werden die integrierten Messpfade vorsorglich blockiert, auch wenn der Browser einen Cookie sendet. Ohne WordPress stehen benutzerdefinierte Regeln und die Belegprüfung nicht zur Verfügung. Die Prüfung startet selbst kein WordPress.

**Grenzen** – Die Prüfung betrifft die gestartete lokale PHP-Datei bis 1 MiB und direkte unterstützte Funktionsaufrufe einschließlich einfacher Aliase. Externe Includes, dynamische Funktionsnamen, unbekannte Ziele, automatische Weiterleitungen und alternative Versandwege können außerhalb der Prüfung bleiben. Der Filter führt die Datei in globalem Gültigkeitsbereich einmal aus und beendet den Prozess danach. Nicht mit auto_append_file kombinieren. Ungeeignete Dateien, etwa mit mehrdeutigen cURL-Fundstellen, können mit HTTP 503 bzw. Exitcode 1 abbrechen. Zuerst mit funktionaler Kontrollanfrage testen.

**Rückbau** – Vor dem Löschen oder Verschieben des Plugins die Startoptionen entfernen. Bei .user.ini die PHP-Cachefrist abwarten und einen normalen Skriptaufruf prüfen. Ein veralteter Pfad kann den Start von PHP in diesem Verzeichnis verhindern. Eine Anzeige im WordPress-Backend kann die aktive PHP-Konfiguration anderer Prozesse nicht bestätigen.

### Automatische Startregeln ab 1.18.0

Auf Einzelinstallationen mit aktiver cURL-Schutzautomatik und eingeschalteter Hintergrundanalyse richtet das Plugin die Ordner kvc-scripts und kvc-cron direkt im WordPress-Stamm beim ersten administrativen Aufruf oder beim täglichen WordPress-Lauf ein. Es erzeugt pro Ordner eine .user.ini und eine .htaccess gegen Verzeichnisauflistung und direkten Zugriff auf die Konfiguration. Die tägliche Prüfung stellt fehlende eigene Regeln wieder her. Eine bestehende abweichende Datei oder übergeordnete PHP-Startregel wird beibehalten. Symlinks und fremde Inhalte in noch nicht verwalteten Standardordnern verhindern die automatische Übernahme.

Unter **Healthcheck → PHP-Skripte und HTTP-Cronjobs** kann der Abgleich sofort gestartet oder abgeschaltet werden. Vorhandene Ordner scripts, cron und cronjobs direkt unter der WordPress-Installation erscheinen separat zur Auswahl. Nur dedizierte Skriptordner ohne fremde Anwendungen auswählen. Die Startregel wird an Unterordner vererbt. Die PHP-Konfiguration kann Änderungen zeitverzögert übernehmen. Der Healthcheck vergleicht die lokalen Dateien und zeigt für bis zu 50 direkte PHP-Dateien pro Ordner die Zieladresse und einen CLI-Befehl. Er führt keine fremden Jobs aus.

Viele Shared Webhoster unterstützen Cronjobs über HTTP(S). Für einen bestehenden Aufruf in einem verwalteten Ordner ist keine Änderung des Zeitplans nötig. Die Automatik erstellt keine Cron-Zeitpläne, verschiebt keine Skripte und ändert weder Betriebssystem-Crontabs noch WordPress-Cron-Hooks fremder Plugins. CLI-Prozesse lesen keine .user.ini. Für sie muss der erzeugte Befehl beim jeweiligen Scheduler hinterlegt sein. Einen Cronjob gegen unbefugte Aufrufe separat absichern. Verzeichnis- und Konfigurationsschutz allein schützen den PHP-Endpunkt nicht.

Zum Rückbau zuerst die Startregeln im Healthcheck ausschalten, speichern und die PHP-Cachefrist abwarten. Bei Deaktivierung und Deinstallation werden nur unveränderte eigene Konfigurationsdateien entfernt. Ordner, Skripte und geänderte Dateien bleiben bestehen. Die getrennte manuelle Einrichtung aus Version 1.17.0 bleibt für andere Verzeichnisse verfügbar.

### Dienste verwalten ab 1.18.1

Unter **Einstellungen → Küsten Consent → Dienste & Einstellungen** führt „Bearbeiten“ direkt zum jeweiligen Dienst. Dort lassen sich unter anderem Name, Zweck, Anbieter, Empfänger, Speicherdauer und Datenschutzlink anpassen. Änderungen anschließend speichern.

„Deaktivieren“ entfernt einen optionalen Dienst aus der öffentlichen Auswahl und sperrt ihn auch bei vorhandener Freigabe. Ein erneuter Scan hebt die Sperre nicht auf. Unter „Deaktivierte Dienste“ lässt sich die automatische Zuordnung wieder zulassen. Besucher müssen den Dienst erneut freigeben. Andere Entscheidungen bleiben erhalten. Erforderliche Funktionen lassen sich nicht deaktivieren.

Lokale Testempfänger auf Loopback-Adressen gelten bei serverseitigen HTTP- und cURL-Aufrufen nicht mehr als Aktivitätsnachweis. Die Zielprüfung bleibt aktiv. Frühere Beobachtungen laufen nach 30 Tagen aus. Bei einem bekannten Fehlfund kann der betreffende Dienst direkt deaktiviert werden.
