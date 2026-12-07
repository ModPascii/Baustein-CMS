<?php
/**
 * Baustein CMS – mitgelieferte Blöcke
 */
defined('CMS') or exit;

$ALIGN = ['left' => 'Links', 'center' => 'Zentriert', 'right' => 'Rechts'];

/* Überschrift ------------------------------------------------------------- */
register_block('heading', [
    'label' => 'Überschrift',
    'icon' => bs_icon('heading'),
    'category' => 'text',
    'fields' => [
        ['name' => 'text', 'type' => 'text', 'label' => 'Text', 'big' => true, 'placeholder' => 'Überschrift eingeben …', 'summary' => true],
        ['name' => 'level', 'type' => 'select', 'label' => 'Größe', 'default' => 'h2', 'half' => true,
            'options' => ['h1' => 'H1 – sehr groß', 'h2' => 'H2 – groß', 'h3' => 'H3 – mittel', 'h4' => 'H4 – klein']],
        ['name' => 'align', 'type' => 'select', 'label' => 'Ausrichtung', 'default' => 'left', 'options' => $ALIGN, 'half' => true],
    ],
    'render' => function (array $d) {
        $text = trim((string) bd($d, 'text'));
        if ($text === '') {
            return '';
        }
        $lvl = bd_choice($d, 'level', ['h1', 'h2', 'h3', 'h4'], 'h2');
        $align = bd_choice($d, 'align', ['left', 'center', 'right'], 'left');
        return '<' . $lvl . ' class="align-' . $align . '">' . e($text) . '</' . $lvl . '>';
    },
]);

/* Text ---------------------------------------------------------------------- */
register_block('text', [
    'label' => 'Text',
    'icon' => bs_icon('text'),
    'category' => 'text',
    'fields' => [
        ['name' => 'content', 'type' => 'richtext', 'label' => '', 'placeholder' => 'Schreibe etwas …', 'summary' => true],
        ['name' => 'size', 'type' => 'select', 'label' => 'Schriftgröße', 'default' => 'normal', 'half' => true,
            'options' => ['small' => 'Klein', 'normal' => 'Normal', 'large' => 'Groß (Einleitung)']],
        ['name' => 'align', 'type' => 'select', 'label' => 'Ausrichtung', 'default' => 'left', 'half' => true,
            'options' => $ALIGN],
    ],
    'render' => function (array $d) {
        $html = sanitize_html((string) bd($d, 'content'));
        if ($html === '') {
            return '';
        }
        $size = bd_choice($d, 'size', ['small', 'normal', 'large'], 'normal');
        $align = bd_choice($d, 'align', ['left', 'center', 'right'], 'left');
        return '<div class="rt size-' . $size . ' align-' . $align . '">' . $html . '</div>';
    },
]);

/* Bild ---------------------------------------------------------------------- */
register_block('image', [
    'label' => 'Bild',
    'icon' => bs_icon('image'),
    'category' => 'media',
    'fields' => [
        ['name' => 'image', 'type' => 'image', 'label' => 'Bild'],
        ['name' => 'alt', 'type' => 'text', 'label' => 'Alternativtext', 'help' => 'Beschreibt das Bild für Screenreader und Suchmaschinen. Leer = Text aus der Mediathek.'],
        ['name' => 'caption', 'type' => 'text', 'label' => 'Bildunterschrift', 'summary' => true],
        ['name' => 'size', 'type' => 'select', 'label' => 'Größe', 'default' => 'full', 'half' => true,
            'options' => ['small' => 'Klein', 'medium' => 'Mittel', 'full' => 'Volle Breite']],
        ['name' => 'align', 'type' => 'select', 'label' => 'Ausrichtung', 'default' => 'center', 'half' => true, 'options' => $ALIGN],
        ['name' => 'link', 'type' => 'url', 'label' => 'Link (optional)'],
        ['name' => 'rounded', 'type' => 'checkbox', 'label' => 'Abgerundete Ecken', 'default' => true, 'half' => true],
        ['name' => 'shadow', 'type' => 'checkbox', 'label' => 'Schatten', 'default' => false, 'half' => true],
    ],
    'render' => function (array $d) {
        $img = img_value(bd($d, 'image'));
        if ($img['src'] === '') {
            return '';
        }
        $alt = trim((string) bd($d, 'alt'));
        $size = bd_choice($d, 'size', ['small', 'medium', 'full'], 'full');
        $blockWidth = (string) bd($d, '_width', '');
        $sizes = $size === 'small' ? '(max-width: 700px) 100vw, 360px'
            : ($size === 'medium' ? '(max-width: 800px) 100vw, 560px'
            : ($blockWidth === 'full' ? '100vw' : ($blockWidth === 'wide' ? '(max-width: 1240px) 100vw, 1200px' : '(max-width: 800px) 100vw, 760px')));
        $tag = img_tag($img, '', $alt !== '' ? $alt : $img['alt'], true, $sizes);
        $link = resolve_link((string) bd($d, 'link'));
        if ($link !== '') {
            $tag = '<a' . link_attrs($link, is_external_link($link)) . '>' . $tag . '</a>';
        }
        $cls = 'img size-' . bd_choice($d, 'size', ['small', 'medium', 'full'], 'full')
            . ' align-' . bd_choice($d, 'align', ['left', 'center', 'right'], 'center')
            . (bd_bool($d, 'rounded', true) ? ' is-rounded' : '')
            . (bd_bool($d, 'shadow') ? ' has-shadow' : '');
        $cap = trim((string) bd($d, 'caption'));
        return '<figure class="' . $cls . '">' . $tag . ($cap !== '' ? '<figcaption>' . e($cap) . '</figcaption>' : '') . '</figure>';
    },
]);

