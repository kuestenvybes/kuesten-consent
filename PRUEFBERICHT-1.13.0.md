# Küsten Consent 1.13.0 · Prüfbericht

## Independent Analytics

Auf einer WordPress-Installation bei einem Shared Webhoster war die eigenständige Klickdatei durch den Webserver bereits vor dem Update gesperrt. Dieser Schutz blieb erhalten. Der neue Klickweg verwendet WordPress-AJAX. Eine zunächst getestete REST-Variante kollidierte nach Freigabe mit einem REST-Schutzplugin und wurde vor Veröffentlichung ersetzt.

Ein frisches Chrome-Profil prüfte die Produktionsseite mit leeren JSON-Objekten. Es wurden keine Klickdaten übermittelt. Der Test kontrollierte zusätzlich die Umschreibung der eingebetteten URL und den Ausführungszustand des Analytics-Skripts.

| Auswahl | Ursprüngliche Datei | Neue AJAX-Aktion | Skript |
|---|---|---|---|
| Keine Entscheidung | 403 | 403 | Inaktiv |
| Ablehnung | 403 | 403 | Inaktiv |
| Nur Independent Analytics | 403 | 422 | Aktiv |
| Wechsel zum Shop | 403 | 422 | Aktiv |
| Widerruf | 403 | 403 | Inaktiv |

403 an der AJAX-Aktion meldete eine fehlende Einwilligung. 422 bestätigte, dass der Einwilligungstest passiert war und die Klickdaten fehlten. Die installierte kostenlose Ausgabe von Independent Analytics 2.18.0 speichert über die eigenständige Datei keine Klicks. Die Speicherung mit einer Pro-Lizenz wurde nicht getestet.

## Direkte cURL-Aufrufe

Die automatische Schutzwahl wurde in der getesteten Installation aktiviert. Sechs Namespaces wurden registriert. Keine vollständige Pluginsperre wurde eingerichtet. In einem WordPress-CLI-Prozess ohne gültigen Einwilligungsbeleg wurden die installierte Blocksy-Transportklasse und eine isolierte Testfunktion mit explizitem globalem cURL-Aufruf gegen einen temporären Loopback-Empfänger auf demselben Hostingkonto getestet. Die globale Testfunktion wurde für den Versuch direkt der Callback-Prüfung übergeben. Die automatische Zuordnung wurde separat mit lokalen Testplugins geprüft.

| Aufruf | Messziel beim Empfänger | Funktionales Kontrollziel beim Empfänger |
|---|---:|---:|
| Blocksy mit dynamischer URL | 0 | 1 |
| Globale Testfunktion mit festem Ziel | 0 | 1 |

Das synthetische Messziel war ein lokaler Matomo-Pfad. Es gibt daraus keinen Hinweis auf eine tatsächliche Matomo-Installation. Startseite, Kontakt, Newsletter, Instagram, Shop, Warenkorb und Kundenkonto lieferten anschließend die geschützte Ausgabe. Alle 52 Paketdateien wurden mit der Installation verglichen. Eine Zahlung oder Bestellung wurde nicht ausgelöst.

## Lokale Tests

Die PHP-Testreihe und je 31 Browserprüfungen in Chrome, Firefox und WebKit bestanden. In der separaten WordPress-Testinstallation prüfte tests/direct.mjs die drei Varianten Einzelaufruf im Namespace, paralleler Aufruf und globale Messfunktion. Bei fehlender Auswahl, Ablehnung, alleiniger Freigabe von Independent Analytics und Widerruf erreichten keine der drei Messanfragen den Empfänger. Bei vollständiger Zustimmung erreichten ihn drei. Alle drei Kontrollanfragen wurden in jeder Phase zugestellt.

## Grenzen

Die automatische Einzelprüfung erfasst unterstützte Aufrufe in eindeutigen Namespaces. Bei globalem cURL greifen der Startschutz für zugeordnete Plugins und die Erkennung isolierter Messfunktionen. Dynamische globale Aufrufe in gemischten Funktionen, frühe Bindungen, Weiterleitungen und unabhängige Prozesse bleiben außerhalb einer universellen Kontrolle. Ein vollständiger Schutz beliebiger PHP-Netzwerkclients erfordert Eingriffe an der Quelle oder eine kontrollierte Serverumgebung. Die ursprüngliche Klickdatei benötigt auf anderen Installationen eine eigene Webserversperre.
