<?php
/**
 * Besucherstatistik (ohne Cookies)
 */
defined('CMS') or exit;
require_cap('view_stats');

$periods = [7 => '7 Tage', 30 => '30 Tage', 90 => '90 Tage'];
$days = (int) ($_GET['tage'] ?? 30);
if (!isset($periods[$days])) {
    $days = 30;
}
$s = stats_summary($days);
// Vorheriger Zeitraum gleicher Länge (für den Vergleich)
$both = stats_summary($days * 2);
$prevDaily = array_slice($both['daily'], 0, $days, true);
$prev = ['views' => array_sum(array_column($prevDaily, 'views')), 'visitors' => array_sum(array_column($prevDaily, 'visitors'))];

$num = fn (int $n) => number_format($n, 0, ',', '.');
$delta = function (int $cur, int $before) use ($days): string {
    if ($before <= 0) {
        return '';
    }
    $pct = (int) round(($cur - $before) / $before * 100);
    $dir = $pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'flat');
    $arrow = ['up' => '↑', 'down' => '↓', 'flat' => '→'][$dir];
    return '<span class="stat-delta is-' . $dir . '"><span aria-hidden="true">' . $arrow . '</span> '
        . ($pct > 0 ? '+' : '') . $pct . ' % <span class="muted">ggü. den ' . $days . ' Tagen davor</span></span>';
};

/** Saubere Achsenteilung: [Schrittweite, Obergrenze] */
function stats_axis(array $daily): array
{
    $max = 1;
    foreach ($daily as $d) {
        $max = max($max, $d['views'], $d['visitors']);
    }
    $raw = $max / 4;
    $mag = 10 ** floor(log10($raw));
    $step = $mag;
    foreach ([1, 2, 2.5, 5, 10] as $m) {
        if ($m * $mag >= $raw) {
            $step = $m * $mag;
            break;
        }
    }
    $step = max(1, (int) ceil($step));
    return [$step, (int) (ceil($max / $step) * $step)];
}