/* Bild + Text --------------------------------------------------------------- */
register_block('mediatext', [
    'label' => 'Bild + Text',
    'icon' => bs_icon('mediatext'),
    'category' => 'layout',
    'width' => 'wide',
    'description' => 'Bild auf einer Seite, Text auf der anderen',
    'fields' => [
        ['name' => 'image', 'type' => 'image', 'label' => 'Bild'],
        ['name' => 'title', 'type' => 'text', 'label' => 'Überschrift', 'summary' => true],
        ['name' => 'content', 'type' => 'richtext', 'label' => 'Text'],
        ['name' => 'button_text', 'type' => 'text', 'label' => 'Button-Text', 'half' => true],
        ['name' => 'button_url', 'type' => 'url', 'label' => 'Button-Link', 'half' => true],
        ['name' => 'side', 'type' => 'select', 'label' => 'Bild-Position', 'default' => 'left', 'half' => true,
            'options' => ['left' => 'Bild links', 'right' => 'Bild rechts']],
        ['name' => 'valign', 'type' => 'select', 'label' => 'Vertikal', 'default' => 'center', 'half' => true,
            'options' => ['top' => 'Oben', 'center' => 'Mittig']],
    ],
    'render' => function (array $d) {
        $img = img_value(bd($d, 'image'));
        $side = bd_choice($d, 'side', ['left', 'right'], 'left');
        $valign = bd_choice($d, 'valign', ['top', 'center'], 'center');
        $h = '<div class="mediatext side-' . $side . ' valign-' . $valign . '">';
        $h .= '<div class="mt-media">' . ($img['src'] !== '' ? img_tag($img, 'is-rounded', null, true, '(max-width: 800px) 100vw, 600px') : '<div class="mt-placeholder"></div>') . '</div>';
        $h .= '<div class="mt-content">';
        $title = trim((string) bd($d, 'title'));
        if ($title !== '') {
            $h .= '<h2>' . e($title) . '</h2>';
        }
        $h .= '<div class="rt">' . sanitize_html((string) bd($d, 'content')) . '</div>';
        $bt = trim((string) bd($d, 'button_text'));
        if ($bt !== '') {
            $href = resolve_link((string) bd($d, 'button_url')) ?: '#';
            $h .= '<p class="btn-row"><a class="btn btn-primary"' . link_attrs($href, is_external_link($href)) . '>' . e($bt) . '</a></p>';
        }
        return $h . '</div></div>';
    },
]);

