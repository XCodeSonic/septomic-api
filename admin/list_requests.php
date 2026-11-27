<?php
// Septomic 2026-11-27: not used and never worked (no $conn / verifyToken); disabled.
include "../config/cors.php";
http_response_code(410);
echo json_encode(["success" => false, "message" => "This endpoint is disabled"]);
exit();
?>
<?php
include "../config/database.php";

$sql = "SELECT TR.*, UI.Username
        FROM TopupRequests TR
        JOIN UserInfo UI ON TR.UserID = UI.UserID";

$stmt = sqlsrv_query($conn, $sql);

$data = [];
while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
    $data[] = $row;
}
echo json_encode($data);
