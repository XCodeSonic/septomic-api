<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// cors.php
header("Access-Control-Allow-Origin: *"); // allow all origins for dev
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}
