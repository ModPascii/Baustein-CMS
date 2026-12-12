<?php
/**
 * Baustein CMS – Datenbank-Aktualisierung
 *
 * Neue Versionen brauchen manchmal neue Tabellen oder Spalten. Beim ersten Aufruf nach einem
 * Update werden die fehlenden Teile automatisch ergänzt. Vorhandene Daten bleiben erhalten.
 */
defined('CMS') or exit;

const DB_VERSION = 5;

/** Prüfen, ob die Datenbank aktuell ist, und sie bei Bedarf aktualisieren */
function maybe_migrate(): void
{
    $current = (int) setting('db_version', '1');
    if ($current >= DB_VERSION) {
        return;
    }
    run_migrations($current);
}

function run_migrations(int $from): void
{
    if ($from < 2) {
        migrate_to_2();
    }
    if ($from < 3) {
        migrate_to_3();
    }
    if ($from < 4) {
        migrate_to_4();
    }
    if ($from < 5) {
        migrate_to_5();
    }
    q('DELETE FROM {settings} WHERE name = ?', ['db_version']);
    q('INSERT INTO {settings} (name, val) VALUES (?, ?)', ['db_version', (string) DB_VERSION]);
    settings_all(true);
}

function db_has_column(string $table, string $column): bool
{
    if (db_driver() === 'mysql') {
        return (bool) q_one('SHOW COLUMNS FROM {' . $table . '} LIKE ' . db()->quote($column));
    }
    foreach (q_all('PRAGMA table_info({' . $table . '})') as $c) {
        if ($c['name'] === $column) {
            return true;
        }
    }
    return false;
}

function db_add_column(string $table, string $column, string $mysqlDef, string $sqliteDef): void
{
    if (db_has_column($table, $column)) {
        return;
    }
    try {
        db()->exec(sql('ALTER TABLE {' . $table . '} ADD COLUMN ' . $column . ' ' . (db_driver() === 'mysql' ? $mysqlDef : $sqliteDef)));
    } catch (Throwable $e) {
        // Ein paralleler Aufruf hat die Spalte vielleicht gerade angelegt
        if (!db_has_column($table, $column)) {
            throw $e;
        }
    }
}

/** Version 2: Versionen, Kategorien, Weiterleitungen, Nachrichten, Statistik, Unterseiten, Zwei-Faktor-Anmeldung */
function migrate_to_2(): void
{
    $my = db_driver() === 'mysql';
    $engine = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $id = $my ? 'id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'id INTEGER PRIMARY KEY AUTOINCREMENT';
    $int = $my ? 'INT UNSIGNED' : 'INTEGER';
    $text = $my ? 'LONGTEXT' : 'TEXT';
    foreach ([10, 20, 190, 191, 500] as $len) {
        ${'s' . $len} = $my ? 'VARCHAR(' . $len . ')' : 'TEXT';
    }
    $dt = $my ? 'DATETIME' : 'TEXT';
    $end = $my ? ')' . $engine : ')';

    $stmts = [
        "CREATE TABLE IF NOT EXISTS {revisions} (
            $id,
            post_id $int NOT NULL,
            user_id $int NULL,
            created_at $dt NOT NULL,
            data $text NOT NULL
        $end",
        "CREATE TABLE IF NOT EXISTS {terms} (
            $id,
            taxonomy $s20 NOT NULL DEFAULT 'category',
            name $s190 NOT NULL DEFAULT '',
            slug $s190 NOT NULL,
            description " . ($my ? 'TEXT NULL' : "TEXT NOT NULL DEFAULT ''") . ",
            UNIQUE (taxonomy, slug)
        $end",
        "CREATE TABLE IF NOT EXISTS {post_terms} (
            post_id $int NOT NULL,
            term_id $int NOT NULL,
            PRIMARY KEY (post_id, term_id)
        $end",
        "CREATE TABLE IF NOT EXISTS {redirects} (
            $id,
            source $s191 NOT NULL,
            target $s500 NOT NULL DEFAULT '',
            code $int NOT NULL DEFAULT 301,
            hits $int NOT NULL DEFAULT 0,
            auto $int NOT NULL DEFAULT 0,
            created_at $dt NOT NULL,
            UNIQUE (source)
        $end",
        "CREATE TABLE IF NOT EXISTS {messages} (
            $id,
            post_id $int NULL,
            form $s190 NOT NULL DEFAULT '',
            name $s190 NOT NULL DEFAULT '',
            email $s190 NOT NULL DEFAULT '',
            data $text NOT NULL,
            is_read $int NOT NULL DEFAULT 0,
            created_at $dt NOT NULL
        $end",
        "CREATE TABLE IF NOT EXISTS {stats} (
            day $s10 NOT NULL,
            kind $s10 NOT NULL,
            item $s191 NOT NULL DEFAULT '',
            hits $int NOT NULL DEFAULT 0,
            PRIMARY KEY (day, kind, item)
        $end",
    ];
    foreach ($stmts as $s) {
        db()->exec(sql($s));
    }

    $indexes = [
        ['revisions', 'post', 'post_id'],
        ['post_terms', 'term', 'term_id'],
        ['messages', 'created', 'created_at'],
    ];
    foreach ($indexes as [$table, $name, $cols]) {
        try {
            if ($my) {
                db()->exec(sql('CREATE INDEX idx_' . $name . ' ON {' . $table . '} (' . $cols . ')'));
            } else {
                db()->exec(sql('CREATE INDEX IF NOT EXISTS {' . $table . '}_' . $name . ' ON {' . $table . '} (' . $cols . ')'));
            }
        } catch (Throwable $e) {
            // Index existiert bereits
        }
    }

    db_add_column('posts', 'parent_id', 'INT UNSIGNED NULL', 'INTEGER');
    db_add_column('users', 'totp_secret', "VARCHAR(64) NOT NULL DEFAULT ''", "TEXT NOT NULL DEFAULT ''");
    db_add_column('users', 'totp_backup', 'TEXT NULL', 'TEXT');
    db_add_column('users', 'totp_last', 'INT NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0');
    db_add_column('users', 'reset_hash', "VARCHAR(255) NOT NULL DEFAULT ''", "TEXT NOT NULL DEFAULT ''");
    db_add_column('users', 'reset_expires', 'DATETIME NULL', 'TEXT');

    // Standardwerte für neue Einstellungen (vorhandene bleiben unverändert)
    $admin = q_one("SELECT email FROM {users} WHERE role = 'admin' AND email <> '' ORDER BY id LIMIT 1");
    $defaults = [
        'contact_email' => $admin['email'] ?? '',
        'page_cache' => '1',
        'cache_ttl' => '12',
        'stats_enabled' => '1',
        'media_webp' => '1',
        'smtp_port' => '587',
        'smtp_secure' => 'tls',
    ];
    foreach ($defaults as $name => $val) {
        if (q_val('SELECT COUNT(*) FROM {settings} WHERE name = ?', [$name]) == 0) {
            q('INSERT INTO {settings} (name, val) VALUES (?, ?)', [$name, $val]);
        }
    }
}