/* Button -------------------------------------------------------------------- */
register_block('button', [
    'label' => 'Button',
    'icon' => bs_icon('button'),
    'category' => 'text',
    'fields' => [
        ['name' => 'text', 'type' => 'text', 'label' => 'Beschriftung', 'default' => 'Mehr erfahren', 'half' => true, 'summary' => true],
        ['name' => 'url', 'type' => 'url', 'label' => 'Link', 'half' => true],
        ['name' => 'style', 'type' => 'select', 'label' => 'Stil', 'default' => 'primary', 'half' => true,
            'options' => ['primary' => 'Gefüllt (Akzentfarbe)', 'outline' => 'Umrandet', 'dark' => 'Dunkel']],
        ['name' => 'size', 'type' => 'select', 'label' => 'Größe', 'default' => 'normal', 'half' => true,
            'options' => ['normal' => 'Normal', 'large' => 'Groß']],
        ['name' => 'align', 'type' => 'select', 'label' => 'Ausrichtung', 'default' => 'left', 'half' => true, 'options' => $ALIGN],
        ['name' => 'new_tab', 'type' => 'checkbox', 'label' => 'In neuem Tab öffnen', 'half' => true],
    ],
    'render' => function (array $d) {
        $text = trim((string) bd($d, 'text'));
        if ($text === '') {
            return '';
        }
        $href = resolve_link((string) bd($d, 'url')) ?: '#';
        $cls = 'btn btn-' . bd_choice($d, 'style', ['primary', 'outline', 'dark'], 'primary')
            . ' btn-' . bd_choice($d, 'size', ['normal', 'large'], 'normal');
        return '<div class="btn-row align-' . bd_choice($d, 'align', ['left', 'center', 'right'], 'left') . '">'
            . '<a class="' . $cls . '"' . link_attrs($href, bd_bool($d, 'new_tab')) . '>' . e($text) . '</a></div>';
    },
]);

/* Spalten ------------------------------------------------------------------- */
register_block('columns', [
    'label' => 'Spalten',
    'icon' => bs_icon('columns'),
    'category' => 'layout',
    'width' => 'wide',
    'nestable' => false,
    'description' => '2 bis 4 Spalten mit beliebigen Blöcken',
    'fields' => [
        ['name' => 'count', 'type' => 'select', 'label' => 'Anzahl Spalten', 'default' => '2', 'refresh' => true, 'half' => true,
            'options' => ['2' => '2 Spalten', '3' => '3 Spalten', '4' => '4 Spalten']],
        ['name' => 'ratio', 'type' => 'select', 'label' => 'Aufteilung (bei 2 Spalten)', 'default' => 'equal', 'half' => true,
            'options' => ['equal' => 'Gleich breit', '2-1' => 'Links breiter (2:1)', '1-2' => 'Rechts breiter (1:2)']],
        ['name' => 'valign', 'type' => 'select', 'label' => 'Vertikale Ausrichtung', 'default' => 'top', 'half' => true,
            'options' => ['top' => 'Oben', 'center' => 'Mittig', 'bottom' => 'Unten']],
        ['name' => 'columns', 'type' => 'columns', 'label' => ''],
    ],
    'render' => function (array $d) {
        $count = (int) bd_choice($d, 'count', ['2', '3', '4'], '2');
        $cols = is_array($d['columns'] ?? null) ? $d['columns'] : [];
        $ratio = $count === 2 ? bd_choice($d, 'ratio', ['equal', '2-1', '1-2'], 'equal') : 'equal';
        $h = '<div class="cols cols-' . $count . ' ratio-' . $ratio . ' valign-' . bd_choice($d, 'valign', ['top', 'center', 'bottom'], 'top') . '">';
        for ($i = 0; $i < $count; $i++) {
            $blocks = $cols[$i]['blocks'] ?? [];
            $h .= '<div class="col">' . render_blocks(is_array($blocks) ? $blocks : [], true) . '</div>';
        }
        return $h . '</div>';
    },
]);

