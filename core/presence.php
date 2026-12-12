<?php
/**
 * Baustein CMS – Wer bearbeitet gerade?
 *
 * Solange jemand eine Seite im Editor offen hat, meldet sich das Fenster alle 30 Sekunden.
 * Öffnet eine zweite Person dieselbe Seite, sieht sie oben einen Hinweis wie
 * „Anna bearbeitet diese Seite gerade“. Nach 90 Sekunden ohne Meldung gilt ein Fenster als geschlossen.
 */
defined('CMS') or exit;

const PRESENCE_INTERVAL = 30;
const PRESENCE_TIMEOUT = 90;

/** Ein Fenster als „bearbeitet gerade“ melden ($token unterscheidet mehrere Fenster derselben Person) */
function presence_ping(int $postId, int $userId, string $token): void
{
    if ($postId <= 0 || $userId <= 0 || !preg_match('/^[a-z0-9]{8,32}$/', $token)) {
        return;
    }
    try {
        q('DELETE FROM {edit_presence} WHERE post_id = ? AND user_id = ? AND token = ?', [$postId, $userId, $token]);
        q('INSERT INTO {edit_presence} (post_id, user_id, token, seen_at) VALUES (?, ?, ?, ?)', [$postId, $userId, $token, now()]);
        // Ab und zu alte Einträge aufräumen
        if (random_int(1, 20) === 1) {
            q('DELETE FROM {edit_presence} WHERE seen_at < ?', [date('Y-m-d H:i:s', time() - 3600)]);
        }
    } catch (Throwable $e) {
        // Tabelle fehlt (Datenbank noch nicht aktualisiert): dann eben ohne Hinweis
    }
}

/** Fenster wurde geschlossen */
function presence_leave(int $postId, int $userId, string $token): void
{
    try {
        q('DELETE FROM {edit_presence} WHERE post_id = ? AND user_id = ? AND token = ?', [$postId, $userId, $token]);
    } catch (Throwable $e) {
        // egal
    }
}

/**
 * Wer außer diesem Fenster hat die Seite gerade offen?
 * Liefert je Person: id, name, self (true = du selbst in einem anderen Fenster)
 */
function presence_others(int $postId, int $userId, string $token): array
{
    if ($postId <= 0) {
        return [];
    }
    try {
        $rows = q_all('SELECT p.user_id, MAX(p.seen_at) AS seen_at, u.username, u.display_name FROM {edit_presence} p'
            . ' JOIN {users} u ON u.id = p.user_id'
            . ' WHERE p.post_id = ? AND p.seen_at >= ? AND NOT (p.user_id = ? AND p.token = ?)'
            . ' GROUP BY p.user_id, u.username, u.display_name ORDER BY seen_at DESC',
            [$postId, date('Y-m-d H:i:s', time() - PRESENCE_TIMEOUT), $userId, $token]);
    } catch (Throwable $e) {
        return [];
    }
    $out = [];
    foreach ($rows as $r) {
        $out[] = ['id' => (int) $r['user_id'], 'name' => user_name($r), 'self' => (int) $r['user_id'] === $userId];
    }
    return $out;
}

/** Text für den Hinweis oben im Editor, leer = niemand sonst */
function presence_message(array $others, string $what = 'diese Seite'): string
{
    $names = [];
    $self = false;
    foreach ($others as $o) {
        if ($o['self']) {
            $self = true;
        } else {
            $names[] = $o['name'];
        }
    }
    if ($names) {
        $last = array_pop($names);
        $who = $names ? implode(', ', $names) . ' und ' . $last : $last;
        return $who . ($names ? ' bearbeiten ' : ' bearbeitet ') . $what . ' gerade. Wenn ihr gleichzeitig speichert, gilt die zuletzt gespeicherte Fassung. Sprecht euch am besten kurz ab.';
    }
    if ($self) {
        return 'Du hast ' . $what . ' noch in einem anderen Fenster offen. Speichere nur in einem Fenster, sonst überschreibt das eine das andere.';
    }
    return '';
}

/** Wer hat den Eintrag zuletzt gespeichert? (aus dem Versionsverlauf) Liefert id und name oder null */
function presence_last_editor(int $postId): ?array
{
    $r = q_one('SELECT u.id, u.username, u.display_name FROM {revisions} r JOIN {users} u ON u.id = r.user_id WHERE r.post_id = ? ORDER BY r.id DESC LIMIT 1', [$postId]);
    return $r ? ['id' => (int) $r['id'], 'name' => user_name($r)] : null;
}

/** Hinweis, wenn seit dem Öffnen jemand anderes (oder du in einem anderen Fenster) gespeichert hat */
function presence_changed_message(array $post, int $userId, string $what = 'diese Seite'): string
{
    $by = $post['type'] === 'section' ? null : presence_last_editor((int) $post['id']); // Abschnitte haben keine Versionen
    if ($by && $by['id'] === $userId) {
        $who = 'Du hast ' . $what . ' in einem anderen Fenster';
    } else {
        $who = ($by ? $by['name'] : 'Jemand') . ' hat ' . $what;
    }
    return $who . ' inzwischen gespeichert (' . format_date((string) $post['updated_at'], true) . ').'
        . ' Wenn du jetzt speicherst, ersetzt deine Fassung diese Änderungen.'
        . ($post['type'] === 'section' ? ' Lade die Seite neu, um den neuen Stand zu sehen.' : ' Die andere Fassung findest du danach unter „Versionen“.');
}
