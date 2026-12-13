<?php
/**
 * Baustein CMS – Hinweis auf Baustein CMS und seinen Urheber
 *
 * „Erstellt mit Baustein CMS · © 2026 Pascii“ steht auf jeder Seite der Website, in der
 * Verwaltung und im Installations-Assistenten. Der Hinweis hängt an keiner Einstellung,
 * keinem Theme und keinem Plugin. Deshalb lässt er sich im Verwaltungsbereich weder
 * ändern noch abschalten.
 */
defined('CMS') or exit;

const CMS_AUTHOR = 'Pascii';
const CMS_AUTHOR_URL = 'https://github.com/ModPascii';
const CMS_HOMEPAGE = 'https://github.com/ModPascii/baustein-cms';
const CMS_CREDIT_SINCE = 2026;

/*
 * Spendenlink für die Box „Baustein CMS unterstützen“ im Dashboard.
 * Steht hier '' und liefert die Update-Info keinen Link mit, bleibt die Box unsichtbar.
 * Der Link lässt sich auch ohne neue Version ändern, siehe donate_url() in core/updates.php.
 */
const CMS_DONATE_URL = 'https://github.com/sponsors/ModPascii';

/** Jahr für das Copyright: „2026“, ab dem nächsten Jahr ein Zeitraum wie „2026–2027“ */
function cms_credit_years(?int $year = null): string
{
    $year = $year ?? (int) date('Y');
    return $year > CMS_CREDIT_SINCE ? CMS_CREDIT_SINCE . '–' . $year : (string) CMS_CREDIT_SINCE;
}

/**
 * Der Hinweis als HTML. „Baustein CMS“ führt zur Projektseite, „Pascii“ zum GitHub-Profil.
 * Die Angaben im style-Attribut sind mit !important versehen. So kann auch „Eigenes CSS“
 * unter Design den Hinweis nicht ausblenden, verschieben oder unsichtbar machen.
 * Die Farbe kommt aus der Umgebung, damit er in hellen und dunklen Designs lesbar ist.
 */
function cms_credit_html(): string
{
    $lock = static function (array $css): string {
        $out = '';
        foreach ($css as $prop => $value) {
            $out .= $prop . ':' . $value . '!important;';
        }
        return $out;
    };
    $visible = [
        'visibility' => 'visible', 'opacity' => '1', 'position' => 'static', 'transform' => 'none',
        'clip-path' => 'none', 'filter' => 'none', 'width' => 'auto', 'height' => 'auto',
        'max-height' => 'none', 'overflow' => 'visible', 'text-indent' => '0', 'color' => 'inherit',
    ];
    $box = $lock(['display' => 'block', 'margin' => '0', 'padding' => '4px 16px 20px', 'font-size' => '13px',
        'line-height' => '1.5', 'text-align' => 'center', 'background' => 'none', 'border' => '0'] + $visible);
    $text = $lock(['display' => 'inline', 'font-size' => '13px', 'opacity' => '.72'] + $visible);
    $link = $lock(['display' => 'inline', 'font-size' => '13px', 'text-decoration' => 'underline',
        'text-underline-offset' => '2px'] + $visible);

    $a = static function (string $url, string $label) use ($link): string {
        return '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" style="' . $link . '">'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a>';
    };

    return '<div class="bs-credit" style="' . $box . '"><span style="' . $text . '">Erstellt mit '
        . $a(CMS_HOMEPAGE, 'Baustein CMS') . ' · © ' . cms_credit_years() . ' ' . $a(CMS_AUTHOR_URL, CMS_AUTHOR) . '</span></div>';
}

/**
 * Hinweis in eine fertige Seite einsetzen.
 * Er kommt ans Ende der Fußzeile des Themes (<footer class="site-footer">) und übernimmt so deren
 * Farben. Hat ein Theme keine solche Fußzeile, kommt er direkt vor </body>.
 */
function insert_cms_credit(string $html): string
{
    $credit = cms_credit_html();
    if (preg_match('~<footer\b[^>]*\bclass\s*=\s*["\'][^"\']*\bsite-footer\b[^>]*>~i', $html, $m, PREG_OFFSET_CAPTURE)) {
        $close = stripos($html, '</footer>', $m[0][1] + strlen($m[0][0]));
        if ($close !== false) {
            return substr_replace($html, $credit, $close, 0);
        }
    }
    $body = strripos($html, '</body>');
    if ($body !== false) {
        return substr_replace($html, $credit, $body, 0);
    }
    return $html . $credit;
}
