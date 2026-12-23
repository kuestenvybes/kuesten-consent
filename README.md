# Küsten Consent

WordPress-Plugin für lokale Diensterkennung, Vorabblockierung und Einwilligungen. Benötigt WordPress ab 6.7 und PHP ab 8.1. Die Oberfläche ist auf Deutsch und lädt keine externen Schriftarten, Bibliotheken oder Telemetriedienste.

## Systeminfos

Unter **Einstellungen → Küsten Consent → Systeminfos** stehen die installierte Version, das Veröffentlichungsdatum und die Systemumgebung. WordPress fragt einmal täglich per WP-Cron und bei „Jetzt prüfen“ die öffentlichen Release-Daten bei api.github.com ab. Beim Öffnen des Tabs werden fehlende oder veraltete Daten aktualisiert. GitHub erhält dabei die IP-Adresse des Servers. Der Abruf enthält keine Besucherdaten oder Einwilligungsbelege.

Bei einer neueren stabilen Version erscheint der Hinweis „Update“ im Tab. Die Übersicht zeigt bis zu vier Punkte aus den Release Notes und verlinkt auf das Release sowie das passende Plugin-ZIP, sofern vorhanden. Ab Version 1.20.0 können berechtigte Administratoren das Update direkt mit „Update installieren“ starten. Dafür müssen WordPress-Dateiänderungen möglich sein und das Plugin im Ordner `kuesten-consent` liegen. Vor der Installation werden Release, SHA-256-Prüfsumme, Plugin-Name, Version und Systemanforderungen geprüft. Der ZIP-Download bleibt als Alternative verfügbar. Bei einem Verbindungsfehler bleibt die letzte erfolgreiche Prüfung mit Zeitangabe sichtbar.

## Version 1.20.0 für Webhosting

**Gravatar.** Unter „Dienste & Einstellungen“ erscheint für bestätigte Profilbilder auf öffentlichen Autorenseiten die Fundstelle „Öffentliches Autorenarchiv“. Bilder aus angemeldeten Sitzungen aktivieren Gravatar nicht mehr für alle Gäste.

**Jetpack Stats.** Gemeinsame Hosts von WooCommerce und Jetpack reichen für einen Eintrag im Banner nicht mehr aus. Die Erkennung prüft das Statistikskript oder ein Seitenaufrufpixel mit passenden Parametern. Die Sperrregeln bleiben aktiv.

**Dienste verwalten.** Unter „Dienste & Einstellungen“ lassen sich aktive Dienste bearbeiten und optionale Dienste deaktivieren. Sie bleiben bei erneuter Erkennung gesperrt und erscheinen erst nach Wiederaktivierung und bei aktiver Einbindung wieder im Dialog. Lokale cURL-Tests aktivieren keine Dienste mehr.

**Eigenständige Skripte.** PHP kann den mitgelieferten Schutz über `auto_prepend_file` vor dem Start eines Skripts ausführen. Die aktive Schutzautomatik verwaltet die Regeln für kvc-scripts und kvc-cron direkt im WordPress-Stamm. HTTP-Cronjobs nutzen die Regel des Zielordners. Separate CLI-Befehle stehen pro erkanntem Skript im Healthcheck bereit. Ohne WordPress-Beleg bleiben erkannte Messziele gesperrt.

**Freistehende cURL-Aufrufe.** Die Schutzautomatik prüft direkte Versandaufrufe in später geladenen regulären Plugin-Hauptdateien und über feste Ladewege erreichbaren Hilfsdateien. Im Healthcheck erscheinen die in der aktuellen Anfrage erfassten Dateien. Freie PHP-Prozesse bleiben außerhalb des WordPress-Schutzes.

**Automatische Klassenprüfung.** Der Hintergrundscan erkennt weitere cURL-Aufrufe in PHP-Klassen. Für geeignete Composer-Klassen prüft Küsten Consent das Messziel vor dem Einzelversand und beim Einreihen paralleler Aufrufe. Nach dem Update die Inhaltsanalyse abschließen lassen. Der Healthcheck unterscheidet gefundene Klassen und tatsächlich mit Prüfung geladene Klassen.

**Dynamische cURL-Ziele.** Für geprüfte Dateistände von WPForms Lite (Unirest und Stripe), MailPoet (Mixpanel) und WP-Optimize (Closure Compiler) kontrolliert die Automatik auch global angesprochene Transporte. Nach einem Update die Schutzwahl einmal speichern und den Ladestatus im Healthcheck prüfen.

