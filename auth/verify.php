<?php
include "../config/cors.php";
include "../utils/token.php";

function decodeAndVerifyToken($token) {
    $parts = explode('.', $token);
    if (count($parts) !== 3) return null;

    [$headerB64, $payloadB64, $sigB64] = $parts;

    $secret = septomic_token_secret(); // Septomic 2026-11-27: config/secret.php (utils/auth.php)
    $expectedSig = base64_encode(hash_hmac('sha256', $headerB64 . "." . $payloadB64, $secret, true));

    if (!hash_equals($expectedSig, $sigB64)) return null;

    $payload = json_decode(base64_decode($payloadB64), true);
    if (!$payload || !isset($payload['exp'])) return null;

    if ($payload['exp'] < time()) return null; // expired

    return $payload;
}

$headers = getallheaders();
$authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';

if (!preg_match('/Bearer\s+(.+)/', $authHeader, $matches)) {
    http_response_code(401);
    die(json_encode(["success" => false, "message" => "No token provided"]));
}

$payload = decodeAndVerifyToken($matches[1]);

if (!$payload) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Invalid or expired token"]);
} else {
    echo json_encode([
        "success"  => true,
        "user_id"  => $payload['user_id'],
        "username" => $payload['username'],
        "role"     => $payload['role'],
    ]);
}