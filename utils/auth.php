<?php
// Septomic 2026-11-27: shared token secret + the admin check for protected endpoints.
//
// require_admin($pdo) - call first in every admin endpoint. It
//   1. checks the "Authorization: Bearer <token>" signature and expiry,
//   2. reads the account again from RanUser.dbo.UserInfo (a token alone is not trusted:
//      a demoted or blocked GM loses access at once),
//   3. needs UserType >= 30 (the same level the web login allows).
// On failure it answers 401 / 403 JSON and stops.

if (is_file(__DIR__ . '/../config/secret.php')) {
    require_once __DIR__ . '/../config/secret.php';
}

const SEPTOMIC_DEFAULT_SECRET = 'your-secret-key-change-this';

function septomic_token_secret() {
    return defined('SEPTOMIC_TOKEN_SECRET') ? SEPTOMIC_TOKEN_SECRET : SEPTOMIC_DEFAULT_SECRET;
}

function septomic_json_exit($code, $message) {
    http_response_code($code);
    echo json_encode(["success" => false, "message" => $message]);
    exit();
}

function septomic_bearer_payload() {
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $auth = $headers['Authorization'] ?? $headers['authorization'] ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if (!preg_match('/Bearer\s+(\S+)/', $auth, $m)) return null;

    $parts = explode('.', $m[1]);
    if (count($parts) !== 3) return null;
    [$h, $p, $sig] = $parts;

    $expected = base64_encode(hash_hmac('sha256', $h . "." . $p, septomic_token_secret(), true));
    if (!hash_equals($expected, $sig)) return null;

    $payload = json_decode(base64_decode($p), true);
    if (!is_array($payload) || !isset($payload['exp'], $payload['user_id'])) return null;
    if ((int)$payload['exp'] < time()) return null;
    return $payload;
}

function require_admin(PDO $pdo, $minUserType = 30) {
    // the placeholder secret is public knowledge: refuse protected actions until config/secret.php exists
    if (septomic_token_secret() === SEPTOMIC_DEFAULT_SECRET) {
        septomic_json_exit(500, "Server not configured: upload config/secret.php");
    }

    $payload = septomic_bearer_payload();
    if (!$payload) septomic_json_exit(401, "Invalid or expired token");

    try {
        $stmt = $pdo->prepare("SELECT UserNum, UserName, UserType, UserBlock FROM dbo.UserInfo WHERE UserNum = :num");
        $stmt->bindValue(":num", (int)$payload['user_id'], PDO::PARAM_INT);
        $stmt->execute();
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("require_admin: " . $e->getMessage());
        septomic_json_exit(500, "Server error");
    }

    if (!$user || (int)$user['UserType'] < $minUserType || (int)($user['UserBlock'] ?? 0) !== 0) {
        septomic_json_exit(403, "Not allowed");
    }

    return [
        "user_num" => (int)$user['UserNum'],
        "username" => substr((string)$user['UserName'], 0, 25),
        "type"     => (int)$user['UserType'],
    ];
}

function septomic_client_ip() {
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

// text shown to players in the game: no '|' (the mobile client's separator) and no control characters
function septomic_clean_text($s, $max) {
    $s = preg_replace('/[\x00-\x1F\x7F|]/', ' ', (string)$s);
    $s = trim($s);
    return trim(function_exists('mb_substr') ? mb_substr($s, 0, $max) : substr($s, 0, $max));
}
