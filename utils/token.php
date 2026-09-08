<?php
// utils/token.php
function generateToken($user) {
    // Create a simple JWT-like token
    $header = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
    $payload = json_encode([
        'user_id' => $user['UserNum'],
        'username' => $user['UserName'],
        'role' => $user['UserType'],
        'iat' => time(),
                'exp' => time() + (30 * 24 * 60 * 60) // 30 days
    ]);
    
    $base64UrlHeader = base64_encode($header);
    $base64UrlPayload = base64_encode($payload);
    
    // Use a secret key from your environment/config
    $secret = "your-secret-key-change-this";
    
    $signature = hash_hmac('sha256', $base64UrlHeader . "." . $base64UrlPayload, $secret, true);
    $base64UrlSignature = base64_encode($signature);
    
    return $base64UrlHeader . "." . $base64UrlPayload . "." . $base64UrlSignature;
}