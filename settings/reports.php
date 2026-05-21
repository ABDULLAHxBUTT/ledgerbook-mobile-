<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$accounts = [];
try {
    $stmt = $pdo->query("SELECT * FROM chart_of_accounts WHERE status = 'ACTIVE' ORDER BY code ASC");
    $accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {}

$today = date('Y-m-d');
$dateRangePreset = isset($_GET['date_range']) ? $_GET['date_range'] : 'custom';
$startDate = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$endDate = isset($_GET['end_date']) ? $_GET['end_date'] : $today;
$selectedAccountId = isset($_GET['account_id']) ? $_GET['account_id'] : '';
$searchAccount = isset($_GET['search_account']) ? $_GET['search_account'] : '';
$generateReport = isset($_GET['generate_report']) ? true : false;

if ($dateRangePreset == 'today') {
    $startDate = $today;
    $endDate = $today;
} elseif ($dateRangePreset == 'this_week') {
    $startDate = date('Y-m-d', strtotime('monday this week'));
    $endDate = date('Y-m-d', strtotime('sunday this week'));
} elseif ($dateRangePreset == 'this_month') {
    $startDate = date('Y-m-01');
    $endDate = date('Y-m-t');
} elseif ($dateRangePreset == 'last_month') {
    $startDate = date('Y-m-01', strtotime('last month'));
    $endDate = date('Y-m-t', strtotime('last month'));
} elseif ($dateRangePreset == 'this_year') {
    $startDate = date('Y-01-01');
    $endDate = date('Y-12-31');
}

$reportData = [];
$selectedAccountName = '';
$runningBalance = 0;

if ($generateReport && !empty($selectedAccountId)) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM chart_of_accounts WHERE id = ?");
        $stmt->execute([$selectedAccountId]);
        $selectedAccount = $stmt->fetch(PDO::FETCH_ASSOC);
        $selectedAccountName = $selectedAccount['name'];
        
        $sql = "SELECT t.*, d.name as debit_name, c.name as credit_name 
                FROM transactions t 
                LEFT JOIN chart_of_accounts d ON t.debit_account_id = d.id 
                LEFT JOIN chart_of_accounts c ON t.credit_account_id = c.id 
                WHERE (t.debit_account_id = ? OR t.credit_account_id = ?)
                AND t.transaction_date >= ? AND t.transaction_date <= ?
                ORDER BY t.transaction_date ASC, t.id ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$selectedAccountId, $selectedAccountId, $startDate, $endDate]);
        $reportData = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $runningBalance = 0;
        foreach ($reportData as &$row) {
            if ($row['debit_account_id'] == $selectedAccountId) {
                $runningBalance += $row['amount'];
                $row['display_amount'] = '+PKR ' . number_format($row['amount'], 2);
                $row['row_class'] = 'debit-row';
            } else {
                $runningBalance -= $row['amount'];
                $row['display_amount'] = '-PKR ' . number_format($row['amount'], 2);
                $row['row_class'] = 'credit-row';
            }
            $row['balance'] = 'PKR ' . number_format($runningBalance, 2);
        }
    } catch(PDOException $e) {}
}

