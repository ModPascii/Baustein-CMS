<?php
/**
 * Theme „Fjord“: ruhige Humanist-Schrift, solange unter Design die Systemschrift eingestellt ist.
 * Wer unter „Anpassen“ eine andere Schrift wählt, bekommt diese.
 */
defined('CMS') or exit;

add_action('head', function () {
    $stack = (string) (font_stacks()['humanist']['css'] ?? '');
    if ($stack === '') {
        return;
    }
    $css = '';
    if (setting('font_body', 'system') === 'system') {
        $css .= '--font-body:' . $stack . ';';
    }
    if (setting('font_heading', 'system') === 'system') {
        $css .= '--font-heading:' . $stack . ';';
    }
    if ($css !== '') {
        echo '<style>:root{' . $css . "}</style>\n";
    }
});
