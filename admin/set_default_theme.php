<?php
include "../config/cors.php";
include "../config/database.php";

$db = new Database();
$pdo = $db->connect();

$data = json_decode(file_get_contents("php://input"), true);
$themeId = $data['themeId'] ?? null;

if (!$themeId) {
    http_response_code(400);
    die(json_encode(["message" => "themeId is required"]));
}

try {
    $pdo->beginTransaction();
    $pdo->exec("UPDATE dbo.EPCardThemes SET IsDefault = 0");
    $stmt = $pdo->prepare("UPDATE dbo.EPCardThemes SET IsDefault = 1 WHERE ThemeID = :id");
    $stmt->bindValue(":id", $themeId, PDO::PARAM_INT);
    $stmt->execute();
    $pdo->commit();

    echo json_encode(["success" => true]);
} catch (PDOException $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => $e->getMessage()]);
}