/* Hero / Titelbild ---------------------------------------------------------- */
register_block('hero', [
    'label' => 'Hero-Bereich',
    'icon' => bs_icon('hero'),
    'category' => 'layout',
    'width' => 'full',
    'nestable' => false,
    'description' => 'Großer Titelbereich mit Hintergrundbild und Buttons',
    'fields' => [
        ['name' => 'title', 'type' => 'text', 'label' => 'Titel', 'big' => true, 'summary' => true],
        ['name' => 'text', 'type' => 'textarea', 'label' => 'Untertitel', 'rows' => 2],
        ['name' => 'image', 'type' => 'image', 'label' => 'Hintergrundbild (optional)'],
        ['name' => 'button_text', 'type' => 'text', 'label' => 'Button 1 – Text', 'half' => true],
        ['name' => 'button_url', 'type' => 'url', 'label' => 'Button 1 – Link', 'half' => true],
        ['name' => 'button2_text', 'type' => 'text', 'label' => 'Button 2 – Text', 'half' => true],
        ['name' => 'button2_url', 'type' => 'url', 'label' => 'Button 2 – Link', 'half' => true],
        ['name' => 'height', 'type' => 'select', 'label' => 'Höhe', 'default' => 'm', 'half' => true,
            'options' => ['s' => 'Klein', 'm' => 'Mittel', 'l' => 'Groß', 'screen' => 'Ganzer Bildschirm']],
        ['name' => 'align', 'type' => 'select', 'label' => 'Ausrichtung', 'default' => 'center', 'half' => true,
            'options' => ['left' => 'Links', 'center' => 'Zentriert']],
        ['name' => 'overlay', 'type' => 'range', 'label' => 'Abdunklung des Bildes', 'default' => 45, 'min' => 0, 'max' => 90, 'step' => 5, 'unit' => '%', 'half' => true],
        ['name' => 'level', 'type' => 'select', 'label' => 'Titel-Ebene', 'default' => 'h1', 'half' => true,
            'options' => ['h1' => 'H1 (Haupttitel der Seite)', 'h2' => 'H2']],
    ],
    'render' => function (array $d) {
        $img = img_value(bd($d, 'image'));
        $overlay = max(0, min(90, (int) bd($d, 'overlay', 45))) / 100;
        $cls = 'hero h-' . bd_choice($d, 'height', ['s', 'm', 'l', 'screen'], 'm')
            . ' align-' . bd_choice($d, 'align', ['left', 'center'], 'center')
            . ($img['src'] !== '' ? ' has-image' : '');
        $h = '<div class="' . $cls . '" style="--overlay:' . $overlay . '">';
        if ($img['src'] !== '') {
            $h .= img_tag($img, 'hero-bg', '', false, '100vw');
        }
        $h .= '<div class="hero-content">';
        $lvl = bd_choice($d, 'level', ['h1', 'h2'], 'h1');
        $title = trim((string) bd($d, 'title'));
        if ($title !== '') {
            $h .= '<' . $lvl . ' class="hero-title">' . e($title) . '</' . $lvl . '>';
        }
        $text = trim((string) bd($d, 'text'));
        if ($text !== '') {
            $h .= '<p class="hero-text">' . nl2br(e($text)) . '</p>';
        }
        $btns = '';
        foreach ([['button_text', 'button_url', 'btn-primary'], ['button2_text', 'button2_url', 'btn-ghost']] as [$t, $u, $c]) {
            $bt = trim((string) bd($d, $t));
            if ($bt !== '') {
                $href = resolve_link((string) bd($d, $u)) ?: '#';
                $btns .= '<a class="btn btn-large ' . $c . '"' . link_attrs($href, is_external_link($href)) . '>' . e($bt) . '</a>';
            }
        }
        if ($btns !== '') {
            $h .= '<div class="btn-row">' . $btns . '</div>';
        }
        return $h . '</div></div>';
    },
]);

