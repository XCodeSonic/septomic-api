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
