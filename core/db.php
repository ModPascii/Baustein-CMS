<?php
/**
 * Baustein CMS – Datenbank (SQLite oder MySQL/MariaDB über PDO)
 *
 * In SQL-Abfragen werden Tabellennamen in geschweiften Klammern geschrieben, z. B. {posts}.
 * Sie werden automatisch durch den Namen mit Präfix ersetzt (z. B. bs_posts).
 */
defined('CMS') or exit;

function db_connect(array $c): PDO
{
    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];
    if (($c['driver'] ?? 'sqlite') === 'mysql') {
        $host = $c['host'] ?: 'localhost';
        $port = '';
        if (preg_match('/^(.+):(\d+)$/', $host, $m)) {
            $host = $m[1];
            $port = ';port=' . $m[2];
        }
        $dsn = 'mysql:host=' . $host . $port . ';dbname=' . $c['name'] . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $c['user'], $c['pass'], $opts);
        $pdo->exec("SET NAMES utf8mb4");
        // Manche Hoster schalten strenge SQL-Modi ein. Dann führt z. B. eine zu lange Eingabe zu einem
        // Fehler statt zu einer gekürzten Speicherung. Wie WordPress diese Modi für die Verbindung abschalten.
        try {
            $modes = explode(',', (string) $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn());
            $drop = ['STRICT_TRANS_TABLES', 'STRICT_ALL_TABLES', 'ONLY_FULL_GROUP_BY', 'TRADITIONAL', 'NO_ZERO_DATE', 'NO_ZERO_IN_DATE', 'ANSI'];
            $keep = array_diff(array_filter(array_map('trim', $modes)), $drop);
            $pdo->exec('SET SESSION sql_mode = ' . $pdo->quote(implode(',', $keep)));
        } catch (Throwable $e) {
            // Nicht schlimm – dann bleibt die Einstellung des Hosters
        }
    } else {
        $pdo = new PDO('sqlite:' . $c['path'], null, null, $opts);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
    return $pdo;
}

function db(?PDO $use = null): PDO
{
    static $pdo = null;
    if ($use !== null) {
        $pdo = $use;
    }
    if ($pdo === null) {
        if (empty($GLOBALS['DB_CFG'])) {
            throw new RuntimeException('Keine Datenbank konfiguriert.');
        }
        $pdo = db_connect($GLOBALS['DB_CFG']);
    }
    return $pdo;
}

function db_driver(): string
{
    return $GLOBALS['DB_CFG']['driver'] ?? 'sqlite';
}

function sql(string $s): string
{
    $prefix = $GLOBALS['DB_CFG']['prefix'] ?? 'bs_';
    return preg_replace('/\{([a-z_]+)\}/', $prefix . '$1', $s);
}

function q(string $s, array $params = []): PDOStatement
{
    $st = db()->prepare(sql($s));
    $st->execute($params);
    return $st;
}

function q_all(string $s, array $params = []): array
{
    return q($s, $params)->fetchAll();
}

function q_one(string $s, array $params = []): ?array
{
    $r = q($s, $params)->fetch();
    return $r === false ? null : $r;
}

function q_val(string $s, array $params = [])
{
    $r = q($s, $params)->fetchColumn();
    return $r === false ? null : $r;
}

function db_insert(string $table, array $data): int
{
    $cols = array_keys($data);
    $s = 'INSERT INTO {' . $table . '} (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')';
    q($s, array_values($data));
    return (int) db()->lastInsertId();
}

function db_update(string $table, array $data, string $where, array $params = []): int
{
    $set = [];
    foreach (array_keys($data) as $col) {
        $set[] = $col . ' = ?';
    }
    $s = 'UPDATE {' . $table . '} SET ' . implode(', ', $set) . ' WHERE ' . $where;
    return q($s, array_merge(array_values($data), $params))->rowCount();
}

