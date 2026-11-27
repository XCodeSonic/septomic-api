<?php
// Septomic 2026-11-27: not used and never worked (no $conn / verifyToken); disabled.
include "../config/cors.php";
http_response_code(410);
echo json_encode(["success" => false, "message" => "This endpoint is disabled"]);
exit();
?>
<?php
include "../config/database.php";
include "../utils/token.php";

$user = verifyToken(getallheaders()['Authorization']);

$sql = "SELECT * FROM TopupRequests WHERE UserID = ?";
$stmt = sqlsrv_query($conn, $sql, [$user['id']]);

$rows = [];
while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
    $rows[] = $row;
}
echo json_encode($rows);
