<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

function service_card(string $id, array $service): string {
    $checked = checked(choices()[$id] ?? false, true, false);
    if ($service['essential']) {
        $control = '<span class="kvc-always">Immer aktiv</span>';
    } elseif ($service['duration'] === '') {
        $control = '<span class="kvc-always">Gesperrt</span><input type="checkbox" name="' . esc_attr($id) . '" disabled hidden>';
    } else {
        $control = '<label class="kvc-switch">
            <input type="checkbox" name="' . esc_attr($id) . '"' . $checked . '>
            <span class="kvc-track" aria-hidden="true"></span>
            <span class="kvc-sr">' . esc_html($service['name']) . ' erlauben</span>
        </label>';
    }
    $provider = esc_html($service['provider']);
    if ($service['privacy']) {
        $provider = '<a href="' . esc_url($service['privacy']) . '">' . $provider . '</a>';
    }
    $cookies = $service['cookies'] ?
        '<dt>Bekannte Cookies</dt><dd>' . esc_html(implode(', ', $service['cookies'])) . '</dd>' : '';
    $duration = $service['duration'] ?: 'Für diese Einbindung fehlen noch Angaben zur Speicherdauer.';

    return '<article class="kvc-service">
        <div class="kvc-row">
            <div><h4>' . esc_html($service['name']) . '</h4>
                <p>' . esc_html($service['purpose']) . '</p></div>
            ' . $control . '
        </div>
        <details class="kvc-info">
            <summary>Details zu ' . esc_html($service['name']) . '</summary>
            <dl><dt>Anbieter</dt><dd>' . $provider . '</dd>
                <dt>Empfänger</dt><dd>' . esc_html($service['recipients']) . '</dd>
                <dt>Speicherdauer</dt><dd>' . esc_html($duration) . '</dd>'
                . $cookies . '</dl>
        </details>
    </article>';
}

function controls(array $active): string {
    $optional = array_filter($active, static fn(array $service): bool => !$service['essential']);
    $show = !is_privacy_policy() && array_diff_key($optional, choices()) !== [];
    $legal = settings()['legal'] ?: get_privacy_policy_url();
    $path = (string) wp_parse_url(home_url('/'), PHP_URL_PATH);
    $links = $legal ? '<a href="' . esc_url($legal) . '">Datenschutzerklärung</a>' : '';
    $ready = array_filter($optional, static fn(array $service): bool => $service['duration'] !== '');
    $reject = $optional ? '<button type="button" class="kvc-bulk" data-kvc-decision="reject">Alles ablehnen</button>' :
        '<button type="button" class="kvc-bulk" data-kvc-dismiss>Schließen</button>';
    $intro = $optional ? 'Du entscheidest, welche Dienste Cookies verwenden und Daten wie deine IP-Adresse erhalten dürfen. Deine Auswahl kannst du jederzeit ändern.' :
        'Derzeit wurden keine optionalen Dienste erkannt. Hier findest du die erforderlichen Funktionen.';
    $notice = $optional ? '<p class="kvc-note">Wir speichern deine Entscheidung mit Zeitpunkt, Beleg-ID und Dienstangaben für ' .
        esc_html(retention_label(register_days())) . ' auf dieser Website. Die Beleg-ID ermöglicht die Zuordnung späterer Änderungen.</p>' : '';
    $accept = $ready ? '<button type="button" class="kvc-bulk" data-kvc-decision="accept">Alles akzeptieren</button>' : '';
    $save = $ready ? '<button type="submit" class="kvc-save">Auswahl speichern</button>' : '';
    $groups = [];
    foreach ($active as $id => $service) {
        $category = $service['category'];
        $groups[$category] = ($groups[$category] ?? '') . service_card($id, $service);
    }
    $details = '';
    foreach (['Statistik', 'Marketing', 'Externe Medien', 'Komfort', 'Erforderlich'] as $category) {
        if (isset($groups[$category])) {
            $details .= '<section class="kvc-category"><h3>' . esc_html($category) . '<span class="kvc-count"></span></h3>' . $groups[$category] . '</section>';
        }
    }

    $cleanup = [];
    foreach (array_keys($_COOKIE) as $name) {
        $owner = cookie_service($name, $optional);
        if ($owner && preg_match('/^[a-zA-Z0-9_.-]+$/D', $name)) {
            $cleanup[$name] = $owner;
        }
    }
    $receipt = current_receipt();
    $previous = $receipt['receipt'] ?? '';
    $proof = $previous ? '<details class="kvc-info"><summary>Mein letzter Beleg</summary><p>' .
        esc_html(wp_date('d.m.Y · H:i', $receipt['recorded'])) . ' · <code>' . esc_html($previous) . '</code></p></details>' : '';
    ksort($optional);
    $event = wp_generate_uuid4();
    $nonce = wp_create_nonce('kvc_record_' . $event . $previous . policy_version() . wp_json_encode(array_keys($optional)));
    $attributes = ' data-event="' . esc_attr($event) . '" data-endpoint="' . esc_url(admin_url('admin-ajax.php')) . '" data-previous="' . esc_attr($previous) .
        '" data-nonce="' . esc_attr($nonce) . '" data-cleanup="' . esc_attr(wp_json_encode($cleanup)) . '" data-cookie="' . esc_attr(cookie_name()) . '" data-path="' . esc_attr($path ?: '/') .
        '" data-version="' . esc_attr(policy_version()) . '" data-age="' . esc_attr((string) choice_age()) .
        '" data-prompt="' . ($show ? '1' : '0') . '"';

    return '<div id="kvc-interface" class="kvc" hidden' . $attributes . '>
        ' . icon_button() . '
        <dialog id="kvc-options" class="kvc-dialog" aria-labelledby="kvc-title">
            <form class="kvc-form">
                <header class="kvc-heading">
                    <div><h2 id="kvc-title" tabindex="-1">Cookie-Einstellungen</h2>
                    <p>' . esc_html($intro) . '</p></div>
                    <button type="button" class="kvc-dismiss" aria-label="Schließen" data-kvc-dismiss>×</button>
                </header>
                <div class="kvc-services" tabindex="0" aria-label="Dienste">
                    <div class="kvc-essential">
                        <div><h3>Erforderliche Funktionen</h3>
                        <p>' . ($optional ? 'Deine Auswahl gilt bis zu ' . esc_html(retention_label((int) (choice_age() / DAY_IN_SECONDS))) . '. ' : '') . 'Anmeldung und Warenkorb nutzen bei Bedarf eigene Cookies.</p></div>
                        <span class="kvc-always">Immer aktiv</span>
                    </div>
                    ' . $details . '
                    ' . $notice . '
                    ' . $proof . '
                </div>
                <footer class="kvc-footer">
                    <p class="kvc-error" role="alert" hidden>Die Auswahl konnte in diesem Browser nicht gespeichert werden.</p>
                    <div class="kvc-actions">
                        ' . $reject . '
                        ' . $accept . '
                    </div>
                    <div class="kvc-footer-links">' . $save . $links . '</div>
                </footer>
            </form>
        </dialog>
    </div>';
}
