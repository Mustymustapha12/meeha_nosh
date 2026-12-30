<?php
$config = parse_ini_file(__DIR__ . "/../.env", false, INI_SCANNER_RAW);
$db = new PDO($config["DSN"], $config["DB_USER"], $config["DB_PASSWORD"], [
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
function query($sql, ...$args)
{
    global $db;
    $q = $db->prepare($sql);
    $q->execute($args);
    return $q;
}
function rows($sql, ...$args)
{
    return query($sql, ...$args)->fetchAll();
}
function one($sql, ...$args)
{
    return query($sql, ...$args)->fetch() ?: [];
}
function add($table, $data)
{
    global $db;
    query(
        "INSERT INTO $table (" .
            implode(",", array_keys($data)) .
            ") VALUES (" .
            implode(",", array_fill(0, count($data), "?")) .
            ")",
        ...array_values($data),
    );
    return (int) $db->lastInsertId();
}
