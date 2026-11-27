<?php
include "../config/cors.php";
include "../config/database.php";
require_once "../utils/auth.php";

$db = new Database();
$pdo = $db->connect();
$admin = require_admin($pdo); // Septomic 2026-11-27: GM login required

$data = json_decode(file_get_contents("php://input"), true);

$epValue = (int)($data['ep'] ?? 0);   // EP to generate
$adminId = $admin['user_num'];        // the logged-in GM (not trusted from the request)
if ($epValue <= 0 || $epValue > 100000000) {
    http_response_code(400);
    die(json_encode(["message" => "ep must be 1 to 100,000,000"]));
}

try {
    /* ================================
       1. CALL STORED PROCEDURE
    ================================= */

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

    if ($cardRowId <= 0) {
        http_response_code(400);
        die(json_encode(["message" => "Failed to generate card"]));
    }

    // Resolve theme: use requested themeId, else fall back to default theme
    $themeId = isset($data['themeId']) ? (int)$data['themeId'] : null;
    $theme = null;
    if ($themeId) {
        $tStmt = $pdo->prepare("SELECT * FROM dbo.EPCardThemes WHERE ThemeID = :id");
        $tStmt->bindValue(":id", $themeId, PDO::PARAM_INT);
        $tStmt->execute();
        $theme = $tStmt->fetch(PDO::FETCH_ASSOC);
    }
    if (!$theme) {
        $tStmt = $pdo->query("SELECT TOP 1 * FROM dbo.EPCardThemes ORDER BY IsDefault DESC, DateUploaded ASC");
        $theme = $tStmt->fetch(PDO::FETCH_ASSOC);
    }
    if ($theme) {
        $ins = $pdo->prepare("INSERT INTO dbo.TopUpCardTheme (TopUpID, ThemeID) VALUES (:tid, :thid)");
        $ins->bindValue(":tid", $cardRowId, PDO::PARAM_INT);
        $ins->bindValue(":thid", $theme['ThemeID'], PDO::PARAM_INT);
        $ins->execute();
    }

    /* ================================
       2. FETCH GENERATED CARD DETAILS
    ================================= */

    $sqlFetch = "
        SELECT 
            CardId,
            CardCode,
            CardValue,
            CardStatus,
            UserTopUp,
            CASE 
                WHEN CardStatus = 0 THEN 'Unclaimed'
                ELSE 'Claimed'
            END AS StatusText
        FROM RanUser.dbo.TopUp
        WHERE ID = :id
    ";

    $stmtFetch = $pdo->prepare($sqlFetch);
    $stmtFetch->bindValue(":id", $cardRowId, PDO::PARAM_INT);
    $stmtFetch->execute();
    $card = $stmtFetch->fetch(PDO::FETCH_ASSOC);

    if (!$card) {
        http_response_code(400);
        die(json_encode(["message" => "Card not found after generation"]));
    }

    /* ================================
       3. RETURN TO ADMIN UI
    ================================= */

    echo json_encode([
        "message"     => "Card generated successfully",
        "CardId"      => $card['CardId'],
        "CardPin"     => $card['CardCode'],
        "EPValue"     => $card['CardValue'],
        "CardStatus"  => (int)$card['CardStatus'],
        "StatusText"  => $card['StatusText'],
        "UserTopUp"   => $card['UserTopUp'] ?? null,
        "ThemeFile"   => $theme ? "/septomic-api/uploads/ep_themes/" . $theme['FileName'] : null,
        "Orientation" => $theme ? $theme['Orientation'] : 'landscape'
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}
