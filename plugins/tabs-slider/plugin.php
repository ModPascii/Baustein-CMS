<?php
/**
 * Plugin Name: Tabs & Slider
 * Description: Fügt zwei Blöcke hinzu: „Reiter (Tabs)“ ordnet Inhalte platzsparend unter anklickbaren Reitern an, „Slider“ zeigt Bilder mit Text als Bildershow zum Durchblättern – auf Wunsch automatisch.
 * Version: 1.0
 * Author: Baustein CMS
 */
defined('CMS') or exit;

/* ---------------------------------------------------------------------------
 * Reiter (Tabs)
 * ------------------------------------------------------------------------- */
register_block('reiter', [
    'label' => 'Reiter (Tabs)',
    'icon' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9V5a1 1 0 0 1 1-1h5a1 1 0 0 1 1 1v4"/><path d="M10 9V6h5v3"/><rect x="3" y="9" width="18" height="11" rx="1.5"/></svg>',
    'category' => 'plugins',
    'width' => 'wide',
    'nestable' => false,
    'description' => 'Inhalte unter anklickbaren Reitern – spart Platz',
    'fields' => [
        ['name' => 'count', 'type' => 'select', 'label' => 'Anzahl Reiter', 'default' => '3', 'refresh' => true, 'half' => true,
            'options' => ['2' => '2 Reiter', '3' => '3 Reiter', '4' => '4 Reiter', '5' => '5 Reiter', '6' => '6 Reiter']],
        ['name' => 'style', 'type' => 'select', 'label' => 'Aussehen', 'default' => 'line', 'half' => true,
            'options' => ['line' => 'Unterstrichen', 'pills' => 'Knöpfe']],
        ['name' => 'align', 'type' => 'select', 'label' => 'Reiter ausrichten', 'default' => 'left', 'half' => true,
            'options' => ['left' => 'Links', 'center' => 'Mittig']],
        ['name' => 'titles', 'type' => 'textarea', 'label' => 'Namen der Reiter (einer pro Zeile)', 'rows' => 3, 'summary' => true,
            'default' => "Überblick\nDetails\nPreise",
            'help' => 'Die 1. Zeile gehört zu „Spalte 1“ unten, die 2. Zeile zu „Spalte 2“ usw. Den Inhalt jedes Reiters baust du in der passenden Spalte mit beliebigen Blöcken.'],
        ['name' => 'columns', 'type' => 'columns', 'label' => ''],
    ],
    'render' => 'bs_tabs_render',
]);

