<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$success = '';
$error = '';

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$dateFrom = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$dateTo = isset($_GET['date_to']) ? trim($_GET['date_to']) : '';
$accountFilter = isset($_GET['account']) ? trim($_GET['account']) : '';
$minAmount = isset($_GET['min_amount']) ? trim($_GET['min_amount']) : '';
$maxAmount = isset($_GET['max_amount']) ? trim($_GET['max_amount']) : '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['delete_transaction'])) {
        $transId = $_POST['transaction_id'];
        try {
            $stmt = $pdo->prepare("SELECT * FROM transactions WHERE id = ?");
            $stmt->execute([$transId]);
            $trans = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($trans) {
                $pdo->beginTransaction();
                
                $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ? WHERE id = ?");
                $stmt->execute([$trans['amount'], $trans['debit_account_id']]);
                
                $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ? WHERE id = ?");
                $stmt->execute([$trans['amount'], $trans['credit_account_id']]);
                
                $stmt = $pdo->prepare("DELETE FROM transactions WHERE id = ?");
                $stmt->execute([$transId]);
                
                $pdo->commit();
                $success = 'Transaction deleted successfully!';
            }
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = 'Error: ' . $e->getMessage();
        }
    }
}

$transactions = [];
try {
    $query = "SELECT t.*, 
                     d.code as debit_code, d.name as debit_name,
                     c.code as credit_code, c.name as credit_name
              FROM transactions t
              LEFT JOIN chart_of_accounts d ON t.debit_account_id = d.id
              LEFT JOIN chart_of_accounts c ON t.credit_account_id = c.id
              WHERE 1=1";
    $params = [];
    
    if (!empty($search)) {
        $query .= " AND (t.description LIKE ? OR d.name LIKE ? OR c.name LIKE ? OR d.code LIKE ? OR c.code LIKE ?)";
        $searchTerm = "%$search%";
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
    }
    
    if (!empty($dateFrom)) {
        $query .= " AND t.transaction_date >= ?";
        $params[] = $dateFrom;
    }
    
    if (!empty($dateTo)) {
        $query .= " AND t.transaction_date <= ?";
        $params[] = $dateTo;
    }
    
    if (!empty($accountFilter)) {
        $query .= " AND (t.debit_account_id = ? OR t.credit_account_id = ?)";
        $params[] = $accountFilter;
        $params[] = $accountFilter;
    }
    
    if (!empty($minAmount)) {
        $query .= " AND t.amount >= ?";
        $params[] = $minAmount;
    }
    
    if (!empty($maxAmount)) {
        $query .= " AND t.amount <= ?";
        $params[] = $maxAmount;
    }
    
    $query .= " ORDER BY t.transaction_date DESC, t.id DESC";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    die("Error: " . $e->getMessage());
}

$accounts = [];
try {
    $stmt = $pdo->query("SELECT * FROM chart_of_accounts WHERE type IN ('ASSET','LIABILITY','CAPITAL','INCOME','EXPENSE') ORDER BY code ASC");
    $accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    die("Error: " . $e->getMessage());
}

