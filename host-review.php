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

function known_integration(string $host): string {
    return match ($host) {
        'api.mollie.com' => 'Mollie',
        'api.sendgrid.com' => 'Twilio SendGrid',
        'mandrillapp.com' => 'Mailchimp Transactional',
        'api.emailoctopus.com' => 'EmailOctopus',
        'api.brevo.com' => 'Brevo',
        'api.createsend.com' => 'Campaign Monitor',
        'api.convertkit.com', 'api.kit.com' => 'Kit (ConvertKit)',
        'api.freemius.com' => 'Freemius',
        'maker.ifttt.com' => 'IFTTT Webhooks',
        'graph.instagram.com' => 'Instagram Graph API',
        'optimize.exactlywww.com' => 'EWWW Image Optimizer',
        'api.wordpress.org' => 'WordPress.org API',
        'download.vendidero.de' => 'Vendidero',
        default => '',
    };
}

function render_host_review(array $hosts, array $inventory): void {
    $labels = [];
    $activity = recent_host_activity();
    $candidates = get_option('kvc_candidates', []);
    $frames = get_option('kvc_frames', []);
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
            <?php foreach (array_keys($hosts) as $host) :
                $assessment = assess_host((string) $host, $activity[$host] ?? [], isset($candidates[$host]), isset($frames[$host])); ?>
                <tr>
                    <td><?php if (known_integration((string) $host)) : ?><strong><?php echo esc_html(known_integration((string) $host)); ?></strong><br><?php endif; ?><code><?php echo esc_html($host); ?></code><p><?php echo esc_html(implode(' · ', $labels[$host] ?? [])); ?></p></td>
                    <td><strong><?php echo esc_html(review_status((string) $host, $activity[$host] ?? [])); ?></strong>
                        <p><?php echo esc_html($assessment['summary']); ?></p>
                        <p><?php echo esc_html(host_hint((string) $host)); ?></p>
                        <?php if (!empty($activity[$host])) : ?><p><?php echo esc_html(wp_date('d.m.Y H:i', max($activity[$host]))); ?></p><?php endif; ?>
                    </td>
                    <td><button type="button" class="button-link" data-kvc-draft="<?php echo esc_attr(wp_json_encode($assessment['draft'])); ?>" data-kvc-host="<?php echo esc_attr($host); ?>">Als Dienst einrichten</button></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
}

function review_status(string $host, array $signals): string {
    $browser = isset($signals['browser']);
    $server = isset($signals['server']);
    if ($browser) return 'Browseraktivität · Zweck prüfen';
    if ($server) {
        return match ($host) {
            'api.mollie.com' => 'Zahlungs-API · keine automatische Sperre',
            'api.sendgrid.com', 'mandrillapp.com', 'api.brevo.com', 'api.emailoctopus.com',
            'api.convertkit.com', 'api.kit.com', 'api.createsend.com' => 'E-Mail-API · kein Banner allein aufgrund des Aufrufs',
            'api.wordpress.org', 'download.vendidero.de', 'api.freemius.com' => 'Plugin- oder System-API · separat prüfen',
            default => 'Serveraktivität · kein Browsernachweis',
        };
    }
    return 'Hinweis · keine aktuelle Aktivität belegt';
}

function render_service_activity(array $inventory): void {
    $active = active_services($inventory['services'] ?? []);
    $public = get_option('kvc_public_check', []);
    $labels = [
        'avatar-author'=>'Öffentliches Autorenarchiv',
        'stats-frontend'=>'Statistikressource in der Seite', 'stats-public'=>'Statistikressource beim Seitenabruf',
        'stats-browser'=>'Statistikressource im Browser',
        'public' => 'Öffentlicher Seitenabruf', 'frontend' => 'Seitenausgabe', 'server' => 'Messendpunkt',
        'curl'=>'cURL-Messziel', 'integration'=>'Integration', 'endpoint'=>'Lokaler Endpunkt',
        'header' => 'HTTP-Header', 'browser' => 'Browser-Meldung',
    ];
    ?>
    <section class="kvc-panel" id="kvc-activity">
        <h2>Aktive Dienste · <?php echo count($active); ?></h2>
        <p>Auch ein vor der Übertragung gesperrter Ladeversuch zählt als Einbindung. Zeitangaben werden höchstens einmal pro Stunde und Quelle aktualisiert.</p>
        <?php if ($public) : ?>
            <p><?php echo esc_html(sprintf('Automatischer Seitenabruf am %s · %d geprüft · %d fehlgeschlagen',
                wp_date('d.m.Y H:i', $public['time']), $public['ok'], $public['failed'])); ?></p>
        <?php endif; ?>
        <?php if (!$active) : ?><p>Für die öffentliche Website liegen noch keine eindeutigen Einbindungen vor.</p><?php endif; ?>
        <p>Deaktivierte Dienste verschwinden aus dem Banner und bleiben gesperrt. Eine erneute Aktivierung erfordert eine neue Freigabe für diesen Dienst.</p>
        <?php $disabled=disabled_services();
        foreach ([$active,$disabled] as $group=>$list) :
            if ($group && $list) echo '<h3>Deaktivierte Dienste · '.count($list).'</h3>';
            foreach ($list as $id => $service) :
            $state=$group ? 'enable' : 'disable';
            $evidence = $inventory['evidence'][$id] ?? [];
            $manual = isset(settings()['custom'][$id]);
            ?>
            <div class="kvc-check"><div>
                <strong><?php echo esc_html($service['name'] . ' · ' . $service['category']); ?></strong>
                <p><?php echo esc_html($service['provider'] . ' · ' . ($manual ? 'Eigene Angaben' : 'Automatisch angelegt')); ?></p>
                <?php if ($evidence) : ?>
                    <p><?php echo esc_html(implode(', ', array_intersect_key($labels, $evidence)) . ' · ' . wp_date('d.m.Y H:i', max($evidence))); ?></p>
                <?php endif; ?>
            </div>
            <div class="kvc-service-actions">
            <a class="button" href="#kvc-edit-<?php echo esc_attr($id); ?>">Bearbeiten</a>
            <?php if (!$service['essential']) : ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="kvc_visibility">
                    <input type="hidden" name="service" value="<?php echo esc_attr($id); ?>">
                    <input type="hidden" name="state" value="<?php echo esc_attr($state); ?>">
                    <input type="hidden" name="_wpnonce" value="<?php echo esc_attr(wp_create_nonce('kvc_visibility_'.$id.'_'.$state)); ?>">
                    <button class="button" type="submit"><?php echo $group ? 'Wieder aktivieren' : 'Deaktivieren'; ?></button>
                </form>
            <?php endif; ?>
            </div>
            <?php if ($group) : ?><span class="review">Ausgeblendet · Gesperrt</span>
            <?php elseif (!$service['duration']) : ?><span class="review">Gesperrt · Angaben ergänzen</span>
            <?php else : ?><span class="good"><?php echo $service['essential'] ? 'Erforderlich' : 'Im Dialog'; ?></span><?php endif; ?>
            </div>
        <?php endforeach; endforeach; ?>
    </section>
    <?php
}
