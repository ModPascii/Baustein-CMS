<?php
/**
 * Baustein CMS – Startvorlagen für die Installation
 *
 * Bei der Installation wählt man, womit die Website startet: allgemeine Beispielseiten,
 * eine fertige Website für eine Bäckerei, einen Handwerksbetrieb, einen Verein oder einen Gaming-Clan, oder eine leere Website.
 * Alle Vorlagen nutzen nur Blöcke aus dem Kern, damit sie ohne Plugins funktionieren.
 */
defined('CMS') or exit;

/** Die Vorlagen zur Auswahl: Schlüssel => [Name, Beschreibung, Symbol] */
function starter_templates(): array
{
    return [
        'allgemein' => ['Beispielseiten', 'Startseite, Über uns, Kontakt, Impressum, Datenschutz und ein Blog-Beitrag zum Ausprobieren.', '🧱'],
        'baeckerei' => ['Bäckerei oder Café', 'Startseite mit Öffnungszeiten, Sortiment, Über uns, Aktuelles und Kontakt mit Bestellformular.', '🥐'],
        'handwerk' => ['Handwerksbetrieb', 'Startseite, Leistungen mit häufigen Fragen, Referenzen, Über uns und Kontakt mit Anfrageformular.', '🔨'],
        'verein' => ['Verein', 'Startseite, Über den Verein, Training und Termine, Neuigkeiten, Mitglied werden und Kontakt.', '🤝'],
        'gaming' => ['Gaming oder Clan', 'Startseite, Team, Server, Turniere und Matches, Neuigkeiten, Mitmachen und Kontakt. Mit dunklem Design.', '🎮'],
        'leer' => ['Leere Website', 'Keine Seiten. Du fängst ganz von vorne an.', '◻️'],
    ];
}

/** Gewählte Vorlage anlegen und eine passende Akzentfarbe setzen */
function install_starter(string $key, int $uid, string $site): void
{
    switch ($key) {
        case 'baeckerei':
            starter_baeckerei($uid, $site);
            break;
        case 'handwerk':
            starter_handwerk($uid, $site);
            break;
        case 'verein':
            starter_verein($uid, $site);
            break;
        case 'gaming':
            starter_gaming($uid, $site);
            break;
        case 'allgemein':
            starter_allgemein($uid, $site);
            break;
    }
    $accent = ['baeckerei' => '#b45309', 'handwerk' => '#c2410c', 'verein' => '#15803d', 'gaming' => '#8b5cf6'][$key] ?? '';
    if ($accent !== '') {
        q("UPDATE {settings} SET val = ? WHERE name = 'accent_color'", [$accent]);
    }
    if ($key === 'gaming' && is_file(CMS_ROOT . '/themes/nacht/theme.json')) {
        q("UPDATE {settings} SET val = 'nacht' WHERE name = 'theme'");
    }
}

/* Bausteine ----------------------------------------------------------------- */

function blk(string $type, array $data): array
{
    return ['id' => 'b' . bin2hex(random_bytes(4)), 'type' => $type, 'data' => $data];
}

function add_post(string $type, string $title, string $slug, array $blocks, int $uid, array $extra = []): int
{
    $now = now();
    return db_insert('posts', $extra + [
        'type' => $type,
        'title' => $title,
        'slug' => $slug,
        'content' => json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'excerpt' => '',
        'meta_description' => '',
        'featured_image' => '',
        'template' => 'default',
        'status' => 'published',
        'author_id' => $uid,
        'created_at' => $now,
        'updated_at' => $now,
        'published_at' => $now,
    ]);
}

/** Kurzer Hinweis oben auf Vorlagen-Seiten, damit klar ist, dass es Beispieltext ist */
function starter_note(string $what = 'diese Seite'): array
{
    return blk('text', ['content' => '<p><em>Beispieltext: Ersetze ' . $what . ' im Verwaltungsbereich durch deine eigenen Angaben.</em></p>', 'size' => 'small']);
}

/** Impressum und Datenschutz (Platzhalter, für alle Vorlagen gleich). Gibt [Impressum-ID, Datenschutz-ID] zurück. */
function starter_legal(int $uid): array
{
    $imprint = add_post('page', 'Impressum', 'impressum', [
        blk('text', ['content' => '<p><strong>Hinweis:</strong> Bitte ersetze diesen Platzhalter durch dein vollständiges Impressum. Für geschäftliche Websites in Deutschland, Österreich und der Schweiz ist ein Impressum in der Regel Pflicht.</p><p>Name<br>Straße Hausnummer<br>PLZ Ort</p><p>E-Mail: …<br>Telefon: …</p>']),
    ], $uid);
    $privacy = add_post('page', 'Datenschutz', 'datenschutz', [
        blk('text', ['content' => '<p><strong>Hinweis:</strong> Bitte ersetze diesen Platzhalter durch deine Datenschutzerklärung.</p><p>Gut zu wissen: Baustein CMS setzt für normale Besucher keine Cookies und lädt keine Schriften oder Skripte von fremden Servern. Videos von YouTube oder Vimeo werden erst nach einem Klick geladen.</p>']),
    ], $uid);
    return [$imprint, $privacy];
}

/** Kontaktformular-Block */
function starter_contact(string $title, string $subject, bool $phone = true, string $success = ''): array
{
    return blk('contact', [
        'title' => $title,
        'button_text' => 'Nachricht senden',
        'subject' => $subject,
        'show_phone' => $phone,
        'show_subject' => false,
        'privacy' => true,
        'privacy_url' => '/datenschutz',
        'success' => $success !== '' ? $success : 'Vielen Dank! Ihre Nachricht ist angekommen. Wir melden uns so schnell wie möglich.',
        'recipient' => '',
    ]);
}

