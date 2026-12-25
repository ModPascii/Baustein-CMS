<?php
/**
 * Turniere – Turnierbaum und Tabelle berechnen (ohne Datenbank, siehe tools/tests.php)
 *
 * Ein Spiel ist ein Array: kind (main|third), round (ab 1), pos (ab 0), t1, t2 (Teilnehmer oder 0),
 * s1, s2 (Punkte oder null), winner (Teilnehmer oder 0). Schlüssel: „main-1-0“, „third-3-0“.
 */
defined('CMS') or exit;

/** Setzliste: Die stärksten Teilnehmer treffen erst spät aufeinander, z. B. 8 → 1,8,4,5,2,7,3,6 */
function bs_tu_seed_order(int $size): array
{
    $order = [1];
    while (count($order) < $size) {
        $n = count($order) * 2 + 1;
        $next = [];
        foreach ($order as $s) {
            $next[] = $s;
            $next[] = $n - $s;
        }
        $order = $next;
    }
    return $order;
}

function bs_tu_match(string $kind, int $round, int $pos, int $t1 = 0, int $t2 = 0): array
{
    return ['kind' => $kind, 'round' => $round, 'pos' => $pos, 't1' => $t1, 't2' => $t2, 's1' => null, 's2' => null, 'winner' => 0];
}

function bs_tu_key(array $m): string
{
    return $m['kind'] . '-' . $m['round'] . '-' . $m['pos'];
}

/** Turnierbaum anlegen. $ids: Teilnehmer in der Reihenfolge der Setzliste (mindestens 2) */
function bs_tu_build_ko(array $ids, bool $third): array
{
    $ids = array_values($ids);
    $n = count($ids);
    if ($n < 2) {
        throw new InvalidArgumentException('Für einen Turnierbaum braucht es mindestens zwei Teilnehmer.');
    }
    $rounds = (int) ceil(log($n, 2) - 1e-9);
    $order = bs_tu_seed_order(2 ** $rounds);
    $out = [];
    for ($r = 1; $r <= $rounds; $r++) {
        for ($p = 0; $p < 2 ** ($rounds - $r); $p++) {
            $m = bs_tu_match('main', $r, $p);
            if ($r === 1) {
                $m['t1'] = (int) ($ids[$order[2 * $p] - 1] ?? 0);
                $m['t2'] = (int) ($ids[$order[2 * $p + 1] - 1] ?? 0);
            }
            $out[bs_tu_key($m)] = $m;
        }
    }
    // Ein Spiel um Platz 3 gibt es nur, wenn beide Halbfinals wirklich gespielt werden
    if ($third && $n >= 4) {
        $m = bs_tu_match('third', $rounds, 0);
        $out[bs_tu_key($m)] = $m;
    }
    return bs_tu_advance($out);
}

/**
 * Sieger in die nächste Runde setzen. Ändert sich dadurch ein Teilnehmer, wird das Ergebnis
 * dieses späteren Spiels gelöscht, weil es nicht mehr stimmt.
 */
function bs_tu_advance(array $ms): array
{
    $rounds = bs_tu_rounds($ms);
    $place = function (string $k, int $t1, int $t2) use (&$ms) {
        if ($ms[$k]['t1'] !== $t1 || $ms[$k]['t2'] !== $t2) {
            $ms[$k] = array_merge($ms[$k], ['t1' => $t1, 't2' => $t2, 's1' => null, 's2' => null, 'winner' => 0]);
        }
    };
    for ($p = 0; isset($ms['main-1-' . $p]); $p++) {
        $m = $ms['main-1-' . $p];
        if (!$m['t1'] || !$m['t2']) {
            $ms['main-1-' . $p]['winner'] = $m['t1'] ?: $m['t2']; // Freilos
        }
    }
    for ($r = 2; $r <= $rounds; $r++) {
        for ($p = 0; isset($ms["main-$r-$p"]); $p++) {
            $q = $r - 1;
            $place("main-$r-$p", $ms["main-$q-" . (2 * $p)]['winner'], $ms["main-$q-" . (2 * $p + 1)]['winner']);
        }
    }
    if (isset($ms["third-$rounds-0"])) {
        $q = $rounds - 1;
        $loser = fn (array $m): int => $m['winner'] ? ($m['winner'] === $m['t1'] ? $m['t2'] : $m['t1']) : 0;
        $place("third-$rounds-0", $loser($ms["main-$q-0"]), $loser($ms["main-$q-1"]));
    }
    return $ms;
}