function bs_tabs_render(array $d, array $b): string
{
    static $assets = false;
    $count = max(2, min(6, (int) bd($d, 'count', '3')));
    $titles = array_values(array_map('trim', preg_split('/\r\n|\r|\n/', (string) bd($d, 'titles')) ?: []));
    $cols = is_array($d['columns'] ?? null) ? $d['columns'] : [];
    $bid = preg_replace('/[^a-z0-9]/i', '', (string) ($b['id'] ?? '')) ?: substr(md5(serialize($d)), 0, 8);
    $style = bd_choice($d, 'style', ['line', 'pills'], 'line');
    $align = bd_choice($d, 'align', ['left', 'center'], 'left');

    $h = '';
    if (!$assets) {
        $assets = true;
        $h .= '<style>
.bs-tablist{display:flex;gap:.25rem;overflow-x:auto;scrollbar-width:thin;border-bottom:1px solid color-mix(in srgb,currentColor 18%,transparent);margin:0 0 clamp(1.2rem,3vw,1.8rem);padding:2px 2px 0}
.bs-tab{flex:none;font:inherit;font-weight:600;line-height:1.3;background:none;border:0;border-bottom:3px solid transparent;margin:0 0 -1px;padding:.75rem 1.1rem;color:inherit;opacity:.68;cursor:pointer;white-space:nowrap;border-radius:6px 6px 0 0}
.bs-tab:hover{opacity:1}
.bs-tab[aria-selected="true"]{opacity:1;border-bottom-color:var(--accent)}
.bs-tab:focus-visible{outline:2px solid var(--accent);outline-offset:-2px}
.bs-tabs.align-center .bs-tab:first-child{margin-left:auto}
.bs-tabs.align-center .bs-tab:last-child{margin-right:auto}
.bs-tabs.style-pills .bs-tablist{border:0;gap:.5rem;flex-wrap:wrap;overflow:visible}
.bs-tabs.style-pills .bs-tab{border:1px solid color-mix(in srgb,currentColor 22%,transparent);border-radius:999px;padding:.55rem 1.2rem;margin:0;opacity:.85}
.bs-tabs.style-pills .bs-tab:hover{opacity:1;border-color:var(--accent)}
.bs-tabs.style-pills .bs-tab[aria-selected="true"]{opacity:1;background:var(--accent);border-color:var(--accent);color:var(--accent-contrast)}
.bs-tabs.style-pills .bs-tab:focus-visible{outline-offset:2px}
.bs-tabpanel{min-width:0}
.bs-tabpanel[hidden]{display:none}
.bs-tabpanel:focus-visible{outline:2px solid var(--accent);outline-offset:8px;border-radius:4px}
.bs-tabs:not(.is-ready) .bs-tablist{display:none}
.bs-tabs.is-ready .bs-tab-fallback{display:none}
.bs-tab-fallback{margin:2rem 0 .8rem}
.bs-tabpanel:first-of-type .bs-tab-fallback{margin-top:0}
.bs-tab-empty{opacity:.6;font-style:italic}
.bg-accent .bs-tab[aria-selected="true"]{border-bottom-color:currentColor}
.bg-accent .bs-tabs.style-pills .bs-tab[aria-selected="true"]{background:#fff;border-color:#fff;color:#1a1d24}
@media print{.bs-tablist{display:none}.bs-tabpanel[hidden]{display:block}.bs-tab-fallback{display:block!important}}
</style>
<script>(function(){function init(t){if(t.classList.contains("is-ready"))return;var tabs=[].slice.call(t.querySelectorAll(":scope>.bs-tablist>.bs-tab"));if(!tabs.length)return;var panels=tabs.map(function(b){return document.getElementById(b.getAttribute("aria-controls"))});function sel(i,focus){tabs.forEach(function(b,j){var on=j===i;b.setAttribute("aria-selected",on?"true":"false");b.tabIndex=on?0:-1;if(panels[j])panels[j].hidden=!on});if(focus)tabs[i].focus()}tabs.forEach(function(b,i){b.addEventListener("click",function(){sel(i)});b.addEventListener("keydown",function(e){var n=tabs.length,j=null;if(e.key==="ArrowRight")j=(i+1)%n;else if(e.key==="ArrowLeft")j=(i-1+n)%n;else if(e.key==="Home")j=0;else if(e.key==="End")j=n-1;if(j!==null){e.preventDefault();sel(j,true)}})});var start=0,h=decodeURIComponent(location.hash.slice(1)),el=h?document.getElementById(h):null;if(el){tabs.forEach(function(b,j){if(b===el||(panels[j]&&panels[j].contains(el)))start=j})}sel(start);t.classList.add("is-ready")}function all(){[].forEach.call(document.querySelectorAll("[data-bs-tabs]"),init)}if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",all);else all()})();</script>';
    }

    $h .= '<div class="bs-tabs style-' . $style . ' align-' . $align . '" data-bs-tabs><div class="bs-tablist" role="tablist">';
    $names = [];
    for ($i = 0; $i < $count; $i++) {
        $names[$i] = ($titles[$i] ?? '') !== '' ? $titles[$i] : 'Reiter ' . ($i + 1);
        $h .= '<button type="button" role="tab" class="bs-tab" id="tab-' . $bid . '-' . ($i + 1) . '" aria-controls="tp-' . $bid . '-' . ($i + 1) . '"'
            . ' aria-selected="' . ($i === 0 ? 'true' : 'false') . '" tabindex="' . ($i === 0 ? '0' : '-1') . '">' . e($names[$i]) . '</button>';
    }
    $h .= '</div>';
    for ($i = 0; $i < $count; $i++) {
        $blocks = $cols[$i]['blocks'] ?? [];
        $inner = render_blocks(is_array($blocks) ? $blocks : [], true);
        if (trim($inner) === '' && is_logged_in()) {
            $inner = '<p class="bs-tab-empty">Dieser Reiter ist noch leer. Füge im Editor in „Spalte ' . ($i + 1) . '“ Blöcke hinzu.</p>';
        }
        $h .= '<div class="bs-tabpanel col" role="tabpanel" id="tp-' . $bid . '-' . ($i + 1) . '" aria-labelledby="tab-' . $bid . '-' . ($i + 1) . '" tabindex="0">'
            . '<h3 class="bs-tab-fallback">' . e($names[$i]) . '</h3>' . $inner . '</div>';
    }
    return $h . '</div>';
}

/* ---------------------------------------------------------------------------
 * Slider
 * ------------------------------------------------------------------------- */
register_block('slider', [
    'label' => 'Slider',
    'icon' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="4" width="14" height="12" rx="1.5"/><path d="m2.5 8-1 2 1 2M21.5 8l1 2-1 2"/><path d="M9 20h.01M12 20h.01M15 20h.01"/></svg>',
    'category' => 'plugins',
    'width' => 'wide',
    'description' => 'Bildershow mit Text und Button zum Durchblättern',
    'fields' => [
        ['name' => 'slides', 'type' => 'repeater', 'label' => 'Folien', 'add_label' => 'Folie hinzufügen', 'item_label' => 'title',
            'default' => [
                ['image' => null, 'title' => 'Erste Folie', 'text' => 'Ein kurzer Satz, der neugierig macht.', 'button_text' => '', 'button_url' => ''],
                ['image' => null, 'title' => 'Zweite Folie', 'text' => 'Wähle für jede Folie ein Bild aus der Mediathek.', 'button_text' => '', 'button_url' => ''],
                ['image' => null, 'title' => 'Dritte Folie', 'text' => 'Mit Button-Text und Link wird ein Button daraus.', 'button_text' => 'Mehr erfahren', 'button_url' => '/kontakt'],
            ],
            'fields' => [
                ['name' => 'image', 'type' => 'image', 'label' => 'Bild'],
                ['name' => 'title', 'type' => 'text', 'label' => 'Überschrift (optional)'],
                ['name' => 'text', 'type' => 'textarea', 'label' => 'Text (optional)', 'rows' => 2],
                ['name' => 'button_text', 'type' => 'text', 'label' => 'Button-Text (optional)', 'half' => true],
                ['name' => 'button_url', 'type' => 'url', 'label' => 'Button-Link', 'half' => true],
            ]],
        ['name' => 'ratio', 'type' => 'select', 'label' => 'Bildformat', 'default' => '16x9', 'half' => true,
            'options' => ['16x9' => 'Breitbild (16:9)', '21x9' => 'Panorama (21:9)', '3x2' => 'Foto (3:2)', '4x3' => 'Klassisch (4:3)', '1x1' => 'Quadratisch (1:1)']],
        ['name' => 'text_pos', 'type' => 'select', 'label' => 'Text', 'default' => 'overlay', 'half' => true,
            'options' => ['overlay' => 'Auf dem Bild', 'below' => 'Unter dem Bild']],
        ['name' => 'autoplay', 'type' => 'select', 'label' => 'Automatisch weiterblättern', 'default' => '0', 'half' => true,
            'options' => ['0' => 'Nein, nur per Klick', '5' => 'Ja, alle 5 Sekunden', '8' => 'Ja, alle 8 Sekunden']],
    ],
    'render' => 'bs_slider_render',
]);

function bs_slider_render(array $d, array $b): string
{
    static $assets = false;
    $slides = [];
    foreach (is_array($d['slides'] ?? null) ? $d['slides'] : [] as $s) {
        if (!is_array($s)) {
            continue;
        }
        $img = img_value($s['image'] ?? null);
        $title = trim((string) ($s['title'] ?? ''));
        $text = trim((string) ($s['text'] ?? ''));
        if ($img['src'] === '' && $title === '' && $text === '') {
            continue;
        }
        $slides[] = ['img' => $img, 'title' => $title, 'text' => $text,
            'btn' => trim((string) ($s['button_text'] ?? '')), 'url' => resolve_link((string) ($s['button_url'] ?? ''))];
    }
    if (!$slides) {
        return '';
    }
    $bid = preg_replace('/[^a-z0-9]/i', '', (string) ($b['id'] ?? '')) ?: substr(md5(serialize($d)), 0, 8);
    $ratio = bd_choice($d, 'ratio', ['16x9', '21x9', '3x2', '4x3', '1x1'], '16x9');
    $pos = bd_choice($d, 'text_pos', ['overlay', 'below'], 'overlay');
    $auto = count($slides) > 1 ? (int) bd_choice($d, 'autoplay', ['0', '5', '8'], '0') : 0;
    $n = count($slides);

    $h = '';
    if (!$assets) {
        $assets = true;
        $h .= '<style>
.bs-slider{position:relative}
.bs-slides{display:flex;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:none;overscroll-behavior-x:contain;border-radius:var(--radius)}
.bs-slides::-webkit-scrollbar{display:none}
.bs-slides:focus-visible{outline:2px solid var(--accent);outline-offset:3px}
.bs-slide{flex:0 0 100%;min-width:0;scroll-snap-align:start;scroll-snap-stop:always;position:relative;margin:0;display:flex;flex-direction:column}
.bs-slide-media{aspect-ratio:16/9;background:color-mix(in srgb,currentColor 7%,transparent);overflow:hidden;border-radius:var(--radius);display:grid;place-items:center}
.bs-slider.ratio-21x9 .bs-slide-media{aspect-ratio:21/9}
.bs-slider.ratio-3x2 .bs-slide-media{aspect-ratio:3/2}
.bs-slider.ratio-4x3 .bs-slide-media{aspect-ratio:4/3}
.bs-slider.ratio-1x1 .bs-slide-media{aspect-ratio:1/1}
.bs-slide-media img{width:100%;height:100%;object-fit:cover;display:block}
.bs-slide-media svg{width:48px;height:48px;opacity:.3}
.bs-slide-text{padding:1.1rem .2rem 0}
.bs-slide-text h3{margin:0 0 .35rem;font-size:clamp(1.25rem,2.6vw,1.9rem);line-height:1.2;color:inherit}
.bs-slide-text p{margin:0;max-width:62ch}
.bs-slide-text .btn{margin-top:1rem}
.bs-slider.text-overlay .bs-slide.has-img .bs-slide-text{position:absolute;inset:auto 0 0 0;padding:clamp(1.4rem,4vw,3rem);padding-top:4rem;color:#fff;border-radius:0 0 var(--radius) var(--radius);background:linear-gradient(to top,rgba(0,0,0,.74),rgba(0,0,0,.4) 62%,transparent)}
.bs-slider.text-overlay .bs-slide.has-img .bs-slide-text p{text-shadow:0 1px 2px rgba(0,0,0,.35)}
.bs-slider-nav{display:flex;align-items:center;justify-content:center;gap:.6rem;margin-top:1rem}
.bs-slider:not(.is-ready) .bs-slider-nav{display:none}
.bs-sl-btn{flex:none;width:42px;height:42px;border-radius:50%;border:1px solid color-mix(in srgb,currentColor 25%,transparent);background:color-mix(in srgb,currentColor 5%,transparent);color:inherit;display:grid;place-items:center;cursor:pointer;padding:0}
.bs-sl-btn:hover{border-color:var(--accent);color:var(--accent)}
.bs-sl-btn:focus-visible,.bs-sl-dot:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.bs-sl-btn svg{width:18px;height:18px}
.bs-sl-dots{display:flex;flex-wrap:wrap;justify-content:center}
.bs-sl-dot{min-width:24px;height:32px;border:0;padding:0 4px;background:none;cursor:pointer;display:grid;place-items:center;color:inherit}
.bs-sl-dot::before{content:"";display:block;width:10px;height:10px;border-radius:5px;background:color-mix(in srgb,currentColor 28%,transparent);transition:width .2s,background-color .2s}
.bs-sl-dot[aria-current="true"]::before{width:24px;background:var(--accent)}
.bs-sl-pause .ic-play,.bs-slider.is-paused .bs-sl-pause .ic-pause{display:none}
.bs-slider.is-paused .bs-sl-pause .ic-play{display:block}
.bg-accent .bs-sl-dot[aria-current="true"]::before{background:currentColor}
.bg-accent .bs-sl-btn:hover{color:inherit;border-color:currentColor}
@media (max-width:640px){
.bs-slider.text-overlay .bs-slide.has-img .bs-slide-text{position:static;color:inherit;background:none;padding:1rem .2rem 0}
.bs-slider.text-overlay .bs-slide.has-img .bs-slide-text p{text-shadow:none}
.bs-slider-nav{gap:.3rem}
}
@media (prefers-reduced-motion:reduce){.bs-slides{scroll-behavior:auto}.bs-sl-dot::before{transition:none}}
</style>
<script>(function(){var reduce=window.matchMedia&&matchMedia("(prefers-reduced-motion: reduce)").matches;function init(s){if(s.classList.contains("is-ready"))return;var track=s.querySelector(".bs-slides"),slides=[].slice.call(track.children),dots=[].slice.call(s.querySelectorAll(".bs-sl-dot")),pauseBtn=s.querySelector(".bs-sl-pause"),cur=0,timer=null,hover=false,userPaused=false,delay=parseInt(s.getAttribute("data-autoplay"),10)||0,n=slides.length;if(n<2)return;function mark(){dots.forEach(function(d,j){d.setAttribute("aria-current",j===cur?"true":"false")});slides.forEach(function(sl,j){if("inert" in sl)sl.inert=j!==cur;sl.setAttribute("aria-hidden",j===cur?"false":"true")})}function go(i){cur=(i+n)%n;track.scrollTo({left:cur*track.clientWidth,behavior:reduce?"auto":"smooth"});mark()}var t;track.addEventListener("scroll",function(){clearTimeout(t);t=setTimeout(function(){var i=Math.round(track.scrollLeft/Math.max(1,track.clientWidth));if(i!==cur&&i>=0&&i<n){cur=i;mark()}},80)},{passive:true});s.querySelector(".bs-sl-prev").addEventListener("click",function(){go(cur-1);restart()});s.querySelector(".bs-sl-next").addEventListener("click",function(){go(cur+1);restart()});dots.forEach(function(d,j){d.addEventListener("click",function(){go(j);restart()})});s.addEventListener("keydown",function(e){if(e.target.closest("input,textarea,select"))return;if(e.key==="ArrowRight"){e.preventDefault();go(cur+1);restart()}else if(e.key==="ArrowLeft"){e.preventDefault();go(cur-1);restart()}});window.addEventListener("resize",function(){track.scrollLeft=cur*track.clientWidth});function running(){return delay>0&&!userPaused&&!hover&&!document.hidden}function restart(){clearInterval(timer);timer=null;if(running())timer=setInterval(function(){go(cur+1)},delay*1000)}if(delay>0){if(reduce)userPaused=true;s.addEventListener("mouseenter",function(){hover=true;restart()});s.addEventListener("mouseleave",function(){hover=false;restart()});s.addEventListener("focusin",function(){hover=true;restart()});s.addEventListener("focusout",function(e){if(!s.contains(e.relatedTarget)){hover=false;restart()}});document.addEventListener("visibilitychange",restart);if(pauseBtn){pauseBtn.addEventListener("click",function(){userPaused=!userPaused;s.classList.toggle("is-paused",userPaused);pauseBtn.setAttribute("aria-label",userPaused?"Automatisches Weiterblättern starten":"Automatisches Weiterblättern anhalten");restart()});if(userPaused){s.classList.add("is-paused");pauseBtn.setAttribute("aria-label","Automatisches Weiterblättern starten")}}}mark();restart();s.classList.add("is-ready")}function all(){[].forEach.call(document.querySelectorAll("[data-bs-slider]"),init)}if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",all);else all()})();</script>';
    }

    $h .= '<div class="bs-slider ratio-' . $ratio . ' text-' . $pos . '" data-bs-slider data-autoplay="' . $auto . '" role="region" aria-roledescription="Karussell" aria-label="Bildershow">'
        . '<div class="bs-slides" id="sl-' . $bid . '" tabindex="0" aria-live="' . ($auto > 0 ? 'off' : 'polite') . '">';
    $placeholder = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/></svg>';
    foreach ($slides as $i => $s) {
        $hasImg = $s['img']['src'] !== '';
        $h .= '<div class="bs-slide' . ($hasImg ? ' has-img' : '') . '" role="group" aria-roledescription="Folie" aria-label="' . ($i + 1) . ' von ' . $n . '">';
        $h .= '<div class="bs-slide-media">' . ($hasImg ? img_tag($s['img'], '', null, $i > 0, '(min-width: 1200px) 1160px, 100vw') : (is_logged_in() ? $placeholder : '')) . '</div>';
        if ($s['title'] !== '' || $s['text'] !== '' || ($s['btn'] !== '' && $s['url'] !== '')) {
            $h .= '<div class="bs-slide-text">'
                . ($s['title'] !== '' ? '<h3>' . e($s['title']) . '</h3>' : '')
                . ($s['text'] !== '' ? '<p>' . nl2br(e($s['text'])) . '</p>' : '')
                . ($s['btn'] !== '' && $s['url'] !== '' ? '<a class="btn btn-primary"' . link_attrs($s['url'], is_external_link($s['url'])) . '>' . e($s['btn']) . '</a>' : '')
                . '</div>';
        }
        $h .= '</div>';
    }
    $h .= '</div>';
    if ($n > 1) {
        $arrow = function (string $d): string {
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $d . '"/></svg>';
        };
        $h .= '<div class="bs-slider-nav">'
            . '<button type="button" class="bs-sl-btn bs-sl-prev" aria-controls="sl-' . $bid . '" aria-label="Vorherige Folie">' . $arrow('m15 18-6-6 6-6') . '</button>'
            . '<div class="bs-sl-dots">';
        for ($i = 0; $i < $n; $i++) {
            $h .= '<button type="button" class="bs-sl-dot" aria-controls="sl-' . $bid . '" aria-label="Folie ' . ($i + 1) . '" aria-current="' . ($i === 0 ? 'true' : 'false') . '"></button>';
        }
        $h .= '</div><button type="button" class="bs-sl-btn bs-sl-next" aria-controls="sl-' . $bid . '" aria-label="Nächste Folie">' . $arrow('m9 18 6-6-6-6') . '</button>';
        if ($auto > 0) {
            $h .= '<button type="button" class="bs-sl-btn bs-sl-pause" aria-label="Automatisches Weiterblättern anhalten">'
                . '<svg class="ic-pause" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><rect x="6.5" y="5" width="3.8" height="14" rx="1"/><rect x="13.7" y="5" width="3.8" height="14" rx="1"/></svg>'
                . '<svg class="ic-play" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5.5v13a1 1 0 0 0 1.5.86l10.2-6.5a1 1 0 0 0 0-1.72L9.5 4.64A1 1 0 0 0 8 5.5z"/></svg></button>';
        }
        $h .= '</div>';
    }
    return $h . '</div>';
}