/** Zwei oder drei Spalten mit Überschrift und Text */
function starter_columns(array $cols): array
{
    $out = [];
    foreach ($cols as [$head, $html]) {
        $out[] = ['blocks' => [
            blk('heading', ['text' => $head, 'level' => 'h3']),
            blk('text', ['content' => $html]),
        ]];
    }
    return blk('columns', ['count' => (string) count($cols), 'ratio' => 'equal', 'valign' => 'top', 'columns' => $out]);
}

/**
 * Startseite festlegen und Menüs anlegen.
 * $main: Liste aus [Seiten-ID, ''] oder [0, '/adresse', 'Beschriftung']
 */
function starter_menus(int $home, array $main, array $footer): void
{
    q("UPDATE {settings} SET val = ? WHERE name = 'home_page'", [(string) $home]);
    $order = 0;
    foreach ($main as $item) {
        db_insert('menu_items', ['menu' => 'main', 'label' => $item[2] ?? '', 'url' => $item[1] ?? '', 'post_id' => $item[0] ?: null, 'new_tab' => 0, 'sort_order' => $order++]);
    }
    $order = 0;
    foreach ($footer as $pid) {
        db_insert('menu_items', ['menu' => 'footer', 'label' => '', 'url' => '', 'post_id' => $pid, 'new_tab' => 0, 'sort_order' => $order++]);
    }
}

/** Blog-Beitrag mit Kategorie */
function starter_post(int $uid, string $title, string $slug, array $blocks, string $excerpt, string $category, int $daysAgo = 0): int
{
    $date = date('Y-m-d H:i:s', time() - $daysAgo * 86400);
    $id = add_post('post', $title, $slug, $blocks, $uid, ['excerpt' => $excerpt, 'created_at' => $date, 'updated_at' => $date, 'published_at' => $date]);
    $cat = q_one("SELECT id FROM {terms} WHERE taxonomy = 'category' AND slug = ?", [slugify($category)]);
    $tid = $cat ? (int) $cat['id'] : db_insert('terms', ['taxonomy' => 'category', 'name' => $category, 'slug' => slugify($category), 'description' => '']);
    q('INSERT INTO {post_terms} (post_id, term_id) VALUES (?, ?)', [$id, $tid]);
    return $id;
}

/* Allgemeine Beispielseiten (wie bisher) ------------------------------------ */

