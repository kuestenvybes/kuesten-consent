# Prüfung der Jetpack-Stats-Erkennung

Alle 21 PHP-Testdateien liefen auf einer isolierten WordPress-Installation erfolgreich durch. Der Regressionstest `tests/jetpack.php` prüft alte Beobachtungen, Server- und cURL-Signale, WooCommerce-Pixel, Ressourcentipps, eingebettete Skripte und AMP-Pixel.

## Abgleich mit WooCommerce 11.4.1

Die geänderten PHP-Funktionen liefen separat im Arbeitsspeicher von WP-CLI mit dem vorhandenen Datenbestand. Schreibvorgänge für das Testinventar wurden abgefangen. Die aktive Installation blieb auf 1.18.1.

- Von acht Einträgen entfiel ausschließlich der bisher allein serverseitig beobachtete Jetpack-Eintrag.
- Die HTTP-Prüfung verweigerte ohne Zustimmung vier simulierte Ziele mit `kvc_no_consent`. Keines aktivierte Jetpack Stats.
- Eine HTML-Probe mit WooCommerce-Pixel blieb gesperrt und ohne Eintrag. Ein eingebettetes Jetpack-Statistikskript blieb gesperrt und wurde als Dienst erkannt.
- Chrome lud die neue Laufzeitprüfung für Startseite, Shop und Kontaktseite über eine lokale Ersetzung. Es gab keine regulären Jetpack-Treffer. Drei simulierte unspezifische Aufrufe aktivierten den Dienst nicht. Beide positiven Proben wurden erkannt. Kein Testaufruf erreichte die externen Hosts.

Die positiven Tests nutzten synthetische Ressourcen nach dem [Jetpack-Referenzcode](https://github.com/Automattic/jetpack-stats/blob/trunk/src/class-tracking-pixel.php). Eine aktive Jetpack-Installation wurde auf der geprüften Website nicht nachgewiesen. Individuelle Proxys oder umbenannte Skripte können von den erkannten Mustern abweichen.
