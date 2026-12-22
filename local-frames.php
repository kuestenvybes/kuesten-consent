<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

// Evaluate only bounded string expressions. Never hand a remote script to PHP or a shell.
final class FrameExpressions {
    private array $values = [];
    private array $tokens = [];
    private int $steps = 0;
    private int $work = 0;
    private int $bytes = 0;
    public array $hosts = [];
    public array $cookieHints = [];
    public int $unresolved = 0;
    public bool $limited = false;

    public function __construct(private string $source) {
        $this->values = [
            'location.hostname' => $source, 'location.host' => $source,
            'location.origin' => 'https://' . $source, 'location.protocol' => 'https:',
        ];
    }

    private function expression(int &$i, int $depth = 0): ?string {
        if ($depth > 8) {
            $this->limited = true;
            return null;
        }
        $value = '';
        do {
            if (++$this->steps > 20000) {
                $this->limited = true;
                return null;
            }
            $part = $this->tokens[$i++] ?? '';
            if ($part === '(') {
                $piece = $this->expression($i, $depth + 1);
                if (($this->tokens[$i++] ?? '') !== ')') return null;
            } elseif (in_array($part, ['atob', 'decodeURIComponent'], true) && ($this->tokens[$i] ?? '') === '(') {
                ++$i;
                $arg = $this->expression($i, $depth + 1);
                if ($arg === null || ($this->tokens[$i++] ?? '') !== ')') return null;
                $piece = $part === 'atob' ? base64_decode($arg, true) : rawurldecode($arg);
            } elseif ($part !== '' && in_array($part[0], ['"', "'", chr(96)], true)) {
                $piece = str_replace(['\\/', '\\x2f', '\\x2F', '\\u002f', '\\u002F', '\\x3a', '\\x3A'], ['/', '/', '/', '/', '/', ':', ':'], substr($part, 1, -1));
                if ($part[0] === chr(96)) {
                    $count = 0;
                    $piece = preg_replace_callback('/\$\{ *([\w$.]+) *\}/', function ($match) use (&$count) {
                        return ++$count <= 12 ? ($this->values[$match[1]] ?? $match[0]) : $match[0];
                    }, $piece);
                    if (str_contains($piece, '$' . '{')) return null;
                }
            } elseif (ctype_digit($part)) {
                $piece = $part;
            } else {
                $piece = $this->values[$part] ?? null;
            }
            if (!is_string($piece) || strlen($value) + strlen($piece) > 2048) return null;
            $value .= $piece;
            if (($this->tokens[$i] ?? '') !== '+') break;
            ++$i;
        } while (true);
        return $value;
    }

