<?php
include "../config/cors.php";
include "../config/database.php";
require_once "../utils/auth.php";

$db = new Database();
$pdo = $db->connect();
$admin = require_admin($pdo); // Septomic 2026-11-27: GM login required

$status = isset($_GET['status']) ? intval($_GET['status']) : null;

try {
    $sql = "
        SELECT
            CardId,
            CardCode AS CardPin,
            CardValue AS EPValue,
            CardStatus,
            UserTopUp,
            CASE 
                WHEN CardStatus = 0 THEN 'Unclaimed'
                ELSE 'Claimed'
            END AS StatusText
        FROM RanUser.dbo.TopUp
    ";

    if ($status !== null) {
        $sql .= " WHERE CardStatus = :status";
    }

    $sql .= " ORDER BY ID DESC";

    $stmt = $pdo->prepare($sql);

    if ($status !== null) {
        $stmt->bindValue(":status", $status, PDO::PARAM_INT);
    }

    $stmt->execute();

    echo json_encode([
        "success" => true,
        "cards" => $stmt->fetchAll(PDO::FETCH_ASSOC)
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}
