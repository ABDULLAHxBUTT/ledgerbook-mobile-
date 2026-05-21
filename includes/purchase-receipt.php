<?php

function ledgerbook_get_company($pdo) {
    try {
        $stmt = $pdo->query('SELECT * FROM company_details ORDER BY id ASC LIMIT 1');
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: [];
    } catch (PDOException $e) {
        return [];
    }
}

function ledgerbook_supplier_account_code($supplierId) {
    return '2' . str_pad((int) $supplierId, 4, '0', STR_PAD_LEFT);
}

function ledgerbook_purchase_payable_summary($pdo, $supplierId, $billAmount, $isReturn = false) {
    $supplierId = (int) $supplierId;
    $billAmount = round((float) $billAmount, 2);
    if ($supplierId <= 0 || $billAmount <= 0) {
        return ['show' => false, 'previous' => 0.0, 'total' => 0.0];
    }
    $code = ledgerbook_supplier_account_code($supplierId);
    $stmt = $pdo->prepare("SELECT balance FROM chart_of_accounts WHERE code = ? AND type = 'LIABILITY' LIMIT 1");
    $stmt->execute([$code]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return ['show' => false, 'previous' => 0.0, 'total' => 0.0];
    }
    $totalPayable = round((float) ($row['balance'] ?? 0), 2);
    if ($isReturn) {
        $previousPayable = round($totalPayable + $billAmount, 2);
    } else {
        $previousPayable = round(max(0, $totalPayable - $billAmount), 2);
    }
    return ['show' => true, 'previous' => $previousPayable, 'total' => $totalPayable];
}

function ledgerbook_rc_fmt_purchase_amount($amount) {
    $amount = (float) $amount;
    if (abs($amount - round($amount)) < 0.001) {
        return number_format($amount, 0);
    }
    return number_format($amount, 2);
}

function ledgerbook_get_purchase_receipt_counter_name($pdo) {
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

function ledgerbook_load_purchase_receipt($pdo, $id, $type = 'purchase') {
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }

    if ($type === 'return') {
        $stmt = $pdo->prepare('SELECT pr.*, s.id AS supplier_id, s.person AS supplier_name, s.contact_no FROM purchase_returns pr LEFT JOIN suppliers s ON pr.supplier_id = s.id WHERE pr.id = ?');
        $stmt->execute([$id]);
        $header = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$header) {
            return null;
        }
        $stmt = $pdo->prepare('SELECT pri.*, i.name AS item_name, i.barcode FROM purchase_return_items pri LEFT JOIN items i ON pri.item_id = i.id WHERE pri.purchase_return_id = ? ORDER BY pri.id ASC');
        $stmt->execute([$id]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $netAmount = (float) $header['total_amount'];
        $supplierId = (int) ($header['supplier_id'] ?? 0);
        $payable = ledgerbook_purchase_payable_summary($pdo, $supplierId, $netAmount, true);

        return [
            'type' => 'return',
            'title' => 'Purchase Return Receipt',
            'number_label' => 'Return No',
            'number' => $header['return_no'],
            'date' => $header['return_date'],
            'created_at' => $header['created_at'] ?? null,
            'party_label' => 'Supplier',
            'party_name' => trim($header['supplier_name'] ?? '') !== '' ? trim($header['supplier_name']) : '—',
            'party_contact' => trim($header['contact_no'] ?? ''),
            'purchase_type_label' => $supplierId > 0 ? 'A/C Purchase Return' : 'Purchase Return',
            'subtotal' => $netAmount,
            'discount_amount' => 0,
            'net_amount' => $netAmount,
            'bill_amount' => $netAmount,
            'show_payable_summary' => $payable['show'],
            'previous_payable' => $payable['previous'],
            'total_payable' => $payable['total'],
            'notes' => trim($header['notes'] ?? ''),
            'items' => $items,
        ];
    }

    $stmt = $pdo->prepare('SELECT p.*, s.id AS supplier_id, s.person AS supplier_name, s.contact_no FROM purchases p LEFT JOIN suppliers s ON p.supplier_id = s.id WHERE p.id = ?');
    $stmt->execute([$id]);
    $header = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$header) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT pi.*, i.name AS item_name, i.barcode FROM purchase_items pi LEFT JOIN items i ON pi.item_id = i.id WHERE pi.purchase_id = ? ORDER BY pi.id ASC');
    $stmt->execute([$id]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $netAmount = (float) $header['total_amount'];
    $supplierId = (int) ($header['supplier_id'] ?? 0);
    $payable = ledgerbook_purchase_payable_summary($pdo, $supplierId, $netAmount, false);

    return [
        'type' => 'purchase',
        'title' => 'Purchase Receipt',
        'number_label' => 'Bill No',
        'number' => $header['bill_no'],
        'date' => $header['purchase_date'],
        'created_at' => $header['created_at'] ?? null,
        'party_label' => 'Supplier',
        'party_name' => trim($header['supplier_name'] ?? '') !== '' ? trim($header['supplier_name']) : '—',
        'party_contact' => trim($header['contact_no'] ?? ''),
        'purchase_type_label' => $supplierId > 0 ? 'A/C Purchase' : 'Cash Purchase',
        'subtotal' => $netAmount,
        'discount_amount' => 0,
        'net_amount' => $netAmount,
        'bill_amount' => $netAmount,
        'show_payable_summary' => $payable['show'],
        'previous_payable' => $payable['previous'],
        'total_payable' => $payable['total'],
        'notes' => trim($header['notes'] ?? ''),
        'items' => $items,
    ];
}