$pageTitle = 'Account Reports';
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
        <span class="breadcrumb-current">Account Reports</span>
    </div>

    <div class="accounting-nav">
        <a href="<?php echo BASE_PATH; ?>/settings.php" class="accounting-nav-btn">⚙️ Settings</a>
        <a href="<?php echo BASE_PATH; ?>/settings/accounting-dashboard.php" class="accounting-nav-btn">📊 Dashboard</a>
        <a href="<?php echo BASE_PATH; ?>/settings/transactions.php" class="accounting-nav-btn">📋 Transactions</a>
        <a href="<?php echo BASE_PATH; ?>/settings/bulk-entry.php" class="accounting-nav-btn">📦 Bulk Entry</a>
        <a href="<?php echo BASE_PATH; ?>/settings/reports.php" class="accounting-nav-btn active">📈 Reports</a>
        <a href="<?php echo BASE_PATH; ?>/settings/chartofaccounts.php" class="accounting-nav-btn">📊 Chart of Accounts</a>
    </div>

    <div class="reports-container">
        <h1 class="reports-title">Account Reports</h1>
        
        <form method="GET" class="reports-filter-form">
            <div class="filter-row full-width">
                <div class="filter-field full-width">
                    <label>Date Range</label>
                    <select name="date_range" class="filter-select" id="dateRangeSelect">
                        <option value="custom" <?php echo $dateRangePreset == 'custom' ? 'selected' : ''; ?>>Custom Range</option>
                        <option value="today" <?php echo $dateRangePreset == 'today' ? 'selected' : ''; ?>>Today</option>
                        <option value="this_week" <?php echo $dateRangePreset == 'this_week' ? 'selected' : ''; ?>>This Week</option>
                        <option value="this_month" <?php echo $dateRangePreset == 'this_month' ? 'selected' : ''; ?>>This Month</option>
                        <option value="last_month" <?php echo $dateRangePreset == 'last_month' ? 'selected' : ''; ?>>Last Month</option>
                        <option value="this_year" <?php echo $dateRangePreset == 'this_year' ? 'selected' : ''; ?>>This Year</option>
                    </select>
                </div>
            </div>
            
            <div class="filter-row">
                <div class="filter-field">
                    <label>From Date</label>
                    <input type="date" name="start_date" value="<?php echo htmlspecialchars($startDate); ?>" class="filter-input" required>
                </div>
                <div class="filter-field">
                    <label>To Date</label>
                    <input type="date" name="end_date" value="<?php echo htmlspecialchars($endDate); ?>" class="filter-input" required>
                </div>
            </div>
            
            <div class="filter-row full-width">
                <div class="filter-field full-width">
                    <label>Search Account (Optional)</label>
                    <input type="text" name="search_account" placeholder="Search by account name or code..." value="<?php echo htmlspecialchars($searchAccount); ?>" class="filter-input" id="searchAccountInput">
                </div>
            </div>
            
            <div class="filter-row">
                <div class="filter-field">
                    <label>Account</label>
                    <select name="account_id" class="filter-select" id="accountSelect" required>
                        <option value="">Select Account</option>
                        <?php foreach ($accounts as $acc): ?>
                            <option value="<?php echo $acc['id']; ?>" 
                                    data-name="<?php echo htmlspecialchars(strtolower($acc['name'])); ?>"
                                    data-code="<?php echo htmlspecialchars(strtolower($acc['code'])); ?>"
                                    <?php echo $selectedAccountId == $acc['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($acc['code'] . ' - ' . $acc['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            
            <div class="button-row">
                <button type="submit" name="generate_report" value="1" class="btn-generate">📈 Generate Report</button>
                <button type="button" class="btn-pdf">📄 Export PDF</button>
                <button type="button" class="btn-print" onclick="window.print()">🖨️ Print Report</button>
            </div>
        </form>

        <?php if ($generateReport && count($reportData) > 0): ?>
            <div class="report-display" id="reportDisplay">
                <div class="report-header">
                    <h2 class="report-account-title"><?php echo htmlspecialchars($selectedAccountName); ?> - Account Report</h2>
                    <p class="report-date-range">
                        <?php echo date('M d, Y', strtotime($startDate)); ?> - <?php echo date('M d, Y', strtotime($endDate)); ?>
                    </p>
                </div>
                
                <div class="table-wrapper">
                    <table class="report-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Description</th>
                                <th>Debit Account</th>
                                <th>Credit Account</th>
                                <th>Amount</th>
                                <th>Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reportData as $row): ?>
                                <tr class="<?php echo $row['row_class']; ?>">
                                    <td><?php echo date('M d, Y', strtotime($row['transaction_date'])); ?></td>
                                    <td><?php echo htmlspecialchars($row['description']); ?></td>
                                    <td><?php echo htmlspecialchars($row['debit_name']); ?></td>
                                    <td><?php echo htmlspecialchars($row['credit_name']); ?></td>
                                    <td><?php echo $row['display_amount']; ?></td>
                                    <td class="balance-cell"><?php echo $row['balance']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php elseif ($generateReport): ?>
            <div class="no-data-message">
                <p>No transactions found for this account and date range.</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>
    * {
        box-sizing: border-box;
    }

    html, body {
        overflow-x: hidden;
    }

    .main-content {
        padding-top: 70px;
        padding-left: 1.5rem;
        padding-right: 1.5rem;
        padding-bottom: 1.5rem;
        min-height: 100vh;
        background: linear-gradient(135deg, #1a2332 0%, #0f172a 100%);
    }

    .breadcrumb {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        margin-bottom: 1rem;
        padding: 0.6rem 1rem;
        background: rgba(255,255,255,0.1);
        border-radius: 6px;
    }

    .breadcrumb-link {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        color: #60a5fa;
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
        color: #94a3b8;
        font-size: 1.1rem;
    }

    .breadcrumb-current {
        color: #e2e8f0;
        font-weight: 600;
        font-size: 0.9rem;
    }

    .accounting-nav {
        display: flex;
        gap: 0.5rem;
        flex-wrap: wrap;
        margin-bottom: 1.5rem;
        padding: 0.75rem;
        background: rgba(255,255,255,0.05);
        border-radius: 8px;
        border: 1px solid rgba(255,255,255,0.1);
    }

    .accounting-nav-btn {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.5rem 0.9rem;
        background: rgba(255,255,255,0.08);
        color: #cbd5e1;
        text-decoration: none;
        border-radius: 6px;
        font-size: 0.85rem;
        font-weight: 500;
        transition: all 0.2s;
        white-space: nowrap;
    }

    .accounting-nav-btn:hover {
        background: rgba(255,255,255,0.15);
        color: #f1f5f9;
    }

    .accounting-nav-btn.active {
        background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
        color: white;
        font-weight: 600;
    }

    .reports-container {
        max-width: 1400px;
    }

    .reports-title {
        color: #f8fafc !important;
        font-size: 2rem;
        margin-bottom: 1.5rem;
    }

    .reports-filter-form {
        background: rgba(255,255,255,0.05);
        border: 1px solid rgba(255,255,255,0.1);
        border-radius: 12px;
        padding: 1.5rem;
        margin-bottom: 1.5rem;
    }

    .filter-row {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 1rem;
        margin-bottom: 1rem;
    }

    .filter-row.full-width {
        grid-template-columns: 1fr;
    }

    .filter-field.full-width {
        grid-column: 1 / -1;
    }

    .filter-field {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .filter-field label {
        color: #cbd5e1;
        font-weight: 600;
        font-size: 0.9rem;
    }

    .filter-input,
    .filter-select {
        padding: 0.85rem 1rem;
        background: rgba(0,0,0,0.2);
        border: 2px solid rgba(255,255,255,0.15);
        border-radius: 10px;
        color: #f8fafc;
        font-size: 0.95rem;
        transition: border-color 0.2s;
    }

    .filter-input:focus,
    .filter-select:focus {
        outline: none;
        border-color: #3b82f6;
    }

    .filter-select option {
        background: #1e293b;
        color: #f8fafc;
    }

    .button-row {
        display: flex;
        gap: 1rem;
        flex-wrap: wrap;
        margin-top: 0.5rem;
    }

    .btn-generate,
    .btn-print,
    .btn-pdf {
        padding: 0.85rem 1.5rem;
        border: none;
        border-radius: 10px;
        font-size: 0.95rem;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.2s;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .btn-generate {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
    }

    .btn-generate:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
    }

    .btn-print {
        background: rgba(255,255,255,0.1);
        color: #f8fafc;
    }

    .btn-print:hover {
        background: rgba(255,255,255,0.2);
    }

    .btn-pdf {
        background: linear-gradient(135deg, #10b981 0%, #059669 100%);
        color: white;
    }

    .btn-pdf:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 15px rgba(16, 185, 129, 0.4);
    }

    .report-display {
        background: white;
        border-radius: 16px;
        padding: 2rem;
        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
    }

    .report-header {
        text-align: center;
        padding-bottom: 1.5rem;
        margin-bottom: 1.5rem;
        border-bottom: 2px solid #e2e8f0;
    }

    .report-account-title {
        color: #1e293b;
        font-size: 1.75rem;
        margin-bottom: 0.5rem;
    }

    .report-date-range {
        color: #64748b;
        font-size: 1rem;
        margin: 0;
    }

    .table-wrapper {
        overflow-x: auto;
    }

    .report-table {
        width: 100%;
        border-collapse: collapse;
    }

    .report-table thead {
        background: #f8fafc;
    }

    .report-table th {
        padding: 1rem;
        text-align: left;
        color: #1e293b;
        font-weight: 700;
        border-bottom: 2px solid #e2e8f0;
    }

    .report-table td {
        padding: 0.875rem 1rem;
        border-bottom: 1px solid #e2e8f0;
        color: #374151;
    }

    .report-table tr.debit-row {
        background: #fef2f2;
    }

    .report-table tr.credit-row {
        background: #f0fdf4;
    }

    .balance-cell {
        font-weight: 700;
        color: #1e293b;
    }

    .no-data-message {
        background: white;
        border-radius: 16px;
        padding: 3rem;
        text-align: center;
    }

    .no-data-message p {
        color: #64748b;
        font-size: 1.1rem;
        margin: 0;
    }

    @media (max-width: 900px) {
        .main-content {
            padding-left: 1rem !important;
            padding-right: 1rem !important;
        }

        .button-row {
            flex-direction: column;
        }

        .btn-generate,
        .btn-print,
        .btn-pdf {
            width: 100%;
            justify-content: center;
        }

        .reports-title {
            font-size: 1.5rem;
        }

        .report-display {
            padding: 1rem;
        }
    }

    @media print {
        body {
            background: white;
        }

        .sidebar,
        .header,
        .breadcrumb,
        .accounting-nav,
        .reports-filter-form {
            display: none !important;
        }

        .main-content {
            padding: 0;
            background: white;
            margin-left: 0 !important;
            width: 100% !important;
        }
    }
</style>

<script>
document.getElementById('dateRangeSelect').addEventListener('change', function() {
    const preset = this.value;
    const today = new Date();
    
    let startDate, endDate;
    
    if (preset === 'today') {
        startDate = endDate = today.toISOString().split('T')[0];
    } else if (preset === 'this_week') {
        const day = today.getDay();
        const diff = today.getDate() - day + (day === 0 ? -6 : 1);
        startDate = new Date(today.setDate(diff));
        endDate = new Date(startDate);
        endDate.setDate(endDate.getDate() + 6);
        startDate = startDate.toISOString().split('T')[0];
        endDate = endDate.toISOString().split('T')[0];
    } else if (preset === 'this_month') {
        startDate = new Date(today.getFullYear(), today.getMonth(), 1);
        endDate = new Date(today.getFullYear(), today.getMonth() + 1, 0);
        startDate = startDate.toISOString().split('T')[0];
        endDate = endDate.toISOString().split('T')[0];
    } else if (preset === 'last_month') {
        startDate = new Date(today.getFullYear(), today.getMonth() - 1, 1);
        endDate = new Date(today.getFullYear(), today.getMonth(), 0);
        startDate = startDate.toISOString().split('T')[0];
        endDate = endDate.toISOString().split('T')[0];
    } else if (preset === 'this_year') {
        startDate = new Date(today.getFullYear(), 0, 1);
        endDate = new Date(today.getFullYear(), 11, 31);
        startDate = startDate.toISOString().split('T')[0];
        endDate = endDate.toISOString().split('T')[0];
    }
    
    if (preset !== 'custom') {
        document.querySelector('input[name="start_date"]').value = startDate;
        document.querySelector('input[name="end_date"]').value = endDate;
    }
});

document.getElementById('searchAccountInput').addEventListener('input', function() {
    const searchTerm = this.value.toLowerCase();
    const options = document.querySelectorAll('#accountSelect option');
    
    options.forEach(option => {
        if (option.value === '') return;
        
        const name = option.getAttribute('data-name') || '';
        const code = option.getAttribute('data-code') || '';
        
        if (name.includes(searchTerm) || code.includes(searchTerm) || searchTerm === '') {
            option.style.display = '';
        } else {
            option.style.display = 'none';
        }
    });
});
</script>

</body>
</html>