/** Version 3: Darstellung der Verwaltung (hell, dunkel oder wie das Gerät) je Benutzer */
function migrate_to_3(): void
{
    db_add_column('users', 'admin_theme', "VARCHAR(10) NOT NULL DEFAULT ''", "TEXT NOT NULL DEFAULT ''");
}

/** Version 4: Liste der Adressen, die Besucher vergeblich aufgerufen haben (Seite nicht gefunden) */
function migrate_to_4(): void
{
    $my = db_driver() === 'mysql';
    db()->exec(sql('CREATE TABLE IF NOT EXISTS {not_found} ('
        . ($my ? 'id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'id INTEGER PRIMARY KEY AUTOINCREMENT') . ','
        . ' path ' . ($my ? 'VARCHAR(191)' : 'TEXT') . ' NOT NULL,'
        . ' hits ' . ($my ? 'INT UNSIGNED' : 'INTEGER') . ' NOT NULL DEFAULT 0,'
        . ' referrer ' . ($my ? 'VARCHAR(191)' : 'TEXT') . " NOT NULL DEFAULT '',"
        . ' first_seen ' . ($my ? 'DATETIME' : 'TEXT') . ' NOT NULL,'
        . ' last_seen ' . ($my ? 'DATETIME' : 'TEXT') . ' NOT NULL,'
        . ' UNIQUE (path)'
        . ($my ? ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ')')));
}

/** Version 5: Wer bearbeitet gerade welche Seite (für den Hinweis „Anna bearbeitet diese Seite gerade“) */
function migrate_to_5(): void
{
    $my = db_driver() === 'mysql';
    $int = $my ? 'INT UNSIGNED' : 'INTEGER';
    db()->exec(sql('CREATE TABLE IF NOT EXISTS {edit_presence} ('
        . ' post_id ' . $int . ' NOT NULL,'
        . ' user_id ' . $int . ' NOT NULL,'
        . ' token ' . ($my ? 'VARCHAR(32)' : 'TEXT') . " NOT NULL DEFAULT '',"
        . ' seen_at ' . ($my ? 'DATETIME' : 'TEXT') . ' NOT NULL,'
        . ' PRIMARY KEY (post_id, user_id, token)'
        . ($my ? ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ')')));
}
