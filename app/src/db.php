<?php
function db(): PDO {
    static $pdo = null;
    if ($pdo !== null) {
        if (PHP_SAPI === 'cli') {
            try {
                $pdo->query('SELECT 1');
            } catch (Throwable $e) {
                $pdo = null;
            }
        }
        if ($pdo !== null) return $pdo;
    }
    $config = require __DIR__ . "/config.php";
    $d = $config["db"];
    $dsn = sprintf("mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4", $d["host"], $d["port"], $d["database"]);
    $pdo = new PDO($dsn, $d["username"], $d["password"], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4",
    ]);
    $pdo->exec("SET time_zone = '+07:00'");
    ensure_schema_extensions($pdo);
    return $pdo;
}

function ensure_schema_extensions(PDO $pdo): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM inventory_documents LIKE 'return_reason'")->fetchAll();
        if (empty($cols)) {
            $pdo->exec("ALTER TABLE inventory_documents
                MODIFY status ENUM('draft','submitted','posted','cancelled') NOT NULL DEFAULT 'draft',
                ADD COLUMN return_reason TEXT NULL AFTER note,
                ADD COLUMN reference_document_id INT NULL AFTER return_reason");
            try {
                $pdo->exec("ALTER TABLE inventory_documents ADD CONSTRAINT fk_inventory_documents_ref FOREIGN KEY (reference_document_id) REFERENCES inventory_documents(id) ON DELETE SET NULL");
            } catch (Throwable $e) {}
        }
    } catch (Throwable $e) {
        // Table may not exist yet during migration setup
    }
}