/** Säulen (Seitenaufrufe) und Linie (Besucher) als SVG */
function stats_chart_svg(array $daily): string
{
    $W = 800;
    $H = 250;
    $padL = 46;
    $padR = 14;
    $padT = 14;
    $padB = 30;
    $plotW = $W - $padL - $padR;
    $plotH = $H - $padT - $padB;
    $n = max(1, count($daily));
    [$step, $top] = stats_axis($daily);
    $y = fn (float $v) => $padT + $plotH - ($v / $top) * $plotH;
    $slot = $plotW / $n;
    $barW = min(24, $slot * 0.6);
    $base = $padT + $plotH;

    $svg = '<svg class="stats-chart-svg" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Seitenaufrufe und Besucher pro Tag. Die Werte stehen auch in der Tabelle darunter." tabindex="0">';
    // Gitterlinien und Achsenbeschriftung
    for ($v = 0; $v <= $top; $v += $step) {
        $yy = round($y($v), 1);
        $svg .= '<line x1="' . $padL . '" x2="' . ($W - $padR) . '" y1="' . $yy . '" y2="' . $yy . '" class="' . ($v == 0 ? 'axis' : 'grid') . '"/>';
        $label = $v >= 10000 ? number_format($v / 1000, 0, ',', '.') . 'K' : number_format($v, 0, ',', '.');
        $svg .= '<text x="' . ($padL - 8) . '" y="' . ($yy + 4) . '" class="tick" text-anchor="end">' . $label . '</text>';
    }
    // Säulen
    $i = 0;
    $points = [];
    $labelEvery = $n <= 7 ? 1 : ($n <= 31 ? 7 : 14);
    foreach ($daily as $day => $d) {
        $cx = $padL + $slot * ($i + 0.5);
        $h = $plotH * $d['views'] / $top;
        if ($h > 0) {
            $x = $cx - $barW / 2;
            $yt = $base - $h;
            $r = min(4, $barW / 2, $h);
            $svg .= '<path class="bar" data-i="' . $i . '" d="M' . round($x, 2) . ' ' . $base . 'V' . round($yt + $r, 2)
                . 'Q' . round($x, 2) . ' ' . round($yt, 2) . ' ' . round($x + $r, 2) . ' ' . round($yt, 2)
                . 'H' . round($x + $barW - $r, 2) . 'Q' . round($x + $barW, 2) . ' ' . round($yt, 2) . ' ' . round($x + $barW, 2) . ' ' . round($yt + $r, 2)
                . 'V' . $base . 'Z"/>';
        }
        $points[] = round($cx, 2) . ',' . round($y($d['visitors']), 2);
        if (($n - 1 - $i) % $labelEvery === 0) {
            $ts = strtotime($day);
            $txt = ($n <= 7 ? ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'][(int) date('w', $ts)] . ' ' : '') . date('j.n.', $ts);
            $anchor = $i === 0 && $n > 7 ? 'start' : 'middle';
            $svg .= '<text x="' . round($cx, 1) . '" y="' . ($H - 8) . '" class="tick" text-anchor="' . $anchor . '">' . $txt . '</text>';
        }
        $i++;
    }
    // Linie Besucher
    $svg .= '<polyline class="line" points="' . implode(' ', $points) . '"/>';
    $last = explode(',', (string) end($points));
    $svg .= '<circle class="dot" cx="' . $last[0] . '" cy="' . $last[1] . '" r="4"/>';
    // Hover-Ebene
    $svg .= '<line class="crosshair" x1="0" x2="0" y1="' . $padT . '" y2="' . $base . '" visibility="hidden"/>';
    $svg .= '<circle class="dot hover-dot" cx="0" cy="0" r="4" visibility="hidden"/>';
    $svg .= '<rect class="hit" x="' . $padL . '" y="0" width="' . $plotW . '" height="' . $H . '" fill="transparent"/>';
    $svg .= '</svg>';
    return $svg;
}

$chartData = ['padL' => 46, 'plotW' => 800 - 46 - 14, 'W' => 800, 'H' => 250, 'padT' => 14, 'plotH' => 250 - 14 - 30, 'top' => stats_axis($s['daily'])[1], 'days' => []];
foreach ($s['daily'] as $day => $d) {
    $ts = strtotime($day);
    $chartData['days'][] = [['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'][(int) date('w', $ts)] . ', ' . date('d.m.Y', $ts), $d['views'], $d['visitors']];
}

admin_header('Statistik', 'stats');
?>
<div class="toolbar">
  <nav class="tabs" aria-label="Zeitraum">
    <?php foreach ($periods as $k => $label): ?>
      <a href="<?= e(admin_url('stats', ['tage' => $k])) ?>" class="<?= $days === $k ? 'is-active' : '' ?>">Letzte <?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php if (user_can('manage_settings')): ?><a class="btn btn-ghost btn-sm" href="<?= e(admin_url('settings')) ?>">Einstellungen</a><?php endif; ?>
</div>

<?php if (!stats_enabled()): ?>
  <div class="notice notice-info">Die Statistik ist ausgeschaltet. Du kannst sie unter <a href="<?= e(admin_url('settings')) ?>">Einstellungen → Allgemein</a> einschalten.</div>
<?php endif; ?>

<div class="stats stat-tiles">
  <div class="stat card"><span class="stat-label">Seitenaufrufe</span><strong><?= $num($s['views']) ?></strong><?= $delta($s['views'], $prev['views']) ?></div>
  <div class="stat card"><span class="stat-label">Besucher</span><strong><?= $num($s['visitors']) ?></strong><?= $delta($s['visitors'], $prev['visitors']) ?></div>
  <div class="stat card"><span class="stat-label">Heute</span><strong><?= $num($s['today']['views']) ?></strong><span class="muted small"><?= $num($s['today']['visitors']) ?> Besucher</span></div>
  <div class="stat card"><span class="stat-label">Aufrufe pro Besucher</span><strong><?= $s['visitors'] ? number_format($s['views'] / $s['visitors'], 1, ',', '.') : '–' ?></strong><span class="muted small">im Durchschnitt</span></div>
</div>

<section class="card stats-chart-card">
  <div class="chart-head">
    <h2 class="card-title">Pro Tag</h2>
    <ul class="chart-legend">
      <li><span class="key key-bar" aria-hidden="true"></span>Seitenaufrufe</li>
      <li><span class="key key-line" aria-hidden="true"></span>Besucher</li>
    </ul>
  </div>
  <div class="stats-chart" id="stats-chart" data-chart="<?= e(json_encode($chartData, JSON_UNESCAPED_UNICODE)) ?>">
    <?= stats_chart_svg($s['daily']) ?>
    <div class="chart-tip" id="chart-tip" hidden></div>
  </div>
  <details class="table-view">
    <summary>Als Tabelle anzeigen</summary>
    <table class="table">
      <thead><tr><th>Tag</th><th class="num">Seitenaufrufe</th><th class="num">Besucher</th></tr></thead>
      <tbody>
        <?php foreach (array_reverse($chartData['days']) as [$label, $v, $u]): ?>
          <tr><td><?= e($label) ?></td><td class="num"><?= $num($v) ?></td><td class="num"><?= $num($u) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </details>
  <p class="muted small">Besucher werden pro Tag gezählt: Wer an drei Tagen kommt, zählt dreimal. Angemeldete Benutzer und Suchmaschinen werden nicht mitgezählt.</p>
</section>

<div class="grid-2">
  <section class="card">
    <h2 class="card-title">Beliebteste Seiten</h2>
    <?php if (!$s['pages']): ?>
      <p class="muted">Noch keine Daten in diesem Zeitraum.</p>
    <?php else:
        $top = max(1, (int) $s['pages'][0]['n']); ?>
      <ol class="bar-list">
        <?php foreach ($s['pages'] as $r):
            $route = (string) $r['item'];
            ?>
          <li>
            <div class="bar-row"><a href="<?= e(url(ltrim($route, '/'))) ?>" target="_blank" rel="noopener" class="bar-label"><?= e($route === '/' ? '/ (Startseite)' : $route) ?></a><span class="bar-value"><?= $num((int) $r['n']) ?></span></div>
            <span class="bar-track"><span class="bar-fill" style="width:<?= max(1, round((int) $r['n'] / $top * 100, 1)) ?>%"></span></span>
          </li>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>
  </section>
  <section class="card">
    <h2 class="card-title">Herkunft</h2>
    <?php if (!$s['refs']): ?>
      <p class="muted">Noch keine Besucher über Links von anderen Websites (z. B. Google, Instagram). Direkte Aufrufe werden hier nicht aufgeführt.</p>
    <?php else:
        $top = max(1, (int) $s['refs'][0]['n']); ?>
      <ol class="bar-list">
        <?php foreach ($s['refs'] as $r): ?>
          <li>
            <div class="bar-row"><span class="bar-label"><?= e((string) $r['item']) ?></span><span class="bar-value"><?= $num((int) $r['n']) ?></span></div>
            <span class="bar-track"><span class="bar-fill" style="width:<?= max(1, round((int) $r['n'] / $top * 100, 1)) ?>%"></span></span>
          </li>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>
  </section>
</div>

<section class="card privacy-note">
  <h2 class="card-title"><?= admin_icon('shield') ?> Datenschutz</h2>
  <p class="muted small">Die Statistik kommt ohne Cookies aus und schickt keine Daten an fremde Server. IP-Adressen werden nicht gespeichert: Um Besucher eines Tages zu unterscheiden, wird aus IP-Adresse und Browser ein Prüfwert mit einem täglich wechselnden Zufallsschlüssel gebildet. Am nächsten Tag bleibt nur die Anzahl übrig. Daten älter als 400 Tage werden gelöscht. Ein Cookie-Banner ist dafür nicht nötig – erwähne die Statistik aber in deiner Datenschutzerklärung.</p>
</section>

<script>
(function () {
  var wrap = document.getElementById('stats-chart');
  if (!wrap) return;
  var cfg = JSON.parse(wrap.getAttribute('data-chart'));
  var svg = wrap.querySelector('svg'), tip = document.getElementById('chart-tip');
  var hair = svg.querySelector('.crosshair'), hdot = svg.querySelector('.hover-dot');
  var bars = {}, n = cfg.days.length, slot = cfg.plotW / n, cur = -1;
  svg.querySelectorAll('.bar').forEach(function (b) { bars[b.getAttribute('data-i')] = b; });
  var topVal = cfg.top || 1;
  function fmt(v) { return v.toLocaleString('de-DE'); }
  function row(cls, value, label) {
    var r = document.createElement('div'); r.className = 'tip-row';
    var k = document.createElement('span'); k.className = 'tip-key ' + cls;
    var s = document.createElement('strong'); s.textContent = fmt(value);
    var l = document.createElement('span'); l.className = 'tip-label'; l.textContent = label;
    r.appendChild(k); r.appendChild(s); r.appendChild(l);
    return r;
  }
  function show(i) {
    if (i < 0 || i >= n) return;
    if (cur >= 0 && bars[cur]) bars[cur].classList.remove('is-hover');
    cur = i;
    var d = cfg.days[i], cx = cfg.padL + slot * (i + 0.5);
    var cy = cfg.padT + cfg.plotH - (d[2] / topVal) * cfg.plotH;
    hair.setAttribute('x1', cx); hair.setAttribute('x2', cx); hair.setAttribute('visibility', 'visible');
    hdot.setAttribute('cx', cx); hdot.setAttribute('cy', cy); hdot.setAttribute('visibility', 'visible');
    if (bars[i]) bars[i].classList.add('is-hover');
    tip.textContent = '';
    var h = document.createElement('div'); h.className = 'tip-date'; h.textContent = d[0];
    tip.appendChild(h);
    tip.appendChild(row('key-bar', d[1], 'Seitenaufrufe'));
    tip.appendChild(row('key-line', d[2], 'Besucher'));
    tip.hidden = false;
    var box = svg.getBoundingClientRect(), scale = box.width / cfg.W;
    var left = cx * scale, tw = tip.offsetWidth;
    left = left + 14 + tw > box.width ? left - 14 - tw : left + 14;
    tip.style.left = Math.max(0, left) + 'px';
    tip.style.top = (cfg.padT * scale) + 'px';
  }
  function hide() {
    if (cur >= 0 && bars[cur]) bars[cur].classList.remove('is-hover');
    cur = -1; tip.hidden = true;
    hair.setAttribute('visibility', 'hidden'); hdot.setAttribute('visibility', 'hidden');
  }
  svg.addEventListener('pointermove', function (e) {
    var box = svg.getBoundingClientRect(), x = (e.clientX - box.left) / box.width * cfg.W;
    var i = Math.floor((x - cfg.padL) / slot);
    if (i < 0 || i >= n) return hide();
    if (i !== cur) show(i);
  });
  svg.addEventListener('pointerleave', hide);
  svg.addEventListener('blur', hide);
  svg.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
      e.preventDefault();
      show(cur < 0 ? n - 1 : Math.max(0, Math.min(n - 1, cur + (e.key === 'ArrowRight' ? 1 : -1))));
    } else if (e.key === 'Escape') hide();
  });
  svg.addEventListener('focus', function () { show(n - 1); });
})();
</script>
<?php
admin_footer();
