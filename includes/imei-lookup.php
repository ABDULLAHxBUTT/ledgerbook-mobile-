<?php
require_once __DIR__ . '/sale-receipt.php';

function ledgerbook_normalize_imei($imei) {
    return trim((string) $imei);
}

/** Total distinct IMEIs recorded on sales (trimmed) */
function ledgerbook_count_distinct_imeis($pdo) {
    if (!ledgerbook_sale_items_have_imei($pdo)) {
        return 0;
    }
    try {
        $stmt = $pdo->query("
            SELECT COUNT(DISTINCT TRIM(si.imei))
            FROM sale_items si
            WHERE si.imei IS NOT NULL AND TRIM(si.imei) <> ''
        ");
        return (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

/** Recent distinct IMEIs from sales — one row per IMEI, latest sale line for customer/item */
function ledgerbook_fetch_recent_imeis($pdo, $limit = 40) {
    if (!ledgerbook_sale_items_have_imei($pdo)) {
        return [];
    }
    $limit = max(1, min(100, (int) $limit));
    try {
        $sql = "
            SELECT
                si.imei,
                s.sale_date AS last_sale_date,
                s.id AS last_sale_id,
                c.first_name,
                c.last_name,
                i.name AS item_name,
                COALESCE(sc.sale_count, 1) AS sale_count
            FROM sale_items si
            INNER JOIN (
                SELECT TRIM(si2.imei) AS imei_key, MAX(si2.id) AS latest_line_id
                FROM sale_items si2
                WHERE si2.imei IS NOT NULL AND TRIM(si2.imei) <> ''
                GROUP BY TRIM(si2.imei)
            ) latest ON si.id = latest.latest_line_id
            INNER JOIN sales s ON si.sale_id = s.id
            LEFT JOIN customers c ON s.customer_id = c.id
            LEFT JOIN items i ON si.item_id = i.id
            LEFT JOIN (
                SELECT TRIM(imei) AS imei_key, COUNT(*) AS sale_count
                FROM sale_items
                WHERE imei IS NOT NULL AND TRIM(imei) <> ''
                GROUP BY TRIM(imei)
            ) sc ON TRIM(si.imei) = sc.imei_key
            ORDER BY s.sale_date DESC, si.imei ASC
            LIMIT " . (int) $limit;
        $stmt = $pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Full timeline for IMEI (sales + sale returns). Partial match on IMEI string.
 */
function ledgerbook_search_imei_history($pdo, $search) {
    $search = ledgerbook_normalize_imei($search);
    if ($search === '') {
        return [
            'search' => '',
            'events' => [],
            'imeis_found' => [],
            'recent' => ledgerbook_fetch_recent_imeis($pdo),
            'recent_total' => ledgerbook_count_distinct_imeis($pdo),
        ];
    }

    if (!ledgerbook_sale_items_have_imei($pdo)) {
        return [
            'search' => $search,
            'events' => [],
            'imeis_found' => [],
            'recent' => [],
            'error' => 'IMEI column is not available in database yet. Save a sale with IMEI first.',
        ];
    }

    $like = '%' . $search . '%';
    $events = [];

    try {
        $sqlSale = "
            SELECT
                'sale' AS event_type,
                si.id AS line_id,
                si.imei,
                si.sale_rate,
                si.purchase_rate,
                si.quantity,
                si.total AS line_total,
                s.id AS ref_id,
                s.bill_no AS ref_no,
                s.sale_date AS event_date,
                s.sale_type,
                s.notes AS header_notes,
                s.net_amount AS header_amount,
                TRIM(CONCAT(COALESCE(c.first_name,''), ' ', COALESCE(c.last_name,''))) AS customer_name,
                c.id AS customer_id,
                i.id AS item_id,
                i.name AS item_name,
                i.barcode,
                i.details AS item_details,
                i.sale_rate AS item_catalog_sale_rate,
                i.purchase_rate AS item_catalog_purchase_rate
            FROM sale_items si
            INNER JOIN sales s ON si.sale_id = s.id
            LEFT JOIN customers c ON s.customer_id = c.id
            LEFT JOIN items i ON si.item_id = i.id
            WHERE si.imei IS NOT NULL
              AND (TRIM(si.imei) = ? OR si.imei LIKE ?)
            ORDER BY s.sale_date DESC, si.id DESC
        ";
        $stmt = $pdo->prepare($sqlSale);
        $stmt->execute([$search, $like]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $events[] = $row;
        }

        $sqlReturn = "
            SELECT
                'sale_return' AS event_type,
                sri.id AS line_id,
                sri.imei,
                sri.sale_rate,
                sri.purchase_rate,
                sri.quantity,
                sri.total AS line_total,
                sr.id AS ref_id,
                sr.return_no AS ref_no,
                sr.return_date AS event_date,
                sr.sale_type,
                sr.notes AS header_notes,
                sr.total_amount AS header_amount,
                TRIM(CONCAT(COALESCE(c.first_name,''), ' ', COALESCE(c.last_name,''))) AS customer_name,
                c.id AS customer_id,
                i.id AS item_id,
                i.name AS item_name,
                i.barcode,
                i.details AS item_details,
                i.sale_rate AS item_catalog_sale_rate,
                i.purchase_rate AS item_catalog_purchase_rate
            FROM sale_return_items sri
            INNER JOIN sale_returns sr ON sri.sale_return_id = sr.id
            LEFT JOIN customers c ON sr.customer_id = c.id
            LEFT JOIN items i ON sri.item_id = i.id
            WHERE sri.imei IS NOT NULL
              AND (TRIM(sri.imei) = ? OR sri.imei LIKE ?)
            ORDER BY sr.return_date DESC, sri.id DESC
        ";
        $stmt = $pdo->prepare($sqlReturn);
        $stmt->execute([$search, $like]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $events[] = $row;
        }

        usort($events, function ($a, $b) {
            $da = strtotime($a['event_date'] ?? '1970-01-01');
            $db = strtotime($b['event_date'] ?? '1970-01-01');
            if ($da === $db) {
                return (int) ($b['line_id'] ?? 0) <=> (int) ($a['line_id'] ?? 0);
            }
            return $db <=> $da;
        });

        $imeisFound = [];
        foreach ($events as $ev) {
            $im = ledgerbook_normalize_imei($ev['imei'] ?? '');
            if ($im !== '') {
                $imeisFound[$im] = $im;
            }
        }
        $imeisFound = array_values($imeisFound);
        sort($imeisFound);

        $summaries = [];
        foreach ($imeisFound as $imeiKey) {
            $summaries[$imeiKey] = ledgerbook_imei_status_summary($events, $imeiKey);
        }

        return [
            'search' => $search,
            'events' => $events,
            'imeis_found' => $imeisFound,
            'summaries' => $summaries,
            'recent' => [],
        ];
    } catch (PDOException $e) {
        return [
            'search' => $search,
            'events' => [],
            'imeis_found' => [],
            'recent' => [],
            'error' => $e->getMessage(),
        ];
    }
}

function ledgerbook_imei_status_summary(array $events, $imei) {
    $imei = ledgerbook_normalize_imei($imei);
    $related = array_values(array_filter($events, function ($ev) use ($imei) {
        return ledgerbook_normalize_imei($ev['imei'] ?? '') === $imei;
    }));

    if (empty($related)) {
        return null;
    }

    usort($related, function ($a, $b) {
        $da = strtotime($a['event_date'] ?? '1970-01-01');
        $db = strtotime($b['event_date'] ?? '1970-01-01');
        if ($da === $db) {
            return (int) ($a['line_id'] ?? 0) <=> (int) ($b['line_id'] ?? 0);
        }
        return $da <=> $db;
    });

    $latest = end($related);
    $first = $related[0];
    $status = 'Unknown';
    $statusClass = 'neutral';
    if (($latest['event_type'] ?? '') === 'sale_return') {
        $status = 'Returned';
        $statusClass = 'returned';
    } elseif (($latest['event_type'] ?? '') === 'sale') {
        $status = 'Sold / With Customer';
        $statusClass = 'sold';
    }

    $saleCount = 0;
    $returnCount = 0;
    foreach ($related as $ev) {
        if ($ev['event_type'] === 'sale') {
            $saleCount++;
        } else {
            $returnCount++;
        }
    }

    return [
        'imei' => $imei,
        'status' => $status,
        'status_class' => $statusClass,
        'customer_name' => trim($latest['customer_name'] ?? '') ?: '—',
        'customer_id' => $latest['customer_id'] ?? null,
        'item_name' => $latest['item_name'] ?? '—',
        'barcode' => $latest['barcode'] ?? '—',
        'item_details' => $latest['item_details'] ?? '',
        'first_event_date' => $first['event_date'] ?? '',
        'last_event_date' => $latest['event_date'] ?? '',
        'sale_count' => $saleCount,
        'return_count' => $returnCount,
        'last_sale_rate' => (float) ($latest['sale_rate'] ?? 0),
        'last_purchase_rate' => (float) ($latest['purchase_rate'] ?? 0),
        'catalog_sale_rate' => (float) ($latest['item_catalog_sale_rate'] ?? 0),
        'catalog_purchase_rate' => (float) ($latest['item_catalog_purchase_rate'] ?? 0),
    ];
}
