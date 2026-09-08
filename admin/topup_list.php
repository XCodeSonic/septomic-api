<?php
include "../config/cors.php";
include "../config/database.php";

$db = new Database();
$pdo = $db->connect();

$status = isset($_GET['status']) ? intval($_GET['status']) : null;
$page   = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit  = isset($_GET['limit']) ? intval($_GET['limit']) : 100;

$offset = ($page - 1) * $limit;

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
            CardId,
            CardCode AS CardPin,
            CardValue AS EPValue,
            CardStatus,
            UserTopUp,
            CASE 
                WHEN CardStatus = 0 THEN 'Unclaimed'
                ELSE 'Claimed'
            END AS StatusText
        FROM RanUser.dbo.TopUp
    ";

    if ($status !== null) {
        $sql .= " WHERE CardStatus = :status";
    }

    $sql .= " ORDER BY ID DESC
              OFFSET :offset ROWS
              FETCH NEXT :limit ROWS ONLY";

    $stmt = $pdo->prepare($sql);

    if ($status !== null) {
        $stmt->bindValue(":status", $status, PDO::PARAM_INT);
    }

    $stmt->bindValue(":offset", $offset, PDO::PARAM_INT);
    $stmt->bindValue(":limit", $limit, PDO::PARAM_INT);

    $stmt->execute();

    $cards = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
