<?php
// Septomic 2026-11-27: reject a pending donation (web admin). POST { id, note } - the reason is required; the player sees it.
include "../config/cors.php";
include "../config/database.php";
require_once "../utils/auth.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') septomic_json_exit(405, "POST only");

$db = new Database();
$pdo = $db->connect();
$admin = require_admin($pdo);

$data = json_decode(file_get_contents("php://input"), true);
$id   = isset($data['id']) ? intval($data['id']) : 0;
$note = septomic_clean_text($data['note'] ?? '', 100);

if ($id <= 0) septomic_json_exit(400, "Missing request id");
if ($note === '') septomic_json_exit(400, "Write the reason (the player sees it)");

try {
    $stmt = $pdo->prepare("EXEC dbo.sp_DonationReject @DonationID = :id, @AdminUser = :admin, @AdminNote = :note");
    $stmt->bindValue(":id", $id, PDO::PARAM_INT);
    $stmt->bindValue(":admin", $admin['username'], PDO::PARAM_STR);
    $stmt->bindValue(":note", $note, PDO::PARAM_STR);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    $result = (int)($row['Result'] ?? 0);

    if ($result !== 1) {
        $messages = [
            -1 => "Request not found",
            -2 => "This request is not pending any more (already decided?)",
            -3 => "A reason is required",
        ];
        septomic_json_exit(409, $messages[$result] ?? "Not rejected");
    }

    $log = $pdo->prepare("INSERT INTO dbo.DonationAudit (AdminUser, AdminNum, Source, Action, DonationID, Details, ClientIP)
                          VALUES (:admin, :num, 'web', 'reject', :id, :details, :ip)");
    $log->bindValue(":admin", $admin['username'], PDO::PARAM_STR);
    $log->bindValue(":num", $admin['user_num'], PDO::PARAM_INT);
    $log->bindValue(":id", $id, PDO::PARAM_INT);
    $log->bindValue(":details", substr("reason=$note", 0, 400), PDO::PARAM_STR);
    $log->bindValue(":ip", septomic_client_ip(), PDO::PARAM_STR);
    $log->execute();

    echo json_encode(["success" => true, "message" => "Rejected. The player sees the reason in the game."]);
} catch (PDOException $e) {
    error_log("donation_reject: " . $e->getMessage());
    septomic_json_exit(500, "Server error");
}
