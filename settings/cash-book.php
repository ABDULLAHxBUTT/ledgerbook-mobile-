<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

function getCashAccountId($pdo) {
    $stmt = $pdo->prepare("SELECT id, name, balance FROM chart_of_accounts WHERE code = ? LIMIT 1");
    $stmt->execute(['1000']);
    $cashAccount = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($cashAccount) {
        return $cashAccount;
    } else {
        $stmt = $pdo->prepare("INSERT INTO chart_of_accounts (code, name, type, balance, parent_id, status, created_at, updated_at) VALUES (?, ?, 'ASSET', 0, NULL, 'ACTIVE', NOW(), NOW())");
        $stmt->execute(['1000', 'Cash']);
        return [
            'id' => $pdo->lastInsertId(),
            'name' => 'Cash',
            'code' => '1000',
            'balance' => 0
        ];
    }
}

$cashAccount = getCashAccountId($pdo);

$startDate = isset($_GET['start_date']) ? trim($_GET['start_date']) : '';
$endDate = isset($_GET['end_date']) ? trim($_GET['end_date']) : '';

$transactions = [];
try {
    $sql = "SELECT v.*, d.name as debit_name, c.name as credit_name 
            FROM vouchers v 
            LEFT JOIN chart_of_accounts d ON v.debit_account_id = d.id 
            LEFT JOIN chart_of_accounts c ON v.credit_account_id = c.id 
            WHERE v.voucher_type IN ('CASH_RECEIPT', 'CASH_PAYMENT')";
    
    $params = [];
    if (!empty($startDate) && !empty($endDate)) {
        $sql .= " AND v.voucher_date BETWEEN ? AND ?";
        $params[] = $startDate;
        $params[] = $endDate;
    } elseif (!empty($startDate)) {
        $sql .= " AND v.voucher_date >= ?";
        $params[] = $startDate;
    } elseif (!empty($endDate)) {
        $sql .= " AND v.voucher_date <= ?";
        $params[] = $endDate;
    }
    
    $sql .= " ORDER BY v.voucher_date ASC, v.id ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    die("Error: " . $e->getMessage());
}

$runningBalance = 0;

$pageTitle = 'Cash Book';
require '../includes/header.php';
?>