/* Kacheln / Vorteile -------------------------------------------------------- */
register_block('features', [
    'label' => 'Kacheln',
    'icon' => bs_icon('features'),
    'category' => 'layout',
    'width' => 'wide',
    'description' => 'Vorteile, Leistungen oder Angebote als Kacheln',
    'fields' => [
        ['name' => 'items', 'type' => 'repeater', 'label' => 'Kacheln', 'add_label' => 'Kachel hinzufügen', 'item_label' => 'title',
            'default' => [
                ['icon' => '⚡', 'title' => 'Schnell', 'text' => 'Beschreibe hier einen Vorteil.', 'link' => ''],
                ['icon' => '🔒', 'title' => 'Sicher', 'text' => 'Beschreibe hier einen Vorteil.', 'link' => ''],
                ['icon' => '❤️', 'title' => 'Einfach', 'text' => 'Beschreibe hier einen Vorteil.', 'link' => ''],
            ],
            'fields' => [
                ['name' => 'icon', 'type' => 'text', 'label' => 'Symbol (Emoji)', 'half' => true],
                ['name' => 'title', 'type' => 'text', 'label' => 'Titel', 'half' => true],
                ['name' => 'text', 'type' => 'textarea', 'label' => 'Text', 'rows' => 2],
                ['name' => 'link', 'type' => 'url', 'label' => 'Link (optional)'],
            ]],
        ['name' => 'cols', 'type' => 'select', 'label' => 'Spalten', 'default' => '3', 'half' => true,
            'options' => ['2' => '2', '3' => '3', '4' => '4']],
        ['name' => 'style', 'type' => 'select', 'label' => 'Stil', 'default' => 'cards', 'half' => true,
            'options' => ['cards' => 'Karten', 'plain' => 'Schlicht', 'centered' => 'Zentriert']],
        ['name' => 'link_text', 'type' => 'text', 'label' => 'Link-Beschriftung', 'default' => 'Mehr erfahren'],
    ],
    'render' => function (array $d) {
        $items = is_array($d['items'] ?? null) ? $d['items'] : [];
        if (!$items) {
            return '';
        }
        $h = '<div class="features cols-' . bd_choice($d, 'cols', ['2', '3', '4'], '3') . ' style-' . bd_choice($d, 'style', ['cards', 'plain', 'centered'], 'cards') . '">';
        $more = trim((string) bd($d, 'link_text', 'Mehr erfahren'));
        foreach ($items as $it) {
            if (!is_array($it)) {
                continue;
            }
            $h .= '<div class="feature">';
            if (trim((string) ($it['icon'] ?? '')) !== '') {
                $h .= '<div class="feature-icon" aria-hidden="true">' . e($it['icon']) . '</div>';
            }
            if (trim((string) ($it['title'] ?? '')) !== '') {
                $h .= '<h3>' . e($it['title']) . '</h3>';
            }
            if (trim((string) ($it['text'] ?? '')) !== '') {
                $h .= '<p>' . nl2br(e($it['text'])) . '</p>';
            }
            $link = resolve_link((string) ($it['link'] ?? ''));
            if ($link !== '') {
                $h .= '<a class="more"' . link_attrs($link, is_external_link($link)) . '>' . e($more) . ' <span aria-hidden="true">→</span></a>';
            }
            $h .= '</div>';
        }
        return $h . '</div>';
    },
]);

/* Galerie ------------------------------------------------------------------- */
register_block('gallery', [
    'label' => 'Galerie',
    'icon' => bs_icon('gallery'),
    'category' => 'media',
    'width' => 'wide',
    'fields' => [
        ['name' => 'images', 'type' => 'images', 'label' => 'Bilder'],
        ['name' => 'cols', 'type' => 'select', 'label' => 'Spalten', 'default' => '3', 'half' => true,
            'options' => ['2' => '2', '3' => '3', '4' => '4', '5' => '5']],
        ['name' => 'crop', 'type' => 'checkbox', 'label' => 'Quadratisch zuschneiden', 'default' => true, 'half' => true],
        ['name' => 'lightbox', 'type' => 'checkbox', 'label' => 'Bei Klick groß anzeigen', 'default' => true],
    ],
    'render' => function (array $d) {
        $imgs = is_array($d['images'] ?? null) ? $d['images'] : [];
        if (!$imgs) {
            return '';
        }
        $lb = bd_bool($d, 'lightbox', true);
        $cols = (int) bd_choice($d, 'cols', ['2', '3', '4', '5'], '3');
        $sizes = '(max-width: 640px) 50vw, ' . (int) round(1200 / $cols) . 'px';
        $h = '<div class="gallery cols-' . bd_choice($d, 'cols', ['2', '3', '4', '5'], '3') . (bd_bool($d, 'crop', true) ? ' is-cropped' : '') . '"' . ($lb ? ' data-lightbox' : '') . '>';
        foreach ($imgs as $raw) {
            $img = img_value($raw);
            if ($img['src'] === '') {
                continue;
            }
            $tag = img_tag($img, '', null, true, $sizes);
            if ($lb) {
                $tag = '<a href="' . e(media_url($img['src'])) . '" class="lb-link">' . $tag . '</a>';
            }
            $h .= '<figure>' . $tag . '</figure>';
        }
        return $h . '</div>';
    },
]);