/** Tabellen-Definitionen für die Installation */
function schema_statements(string $driver): array
{
    if ($driver === 'mysql') {
        $engine = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        return [
            "CREATE TABLE {users} (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(60) NOT NULL,
                email VARCHAR(190) NOT NULL DEFAULT '',
                display_name VARCHAR(190) NOT NULL DEFAULT '',
                password VARCHAR(255) NOT NULL,
                role VARCHAR(20) NOT NULL DEFAULT 'editor',
                created_at DATETIME NOT NULL,
                UNIQUE KEY uq_username (username)
            )$engine",
            "CREATE TABLE {posts} (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                type VARCHAR(20) NOT NULL DEFAULT 'page',
                title VARCHAR(255) NOT NULL DEFAULT '',
                slug VARCHAR(191) NOT NULL,
                content LONGTEXT NOT NULL,
                excerpt TEXT NOT NULL,
                meta_description VARCHAR(500) NOT NULL DEFAULT '',
                featured_image VARCHAR(500) NOT NULL DEFAULT '',
                template VARCHAR(40) NOT NULL DEFAULT 'default',
                status VARCHAR(20) NOT NULL DEFAULT 'draft',
                author_id INT UNSIGNED NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                published_at DATETIME NULL,
                UNIQUE KEY uq_type_slug (type, slug),
                KEY idx_type_status (type, status, published_at)
            )$engine",
            "CREATE TABLE {media} (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                path VARCHAR(500) NOT NULL,
                original_name VARCHAR(255) NOT NULL DEFAULT '',
                mime VARCHAR(100) NOT NULL DEFAULT '',
                size INT UNSIGNED NOT NULL DEFAULT 0,
                width INT UNSIGNED NOT NULL DEFAULT 0,
                height INT UNSIGNED NOT NULL DEFAULT 0,
                alt VARCHAR(500) NOT NULL DEFAULT '',
                uploaded_by INT UNSIGNED NULL,
                created_at DATETIME NOT NULL
            )$engine",
            "CREATE TABLE {settings} (
                name VARCHAR(120) NOT NULL PRIMARY KEY,
                val LONGTEXT NULL
            )$engine",
            "CREATE TABLE {menu_items} (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                menu VARCHAR(40) NOT NULL DEFAULT 'main',
                label VARCHAR(255) NOT NULL DEFAULT '',
                url VARCHAR(500) NOT NULL DEFAULT '',
                post_id INT UNSIGNED NULL,
                new_tab TINYINT(1) NOT NULL DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 0,
                KEY idx_menu (menu, sort_order)
            )$engine",
            "CREATE TABLE {login_attempts} (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                ip VARCHAR(64) NOT NULL,
                created_at DATETIME NOT NULL,
                KEY idx_ip (ip, created_at)
            )$engine",
        ];
    }
    return [
        "CREATE TABLE {users} (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            email TEXT NOT NULL DEFAULT '',
            display_name TEXT NOT NULL DEFAULT '',
            password TEXT NOT NULL,
            role TEXT NOT NULL DEFAULT 'editor',
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE {posts} (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            type TEXT NOT NULL DEFAULT 'page',
            title TEXT NOT NULL DEFAULT '',
            slug TEXT NOT NULL,
            content TEXT NOT NULL DEFAULT '[]',
            excerpt TEXT NOT NULL DEFAULT '',
            meta_description TEXT NOT NULL DEFAULT '',
            featured_image TEXT NOT NULL DEFAULT '',
            template TEXT NOT NULL DEFAULT 'default',
            status TEXT NOT NULL DEFAULT 'draft',
            author_id INTEGER,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            published_at TEXT,
            UNIQUE (type, slug)
        )",
        "CREATE INDEX {posts}_type_status ON {posts} (type, status, published_at)",
        "CREATE TABLE {media} (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            path TEXT NOT NULL,
            original_name TEXT NOT NULL DEFAULT '',
            mime TEXT NOT NULL DEFAULT '',
            size INTEGER NOT NULL DEFAULT 0,
            width INTEGER NOT NULL DEFAULT 0,
            height INTEGER NOT NULL DEFAULT 0,
            alt TEXT NOT NULL DEFAULT '',
            uploaded_by INTEGER,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE {settings} (
            name TEXT PRIMARY KEY,
            val TEXT
        )",
        "CREATE TABLE {menu_items} (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            menu TEXT NOT NULL DEFAULT 'main',
            label TEXT NOT NULL DEFAULT '',
            url TEXT NOT NULL DEFAULT '',
            post_id INTEGER,
            new_tab INTEGER NOT NULL DEFAULT 0,
            sort_order INTEGER NOT NULL DEFAULT 0
        )",
        "CREATE TABLE {login_attempts} (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ip TEXT NOT NULL,
            created_at TEXT NOT NULL
        )",
        "CREATE INDEX {login_attempts}_ip ON {login_attempts} (ip, created_at)",
    ];
}