function starter_allgemein(int $uid, string $site): void
{
    $home = add_post('page', 'Startseite', 'startseite', [
        blk('hero', [
            'title' => 'Willkommen bei ' . $site,
            'text' => "Diese Startseite wurde mit Baustein CMS gebaut.\nÄndere sie im Verwaltungsbereich – Block für Block, ganz ohne Code.",
            'button_text' => 'Mehr über uns', 'button_url' => '/ueber-uns',
            'button2_text' => 'Zum Blog', 'button2_url' => '/blog',
            'height' => 'l', 'align' => 'center', 'overlay' => 45, 'level' => 'h1',
        ]),
        blk('spacer', ['height' => 's']),
        blk('heading', ['text' => 'Was du hier bekommst', 'level' => 'h2', 'align' => 'center']),
        blk('text', ['content' => '<p>Ein eigenes Content-Management-System – kostenlos, schlank und komplett unter deiner Kontrolle.</p>', 'size' => 'large', 'align' => 'center']),
        blk('features', [
            'cols' => '3', 'style' => 'cards', 'link_text' => 'Mehr erfahren',
            'items' => [
                ['icon' => '🧱', 'title' => 'Bauen mit Blöcken', 'text' => 'Überschriften, Texte, Bilder, Spalten, Galerien, Videos und mehr – einfach zusammenklicken.', 'link' => ''],
                ['icon' => '🎨', 'title' => 'Eigenes Design', 'text' => 'Farben, Schriften, Logo und Menüs stellst du im Bereich „Design“ ein.', 'link' => ''],
                ['icon' => '🔒', 'title' => 'Gehört dir', 'text' => 'Keine Abos, keine Werbung, keine externen Dienste. Deine Daten bleiben auf deinem Server.', 'link' => ''],
            ],
        ]),
        blk('spacer', ['height' => 'm']),
        blk('heading', ['text' => 'Aus dem Blog', 'level' => 'h2', 'align' => 'left', '_width' => 'wide']),
        blk('latest_posts', ['count' => 3, 'cols' => '3', 'show_image' => true, 'show_excerpt' => true, 'show_date' => true]),
        blk('spacer', ['height' => 'm']),
        blk('hero', [
            'title' => 'Lust auf mehr?', 'text' => 'Schreib uns – wir freuen uns auf deine Nachricht.',
            'button_text' => 'Kontakt aufnehmen', 'button_url' => '/kontakt',
            'height' => 's', 'align' => 'center', 'overlay' => 45, 'level' => 'h2',
        ]),
    ], $uid, ['template' => 'full', 'meta_description' => 'Willkommen auf unserer Website.']);

    $about = add_post('page', 'Über uns', 'ueber-uns', [
        blk('text', ['content' => '<p>Hier kannst du dich und dein Projekt vorstellen. Klicke im Verwaltungsbereich auf <strong>Seiten → Über uns</strong>, um diesen Text zu ändern.</p>', 'size' => 'large']),
        blk('heading', ['text' => 'Unsere Geschichte', 'level' => 'h2']),
        blk('text', ['content' => '<p>Erzähle, wie alles angefangen hat, was dich antreibt und was Besucher bei dir erwartet.</p><ul><li>Was macht dich besonders?</li><li>Für wen ist dein Angebot?</li><li>Wie kann man dich erreichen?</li></ul>']),
        blk('quote', ['text' => 'Einfachheit ist die höchste Stufe der Vollendung.', 'author' => 'Leonardo da Vinci', 'style' => 'large']),
        blk('heading', ['text' => 'Häufige Fragen', 'level' => 'h2']),
        blk('faq', ['schema' => true, 'items' => [
            ['question' => 'Wie bearbeite ich diese Seite?', 'answer' => 'Melde dich unter /admin an, öffne „Seiten“ und klicke auf „Über uns“.'],
            ['question' => 'Kann ich eigene Blöcke hinzufügen?', 'answer' => 'Ja – über Plugins. Offizielle Plugins installierst du unter „Plugins“ mit einem Klick.'],
        ]]),
    ], $uid);

    $contact = add_post('page', 'Kontakt', 'kontakt', [
        blk('text', ['content' => '<p>Schreib uns einfach über das Formular – wir melden uns so schnell wie möglich.</p>', 'size' => 'large']),
        starter_columns([
            ['Adresse', '<p>Musterfirma<br>Musterstraße 1<br>12345 Musterstadt</p>'],
            ['Telefon', '<p>01234 / 567890<br>Mo–Fr 9–17 Uhr</p>'],
        ]),
        starter_contact('Nachricht schreiben', 'Neue Nachricht über die Website', true, 'Vielen Dank! Deine Nachricht ist angekommen. Wir melden uns so schnell wie möglich.'),
    ], $uid);

    [$imprint, $privacy] = starter_legal($uid);

    $hello = add_post('post', 'Hallo Welt – dein erster Beitrag', 'hallo-welt', [
        blk('text', ['content' => '<p>Das ist dein erster Blog-Beitrag. Du kannst ihn bearbeiten oder löschen – und dann mit dem Schreiben loslegen!</p>', 'size' => 'large']),
        blk('heading', ['text' => 'So funktioniert der Editor', 'level' => 'h2']),
        blk('text', ['content' => '<p>Jeder Inhalt besteht aus <strong>Blöcken</strong>. Mit dem Plus-Symbol fügst du neue Blöcke hinzu, mit den Pfeilen änderst du die Reihenfolge, und über „Vorschau“ siehst du sofort, wie alles aussieht.</p><ol><li>Block hinzufügen</li><li>Inhalt eingeben</li><li>Speichern – fertig.</li></ol>']),
    ], $uid, ['excerpt' => 'Dein erster Beitrag – hier erfährst du, wie der Block-Editor funktioniert.']);

    // Eine Beispiel-Kategorie und ein Schlagwort für den ersten Beitrag
    $cat = db_insert('terms', ['taxonomy' => 'category', 'name' => 'Neuigkeiten', 'slug' => 'neuigkeiten', 'description' => '']);
    $tag = db_insert('terms', ['taxonomy' => 'tag', 'name' => 'Erste Schritte', 'slug' => 'erste-schritte', 'description' => '']);
    foreach ([$cat, $tag] as $tid) {
        q('INSERT INTO {post_terms} (post_id, term_id) VALUES (?, ?)', [$hello, $tid]);
    }

    starter_menus($home, [[$home, ''], [$about, ''], [0, '/blog', 'Blog'], [$contact, '']], [$imprint, $privacy]);
}

/* Bäckerei oder Café ---------------------------------------------------------- */

