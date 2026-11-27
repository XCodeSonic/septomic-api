<?php
include "../config/cors.php";
include "../config/database.php";
require_once "../utils/auth.php";

$db = new Database();
$pdo = $db->connect();
$admin = require_admin($pdo); // Septomic 2026-11-27: GM login required

$data = json_decode(file_get_contents("php://input"), true);
$themeId = $data['themeId'] ?? null;

if (!$themeId) {
    http_response_code(400);
    die(json_encode(["message" => "themeId is required"]));
}

try {
    $stmt = $pdo->prepare("SELECT FileName FROM dbo.EPCardThemes WHERE ThemeID = :id");
    $stmt->bindValue(":id", $themeId, PDO::PARAM_INT);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    $del = $pdo->prepare("DELETE FROM dbo.EPCardThemes WHERE ThemeID = :id");
    $del->bindValue(":id", $themeId, PDO::PARAM_INT);
    $del->execute();

    if ($row) {
        $path = __DIR__ . "/../uploads/ep_themes/" . $row['FileName'];
        if (file_exists($path)) unlink($path);
    }

    echo json_encode(["success" => true]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => $e->getMessage()]);
}