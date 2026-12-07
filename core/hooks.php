<?php
/**
 * Baustein CMS – Hooks (Aktionen und Filter) für Plugins und Themes
 *
 *   add_action('head', function () { echo '<meta name="x" content="y">'; });
 *   add_filter('the_title', function ($title) { return strtoupper($title); });
 */
defined('CMS') or exit;

$GLOBALS['BS_HOOKS'] = [];

function add_action(string $hook, callable $cb, int $priority = 10): void
{
    $GLOBALS['BS_HOOKS'][$hook][$priority][] = $cb;
}

function add_filter(string $hook, callable $cb, int $priority = 10): void
{
    add_action($hook, $cb, $priority);
}

function _hook_callbacks(string $hook): array
{
    if (empty($GLOBALS['BS_HOOKS'][$hook])) {
        return [];
    }
    ksort($GLOBALS['BS_HOOKS'][$hook]);
    $out = [];
    foreach ($GLOBALS['BS_HOOKS'][$hook] as $list) {
        foreach ($list as $cb) {
            $out[] = $cb;
        }
    }
    return $out;
}

function do_action(string $hook, ...$args): void
{
    foreach (_hook_callbacks($hook) as $cb) {
        $cb(...$args);
    }
}

function apply_filters(string $hook, $value, ...$args)
{
    foreach (_hook_callbacks($hook) as $cb) {
        $value = $cb($value, ...$args);
    }
    return $value;
}

function has_hook(string $hook): bool
{
    return !empty($GLOBALS['BS_HOOKS'][$hook]);
}
