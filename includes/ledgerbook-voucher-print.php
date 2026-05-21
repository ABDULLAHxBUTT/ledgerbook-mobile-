<?php

function ledgerbook_get_company_for_voucher($pdo) {
    try {
        $stmt = $pdo->query('SELECT * FROM company_details ORDER BY id ASC LIMIT 1');
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: [];
    } catch (PDOException $e) {
        return [];
    }
}

function ledgerbook_voucher_print_config($voucherType) {
    $map = [
        'CASH_RECEIPT' => [
            'title' => 'CASH RECEIPT VOUCHER',
            'ref_label' => 'CR#',
            'party_side' => 'credit',
            'fund_code' => '1000',
            'fund_debit' => true,
            'back_page' => 'cash-receipt.php',
        ],
        'CASH_PAYMENT' => [
            'title' => 'CASH PAYMENT VOUCHER',
            'ref_label' => 'CP#',
            'party_side' => 'debit',
            'fund_code' => '1000',
            'fund_debit' => false,
            'back_page' => 'cash-payment.php',
        ],
        'BANK_RECEIPT' => [
            'title' => 'BANK RECEIPT VOUCHER',
            'ref_label' => 'BR#',
            'party_side' => 'credit',
            'fund_code' => '1050',
            'fund_debit' => true,
            'back_page' => 'bank-receipt.php',
        ],
        'BANK_PAYMENT' => [
            'title' => 'BANK PAYMENT VOUCHER',
            'ref_label' => 'BP#',
            'party_side' => 'debit',
            'fund_code' => '1050',
            'fund_debit' => false,
            'back_page' => 'bank-payment.php',
        ],
    ];
    return $map[$voucherType] ?? null;
}

function ledgerbook_prepare_voucher_print($pdo, $voucherNo, $voucherType, $numberToWordsCallback) {
    $config = ledgerbook_voucher_print_config($voucherType);
    if (!$config) {
        return null;
    }

    $partySide = $config['party_side'];
    if ($partySide === 'credit') {
        $sql = "SELECT v.*, p.id AS party_coa_id, p.name AS party_name, p.balance AS party_balance
            FROM vouchers v
            LEFT JOIN chart_of_accounts p ON v.credit_account_id = p.id
            WHERE v.voucher_no = ? AND v.voucher_type = ?
            ORDER BY v.id ASC";
    } else {
        $sql = "SELECT v.*, p.id AS party_coa_id, p.name AS party_name, p.balance AS party_balance
            FROM vouchers v
            LEFT JOIN chart_of_accounts p ON v.debit_account_id = p.id
            WHERE v.voucher_no = ? AND v.voucher_type = ?
            ORDER BY v.id ASC";
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$voucherNo, $voucherType]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) {
        return null;
    }

    $stmt = $pdo->prepare('SELECT id, code, name, balance FROM chart_of_accounts WHERE code = ? LIMIT 1');
    $stmt->execute([$config['fund_code']]);
    $fundAccount = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$fundAccount) {
        return null;
    }

    $lines = [];
    $totalAmount = 0.0;
    $partyBalances = [];
    foreach ($rows as $row) {
        $amt = (float) ($row['amount'] ?? 0);
        $totalAmount += $amt;
        $partyCoaId = (int) ($row['party_coa_id'] ?? 0);
        if ($partyCoaId > 0) {
            $partyBalances[$partyCoaId] = round((float) ($row['party_balance'] ?? 0), 2);
        }
        if ($partySide === 'credit') {
            $lines[] = [
                'title' => trim($row['party_name'] ?? '—'),
                'narration' => trim($row['description'] ?? ''),
                'debit' => null,
                'credit' => $amt,
            ];
        } else {
            $lines[] = [
                'title' => trim($row['party_name'] ?? '—'),
                'narration' => trim($row['description'] ?? ''),
                'debit' => $amt,
                'credit' => null,
            ];
        }
    }

    if ($config['fund_debit']) {
        $lines[] = [
            'title' => trim($fundAccount['name'] ?? 'Cash'),
            'narration' => '',
            'debit' => $totalAmount,
            'credit' => null,
        ];
    } else {
        $lines[] = [
            'title' => trim($fundAccount['name'] ?? 'Bank'),
            'narration' => '',
            'debit' => null,
            'credit' => $totalAmount,
        ];
    }

    $partyBalance = null;
    $uniquePartyIds = array_keys($partyBalances);
    if (count($uniquePartyIds) === 1) {
        $partyBalance = $partyBalances[$uniquePartyIds[0]];
    } elseif (count($uniquePartyIds) > 1) {
        $partyBalance = round(array_sum($partyBalances), 2);
    }

    $refPrefix = preg_quote($config['ref_label'], '/');
    $refPrefix = str_replace('#', '', $refPrefix);
    $shortNo = preg_replace('/^' . $refPrefix . '-?/i', '', $voucherNo);
    if ($shortNo === '') {
        $shortNo = $voucherNo;
    }

    $voucherDate = $rows[0]['voucher_date'] ?? date('Y-m-d');
    $amountWords = $numberToWordsCallback ? $numberToWordsCallback($totalAmount) : '';

    return [
        'voucher_type' => $voucherType,
        'voucher_title' => $config['title'],
        'ref_label' => $config['ref_label'],
        'back_page' => $config['back_page'],
        'voucher_no' => $voucherNo,
        'short_no' => $shortNo,
        'voucher_date' => $voucherDate,
        'voucher_date_label' => date('d-m-Y', strtotime($voucherDate)),
        'lines' => $lines,
        'total_amount' => $totalAmount,
        'amount_in_words' => strtoupper($amountWords),
        'party_balance' => $partyBalance,
    ];
}

