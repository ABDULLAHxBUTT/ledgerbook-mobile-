<?php
session_start();
require '../config.php';
require_once __DIR__ . '/../includes/customer-payment-voucher.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$supplierId = isset($_GET['id']) ? $_GET['id'] : null;
if (!$supplierId) {
    header('Location: supplier-management.php');
    exit;
}

$supplier = null;
try {
    $stmt = $pdo->prepare("SELECT * FROM suppliers WHERE id = ?");
    $stmt->execute([$supplierId]);
    $supplier = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$supplier) {
        header('Location: supplier-management.php');
        exit;
    }
    
    $accountCode = '2' . str_pad($supplierId, 4, '0', STR_PAD_LEFT);
    $stmt = $pdo->prepare("SELECT * FROM chart_of_accounts WHERE code = ? AND type = 'LIABILITY' LIMIT 1");
    $stmt->execute([$accountCode]);
    $supplierAccount = $stmt->fetch(PDO::FETCH_ASSOC);
    $remainingBalance = $supplierAccount ? $supplierAccount['balance'] : 0;
    $supplierAccountId = $supplierAccount['id'];
    
    $ledgerEntries = [];
    $linkedTxIds = [];

    $purchases = [];
    $stmt = $pdo->prepare("SELECT * FROM purchases WHERE supplier_id = ? ORDER BY purchase_date ASC");
    $stmt->execute([$supplierId]);
    $purchases = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($purchases as $purchase) {
        $stmt = $pdo->prepare("SELECT pi.*, i.name as item_name FROM purchase_items pi LEFT JOIN items i ON pi.item_id = i.id WHERE pi.purchase_id = ?");
        $stmt->execute([$purchase['id']]);
        $purchaseItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $itemParts = [];
        $lineSubtotal = 0.0;
        foreach ($purchaseItems as $item) {
            $lineAmount = (float) $item['quantity'] * (float) $item['purchase_rate'];
            $lineSubtotal += $lineAmount;
            $itemParts[] = ($item['item_name'] ?? 'Item') . ' (' . $item['quantity'] . ' @ ' . number_format($item['purchase_rate'], 2) . ')';
        }

        $billLabel = !empty($purchase['bill_no']) ? $purchase['bill_no'] . ' — ' : '';
        $ledgerEntries[] = [
            'date' => $purchase['purchase_date'],
            'type' => 'Purchase (Credit)',
            'description' => $billLabel . implode('; ', $itemParts),
            'debit' => (float) ($purchase['total_amount'] ?? $lineSubtotal),
            'credit' => 0,
            'entry_kind' => 'purchase',
        ];
    }

    $purchaseReturns = [];
    $stmt = $pdo->prepare("SELECT * FROM purchase_returns WHERE supplier_id = ? ORDER BY return_date ASC");
    $stmt->execute([$supplierId]);
    $purchaseReturns = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($purchaseReturns as $purchaseReturn) {
        $stmt = $pdo->prepare("SELECT pri.*, i.name as item_name FROM purchase_return_items pri LEFT JOIN items i ON pri.item_id = i.id WHERE pri.purchase_return_id = ?");
        $stmt->execute([$purchaseReturn['id']]);
        $returnItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $itemParts = [];
        $lineSubtotal = 0.0;
        foreach ($returnItems as $item) {
            $lineAmount = (float) $item['quantity'] * (float) $item['purchase_rate'];
            $lineSubtotal += $lineAmount;
            $itemParts[] = ($item['item_name'] ?? 'Item') . ' (' . $item['quantity'] . ' @ ' . number_format($item['purchase_rate'], 2) . ')';
        }

        $returnLabel = !empty($purchaseReturn['return_no']) ? $purchaseReturn['return_no'] . ' — ' : '';
        $ledgerEntries[] = [
            'date' => $purchaseReturn['return_date'],
            'type' => 'Purchase Return',
            'description' => $returnLabel . implode('; ', $itemParts),
            'debit' => 0,
            'credit' => (float) ($purchaseReturn['total_amount'] ?? $lineSubtotal),
            'entry_kind' => 'purchase_return',
        ];
    }

    ledgerbook_ensure_customer_payment_vouchers_table($pdo);
    $vStmt = $pdo->prepare("
        SELECT v.voucher_no, v.voucher_date, v.amount, v.transaction_id, v.notes,
               p.bill_no
        FROM customer_payment_vouchers v
        LEFT JOIN purchases p ON v.purchase_id = p.id
        WHERE v.supplier_id = ? AND v.entry_type = 'SUPPLIER_PAYMENT'
        ORDER BY v.voucher_date ASC, v.id ASC
    ");
    $vStmt->execute([$supplierId]);
    foreach ($vStmt->fetchAll(PDO::FETCH_ASSOC) as $v) {
        $txId = (int) ($v['transaction_id'] ?? 0);
        if ($txId > 0) {
            $linkedTxIds[$txId] = true;
        }
        $desc = $v['voucher_no'];
        if (!empty($v['bill_no'])) {
            $desc .= ' — Bill ' . $v['bill_no'];
        }
        if (!empty($v['notes'])) {
            $desc .= ' — ' . $v['notes'];
        }
        $ledgerEntries[] = [
            'date' => $v['voucher_date'],
            'type' => 'Payment',
            'description' => $desc,
            'debit' => 0,
            'credit' => (float) $v['amount'],
            'entry_kind' => 'payment',
        ];
    }

    if ($supplierAccountId) {
        $stmt = $pdo->prepare("
            SELECT t.*, d.code AS debit_code, c.code AS credit_code
            FROM transactions t
            LEFT JOIN chart_of_accounts d ON t.debit_account_id = d.id
            LEFT JOIN chart_of_accounts c ON t.credit_account_id = c.id
            WHERE t.debit_account_id = ? OR t.credit_account_id = ?
            ORDER BY t.transaction_date ASC, t.id ASC
        ");
        $stmt->execute([$supplierAccountId, $supplierAccountId]);
        $allTransactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($allTransactions as $trans) {
            $txId = (int) ($trans['id'] ?? 0);
            if ($txId > 0 && isset($linkedTxIds[$txId])) {
                continue;
            }

            $desc = trim($trans['description'] ?? '');
            if (stripos($desc, 'Purchase - Bill') !== false) {
                continue;
            }
            if (stripos($desc, 'Purchase Return') !== false) {
                continue;
            }

            $supplierDebit = ((int) $trans['debit_account_id'] === (int) $supplierAccountId);
            $supplierCredit = ((int) $trans['credit_account_id'] === (int) $supplierAccountId);

            if ($supplierDebit && !$supplierCredit) {
                $ledgerEntries[] = [
                    'date' => $trans['transaction_date'],
                    'type' => 'Payment',
                    'description' => $desc !== '' ? $desc : 'Payment to supplier',
                    'debit' => 0,
                    'credit' => (float) $trans['amount'],
                    'entry_kind' => 'payment',
                ];
            }
        }
    }

    usort($ledgerEntries, function ($a, $b) {
        $cmp = strcmp($a['date'], $b['date']);
        if ($cmp !== 0) {
            return $cmp;
        }
        $order = ['purchase' => 1, 'purchase_return' => 2, 'payment' => 3];
        return ($order[$a['entry_kind'] ?? ''] ?? 9) <=> ($order[$b['entry_kind'] ?? ''] ?? 9);
    });

    $runningBalance = 0.0;
    foreach ($ledgerEntries as &$entry) {
        if (($entry['entry_kind'] ?? '') === 'purchase') {
            $runningBalance += (float) $entry['debit'];
        } else {
            $runningBalance -= (float) $entry['credit'];
        }
        $entry['balance'] = $runningBalance;
    }
    unset($entry);
    
} catch(PDOException $e) {
    die("Error: " . $e->getMessage());
}

$pageTitle = 'Supplier Ledger - ' . ($supplier['person'] ?? 'Supplier');
require '../includes/header.php';
?>

<?php require '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="ledger-header">
        <a href="supplier-management.php" class="btn-back">← Back to Suppliers</a>
        <div class="header-right">
            <h1>Supplier Ledger: <?php echo htmlspecialchars($supplier['person'] ?? 'Supplier'); ?></h1>
            <div class="contact-info">
                <?php if (!empty($supplier['contact_no'])): ?>
                    <span>Contact: <?php echo htmlspecialchars($supplier['contact_no']); ?></span>
                <?php endif; ?>
                <span>Balance: <span style="color: <?php echo $remainingBalance > 0 ? '#dc3545' : '#28a745'; ?>; font-weight: 700;">PKR <?php echo number_format($remainingBalance, 2); ?></span></span>
            </div>
        </div>
        <button class="btn-print" onclick="window.print()">🖨️ Print Ledger</button>
    </div>

    <div class="ledger-table-container">
        <table class="ledger-table">
            <thead>
                <tr>
                    <th>DATE</th>
                    <th>DESCRIPTION</th>
                    <th>TYPE</th>
                    <th>DEBIT (PURCHASE)</th>
                    <th>CREDIT (PAYMENT)</th>
                    <th>RUNNING BALANCE</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($ledgerEntries) > 0): ?>
                    <?php foreach ($ledgerEntries as $entry): ?>
                        <tr>
                            <td><?php echo date('d-m-Y', strtotime($entry['date'])); ?></td>
                            <td class="description-cell"><?php echo htmlspecialchars($entry['description']); ?></td>
                            <td>
                                <?php
                                $badgeClass = 'payment';
                                if (($entry['entry_kind'] ?? '') === 'purchase') {
                                    $badgeClass = 'purchase';
                                } elseif (($entry['entry_kind'] ?? '') === 'purchase_return') {
                                    $badgeClass = 'return';
                                }
                                ?>
                                <span class="type-badge <?php echo $badgeClass; ?>">
                                    <?php echo htmlspecialchars($entry['type']); ?>
                                </span>
                            </td>
                            <td class="amount debit"><?php echo $entry['debit'] > 0 ? 'PKR ' . number_format($entry['debit'], 2) : '-'; ?></td>
                            <td class="amount credit"><?php echo $entry['credit'] > 0 ? 'PKR ' . number_format($entry['credit'], 2) : '-'; ?></td>
                            <td class="amount balance" style="color: <?php echo $entry['balance'] > 0 ? '#dc3545' : '#28a745'; ?>">
                                PKR <?php echo number_format($entry['balance'], 2); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="empty-message">No ledger entries found</td>
                    </tr>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr class="footer-row">
                    <td colspan="5"><strong>Final Outstanding Balance:</strong></td>
                    <td class="amount final-balance" style="color: <?php echo $remainingBalance > 0 ? '#dc3545' : '#28a745'; ?>">
                        <strong>PKR <?php echo number_format($remainingBalance, 2); ?></strong>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<style>
    .main-content {
        padding-top: 70px;
        padding-left: 1.5rem;
        padding-right: 1.5rem;
        padding-bottom: 1.5rem;
        min-height: 100vh;
        background: #f5f7fa;
    }

    .ledger-header {
        background: white;
        padding: 1.5rem;
        border-radius: 12px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        margin-bottom: 1.5rem;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 1rem;
    }

    .btn-back {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.6rem 1.25rem;
        background: #6c757d;
        color: white;
        text-decoration: none;
        border-radius: 8px;
        font-size: 0.9rem;
        font-weight: 600;
    }

    .btn-back:hover {
        background: #545b62;
    }

    .header-right h1 {
        margin: 0 0 0.5rem 0;
        color: #1a202c;
        font-size: 1.75rem;
    }

    .contact-info {
        display: flex;
        gap: 1.5rem;
        color: #4a5568;
        font-size: 0.9rem;
    }

    .btn-print {
        padding: 0.6rem 1.25rem;
        background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
        color: white;
        border: none;
        border-radius: 8px;
        font-size: 0.9rem;
        font-weight: 600;
        cursor: pointer;
    }

    .btn-print:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0, 123, 255, 0.4);
    }

    .ledger-table-container {
        background: white;
        padding: 1rem;
        border-radius: 12px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        overflow-x: auto;
    }

    .ledger-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.9rem;
    }

    .ledger-table th,
    .ledger-table td {
        padding: 1rem;
        text-align: left;
        border-bottom: 1px solid #e2e8f0;
    }

    .ledger-table th {
        background: #f7fafc;
        font-weight: 700;
        color: #4a5568;
        text-transform: uppercase;
        font-size: 0.8rem;
        letter-spacing: 0.5px;
    }

    .ledger-table tbody tr:hover {
        background: #f7fafc;
    }

    .description-cell {
        font-weight: 600;
        color: #1a202c;
    }

    .type-badge {
        display: inline-block;
        padding: 0.35rem 0.85rem;
        border-radius: 20px;
        font-size: 0.8rem;
        font-weight: 700;
    }

    .type-badge.purchase {
        background: #e6f2ff;
        color: #0066cc;
    }

    .type-badge.payment {
        background: #e6f9f0;
        color: #00994d;
    }

    .type-badge.return {
        background: #fef3c7;
        color: #b45309;
    }

    .amount {
        font-weight: 700;
        text-align: right;
    }

    .amount.debit {
        color: #dc3545;
    }

    .amount.credit {
        color: #28a745;
    }

    .amount.balance {
        font-size: 1rem;
    }

    .footer-row {
        background: #f7fafc;
        font-size: 1.05rem;
    }

    .footer-row td {
        padding-top: 1.25rem;
        padding-bottom: 1.25rem;
        border-bottom: none;
    }

    .final-balance {
        font-size: 1.1rem;
    }

    .empty-message {
        text-align: center;
        color: #999;
        padding: 4rem 2rem;
    }

    @media print {
        .btn-back,
        .btn-print,
        .sidebar,
        .hamburger,
        header {
            display: none !important;
        }
        .main-content {
            padding: 0 !important;
            background: white !important;
        }
    }
</style>

</body>
</html>
