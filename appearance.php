<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

const ICON_POSITIONS = [
    'bottom-left' => 'Unten links', 'bottom-right' => 'Unten rechts',
    'top-left' => 'Oben links', 'top-right' => 'Oben rechts',
];

function validate_icon($value): array {
    $data = is_array($value) ? $value : [];
    $position = sanitize_key($data['position'] ?? '');
    $color = $data['color'] ?? '';
    return [
        'position' => isset(ICON_POSITIONS[$position]) ? $position : 'bottom-left',
        'symbol' => ($data['symbol'] ?? '') === 'shield' ? 'shield' : 'cookie',
        'color' => is_string($color) && preg_match('/^#[a-f0-9]{6}$/iD', $color) ? $color : '#164b46',
        'size' => min(60, max(32, (int) ($data['size'] ?? 40))),
        'x' => min(120, max(0, (int) ($data['x'] ?? 16))),
        'y' => min(200, max(0, (int) ($data['y'] ?? 16))),
    ];
}

function icon_picture(string $symbol): string {
    $shape = $symbol === 'shield'
        ? '<path d="M12 2.5 20 6v5c0 5-3 8-8 10.5C7 19 4 16 4 11V6Z"/><path d="m8.5 12 2.3 2.3 4.7-5"/>'
        : '<path d="M21 12.2A9.1 9.1 0 1 1 11.8 3a4.4 4.4 0 0 0 4.8 4.5 4.3 4.3 0 0 0 4.4 4.7Z"/><g fill="currentColor" stroke="none"><circle cx="8" cy="10" r="1.25"/><circle cx="13.8" cy="13" r="1.4"/><circle cx="9.5" cy="16.3" r="1.1"/></g>';
    return '<svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round" stroke-linecap="round">' . $shape . '</svg>';
}

function icon_button(): string {
    $icon = validate_icon(get_option('kvc_icon'));
    [$r, $g, $b] = sscanf($icon['color'], '#%02x%02x%02x');
    $background = (299 * $r + 587 * $g + 114 * $b > 145000) ? '#142824' : '#ffffff';
    $style = sprintf('--kvc-size:%dpx;--kvc-x:%dpx;--kvc-y:%dpx;--kvc-color:%s;--kvc-bg:%s',
        $icon['size'], $icon['x'], $icon['y'], $icon['color'], $background);
    return '<button type="button" class="kvc-open kvc-float" data-kvc-open aria-haspopup="dialog"
        aria-controls="kvc-options" aria-label="Cookie-Einstellungen öffnen" title="Cookie-Einstellungen"
        data-position="' . esc_attr($icon['position']) . '" style="' . esc_attr($style) . '"><span>' .
        icon_picture($icon['symbol']) . '</span></button>';
}

function appearance_settings(): void {
    $icon = validate_icon(get_option('kvc_icon'));
    ?>
    <h2>Symbol für Cookie-Einstellungen</h2>
    <section class="kvc-panel kvc-appearance">
        <div class="kvc-editor">
            <?php foreach (['position' => ['Position', ICON_POSITIONS],
                             'symbol' => ['Symbol', ['cookie' => 'Cookie', 'shield' => 'Schutzschild']]] as $key => [$name, $options]) : ?>
                <label><?php echo esc_html($name); ?>
                    <select name="kvc_icon[<?php echo esc_attr($key); ?>]">
                    <?php foreach ($options as $id => $text) : ?>
                        <option value="<?php echo esc_attr($id); ?>" <?php selected($icon[$key], $id); ?>><?php echo esc_html($text); ?></option>
                    <?php endforeach; ?>
                    </select>
                </label>
            <?php endforeach; ?>
            <label>Symbolfarbe<input type="color" name="kvc_icon[color]" value="<?php echo esc_attr($icon['color']); ?>"></label>
            <?php foreach (['size' => ['Größe', 32, 60], 'x' => ['Seitenabstand', 0, 120], 'y' => ['Abstand oben / unten', 0, 200]] as $key => [$name, $min, $max]) : ?>
                <label><?php echo esc_html($name); ?> in px
                    <input type="number" name="kvc_icon[<?php echo esc_attr($key); ?>]" min="<?php echo $min; ?>" max="<?php echo $max; ?>" value="<?php echo $icon[$key]; ?>" required>
                </label>
            <?php endforeach; ?>
        </div>
        <div class="kvc-preview" aria-label="Symbolvorschau">
            <span data-picture="cookie"><?php echo icon_picture('cookie'); ?></span>
            <span data-picture="shield"><?php echo icon_picture('shield'); ?></span>
        </div>
    </section>
    <?php
}
