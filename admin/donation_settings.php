<?php
// Septomic 2026-11-27: donation settings (web admin). GET = read, POST = save
// { enabled, rate, minAmount, maxAmount, maxPending, maxPerDay, payName, payNumber, notice }
include "../config/cors.php";
include "../config/database.php";
require_once "../utils/auth.php";

$db = new Database();
$pdo = $db->connect();
$admin = require_admin($pdo);

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $d = json_decode(file_get_contents("php://input"), true) ?: [];
        $enabled    = !empty($d['enabled']) ? 1 : 0;
        $rate       = intval($d['rate'] ?? 0);
        $min        = intval($d['minAmount'] ?? 0);
        $max        = intval($d['maxAmount'] ?? 0);
        $maxPending = intval($d['maxPending'] ?? 0);
        $maxPerDay  = intval($d['maxPerDay'] ?? 0);
        $payName    = septomic_clean_text($d['payName'] ?? '', 48);
        $payNumber  = septomic_clean_text($d['payNumber'] ?? '', 24);
        $notice     = septomic_clean_text($d['notice'] ?? '', 200);

        // the same limits as GM_AuditTool's settings dialog
        if ($rate < 1 || $rate > 100000)                 septomic_json_exit(400, "E-Points per PHP 1: 1 to 100,000");
        if ($min < 1 || $max < $min || $max > 1000000)   septomic_json_exit(400, "Amounts: minimum 1, maximum up to 1,000,000 and not below the minimum");
        if ($max * $rate > 100000000)                    septomic_json_exit(400, "Maximum x rate is over 100,000,000 E-Points");
        if ($maxPending < 1 || $maxPending > 20)         septomic_json_exit(400, "Pending per account: 1 to 20");
        if ($maxPerDay < 1 || $maxPerDay > 100)          septomic_json_exit(400, "Requests per day: 1 to 100");

        $stmt = $pdo->prepare("UPDATE dbo.DonationConfig SET Enabled = :en, EpPerPeso = :rate, MinAmount = :min, MaxAmount = :max,
                                MaxPending = :mp, MaxPerDay = :md, PayName = :pn, PayNumber = :pnum, Notice = :notice
                               WHERE ConfigID = 1");
        $stmt->bindValue(":en", $enabled, PDO::PARAM_INT);
        $stmt->bindValue(":rate", $rate, PDO::PARAM_INT);
        $stmt->bindValue(":min", $min, PDO::PARAM_INT);
        $stmt->bindValue(":max", $max, PDO::PARAM_INT);
        $stmt->bindValue(":mp", $maxPending, PDO::PARAM_INT);
        $stmt->bindValue(":md", $maxPerDay, PDO::PARAM_INT);
        $stmt->bindValue(":pn", $payName, PDO::PARAM_STR);
        $stmt->bindValue(":pnum", $payNumber, PDO::PARAM_STR);
        $stmt->bindValue(":notice", $notice, PDO::PARAM_STR);
        $stmt->execute();
        if ($stmt->rowCount() !== 1) septomic_json_exit(500, "DonationConfig row missing (run Database/Donation_Setup.sql)");

        $log = $pdo->prepare("INSERT INTO dbo.DonationAudit (AdminUser, AdminNum, Source, Action, DonationID, Details, ClientIP)
                              VALUES (:admin, :num, 'web', 'settings', NULL, :details, :ip)");
        $log->bindValue(":admin", $admin['username'], PDO::PARAM_STR);
        $log->bindValue(":num", $admin['user_num'], PDO::PARAM_INT);
        $log->bindValue(":details", substr("enabled=$enabled rate=$rate min=$min max=$max pending=$maxPending perDay=$maxPerDay name=$payName number=$payNumber notice=$notice", 0, 400), PDO::PARAM_STR);
        $log->bindValue(":ip", septomic_client_ip(), PDO::PARAM_STR);
        $log->execute();
    }

    $c = $pdo->query("SELECT CONVERT(int, Enabled) AS Enabled, EpPerPeso, MinAmount, MaxAmount, MaxPending, MaxPerDay, PayName, PayNumber, Notice
                      FROM dbo.DonationConfig WHERE ConfigID = 1")->fetch(PDO::FETCH_ASSOC);
    if (!$c) septomic_json_exit(500, "DonationConfig row missing (run Database/Donation_Setup.sql)");

    echo json_encode([
        "success" => true,
        "config"  => [
            "enabled"    => (int)$c['Enabled'] === 1,
            "rate"       => (int)$c['EpPerPeso'],
            "minAmount"  => (int)$c['MinAmount'],
            "maxAmount"  => (int)$c['MaxAmount'],
            "maxPending" => (int)$c['MaxPending'],
            "maxPerDay"  => (int)$c['MaxPerDay'],
            "payName"    => $c['PayName'],
            "payNumber"  => $c['PayNumber'],
            "notice"     => $c['Notice'],
        ],
    ]);
} catch (PDOException $e) {
    error_log("donation_settings: " . $e->getMessage());
    septomic_json_exit(500, "Server error");
}
