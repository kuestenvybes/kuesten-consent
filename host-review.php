<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

// Review hints never change the consent decision, blocking rules or essential exceptions.
function host_hint(string $host): string {
    return match ($host) {
        'www.w3.org' => 'Oft SVG- oder XML-Namensraum. Ohne echten Abruf keine Regel anlegen.',
        'ps.w.org' => 'WordPress-Pluginbilder. Bei reiner Backend-Nutzung keine Bannerregel.',
        's.w.org' => 'WordPress-Ressourcen wie Emojis. Pfad prüfen, möglichst lokal laden.',
        'secure.gravatar.com' => 'Externe Profilbilder. Avatare deaktivieren oder bei bestätigtem Frontend-Abruf als externe Medien prüfen.',
        'devowl.io' => 'Pluginanbieter. Links, Lizenzprüfung und mögliche zweite Consent-Lösung prüfen.',
        'get.adobe.com' => 'Häufig ein Downloadlink. Ein Link allein löst keine Freigabepflicht aus.',
        'www.it-recht-kanzlei.de' => 'Rechtstexte, Link oder Siegel prüfen. Rechtstexte zugänglich halten.',
        'wpforms.com' => 'Formularplugin. Anbieterlink, Nutzungsstatistik und Formularintegrationen getrennt prüfen.',
        'api.emailoctopus.com', 'api.convertkit.com', 'api.kit.com', 'api.createsend.com', 'api.brevo.com' =>
            'Mögliche E-Mail-Integration. Nur aktive Anbindung prüfen. Newsletter-Anmeldung separat behandeln.',
        'optimize.exactlywww.com' => 'EWWW-Bildoptimierung. Serverseitigen Bildversand prüfen.',
        'mandrillapp.com', 'api.sendgrid.com' => 'E-Mail-Versand. Keine pauschale Sperre für Bestell- oder Systemmails.',
        'maker.ifttt.com' => 'Webhook. Auslöser, Daten und Empfänger prüfen.',
        'graph.instagram.com' => 'Instagram-API. Serverabruf und öffentliche Einbettung unterscheiden.',
        'api.freemius.com' => 'Pluginlizenzen oder Nutzungsdaten. Telemetrie im Plugin prüfen.',
        'translate.wordpress.com' => 'Übersetzungsportal. Bei bloßer Verlinkung keine Regel.',
        'download.vendidero.de', 'api.wordpress.org' => 'Möglicher Download oder Updateabruf. Updates nicht pauschal blockieren.',
        'api.mollie.com' => 'Zahlungsabwicklung. Checkout und optionale Messung getrennt prüfen.',
        default => 'Auslöser, Speicherzugriff und Empfänger vor einer Freigabe prüfen.',
    };
}

function render_host_review(array $hosts, array $inventory): void {
    $labels = [];
    foreach (array_keys($inventory['hosts'] ?? []) as $host) {
        $labels[$host][] = 'Inhalt oder Quelltext';
    }
    foreach (get_option('kvc_sources', []) as $component => $source) {
        foreach (array_keys($source['hosts'] ?? []) as $host) {
            $labels[$host][] = 'PHP-Hinweis · ' . $component;
        }
    }
    foreach (channels() as $key => $label) {
        foreach (get_option('kvc_' . $key, []) as $host => $id) {
            $labels[$host][] = $label;
        }
    }
    ?>
    <div class="kvc-review">
        <table class="widefat striped">
            <thead><tr><th>Host und Fundquelle</th><th>Einordnung</th><th>Aktion</th></tr></thead>
            <tbody>
            <?php foreach (array_keys($hosts) as $host) : ?>
                <tr>
                    <td><code><?php echo esc_html($host); ?></code><p><?php echo esc_html(implode(' · ', $labels[$host] ?? [])); ?></p></td>
                    <td><?php echo esc_html(host_hint((string) $host)); ?></td>
                    <td><button type="button" class="button-link" data-kvc-host="<?php echo esc_attr($host); ?>">Als Dienst einrichten</button></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
}
