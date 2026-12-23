<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

function settings(): array {
    static $settings = null;
    return $settings ??= array_replace(['revision' => '1', 'legal' => '', 'custom' => []], (array) get_option('kvc_settings', []));
}

function services(): array {
    static $services = null;
    if ($services !== null) return $services;
    $defaults = catalog();
    $manual = array_diff_key(settings()['custom'], $defaults);
    // Keep an existing explicit host rule authoritative on upgrade.
    foreach (array_merge(['gravatar-images', 'instagram-media', 'wordpress-emoji'], array_keys(extra_profiles())) as $id) {
        if (isset(settings()['custom'][$id])) continue;
        foreach ($manual as $rule) {
            foreach ($rule['hosts'] as $pattern) {
                [$domain, $prefix] = array_pad(explode('/', $pattern, 2), 2, '');
                foreach ($defaults[$id]['hosts'] as $index => $candidate) {
                    [$host, $path] = array_pad(explode('/', $candidate, 2), 2, '');
                    if (host_matches($host, $domain) && (!$prefix || str_starts_with($path . '/', rtrim($prefix, '/') . '/'))) {
                        unset($defaults[$id]['hosts'][$index]);
                    }
                }
            }
        }
        $defaults[$id]['hosts'] = array_values($defaults[$id]['hosts']);
    }
    $custom = settings()['custom'];
    $rules = apply_site_durations(array_replace($defaults, $custom), get_option('kvc_site_durations', []), $custom);
    $rules = apply_provider_durations($rules, provider_results(), $custom);
    return $services = apply_frame_durations($rules, get_option('kvc_frame_html', []), $custom);
}

const JETPACK_STATS = 'kvc-jetpack-stats';
const STATS_PROOF = 'stats-resource';

function inventory(): array {
    $record = (array) get_option('kvc_inventory', []);
    if (!in_array($record['format'] ?? 0, [2, 3], true)) return [];
    $evidence = [];
    foreach ($record['evidence'] ?? [] as $id => $signals) {
        // Old host-only observations cannot distinguish WooCommerce from Stats.
        if ($id === JETPACK_STATS) $signals = array_intersect_key($signals, array_flip(['stats-frontend','stats-public','stats-browser']));
        $recent = array_filter($signals, static fn($time) => $time > time() - 30 * DAY_IN_SECONDS);
        if ($recent && isset(services()[$id])) $evidence[$id] = $recent;
    }
    $record['evidence'] = $evidence;
    $record['services'] = array_fill_keys(array_keys($evidence), true);
    return $record;
}

function service_states(): array {
    return (array)get_option('kvc_service_states',[]);
}

function service_disabled(string $id): bool {
    return !empty(service_states()[$id]['disabled']) && isset(services()[$id]) && !services()[$id]['essential'];
}

function disabled_services(): array {
    return array_filter(array_intersect_key(services(),service_states()),static fn($s,$id)=>service_disabled($id),ARRAY_FILTER_USE_BOTH);
}

function set_service_disabled(string $id,bool $disabled): bool {
    if (!isset(services()[$id]) || services()[$id]['essential']) return false;
    if (service_disabled($id)===$disabled) return true;
    $states=service_states();
    $states[$id]=['disabled'=>$disabled,'epoch'=>wp_generate_uuid4()];
    return update_option('kvc_service_states',$states,true);
}