<?php require '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="breadcrumb">
        <a href="<?php echo BASE_PATH; ?>/settings.php" class="breadcrumb-link">
            <span class="breadcrumb-icon">⚙️</span>
            Settings
        </a>
        <span class="breadcrumb-separator">›</span>
        <span class="breadcrumb-current">Cash Book</span>
    </div>

    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
        <h2 style="color: #333; margin: 0;">Cash Book</h2>
        <div style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); padding: 1rem 1.5rem; border-radius: 10px; color: white;">
            <div style="font-size: 0.85rem; opacity: 0.9; margin-bottom: 0.25rem;">Current Cash Balance</div>
            <div style="font-size: 1.5rem; font-weight: 800;">
                PKR <?php echo number_format($cashAccount['balance'] ?? 0, 2); ?>
            </div>
        </div>
    </div>

    <div class="form-container" style="margin-bottom: 1.5rem;">
        <h3 style="color: #333; margin-bottom: 1rem;">📅 Filter by Date</h3>
        <form method="GET" action="" style="display: flex; gap: 1rem; flex-wrap: wrap; align-items: flex-end;">
            <div class="form-group" style="margin-bottom: 0; flex: 1; min-width: 200px;">
                <label>Start Date</label>
                <input type="date" name="start_date" value="<?php echo htmlspecialchars($startDate); ?>">
            </div>
            <div class="form-group" style="margin-bottom: 0; flex: 1; min-width: 200px;">
                <label>End Date</label>
                <input type="date" name="end_date" value="<?php echo htmlspecialchars($endDate); ?>">
            </div>
            <div style="display: flex; gap: 0.5rem;">
                <button type="submit" class="btn-primary" style="width: auto; padding: 0.6rem 1.25rem;">
                    Filter
                </button>
                <a href="cash-book.php" class="btn-primary" style="width: auto; padding: 0.6rem 1.25rem; text-decoration: none; display: inline-block;">
                    Reset
                </a>
            </div>
        </form>
    </div>

    <div class="table-container">
        <h3 style="color: #333; margin-bottom: 1rem;">📋 Cash Transactions</h3>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Voucher No</th>
                    <th>Description</th>
                    <th>Debit Account</th>
                    <th>Credit Account</th>
                    <th style="text-align: right;">Receipt</th>
                    <th style="text-align: right;">Payment</th>
                    <th style="text-align: right;">Balance</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($transactions) > 0): ?>
                    <?php foreach ($transactions as $t): ?>
                        <?php
                        if ($t['voucher_type'] == 'CASH_RECEIPT') {
                            $receipt = $t['amount'];
                            $payment = 0;
                            $runningBalance += $t['amount'];
                        } else {
                            $receipt = 0;
                            $payment = $t['amount'];
                            $runningBalance -= $t['amount'];
                        }
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($t['voucher_date']); ?></td>
                            <td><strong><?php echo htmlspecialchars($t['voucher_no']); ?></strong></td>
                            <td><?php echo htmlspecialchars($t['description'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($t['debit_name'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($t['credit_name'] ?? '-'); ?></td>
                            <td style="text-align: right; color: #28a745; font-weight: 600;">
                                <?php echo $receipt > 0 ? 'PKR ' . number_format($receipt, 2) : '-'; ?>
                            </td>
                            <td style="text-align: right; color: #dc3545; font-weight: 600;">
                                <?php echo $payment > 0 ? 'PKR ' . number_format($payment, 2) : '-'; ?>
                            </td>
                            <td style="text-align: right; font-weight: 700; color: #333;">
                                PKR <?php echo number_format($runningBalance, 2); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8" class="empty-state">No cash transactions found</td>
                    </tr>
                <?php endif; ?>
            </tbody>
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
        background: #f8f9fa;
    }

    .breadcrumb {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        margin-bottom: 1rem;
        padding: 0.6rem 1rem;
        background: #e9ecef;
        border-radius: 6px;
    }

    .breadcrumb-link {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        color: #007bff;
        text-decoration: none;
        font-weight: 500;
        font-size: 0.9rem;
    }

    .breadcrumb-link:hover {
        text-decoration: underline;
    }

    .breadcrumb-icon {
        font-size: 1rem;
    }

    .breadcrumb-separator {
        color: #6c757d;
        font-size: 1.1rem;
    }

    .breadcrumb-current {
        color: #495057;
        font-weight: 600;
        font-size: 0.9rem;
    }

    .form-container {
        background: white;
        padding: 1.5rem;
        border-radius: 10px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    }

    .form-group {
        margin-bottom: 1rem;
    }

    .form-group label {
        display: block;
        color: #333;
        font-weight: 500;
        margin-bottom: 0.5rem;
        font-size: 0.9rem;
    }

    .form-group input,
    .form-group select {
        width: 100%;
        padding: 0.6rem;
        border: 1px solid #ddd;
        border-radius: 6px;
        font-size: 0.9rem;
        box-sizing: border-box;
    }

    .form-group input:focus,
    .form-group select:focus {
        outline: none;
        border-color: #007bff;
        box-shadow: 0 0 0 3px rgba(0,123,255,0.1);
    }

    .form-group input::placeholder {
        color: #999;
    }

    .btn-primary {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        border: none;
        padding: 0.75rem 1.5rem;
        border-radius: 8px;
        font-size: 0.95rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s;
        width: 100%;
    }

    .btn-primary:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
    }

    .table-container {
        background: white;
        padding: 1.5rem;
        border-radius: 10px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        margin-bottom: 1.5rem;
    }

    .data-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.9rem;
    }

    .data-table th {
        background: #f8f9fa;
        color: #333;
        padding: 0.85rem;
        text-align: left;
        font-weight: 600;
        border-bottom: 2px solid #dee2e6;
    }

    .data-table td {
        padding: 0.85rem;
        border-bottom: 1px solid #eee;
        color: #333;
    }

    .data-table tr:hover {
        background: #f8f9fa;
    }

    .empty-state {
        text-align: center;
        color: #999;
        padding: 2rem;
    }

    @media (max-width: 900px) {
        .main-content {
            padding-left: 1rem !important;
            padding-right: 1rem !important;
        }

        .data-table {
            font-size: 0.8rem;
        }

        .data-table th,
        .data-table td {
            padding: 0.6rem;
        }
    }
</style>

</body>
</html>