    public function inspect(string $code): void {
        $pattern = <<<'RX'
~\G(?:\s++|//[^\r\n]*+|/\*.*?\*/|("(?:[^"\\]++|\\.)*+"|'(?:[^'\\]++|\\.)*+'|@TICK@(?:[^@TICK@\\]++|\\.)*+@TICK@|[\w$.]++|===?|=>|\+\+|.))~s
RX;
        $pattern = str_replace('@TICK@', chr(96), $pattern);
        $this->tokens = [];
        $length = strlen($code);
        for ($offset = 0; $offset < $length;) {
            if ($this->bytes >= 524288 || count($this->tokens) >= 50000 ||
                !preg_match($pattern, $code, $match, 0, $offset)) {
                $this->limited = true;
                break;
            }
            $offset += strlen($match[0]);
            $this->bytes += strlen($match[0]);
            if (isset($match[1])) $this->tokens[] = $match[1];
        }
        $this->walk(0, count($this->tokens), 0);
        $this->tokens = [];
    }

    // Only flat, literal options. Never evaluate arbitrary JavaScript or persist values.
    private function cookieCall(bool $library, int $pos, int $end): void {
        $name = null;
        $ttl = null;
        if ($library) {
            $name = $this->expression($pos);
            if (($this->tokens[$pos++] ?? '') !== ',') return;
            $this->expression($pos);
            if (($this->tokens[$pos++] ?? '') !== ',') return;
        }
        if (($this->tokens[$pos++] ?? '') !== '{') return;
        $limit = min($end, $pos + 64);
        while ($pos < $limit && ($this->tokens[$pos] ?? '') !== '}') {
            $field = trim($this->tokens[$pos++], chr(34) . chr(39));
            if (($this->tokens[$pos++] ?? '') !== ':') return;
            if (!$library && $field === 'name') {
                $name = $this->expression($pos);
            } elseif (($library && $field === 'expires') || (!$library && $field === 'maxAge')) {
                $number = $this->tokens[$pos++] ?? '';
                if (!ctype_digit($number) || strlen($number) > 10) return;
                $ttl = (int) $number * ($library ? DAY_IN_SECONDS : 1);
            } elseif (!$library && $field === 'expires') {
                if (array_slice($this->tokens, $pos, 4) !== ['Date.now', '(', ')', '+']) return;
                $pos += 4;
                $ms = $this->tokens[$pos++] ?? '';
                if (!ctype_digit($ms) || strlen($ms) > 13) return;
                $ttl = (int) ceil((int) $ms / 1000);
            } else {
                ++$pos;
            }
            if (($this->tokens[$pos] ?? '') === ',') ++$pos;
            elseif (($this->tokens[$pos] ?? '') !== '}') return;
        }
        if (($this->tokens[$pos] ?? '') !== '}' || ($this->tokens[$pos + 1] ?? '') !== ')' ||
            !$name || !$ttl || $ttl > 3155760000 || count($this->cookieHints) >= 40) return;
        $name = lifetime_name($name);
        if ($name !== null) $this->cookieHints[$name] = $ttl;
    }

    // Follow simple named calls and timer arguments in a local scope, with no I/O.
    private function walk(int $start, int $end, int $depth, array $functions = []): void {
        if ($depth > 5) {
            $this->limited = true;
            return;
        }
        $skip = [];
        for ($i = $start; $i < $end; ++$i) {
            if (++$this->work > 250000) {
                $this->limited = true;
                return;
            }
            if ($this->tokens[$i] !== 'function' || ($this->tokens[$i + 2] ?? '') !== '(') continue;
            $name = $this->tokens[$i + 1];
            $params = [];
            $j = $i + 3;
            while ($j < $end && $this->tokens[$j] !== ')' && count($params) < 8) {
                if ($this->tokens[$j] !== ',') $params[] = $this->tokens[$j];
                ++$j;
            }
            if (($this->tokens[$j] ?? '') !== ')' || ($this->tokens[$j + 1] ?? '') !== '{') continue;
            $first = $j + 2;
            $level = 1;
            for ($j = $first; $j < $end; ++$j) {
                if ($this->tokens[$j] === '{') ++$level;
                if ($this->tokens[$j] === '}' && --$level === 0) break;
            }
            if ($level !== 0) break;
            $functions[$name] = [$params, $first, $j];
            $skip[$i] = $j;
            $i = $j;
        }
        for ($i = $start; $i < $end; ++$i) {
            if (isset($skip[$i])) {
                $i = $skip[$i];
                continue;
            }
            $token = $this->tokens[$i];

            if ($this->steps >= 20000 || count($this->hosts) >= 50) {
                $this->limited = true;
                break;
            }
            $next = $this->tokens[$i + 1] ?? '';
            $pos = $i + 2;
            $operation = substr($token, (int) strrpos('.' . $token, '.'));
            $timer = in_array($operation, ['setTimeout', 'setInterval'], true);
            $fn = $timer ? ($this->tokens[$pos] ?? '') : $token;
            if ($next === '(' && isset($functions[$fn])) {
                [$params, $first, $last] = $functions[$fn];
                if ($timer) {
                    $pos += 2;
                    $this->expression($pos);
                    if (($this->tokens[$pos] ?? '') === ',') ++$pos;
                }
                $scope = $this->values;
                $args = [];
                foreach ($params as $param) {
                    $args[$param] = $this->expression($pos);
                    if (($this->tokens[$pos++] ?? '') !== ',') break;
                }
                foreach ($params as $param) $this->values[$param] = $args[$param] ?? null;
                $this->walk($first, $last, $depth + 1, $functions);
                $this->values = $scope;
                continue;
            }
            if ($next === '(' && in_array($token, ['Cookies.set', 'cookieStore.set', 'window.cookieStore.set'], true)) {
                $this->cookieCall($token === 'Cookies.set', $pos, $end);
                continue;
            }
            if ($next === '=' && in_array($token, ['document.cookie', 'window.document.cookie'], true)) {
                $line = $this->expression($pos);
                if ($line === null || !in_array($this->tokens[$pos] ?? '', ['', ',', ';', ')', '}'], true)
                    || !preg_match('/^\s*([a-zA-Z0-9_.-]{1,80})=/', $line, $match)) {
                    ++$this->unresolved;
                    continue;
                }
                $name = lifetime_name($match[1]);
                if ($name !== null) {
                    $seconds = header_seconds($line, time());
                    if ($seconds === 0) unset($this->cookieHints[$name]);
                    elseif ($seconds !== null && $seconds <= 3155760000 && count($this->cookieHints) < 40) {
                        $this->cookieHints[$name] = $seconds;
                    }
                }
                continue;
            }
            if ($next === '=' && in_array($operation, ['src', 'href', 'poster'], true)) {
                // A resource property assignment can also occur in a callback.
            } elseif ($next === '(' && in_array($operation, ['fetch', 'sendBeacon', 'import', 'WebSocket', 'EventSource', 'Worker'], true)) {
                // First argument is the destination.
            } elseif ($next === '(' && in_array($operation, ['open', 'setAttribute'], true)) {
                $first = strtolower((string) $this->expression($pos));
                if (!in_array($first, $operation === 'open' ? ['post', 'get', 'put', 'patch', 'head', 'delete'] : ['src', 'href', 'poster'], true)
                    || ($this->tokens[$pos++] ?? '') !== ',') continue;
            } elseif ($next === '=' && preg_match('/^[a-zA-Z_$][\w$.]{0,100}$/D', $token)) {
                unset($this->values[$token]);
                $value = $this->expression($pos);
                if ($value !== null && count($this->values) < 400 && in_array($this->tokens[$pos] ?? '', ['', ',', ';', ')', '}'], true)) {
                    $this->values[$token] = $value;
                }
                continue;
            } else {
                continue;
            }
            $value = $this->expression($pos);
            if ($value === null || !in_array($this->tokens[$pos] ?? '', ['', ',', ';', ')', '}'], true)) {
                ++$this->unresolved;
                continue;
            }
            if (preg_match('~^(?:(?:https?|wss?):)?//([a-z0-9][a-z0-9.-]{0,252})(?=[:/?#]|$)~iD', trim($value), $m)) {
                $this->hosts[strtolower($m[1])] = $operation;
            }
        }
    }
}

// Read only same-origin script assets, never the inferred tracking endpoints.
function local_script_url(string $base, string $src): ?string {
    $host = wp_parse_url($base, PHP_URL_HOST);
    $src = trim($src);
    if (str_starts_with($src, '//')) $src = 'https:' . $src;
    $parts = wp_parse_url($src);
    if (!$parts || ($parts['scheme'] ?? 'https') !== 'https' || isset($parts['user']) || isset($parts['port']) ||
        strtolower($parts['host'] ?? $host) !== $host || !in_array($host, frame_domains(), true)) return null;
    $path = $parts['path'] ?? '';
    if (!str_starts_with($path, '/')) {
        $path = preg_replace('~/[^/]*$~', '/', wp_parse_url($base, PHP_URL_PATH)) . $path;
    }
    if (!preg_match('~^/[a-zA-Z0-9_./-]{1,512}\.m?js$~iD', $path) || str_contains($path, '..') || str_starts_with($path, '//')) return null;
    return 'https://' . $host . $path;
}

function inspect_frame_scripts(string $url, string $html, array &$result, bool $loadAssets = true): void {
    $source = wp_parse_url($url, PHP_URL_HOST);
    $analysis = new FrameExpressions($source);
    $tags = new \WP_HTML_Tag_Processor($html);
    $stats = &$result['scripts'];
    $stats ??= ['checked' => 0, 'skipped' => 0, 'unresolved' => 0, 'limited' => false, 'pairs' => []];
    $assets = [];
    $count = 0;
    while ($tags->next_tag('SCRIPT')) {
        if (++$count > 40 || $analysis->limited) {
            $stats['limited'] = true;
            break;
        }
        $type = strtolower(trim(explode(';', (string) $tags->get_attribute('type'))[0]));
        if (!in_array($type, ['', 'module', 'application/javascript', 'text/javascript', 'application/ecmascript', 'text/ecmascript'], true)) continue;
        $src = $tags->get_attribute('src');
        if ($src === null) {
            $code = $tags->get_modifiable_text();
        } else {
            $asset = local_script_url($url, (string) $src);
            if (!$loadAssets || !$asset || isset($assets[$asset]) || count($assets) >= 2) {
                ++$stats['skipped'];
                continue;
            }
            $assets[$asset] = true;
            $response = audit_get($asset, [
                'timeout' => 3, 'redirection' => 0, 'limit_response_size' => 262144,
                'cookies' => [], 'user-agent' => 'KuesteConsent/' . VERSION,
            ], $client);
            if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200 ||
                !preg_match('~^(?:text|application)/(?:x-)?(?:java|ecma)script(?:\s*;|$)~i', (string) wp_remote_retrieve_header($response, 'content-type'))) {
                ++$stats['skipped'];
                continue;
            }
            $headers = frame_cookie_headers($response);
            frame_cookie_rows($result, $source, 'script', $headers);
            collect_client_result($result, $source, 'script', $headers, $client);
            $code = wp_remote_retrieve_body($response);
            if (strlen($code) >= 262144) $stats['limited'] = true;
        }
        if ($code !== '') {
            $analysis->inspect($code);
            ++$stats['checked'];
        }
    }
    frame_cookie_rows($result, $source, 'code', $analysis->cookieHints);
    $stats['unresolved'] += $analysis->unresolved;
    $stats['limited'] = $stats['limited'] || $analysis->limited;
    foreach ($analysis->hosts as $host => $operation) {
        if (count($stats['pairs']) >= 100) {
            $stats['limited'] = true;
            break;
        }
        $stats['pairs'][$source . '>' . $host] = [$source, $host, $operation];
    }
}