$pageTitle = 'Transaction Entries';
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
        <span class="breadcrumb-current">Transaction Entries</span>
    </div>

    <div class="accounting-nav">
        <a href="<?php echo BASE_PATH; ?>/settings.php" class="accounting-nav-btn">⚙️ Settings</a>
        <a href="<?php echo BASE_PATH; ?>/settings/accounting-dashboard.php" class="accounting-nav-btn">📊 Dashboard</a>
        <a href="<?php echo BASE_PATH; ?>/settings/transactions.php" class="accounting-nav-btn active">📋 Transactions</a>
        <a href="<?php echo BASE_PATH; ?>/settings/bulk-entry.php" class="accounting-nav-btn">📦 Bulk Entry</a>
        <a href="<?php echo BASE_PATH; ?>/settings/reports.php" class="accounting-nav-btn">📈 Reports</a>
        <a href="<?php echo BASE_PATH; ?>/settings/chartofaccounts.php" class="accounting-nav-btn">📊 Chart of Accounts</a>
    </div>

    <div class="top-bar">
        <h1>Transaction Entries</h1>
        <a href="<?php echo BASE_PATH; ?>/settings/bulk-entry.php" class="btn-add-transaction">
            <span>+</span>
            <span>Add Transaction</span>
        </a>
    </div>

    <?php if ($success): ?>
        <div class="success-message"><?php echo $success; ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error-message"><?php echo $error; ?></div>
    <?php endif; ?>

    <form method="GET" action="" class="filters-form">
        <div class="filters-grid">
            <div class="filter-item">
                <input type="text" name="search" placeholder="Search description or account" value="<?php echo htmlspecialchars($search); ?>" class="filter-input">
            </div>
            <div class="filter-item">
                <input type="date" name="date_from" value="<?php echo htmlspecialchars($dateFrom); ?>" class="filter-input">
            </div>
            <div class="filter-item">
                <input type="date" name="date_to" value="<?php echo htmlspecialchars($dateTo); ?>" class="filter-input">
            </div>
            <div class="filter-item">
                <select name="account" class="filter-input">
                    <option value="">All Accounts</option>
                    <?php foreach ($accounts as $acc): ?>
                        <option value="<?php echo $acc['id']; ?>" <?php echo $accountFilter == $acc['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($acc['code'] . ' - ' . $acc['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-item">
                <input type="number" name="min_amount" step="0.01" placeholder="Min Amount" value="<?php echo htmlspecialchars($minAmount); ?>" class="filter-input">
            </div>
            <div class="filter-item">
                <input type="number" name="max_amount" step="0.01" placeholder="Max Amount" value="<?php echo htmlspecialchars($maxAmount); ?>" class="filter-input">
            </div>
        </div>
        <div class="filter-buttons">
            <button type="submit" class="btn-apply">
                <span>🔽</span>
                <span>Apply</span>
            </button>
            <a href="?" class="btn-clear">
                <span>🔄</span>
                <span>Clear</span>
            </a>
        </div>
    </form>

    <div class="transactions-list">
        <?php if (count($transactions) > 0): ?>
            <?php foreach ($transactions as $trans): ?>
                <div class="transaction-card">
                    <div class="transaction-header">
                        <div class="transaction-date">
                            <?php echo date('M j, Y', strtotime($trans['transaction_date'])); ?>
                        </div>
                        <div class="transaction-amount">
                            PKR <?php echo number_format($trans['amount'], 2); ?>
                        </div>
                    </div>
                    <?php if (!empty($trans['description'])): ?>
                        <div class="transaction-description">
                            <?php echo htmlspecialchars($trans['description']); ?>
                        </div>
                    <?php endif; ?>
                    <div class="transaction-accounts">
                        <div class="account-entry debit">
                            <div class="account-name">
                                <?php echo htmlspecialchars($trans['debit_code'] . ' - ' . $trans['debit_name']); ?>
                            </div>
                            <div class="account-type">DEBIT</div>
                        </div>
                        <div class="account-divider"></div>
                        <div class="account-entry credit">
                            <div class="account-name">
                                <?php echo htmlspecialchars($trans['credit_code'] . ' - ' . $trans['credit_name']); ?>
                            </div>
                            <div class="account-type">CREDIT</div>
                        </div>
                    </div>
                    <div class="transaction-actions">
                        <button class="action-btn edit" title="Edit">✏️</button>
                        <form method="POST" action="" style="margin: 0;">
                            <input type="hidden" name="transaction_id" value="<?php echo $trans['id']; ?>">
                            <button type="submit" name="delete_transaction" class="action-btn delete" title="Delete" onclick="return confirm('Are you sure you want to delete this transaction?')">🗑️</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="no-transactions">
                <div class="no-transactions-icon">📭</div>
                <div class="no-transactions-text">No transactions found</div>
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

    .top-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 1.5rem;
    }

    .top-bar h1 {
        color: #f8fafc;
        font-size: 1.8rem;
        margin: 0;
    }

    .btn-add-transaction {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.7rem 1.5rem;
        background: linear-gradient(135deg, #818cf8 0%, #6366f1 100%);
        color: white;
        text-decoration: none;
        border-radius: 8px;
        font-size: 0.9rem;
        font-weight: 600;
        transition: all 0.2s;
    }

    .btn-add-transaction:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(99, 102, 241, 0.4);
    }

    .success-message {
        background: #166534;
        color: #86efac;
        padding: 1rem;
        border-radius: 8px;
        margin-bottom: 1rem;
        border: 1px solid #15803d;
    }

    .error-message {
        background: #7f1d1d;
        color: #fca5a5;
        padding: 1rem;
        border-radius: 8px;
        margin-bottom: 1rem;
        border: 1px solid #991b1b;
    }

    .filters-form {
        background: rgba(255,255,255,0.05);
        padding: 1.5rem;
        border-radius: 12px;
        border: 1px solid rgba(255,255,255,0.1);
        margin-bottom: 1.5rem;
    }

    .filters-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
        gap: 1rem;
        margin-bottom: 1rem;
    }

    .filter-item {
        display: flex;
    }

    .filter-input {
        width: 100%;
        padding: 0.7rem 0.9rem;
        background: rgba(0,0,0,0.3);
        color: #e2e8f0;
        border: 1px solid rgba(255,255,255,0.1);
        border-radius: 8px;
        font-size: 0.9rem;
    }

    .filter-input:focus {
        outline: none;
        border-color: #60a5fa;
    }

    .filter-input::placeholder {
        color: #64748b;
    }

    .filter-buttons {
        display: flex;
        gap: 1rem;
    }

    .btn-apply,
    .btn-clear {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.6rem 1.25rem;
        border: none;
        border-radius: 8px;
        font-size: 0.9rem;
        font-weight: 600;
        cursor: pointer;
        text-decoration: none;
        transition: all 0.2s;
    }

    .btn-apply {
        background: #64748b;
        color: white;
    }

    .btn-apply:hover {
        background: #475569;
    }

    .btn-clear {
        background: #dc2626;
        color: white;
    }

    .btn-clear:hover {
        background: #b91c1c;
    }

    .transactions-list {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .transaction-card {
        background: linear-gradient(145deg, rgba(56, 78, 106, 0.4) 0%, rgba(15, 23, 42, 0.6) 100%);
        border-radius: 16px;
        border: 1px solid rgba(255,255,255,0.1);
        padding: 1.5rem;
        position: relative;
    }

    .transaction-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: 0.75rem;
    }

    .transaction-date {
        color: #94a3b8;
        font-size: 0.9rem;
        font-weight: 500;
    }

    .transaction-amount {
        color: #f8fafc;
        font-size: 1.2rem;
        font-weight: 700;
    }

    .transaction-description {
        color: #e2e8f0;
        font-size: 1rem;
        font-weight: 600;
        margin-bottom: 1.25rem;
    }

    .transaction-accounts {
        display: grid;
        grid-template-columns: 1fr auto 1fr;
        gap: 1rem;
        align-items: center;
        margin-bottom: 1rem;
    }

    .account-entry {
        background: rgba(0,0,0,0.2);
        padding: 0.75rem 1rem;
        border-radius: 10px;
        text-align: center;
    }

    .account-entry.debit {
        border-left: 4px solid #22c55e;
    }

    .account-entry.credit {
        border-left: 4px solid #ef4444;
    }

    .account-name {
        color: #e2e8f0;
        font-size: 0.9rem;
        font-weight: 600;
        margin-bottom: 0.25rem;
    }

    .account-type {
        color: #94a3b8;
        font-size: 0.75rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .account-divider {
        width: 2px;
        height: 40px;
        background: linear-gradient(180deg, transparent 0%, rgba(255,255,255,0.2) 50%, transparent 100%);
    }

    .transaction-actions {
        display: flex;
        justify-content: flex-end;
        gap: 0.75rem;
        margin-top: 1rem;
        padding-top: 1rem;
        border-top: 1px solid rgba(255,255,255,0.05);
    }

    .action-btn {
        padding: 0.6rem 1rem;
        border: none;
        border-radius: 8px;
        cursor: pointer;
        font-size: 1rem;
        transition: background 0.2s;
    }

    .action-btn.edit {
        background: #64748b;
        color: #e2e8f0;
    }

    .action-btn.edit:hover {
        background: #475569;
    }

    .action-btn.delete {
        background: #dc2626;
        color: white;
    }

    .action-btn.delete:hover {
        background: #b91c1c;
    }

    .no-transactions {
        text-align: center;
        padding: 4rem 2rem;
    }

    .no-transactions-icon {
        font-size: 4rem;
        margin-bottom: 1rem;
        opacity: 0.5;
    }

    .no-transactions-text {
        color: #64748b;
        font-size: 1.1rem;
    }

    @media (max-width: 900px) {
        .main-content {
            padding-left: 1rem !important;
            padding-right: 1rem !important;
        }

        .top-bar {
            flex-direction: column;
            align-items: flex-start;
            gap: 1rem;
        }

        .btn-add-transaction {
            width: 100%;
            justify-content: center;
        }

        .filters-grid {
            grid-template-columns: 1fr;
        }

        .filter-buttons {
            flex-direction: column;
        }

        .btn-apply,
        .btn-clear {
            width: 100%;
            justify-content: center;
        }

        .transaction-accounts {
            grid-template-columns: 1fr;
            gap: 0.75rem;
        }

        .account-divider {
            display: none;
        }
    }
</style>

</body>
</html>
