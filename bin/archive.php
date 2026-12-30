<?php
// Offline owner command. Restore only to a clean installation of the same schema.
if (PHP_SAPI !== "cli") {
    exit();
}
require __DIR__ . "/../app/db.php";
require __DIR__ . "/../app/common.php";
umask(0077);
$mode = $argv[1] ?? "";
$path = $argv[2] ?? "";
$pass = getenv("MEEHA_ARCHIVE_PASSWORD");
check(
    strlen((string) $pass) >= 20 &&
        $path &&
        in_array($mode, ["backup", "restore"]),
    "Supply MEEHA_ARCHIVE_PASSWORD (20+ characters) and backup|restore FILE.",
);
$tables = [
    "admin",
    "staff",
    "parties",
    "items",
    "docs",
    "entries",
    "moves",
    "allocations",
    "history",
    "cash",
    "credits",
    "closings",
    "audit",
];
$files = __DIR__ . "/../private/files";
if ($mode === "backup") {
    $db->beginTransaction();
    $payload = [];
    foreach ($tables as $t) {
        $payload[$t] = rows("SELECT * FROM $t ORDER BY id");
    }
    $db->commit();
    foreach (glob($files . "/*.png") as $f) {
        $payload["files"][basename($f)] = base64_encode(file_get_contents($f));
    }
    $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
} else {
    $bytes = file_get_contents($path);
    $salt = substr($bytes, 0, 16);
    $nonce = substr($bytes, 16, 24);
}
$key = sodium_crypto_pwhash(
    32,
    $pass,
    $salt,
    SODIUM_CRYPTO_PWHASH_OPSLIMIT_MODERATE,
    SODIUM_CRYPTO_PWHASH_MEMLIMIT_MODERATE,
);
if ($mode === "backup") {
    $out =
        $salt .
        $nonce .
        sodium_crypto_secretbox(
            json_encode($payload, JSON_THROW_ON_ERROR),
            $nonce,
            $key,
        );
    $handle = fopen($path, "xb");
    check(
        $handle && fwrite($handle, $out) === strlen($out),
        "Choose a new writable archive path.",
    );
    fclose($handle);
} else {
    $plain = sodium_crypto_secretbox_open(substr($bytes, 40), $nonce, $key);
    check($plain !== false, "Invalid archive or password.");
    $payload = json_decode($plain, true, 512, JSON_THROW_ON_ERROR);
    $db->beginTransaction();
    foreach ($tables as $t) {
        check(
            !one("SELECT * FROM $t LIMIT 1"),
            "Restore requires an empty schema.",
        );
        $columns = array_column(rows("SHOW COLUMNS FROM $t"), "Field");
        foreach ($payload[$t] as $row) {
            check(array_keys($row) === $columns, "Schema mismatch.");
            add($t, $row);
        }
    }
    if (!is_dir($files)) {
        mkdir($files, 0700, true);
    }
    foreach ($payload["files"] ?? [] as $name => $encoded) {
        check(
            preg_match('/^[a-f0-9]{40}\.png$/D', $name) &&
                !file_exists("$files/$name"),
        );
        check(
            file_put_contents("$files/$name", base64_decode($encoded, true)) >
                0,
        );
    }
    $db->commit();
}
echo "Archive operation complete.\n";
