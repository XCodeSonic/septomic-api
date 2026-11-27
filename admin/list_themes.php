<?php
include "../config/cors.php";
include "../config/database.php";
require_once "../utils/auth.php";

$db = new Database();
$pdo = $db->connect();
$admin = require_admin($pdo); // Septomic 2026-11-27: GM login required

try {
    $stmt = $pdo->query("SELECT ThemeID, ThemeName, FileName, Orientation, IsDefault, DateUploaded
                          FROM dbo.EPCardThemes ORDER BY DateUploaded DESC");
    $themes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($themes as &$t) {
        $t['FileUrl'] = "/septomic-api/uploads/ep_themes/" . $t['FileName'];
        $t['IsDefault'] = (bool)$t['IsDefault'];
    }

    echo json_encode(["success" => true, "themes" => $themes]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => $e->getMessage()]);
}