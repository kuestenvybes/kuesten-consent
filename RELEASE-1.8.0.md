# Küsten Consent 1.8.0

**Verhaltensänderung beim Update** – Unbekannte externe Ressourcen werden im geschützten Frontend standardmäßig gesperrt, auch nach „Alles akzeptieren“. Die Freigabe gilt für die angebotenen Dienste. Vor dem Live-Einsatz externe Bilder, Schriften, CDN, Formulare und Zahlungsabläufe auf einer Testinstallation prüfen. Eigene Regeln möglichst eng fassen. Die Versionsänderung löst eine neue Einwilligungsabfrage aus.

## Neu

- Einwilligungsabhängige Content Security Policy und Filter für dynamische HTML-Fragmente, srcset, Medien, Worker, WebSockets und EventSource.
- Bekannte optionale First-Party-Cookies werden vor dem Schreiben über document.cookie und die Cookie Store API geprüft. Löschungen und geschützte WordPress- und Warenkorbcookies bleiben möglich.
- Beim Widerruf schränkt die Seite vor dem Speichern die Laufzeitregeln ein, stoppt erfasste Verbindungen und entfernt gesperrte Frames. Nach dem Speichern werden weitere erreichbare Tabs über BroadcastChannel aktualisiert.
- Zusätzliche Regeln für die WordPress-HTTP-API einschließlich Weiterleitungen und den integrierten cURL-Einzeladapter.
- Healthcheck mit automatischem lokalem Browser-Selbsttest und Sperrprotokoll nach Dienst und Kanal.

## Prüfung und Grenzen

Im lokalen WordPress-Test mit Chrome gab es vor der Auswahl, nach Ablehnung, nach erneutem Laden und nach Widerruf keine externen Anfrageversuche in der Testmatrix. Bei alleiniger YouTube-Freigabe wurden beide YouTube-Einbettungen angefordert. Die Freigabe aller angebotenen Dienste aktivierte auch die Analytics-Kontrollfälle. Die Testumgebung fing Drittanbieteranfragen vor der Übertragung ab.

Direkte PHP-Aufrufe fremder Plugins außerhalb der kontrollierten Schnittstellen, interne Vorgänge in zugelassenen fremden Frames und bereits übertragene Daten liegen außerhalb der Sperre. Der Test ersetzt keine Überprüfung der konkreten Website.

**Update** – kuesten-consent-1.8.0.zip in WordPress hochladen, vorhandene Version ersetzen und Caches leeren. HTML und Richtlinien dürfen nicht zwischen verschiedenen Einwilligungen geteilt werden.

[Konfiguration und Testanleitung](https://github.com/kuestenvybes/kuesten-consent/blob/v1.8.0/SETUP.md#sperren-und-wirksamkeit)
