<?php
function ledgerbook_get_company_for_sale($pdo) {
    try {
        $stmt = $pdo->query("SELECT * FROM company_details ORDER BY id ASC LIMIT 1");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: [];
    } catch (PDOException $e) {
        return [];
    }
}

function ledgerbook_ensure_sale_imei_columns($pdo) {
    static $done = false;
    if ($done) {
        return;
    }
    try {
        $check = $pdo->query("SHOW COLUMNS FROM sale_items LIKE 'imei'");
        if (!$check->fetch()) {
            $pdo->exec("ALTER TABLE sale_items ADD COLUMN imei VARCHAR(100) NULL DEFAULT NULL AFTER quantity");
        }
        $check = $pdo->query("SHOW COLUMNS FROM sale_return_items LIKE 'imei'");
        if (!$check->fetch()) {
            $pdo->exec("ALTER TABLE sale_return_items ADD COLUMN imei VARCHAR(100) NULL DEFAULT NULL AFTER quantity");
        }
    } catch (PDOException $e) {
    }
    $done = true;
}

function ledgerbook_sale_items_have_imei($pdo) {
    try {
        $check = $pdo->query("SHOW COLUMNS FROM sale_items LIKE 'imei'");
        return (bool) $check->fetch();
    } catch (PDOException $e) {
        return false;
    }
}

/** IMEIs sold to customer for item that are not already returned */
function ledgerbook_fetch_returnable_imeis($pdo, $customerId, $itemId) {
    $customerId = (int) $customerId;
    $itemId = (int) $itemId;
    if ($customerId <= 0 || $itemId <= 0) {
        return [];
    }
    if (!ledgerbook_sale_items_have_imei($pdo)) {
        return [];
    }
    try {
        $sql = "
            SELECT si.imei, si.sale_rate, si.id AS sale_item_id, s.bill_no, s.sale_date
            FROM sale_items si
            INNER JOIN sales s ON si.sale_id = s.id
            WHERE s.customer_id = ?
              AND si.item_id = ?
              AND si.imei IS NOT NULL AND TRIM(si.imei) <> ''
              AND si.imei NOT IN (
                  SELECT sri.imei FROM sale_return_items sri
                  INNER JOIN sale_returns sr ON sri.sale_return_id = sr.id
                  WHERE sr.customer_id = ? AND sri.item_id = ?
                    AND sri.imei IS NOT NULL AND TRIM(sri.imei) <> ''
              )
            ORDER BY s.sale_date DESC, si.id DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$customerId, $itemId, $customerId, $itemId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $row) {
            $imei = trim($row['imei'] ?? '');
            if ($imei === '') {
                continue;
            }
            $out[] = [
                'imei' => $imei,
                'sale_rate' => (float) ($row['sale_rate'] ?? 0),
                'sale_item_id' => (int) ($row['sale_item_id'] ?? 0),
                'bill_no' => $row['bill_no'] ?? '',
                'sale_date' => $row['sale_date'] ?? '',
            ];
        }
        return $out;
    } catch (PDOException $e) {
        return [];
    }
}

