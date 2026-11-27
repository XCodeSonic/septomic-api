<?php
include "../config/cors.php";
include "../config/database.php";
require_once "../utils/auth.php";

$db = new Database();
$pdo = $db->connect();
$admin = require_admin($pdo); // Septomic 2026-11-27: GM login required

$status = isset($_GET['status']) ? intval($_GET['status']) : null;
$page   = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit  = isset($_GET['limit']) ? intval($_GET['limit']) : 100;
$sort   = isset($_GET['sort']) ? $_GET['sort'] : 'generated_desc';
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

$offset = ($page - 1) * $limit;

// Whitelist sort options -> ORDER BY clause. Never interpolate $_GET
// directly into ORDER BY (SQL injection risk).
$sortMap = [
    'generated_desc' => 't.DateGenerated DESC',
    'generated_asc'  => 't.DateGenerated ASC',
    'claimed_desc'   => 't.DateTopUp DESC',
    'claimed_asc'    => 't.DateTopUp ASC',
];
$orderBy = $sortMap[$sort] ?? $sortMap['generated_desc'];

try {
    // Aggregate counts across the whole table (independent of the active
    // status filter/pagination) so the summary cards always reflect totals.
    $countSql = "
        SELECT
            COUNT(*) AS Total,
            SUM(CASE WHEN CardStatus = 0 THEN 1 ELSE 0 END) AS Unclaimed,
            SUM(CASE WHEN CardStatus <> 0 THEN 1 ELSE 0 END) AS Claimed
        FROM RanUser.dbo.TopUp
    ";
    $countStmt = $pdo->query($countSql);
    $counts = $countStmt->fetch(PDO::FETCH_ASSOC);

    $sql = "
        SELECT
            t.CardId,
            t.CardCode AS CardPin,
            t.CardValue AS EPValue,
            t.CardStatus,
            t.UserTopUp,
            t.DateGenerated,
            t.DateTopUp AS DateClaimed,
            CASE 
                WHEN t.CardStatus = 0 THEN 'Unclaimed'
                ELSE 'Claimed'
            END AS StatusText,
            th.FileName AS ThemeFileName,
            th.Orientation AS Orientation
        FROM RanUser.dbo.TopUp t
        LEFT JOIN dbo.TopUpCardTheme tct ON tct.TopUpID = t.ID
        LEFT JOIN dbo.EPCardThemes th ON th.ThemeID = tct.ThemeID
    ";

    $conditions = [];
    if ($status !== null) {
        $conditions[] = "t.CardStatus = :status";
    }
    if ($search !== '') {
        // Escape LIKE wildcards in the user's input so literal % or _ in a
        // card ID don't act as wildcards themselves.
        $conditions[] = "t.CardId LIKE :search ESCAPE '\\'";
    }
    if ($conditions) {
        $sql .= " WHERE " . implode(" AND ", $conditions);
    }

    $sql .= " ORDER BY $orderBy
              OFFSET :offset ROWS
              FETCH NEXT :limit ROWS ONLY";

    $stmt = $pdo->prepare($sql);

    if ($status !== null) {
        $stmt->bindValue(":status", $status, PDO::PARAM_INT);
    }
    if ($search !== '') {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
        $stmt->bindValue(":search", "%$escaped%", PDO::PARAM_STR);
    }

    $stmt->bindValue(":offset", $offset, PDO::PARAM_INT);
    $stmt->bindValue(":limit", $limit, PDO::PARAM_INT);

    $stmt->execute();

    $cards = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($cards as &$c) {
        $c['ThemeFile'] = $c['ThemeFileName'] ? "/septomic-api/uploads/ep_themes/" . $c['ThemeFileName'] : null;
        $c['Orientation'] = $c['Orientation'] ?: 'landscape';
        unset($c['ThemeFileName']);
    }
    unset($c);

    echo json_encode([
        "success" => true,
        "cards" => $cards,
        "page" => $page,
        "hasMore" => count($cards) === $limit,
        "stats" => [
            "total"     => (int)($counts['Total'] ?? 0),
            "unclaimed" => (int)($counts['Unclaimed'] ?? 0),
            "claimed"   => (int)($counts['Claimed'] ?? 0)
        ]
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}