<?php
include "../config/database.php";
include "../utils/token.php";

$headers = getallheaders();
$user = verifyToken($headers['Authorization']);

$data = json_decode(file_get_contents("php://input"), true);

$sql = "INSERT INTO TopupRequests (UserID, Amount, ReferenceNumber, Status)
        VALUES (?, ?, ?, 'Pending')";
sqlsrv_query($conn, $sql, [
    $user['id'],
    $data['amount'],
    $data['reference']
]);

echo json_encode(["message" => "Request submitted"]);
