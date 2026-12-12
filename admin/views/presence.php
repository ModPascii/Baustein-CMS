<?php
/**
 * Schnittstelle für den Editor: „Wer bearbeitet gerade?“
 * Das Editor-Fenster meldet sich hier regelmäßig und erfährt, wer die Seite sonst noch offen hat
 * und ob inzwischen jemand anderes gespeichert hat.
 */
defined('CMS') or exit;
require_once CMS_ROOT . '/core/presence.php';

if (!user_can('edit_content')) {
    json_response(['error' => 'Keine Berechtigung.'], 403);
}
if (!is_post() || !csrf_valid()) {
    json_response(['error' => 'Die Sitzung ist abgelaufen. Bitte lade die Seite neu.'], 400);
}
session_write_close();

$postId = (int) ($_POST['id'] ?? 0);
$token = (string) ($_POST['token'] ?? '');
$uid = (int) current_user()['id'];
$post = $postId ? get_post_by_id($postId) : null;
if (!$post) {
    json_response(['others' => [], 'message' => '']);
}

if (($_POST['leave'] ?? '') === '1') {
    presence_leave($postId, $uid, $token);
    json_response(['ok' => true]);
}

presence_ping($postId, $uid, $token);
$others = presence_others($postId, $uid, $token);
$what = ['post' => 'diesen Beitrag', 'section' => 'diesen Abschnitt'][$post['type']] ?? 'diese Seite';

// Hat jemand anderes gespeichert, seit dieses Fenster geöffnet wurde?
$changed = '';
$loaded = (string) ($_POST['loaded'] ?? '');
if ($loaded !== '' && (string) $post['updated_at'] !== $loaded) {
    $changed = presence_changed_message($post, $uid, $what);
}

json_response([
    'others' => $others,
    'message' => presence_message($others, $what),
    'changed' => $changed,
]);
