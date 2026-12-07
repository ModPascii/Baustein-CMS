<?php
/**
 * Baustein CMS – Plugins
 *
 * Ein Plugin liegt in plugins/<name>/plugin.php und beginnt mit einem Kommentar:
 *
 *   /**
 *    * Plugin Name: Mein Plugin
 *    * Description: Was das Plugin macht
 *    * Version: 1.0
 *    * Author: Ich
 *    *\/
 */
defined('CMS') or exit;

$GLOBALS['BS_ADMIN_PAGES'] = [];

function list_plugins(): array
{
    $out = [];
    foreach (glob(CMS_ROOT . '/plugins/*/plugin.php') ?: [] as $file) {
        $slug = basename(dirname($file));
        if (!preg_match('/^[a-z0-9_\-]+$/i', $slug)) {
            continue;
        }
        $head = (string) file_get_contents($file, false, null, 0, 8192);
        $meta = ['name' => $slug, 'description' => '', 'version' => '', 'author' => ''];
        foreach (['name' => 'Plugin Name', 'description' => 'Description', 'version' => 'Version', 'author' => 'Author'] as $k => $label) {
            if (preg_match('/^[ \t\/*#@]*' . preg_quote($label, '/') . ':(.*)$/mi', $head, $m)) {
                $meta[$k] = trim($m[1]);
            }
        }
        $meta['slug'] = $slug;
        $meta['file'] = $file;
        $out[$slug] = $meta;
    }
    ksort($out);
    return $out;
}

function active_plugins(): array
{
    $list = json_decode((string) setting('active_plugins', '[]'), true);
    return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
}

function set_active_plugins(array $list): void
{
    set_setting('active_plugins', json_encode(array_values(array_unique($list))));
}

function load_plugins(): void
{
    $active = active_plugins();
    $broken = [];
    foreach ($active as $slug) {
        if (!preg_match('/^[a-z0-9_\-]+$/i', $slug)) {
            continue;
        }
        $file = CMS_ROOT . '/plugins/' . $slug . '/plugin.php';
        if (!is_file($file)) {
            $broken[] = $slug;
            continue;
        }
        try {
            include_once $file;
        } catch (Throwable $e) {
            $broken[] = $slug;
            error_log('Baustein CMS: Plugin "' . $slug . '" wurde wegen eines Fehlers deaktiviert: ' . $e->getMessage());
        }
    }
    if ($broken) {
        set_active_plugins(array_diff($active, $broken));
        set_setting('plugin_errors', json_encode($broken));
    }
}

/**
 * Eigene Seite im Verwaltungsbereich anlegen (für Plugins).
 *
 *   add_admin_page('mein-plugin', 'Mein Plugin', function () { echo 'Hallo'; });
 */
function add_admin_page(string $slug, string $title, callable $render, string $cap = 'manage_settings'): void
{
    $GLOBALS['BS_ADMIN_PAGES'][$slug] = ['title' => $title, 'render' => $render, 'cap' => $cap];
}

function plugin_admin_pages(): array
{
    return $GLOBALS['BS_ADMIN_PAGES'];
}
