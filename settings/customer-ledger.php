<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$customerId = isset($_GET['id']) ? $_GET['id'] : null;
if (!$customerId) {
    header('Location: customer-management.php');
    exit;
}

$customer = null;
try {
    $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
    $stmt->execute([$customerId]);
    $customer = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$customer) {
        header('Location: customer-management.php');
        exit;
    }
    
    $accountCode = '1' . str_pad($customerId, 4, '0', STR_PAD_LEFT);
    $stmt = $pdo->prepare("SELECT * FROM chart_of_accounts WHERE code = ? AND type = 'ASSET' LIMIT 1");
    $stmt->execute([$accountCode]);
    $customerAccount = $stmt->fetch(PDO::FETCH_ASSOC);
    $remainingBalance = $customerAccount ? $customerAccount['balance'] : 0;
    $customerAccountId = $customerAccount['id'];
    
    $ledgerEntries = [];
    
    $sales = [];
    $stmt = $pdo->prepare("SELECT * FROM sales WHERE customer_id = ? ORDER BY sale_date ASC");
    $stmt->execute([$customerId]);
    $sales = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($sales as $sale) {
        $stmt = $pdo->prepare("SELECT si.*, i.name as item_name FROM sale_items si LEFT JOIN items i ON si.item_id = i.id WHERE si.sale_id = ?");
        $stmt->execute([$sale['id']]);
        $saleItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $itemParts = [];
        $lineSubtotal = 0;
        foreach ($saleItems as $item) {
            $lineAmount = (float) $item['quantity'] * (float) $item['sale_rate'];
            $lineSubtotal += $lineAmount;
            $imeiPart = !empty(trim($item['imei'] ?? '')) ? ' IMEI: ' . trim($item['imei']) : '';
            $itemParts[] = ($item['item_name'] ?? 'Item') . ' (' . $item['quantity'] . ' @ ' . number_format($item['sale_rate'], 2) . ')' . $imeiPart;
        }

        $saleType = strtoupper(trim($sale['sale_type'] ?? 'CREDIT'));
        $netAmount = (float) ($sale['net_amount'] ?? $lineSubtotal);
        $billLabel = !empty($sale['bill_no']) ? $sale['bill_no'] . ' — ' : '';

        $ledgerEntries[] = [
            'date' => $sale['sale_date'],
            'type' => 'Sale (' . $saleType . ')',
            'description' => $billLabel . implode('; ', $itemParts),
            'debit' => $netAmount,
            'credit' => 0,
            'entry_kind' => 'sale',
        ];
    }

    $saleReturns = [];
    $stmt = $pdo->prepare("SELECT * FROM sale_returns WHERE customer_id = ? ORDER BY return_date ASC");
    $stmt->execute([$customerId]);
    $saleReturns = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($saleReturns as $saleReturn) {
        $stmt = $pdo->prepare("SELECT sri.*, i.name as item_name FROM sale_return_items sri LEFT JOIN items i ON sri.item_id = i.id WHERE sri.sale_return_id = ?");
        $stmt->execute([$saleReturn['id']]);
        $saleReturnItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $itemParts = [];
        $lineSubtotal = 0;
        foreach ($saleReturnItems as $item) {
            $lineAmount = (float) $item['quantity'] * (float) $item['sale_rate'];
            $lineSubtotal += $lineAmount;
            $imeiPart = !empty(trim($item['imei'] ?? '')) ? ' IMEI: ' . trim($item['imei']) : '';
            $itemParts[] = ($item['item_name'] ?? 'Item') . ' (' . $item['quantity'] . ' @ ' . number_format($item['sale_rate'], 2) . ')' . $imeiPart;
        }

        $returnType = strtoupper(trim($saleReturn['sale_type'] ?? 'CREDIT'));
        $returnTotal = (float) ($saleReturn['total_amount'] ?? $lineSubtotal);
        $returnLabel = !empty($saleReturn['return_no']) ? $saleReturn['return_no'] . ' — ' : '';

        $ledgerEntries[] = [
            'date' => $saleReturn['return_date'],
            'type' => 'Sale Return (' . $returnType . ')',
            'description' => $returnLabel . implode('; ', $itemParts),
            'debit' => 0,
            'credit' => $returnTotal,
            'entry_kind' => 'sale_return',
        ];
    }
    
    $payments = [];
    $stmt = $pdo->prepare("SELECT t.*, d.name as debit_name, c.name as credit_name FROM transactions t LEFT JOIN chart_of_accounts d ON t.debit_account_id = d.id LEFT JOIN chart_of_accounts c ON t.credit_account_id = c.id WHERE t.debit_account_id = ? OR t.credit_account_id = ? ORDER BY t.transaction_date ASC");
    $stmt->execute([$customerAccountId, $customerAccountId]);
    $allTransactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($allTransactions as $trans) {
        $desc = $trans['description'] ?? '';
        if (strpos($desc, 'Sale -') !== false) {
            continue;
        }
        if (stripos($desc, 'Sale Return') !== false) {
            continue;
        }
        if (stripos($desc, 'Cost of Goods') !== false) {
            continue;
        }

        $isPaymentReceived = ((int) $trans['credit_account_id'] === (int) $customerAccountId);
        $isPaymentMade = ((int) $trans['debit_account_id'] === (int) $customerAccountId
            && stripos($desc, 'Customer Payment Voucher - Payment') !== false);

        if ($isPaymentReceived) {
            $ledgerEntries[] = [
                'date' => $trans['transaction_date'],
                'type' => 'Payment Received',
                'description' => $desc ?: 'Payment received from customer',
                'debit' => 0,
                'credit' => (float) $trans['amount'],
                'entry_kind' => 'payment',
            ];
        } elseif ($isPaymentMade) {
            $ledgerEntries[] = [
                'date' => $trans['transaction_date'],
                'type' => 'Payment Made',
                'description' => $desc ?: 'Payment made to customer',
                'debit' => (float) $trans['amount'],
                'credit' => 0,
                'entry_kind' => 'payment_out',
            ];
        }
    }

    usort($ledgerEntries, function ($a, $b) {
        $cmp = strcmp($a['date'], $b['date']);
        if ($cmp !== 0) {
            return $cmp;
        }
        $order = ['sale' => 1, 'sale_return' => 2, 'payment' => 3, 'payment_out' => 4];
        return ($order[$a['entry_kind'] ?? ''] ?? 9) <=> ($order[$b['entry_kind'] ?? ''] ?? 9);
    });

    $runningBalance = 0;
    foreach ($ledgerEntries as &$entry) {
        if (($entry['entry_kind'] ?? '') === 'sale' || ($entry['entry_kind'] ?? '') === 'payment_out') {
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

$customerName = trim(($customer['title'] ?? '') . ' ' . ($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? ''));
$pageTitle = 'Customer Ledger - ' . $customerName;
require '../includes/header.php';
?>

<?php require '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="ledger-header">
        <a href="customer-management.php" class="btn-back">← Back to Customers</a>
        <div class="header-right">
            <h1>Customer Ledger: <?php echo htmlspecialchars($customerName); ?></h1>
            <div class="contact-info">
                <?php if (!empty($customer['contact_no'])): ?>
                    <span>Contact: <?php echo htmlspecialchars($customer['contact_no']); ?></span>
                <?php endif; ?>
                <span>Balance: <span style="color: <?php echo $remainingBalance > 0 ? '#28a745' : '#6c757d'; ?>; font-weight: 700;">PKR <?php echo number_format($remainingBalance, 2); ?></span></span>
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
                    <th>DEBIT (SALE)</th>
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
                                <span class="type-badge <?php
                                    echo ($entry['entry_kind'] ?? '') === 'sale_return' ? 'return' : (($entry['entry_kind'] ?? '') === 'sale' ? 'sale' : 'payment');
                                ?>">
                                    <?php echo htmlspecialchars($entry['type']); ?>
                                </span>
                            </td>
                            <td class="amount debit"><?php echo $entry['debit'] > 0 ? 'PKR ' . number_format($entry['debit'], 2) : '-'; ?></td>
                            <td class="amount credit"><?php echo $entry['credit'] > 0 ? 'PKR ' . number_format($entry['credit'], 2) : '-'; ?></td>
                            <td class="amount balance" style="color: <?php echo $entry['balance'] > 0 ? '#28a745' : '#6c757d'; ?>">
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
                    <td class="amount final-balance" style="color: <?php echo $remainingBalance > 0 ? '#28a745' : '#6c757d'; ?>">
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

    .type-badge.sale {
        background: #fff3cd;
        color: #856404;
    }

    .type-badge.payment {
        background: #d4edda;
        color: #155724;
    }
    
    .type-badge.return {
        background: #ffe6e6;
        color: #dc3545;
    }

    .amount {
        font-weight: 700;
        text-align: right;
    }

    .amount.debit {
        color: #28a745;
    }

    .amount.credit {
        color: #dc3545;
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
