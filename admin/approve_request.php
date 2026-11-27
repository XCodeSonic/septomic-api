<?php
// Septomic 2026-11-27: not used and never worked (no $conn / verifyToken); disabled.
include "../config/cors.php";
http_response_code(410);
echo json_encode(["success" => false, "message" => "This endpoint is disabled"]);
exit();
?>
<?php
include "../config/database.php";

$data = json_decode(file_get_contents("php://input"), true);
$requestId = $data['requestId'];
$epValue   = $data['epValue'];
$adminId   = $data['adminId'];

/* ================================
   CALL STORED PROCEDURE
================================ */

$sql = "
DECLARE @nReturn INT;

EXEC [RanUser].[dbo].[sp_GenerateTopUpCard]
    @nEpValue = ?,
    @nCpValue = 0,
    @nPrice   = 0,
    @nUserID  = ?,
    @nReturn  = @nReturn OUTPUT;

SELECT @nReturn AS CardRowID;
";

$stmt = sqlsrv_query($conn, $sql, [$epValue, $adminId]);
if (!$stmt) {
    http_response_code(500);
    die(json_encode(sqlsrv_errors()));
}

$row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
$cardRowId = $row['CardRowID'];

if ($cardRowId <= 0) {
    http_response_code(400);
    die(json_encode(["message" => "Failed to generate card"]));
}

/* ================================
   FETCH GENERATED CARD
================================ */

$sqlCard = "
SELECT CardId, CardCode, CardValue
FROM RanUser.dbo.TopUp
WHERE ID = ?
";

$stmtCard = sqlsrv_query($conn, $sqlCard, [$cardRowId]);
$card = sqlsrv_fetch_array($stmtCard, SQLSRV_FETCH_ASSOC);

/* ================================
   UPDATE TOPUP REQUEST
================================ */

sqlsrv_query($conn,
    "UPDATE TopupRequests
     SET Status='Approved', RanTopUpID=?
     WHERE RequestID=?",
    [$cardRowId, $requestId]
);

/* ================================
   RETURN DATA
================================ */

echo json_encode([
    "card_id"  => $card['CardId'],
    "card_pin" => $card['CardCode'],
    "ep_value" => $card['CardValue']
]);
