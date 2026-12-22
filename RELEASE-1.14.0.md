## Dynamische cURL-Ziele in gemischten Plugins

Die automatische Schutzwahl prüft bekannte Messziele vor dem Versand in geprüften Versionen von WPForms Lite (Unirest und Stripe), MailPoet (Mixpanel) und WP-Optimize (Closure Compiler). Der PHP-Lesefilter benötigt keine zusätzliche Installation und belässt die Fremddateien unverändert.

**Update** – Die angehängte Datei `kuesten-consent-1.14.0.zip` installieren, den Seiten-Cache leeren und im Healthcheck die automatische Schutzwahl einmal speichern. Bei passender MailPoet-Datei erhält Küsten Consent die erste Position unter den regulären Plugins. Bestehende Serversperren für die IA-Klickdatei beibehalten.

**Prüfergebnis** – 36 erwartete Ergebnisse im kontrollierten Test auf einem Shared-Webhosting-Server und jeweils 31 bestandene lokale Browserprüfungen in drei Browsern. Der Closure Compiler wurde im Test explizit geladen. Der Prüfbericht beschreibt die Testbedingungen und Grenzen.

Die Zielprüfung deckt keine beliebigen globalen PHP-Aufrufe oder Weiterleitungen ab. Bei geänderten Plugins und abweichenden Ladern den Status im Healthcheck kontrollieren.
