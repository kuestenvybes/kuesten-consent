<?php
namespace Kueste\Consent;

defined('ABSPATH') || exit;

// Only parse files with cURL references. No third-party code is loaded or rewritten.
function find_curl_calls(string $code, string $relative, array &$result): void {
    if (stripos($code, 'curl_') === false) {
        return;
    }
    if (!class_exists(\PhpToken::class)) {
        ++$result['skipped'];
        return;
    }
    $tokens = array_values(array_filter(\PhpToken::tokenize($code), static fn($token) => !$token->isIgnorable()));
    $variables = [];
    $aliases = [];
    $found = false;
    $namespace = '';
    $depth = 0;
    $bracket = null;
    foreach ($tokens as $i => $token) {
        $name = strtolower(ltrim($token->text, '\\'));
        $next = $tokens[$i + 1]->text ?? '';
        if ($token->id === T_NAMESPACE) {
            $namespace = $next === '{' ? '' : $next;
            $bracket = ($tokens[$i + 2]->text ?? '') === '{' ? $depth : null;
        }
        if ($token->text === '{' || $token->id === T_DOLLAR_OPEN_CURLY_BRACES) {
            ++$depth;
        } elseif ($token->text === '}' && --$depth === $bracket) {
            $namespace = '';
        }
        if ($namespace && $token->id === T_STRING && in_array($name, ['curl_exec', 'curl_multi_info_read', 'curl_multi_add_handle'], true)
            && $next === '(' && !in_array($tokens[$i - 1]->id ?? 0, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true)) {
            if (($tokens[$i - 1]->id ?? 0) === T_FUNCTION) {
                $result['declared'][$namespace][$name] = true;
            } elseif (count($result['probes'] ?? []) < 60) {
                $result['probes'][$namespace][$name] = true;
                if ($name === 'curl_exec' || $name === 'curl_multi_add_handle') $result['file_names'][$namespace] = true;
            }
        }
        if ($token->text === '{' || $token->text === '}') {
            $variables = [];
        }
        if ($token->id === T_VARIABLE && $next === '=') {
            unset($variables[$token->text]);
            $value = $tokens[$i + 2] ?? null;
            if ($value && $value->id === T_CONSTANT_ENCAPSED_STRING) {
                $variables[$token->text] = substr($value->text, 1, -1);
            }
        }
        if (in_array($name, ['curl_exec', 'curl_multi_exec'], true) && strtolower($next) === 'as') {
            $aliases[strtolower($tokens[$i + 2]->text ?? '')] = $name;
        }
        $name = $aliases[$name] ?? $name;
        if ($token->id === T_VARIABLE && $next === '(') {
            $name = strtolower($variables[$token->text] ?? '');
        }
        if (in_array($name, ['call_user_func', 'call_user_func_array'], true) && $next === '(') {
            $name = strtolower(trim($tokens[$i + 2]->text ?? '', "'\"\\"));
        }
        $previous = $tokens[$i - 1]->id ?? 0;
        if (in_array($previous, [T_FUNCTION, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true)) {
            continue;
        }
        if ($next === '(' && in_array($name, ['curl_exec', 'curl_multi_exec', 'curl_init', 'curl_setopt', 'curl_setopt_array'], true)) {
            $found = true;
            if (in_array($name, ['curl_exec', 'curl_multi_exec'], true)) {
                ++$result['calls'];
                if (count($result['locations']) < 40) {
                    $result['locations'][] = $relative . ':' . $token->line . ' · ' . $name;
                }
            }
        }
        if (($name === 'curl_init' && $next === '(') || ($name === 'curlopt_url' && in_array($next, [',', '=>'], true))) {
            $arg = $tokens[$i + 2] ?? null;
            if (!$arg) {
                continue;
            }
            $url = $arg->id === T_VARIABLE ? ($variables[$arg->text] ?? '') : trim($arg->text, "'\"");
            if (count($result['hosts']) < 40 && preg_match('~^https?://([a-z0-9.-]{1,253})(?:[:/?]|$)~i', $url, $match)) {
                $result['hosts'][strtolower($match[1])] = true;
            }
        }
    }
    if ($found) {
        ++$result['hits'];
    }
}
