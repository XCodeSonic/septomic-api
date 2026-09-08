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