/* Video --------------------------------------------------------------------- */
register_block('video', [
    'label' => 'Video',
    'icon' => bs_icon('video'),
    'category' => 'media',
    'description' => 'YouTube, Vimeo oder eigene Videodatei',
    'fields' => [
        ['name' => 'url', 'type' => 'file', 'label' => 'YouTube-/Vimeo-Link oder Videodatei', 'accept' => 'video', 'placeholder' => 'https://www.youtube.com/watch?v=…', 'summary' => true],
        ['name' => 'caption', 'type' => 'text', 'label' => 'Beschriftung'],
        ['name' => 'consent', 'type' => 'checkbox', 'label' => 'Erst nach Klick laden (Datenschutz, empfohlen)', 'default' => true],
    ],
    'render' => function (array $d) {
        $url = trim((string) bd($d, 'url'));
        if ($url === '') {
            return '';
        }
        $embed = '';
        $provider = '';
        if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $m)) {
            $embed = 'https://www.youtube-nocookie.com/embed/' . $m[1];
            $provider = 'YouTube';
        } elseif (preg_match('~vimeo\.com/(?:video/)?(\d+)~', $url, $m)) {
            $embed = 'https://player.vimeo.com/video/' . $m[1] . '?dnt=1';
            $provider = 'Vimeo';
        }
        if ($embed !== '') {
            if (bd_bool($d, 'consent', true)) {
                $media = '<div class="video-embed is-consent" data-src="' . e($embed) . '">'
                    . '<button type="button" class="video-consent"><span class="play" aria-hidden="true">▶</span>'
                    . '<span class="vc-title">Video von ' . e($provider) . ' laden</span>'
                    . '<small>Beim Abspielen werden Daten an ' . e($provider) . ' übertragen.</small></button></div>';
            } else {
                $media = '<div class="video-embed"><iframe src="' . e($embed) . '" title="Video" loading="lazy" allow="accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen></iframe></div>';
            }
        } elseif (preg_match('~\.(mp4|webm|ogg|mov)(\?.*)?$~i', $url)) {
            $media = '<video class="video-file" controls preload="metadata" src="' . e(media_url($url)) . '"></video>';
        } else {
            return '';
        }
        $cap = trim((string) bd($d, 'caption'));
        return '<figure class="video">' . $media . ($cap !== '' ? '<figcaption>' . e($cap) . '</figcaption>' : '') . '</figure>';
    },
]);

/* Zitat --------------------------------------------------------------------- */
register_block('quote', [
    'label' => 'Zitat',
    'icon' => bs_icon('quote'),
    'category' => 'text',
    'fields' => [
        ['name' => 'text', 'type' => 'textarea', 'label' => 'Zitat', 'rows' => 3, 'summary' => true],
        ['name' => 'author', 'type' => 'text', 'label' => 'Von (optional)', 'half' => true],
        ['name' => 'style', 'type' => 'select', 'label' => 'Stil', 'default' => 'default', 'half' => true,
            'options' => ['default' => 'Mit Linie', 'large' => 'Groß und zentriert']],
    ],
    'render' => function (array $d) {
        $text = trim((string) bd($d, 'text'));
        if ($text === '') {
            return '';
        }
        $author = trim((string) bd($d, 'author'));
        return '<blockquote class="quote style-' . bd_choice($d, 'style', ['default', 'large'], 'default') . '"><p>' . nl2br(e($text)) . '</p>'
            . ($author !== '' ? '<cite>' . e($author) . '</cite>' : '') . '</blockquote>';
    },
]);

/* FAQ ----------------------------------------------------------------------- */
register_block('faq', [
    'label' => 'FAQ / Aufklappbar',
    'icon' => bs_icon('faq'),
    'category' => 'text',
    'description' => 'Fragen und Antworten zum Aufklappen',
    'fields' => [
        ['name' => 'items', 'type' => 'repeater', 'label' => 'Fragen', 'add_label' => 'Frage hinzufügen', 'item_label' => 'question',
            'default' => [['question' => 'Wie lautet die erste Frage?', 'answer' => 'Hier steht die Antwort.']],
            'fields' => [
                ['name' => 'question', 'type' => 'text', 'label' => 'Frage'],
                ['name' => 'answer', 'type' => 'textarea', 'label' => 'Antwort', 'rows' => 3],
            ]],
        ['name' => 'schema', 'type' => 'checkbox', 'label' => 'Für Google als FAQ kennzeichnen (strukturierte Daten)', 'default' => true],
    ],
    'render' => function (array $d) {
        $items = is_array($d['items'] ?? null) ? $d['items'] : [];
        $h = '';
        $ld = [];
        foreach ($items as $it) {
            $q = trim((string) ($it['question'] ?? ''));
            $a = trim((string) ($it['answer'] ?? ''));
            if ($q === '') {
                continue;
            }
            $h .= '<details><summary>' . e($q) . '</summary><div class="faq-a">' . nl2br(e($a)) . '</div></details>';
            $ld[] = ['@type' => 'Question', 'name' => $q, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $a]];
        }
        if ($h === '') {
            return '';
        }
        $out = '<div class="faq">' . $h . '</div>';
        if (bd_bool($d, 'schema', true)) {
            $out .= '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $ld], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
        }
        return $out;
    },
]);