function starter_baeckerei(int $uid, string $site): void
{
    $hours = starter_columns([
        ['Montag bis Freitag', '<p>6:00 – 18:30 Uhr</p>'],
        ['Samstag', '<p>6:00 – 13:00 Uhr</p>'],
        ['Sonntag', '<p>7:30 – 11:00 Uhr<br>(nur Brötchen und Kuchen)</p>'],
    ]);

    $home = add_post('page', 'Startseite', 'startseite', [
        blk('hero', [
            'title' => 'Frisch gebacken. Jeden Morgen.',
            'text' => 'Willkommen bei ' . $site . '. Brot, Brötchen, Kuchen und Torten aus unserer Backstube, mit Zeit und guten Zutaten gemacht.',
            'button_text' => 'Unser Sortiment', 'button_url' => '/sortiment',
            'button2_text' => 'Torte bestellen', 'button2_url' => '/kontakt',
            'height' => 'l', 'align' => 'center', 'overlay' => 45, 'level' => 'h1',
        ]),
        blk('spacer', ['height' => 's']),
        blk('features', [
            'cols' => '3', 'style' => 'cards', 'link_text' => 'Mehr erfahren',
            'items' => [
                ['icon' => '🥖', 'title' => 'Brot und Brötchen', 'text' => 'Jeden Tag frisch aus dem Ofen. Mit Sauerteig und langer Teigruhe.', 'link' => '/sortiment'],
                ['icon' => '🎂', 'title' => 'Kuchen und Torten', 'text' => 'Für jeden Tag und für besondere Anlässe. Torten auch auf Bestellung.', 'link' => '/sortiment'],
                ['icon' => '☕', 'title' => 'Frühstück und Kaffee', 'text' => 'Setzen Sie sich zu uns: Frühstück, Kaffee und ein Stück Kuchen.', 'link' => '/ueber-uns'],
            ],
        ]),
        blk('spacer', ['height' => 'm']),
        blk('heading', ['text' => 'Öffnungszeiten', 'level' => 'h2', 'align' => 'center']),
        $hours,
        blk('spacer', ['height' => 'm']),
        blk('heading', ['text' => 'Aktuelles aus der Backstube', 'level' => 'h2', 'align' => 'left', '_width' => 'wide']),
        blk('latest_posts', ['count' => 3, 'cols' => '3', 'show_image' => true, 'show_excerpt' => true, 'show_date' => true]),
        blk('spacer', ['height' => 'm']),
        blk('hero', [
            'title' => 'Eine Torte für Ihr Fest?', 'text' => 'Geburtstag, Hochzeit oder Firmenfeier: Schreiben Sie uns, wir beraten Sie gern.',
            'button_text' => 'Jetzt anfragen', 'button_url' => '/kontakt',
            'height' => 's', 'align' => 'center', 'overlay' => 45, 'level' => 'h2',
        ]),
    ], $uid, ['template' => 'full', 'meta_description' => $site . ': Brot, Brötchen, Kuchen und Torten, jeden Tag frisch gebacken.']);

    $sortiment = add_post('page', 'Sortiment', 'sortiment', [
        starter_note('die Produkte und Preise'),
        blk('text', ['content' => '<p>Alles, was Sie bei uns finden, backen wir selbst. Was es heute gibt, sehen Sie am besten direkt in der Theke.</p>', 'size' => 'large']),
        blk('heading', ['text' => 'Brot', 'level' => 'h2']),
        blk('text', ['content' => '<ul><li>Bauernbrot (Roggen-Weizen, Sauerteig)</li><li>Dinkel-Vollkornbrot</li><li>Zopf (Freitag und Samstag)</li><li>Wechselndes Brot der Woche</li></ul>']),
        blk('heading', ['text' => 'Kleingebäck', 'level' => 'h2']),
        blk('text', ['content' => '<ul><li>Brötchen, Laugenbrezeln und Gipfeli</li><li>Croissants, auch mit Schokolade</li><li>Belegte Brötchen zum Mitnehmen</li></ul>']),
        blk('heading', ['text' => 'Kuchen und Torten', 'level' => 'h2']),
        blk('text', ['content' => '<ul><li>Obstkuchen je nach Saison</li><li>Käsekuchen und Schokoladenkuchen</li><li>Torten auf Bestellung, mindestens drei Tage im Voraus</li></ul>']),
        blk('button', ['text' => 'Torte bestellen', 'url' => '/kontakt', 'style' => 'primary', 'size' => 'normal', 'align' => 'left', 'new_tab' => false]),
    ], $uid, ['meta_description' => 'Unser Sortiment: Brot, Kleingebäck, Kuchen und Torten auf Bestellung.']);

    $about = add_post('page', 'Über uns', 'ueber-uns', [
        starter_note(),
        blk('text', ['content' => '<p>' . e($site) . ' ist ein Familienbetrieb. Seit vielen Jahren stehen wir jede Nacht in der Backstube, damit Sie morgens frisches Brot bekommen.</p>', 'size' => 'large']),
        blk('heading', ['text' => 'Unsere Backstube', 'level' => 'h2']),
        blk('text', ['content' => '<p>Erzählen Sie hier, wie alles angefangen hat, woher Ihr Mehl kommt und was Ihr Brot besonders macht. Ein Foto vom Team oder aus der Backstube passt hier gut dazu.</p>']),
        blk('quote', ['text' => 'Gutes Brot braucht Zeit. Die nehmen wir uns.', 'author' => 'Das Team von ' . $site, 'style' => 'large']),
        blk('heading', ['text' => 'Unser Café', 'level' => 'h2']),
        blk('text', ['content' => '<p>Bei uns können Sie auch frühstücken oder einfach einen Kaffee mit einem Stück Kuchen genießen. Wir haben Platz für etwa 20 Gäste, im Sommer auch draußen.</p>']),
    ], $uid);

    $contact = add_post('page', 'Kontakt', 'kontakt', [
        starter_note('Adresse und Telefonnummer'),
        starter_columns([
            ['Adresse', '<p>' . e($site) . '<br>Musterstraße 1<br>12345 Musterstadt</p>'],
            ['Telefon', '<p>01234 / 567890</p>'],
            ['Öffnungszeiten', '<p>Mo–Fr 6:00–18:30<br>Sa 6:00–13:00<br>So 7:30–11:00</p>'],
        ]),
        starter_contact('Torte bestellen oder Frage stellen', 'Bestellung oder Anfrage über die Website', true,
            'Vielen Dank! Ihre Nachricht ist angekommen. Wir melden uns, um die Bestellung zu bestätigen.'),
        blk('text', ['content' => '<p>Bitte bestellen Sie Torten mindestens drei Tage im Voraus. Ihre Bestellung gilt erst, wenn wir sie bestätigt haben.</p>', 'size' => 'small']),
    ], $uid);

    [$imprint, $privacy] = starter_legal($uid);

    starter_post($uid, 'Neu: unser Brot der Woche', 'brot-der-woche', [
        blk('text', ['content' => '<p>Ab sofort backen wir jede Woche ein besonderes Brot, das es sonst nicht gibt. Diese Woche: ein kräftiges Roggenbrot mit Walnüssen.</p>', 'size' => 'large']),
        blk('text', ['content' => '<p>So schreiben Sie selbst einen Beitrag: Unter <strong>Beiträge → Neuer Beitrag</strong> Titel eingeben, Text schreiben, speichern. Er erscheint automatisch auf der Startseite.</p>']),
    ], 'Jede Woche ein besonderes Brot, das es sonst nicht gibt.', 'Aktuelles', 2);

    starter_menus($home, [[$home, ''], [$sortiment, ''], [$about, ''], [0, '/blog', 'Aktuelles'], [$contact, '']], [$imprint, $privacy]);
}

/* Handwerksbetrieb ------------------------------------------------------------- */

