## Schutz für lokale Analysen und WooCommerce

- Fünf neue Profile für Independent Analytics, WPForms Analytics, Warenkorbwiederherstellung, MailPoet-Website-Tracking und Instagram-Feed. Der Katalog umfasst jetzt 81 Profile.
- Browser- und WordPress-Regeln kontrollieren bekannte lokale Messwege, AJAX-Speicheraktionen und REST-Anfragen. Formulare und Shopfunktionen bleiben getrennt steuerbar.
- Der Healthcheck zeigt aktive Funktionen, beobachtete Sperren, simulierte Entscheidungen und offene Scanlücken. Unvollständige Komponenten werden automatisch nachgeprüft.

**Geprüft** im Shared Webhosting mit Ablehnung, Freigabe, individueller Auswahl und Widerruf. Die drei zuvor auffälligen Messwege von Independent Analytics, WPForms und CartFlows wurden bei direkter Anfrage ohne Freigabe mit HTTP 403 abgewiesen. Die eigenständige Klickdatei außerhalb von WordPress bleibt serverseitig eine Ausnahme.

**Installation** über die Datei `kuesten-consent-1.12.0.zip`. Seiten- und CDN-Cache leeren. Neue optionale Dienste bleiben bis zur Freigabe gesperrt. Beim Instagram-Feed sind API und externe Medien getrennt freizugeben.

[Prüfbericht und Grenzen](https://github.com/kuestenvybes/kuesten-consent/blob/v1.12.0/PRUEFBERICHT-1.12.0.md) · [Einrichtung](https://github.com/kuestenvybes/kuesten-consent/blob/v1.12.0/SETUP.md#lokale-messungen)