function ledgerbook_load_sale_receipt($pdo, $id, $type = 'sale') {
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }

    if ($type === 'return') {
        $stmt = $pdo->prepare("SELECT sr.*, c.first_name, c.last_name, c.contact_no FROM sale_returns sr LEFT JOIN customers c ON sr.customer_id = c.id WHERE sr.id = ?");
        $stmt->execute([$id]);
        $header = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$header) {
            return null;
        }
        $stmt = $pdo->prepare("SELECT sri.*, i.name as item_name, i.barcode FROM sale_return_items sri LEFT JOIN items i ON sri.item_id = i.id WHERE sri.sale_return_id = ? ORDER BY sri.id ASC");
        $stmt->execute([$id]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $customerName = trim(($header['first_name'] ?? '') . ' ' . ($header['last_name'] ?? ''));
        $st = strtoupper(trim($header['sale_type'] ?? ''));
        return [
            'type' => 'return',
            'title' => 'Sale Return Receipt',
            'number_label' => 'Return No',
            'number' => $header['return_no'],
            'date' => $header['return_date'],
            'created_at' => $header['created_at'] ?? null,
            'party_label' => 'Customer',
            'party_name' => $customerName !== '' ? $customerName : '—',
            'party_contact' => trim($header['contact_no'] ?? ''),
            'sale_type' => $header['sale_type'] ?? '',
            'sale_type_label' => $st === 'CREDIT' ? 'A/C Sale' : ($st === 'CASH' ? 'Cash Sale' : ($header['sale_type'] ?? '')),
            'subtotal' => (float) $header['total_amount'],
            'discount_amount' => 0,
            'net_amount' => (float) $header['total_amount'],
            'notes' => trim($header['notes'] ?? ''),
            'items' => $items,
        ];
    }

    $stmt = $pdo->prepare("SELECT s.*, c.id AS customer_id, c.first_name, c.last_name, c.contact_no FROM sales s LEFT JOIN customers c ON s.customer_id = c.id WHERE s.id = ?");
    $stmt->execute([$id]);
    $header = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$header) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT si.*, i.name as item_name, i.barcode FROM sale_items si LEFT JOIN items i ON si.item_id = i.id WHERE si.sale_id = ? ORDER BY si.id ASC");
    $stmt->execute([$id]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $customerName = trim(($header['first_name'] ?? '') . ' ' . ($header['last_name'] ?? ''));
    $netAmount = (float) $header['net_amount'];
    $showReceivable = false;
    $previousReceivable = 0.0;
    $totalReceivable = 0.0;
    $customerId = (int) ($header['customer_id'] ?? 0);
    $saleType = strtoupper(trim($header['sale_type'] ?? ''));

    if ($saleType === 'CREDIT' && $customerId > 0) {
        $customerCode = '1' . str_pad($customerId, 4, '0', STR_PAD_LEFT);
        $balStmt = $pdo->prepare("SELECT balance FROM chart_of_accounts WHERE code = ? AND type = 'ASSET' LIMIT 1");
        $balStmt->execute([$customerCode]);
        $balRow = $balStmt->fetch(PDO::FETCH_ASSOC);
        if ($balRow) {
            $totalReceivable = round((float) ($balRow['balance'] ?? 0), 2);
            $previousReceivable = round(max(0, $totalReceivable - $netAmount), 2);
            $showReceivable = true;
        }
    }

    $saleTypeRaw = strtoupper(trim($header['sale_type'] ?? ''));
    $saleTypeLabel = $saleTypeRaw === 'CREDIT' ? 'A/C Sale' : ($saleTypeRaw === 'CASH' ? 'Cash Sale' : $header['sale_type']);

    return [
        'type' => 'sale',
        'title' => 'Sale Receipt',
        'number_label' => 'Bill No',
        'number' => $header['bill_no'],
        'date' => $header['sale_date'],
        'created_at' => $header['created_at'] ?? null,
        'party_label' => 'Customer',
        'party_name' => $customerName !== '' ? $customerName : '—',
        'party_contact' => trim($header['contact_no'] ?? ''),
        'sale_type' => $header['sale_type'] ?? '',
        'sale_type_label' => $saleTypeLabel,
        'subtotal' => (float) $header['total_amount'],
        'discount_amount' => (float) ($header['discount_amount'] ?? 0),
        'net_amount' => $netAmount,
        'bill_amount' => $netAmount,
        'show_receivable_summary' => $showReceivable,
        'previous_receivable' => $previousReceivable,
        'total_receivable' => $totalReceivable,
        'notes' => trim($header['notes'] ?? ''),
        'items' => $items,
    ];
}

function ledgerbook_rc_fmt_amount($amount) {
    $amount = (float) $amount;
    if (abs($amount - round($amount)) < 0.001) {
        return number_format($amount, 0);
    }
    return number_format($amount, 2);
}

function ledgerbook_get_receipt_counter_name($pdo) {
    if (empty($_SESSION['user_id'])) {
        return '';
    }
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $cached = '';
    try {
        $stmt = $pdo->prepare('SELECT username, first_name, last_name FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([(int) $_SESSION['user_id']]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($user) {
            $name = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
            if ($name === '') {
                $name = trim($user['username'] ?? '');
            }
            $cached = $name;
        }
    } catch (PDOException $e) {
    }
    return $cached;
}