function starter_handwerk(int $uid, string $site): void
{
    $home = add_post('page', 'Startseite', 'startseite', [
        blk('hero', [
            'title' => 'Ihr Fachbetrieb in der Region',
            'text' => $site . ': sauber, pünktlich und zum fairen Preis. Von der Beratung bis zur fertigen Arbeit aus einer Hand.',
            'button_text' => 'Angebot anfragen', 'button_url' => '/kontakt',
            'button2_text' => 'Unsere Leistungen', 'button2_url' => '/leistungen',
            'height' => 'l', 'align' => 'left', 'overlay' => 50, 'level' => 'h1',
        ]),
        blk('spacer', ['height' => 's']),
        blk('heading', ['text' => 'Was wir für Sie tun', 'level' => 'h2', 'align' => 'center']),
        blk('features', [
            'cols' => '3', 'style' => 'cards', 'link_text' => 'Mehr erfahren',
            'items' => [
                ['icon' => '🛠️', 'title' => 'Neubau und Umbau', 'text' => 'Wir planen mit Ihnen und setzen um, was Sie sich vorstellen.', 'link' => '/leistungen'],
                ['icon' => '🔧', 'title' => 'Reparatur und Wartung', 'text' => 'Schnelle Hilfe, wenn etwas kaputt ist. Auch kleine Aufträge.', 'link' => '/leistungen'],
                ['icon' => '📋', 'title' => 'Beratung vor Ort', 'text' => 'Wir kommen vorbei, schauen uns alles an und machen Ihnen ein klares Angebot.', 'link' => '/kontakt'],
            ],
        ]),
        blk('spacer', ['height' => 'm']),
        blk('heading', ['text' => 'Darum arbeiten Kunden gern mit uns', 'level' => 'h2', 'align' => 'center']),
        blk('features', [
            'cols' => '4', 'style' => 'centered', 'link_text' => '',
            'items' => [
                ['icon' => '✅', 'title' => 'Meisterbetrieb', 'text' => 'Ausgebildete Fachleute für jede Arbeit.', 'link' => ''],
                ['icon' => '⏱️', 'title' => 'Pünktlich', 'text' => 'Wir sagen, wann wir kommen, und halten uns daran.', 'link' => ''],
                ['icon' => '💶', 'title' => 'Fester Preis', 'text' => 'Ein klares Angebot ohne Überraschungen.', 'link' => ''],
                ['icon' => '🧹', 'title' => 'Sauber', 'text' => 'Wir hinterlassen die Baustelle aufgeräumt.', 'link' => ''],
            ],
        ]),
        blk('spacer', ['height' => 'm']),
        blk('quote', ['text' => 'Schnell da, sauber gearbeitet und genau so teuer wie im Angebot. Gerne wieder.', 'author' => 'Familie M., Musterstadt', 'style' => 'large']),
        blk('spacer', ['height' => 'm']),
        blk('hero', [
            'title' => 'Haben Sie ein Projekt?', 'text' => 'Rufen Sie an oder schreiben Sie uns. Das Angebot ist kostenlos.',
            'button_text' => 'Angebot anfragen', 'button_url' => '/kontakt',
            'height' => 's', 'align' => 'center', 'overlay' => 45, 'level' => 'h2',
        ]),
    ], $uid, ['template' => 'full', 'meta_description' => $site . ': Ihr Fachbetrieb für Neubau, Umbau und Reparatur. Kostenloses Angebot anfragen.']);

    $services = add_post('page', 'Leistungen', 'leistungen', [
        starter_note('die Leistungen'),
        blk('text', ['content' => '<p>Hier ein Überblick, was wir für Sie erledigen. Fehlt etwas? Fragen Sie einfach nach.</p>', 'size' => 'large']),
        blk('features', [
            'cols' => '2', 'style' => 'cards', 'link_text' => '',
            'items' => [
                ['icon' => '🏠', 'title' => 'Neubau', 'text' => 'Beschreiben Sie hier Ihre erste Leistung in zwei, drei Sätzen.', 'link' => ''],
                ['icon' => '🔨', 'title' => 'Umbau und Sanierung', 'text' => 'Beschreiben Sie hier Ihre zweite Leistung.', 'link' => ''],
                ['icon' => '🔧', 'title' => 'Reparaturen', 'text' => 'Auch kleine Aufträge erledigen wir zuverlässig.', 'link' => ''],
                ['icon' => '🛡️', 'title' => 'Wartung', 'text' => 'Regelmäßige Kontrolle, damit nichts kaputtgeht.', 'link' => ''],
            ],
        ]),
        blk('heading', ['text' => 'Häufige Fragen', 'level' => 'h2']),
        blk('faq', ['schema' => true, 'items' => [
            ['question' => 'Kostet das Angebot etwas?', 'answer' => 'Nein. Wir schauen uns alles an und machen Ihnen ein kostenloses, unverbindliches Angebot.'],
            ['question' => 'In welchem Gebiet arbeiten Sie?', 'answer' => 'In Musterstadt und etwa 30 Kilometer im Umkreis.'],
            ['question' => 'Wie schnell können Sie kommen?', 'answer' => 'Für Reparaturen meist innerhalb weniger Tage. Bei größeren Arbeiten sprechen wir den Termin gemeinsam ab.'],
        ]]),
        blk('button', ['text' => 'Angebot anfragen', 'url' => '/kontakt', 'style' => 'primary', 'size' => 'large', 'align' => 'left', 'new_tab' => false]),
    ], $uid, ['meta_description' => 'Unsere Leistungen: Neubau, Umbau, Sanierung, Reparatur und Wartung.']);

    $refs = add_post('page', 'Referenzen', 'referenzen', [
        blk('text', ['content' => '<p>Ein paar Arbeiten, auf die wir stolz sind.</p>', 'size' => 'large']),
        blk('text', ['content' => '<p><em>Tipp: Füge hier mit dem Block „Galerie“ Fotos deiner Arbeiten ein. Vorher und nachher wirkt besonders gut. Gib jedem Bild in der Mediathek eine kurze Beschreibung.</em></p>']),
        starter_columns([
            ['Badsanierung in Musterstadt', '<p>Altes Bad komplett erneuert, in drei Wochen fertig.</p>'],
            ['Dachausbau in Beispielort', '<p>Aus dem Dachboden wurde ein helles Kinderzimmer.</p>'],
        ]),
    ], $uid);

    $about = add_post('page', 'Über uns', 'ueber-uns', [
        starter_note(),
        blk('text', ['content' => '<p>' . e($site) . ' ist ein Familienbetrieb mit einem kleinen, eingespielten Team.</p>', 'size' => 'large']),
        blk('heading', ['text' => 'Unser Team', 'level' => 'h2']),
        starter_columns([
            ['Max Mustermann', '<p>Inhaber und Meister</p>'],
            ['Anna Beispiel', '<p>Büro und Termine</p>'],
            ['Tom Muster', '<p>Geselle</p>'],
        ]),
        blk('heading', ['text' => 'Wir bilden aus', 'level' => 'h2']),
        blk('text', ['content' => '<p>Du suchst eine Lehrstelle? Melde dich gern bei uns.</p>']),
    ], $uid);

    $contact = add_post('page', 'Kontakt', 'kontakt', [
        starter_note('Adresse und Telefonnummer'),
        starter_columns([
            ['Adresse', '<p>' . e($site) . '<br>Musterstraße 1<br>12345 Musterstadt</p>'],
            ['Telefon', '<p>01234 / 567890<br>Mo–Fr 7–17 Uhr</p>'],
        ]),
        starter_contact('Angebot anfragen', 'Anfrage über die Website', true),
        blk('text', ['content' => '<p>Beschreiben Sie kurz, worum es geht und wo. Wir melden uns innerhalb von zwei Werktagen.</p>', 'size' => 'small']),
    ], $uid);

    [$imprint, $privacy] = starter_legal($uid);

    starter_menus($home, [[$home, ''], [$services, ''], [$refs, ''], [$about, ''], [$contact, '']], [$imprint, $privacy]);
}