function ledgerbook_render_purchase_receipt($receipt, $company, $autoPrint = true, $pdo = null) {
    if (!$receipt) {
        return;
    }
    $companyName = htmlspecialchars($company['title'] ?? 'Ledger Book');
    $address = htmlspecialchars($company['address'] ?? '');
    $contact = htmlspecialchars($company['contact'] ?? '');
    $logo = !empty($company['logo']) ? htmlspecialchars($company['logo']) : '';
    $backUrl = $receipt['type'] === 'return' ? 'purchase-returns.php?view=list' : 'purchases.php?view=list';
    $counterName = $pdo ? ledgerbook_get_purchase_receipt_counter_name($pdo) : '';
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

    $purchaseTypeLabel = $receipt['purchase_type_label'] ?? 'Purchase';

    $partyLine = htmlspecialchars($receipt['party_name']);
    if (!empty($receipt['party_contact'])) {
        $partyLine .= ' ' . htmlspecialchars($receipt['party_contact']);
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
        .tr-grid-head { font-weight: 700; border-bottom: 1px solid #000; }
        .tr-grid-head span { white-space: nowrap; }
        .tr-grid-item + .tr-grid-item { border-top: 1px dashed #ccc; }
        .tr-grid-total { font-weight: 700; border-top: 1px solid #000; border-bottom: 1px solid #000; }
        .g-sr { text-align: center; }
        .g-item { text-align: left; word-break: normal; overflow-wrap: break-word; line-height: 1.3; min-width: 0; }
        .g-qty { text-align: center; white-space: nowrap; }
        .g-rate, .g-dis, .g-amt { text-align: right; white-space: nowrap; }
        .g-total-lbl { grid-column: 1 / 3; text-align: left; }
        .tr-summary { margin-top: 8px; }
        .tr-sum-row { display: flex; justify-content: space-between; font-size: 11px; font-weight: 700; margin: 2px 0; }
        .tr-note { margin-top: 8px; font-size: 9.5px; text-align: center; line-height: 1.4; }
        .tr-barcode { text-align: center; margin: 8px 0 4px; }
        .tr-barcode svg { max-width: 100%; height: auto; }
        .tr-dev { text-align: center; font-size: 9px; margin-top: 6px; padding-top: 4px; border-top: 1px solid #000; letter-spacing: 0.3px; }
        @media screen { .thermal-receipt { box-shadow: 0 2px 12px rgba(0,0,0,0.12); } }
        @media print {
            @page { size: 80mm auto; margin: 2mm; }
            html, body { width: 80mm; margin: 0 !important; padding: 0 !important; background: #fff !important; }
            .header, .sidebar, .hamburger, .breadcrumb, .view-toggle,
            .receipt-toolbar, .no-print { display: none !important; }
            .main-content, .receipt-screen {
                margin: 0 !important; padding: 0 !important;
                width: 80mm !important; max-width: 80mm !important; background: #fff !important;
            }
            .thermal-receipt {
                position: static !important; width: 80mm !important; max-width: 80mm !important;
                margin: 0 auto !important; border: none !important; box-shadow: none !important;
                padding: 2mm 3mm !important; page-break-inside: avoid;
            }
            .tr-row, .tr-sum-row { display: flex !important; flex-wrap: nowrap !important; }
            .tr-grid-row { display: grid !important; grid-template-columns: var(--tr-cols) !important; }
        }
    </style>
    <div class="receipt-screen">
        <div class="receipt-toolbar no-print">
            <button type="button" class="btn btn-print-receipt" onclick="window.print()">🖨️ Print Receipt</button>
            <a href="<?php echo htmlspecialchars($backUrl); ?>" class="btn btn-back-receipt">← Back to List</a>
            <?php if ($receipt['type'] === 'purchase'): ?>
                <a href="purchases.php?view=new" class="btn btn-back-receipt" style="background:#1e40af;">+ New Purchase</a>
            <?php else: ?>
                <a href="purchase-returns.php?view=new" class="btn btn-back-receipt" style="background:#1e40af;">+ New Return</a>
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
                <span><?php echo htmlspecialchars($purchaseTypeLabel); ?></span>
            </div>
            <p class="tr-name">Supplier: <?php echo $partyLine; ?></p>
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
                    $lineRate = (float) ($line['purchase_rate'] ?? 0);
                    $lineQty = (float) ($line['quantity'] ?? 0);
                    $lineTotal = (float) ($line['total'] ?? 0);
                    ?>
                    <div class="tr-grid-row tr-grid-item">
                        <span class="g-sr"><?php echo $idx + 1; ?>-</span>
                        <span class="g-item"><?php echo htmlspecialchars($itemName !== '' ? $itemName : '—'); ?></span>
                        <span class="g-qty"><?php echo ledgerbook_rc_fmt_purchase_amount($lineQty); ?></span>
                        <span class="g-rate"><?php echo ledgerbook_rc_fmt_purchase_amount($lineRate); ?></span>
                        <span class="g-dis">0</span>
                        <span class="g-amt"><?php echo ledgerbook_rc_fmt_purchase_amount($lineTotal); ?></span>
                    </div>
                <?php endforeach; ?>
                <div class="tr-grid-row tr-grid-total">
                    <span class="g-total-lbl">Total</span>
                    <span class="g-qty"><?php echo ledgerbook_rc_fmt_purchase_amount($totalQty); ?></span>
                    <span class="g-rate">--</span>
                    <span class="g-dis"><?php echo $billDiscount > 0 ? ledgerbook_rc_fmt_purchase_amount($billDiscount) : '--'; ?></span>
                    <span class="g-amt"><?php echo ledgerbook_rc_fmt_purchase_amount($itemsSubtotal); ?></span>
                </div>
            </div>
            <div class="tr-summary">
                <?php if (!empty($receipt['show_payable_summary'])): ?>
                    <div class="tr-sum-row"><span>BillAmount :</span><span><?php echo ledgerbook_rc_fmt_purchase_amount($receipt['bill_amount']); ?></span></div>
                    <div class="tr-sum-row"><span>Old Payable :</span><span><?php echo ledgerbook_rc_fmt_purchase_amount($receipt['previous_payable']); ?></span></div>
                    <div class="tr-sum-row"><span>Total Payable :</span><span><?php echo ledgerbook_rc_fmt_purchase_amount($receipt['total_payable']); ?></span></div>
                <?php else: ?>
                    <div class="tr-sum-row"><span>BillAmount :</span><span><?php echo ledgerbook_rc_fmt_purchase_amount($receipt['net_amount']); ?></span></div>
                <?php endif; ?>
            </div>
            <?php if (!empty($receipt['notes'])): ?>
                <p class="tr-note"><?php echo nl2br(htmlspecialchars($receipt['notes'])); ?></p>
            <?php endif; ?>
            <div class="tr-barcode">
                <svg id="purchaseReceiptBarcode"></svg>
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
                JsBarcode('#purchaseReceiptBarcode', code, {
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