add_action('admin_post_kvc_visibility',static function () {
    if (!current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') wp_die('Zugriff verweigert.');
    $id=sanitize_key($_POST['service'] ?? '');
    $action=$_POST['state'] ?? '';
    if (!is_string($action) || !in_array($action,['enable','disable'],true)) wp_die('Ungültige Auswahl.');
    check_admin_referer('kvc_visibility_'.$id.'_'.$action);
    if (!set_service_disabled($id,$action==='disable')) wp_die('Der Dienst konnte nicht geändert werden.');
    wp_safe_redirect(admin_url('options-general.php?page=kuesten-consent&tab=services#kvc-activity'));
    exit;
});

function active_services(array $observed): array {
    $services = array_diff_key(services(),disabled_services());
    $gated = array_intersect_key(gate_map(), array_flip((array) get_option('active_plugins', [])));
    return array_intersect_key($services, array_fill_keys(array_values($gated), true) + local_integrations() + $observed + array_diff_key(settings()['custom'], catalog()));
}

function validate_settings($input): array {
    static $normalized = null;
    // WordPress may sanitize twice when the option is first created.
    if ($normalized !== null && $input === $normalized) {
        return $normalized;
    }
    $old = settings();
    if (!is_array($input)) {
        return $old;
    }
    if (isset($input['editor'])) {
        $items = [];
        foreach ((array) ($input['items'] ?? []) as $item) {
            if (!is_array($item)) {
                return $old;
            }
            foreach (['hosts', 'cookies'] as $key) {
                $item[$key] = preg_split('/[\s,]+/', trim($item[$key] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
            }
            $items[] = $item;
        }
        $input['rules'] = wp_json_encode($items);
    }
    $json = trim((string) ($input['rules'] ?? ''));
    $rules = $json === '' ? [] : json_decode($json, true);
    if (!is_array($rules) || !array_is_list($rules) || count($rules) > 20) {
        add_settings_error('kvc_settings', 'invalid', 'Dienste müssen als JSON-Liste mit bis zu 20 Einträgen angegeben werden.');
        return $old;
    }

    $builtins = catalog();
    foreach ((array) ($input['details'] ?? []) as $id => $fields) {
        if (!isset($builtins[$id]) || !is_array($fields)) {
            continue;
        }
        $defaults = array_intersect_key($builtins[$id], array_flip(['name', 'category', 'provider', 'purpose', 'privacy', 'duration', 'recipients']));
        $updated = array_replace($defaults, array_intersect_key($old['custom'][$id] ?? [], $defaults), array_map('sanitize_text_field', array_intersect_key($fields, array_flip(['name', 'provider', 'purpose', 'privacy', 'duration', 'recipients']))));
        if ($updated['duration'] === '' && isset(retention_references()[$defaults['name']])) {
            $updated['duration'] = $defaults['duration'];
        }
        if ($updated !== $defaults) {
            $rules[] = ['id' => $id] + $updated;
        }
    }

    $custom = [];
    foreach ($rules as $index => $rule) {
        if (!is_array($rule)) {
            add_settings_error('kvc_settings', 'entry', 'Jeder Dienst muss ein JSON-Objekt sein.');
            return $old;
        }
        $id = sanitize_key((string) ($rule['id'] ?? ''));
        $name = sanitize_text_field($rule['name'] ?? '');
        $category = sanitize_text_field($rule['category'] ?? '');
        $essential = $category === 'Erforderlich';
        $provider = sanitize_text_field($rule['provider'] ?? '');
        $purpose = sanitize_text_field($rule['purpose'] ?? '');
        $privacy = esc_url_raw(is_string($rule['privacy'] ?? null) ? $rule['privacy'] : '', ['https', 'http']);
        $duration = sanitize_text_field($rule['duration'] ?? '');
        $recipients = sanitize_text_field($rule['recipients'] ?? '');
        $hosts = $rule['hosts'] ?? [];
        $cookies = $rule['cookies'] ?? [];
        $matches = is_array($hosts) && count($hosts) <= 15;
        if ($matches) {
            foreach ($hosts as $host) {
                if (!is_string($host) || strlen($host) > 200 ||
                    !preg_match('~^(?:[a-z0-9-]+\.)+[a-z0-9-]+(?:/[a-zA-Z0-9._/-]*)?$~D', $host) ||
                    ($essential && !str_contains(rtrim($host, '/'), '/'))) {
                    $matches = false;
                    break;
                }
            }
        }
        $patterns = is_array($cookies) && count($cookies) <= 30;
        if ($patterns) {
            foreach ($cookies as $cookie) {
                if (!is_string($cookie) || !preg_match('/^[a-zA-Z0-9_.-]{1,80}\*?$/D', $cookie) ||
                    (!$essential && protected_cookie(rtrim($cookie, '*')))) {
                    $patterns = false;
                    break;
                }
            }
        }
        $known = catalog()[$id] ?? null;
        if ($known !== null && ($hosts || $cookies || $essential || $category !== $known['category'])) {
            add_settings_error('kvc_settings', 'builtin', 'Für Katalogdienste dürfen nur Beschreibung und Anbieterangaben angepasst werden. hosts und cookies müssen leer bleiben.');
            return $old;
        }
        if ($id === '' || strlen($id) > 40 || isset($custom[$id]) || !$name || !$provider || !$purpose || !$duration || !$recipients ||
            !in_array($category, ['Erforderlich', 'Statistik', 'Marketing', 'Externe Medien', 'Komfort'], true) ||
            !$matches || !$patterns || ($essential && (!$hosts || $cookies))) {
            add_settings_error('kvc_settings', 'entry', sprintf('Ungültiger Dienst in Eintrag %d. Pflichtfelder, Kategorie, Host/Pfad und Cookie-Muster prüfen.', $index + 1));
            return $old;
        }

        $custom[$id] = compact('name', 'category', 'provider', 'purpose', 'privacy', 'duration', 'recipients', 'hosts', 'cookies', 'essential');
        $custom[$id] += ['inline' => null, 'plugins' => []];
        if ($known !== null) {
            foreach (['hosts', 'cookies', 'inline', 'plugins'] as $field) {
                $custom[$id][$field] = $known[$field];
            }
        }
    }

    return $normalized = [
        'revision' => sanitize_text_field($input['revision'] ?? '1') ?: '1',
        'legal' => esc_url_raw(is_string($input['legal'] ?? null) ? $input['legal'] : '', ['http', 'https']),
        'custom' => $custom,
    ];
}

function settings_page(): void {
    if (!current_user_can('manage_options')) {
        return;
    }
    $tab = sanitize_key($_GET['tab'] ?? 'health');
    if (!in_array($tab, ['health', 'services', 'history', 'catalog', 'register', 'system'], true)) {
        $tab = 'health';
    }
    admin_header($tab);
    if ($tab === 'system') {
        system_info_page();
        return;
    }
    if ($tab === 'catalog') {
        directory_page();
        return;
    }
    if ($tab === 'register') {
        register_page();
        return;
    }
    if ($tab !== 'services') {
        dashboard($tab);
        return;
    }
    $inventory = inventory();
    $hints = plugin_hints(services()) + (get_option('kvc_history', [])[0]['services'] ?? []);
    $configured = settings()['custom'];
    $detected = active_services($inventory['services'] ?? []);
    $observations = [];
    foreach (recent_lifetimes() as $item) {
        if ($item['source'] === 'scanner') continue;
        $owner = measurement_owner($item['name']) ?? cookie_service($item['name'], services());
        if (!$owner) continue;
        $source = ['verified' => 'Nach Schreiben gelesen', 'header' => 'HTTP', 'blocked' => 'HTTP blockiert', 'js' => 'JavaScript', 'store' => 'Restlaufzeit'][$item['source']];
        $observations[$owner][] = $item['name'] . ' (' . $source . ') ' . duration_label($item['seconds']);
    }
    $editable = array_intersect_key(services(), array_intersect_key($detected + disabled_services() + $configured + $hints, catalog()));
    $rows = [];
    foreach (array_diff_key($configured, catalog()) as $id => $service) {
        $rows[] = ['id' => $id] + array_diff_key($service, array_flip(['inline', 'plugins', 'essential']));
    }
    $unmapped = source_hosts();
    foreach (channels() as $channel => $label) {
        $unmapped += array_filter(get_option('kvc_' . $channel, []), static fn($id) => !$id);
    }
    $hosts = array_diff_key(($inventory['hosts'] ?? []) + $unmapped, matched_inventory_hosts(($inventory['hosts'] ?? []) + $unmapped));
    foreach (recent_host_activity() as $host => $sources) {
        if (isset($sources['server']) && !isset($sources['browser']) && $host === 'graph.instagram.com') {
            $hosts[$host] = true;
        }
    }
    ?>


        <p>Die automatische Bewertung berücksichtigt die letzten 30 Tage. Erkannte Einbindungen erscheinen mit ihren Katalogangaben direkt im Dialog. Reine Plugin- und Quellcode-Hinweise bleiben außerhalb des Banners.</p>
        <?php render_service_activity($inventory); ?>
        <section class="kvc-panel"><h2>Automatisch bewertete Hosts</h2>
        <p>Diese Hosts stammen aus Beobachtungen, Netzwerkprotokollen oder Quellcode-Hinweisen. Prüfe ihren Zweck. Eine Hostregel wirkt auch in der WordPress-HTTP-API. Direkte cURL-Aufrufe müssen an der Quelle gesteuert werden.</p>
        <?php if ($hosts) : ?>
            <?php render_host_review($hosts, $inventory); ?>
        <?php else : ?>
            <p>Bisher keine ungeprüften Hosts erfasst.</p>
        <?php endif; ?>
        </section>
        <form action="options.php" method="post">
            <?php settings_fields('kvc_settings'); ?>
            <h2>Dienstangaben und Vorlagen</h2>
            <?php if (!$detected) : ?>
                <p>Bisher wurden keine Dienste erkannt. Rufe auch Unterseiten mit Videos, Karten oder Shop-Funktionen ausgeloggt auf.</p>
            <?php endif; ?>
            <?php foreach ($editable as $id => $service) : ?>
                <details id="kvc-edit-<?php echo esc_attr($id); ?>">
                    <summary>
                        <strong><?php echo esc_html($service['name']); ?></strong>
                        · <?php echo esc_html($service['category']); ?>
                        · <?php
                        echo esc_html(isset($inventory['services'][$id]) ? 'Automatisch erkannt' :
                            (isset($hints[$id]) ? 'Hinweis aus Scan oder Plugin' : 'Angaben hinterlegt'));
                        ?>
                        · <?php echo esc_html(!isset($detected[$id]) ? (service_disabled($id) ? 'Deaktiviert' : 'Inaktiv') : ($service['duration'] === '' ? 'Angaben fehlen' : 'Im Dialog auswählbar')); ?>
                    </summary>
                    <p><?php echo esc_html('Hostregeln · ' . (implode(', ', $service['hosts']) ?: 'Signaturerkennung') . ' · Cookie-Muster · ' . (implode(', ', $service['cookies']) ?: 'Keine festen Muster')); ?></p>
                    <table class="form-table">
                        <?php foreach (['name' => 'Dienstname', 'purpose' => 'Zweck', 'provider' => 'Anbieter', 'recipients' => 'Empfänger', 'duration' => 'Speicherdauer', 'privacy' => 'Link zum Datenschutz'] as $field => $label) :
                            $field_id = 'kvc-' . $id . '-' . $field;
                            // The derived HTTP text must never be saved as a manual override.
                            $value = $field === 'duration' ? ($configured[$id]['duration'] ?? catalog()[$id]['duration']) : $service[$field];
                            ?>
                            <tr><th scope="row"><label for="<?php echo esc_attr($field_id); ?>"><?php echo esc_html($label); ?></label></th>
                                <td><input class="large-text" id="<?php echo esc_attr($field_id); ?>" type="<?php echo $field === 'privacy' ? 'url' : 'text'; ?>"
                                    name="kvc_settings[details][<?php echo esc_attr($id); ?>][<?php echo esc_attr($field); ?>]" value="<?php echo esc_attr($value); ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                    <?php if ($source = duration_source($id, $service)) : ?>
                        <p><strong>Speicherdauer im Dialog</strong> · <?php echo esc_html($service['duration']); ?></p>
                        <p><?php echo $source; ?> · Feld leeren und speichern, um die Automatik wiederherzustellen.</p>
                    <?php endif; ?>
                    <?php if (!empty($observations[$id])) : ?>
                        <p><strong>Beobachtete Laufzeiten</strong> · <?php echo esc_html(implode(' · ', $observations[$id])); ?></p>
                    <?php endif; ?>
                    <?php if ($id === 'google-tag-manager') : ?>
                        <p>Trage die tatsächlichen Zwecke, Empfänger und Laufzeiten der Container-Tags ein. Konfiguriere im Container für jedes Tag die passende Einwilligung.</p>
                    <?php endif; ?>
                    <button class="button button-primary" type="submit">Änderungen speichern</button>
                </details>
            <?php endforeach; ?>
            <?php appearance_settings(); ?>
            <h2>Website-Einstellungen</h2>
            <table class="form-table">
                <tr><th scope="row"><label for="kvc-frame-domains">Weitere öffentliche Frame-Hosts</label></th>
                    <td><textarea id="kvc-frame-domains" class="large-text" name="kvc_frame_domains" rows="3"><?php echo esc_textarea(get_option('kvc_frame_domains', '')); ?></textarea>
                    <p class="description">Ein Hostname pro Zeile. Nur vertrauenswürdige öffentliche Einbettungen eintragen. Der Server ruft deren HTTPS-Pfade ohne Parameter für die Analyse ab. YouTube, Vimeo und Google Maps sind für typische Einbettungspfade voreingestellt.</p></td></tr>
                <tr><th scope="row"><label for="kvc-recipients">Als eingebettete Website melden</label></th>
                    <td><textarea id="kvc-recipients" class="large-text" name="kvc_recipients" rows="3" placeholder="https://www.beispiel.de player_id player_session"><?php echo esc_textarea(get_option('kvc_recipients', '')); ?></textarea>
                    <p class="description">Nur auf der eingebetteten Website einrichten. Pro Zeile die genaue HTTPS-Adresse der vertrauenswürdigen übergeordneten Website ohne Pfad und die zulässigen Cookie-Namen angeben. Meldet bei abgemeldeten Besuchern nach Bestätigung durch die übergeordnete Seite nur Name und Restlaufzeit. Leer lassen deaktiviert den Versand. Fremde Dienste wie YouTube lassen sich hierüber nicht umstellen.</p></td></tr>
                <tr><th scope="row"><label for="kvc-legal">Datenschutzerklärung</label></th>
                    <td><input id="kvc-legal" class="regular-text" type="url" name="kvc_settings[legal]" value="<?php echo esc_attr(settings()['legal']); ?>">
                    <p class="description">Leer lassen, um die WordPress-Datenschutzseite zu verwenden.</p></td></tr>
                <tr><th scope="row"><label for="kvc-retention">Belege aufbewahren</label></th>
                    <td><input id="kvc-retention" type="number" min="1" max="3650" required name="kvc_retention" value="<?php echo register_days(); ?>"> Tage
                    <p class="description">1 bis 3650 Tage, standardmäßig 365. Die Frist gilt auch für vorhandene Belege. Beim nächsten täglichen Lauf löscht WordPress ältere Belege dauerhaft. Eine Änderung fragt die Auswahl erneut ab. Die Auswahl gilt höchstens 180 Tage und endet spätestens mit der Belegfrist.</p></td></tr>
                <tr><th scope="row"><label for="kvc-revision">Informationsstand</label></th>
                    <td><input id="kvc-revision" type="text" name="kvc_settings[revision]" value="<?php echo esc_attr(settings()['revision']); ?>">
                    <p class="description">Bei Änderungen an der extern gepflegten Datenschutzerklärung erhöhen. Für eine erneute Abfrage den Informationsstand erhöhen. Neue oder geänderte optionale Dienste bleiben bis zur Freigabe gesperrt.</p></td></tr>
            </table>
            <h2>Eigene Dienste</h2>
            <p>Hosts ohne Protokoll eintragen. Kommas trennen mehrere Einträge. Für erforderliche Ressourcen einen exakten Host mit Pfad und die Begründung im Zweck angeben.</p>
            <div id="kvc-items"></div>
            <button type="button" id="kvc-add" class="button" hidden>Dienst hinzufügen</button>
            <textarea id="kvc-rules" aria-label="Eigene Dienste als JSON" class="large-text code" name="kvc_settings[rules]" rows="8"><?php echo esc_textarea(wp_json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?></textarea>
            <label class="kvc-delete">
                <input type="hidden" name="kvc_erase" value="0">
                <input type="checkbox" role="switch" name="kvc_erase" value="1" <?php checked(get_option('kvc_erase'), 1); ?>>
                <span><strong>Beim Löschen des Plugins alle lokalen Plugin-Daten entfernen</strong><br>
                Entfernt Einstellungen, eigene Regeln, Erkennungsprotokoll, Einwilligungsregister und Scanverlauf dieser Website dauerhaft. Beim Deaktivieren bleiben sie erhalten.</span>
            </label>
            <?php submit_button(); ?>
        </form>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
            <input type="hidden" name="action" value="kvc_reset_inventory">
            <?php wp_nonce_field('kvc_reset_inventory'); ?>
            <?php submit_button('Erkennungsprotokoll leeren', 'secondary'); ?>
        </form>
    </div>
    <?php
}

function matched_inventory_hosts(array $hosts): array {
    $matched = [];
    foreach (array_keys($hosts) as $host) {
        foreach (services() as $service) {
            foreach ($service['hosts'] as $rule) {
                if (!str_contains($rule, '/') && host_matches($host, $rule)) {
                    $matched[$host] = true;
                }
            }
        }
    }
    return $matched;
}

add_action('admin_init', static function (): void {
    register_setting('kvc_settings', 'kvc_retention', ['sanitize_callback' => __NAMESPACE__ . '\\validate_retention']);
    register_setting('kvc_settings', 'kvc_recipients', ['sanitize_callback' => __NAMESPACE__ . '\\sanitize_frame_recipients']);
    register_setting('kvc_settings', 'kvc_frame_domains', ['sanitize_callback' => __NAMESPACE__ . '\\validate_frame_domains']);
    register_setting('kvc_settings', 'kvc_icon', ['sanitize_callback' => __NAMESPACE__ . '\\validate_icon']);
    register_setting('kvc_settings', 'kvc_erase', ['sanitize_callback' => 'absint']);
    register_setting('kvc_settings', 'kvc_settings', ['sanitize_callback' => __NAMESPACE__ . '\\validate_settings']);
});
add_action('admin_menu', static function (): void {
    add_options_page('Küsten Consent', 'Küsten Consent', 'manage_options', 'kuesten-consent', __NAMESPACE__ . '\\settings_page');
});
add_action('admin_post_kvc_reset_inventory', static function (): void {
    if (!current_user_can('manage_options')) {
        wp_die('Zugriff verweigert.', '', ['response' => 403]);
    }
    check_admin_referer('kvc_reset_inventory');
    delete_option('kvc_inventory');
    delete_option('kvc_host_activity');
    delete_option('kvc_lifetimes');
    delete_option('kvc_site_durations');
    delete_option('kvc_provider_ttls');
    delete_option('kvc_public_check');
    foreach (channels() as $channel => $label) {
        delete_option('kvc_' . $channel);
    }
    delete_option('kvc_sources');
    if (!wp_next_scheduled('kvc_continue')) wp_schedule_single_event(time() + 10, 'kvc_continue');
    delete_option('kvc_cloud_pairs');
    delete_option('kvc_cloud_state');
    delete_option('kvc_replay_report');
    delete_option('kvc_replay_lease');
    delete_option('kvc_replay_runs');
    delete_option('kvc_probe_session');
    delete_option('kvc_frame_scan');
    delete_option('kvc_frame_browser');
    delete_option('kvc_player_reference');
    delete_option('kvc_blocks');
    delete_option('kvc_frame_html');
    delete_option('kvc_local_frames');
    wp_safe_redirect(admin_url('options-general.php?page=kuesten-consent'));
    exit;
});
