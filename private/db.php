<?php
function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    $server = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4';
    try {
        $conn = new PDO($server . ';dbname=' . DB_NAME, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        // 1049 = unknown database: create it on first run.
        if (strpos($e->getMessage(), '1049') === false) throw $e;
        $root = new PDO($server, DB_USER, DB_PASS, $options);
        $root->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $conn = new PDO($server . ';dbname=' . DB_NAME, DB_USER, DB_PASS, $options);
    }
    install_if_needed($conn);
    return $pdo = $conn;
}

// Runs database.sql once. The 'installed' marker is the last thing it writes.
function install_if_needed(PDO $pdo): void
{
    try {
        if ($pdo->query("SELECT setting_value FROM settings WHERE setting_name = 'installed'")->fetchColumn()) return;
    } catch (PDOException $e) {
        // The tables do not exist yet.
    }
    $sql = file_get_contents(__DIR__ . '/database.sql');
    $sql = preg_replace('/^--.*$/m', '', str_replace("\r", '', $sql));
    foreach (preg_split('/;[ \t]*\n/', $sql) as $statement) {
        if (trim($statement) !== '') $pdo->exec($statement);
    }
}

function run(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
