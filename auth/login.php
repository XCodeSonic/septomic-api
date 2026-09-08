<?php
include "../config/cors.php";
include "../config/database.php";
include "../utils/token.php";

$database = new Database();
$conn = $database->connect();

// Get JSON input
$data = json_decode(file_get_contents("php://input"), true);
if (!$data || !isset($data['username'], $data['password'])) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Missing username or password"
    ]);
    exit();
}

try {
    // Prepare query
    $stmt = $conn->prepare("SELECT * FROM UserInfo WHERE UserName = :username");
    $stmt->bindParam(":username", $data['username']);
    $stmt->execute();

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    // Plain text password check
    if ($user && $data['password'] === $user['UserPass']) {  // <-- use your actual column
        echo json_encode([
            "success" => true,
            "token" => generateToken($user),
            "role" => $user['UserType'],   // assuming this column exists
            "username" => $user['UserName']
        ]);
    } else {
        http_response_code(401);
        echo json_encode([
            "success" => false,
            "message" => "Invalid login"
        ]);
    }
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Query failed: " . $e->getMessage()
    ]);
}

$database->disconnect();
