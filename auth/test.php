<?php
// Septomic 2026-11-27: test script, disabled on the server.
http_response_code(410);
exit();
?>
<?php
// test_login.php
$testData = [
    'username' => 'testuser',
    'password' => 'testpassword'
];

$ch = curl_init('http://xcodeepoints.xyz/septomic-api/auth/login.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($testData));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Accept: application/json'
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

echo "HTTP Code: $httpCode\n";
echo "Response: $response\n";

curl_close($ch);