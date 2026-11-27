<?php
include "../config/cors.php";
include "../config/database.php";
require_once "../utils/auth.php";

$db = new Database();
$pdo = $db->connect();
$admin = require_admin($pdo); // Septomic 2026-11-27: GM login required

$data = json_decode(file_get_contents("php://input"), true);

$epValue  = (int)($data['ep'] ?? 0);
$adminId  = $admin['user_num']; // the logged-in GM (not trusted from the request)
$themeId  = isset($data['themeId']) ? (int)$data['themeId'] : null;
$quantity = max(1, min(500, (int)($data['quantity'] ?? 1))); // hard cap 500/run

if ($epValue <= 0 || $epValue > 100000000) {
    http_response_code(400);
    die(json_encode(["message" => "ep must be 1 to 100,000,000"]));
}

// Resolve theme (falls back to default, or first theme, if none passed)
$theme = null;
try {
    if ($themeId) {
        $stmt = $pdo->prepare("SELECT * FROM dbo.EPCardThemes WHERE ThemeID = :id");
        $stmt->bindValue(":id", $themeId, PDO::PARAM_INT);
        $stmt->execute();
        $theme = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    if (!$theme) {
        $stmt = $pdo->query("SELECT TOP 1 * FROM dbo.EPCardThemes ORDER BY IsDefault DESC, DateUploaded ASC");
        $theme = $stmt->fetch(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    $theme = null;
}

$cards = [];

try {
    for ($i = 0; $i < $quantity; $i++) {
        $sql = "DECLARE @nReturn INT;
                EXEC [RanUser].[dbo].[sp_GenerateTopUpCard]
                    @nEpValue = :ep,
                    @nCpValue = 0,
                    @nPrice   = 0,
                    @nUserID  = :adminId,
                    @nReturn  = @nReturn OUTPUT;
                SELECT @nReturn AS CardRowID;";
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(":ep", $epValue, PDO::PARAM_INT);
        $stmt->bindValue(":adminId", $adminId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $cardRowId = $row['CardRowID'] ?? 0;

        if ($cardRowId <= 0) continue; // skip failed row, keep going

        $stmtFetch = $pdo->prepare("
            SELECT CardId, CardCode, CardValue, CardStatus, UserTopUp,
                   CASE WHEN CardStatus = 0 THEN 'Unclaimed' ELSE 'Claimed' END AS StatusText
            FROM RanUser.dbo.TopUp WHERE ID = :id
        ");
        $stmtFetch->bindValue(":id", $cardRowId, PDO::PARAM_INT);
        $stmtFetch->execute();
        $card = $stmtFetch->fetch(PDO::FETCH_ASSOC);
        if (!$card) continue;

        if ($theme) {
            $ins = $pdo->prepare("INSERT INTO dbo.TopUpCardTheme (TopUpID, ThemeID) VALUES (:tid, :thid)");
            $ins->bindValue(":tid", $cardRowId, PDO::PARAM_INT);
            $ins->bindValue(":thid", $theme['ThemeID'], PDO::PARAM_INT);
            $ins->execute();
        }

        $cards[] = [
            "CardId"      => $card['CardId'],
            "CardPin"     => $card['CardCode'],
            "EPValue"     => $card['CardValue'],
            "CardStatus"  => (int)$card['CardStatus'],
            "StatusText"  => $card['StatusText'],
            "ThemeFile"   => $theme ? "/septomic-api/uploads/ep_themes/" . $theme['FileName'] : null,
            "Orientation" => $theme ? $theme['Orientation'] : 'landscape',
        ];
    }

    echo json_encode([
        "success"   => true,
        "requested" => $quantity,
        "generated" => count($cards),
        "cards"     => $cards
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => $e->getMessage()]);
}