function bs_tu_rounds(array $ms): int
{
    return $ms ? max(array_column($ms, 'round')) : 0;
}

/** Ergebnis eintragen (null, null = löschen). Im K.-o.-System gibt es kein Unentschieden. */
function bs_tu_result(array $ms, string $key, ?int $s1, ?int $s2, bool $ko): array
{
    $m = $ms[$key] ?? null;
    if (!$m || !$m['t1'] || !$m['t2']) {
        throw new InvalidArgumentException('Dieses Spiel hat noch nicht zwei Teilnehmer.');
    }
    if (($s1 === null) !== ($s2 === null)) {
        throw new InvalidArgumentException('Bitte trage für beide Seiten Punkte ein.');
    }
    if ($ko && $s1 !== null && $s1 === $s2) {
        throw new InvalidArgumentException('Im K.-o.-System muss jemand gewinnen. Ein Unentschieden geht nicht.');
    }
    $ms[$key]['s1'] = $s1;
    $ms[$key]['s2'] = $s2;
    $ms[$key]['winner'] = $s1 === null || $s1 === $s2 ? 0 : ($s1 > $s2 ? $m['t1'] : $m['t2']);
    return $ko ? bs_tu_advance($ms) : $ms;
}

/** Jeder gegen jeden: Spieltage nach dem Kreis-Verfahren */
function bs_tu_build_league(array $ids): array
{
    $ids = array_values($ids);
    if (count($ids) < 2) {
        throw new InvalidArgumentException('Für einen Spielplan braucht es mindestens zwei Teilnehmer.');
    }
    if (count($ids) % 2) {
        $ids[] = 0; // spielfrei
    }
    $n = count($ids);
    $out = [];
    for ($r = 1; $r < $n; $r++) {
        $pos = 0;
        for ($i = 0; $i < $n / 2; $i++) {
            [$a, $b] = [$ids[$i], $ids[$n - 1 - $i]];
            if ($a && $b) {
                $m = $i === 0 && $r % 2 === 0 ? bs_tu_match('main', $r, $pos++, $b, $a) : bs_tu_match('main', $r, $pos++, $a, $b);
                $out[bs_tu_key($m)] = $m;
            }
        }
        $last = array_pop($ids);
        array_splice($ids, 1, 0, [$last]);
    }
    return $out;
}

/** Tabelle: Sieg 3, Unentschieden 1 Punkt. Bei Gleichstand zählen Differenz und erzielte Punkte. */
function bs_tu_table(array $ids, array $ms): array
{
    $t = [];
    foreach ($ids as $id) {
        $t[$id] = ['id' => $id, 'games' => 0, 'won' => 0, 'draw' => 0, 'lost' => 0, 'plus' => 0, 'minus' => 0, 'points' => 0];
    }
    foreach ($ms as $m) {
        if ($m['s1'] === null || !isset($t[$m['t1']], $t[$m['t2']])) {
            continue;
        }
        foreach ([[$m['t1'], $m['s1'], $m['s2']], [$m['t2'], $m['s2'], $m['s1']]] as [$id, $for, $against]) {
            $t[$id]['games']++;
            $t[$id]['plus'] += $for;
            $t[$id]['minus'] += $against;
            $t[$id][$for > $against ? 'won' : ($for === $against ? 'draw' : 'lost')]++;
            $t[$id]['points'] += $for > $against ? 3 : ($for === $against ? 1 : 0);
        }
    }
    $t = array_values($t);
    usort($t, fn ($a, $b) => [$b['points'], $b['plus'] - $b['minus'], $b['plus']] <=> [$a['points'], $a['plus'] - $a['minus'], $a['plus']]);
    return $t;
}

/** Sind alle Spiele entschieden? */
function bs_tu_finished(array $ms, bool $ko): bool
{
    foreach ($ms as $m) {
        if ($ko ? !$m['winner'] : $m['s1'] === null) {
            return false;
        }
    }
    return (bool) $ms;
}

function bs_tu_round_name(int $round, int $rounds): string
{
    return ['Finale', 'Halbfinale', 'Viertelfinale', 'Achtelfinale'][$rounds - $round] ?? 'Runde ' . $round;
}