function ledgerbook_render_sale_receipt($receipt, $company, $autoPrint = true, $pdo = null) {
    if (!$receipt) {
        return;
    }
    $companyName = htmlspecialchars($company['title'] ?? 'Ledger Book');
    $address = htmlspecialchars($company['address'] ?? '');
    $contact = htmlspecialchars($company['contact'] ?? '');
    $logo = !empty($company['logo']) ? htmlspecialchars($company['logo']) : '';
    $backUrl = $receipt['type'] === 'return' ? 'sale-returns.php?view=list' : 'sales.php?view=list';
    $counterName = $pdo ? ledgerbook_get_receipt_counter_name($pdo) : '';
    $counterName = $counterName !== '' ? strtoupper($counterName) : '—';

    $totalQty = 0;
    $itemsSubtotal = 0;
    foreach ($receipt['items'] as $line) {
        $totalQty += (float) ($line['quantity'] ?? 0);
        $itemsSubtotal += (float) ($line['total'] ?? 0);
    }
    $billDiscount = (float) ($receipt['discount_amount'] ?? 0);

    $dateTime = $receipt['created_at'] ?? ($receipt['date'] . ' 00:00:00');
    $ts = strtotime($dateTime);
    if (!$ts) {
        $ts = time();
    }
    $dateLabel = date('d-M-y', $ts) . ' ' . date('h:i A', $ts);

    $saleTypeLabel = $receipt['sale_type_label'] ?? '';
    if ($saleTypeLabel === '' && !empty($receipt['sale_type'])) {
        $st = strtoupper(trim($receipt['sale_type']));
        $saleTypeLabel = $st === 'CREDIT' ? 'A/C Sale' : ($st === 'CASH' ? 'Cash Sale' : $receipt['sale_type']);
    }

    $customerLine = htmlspecialchars($receipt['party_name']);
    if (!empty($receipt['party_contact'])) {
        $customerLine .= ' ' . htmlspecialchars($receipt['party_contact']);
    }

    $barcodeValue = preg_replace('/\s+/', '', (string) ($receipt['number'] ?? ''));
    if ($barcodeValue === '') {
        $barcodeValue = '0';
    }
    ?>
    <style>
        .receipt-screen { max-width: 420px; margin: 0 auto 2rem; }
        .receipt-toolbar { display: flex; gap: 0.5rem; flex-wrap: wrap; margin-bottom: 1rem; }
        .receipt-toolbar .btn { padding: 0.6rem 1rem; border-radius: 8px; font-weight: 700; text-decoration: none; border: none; cursor: pointer; font-size: 0.85rem; }
        .btn-print-receipt { background: #111; color: #fff; }
        .btn-back-receipt { background: #64748b; color: #fff; }
        .thermal-receipt {
            width: 80mm;
            max-width: 100%;
            margin: 0 auto;
            background: #fff;
            color: #000;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11px;
            line-height: 1.35;
            padding: 6px 8px 10px;
            box-sizing: border-box;
            border: 1px solid #ddd;
        }
        .thermal-receipt * { box-sizing: border-box; }
        .tr-top { text-align: center; margin-bottom: 6px; }
        .tr-logo { width: 58px; height: 58px; border-radius: 50%; object-fit: cover; display: block; margin: 0 auto 6px; }
        .tr-shop { font-size: 14px; font-weight: 700; margin: 0 0 2px; text-transform: uppercase; }
        .tr-line { margin: 1px 0; font-size: 10.5px; }
        .tr-rule { border: none; border-top: 1px solid #000; margin: 6px 0; }
        .tr-row { display: flex; justify-content: space-between; gap: 6px; margin: 2px 0; font-size: 10.5px; }
        .tr-row span:last-child { text-align: right; white-space: nowrap; }
        .tr-name { margin: 4px 0 6px; font-size: 10.5px; word-break: break-word; }
        .tr-items {
            --tr-cols: 22px minmax(0, 1fr) 28px 44px 26px 50px;
            font-size: 9.5px;
            border-top: 1px solid #000;
        }
        .tr-grid-row {
            display: grid;
            grid-template-columns: var(--tr-cols);
            column-gap: 3px;
            align-items: start;
            padding: 4px 0;
        }
        .tr-grid-head {
            font-weight: 700;
            border-bottom: 1px solid #000;
        }
        .tr-grid-head span { white-space: nowrap; }
        .tr-grid-item + .tr-grid-item { border-top: 1px dashed #ccc; }
        .tr-grid-total {
            font-weight: 700;
            border-top: 1px solid #000;
            border-bottom: 1px solid #000;
        }
        .g-sr { text-align: center; }
        .g-item {
            text-align: left;
            word-break: normal;
            overflow-wrap: break-word;
            line-height: 1.3;
            min-width: 0;
        }
        .g-qty { text-align: center; white-space: nowrap; }
        .g-rate, .g-dis, .g-amt { text-align: right; white-space: nowrap; }
        .g-total-lbl { grid-column: 1 / 3; text-align: left; }
        .tr-item-imei { display: block; font-size: 8.5px; color: #333; margin-top: 2px; }
        .tr-summary { margin-top: 8px; }
        .tr-sum-row { display: flex; justify-content: space-between; font-size: 11px; font-weight: 700; margin: 2px 0; }
        .tr-note { margin-top: 8px; font-size: 9.5px; text-align: center; line-height: 1.4; }
        .tr-barcode { text-align: center; margin: 8px 0 4px; }
        .tr-barcode svg { max-width: 100%; height: auto; }
        .tr-dev { text-align: center; font-size: 9px; margin-top: 6px; padding-top: 4px; border-top: 1px solid #000; letter-spacing: 0.3px; }
        @media screen { .thermal-receipt { box-shadow: 0 2px 12px rgba(0,0,0,0.12); } }
        @media print {
            @page { size: 80mm auto; margin: 2mm; }
            html, body {
                width: 80mm;
                margin: 0 !important;
                padding: 0 !important;
                background: #fff !important;
            }
            .header, .sidebar, .hamburger, .breadcrumb, .view-toggle,
            .receipt-toolbar, .no-print { display: none !important; }
            .main-content, .receipt-screen {
                margin: 0 !important;
                padding: 0 !important;
                width: 80mm !important;
                max-width: 80mm !important;
                background: #fff !important;
            }
            .thermal-receipt {
                position: static !important;
                width: 80mm !important;
                max-width: 80mm !important;
                margin: 0 auto !important;
                border: none !important;
                box-shadow: none !important;
                padding: 2mm 3mm !important;
                page-break-inside: avoid;
            }
            .tr-row { display: flex !important; flex-wrap: nowrap !important; }
            .tr-sum-row { display: flex !important; }
            .tr-grid-row {
                display: grid !important;
                grid-template-columns: var(--tr-cols) !important;
            }
        }
    </style>
    <div class="receipt-screen">
        <div class="receipt-toolbar no-print">
            <button type="button" class="btn btn-print-receipt" onclick="window.print()">🖨️ Print Receipt</button>
            <a href="<?php echo htmlspecialchars($backUrl); ?>" class="btn btn-back-receipt">← Back to List</a>
            <?php if ($receipt['type'] === 'sale'): ?>
                <a href="sales.php?view=new" class="btn btn-back-receipt" style="background:#1e40af;">+ New Sale</a>
            <?php else: ?>
                <a href="sale-returns.php?view=new" class="btn btn-back-receipt" style="background:#1e40af;">+ New Return</a>
            <?php endif; ?>
        </div>
        <div class="thermal-receipt" id="printReceipt">
            <div class="tr-top">
                <?php if ($logo): ?>
                    <img src="<?php echo BASE_PATH; ?>/<?php echo $logo; ?>" alt="" class="tr-logo">
                <?php endif; ?>
                <p class="tr-shop"><?php echo $companyName; ?></p>
                <?php if ($address): ?><p class="tr-line"><?php echo $address; ?></p><?php endif; ?>
                <?php if ($contact): ?><p class="tr-line"><?php echo $contact; ?></p><?php endif; ?>
            </div>
            <hr class="tr-rule">
            <div class="tr-row">
                <span>Bill# <?php echo htmlspecialchars($receipt['number']); ?></span>
                <span>Date: <?php echo $dateLabel; ?></span>
            </div>
            <div class="tr-row">
                <span>Counter: <?php echo htmlspecialchars($counterName); ?></span>
                <?php if ($saleTypeLabel !== ''): ?>
                    <span><?php echo htmlspecialchars($saleTypeLabel); ?></span>
                <?php endif; ?>
            </div>
            <p class="tr-name">Name: <?php echo $customerLine; ?></p>
            <div class="tr-items">
                <div class="tr-grid-row tr-grid-head">
                    <span class="g-sr">Sr</span>
                    <span class="g-item">ITEMS</span>
                    <span class="g-qty">QTY</span>
                    <span class="g-rate">RATE</span>
                    <span class="g-dis">DIS</span>
                    <span class="g-amt">Amount</span>
                </div>
                <?php foreach ($receipt['items'] as $idx => $line):
                    $itemName = trim($line['item_name'] ?? '');
                    $imei = trim($line['imei'] ?? '');
                    $lineRate = (float) ($line['sale_rate'] ?? 0);
                    $lineQty = (float) ($line['quantity'] ?? 0);
                    $lineTotal = (float) ($line['total'] ?? 0);
                    ?>
                    <div class="tr-grid-row tr-grid-item">
                        <span class="g-sr"><?php echo $idx + 1; ?>-</span>
                        <span class="g-item">
                            <?php echo htmlspecialchars($itemName !== '' ? $itemName : '—'); ?>
                            <?php if ($imei !== ''): ?>
                                <span class="tr-item-imei">IMEI: <?php echo htmlspecialchars($imei); ?></span>
                            <?php endif; ?>
                        </span>
                        <span class="g-qty"><?php echo ledgerbook_rc_fmt_amount($lineQty); ?></span>
                        <span class="g-rate"><?php echo ledgerbook_rc_fmt_amount($lineRate); ?></span>
                        <span class="g-dis">0</span>
                        <span class="g-amt"><?php echo ledgerbook_rc_fmt_amount($lineTotal); ?></span>
                    </div>
                <?php endforeach; ?>
                <div class="tr-grid-row tr-grid-total">
                    <span class="g-total-lbl">Total</span>
                    <span class="g-qty"><?php echo ledgerbook_rc_fmt_amount($totalQty); ?></span>
                    <span class="g-rate">--</span>
                    <span class="g-dis"><?php echo $billDiscount > 0 ? ledgerbook_rc_fmt_amount($billDiscount) : '--'; ?></span>
                    <span class="g-amt"><?php echo ledgerbook_rc_fmt_amount($itemsSubtotal); ?></span>
                </div>
            </div>
            <div class="tr-summary">
                <?php if (!empty($receipt['show_receivable_summary'])): ?>
                    <div class="tr-sum-row"><span>BillAmount :</span><span><?php echo ledgerbook_rc_fmt_amount($receipt['bill_amount']); ?></span></div>
                    <div class="tr-sum-row"><span>Old Receivable :</span><span><?php echo ledgerbook_rc_fmt_amount($receipt['previous_receivable']); ?></span></div>
                    <div class="tr-sum-row"><span>TotalReceivable :</span><span><?php echo ledgerbook_rc_fmt_amount($receipt['total_receivable']); ?></span></div>
                <?php else: ?>
                    <div class="tr-sum-row"><span>BillAmount :</span><span><?php echo ledgerbook_rc_fmt_amount($receipt['net_amount']); ?></span></div>
                <?php endif; ?>
            </div>
            <?php if (!empty($receipt['notes'])): ?>
                <p class="tr-note"><?php echo nl2br(htmlspecialchars($receipt['notes'])); ?></p>
            <?php endif; ?>
            <div class="tr-barcode">
                <svg id="saleReceiptBarcode"></svg>
            </div>
            <p class="tr-dev">developed by sulanzabooks</p>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
    <script>
    (function() {
        var code = <?php echo json_encode($barcodeValue); ?>;
        if (typeof JsBarcode !== 'undefined') {
            try {
                JsBarcode('#saleReceiptBarcode', code, {
                    format: 'CODE128',
                    width: 1.4,
                    height: 42,
                    displayValue: false,
                    margin: 0
                });
            } catch (e) {}
        }
    })();
    </script>
    <?php if ($autoPrint): ?>
    <script>window.addEventListener('load', function() { setTimeout(function() { window.print(); }, 400); });</script>
    <?php endif; ?>
    <?php
}