/* Neueste Beiträge ---------------------------------------------------------- */
register_block('latest_posts', [
    'label' => 'Neueste Beiträge',
    'icon' => bs_icon('posts'),
    'category' => 'dynamic',
    'width' => 'wide',
    'description' => 'Zeigt automatisch die neuesten Blog-Beiträge',
    'fields' => [
        ['name' => 'count', 'type' => 'number', 'label' => 'Anzahl', 'default' => 3, 'min' => 1, 'max' => 12, 'half' => true],
        ['name' => 'cols', 'type' => 'select', 'label' => 'Spalten', 'default' => '3', 'half' => true,
            'options' => ['1' => '1 (Liste)', '2' => '2', '3' => '3']],
        ['name' => 'show_image', 'type' => 'checkbox', 'label' => 'Beitragsbild', 'default' => true, 'half' => true],
        ['name' => 'show_excerpt', 'type' => 'checkbox', 'label' => 'Auszug', 'default' => true, 'half' => true],
        ['name' => 'show_date', 'type' => 'checkbox', 'label' => 'Datum und Kategorie', 'default' => true, 'half' => true],
        ['name' => 'category', 'type' => 'select', 'label' => 'Nur aus Kategorie', 'default' => '', 'half' => true,
            'options' => function () {
                return category_options();
            }],
    ],
    'render' => function (array $d) {
        $n = max(1, min(12, (int) bd($d, 'count', 3)));
        $cat = (int) bd($d, 'category', 0);
        $posts = $cat > 0 ? query_posts_by_term($cat, $n) : query_posts('post', $n);
        if (!$posts) {
            return is_logged_in() ? '<p class="muted">Noch keine veröffentlichten Beiträge.</p>' : '';
        }
        return post_cards_html($posts, [
            'columns' => (int) bd_choice($d, 'cols', ['1', '2', '3'], '3'),
            'image' => bd_bool($d, 'show_image', true),
            'excerpt' => bd_bool($d, 'show_excerpt', true),
            'date' => bd_bool($d, 'show_date', true),
        ]);
    },
]);

/* Abstand ------------------------------------------------------------------- */
register_block('spacer', [
    'label' => 'Abstand',
    'icon' => bs_icon('spacer'),
    'category' => 'layout',
    'fields' => [
        ['name' => 'height', 'type' => 'select', 'label' => 'Höhe', 'default' => 'm',
            'options' => ['xs' => 'Sehr klein', 's' => 'Klein', 'm' => 'Mittel', 'l' => 'Groß', 'xl' => 'Sehr groß']],
    ],
    'render' => function (array $d) {
        return '<div class="spacer sp-' . bd_choice($d, 'height', ['xs', 's', 'm', 'l', 'xl'], 'm') . '" aria-hidden="true"></div>';
    },
]);

/* Trennlinie ---------------------------------------------------------------- */
register_block('divider', [
    'label' => 'Trennlinie',
    'icon' => bs_icon('divider'),
    'category' => 'layout',
    'fields' => [
        ['name' => 'style', 'type' => 'select', 'label' => 'Stil', 'default' => 'line',
            'options' => ['line' => 'Linie', 'short' => 'Kurze Linie', 'dots' => 'Punkte']],
    ],
    'render' => function (array $d) {
        return '<hr class="divider d-' . bd_choice($d, 'style', ['line', 'short', 'dots'], 'line') . '">';
    },
]);

