<?php
// Build the fresh-install schema without reading any configured database.
if (PHP_SAPI !== "cli") {
    exit();
}
echo "-- Meeha Nosh · schema 005 · import once into a new empty utf8mb4 database.\n";
echo "SET NAMES utf8mb4;\nSET SESSION default_storage_engine = InnoDB;\n";
foreach (glob(__DIR__ . "/../migrations/*.sql") as $file) {
    $sql = file_get_contents($file);
    if (basename($file) === "003.sql") {
        // The allocation backfill only applies to upgrades with existing movements.
        $sql = explode(
            "-- Reconstruct earlier unassigned physical issues",
            $sql,
            2,
        )[0];
    }
    if (
        preg_match(
            "/^\\s*(INSERT|REPLACE|UPDATE|DELETE|TRUNCATE|DROP)\\s/im",
            $sql,
        )
    ) {
        throw new RuntimeException(
            "Review non-schema statements in " . basename($file),
        );
    }
    echo "\n-- " . basename($file) . "\n" . trim($sql) . "\n";
}
