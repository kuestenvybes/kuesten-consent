# Küsten Consent 1.18.1 – Dienstverwaltung und Matomo-Erkennung

Auf der geprüften Installation war der einzige Matomo-Aktivitätsnachweis ein cURL-Testfund. Der lokale Empfänger war unter 127.0.0.1 erfasst. Kein installiertes Matomo-Plugin und kein Matomo-Fund in den letzten vier Inhaltsscans. Der lokale Testeintrag wurde gezielt entfernt. Andere Beobachtungen und Einwilligungsbelege blieben erhalten.

## Ergebnisse

- Im öffentlichen Browserlauf zeigten Startseite, Shop, Konto, Warenkorb, Kontakt, Newsletter und Instagram-Seite jeweils sieben optionale Dienste. Matomo erschien in keinem der Dialoge. Bei diesen Aufrufen wurde keine Matomo- oder Piwik-Anfrage beobachtet. Alle sieben Seiten lieferten HTTP 200.
- Der lokale Admin-Browsertest bestätigte das Bearbeiten, Speichern, Deaktivieren und Wiederaktivieren eines Dienstes. Der deaktivierte Dienst verschwand aus dem Dialog und sein eingebetteter Inhalt blieb gesperrt. Die frühere Freigabe wurde anschließend nicht wieder übernommen.
- Die PHP-Tests prüften Loopback-Ziele einschließlich IPv6, einen externen Matomo-Testpfad, erneute Erkennung nach Deaktivierung und den Erhalt unabhängiger Freigaben.
- In Chromium, WebKit und Firefox bestanden jeweils 31 lokale Browserprüfungen.

Die öffentliche Stichprobe deckt nur die geprüften Seitenaufrufe ab. Die neue Erkennung verhindert künftige Loopback-Fehlfunde. Bestehende Belege und Beobachtungen werden beim Update nicht pauschal gelöscht.
