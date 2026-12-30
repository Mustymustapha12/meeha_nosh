<?php
const BUSINESS_TABLES = [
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
];
const ARCHIVE_DIR = __DIR__ . "/../private";
function sealArchive($data, $pass, $salt = null)
{
    $salt ??= random_bytes(16);
    $key = sodium_crypto_pwhash(
        32,
        $pass,
        $salt,
        SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE,
        SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE,
    );
    $nonce = random_bytes(24);
    return $salt .
        $nonce .
        sodium_crypto_secretbox(
            json_encode($data, JSON_THROW_ON_ERROR),
            $nonce,
            $key,
        );
}
function openArchive($bytes, $pass)
{
    check(strlen($bytes) > 56, "Invalid backup.");
    $key = sodium_crypto_pwhash(
        32,
        $pass,
        substr($bytes, 0, 16),
        SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE,
        SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE,
    );
    $json = sodium_crypto_secretbox_open(
        substr($bytes, 40),
        substr($bytes, 16, 24),
        $key,
    );
    check($json !== false, "Incorrect passphrase or damaged backup.");
    return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
}
function businessSnapshot()
{
    global $settings;
    $data = [
        "version" => 5,
        "created" => date(DATE_ATOM),
        "settings" => $settings,
        "files" => [],
    ];
    foreach (BUSINESS_TABLES as $t) {
        $data[$t] = rows("SELECT * FROM $t ORDER BY id");
    }
    $names = array_unique(
        array_filter(
            array_merge(
                [$settings["logo"] ?? null],
                array_column($data["items"], "photo"),
                array_column($data["docs"], "attachment"),
            ),
        ),
    );
    foreach ($names as $file) {
        check(
            preg_match('/^[a-f0-9]{40}\.png$/D', $file) &&
                is_file(ARCHIVE_DIR . "/files/" . $file),
            "A referenced image is missing. Repair it before making a backup.",
        );
        $data["files"][$file] = base64_encode(
            file_get_contents(ARCHIVE_DIR . "/files/" . $file),
        );
    }
    return $data;
}
function privateWrite($path, $bytes)
{
    $old = umask(0077);
    try {
        $handle = fopen($path, "xb");
        check(
            $handle && fwrite($handle, $bytes) === strlen($bytes),
            "Unable to write the encrypted safety copy.",
        );
        fclose($handle);
    } finally {
        umask($old);
    }
}
function recoverBusiness($action)
{
    global $person;
    check(
        owner() && password_verify(required("current"), $person["secret"]),
        "Check the owner password.",
    );
    $pass = required("passphrase");
    check(
        strlen($pass) >= 20,
        "Choose a backup passphrase of at least 20 characters.",
    );
    $dir = ARCHIVE_DIR . "/recovery";
    if (!is_dir($dir)) {
        check(mkdir($dir, 0700, true));
    }
    $keyfile = $dir . "/installation.key";
    if (!file_exists($keyfile) && $action === "Backup") {
        privateWrite($keyfile, random_bytes(32));
    }
    check(
        is_file($keyfile) && filesize($keyfile) === 32,
        "This installation needs its original recovery key.",
    );
    $key = file_get_contents($keyfile);
    $make = function () use ($key, $pass) {
        $bytes = sealArchive(businessSnapshot(), $pass);
        return sodium_crypto_auth($bytes, $key) . $bytes;
    };
    if ($action === "Backup") {
        check(hash_equals($pass, field("repeat")), "Passphrases must match.");
        return ["Recovery", "Encrypted business export", $make()];
    }
    check(required("confirm") === "RESTORE", "Type RESTORE to confirm.");
    $upload = $_FILES["archive"] ?? [];
    if (field("safety")) {
        $name = field("safety");
        check(
            preg_match('/^before-[0-9-]+-[a-f0-9]{12}\.enc$/D', $name) &&
                is_file("$dir/$name"),
            "Choose a valid safety copy.",
        );
        $bytes = file_get_contents("$dir/$name");
    } else {
        check(
            isset($upload["error"]) &&
                !$upload["error"] &&
                is_uploaded_file($upload["tmp_name"]),
            "Select a valid .enc file within your server upload limit.",
        );
        $bytes = file_get_contents($upload["tmp_name"]);
    }
    check(
        strlen($bytes) > 88 &&
            sodium_crypto_auth_verify(
                substr($bytes, 0, 32),
                substr($bytes, 32),
                $key,
            ),
        "This file is damaged or belongs to another installation.",
    );
    $data = openArchive(substr($bytes, 32), $pass);
    check($data["version"] === 5, "Backup version does not match.");
    $safety =
        "before-" . date("Ymd-His") . "-" . bin2hex(random_bytes(6)) . ".enc";
    $files = ARCHIVE_DIR . "/files";
    if (!is_dir($files)) {
        check(mkdir($files, 0700, true));
    }
    foreach ($data["files"] as $file => $encoded) {
        check(preg_match('/^[a-f0-9]{40}\.png$/D', $file));
        $image = base64_decode($encoded, true);
        if (file_exists("$files/$file")) {
            check(
                hash_equals(file_get_contents("$files/$file"), $image),
                "Attachment conflict.",
            );
        } else {
            privateWrite("$files/$file", $image);
        }
    }
    // Only missing files have been recovered. Snapshot the intact current records
    // before replacing any rows. An existing image is never overwritten.
    privateWrite("$dir/$safety", $make());
    foreach (array_reverse(BUSINESS_TABLES) as $table) {
        if ($table === "cash") {
            query("UPDATE cash SET reversal=NULL");
        }
        if ($table === "docs") {
            query("UPDATE docs SET plan_id=NULL");
        }
        query("DELETE FROM $table");
    }
    foreach (BUSINESS_TABLES as $table) {
        $columns = array_column(rows("SHOW COLUMNS FROM $table"), "Field");
        foreach ($data[$table] as $row) {
            check(array_keys($row) === $columns, "Incompatible schema.");
            add($table, $row);
        }
    }
    query(
        "UPDATE admin SET settings=?,epoch=epoch+1 WHERE id=1",
        json_encode($data["settings"], JSON_THROW_ON_ERROR),
    );
    return ["Recovery", "Restored " . $data["created"] . " · " . $safety, null];
}
function recoveryScreen()
{
    echo "<p>Back up business records, settings and images. Owner credentials, team access and audit history stay on this installation.</p>";
    echo '<section class="panel editor"><h3>Download encrypted backup</h3><p>Keep the passphrase separate from the file. Save private/recovery/installation.key securely off this server for disaster recovery.</p>';
    formStart("Backup");
    input("current", "Owner password", "password");
    input("passphrase", "Backup passphrase · 20+ characters", "password");
    input("repeat", "Repeat passphrase", "password");
    save("Download backup");
    echo "</section>";
    echo '<section class="panel editor"><h3>Restore business records</h3><p>Restoring replaces current records and signs everyone out. A safety copy is saved first using the same passphrase. Only backups made in Settings on this installation are accepted.</p>';
    formStart("Restore");
    $choices = ["" => "Upload a backup"];
    foreach (
        array_reverse(glob(ARCHIVE_DIR . "/recovery/before-*.enc"))
        as $file
    ) {
        $choices[basename($file)] = basename($file);
    }
    picker("safety", "Restore from", $choices);
    echo "<label>Backup file · server limit " .
        h(ini_get("upload_max_filesize")) .
        '<input class=form-control type=file name=archive accept=".enc"></label>';
    input("current", "Owner password", "password");
    input("passphrase", "Backup passphrase", "password");
    input("confirm", "Type RESTORE to replace current data");
    save("Restore and sign out");
    echo "</section>";
}