**Klickmessung und direkte cURL-Aufrufe.** Independent Analytics verwendet im gefilterten Frontend einen Einwilligungscheck über WordPress. Die cURL-Automatik prüft dynamisch übergebene Messziele und kann einzelne globale Messfunktionen an WordPress-Aktionen auslassen. [Einrichtung und Grenzen](SETUP.md#klickmessung-und-direkte-aufrufe) · [Prüfbericht](PRUEFBERICHT-1.20.0.md)

**Lokale Analyse und Shop.** Independent Analytics, WPForms Analytics, Warenkorbwiederherstellung, MailPoet-Website-Tracking und Instagram-Feed werden getrennt gesteuert. Formulare, Kundenkonto und Warenkorb behalten ihre eigenen Funktionen. [Schutz und Grenzen](SETUP.md#lokale-messungen) · [Prüfbericht](PRUEFBERICHT-1.12.0.md)

**Seitenwechsel.** Eine gespeicherte Ablehnung, Zustimmung oder individuelle Auswahl gilt auf allen Seiten derselben Website im selben Browser. Neu erkannte optionale Dienste bleiben gesperrt und können über das Symbol freigegeben werden.

**WooCommerce und Cache.** Der Startschutz nimmt bekannte Shop- und Zahlungsplugins aus. Der HTML-Filter prüft externe Ressourcen weiterhin. Nach dem Update den Seiten- und CDN-Cache leeren. Küsten Consent schränkt gemeinsames HTML-Caching und Autoptimize ein. Das kann die Serverlast erhöhen.

**[Automatische Schutzwahl](SETUP.md#automatische-schutzwahl)** – Die Analyse ordnet Plugins anhand des Katalogs und von Quellcodehinweisen zu. Nach einmaliger Aktivierung im Healthcheck wählt sie für geprüfte Dateistände den Startschutz und für geeignete gemischte Komponenten die Einzelprüfung. Manuelle Regeln haben Vorrang. [Prüfbericht und offene Arbeiten](https://github.com/kuestenvybes/kuesten-consent/blob/v1.11.0/PRUEFBERICHT-1.11.0.md)

**[Direkte cURL-Aufrufe sperren](SETUP.md#direkte-curl-aufrufe-sperren)** – Im Healthcheck können Administratoren eigenständige Tracking-Plugins an eine Einwilligung binden. Für gemischte Plugins gibt es eine getrennte Einzelprüfung geeigneter Namespace-Aufrufe. Beide Optionen müssen bewusst aktiviert werden. Keine zusätzliche PHP-Erweiterung erforderlich.

**[Sperren und Wirksamkeit](SETUP.md#sperren-und-wirksamkeit)** – Unbekannte externe Ressourcen sind im geschützten Frontend standardmäßig gesperrt. Der Healthcheck testet beim Öffnen die lokalen Browserregeln und zeigt die letzten Sperren. Vor dem Einsatz externe Medien, CDN, Zahlungsfunktionen und Cache-Verhalten prüfen.

**[YouTube und Vimeo im Chrome-Test](SETUP.md#player-referenz)** zeigt im Healthcheck und Katalog die gemessenen Restlaufzeiten aus isolierten Testprofilen. Die erste Messung liegt lokal bei. Optional gleicht WordPress neue Referenzwerte von GitHub ab. Die Daten sagen nichts über individuelle Besucher aus.

**Im Browser sichtbare Domain-Cookies** zeigt die Restlaufzeit von Cookies, die für Hauptseite und Frame unter einer gemeinsamen Domain zugänglich sind. Dazu ist nach Einwilligung kein Melde-Skript im Frame nötig. Der Bericht beweist keine Urheberschaft. Cookies unabhängiger Drittanbieter bleiben isoliert. [Messverfahren und Grenzen](SETUP.md#gemeinsame-domain-cookies)

**Fremde Frames im Server-Testclient** vergleicht beim automatischen Scan die HTTP-Vorgabe mit der im cURL-Speicher des Servers gemessenen Restlaufzeit. Der vorhandene WordPress-cURL-Transport muss dafür die Cookie-Funktionen unterstützen. Die Ergebnisse beziehen sich auf den Testclient. Der Speicher des Besucherbrowsers bleibt bei nicht mitwirkenden Drittanbietern unzugänglich. [Einrichtung und Grenzen](SETUP.md#fremde-frames-im-server-testclient)

**Mitwirkende Frames** können nach Einwilligung ihre eigenen Cookie-Restlaufzeiten im Besucherbrowser melden. Die Messung läuft nach einmaliger Freigabe durch den Frame-Betreiber automatisch. Sie benötigt keine Browser-Erweiterung. Fremde Dienste ohne diese Unterstützung und Frames ohne eigenen Speicherzugriff bleiben auf die Serveranalyse beschränkt. [Einrichtung, Datenschutz und Grenzen](SETUP.md#browsermessung-in-mitwirkenden-frames)

**Healthcheck** und **Katalog & Laufzeiten** zeigen automatisch [Cookie-Vorgaben aus isolierten Frames](SETUP.md#laufzeiten-isolierter-frames). WP-Cron prüft öffentliche Frame-Dokumente, ausgewählte Unterframes und Skripte. Der Bericht unterscheidet HTTP-Vorgaben und Hinweise aus dem Quelltext. Die wirklich gespeicherte Laufzeit im fremden Besucher-Frame ist der umgebenden Seite nicht zugänglich.

**Katalog & Laufzeiten** zeigt [Messwerte für die 14 Vergleichsprofile](SETUP.md#messstatus-der-14-vergleichsprofile). Der Browser kann nach Einwilligung zugängliche Cookies direkt nach dem Schreiben auslesen. WP-Cron prüft passende öffentliche Anbieterressourcen ohne Besucher-Cookies. Der Anbieter erhält die Server-IP. Browserwerte, HTTP-Vorgaben und Vergleichswerte bleiben getrennt. Bei isolierten Frames oder fehlenden Cookie-Headern kann die tatsächliche Laufzeit unbekannt bleiben.

Unter **Katalog & Laufzeiten** stehen 81 Dienstprofile mit Erkennungsregeln und 2.301 lokale Referenzeinträge aus der [Open Cookie Database](https://github.com/jkwakman/Open-Cookie-Database) zur Verfügung. Referenzen lösen keine Sperren aus. Unbekannte Anbieter erhalten im Bereich **Dienste & Einstellungen** eine begründete Prüfpriorität und bei passenden Signalen einen Kategorievorschlag. Die Auswertung erfordert keinen externen Dienst.

Alle 55 zuvor unvollständigen Profile sind bei erkannter Einbindung ohne manuelle Laufzeitangabe auswählbar. Das Plugin nutzt 17 Anbieterangaben, 24 Einträge der Open Cookie Database und 14 weitere Vergleichswerte. Die Quellen sind im Backend verlinkt. Eindeutige lokale HTTP-Vorgaben ergänzt der tägliche Scan. Eigene Angaben haben Vorrang. Änderungen der angezeigten Speicherdauer führen zur erneuten Einwilligungsabfrage. [Automatik und Grenzen](SETUP.md#katalog-und-cookie-laufzeiten)

Der Consent Manager legt erkannte Katalogdienste mit Anbieter, Empfänger, Kategorie, Zweck, Datenschutzlink, Angaben zur Speicherdauer und passenden technischen Regeln an. **Dienste & Einstellungen → Aktive Dienste** zeigt die Quelle und den Zeitpunkt des letzten Signals. Die Angaben sind editierbare Vorlagen. Dienste mit fehlender Dauer wie ein noch unkonfigurierter Tag-Manager-Container bleiben gesperrt. Manuell eingerichtete eigene Dienste bleiben erhalten.

Die lokale Frame-Analyse läuft automatisch im täglichen WP-Cron. Sie liest öffentliche Einbettungen, wertet einfache JavaScript-Ausdrücke aus und zeigt mögliche Zielhosts getrennt von Browserbeobachtungen an. Dafür braucht sie weder ein geöffnetes Backend noch einen externen Analysedienst. Ein vollständiger Browserlauf ist damit nicht möglich. Bereits eingerichtete Cloud-Verbindungen pausieren nach diesem Update bis zur erneuten Freigabe. [Einrichtung und Grenzen](SETUP.md)

Unter **Dienste & Einstellungen** stehen bei ungeprüften Hosts die Fundquellen und Hinweise zur Einordnung. Ein Host in einer PHP-Bibliothek kann zu einer inaktiven Integration gehören. Vor einer Hostregel den tatsächlichen Einsatz und Auswirkungen auf Serveranfragen prüfen.

Bei fehlender gültiger Auswahl und vorhandenen optionalen Diensten erscheint das Cookie-Popup automatisch außerhalb der Datenschutzseite. Das Symbol öffnet es jederzeit, auch wenn nur erforderliche Funktionen vorhanden sind. Unter **Einstellungen → Küsten Consent → Dienste & Einstellungen → Symbol für Cookie-Einstellungen** lassen sich Cookie oder Schild, Farbe, Größe, Bildschirmecke und Abstände mit Vorschau einstellen. Standard ist ein 40 px großes Cookie unten links. Bei geändertem Informationsstand wird die Auswahl erneut abgefragt.

[WordPress-ZIP](https://github.com/kuestenvybes/kuesten-consent/releases/download/v1.20.0/kuesten-consent-1.20.0.zip) · [Lokale Browser-Erweiterung](https://github.com/kuestenvybes/kuesten-consent/raw/main/dist/kuesten-frame-0.7.0.zip) · [Einrichtung](SETUP.md)

## Einwilligungsregister ab 0.4.0

Unter **Einstellungen → Küsten Consent → Einwilligungsregister** sehen Administratoren die Entscheidungen dieser Website. Besucher finden ihre Beleg-ID unter **Mein letzter Beleg** im Dialog. Die Suche zeigt den Beleg und seinen direkten Nachfolger. Der Vorgänger ist verlinkt, solange er noch im Register steht. Die Verbindung endet, wenn das zugehörige Cookie gelöscht wird oder abläuft. Die ID belegt eine Browserentscheidung und identifiziert keine natürliche Person.

Beim Update wird eine eigene Tabelle mit dem WordPress-Präfix und dem Namen kvc_receipts erstellt. Bestehende Auswahlen aus 0.3.0 werden erneut abgefragt. Für den Dialog und die Berichte müssen Frontend und admin-ajax.php über denselben Ursprung erreichbar sein. Das Plugin benötigt Schreibrechte für seine Datenbanktabelle. Ohne erfolgreichen Registereintrag wird keine neue Freigabe erteilt. Bei fehlgeschlagener Übermittlung eines Widerrufs wird der lokale Verweis entfernt. Ein solcher Ausfall kann eine Lücke im Register hinterlassen.

Jede gespeicherte Entscheidung erhält eine zufällige Beleg-ID. Die Tabelle enthält den Hash des zufälligen Cookie-Verweises, den vorherigen Beleg, die Serverzeit, die Auswahl, die geänderten Freigaben, Plugin- und Informationsversion sowie eine Kopie der Dienstangaben inklusive Link zur Datenschutzerklärung. Inhalt und Änderungen der verlinkten Seite separat archivieren. IP-Adressen und User-Agent werden im Register nicht erfasst. Der allgemeine Healthcheck-Export enthält keine Einzelbelege.

Unter **Dienste & Einstellungen → Website-Einstellungen → Belege aufbewahren** sind 1 bis 3650 Tage wählbar. Standard sind 365 Tage ab der jeweiligen Entscheidung. Eine Änderung gilt auch für vorhandene Belege und löst eine neue Auswahl aus. Die Gültigkeit der Browserauswahl ist auf den kürzeren Zeitraum aus Belegfrist und 180 Tagen begrenzt. Bereits gelöschte Belege lassen sich durch Verlängern der Frist nicht zurückholen. WP-Cron löscht ältere Einträge im täglichen Lauf. Den Zeitraum mit der eigenen Nachweis- und Löschpraxis abgleichen und die Datenschutzerklärung aktualisieren. Bei Ausfall des Zeitplans verzögert sich die Bereinigung.

## Browser- und Servererkennung

Das lokal geladene Laufzeitskript prüft nach seinem Start typische URL-Zuweisungen für Skripte, Bilder, Frames und weitere Ressourcen sowie fetch, XMLHttpRequest und sendBeacon. Passende gesperrte Ressourcen werden vor der Anfrage abgefangen. PerformanceObserver erkennt weitere Ressourcen erst nach dem Abruf. Bei dynamisch neu erkannten Diensten aktualisiert ein Neuladen die Auswahl. Abweichende Ladeverfahren, Browser-Erweiterungen, isolierte Frames und Optimierungsplugins können die Erkennung beeinflussen. Das Laufzeitskript von verzögertem Laden ausnehmen.

Clientberichte übermitteln bis zu 40 Host- und Dienstkombinationen pro Dokument an die eigene WordPress-Installation. Sie sind unbestätigte Hinweise und können manipuliert werden. Der Healthcheck führt pro Kanal bis zu 100 Hosts. Die Erkennung speichert Hostnamen, Katalogzuordnungen und Zeitpunkte. Der Browser überträgt für passende Regeln deren bereits konfigurierte Host- und Pfadvorgabe. Individuelle Anfragepfade und Abfrageparameter bleiben lokal. Auch Hostnamen können personenbezogene Bestandteile enthalten. Unbekannte Ziele werden zur Prüfung angezeigt. Eine eigene Regel unter **Dienste & Einstellungen** wirkt auch auf passende Aufrufe der WordPress-HTTP-API.

Der Serverfilter prüft ab plugins_loaded ausgehende WordPress-HTTP-API-Aufrufe über pre_http_request. Er berücksichtigt typische Google-Analytics-Messpfade, Meta Conversions API, TikTok Events API und Matomo. Erkannte Messendpunkte werden ohne zugeordnete Einwilligung mit WP_Error abgebrochen, auch in Hintergrundjobs ohne Besuchercookie. Bei geteilten API-Hosts möglichst enge Pfadregeln wählen. Direkte cURL-Aufrufe außerhalb der eingerichteten Sperren, andere HTTP-Clients und externe Trackingserver brauchen gesonderte Integrationen.

## Erweiterte Erkennung

- **Direkte cURL-Aufrufe** werden bei der manuellen und täglichen Inhaltsanalyse als Quellcode-Hinweise in aktiven Plugins und Themes erfasst. Der Scanner verwendet PHP-Tokenizer und listet bis zu 40 Fundstellen je Komponente mit relativer Datei und Zeile. Er berücksichtigt einfache Funktionsaliase und Variablen sowie erkennbare HTTP-Hosts aus curl_init und CURLOPT_URL. Er führt den untersuchten Code nicht aus. Zusammengesetzte URLs, dynamische Funktionsnamen und ungenutzte Bibliotheken können zu fehlenden oder zusätzlichen Hinweisen führen. Pro Komponente gelten Grenzen von 10.000 Einträgen, 2.500 PHP-Dateien und rund 24 MB. Einzeldateien über 1 MiB und verschachtelte symbolische Links werden übersprungen.
- **Laufzeitbeobachtung** erfasst den WordPress-cURL-Transport mit Standard-Hooks. Für direkte PHP-Aufrufe gibt es zwei Adapter. Die optionalen PHP-Erweiterungen kvc_curl und OpenTelemetry können direkte Aufrufe automatisch beobachten. Der Healthcheck zeigt den Zustand an. Direkte cURL-Integrationen prüfen die Auswahl vor dem Versand über die PHP-Funktion allowed. [Einrichtung und Grenzen](SETUP.md)
- **Externe Messserver** werden zusätzlich an charakteristischen Pfaden erkannt. Ein auf eine eigene Domain geleiteter Analytics-Aufruf mit passendem collect-Pfad und G-Messkennung wird Analytics zugeordnet. Uneindeutige Messpfade erscheinen als Hinweise zur Prüfung. Erfasst wird das sichtbare Ziel. Die weitere Übermittlung hinter einem Proxy ist nur dort überprüfbar.
- **Isolierte Frames** werden im HTML und beim dynamischen Einfügen anhand ihrer Zieladresse erkannt. Der Inhalts-Scan prüft freigegebene HTTPS-Dokumente auf statische Ressourcen. Die optionale lokale Browser-Erweiterung liest Ressourcen innerhalb der Frames aus und meldet die Hostpaare automatisch. Für geplante Scans steht zusätzlich der Chromium-Worker bereit. Die zusätzliche HAR-Auswertung bleibt optional. [Einrichtung und Grenzen](SETUP.md)

## Healthcheck und Verlauf

Unter **Einstellungen → Küsten Consent** zeigt der Healthcheck 14 technische Prüfungen. Die Inhaltsanalyse läuft täglich über WP-Cron und lässt sich manuell starten. Der erste Lauf ist eine Minute nach der Initialisierung fällig. Bei deaktiviertem WP-Cron braucht es einen externen Zeitplan oder den manuellen Start. Der Scanner untersucht je Paket zehn veröffentlichte, ungeschützte Inhalte öffentlicher Beitragstypen, ausgenommen Anhänge. Shortcodes, externe Skripte und Interaktionen werden dabei nicht ausgeführt.

Der Verlauf vergleicht die letzten 30 abgeschlossenen Inhaltsscans. Die Diensteliste sammelt zusätzlich Treffer aus dem ausgelieferten Frontend und Plugin-Hinweise. Bei entfernten Diensten die gesammelten Beobachtungen unter **Dienste & Einstellungen** leeren und erneut scannen. Der JSON-Bericht enthält technische Prüfungen, Dienstkonfigurationen, Inventar und Verlauf. Er dient zur technischen Dokumentation. Pro Inventartyp bleiben bis zu 100 Einträge gespeichert. Cookie-Werte werden nicht im Inventar abgelegt.

Unter **Dienste & Einstellungen** lässt sich die Datenlöschung pro Website einschalten und speichern. Standardmäßig bleiben die Daten erhalten. Beim Löschen über WordPress entfernt der aktivierte Schalter die Plugin-Optionen samt Regeln, Inventar, Verlauf, Arbeitsstand und der lokalen Belegtabelle. Die Deaktivierung stoppt geplante Aufgaben. Cookies auf Besuchergeräten laufen separat ab. Bereits exportierte Dateien und Sicherungen liegen außerhalb der WordPress-Deinstallation.

## Einrichtung

1. ZIP unter **Plugins → Installieren → Plugin hochladen** installieren und aktivieren. Vorhandene Consent-Plugins auf der Testinstallation deaktivieren, damit nur ein Banner und ein Regelsatz greifen.
2. In einem frischen, ausgeloggten Browser Startseite, Beiträge, Landingpages, Kontakt, Shop und Checkout aufrufen. Unter **Einstellungen → Küsten Consent** erscheinen Beobachtungen aus dem tatsächlich generierten Frontend sowie Hinweise auf passende aktive Plugins. Die Erkennung erfolgt während der Seitenaufrufe und benötigt keinen externen Scanner.
3. Ungeprüfte Hosts sowie Browser-Netzwerk, Cookies und weiteren Browserspeicher prüfen. Für optionale Einbindungen ohne Katalogregel einen eigenen Dienst anlegen. Erkannte Katalogdienste stehen mit ihren voreingestellten Angaben direkt zur Auswahl. Prüfe in den aufklappbaren Dienstkarten die Angaben gegen deine konkrete Einbindung und korrigiere Abweichungen. Google Tag Manager bleibt bis zur Einrichtung seiner Container-Angaben gesperrt, weil seine nachgeladenen Tags die tatsächliche Verarbeitung bestimmen.
4. Eine veröffentlichte Datenschutzerklärung verknüpfen. Bei Änderungen der dort beschriebenen Verarbeitung den Informationsstand im Plugin erhöhen. Neue oder geänderte Angaben lösen eine erneute Auswahl aus. Der Browser hält für bis zu 180 Tage einen zufälligen Verweis auf die Auswahl. Das ist die Voreinstellung dieses Plugins.
5. Die Testmatrix unten auf der Zielinstallation durchgehen. HTML-Seitencaches und CDN-HTML-Caches müssen die WordPress-Antwort mit der Auswahl pro Browser erzeugen lassen. Vorhandene HTML-Cacheeinträge nach der Aktivierung leeren. Dieses Plugin sendet für reguläre HTML-Seiten auf seiner WordPress-Ausführungsebene `Cache-Control: private, no-store`. Caches vor WordPress müssen separat konfiguriert werden.

Der dauerhaft sichtbare Schalter **Datenschutzeinstellungen** ermöglicht Widerruf und Änderung. Der Shortcode `[kuesten_consent]` setzt einen zusätzlichen Schalter in einen Shortcode-Block, etwa im Footer.

## Eigene Dienste und Katalogdetails

Erkannte Katalogdienste werden über ihre Formularfelder bearbeitet. Über „Dienst hinzufügen“ oder „Als Dienst einrichten“ öffnet sich der Regeleditor. Ohne JavaScript steht ein JSON-Feld zur Verfügung. Namen, Zwecke, Empfänger und Zeitangaben sind Muster und müssen zur konkreten Einbindung passen.

```json
[
  {
    "id": "videodienst",
    "name": "Videodienst",
    "category": "Externe Medien",
    "provider": "Beispiel GmbH",
    "purpose": "Videos auf Produktseiten anzeigen",
    "duration": "Sitzungscookie bis zum Schließen des Browsers",
    "recipients": "Beispiel GmbH",
    "privacy": "https://video.example.com/datenschutz",
    "hosts": ["video.example.com/embed"],
    "cookies": ["videodienst_session"]
  }
]
```

- Optionale Hostregeln treffen den Host und seine Subdomains. Ein Pfad schränkt die Regel auf den Pfad und darunterliegende Pfadsegmente ein. `cookies` beschreibt bekannte optionale First-Party-Cookies. Ein abschließendes `*` erlaubt ein Präfixmuster. Wähle enge Präfixe.
- Kategorie **Erforderlich** erzeugt eine Ausnahme für einen **exakten** Host und Pfad. Trage unter `purpose` ein, welcher ausdrücklich gewünschte Vorgang die Ressource unbedingt benötigt. Solche Ausnahmen setzen keine eigenen Cookie-Regeln. Bei Bedarf die Ausnahme für den konkreten Vorgang bereits in der Integration begrenzen.
- Vorhandene WordPress-Anmelde-, Passwortschutz-, WooCommerce-Sitzungs- und Warenkorbcookies werden von der Cookie-Filterung ausgenommen. WooCommerce-Bestellzuordnung hat eine eigene optionale Regel. Weitere WooCommerce-Funktionen und ihre tatsächliche Cookie-Nutzung müssen separat geprüft werden.
- Für HTML-Einbindungen mit lokalem oder abweichendem Skriptpfad kann am unterstützten Ressourcentag `data-kvc-requires="videodienst"` gesetzt werden. Mehrere IDs können durch Leerzeichen getrennt werden. Eigene PHP-Integrationen können `function_exists('Kueste\Consent\allowed') && \Kueste\Consent\allowed('videodienst')` prüfen, bevor sie optionale Skripte oder Cookies auslösen.

## Abdeckung

Der Katalog enthält Regeln für Google Analytics, Google Tag Manager, Google Ads, Meta Pixel, Matomo, Microsoft Clarity, Hotjar, TikTok Pixel, YouTube, Vimeo, Google Maps, Google Fonts, Gravatar, Instagram-Medien, WordPress-Emojis und WooCommerce-Bestellzuordnung. Die HTML-Prüfung arbeitet vor dem Rendern im Browser. Sie berücksichtigt bekannte Skripte, Inline-Signaturen, Einbettungen, Pixel und Ressourcenhinweise. Eine zweite Prüfung berücksichtigt zu blockierten WordPress-Skripten gehörende Inline-Skripte. Bei einem Widerruf wird die Seite neu geladen und ein Teil bekannter eigener Cookies für die Pfade `/` und den WordPress-Frontendpfad gelöscht.

Der Scanner sammelt Dienst-IDs und maximal 100 Hostnamen pro Kanal. Die Aktivitätsübersicht berücksichtigt bis zu 200 Hosts. Diese Liste enthält auch Hinweise aus Inline-Code und kann Fehlalarme enthalten. Unbekannte externe Ressourcen werden im geschützten Frontend bis zur Zuordnung gesperrt. Server-APIs ohne eindeutige Zuordnung bleiben verfügbar. Für native Netzwerkclients außerhalb der WordPress-HTTP-API, Drittanbieter-Frames, Worker, HTTP-Early-Hints außerhalb von PHP und vorgeschaltete Caches sind eigene Prüfungen erforderlich. GTM-Container müssen intern so konfiguriert sein, dass jedes nachgeladene Tag seine eigene zweckbezogene Freigabe respektiert. Der Schalter für den Container allein trennt keine darin enthaltenen Tags. Fremde Cookies, abweichende Cookie-Domains und -Pfade sowie Local Storage von Dritten können beim Widerruf nicht von diesem Plugin pauschal gelöscht werden.

## Rechtsgrundlagen und Nachweis

- Art. 5 Abs. 3 ePrivacy-Richtlinie und in Deutschland § 25 TDDDG verlangen für optionale Zugriffe auf die Endeinrichtung eine vorherige Einwilligung. Die Ausnahme für einen ausdrücklich gewünschten Dienst setzt unbedingte Erforderlichkeit voraus. Die anschließende Verarbeitung personenbezogener Daten ist gesondert nach der DSGVO zu beurteilen. [ePrivacy-Richtlinie](https://eur-lex.europa.eu/legal-content/DE/TXT/?uri=CELEX%3A02002L0058-20091219) · [§ 25 TDDDG](https://www.gesetze-im-internet.de/ttdsg/__25.html) · [EDPB zum technischen Anwendungsbereich](https://www.edpb.europa.eu/documents/guideline/guidelines-22023-on-technical-scope-of-art-53-of-eprivacy-directive_en)
- Der Dialog enthält gleichwertige Schaltflächen für Ablehnung und Zustimmung, keine vorausgewählten optionalen Einwilligungen und einen dauerhaften Einstieg für Änderungen. Vor der Freigabe sind verständliche Zweck-, Empfänger- und Laufzeitangaben zur konkreten Einbindung erforderlich. [Art. 4 Nr. 11 und Art. 7 DSGVO](https://eur-lex.europa.eu/legal-content/DE/TXT/?uri=CELEX%3A32016R0679) · [EuGH, Planet49](https://eur-lex.europa.eu/legal-content/DE/TXT/?uri=CELEX%3A62017CJ0673) · [EDPB Cookie Banner Taskforce](https://www.edpb.europa.eu/system/files/documents/2023-01/edpb_20230118_report_cookie_banner_taskforce_en.pdf)
- Die Website speichert Zeitpunkt, Informationsstand, Dienstangaben und Entscheidung im zentralen Register. Für Art. 7 Abs. 1 DSGVO muss der Verantwortliche seine konkrete Nachweisführung (einschließlich der angezeigten Informationsstände und gegebenenfalls individueller Nachweise) festlegen.
- Der Digital Omnibus wird unter 2025/0360/COD als Gesetzgebungsvorschlag geführt. [EU-Gesetzgebungsverfahren](https://eur-lex.europa.eu/procedure/EN/2025_360)

## Testmatrix für die Zielinstallation

| Zustand | Erwartung |
| --- | --- |
| Erstbesuch, noch keine Auswahl | Bekannte optionale Ressourcen fehlen in Netzwerkanfragen und speichern keine Cookies. |
| Alles ablehnen oder Dialog schließen | Optionale Dienste bleiben gesperrt. Ablehnung bleibt nach dem Neuladen gespeichert. |
| Eine Auswahl speichern | Nur die für diesen Dienst vorgesehenen Ressourcen werden freigegeben. |
| Einwilligung widerrufen | Auf dem neu geladenen Dokument werden widerrufene Dienste nicht geladen. Bekannte abdeckbare First-Party-Cookies werden entfernt. |
| Anmeldung, Warenkorb, Checkout, Zahlung | Die ausdrücklich genutzten Funktionen bleiben ohne optionale Zustimmung nutzbar. |
| Neue Einbindung, wechselnde Formulare, Consent über Cache/CDN, Desktop und Mobilgeräte | Tatsächliche Netzwerkanfragen und Speicherzugriffe entsprechen der Auswahl. Datenschutzerklärung und Schalter bleiben erreichbar. |


## Quellen zu ausgewählten Katalogwerten

Die Angaben im Katalog beziehen sich auf typische Browser-Speichertechniken. Die tatsächlich eingesetzten Cookies, Speicherwerte und die Aufbewahrung verarbeiteter Daten hängen von der jeweiligen Einbindung ab.

- [Google-Dienste und Cookie-Nutzung](https://policies.google.com/technologies/cookies?hl=de) · [Google Analytics, Konfigurationsreferenz](https://developers.google.com/analytics/devguides/collection/ga4/reference/config) · [Google Fonts FAQ](https://developers.google.com/fonts/faq/privacy)
- [Matomo Cookie-Laufzeiten](https://matomo.org/faq/general/faq_146/) · [Microsoft Clarity Cookie-Liste](https://learn.microsoft.com/en-gb/clarity/setup-and-installation/cookie-list) · [Hotjar Cookie-Dokumentation](https://docs.contentsquare.com/en/web/cookies)
- [TikTok Pixel Cookies](https://ads.tiktok.com/resources/help/article/using-cookies-with-tiktok-pixel) · [Vimeo Player Cookies](https://help.vimeo.com/hc/en-us/articles/26080940921361-Vimeo-Player-Cookies) · [WooCommerce Bestellzuordnung](https://woocommerce.com/document/order-attribution-tracking/)

- [Gravatar-Bildabruf](https://docs.gravatar.com/sdk/images/) und [Automattic Datenschutz](https://automattic.com/privacy/)
- [WordPress.org Datenschutz](https://wordpress.org/about/privacy/) und [Emoji-Ressourcen](https://lists.wordpress.org/pipermail/wp-meta/2025-May/061397.html)
- [Instagram Datenschutz](https://privacycenter.instagram.com/policy/)


## Datengrundlage für 1.1.0

Für die Standard-Webanalyse wurden die Anbieterhinweise von [Plausible](https://plausible.io/data-policy), [Fathom](https://usefathom.com/features), [Simple Analytics](https://www.simpleanalytics.com/gdpr-compliance) und [Umami](https://umami.is/) berücksichtigt. Die [Cookie-Übersicht von HubSpot](https://knowledge.hubspot.com/privacy-and-consent/what-cookies-does-hubspot-set-in-a-visitor-s-browser) liefert die Vorgaben für das Tracking-Profil. Anbieterangaben können von Referenzdaten und lokalen Messungen abweichen.

Der lokale Auszug in data/cookies.json ist separat unter Apache 2.0 lizenziert. Herkunft, Revision und Änderungen stehen in [data/NOTICE.txt](data/NOTICE.txt). Mit dem dort genannten CSV-Stand lässt er sich über `python3 tools/cookies.py open-cookie-database.csv` im Repository neu erstellen. Auf dem Webhosting ist dafür kein Python erforderlich.