/* Eigenes HTML -------------------------------------------------------------- */
register_block('html', [
    'label' => 'Eigenes HTML',
    'icon' => bs_icon('html'),
    'category' => 'dynamic',
    'admin_only' => true,
    'description' => 'Für Einbettungen (z. B. Karten). Nur für Administratoren.',
    'fields' => [
        ['name' => 'code', 'type' => 'code', 'label' => 'HTML-Code', 'rows' => 8, 'summary' => true],
    ],
    'render' => function (array $d) {
        return (string) bd($d, 'code');
    },
]);

/* Gespeicherter Abschnitt ----------------------------------------------------- */
function section_options(): array
{
    $out = ['' => '– Abschnitt wählen –'];
    try {
        foreach (q_all("SELECT id, title FROM {posts} WHERE type = 'section' AND status <> 'trash' ORDER BY title") as $s) {
            $out[(string) $s['id']] = $s['title'] !== '' ? $s['title'] : 'Abschnitt ' . $s['id'];
        }
    } catch (Throwable $e) {
        // Datenbank noch nicht bereit
    }
    return $out;
}

register_block('section', [
    'label' => 'Gespeicherter Abschnitt',
    'icon' => bs_icon('section'),
    'category' => 'layout',
    'description' => 'Wiederverwendbaren Abschnitt einfügen, z. B. Öffnungszeiten oder einen Aufruf zum Kontakt',
    'raw' => true,
    'fields' => [
        ['name' => 'section', 'type' => 'select', 'label' => 'Abschnitt', 'default' => '',
            'options' => function () {
                return section_options();
            },
            'help' => 'Änderst du den Abschnitt unter „Abschnitte“, ändert er sich automatisch überall, wo er eingebunden ist.'],
    ],
    'render' => function (array $d, array $b = [], bool $nested = false) {
        static $stack = [];
        $id = (int) bd($d, 'section', 0);
        if ($id <= 0 || in_array($id, $stack, true) || count($stack) > 3) {
            return '';
        }
        $s = get_post_by_id($id);
        if (!$s || $s['type'] !== 'section' || $s['status'] === 'trash') {
            return '';
        }
        $stack[] = $id;
        $prev = $GLOBALS['BS_RENDER_POST'] ?? null;
        $GLOBALS['BS_RENDER_POST'] = $id;
        $html = render_blocks(post_blocks($s), $nested);
        $GLOBALS['BS_RENDER_POST'] = $prev;
        array_pop($stack);
        return $html;
    },
]);

/* Unterseiten ------------------------------------------------------------------ */
register_block('subpages', [
    'label' => 'Unterseiten',
    'icon' => bs_icon('subpages'),
    'category' => 'dynamic',
    'width' => 'wide',
    'description' => 'Zeigt die Unterseiten dieser Seite als Karten',
    'nestable' => false,
    'fields' => [
        ['name' => 'cols', 'type' => 'select', 'label' => 'Spalten', 'default' => '3', 'half' => true,
            'options' => ['1' => '1 (Liste)', '2' => '2', '3' => '3']],
        ['name' => 'show_image', 'type' => 'checkbox', 'label' => 'Vorschaubild', 'default' => true, 'half' => true],
        ['name' => 'show_excerpt', 'type' => 'checkbox', 'label' => 'Kurzbeschreibung', 'default' => true, 'half' => true],
    ],
    'render' => function (array $d) {
        $cur = page_info('post');
        if (!$cur || ($cur['type'] ?? '') !== 'page' || empty($cur['id'])) {
            return is_logged_in() ? '<p class="muted">Hier erscheinen die Unterseiten dieser Seite.</p>' : '';
        }
        $children = q_all(
            "SELECT * FROM {posts} WHERE type = 'page' AND parent_id = ? AND status = 'published' AND (published_at IS NULL OR published_at <= ?) ORDER BY title",
            [(int) $cur['id'], now()]
        );
        if (!$children) {
            return is_logged_in() ? '<p class="muted">Diese Seite hat noch keine veröffentlichten Unterseiten.</p>' : '';
        }
        return post_cards_html($children, [
            'columns' => (int) bd_choice($d, 'cols', ['1', '2', '3'], '3'),
            'image' => bd_bool($d, 'show_image', true),
            'excerpt' => bd_bool($d, 'show_excerpt', true),
            'date' => false,
        ]);
    },
]);