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