function ledgerbook_voucher_fmt_money($amount) {
    return number_format((float) $amount, 2);
}

function ledgerbook_render_voucher_print($voucher, $company, $autoPrint = true) {
    if (!$voucher) {
        return;
    }

    $companyName = htmlspecialchars($company['title'] ?? 'Ledger Book');
    $address = htmlspecialchars($company['address'] ?? '');
    $contact = htmlspecialchars($company['contact'] ?? '');
    $logo = !empty($company['logo']) ? htmlspecialchars($company['logo']) : '';
    $backPage = htmlspecialchars($voucher['back_page'] ?? 'settings.php');
    $total = (float) $voucher['total_amount'];
    $pageTitle = htmlspecialchars($voucher['voucher_title'] ?? 'Voucher');
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> <?php echo htmlspecialchars($voucher['voucher_no']); ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #000; background: #e5e7eb; padding: 16px; }
        .crv-sheet { max-width: 820px; margin: 0 auto; background: #fff; padding: 14px 18px 20px; border: 1px solid #ccc; }
        .crv-toolbar { max-width: 820px; margin: 0 auto 12px; display: flex; gap: 8px; }
        .crv-toolbar button, .crv-toolbar a { padding: 8px 14px; font-weight: 700; border-radius: 6px; border: none; cursor: pointer; text-decoration: none; font-size: 13px; }
        .crv-btn-print { background: #111; color: #fff; }
        .crv-btn-back { background: #64748b; color: #fff; }
        .crv-header { display: flex; align-items: flex-start; gap: 12px; margin-bottom: 10px; }
        .crv-logo { width: 64px; height: 64px; border-radius: 50%; object-fit: cover; flex-shrink: 0; }
        .crv-company h1 { font-size: 18px; font-weight: 800; text-transform: uppercase; line-height: 1.2; margin-bottom: 2px; }
        .crv-company p { font-size: 11px; line-height: 1.35; }
        .crv-title { text-align: center; font-weight: 800; font-size: 14px; letter-spacing: 0.5px; border: 1px solid #000; padding: 6px 8px; margin: 8px 0 10px; }
        .crv-meta { display: flex; justify-content: space-between; align-items: flex-start; font-size: 11px; margin-bottom: 8px; gap: 12px; }
        .crv-meta-right { text-align: right; }
        .crv-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 11px; }
        .crv-table th, .crv-table td { border: 1px solid #000; padding: 5px 6px; vertical-align: top; }
        .crv-table th { font-weight: 700; text-align: center; }
        .crv-table col.c-title { width: 28%; }
        .crv-table col.c-narr { width: 34%; }
        .crv-table col.c-deb { width: 19%; }
        .crv-table col.c-cred { width: 19%; }
        .crv-table .t-left { text-align: left; }
        .crv-table .t-right { text-align: right; white-space: nowrap; }
        .crv-table tr.crv-words td { font-weight: 800; text-transform: uppercase; }
        .crv-balance-label { text-align: right; font-weight: 800; }
        .crv-sigs { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-top: 28px; font-size: 10px; text-align: center; }
        .crv-sig-line { border-top: 1px dotted #000; margin-bottom: 4px; height: 28px; }
        .crv-dev { text-align: center; font-size: 10px; margin-top: 14px; padding-top: 8px; border-top: 1px solid #000; }
        @media print {
            @page { size: A4 portrait; margin: 10mm; }
            body { background: #fff; padding: 0; }
            .crv-toolbar { display: none !important; }
            .crv-sheet { max-width: none; width: 100%; border: none; padding: 0; }
        }
    </style>
</head>
<body>
    <div class="crv-toolbar no-print">
        <button type="button" class="crv-btn-print" onclick="window.print()">Print</button>
        <a href="<?php echo $backPage; ?>" class="crv-btn-back">Back</a>
    </div>
    <div class="crv-sheet" id="printVoucher">
        <header class="crv-header">
            <?php if ($logo): ?>
                <img src="<?php echo BASE_PATH; ?>/<?php echo $logo; ?>" alt="" class="crv-logo">
            <?php endif; ?>
            <div class="crv-company">
                <h1><?php echo $companyName; ?></h1>
                <?php if ($address): ?><p><?php echo $address; ?></p><?php endif; ?>
                <?php if ($contact): ?><p><?php echo $contact; ?></p><?php endif; ?>
            </div>
        </header>
        <div class="crv-title"><?php echo $pageTitle; ?></div>
        <div class="crv-meta">
            <div><strong>Voucher No.</strong> <?php echo htmlspecialchars($voucher['voucher_no']); ?></div>
            <div class="crv-meta-right">
                <div><strong><?php echo htmlspecialchars($voucher['ref_label']); ?></strong> <?php echo htmlspecialchars($voucher['short_no']); ?></div>
                <div><strong>Date.</strong> <?php echo htmlspecialchars($voucher['voucher_date_label']); ?></div>
            </div>
        </div>
        <table class="crv-table">
            <colgroup>
                <col class="c-title"><col class="c-narr"><col class="c-deb"><col class="c-cred">
            </colgroup>
            <thead>
                <tr>
                    <th class="t-left">TITLE</th>
                    <th class="t-left">NARRATION</th>
                    <th class="t-right">DEBIT (PKR)</th>
                    <th class="t-right">CREDIT (PKR)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($voucher['lines'] as $line): ?>
                    <tr>
                        <td class="t-left"><?php echo htmlspecialchars($line['title']); ?></td>
                        <td class="t-left"><?php echo htmlspecialchars($line['narration']); ?></td>
                        <td class="t-right"><?php echo $line['debit'] !== null ? ledgerbook_voucher_fmt_money($line['debit']) : ''; ?></td>
                        <td class="t-right"><?php echo $line['credit'] !== null ? ledgerbook_voucher_fmt_money($line['credit']) : ''; ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="crv-words">
                    <td colspan="2" class="t-left"><?php echo htmlspecialchars($voucher['amount_in_words']); ?></td>
                    <td class="t-right"><?php echo ledgerbook_voucher_fmt_money($total); ?></td>
                    <td class="t-right"><?php echo ledgerbook_voucher_fmt_money($total); ?></td>
                </tr>
                <tr>
                    <td class="t-left"></td>
                    <td class="crv-balance-label">BALANCE</td>
                    <td class="t-right"><?php echo $voucher['party_balance'] !== null ? ledgerbook_voucher_fmt_money($voucher['party_balance']) : '—'; ?></td>
                    <td class="t-right"></td>
                </tr>
            </tbody>
        </table>
        <div class="crv-sigs">
            <div><div class="crv-sig-line"></div>Prepared By</div>
            <div><div class="crv-sig-line"></div>Checked By</div>
            <div><div class="crv-sig-line"></div>Approved By</div>
            <div><div class="crv-sig-line"></div>Received By</div>
        </div>
        <p class="crv-dev">developed by sulanzabooks</p>
    </div>
    <?php if ($autoPrint): ?>
    <script>window.addEventListener('load', function() { setTimeout(function() { window.print(); }, 400); });</script>
    <?php endif; ?>
</body>
</html>
    <?php
}

function ledgerbook_prepare_cash_receipt_voucher_print($pdo, $voucherNo, $numberToWordsCallback) {
    return ledgerbook_prepare_voucher_print($pdo, $voucherNo, 'CASH_RECEIPT', $numberToWordsCallback);
}

function ledgerbook_render_cash_receipt_voucher_print($voucher, $company, $autoPrint = true) {
    ledgerbook_render_voucher_print($voucher, $company, $autoPrint);
}

function ledgerbook_crv_fmt_money($amount) {
    return ledgerbook_voucher_fmt_money($amount);
}
