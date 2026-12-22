# Prüfung des cURL-Schutzes in 1.10.0

**Entscheidung** – Die getestete Automatik ist für einen kontrollierten Einsatz auf WordPress-Einzelinstallationen bereit. Die allgemeine Absicherung beliebiger Fremdplugins ist offen. Eine produktive Shopfreigabe lässt sich aus dieser Testumgebung nicht ableiten.

## Beobachtungen

Die Testumgebung bestand aus einer lokalen WordPress-Installation mit PHP 8.3, Chrome und einem getrennten lokalen HTTP-Empfänger. Die Autorisierung des Startschutzes wurde in einem WP-CLI-Testprozess für den exakten Dateistand eines synthetischen Testplugins ergänzt. Im ausgelieferten Plugin gibt es keine Testfreigaben. Die Schutzarten wurden nach dem Scan ohne manuelle Einzelzuordnung ausgewählt.

| Szenario | Eingänge am Testserver |
| --- | ---: |
| Vor der Auswahl | 0 |
| Ablehnung und anschließendes Neuladen | jeweils 0 |
| Nur YouTube erlaubt | 0 |
| Analytics erlaubt und erneutes Laden | jeweils 3 |
| Widerruf und erneutes Laden | jeweils 0 |
| Gemischtes Plugin bei Ablehnung | 1 Kontrollaufruf, 0 Matomo-Aufrufe |

Die drei positiven Eingänge waren ein globaler Einzelaufruf, ein Aufruf im Namespace und ein Multi-Aufruf. Die Anfrage zum Speichern des Widerrufs wurde ebenfalls mit dem Testplugin geprüft. Die übrigen Browserprüfungen fingen externe Anfragen vor Übermittlung ab. Im lokalen Healthcheck bestanden alle sieben Tests.

**Statische Gegenprobe.** Die PHP-Dateien aus den Paketen [GA Google Analytics](https://wordpress.org/plugins/ga-google-analytics/) 20261112 und [Hotjar](https://wordpress.org/plugins/hotjar/) 1.0.16 ergaben den Startschutz. [Microsoft Clarity](https://wordpress.org/plugins/microsoft-clarity/) 0.10.44 blieb zur Prüfung offen. In dessen Quellcode finden sich zusätzlich Integrationen für Brand Agent. Die Originalpakete wurden weder aktiviert noch funktional abgenommen. Die Tests für einen Shop-Connector, unbekannte Versionen, unvollständige Scans, Abhängigkeiten und geteilte Namespaces ergaben keine automatische Vollsperre. Zahlungs- und Bestellpfade wurden im Regeltest von den Messpfaden unterschieden.

## Offene Arbeiten nach Priorität

1. **Vor Shop-Freigabe erforderlich.** Auf einer Testkopie im Shared Webhosting mit den tatsächlich installierten Plugins, Cache und externen Zahlungsarten Anmeldung, Warenkorb, Bestellabschluss, Zahlungsrückkehr, Webhooks, Mail und Cron ohne Consent und nach Widerruf prüfen. Externe Ressourcen können bereits durch die Browser-Richtlinie gesperrt sein. Die Tests mit synthetischen Kontrollpfaden belegen keine echte Zahlung.
2. **Bei offenen Messpfaden erforderlich.** Bei unbekannten globalen oder parallelen Aufrufen in gemischten Plugins den Versand in der jeweiligen Integration an die Einwilligung binden. Wenn ein reales Trackingziel trotz Ablehnung erreicht wird, diese Trackingfunktion bis zur Behebung deaktivieren. Die Einzelprüfung sieht das anfängliche Ziel, keine nachgelagerten Proxy- oder Weiterleitungsziele.
3. **Vor breitem Rollout erforderlich.** Weitere Plugin-Versionen mit Funktionstests qualifizieren und die Zuordnungen nach Updates kontrollieren. Neue oder geänderte PHP-Dateistände erhalten keinen automatischen Startschutz. Bis zum nächsten vollständigen Scan kann eine Schutzlücke auftreten. Undeklarierte Abhängigkeiten lassen sich nicht sicher aus einem Pluginheader ableiten.
4. **Weiterer Ausbau.** Automatisierte Abnahme mit echten Plugin-Paketen auf mehreren PHP- und WordPress-Versionen sowie in Firefox und Safari. Große Installationen und gemeinsam genutzte Namespace-Bibliotheken gesondert testen.

Die vorhandene Absicherung benötigt keine zusätzliche PHP-Erweiterung. Eine lückenlose Kontrolle aller PHP-Netzwerkclients und ein Nachweis rechtlicher Konformität sind damit nicht gegeben.
