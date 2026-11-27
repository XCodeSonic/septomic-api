<?php
// Septomic 2026-11-27: E-point donations from the mobile Donate window - the list for the web admin.
// GET ?status=pending|confirmed|redeemed|rejected|all &search= &page= &limit=
include "../config/cors.php";
include "../config/database.php";
require_once "../utils/auth.php";

$db = new Database();
$pdo = $db->connect();
$admin = require_admin($pdo);

$statusMap = ["pending" => 0, "confirmed" => 1, "rejected" => 2, "redeemed" => 3];
$statusKey = isset($_GET['status']) ? strtolower(trim($_GET['status'])) : 'pending';
$status    = $statusMap[$statusKey] ?? null;                 // null = all
$search    = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
$page      = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit     = isset($_GET['limit']) ? min(200, max(1, intval($_GET['limit']))) : 50;
$offset    = ($page - 1) * $limit;

try {
    // totals over the whole table
    $stats = $pdo->query("
        SELECT
            SUM(CASE WHEN Status = 0 THEN 1 ELSE 0 END) AS Pending,
            SUM(CASE WHEN Status = 1 THEN 1 ELSE 0 END) AS Confirmed,
            SUM(CASE WHEN Status = 2 THEN 1 ELSE 0 END) AS Rejected,
            SUM(CASE WHEN Status = 3 THEN 1 ELSE 0 END) AS Redeemed,
            SUM(CASE WHEN Status IN (1, 3) THEN CAST(Amount AS bigint) ELSE 0 END) AS AmountConfirmed,
            SUM(CASE WHEN Status IN (1, 3) THEN CAST(EPoints AS bigint) ELSE 0 END) AS EPointsGiven
        FROM dbo.DonationRequest
    ")->fetch(PDO::FETCH_ASSOC);

    $config = $pdo->query("
        SELECT CONVERT(int, Enabled) AS Enabled, EpPerPeso, MinAmount, MaxAmount, MaxPending, MaxPerDay, PayName, PayNumber, Notice
        FROM dbo.DonationConfig WHERE ConfigID = 1
    ")->fetch(PDO::FETCH_ASSOC);

    $sql = "
        SELECT
            d.DonationID, d.UserNum, d.UserID, d.ChaNum, d.ChaName, d.Amount, d.RefNo, d.EPoints, d.Status,
            CONVERT(varchar(19), d.DateRequest, 120)  AS DateRequest,
            CONVERT(varchar(19), d.DateDecided, 120)  AS DateDecided,
            CONVERT(varchar(19), d.DateRedeemed, 120) AS DateRedeemed,
            d.AdminUser, d.AdminNote,
            CASE WHEN t.ID IS NULL THEN NULL ELSE LTRIM(RTRIM(t.CardID)) + '-' + LTRIM(RTRIM(t.CardCODE)) END AS Code,
            (SELECT COUNT(*) FROM dbo.DonationRequest x WHERE x.UserNum = d.UserNum AND x.Status IN (1, 3)) AS AccountConfirmed
        FROM dbo.DonationRequest d
        LEFT JOIN dbo.TopUp t ON t.ID = d.TopUpID
    ";

    $where = [];
    if ($status !== null) $where[] = "d.Status = :status";
    if ($search !== '') {
        $where[] = "(d.UserID LIKE :s1 ESCAPE '\\' OR d.ChaName LIKE :s2 ESCAPE '\\' OR d.RefNo LIKE :s3 ESCAPE '\\'
                     OR CONVERT(varchar(12), d.DonationID) = :sid)";
    }
    if ($where) $sql .= " WHERE " . implode(" AND ", $where);
    // pending: oldest first (first come, first checked); the rest newest first
    $sql .= ($status === 0 ? " ORDER BY d.DonationID ASC" : " ORDER BY d.DonationID DESC");
    $sql .= " OFFSET :offset ROWS FETCH NEXT :limit ROWS ONLY";

    $stmt = $pdo->prepare($sql);
    if ($status !== null) $stmt->bindValue(":status", $status, PDO::PARAM_INT);
    if ($search !== '') {
        $like = "%" . str_replace(['\\', '%', '_', '['], ['\\\\', '\\%', '\\_', '\\['], $search) . "%";
        $stmt->bindValue(":s1", $like, PDO::PARAM_STR);
        $stmt->bindValue(":s2", $like, PDO::PARAM_STR);
        $stmt->bindValue(":s3", $like, PDO::PARAM_STR);
        $stmt->bindValue(":sid", ltrim($search, '#'), PDO::PARAM_STR);
    }
    $stmt->bindValue(":offset", $offset, PDO::PARAM_INT);
    $stmt->bindValue(":limit", $limit, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$r) {
        foreach (['DonationID', 'UserNum', 'ChaNum', 'Amount', 'EPoints', 'Status', 'AccountConfirmed'] as $k) $r[$k] = (int)$r[$k];
    }
    unset($r);

    echo json_encode([
        "success" => true,
        "rows"    => $rows,
        "page"    => $page,
        "hasMore" => count($rows) === $limit,
        "stats"   => [
            "pending"         => (int)($stats['Pending'] ?? 0),
            "confirmed"       => (int)($stats['Confirmed'] ?? 0),
            "rejected"        => (int)($stats['Rejected'] ?? 0),
            "redeemed"        => (int)($stats['Redeemed'] ?? 0),
            "amountConfirmed" => (int)($stats['AmountConfirmed'] ?? 0),
            "epointsGiven"    => (int)($stats['EPointsGiven'] ?? 0),
        ],
        "config"  => $config ? [
            "enabled"    => (int)$config['Enabled'] === 1,
            "rate"       => (int)$config['EpPerPeso'],
            "minAmount"  => (int)$config['MinAmount'],
            "maxAmount"  => (int)$config['MaxAmount'],
            "maxPending" => (int)$config['MaxPending'],
            "maxPerDay"  => (int)$config['MaxPerDay'],
            "payName"    => $config['PayName'],
            "payNumber"  => $config['PayNumber'],
            "notice"     => $config['Notice'],
        ] : null,
    ]);
} catch (PDOException $e) {
    error_log("donation_list: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Could not read donations (is Database/Donation_Setup.sql installed on RanUser?)"]);
}