/* Verein ------------------------------------------------------------------------- */

function starter_verein(int $uid, string $site): void
{
    $home = add_post('page', 'Startseite', 'startseite', [
        blk('hero', [
            'title' => 'Willkommen beim ' . $site,
            'text' => 'Gemeinsam mehr erleben. Schau vorbei, mach mit, und werde Teil unseres Vereins.',
            'button_text' => 'Mitglied werden', 'button_url' => '/mitglied-werden',
            'button2_text' => 'Training und Termine', 'button2_url' => '/training',
            'height' => 'l', 'align' => 'center', 'overlay' => 45, 'level' => 'h1',
        ]),
        blk('spacer', ['height' => 's']),
        blk('features', [
            'cols' => '3', 'style' => 'cards', 'link_text' => 'Mehr erfahren',
            'items' => [
                ['icon' => '🏃', 'title' => 'Mitmachen', 'text' => 'Für alle Altersgruppen. Ein Probetraining ist jederzeit kostenlos.', 'link' => '/training'],
                ['icon' => '🎉', 'title' => 'Gemeinschaft', 'text' => 'Feste, Ausflüge und viele nette Menschen.', 'link' => '/ueber-den-verein'],
                ['icon' => '🙌', 'title' => 'Helfen', 'text' => 'Ob Trainer, Kuchen oder Spende: Jede Hilfe zählt.', 'link' => '/kontakt'],
            ],
        ]),
        blk('spacer', ['height' => 'm']),
        blk('heading', ['text' => 'Neuigkeiten', 'level' => 'h2', 'align' => 'left', '_width' => 'wide']),
        blk('latest_posts', ['count' => 3, 'cols' => '3', 'show_image' => true, 'show_excerpt' => true, 'show_date' => true]),
        blk('spacer', ['height' => 'm']),
        blk('hero', [
            'title' => 'Lust mitzumachen?', 'text' => 'Komm einfach zu einem Probetraining vorbei oder schreib uns.',
            'button_text' => 'Mitglied werden', 'button_url' => '/mitglied-werden',
            'height' => 's', 'align' => 'center', 'overlay' => 45, 'level' => 'h2',
        ]),
    ], $uid, ['template' => 'full', 'meta_description' => $site . ': Training, Termine und Neuigkeiten. Jetzt Mitglied werden.']);

    $about = add_post('page', 'Über den Verein', 'ueber-den-verein', [
        starter_note(),
        blk('text', ['content' => '<p>Der ' . e($site) . ' wurde 1950 gegründet und hat heute rund 200 Mitglieder.</p>', 'size' => 'large']),
        blk('heading', ['text' => 'Unsere Geschichte', 'level' => 'h2']),
        blk('text', ['content' => '<p>Erzählt hier, wie der Verein entstanden ist, was ihr erreicht habt und was euch wichtig ist.</p>']),
        blk('heading', ['text' => 'Der Vorstand', 'level' => 'h2']),
        starter_columns([
            ['Präsidium', '<p>Max Mustermann</p>'],
            ['Kasse', '<p>Anna Beispiel</p>'],
            ['Sekretariat', '<p>Tom Muster</p>'],
        ]),
    ], $uid);

    $training = add_post('page', 'Training und Termine', 'training', [
        starter_note('die Zeiten'),
        blk('heading', ['text' => 'Trainingszeiten', 'level' => 'h2']),
        starter_columns([
            ['Kinder (6–12 Jahre)', '<p>Dienstag 17:00–18:30<br>Turnhalle Musterschule</p>'],
            ['Jugend (13–17 Jahre)', '<p>Mittwoch 18:00–19:30<br>Sportplatz</p>'],
            ['Erwachsene', '<p>Donnerstag 19:30–21:00<br>Sportplatz</p>'],
        ]),
        blk('heading', ['text' => 'Nächste Termine', 'level' => 'h2']),
        blk('text', ['content' => '<ul><li>Mitgliederversammlung: März</li><li>Sommerfest: Juli</li><li>Weihnachtsfeier: Dezember</li></ul><p><em>Tipp: Mit dem Plugin „Termine“ aus dem Plugin-Katalog zeigst du Termine mit Datum und Kalender an.</em></p>']),
    ], $uid);

    $join = add_post('page', 'Mitglied werden', 'mitglied-werden', [
        blk('text', ['content' => '<p>Schön, dass du mitmachen möchtest! Komm am besten zuerst zu einem kostenlosen Probetraining.</p>', 'size' => 'large']),
        blk('heading', ['text' => 'Jahresbeitrag', 'level' => 'h2']),
        blk('text', ['content' => '<ul><li>Kinder und Jugendliche: 60 pro Jahr</li><li>Erwachsene: 120 pro Jahr</li><li>Familien: 200 pro Jahr</li></ul>']),
        blk('faq', ['schema' => true, 'items' => [
            ['question' => 'Kann ich erst einmal schnuppern?', 'answer' => 'Ja. Komm einfach zu einem Training. Die ersten drei Trainings sind kostenlos.'],
            ['question' => 'Wie kann ich kündigen?', 'answer' => 'Schriftlich zum Ende des Jahres. Eine kurze E-Mail genügt.'],
        ]]),
        starter_contact('Mitglied werden oder Probetraining anfragen', 'Mitgliedschaft oder Probetraining', true,
            'Danke! Deine Nachricht ist angekommen. Wir melden uns bald bei dir.'),
    ], $uid);

    $contact = add_post('page', 'Kontakt', 'kontakt', [
        starter_note('die Angaben'),
        starter_columns([
            ['Postadresse', '<p>' . e($site) . '<br>Musterstraße 1<br>12345 Musterstadt</p>'],
            ['E-Mail', '<p>info@example.org</p>'],
        ]),
        starter_contact('Schreib uns', 'Nachricht über die Website', false,
            'Danke! Deine Nachricht ist angekommen. Wir melden uns bald bei dir.'),
    ], $uid);

    [$imprint, $privacy] = starter_legal($uid);

    starter_post($uid, 'Rückblick: unser Sommerfest', 'rueckblick-sommerfest', [
        blk('text', ['content' => '<p>Was für ein Tag! Über 150 Gäste, viel Sonne und ein tolles Programm für die Kinder. Danke an alle Helferinnen und Helfer!</p>', 'size' => 'large']),
        blk('text', ['content' => '<p>So schreibst du selbst einen Beitrag: Unter <strong>Beiträge → Neuer Beitrag</strong> Titel eingeben, Text schreiben, Fotos mit dem Block „Galerie“ einfügen, speichern. Er erscheint automatisch auf der Startseite.</p>']),
    ], 'Über 150 Gäste, viel Sonne und ein tolles Programm.', 'Vereinsleben', 3);

    starter_menus($home, [[$home, ''], [$about, ''], [$training, ''], [0, '/blog', 'Neuigkeiten'], [$join, ''], [$contact, '']], [$imprint, $privacy]);
}

