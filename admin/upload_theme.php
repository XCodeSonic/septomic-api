<?php
include "../config/cors.php";
include "../config/database.php";
require_once "../utils/auth.php";

$db = new Database();
$pdo = $db->connect();
$admin = require_admin($pdo); // Septomic 2026-11-27: GM login required

if (!isset($_FILES['file'])) {
    http_response_code(400);
    die(json_encode(["message" => "No file uploaded"]));
}

$themeName   = $_POST['name'] ?? 'Untitled Theme';
$orientation = ($_POST['orientation'] ?? 'landscape') === 'portrait' ? 'portrait' : 'landscape';
$adminId     = $admin['user_num']; // the logged-in GM

$file = $_FILES['file'];
$allowed = ['png'];
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

if ($file['error'] !== UPLOAD_ERR_OK || !in_array($ext, $allowed)) {
    http_response_code(400);
    die(json_encode(["message" => "Only PNG files are allowed"]));
}

$uploadDir = __DIR__ . "/../uploads/ep_themes/";
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

$storedName = "theme_" . uniqid() . ".png";
if (!move_uploaded_file($file['tmp_name'], $uploadDir . $storedName)) {
    http_response_code(500);
    die(json_encode(["message" => "Failed to save file"]));
}

try {
    $sql = "INSERT INTO dbo.EPCardThemes (ThemeName, FileName, Orientation, UploadedBy)
            OUTPUT INSERTED.ThemeID
            VALUES (:name, :file, :orientation, :adminId)";
    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(":name", $themeName);
    $stmt->bindValue(":file", $storedName);
    $stmt->bindValue(":orientation", $orientation);
    $stmt->bindValue(":adminId", $adminId, PDO::PARAM_INT);
    $stmt->execute();
    $newId = $stmt->fetch(PDO::FETCH_ASSOC)['ThemeID'];

    echo json_encode([
        "success" => true,
        "ThemeID" => $newId,
        "ThemeName" => $themeName,
        "FileName" => $storedName,
        "Orientation" => $orientation
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => $e->getMessage()]);
}