function render_script_results(): void {
    $scan = get_option('kvc_frame_html', []);
    $stats = $scan['scripts'] ?? [];
    ?>
    <section class="kvc-panel" id="kvc-local">
        <h2>Lokale JavaScript-Analyse für Frames</h2>
        <p>WP-Cron wertet öffentlich eingebettete Skripte und berechnete Zieladressen täglich auf dem Webserver aus. Dafür ist kein geöffneter Browser nötig.</p>
        <div class="kvc-cloud-stats">
            <div>Geprüfte Skripte<strong><?php echo (int) ($stats['checked'] ?? 0); ?></strong></div>
            <div>Übersprungene Skripte<strong><?php echo (int) ($stats['skipped'] ?? 0); ?></strong></div>
            <div>Offene Ausdrücke<strong><?php echo (int) ($stats['unresolved'] ?? 0); ?></strong></div>
        </div>
        <p><?php echo esc_html($stats ? 'Letzter Lauf am ' . wp_date('d.m.Y H:i', $scan['time']) .
            (!empty($stats['limited']) ? ' · Scanlimit erreicht' : '') : 'Bisher keine Frame-Skripte ausgewertet.'); ?>
        Ziele sind Codehinweise. Bedingungen, Nutzeraktionen und Serverantworten können das tatsächliche Verhalten ändern.</p>
        <?php foreach ($stats['pairs'] ?? [] as [$source, $host, $kind]) : ?>
            <div class="kvc-check"><strong><?php echo esc_html($source . ' → ' . $host); ?></strong><code><?php echo esc_html($kind); ?></code></div>
        <?php endforeach; ?>
    </section>
    <?php
}