/* Gaming oder Clan ------------------------------------------------------------ */

function starter_gaming(int $uid, string $site): void
{
    $tip = fn (string $html): array => blk('text', ['content' => '<p><em>' . $html . '</em></p>', 'size' => 'small']);

    $home = add_post('page', 'Startseite', 'startseite', [
        blk('hero', [
            'title' => $site,
            'text' => 'Wir zocken zusammen, vom entspannten Abend bis zum Turnier. Komm auf unsere Server und lern uns kennen.',
            'button_text' => 'Mitmachen', 'button_url' => '/mitmachen',
            'button2_text' => 'Unsere Server', 'button2_url' => '/server',
            'height' => 'l', 'align' => 'center', 'overlay' => 45, 'level' => 'h1',
        ]),
        blk('spacer', ['height' => 's']),
        blk('features', [
            'cols' => '3', 'style' => 'cards', 'link_text' => 'Mehr erfahren',
            'items' => [
                ['icon' => '🖥️', 'title' => 'Eigene Server', 'text' => 'Immer online, faire Regeln und ein Team, das hilft.', 'link' => '/server'],
                ['icon' => '🏆', 'title' => 'Turniere', 'text' => 'Tretet gegeneinander an. Anfänger sind genauso willkommen wie Profis.', 'link' => '/matches'],
                ['icon' => '🎧', 'title' => 'Gute Leute', 'text' => 'Im Sprachchat findest du fast jeden Abend Mitspieler.', 'link' => '/team'],
            ],
        ]),
        blk('spacer', ['height' => 'm']),
        blk('heading', ['text' => 'Neuigkeiten', 'level' => 'h2', 'align' => 'left', '_width' => 'wide']),
        blk('latest_posts', ['count' => 3, 'cols' => '3', 'show_image' => true, 'show_excerpt' => true, 'show_date' => true]),
        blk('spacer', ['height' => 'm']),
        blk('hero', [
            'title' => 'Lust mitzuspielen?', 'text' => 'Schreib uns kurz, was du spielst. Wir melden uns bei dir.',
            'button_text' => 'Mitmachen', 'button_url' => '/mitmachen',
            'height' => 's', 'align' => 'center', 'overlay' => 45, 'level' => 'h2',
        ]),
    ], $uid, ['template' => 'full', 'meta_description' => $site . ': Server, Team, Turniere und Neuigkeiten. Jetzt mitmachen.']);

    $team = add_post('page', 'Team', 'team', [
        starter_note('die Namen'),
        blk('text', ['content' => '<p>Das sind die Leute hinter ' . e($site) . '.</p>', 'size' => 'large']),
        starter_columns([
            ['Nova', '<p>Leitung<br>Kümmert sich um alles, was sonst liegen bleibt.</p>'],
            ['Pixel', '<p>Server und Technik<br>Hilft, wenn etwas nicht läuft.</p>'],
            ['Kobold', '<p>Turniere<br>Plant Matches und sucht Gegner.</p>'],
        ]),
        $tip('Tipp: Mit dem Block „Clan / Team“ aus dem Plugin „Gaming“ zeigst du Mitglieder mit Bild, Rang, Spiel und Links.'),
    ], $uid);

    $server = add_post('page', 'Server', 'server', [
        starter_note('Adressen und Regeln'),
        blk('heading', ['text' => 'Minecraft', 'level' => 'h2']),
        blk('text', ['content' => '<p>Adresse: <strong>play.example.com</strong><br>Öffne Minecraft, klicke auf „Mehrspieler“ und dann auf „Server hinzufügen“.</p>']),
        $tip('Tipp: Mit dem Block „Server-Status“ aus dem Plugin „Gaming“ sehen Besucher hier, ob dein Server online ist und wie viele gerade spielen.'),
        blk('heading', ['text' => 'Unsere Regeln', 'level' => 'h2']),
        blk('text', ['content' => '<ul><li>Bleib freundlich, auch wenn du verlierst.</li><li>Keine Cheats und keine Hacks.</li><li>Zerstöre nichts, was andere gebaut haben.</li><li>Hör auf das Team. Bei Problemen helfen wir gern.</li></ul>']),
        blk('faq', ['schema' => true, 'items' => [
            ['question' => 'Kostet das Mitspielen etwas?', 'answer' => 'Nein. Unsere Server sind kostenlos.'],
            ['question' => 'Ich komme nicht auf den Server. Was tun?', 'answer' => 'Prüfe zuerst, ob deine Spielversion aktuell ist. Klappt es dann nicht, schreib uns über das Kontaktformular.'],
        ]]),
    ], $uid);

    $matches = add_post('page', 'Turniere und Matches', 'matches', [
        starter_note('die Termine'),
        blk('text', ['content' => '<p>Hier steht, wann wir spielen und wie es ausgegangen ist.</p>', 'size' => 'large']),
        blk('heading', ['text' => 'Als Nächstes', 'level' => 'h2']),
        blk('text', ['content' => '<ul><li>Freitag, 20 Uhr: Training</li><li>Samstag, 19 Uhr: Freundschaftsspiel</li></ul>']),
        $tip('Tipp: Mit dem Plugin „Turniere“ melden sich Spieler selbst an, und der Turnierbaum entsteht automatisch. Der Block „Matches“ zeigt eure nächsten Spiele und Ergebnisse.'),
    ], $uid);

    $join = add_post('page', 'Mitmachen', 'mitmachen', [
        blk('text', ['content' => '<p>Wir suchen Leute, die gern zusammen spielen. Du musst nicht gut sein, nur nett.</p>', 'size' => 'large']),
        blk('heading', ['text' => 'Was wir uns wünschen', 'level' => 'h2']),
        blk('text', ['content' => '<ul><li>Du bist mindestens 16 Jahre alt.</li><li>Du hast ein Mikrofon.</li><li>Du bist an ein bis zwei Abenden pro Woche dabei.</li></ul>']),
        starter_contact('Schreib uns', 'Mitmachen', false, 'Danke! Deine Nachricht ist angekommen. Wir melden uns bald bei dir.'),
        $tip('Tipp: Mit dem Plugin „Bewerbungen“ stellst du eigene Fragen und nimmst Bewerbungen mit einem Klick an oder lehnst sie ab.'),
    ], $uid);

    $contact = add_post('page', 'Kontakt', 'kontakt', [
        blk('text', ['content' => '<p>Fragen, Ideen oder ein Problem auf dem Server? Schreib uns.</p>', 'size' => 'large']),
        starter_contact('Nachricht schreiben', 'Nachricht über die Website', false, 'Danke! Deine Nachricht ist angekommen. Wir melden uns bald bei dir.'),
    ], $uid);

    [$imprint, $privacy] = starter_legal($uid);

    starter_post($uid, 'Unsere neue Website ist da', 'neue-website', [
        blk('text', ['content' => '<p>Ab sofort findest du hier alles zu unseren Servern, dem Team und den nächsten Turnieren.</p>', 'size' => 'large']),
        blk('text', ['content' => '<p>So schreibst du selbst einen Beitrag: Unter <strong>Beiträge → Neuer Beitrag</strong> Titel eingeben, Text schreiben, speichern. Er erscheint automatisch auf der Startseite.</p>']),
    ], 'Server, Team und Turniere: Alles an einem Ort.', 'Neuigkeiten');

    starter_menus($home, [[$home, ''], [$team, ''], [$server, ''], [$matches, ''], [0, '/blog', 'Neuigkeiten'], [$join, ''], [$contact, '']], [$imprint, $privacy]);
}
