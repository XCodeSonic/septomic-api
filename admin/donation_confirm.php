<?php
// Septomic 2026-11-27: confirm a pending donation (web admin). POST { id, ep, note, checkedInMaya: true }
// Makes the top-up card (sp_DonationConfirm -> sp_GenerateTopUpCard); the player redeems it in the game.
include "../config/cors.php";
include "../config/database.php";
require_once "../utils/auth.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') septomic_json_exit(405, "POST only");

$db = new Database();
$pdo = $db->connect();
$admin = require_admin($pdo);

$data = json_decode(file_get_contents("php://input"), true);
$id   = isset($data['id']) ? intval($data['id']) : 0;
$ep   = isset($data['ep']) ? intval($data['ep']) : 0;
$note = septomic_clean_text($data['note'] ?? '', 100);

if ($id <= 0) septomic_json_exit(400, "Missing request id");
if ($ep <= 0 || $ep > 100000000) septomic_json_exit(400, "E-Points must be 1 to 100,000,000");
if (($data['checkedInMaya'] ?? false) !== true) septomic_json_exit(400, "Check the transfer in your Maya app first");

try {
    $stmt = $pdo->prepare("EXEC dbo.sp_DonationConfirm @DonationID = :id, @EPoints = :ep, @AdminUser = :admin, @AdminNote = :note");
    $stmt->bindValue(":id", $id, PDO::PARAM_INT);
    $stmt->bindValue(":ep", $ep, PDO::PARAM_INT);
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
            -3 => "Invalid E-Points",
            -4 => "The top-up code could not be made. Try again.",
        ];
        septomic_json_exit(409, $messages[$result] ?? "Not confirmed");
    }

    $log = $pdo->prepare("INSERT INTO dbo.DonationAudit (AdminUser, AdminNum, Source, Action, DonationID, Details, ClientIP)
                          VALUES (:admin, :num, 'web', 'confirm', :id, :details, :ip)");
    $log->bindValue(":admin", $admin['username'], PDO::PARAM_STR);
    $log->bindValue(":num", $admin['user_num'], PDO::PARAM_INT);
    $log->bindValue(":id", $id, PDO::PARAM_INT);
    $log->bindValue(":details", substr("ep=$ep" . ($note !== '' ? " note=$note" : ''), 0, 400), PDO::PARAM_STR);
    $log->bindValue(":ip", septomic_client_ip(), PDO::PARAM_STR);
    $log->execute();

    echo json_encode(["success" => true, "message" => "Confirmed: $ep E-Points. The player can redeem it in the game now."]);
} catch (PDOException $e) {
    error_log("donation_confirm: " . $e->getMessage());
    septomic_json_exit(500, "Server error");
}
