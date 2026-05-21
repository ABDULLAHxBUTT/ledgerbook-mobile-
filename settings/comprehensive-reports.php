<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$activeReport = isset($_GET['report']) ? $_GET['report'] : 'today-sales';

$today = date('Y-m-d');
$startOfMonth = date('Y-m-01');
$endOfMonth = date('Y-m-t');

$dateFrom = isset($_GET['date_from']) ? trim($_GET['date_from']) : $today;
$dateTo = isset($_GET['date_to']) ? trim($_GET['date_to']) : $today;
$debitAccountId = isset($_GET['debit_account']) ? trim($_GET['debit_account']) : '';
$creditAccountId = isset($_GET['credit_account']) ? trim($_GET['credit_account']) : '';
$descriptionFilter = isset($_GET['description']) ? trim($_GET['description']) : '';

$reports = [
    'today-sales' => ['name' => 'Today\'s Sales Report', 'icon' => '💰', 'color' => 'emerald'],
    'total-sales' => ['name' => 'Total Sales Report', 'icon' => '📊', 'color' => 'blue'],
    'today-purchases' => ['name' => 'Today\'s Purchases Report', 'icon' => '🛒', 'color' => 'red'],
    'total-purchases' => ['name' => 'Total Purchases Report', 'icon' => '📦', 'color' => 'orange'],
    'expenses' => ['name' => 'Expenses Report', 'icon' => '💸', 'color' => 'pink'],
    'customers' => ['name' => 'Customers Report', 'icon' => '👤', 'color' => 'indigo'],
    'suppliers' => ['name' => 'Suppliers Report', 'icon' => '🏢', 'color' => 'purple'],
    'inventory' => ['name' => 'Inventory Report', 'icon' => '📋', 'color' => 'teal'],
    'transactions' => ['name' => 'All Transactions', 'icon' => '🔄', 'color' => 'gray']
];

function getSales($pdo, $from, $to) {
    $stmt = $pdo->prepare("SELECT s.*, c.first_name, c.last_name FROM sales s LEFT JOIN customers c ON s.customer_id = c.id WHERE s.sale_date >= ? AND s.sale_date <= ? ORDER BY s.sale_date DESC");
    $stmt->execute([$from, $to]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getSaleReturns($pdo, $from, $to) {
    $stmt = $pdo->prepare("SELECT sr.*, c.first_name, c.last_name FROM sale_returns sr LEFT JOIN customers c ON sr.customer_id = c.id WHERE sr.return_date >= ? AND sr.return_date <= ? ORDER BY sr.return_date DESC, sr.id DESC");
    $stmt->execute([$from, $to]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function buildSalesReportRows($salesData, $saleReturnsData) {
    $rows = [];
    foreach ($salesData as $sale) {
        $customer = trim(($sale['first_name'] ?? '') . ' ' . ($sale['last_name'] ?? ''));
        $rows[] = [
            'kind' => 'sale',
            'date' => $sale['sale_date'],
            'ref' => $sale['bill_no'],
            'customer' => $customer !== '' ? $customer : 'Walk-in',
            'type' => $sale['sale_type'],
            'total' => (float)$sale['total_amount'],
            'discount' => (float)$sale['discount_amount'],
            'net' => (float)$sale['net_amount'],
        ];
    }
    foreach ($saleReturnsData as $return) {
        $customer = trim(($return['first_name'] ?? '') . ' ' . ($return['last_name'] ?? ''));
        $amount = (float)$return['total_amount'];
        $rows[] = [
            'kind' => 'return',
            'date' => $return['return_date'],
            'ref' => $return['return_no'],
            'customer' => $customer !== '' ? $customer : 'Walk-in',
            'type' => $return['sale_type'] ?? 'CASH',
            'total' => $amount,
            'discount' => 0,
            'net' => -$amount,
        ];
    }
    usort($rows, function ($a, $b) {
        $cmp = strcmp($b['date'], $a['date']);
        if ($cmp !== 0) {
            return $cmp;
        }
        return ($a['kind'] === 'sale' && $b['kind'] === 'return') ? -1 : 1;
    });
    return $rows;
}

function getPurchases($pdo, $from, $to) {
    $stmt = $pdo->prepare("SELECT p.*, s.person as supplier_name FROM purchases p LEFT JOIN suppliers s ON p.supplier_id = s.id WHERE p.purchase_date >= ? AND p.purchase_date <= ? ORDER BY p.purchase_date DESC");
    $stmt->execute([$from, $to]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getExpenses($pdo, $from, $to) {
    $expenses = [];
    
    $stmt = $pdo->prepare("SELECT * FROM salary_payments WHERE payment_date >= ? AND payment_date <= ? ORDER BY payment_date DESC");
    $stmt->execute([$from, $to]);
    $salaries = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($salaries as $s) {
        $expenses[] = ['date' => $s['payment_date'], 'type' => 'Salary', 'description' => 'Salary Payment', 'amount' => $s['amount']];
    }
    
    $stmt = $pdo->prepare("SELECT * FROM other_expenses WHERE expense_date >= ? AND expense_date <= ? ORDER BY expense_date DESC");
    $stmt->execute([$from, $to]);
    $otherExpenses = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($otherExpenses as $e) {
        $expenses[] = ['date' => $e['expense_date'], 'type' => $e['expense_type'], 'description' => $e['description'], 'amount' => $e['amount']];
    }
    
    usort($expenses, function($a, $b) {
        return strcmp($b['date'], $a['date']);
    });
    
    return $expenses;
}

function getCustomers($pdo) {
    $stmt = $pdo->query("SELECT c.*, (SELECT COALESCE(SUM(net_amount), 0) FROM sales WHERE customer_id = c.id) as total_sales FROM customers c ORDER BY c.id DESC");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getSuppliers($pdo) {
    $stmt = $pdo->query("SELECT s.*, (SELECT COALESCE(SUM(total_amount), 0) FROM purchases WHERE supplier_id = s.id) as total_purchases FROM suppliers s ORDER BY s.id DESC");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getInventory($pdo) {
    $stmt = $pdo->query("SELECT i.*, c.title as category_title FROM items i LEFT JOIN categories c ON i.category_id = c.id ORDER BY i.id DESC");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getTransactions($pdo, $from, $to, $debitAcc = '', $creditAcc = '', $desc = '') {
    $sql = "SELECT t.*, d.name as debit_name, c.name as credit_name 
            FROM transactions t 
            LEFT JOIN chart_of_accounts d ON t.debit_account_id = d.id 
            LEFT JOIN chart_of_accounts c ON t.credit_account_id = c.id 
            WHERE t.transaction_date >= ? AND t.transaction_date <= ?";
    $params = [$from, $to];
    
    if (!empty($debitAcc)) {
        $sql .= " AND t.debit_account_id = ?";
        $params[] = $debitAcc;
    }
    
    if (!empty($creditAcc)) {
        $sql .= " AND t.credit_account_id = ?";
        $params[] = $creditAcc;
    }
    
    if (!empty($desc)) {
        $sql .= " AND t.description LIKE ?";
        $params[] = "%$desc%";
    }
    
    $sql .= " ORDER BY t.transaction_date DESC, t.id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$allAccounts = [];
try {
    $stmt = $pdo->query("SELECT * FROM chart_of_accounts WHERE status = 'ACTIVE' ORDER BY code ASC");
    $allAccounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {}

$salesData = getSales($pdo, $dateFrom, $dateTo);
$saleReturnsData = getSaleReturns($pdo, $dateFrom, $dateTo);
$salesReportRows = buildSalesReportRows($salesData, $saleReturnsData);
$purchasesData = getPurchases($pdo, $dateFrom, $dateTo);
$expensesData = getExpenses($pdo, $dateFrom, $dateTo);
$customersData = getCustomers($pdo);
$suppliersData = getSuppliers($pdo);
$inventoryData = getInventory($pdo);
$transactionsData = getTransactions($pdo, $dateFrom, $dateTo, $debitAccountId, $creditAccountId, $descriptionFilter);

$grossSalesAmount = array_sum(array_column($salesData, 'net_amount'));
$totalSaleReturnsAmount = array_sum(array_column($saleReturnsData, 'total_amount'));
$totalSalesAmount = $grossSalesAmount - $totalSaleReturnsAmount;
$totalPurchasesAmount = array_sum(array_column($purchasesData, 'total_amount'));
$totalExpensesAmount = array_sum(array_column($expensesData, 'amount'));

$pageTitle = 'Comprehensive Reports';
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
        <span class="breadcrumb-current">Comprehensive Reports</span>
    </div>

    <h1 style="color: #1a202c; margin-bottom: 1.5rem; font-size: 2rem;">📈 Comprehensive Reports Dashboard</h1>

    <div class="reports-nav">
        <?php foreach ($reports as $key => $report): ?>
            <a href="?report=<?php echo $key; ?>" class="report-nav-item <?php echo $activeReport == $key ? 'active' : ''; ?>">
                <span class="report-nav-icon"><?php echo $report['icon']; ?></span>
                <span class="report-nav-text"><?php echo $report['name']; ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="filters-section">
        <form method="GET" class="filters-form">
            <input type="hidden" name="report" value="<?php echo $activeReport; ?>">
            <div class="filters-grid <?php echo $activeReport == 'transactions' ? 'expanded' : ''; ?>">
                <div class="filter-group">
                    <label>From Date</label>
                    <input type="date" name="date_from" value="<?php echo htmlspecialchars($dateFrom); ?>" class="filter-input">
                </div>
                <div class="filter-group">
                    <label>To Date</label>
                    <input type="date" name="date_to" value="<?php echo htmlspecialchars($dateTo); ?>" class="filter-input">
                </div>
                
                <?php if ($activeReport == 'transactions'): ?>
                    <div class="filter-group">
                        <label>Debit Account</label>
                        <select name="debit_account" class="filter-input">
                            <option value="">All Accounts</option>
                            <?php foreach ($allAccounts as $acc): ?>
                                <option value="<?php echo $acc['id']; ?>" <?php echo $debitAccountId == $acc['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($acc['code'] . ' - ' . $acc['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Credit Account</label>
                        <select name="credit_account" class="filter-input">
                            <option value="">All Accounts</option>
                            <?php foreach ($allAccounts as $acc): ?>
                                <option value="<?php echo $acc['id']; ?>" <?php echo $creditAccountId == $acc['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($acc['code'] . ' - ' . $acc['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Description</label>
                        <input type="text" name="description" placeholder="Search by description..." value="<?php echo htmlspecialchars($descriptionFilter); ?>" class="filter-input">
                    </div>
                <?php endif; ?>
                
                <div class="filter-group buttons">
                    <label>&nbsp;</label>
                    <div class="button-group">
                        <button type="submit" class="btn-filter">🔍 Apply Filters</button>
                        <button type="button" class="btn-print" onclick="window.print()">🖨️ Print</button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <div class="report-content" id="reportContent">
        <?php if ($activeReport == 'today-sales' || $activeReport == 'total-sales'): ?>
            <div class="report-header-section">
                <h2><?php echo $reports[$activeReport]['icon']; ?> <?php echo $reports[$activeReport]['name']; ?></h2>
                <div class="summary-cards-row">
                    <div class="summary-card gross">
                        <div class="summary-label">Gross Sales</div>
                        <div class="summary-value">PKR <?php echo number_format($grossSalesAmount, 2); ?></div>
                    </div>
                    <div class="summary-card returns">
                        <div class="summary-label">Sale Returns</div>
                        <div class="summary-value">PKR <?php echo number_format($totalSaleReturnsAmount, 2); ?></div>
                    </div>
                    <div class="summary-card net">
                        <div class="summary-label">Net Sales</div>
                        <div class="summary-value">PKR <?php echo number_format($totalSalesAmount, 2); ?></div>
                    </div>
                </div>
            </div>
            <div class="table-container">
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Bill / Return No</th>
                            <th>Customer</th>
                            <th>Entry</th>
                            <th>Type</th>
                            <th>Total Amount</th>
                            <th>Discount</th>
                            <th>Net Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($salesReportRows) > 0): ?>
                            <?php foreach ($salesReportRows as $row): ?>
                                <tr class="<?php echo $row['kind'] === 'return' ? 'row-return' : ''; ?>">
                                    <td><?php echo date('d-m-Y', strtotime($row['date'])); ?></td>
                                    <td><?php echo htmlspecialchars($row['ref']); ?></td>
                                    <td><?php echo htmlspecialchars($row['customer']); ?></td>
                                    <td>
                                        <?php if ($row['kind'] === 'return'): ?>
                                            <span class="badge return">RETURN</span>
                                        <?php else: ?>
                                            <span class="badge sale">SALE</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge <?php echo $row['type'] == 'CASH' ? 'cash' : 'credit'; ?>"><?php echo htmlspecialchars($row['type']); ?></span></td>
                                    <td>PKR <?php echo number_format($row['total'], 2); ?></td>
                                    <td>PKR <?php echo number_format($row['discount'], 2); ?></td>
                                    <td class="highlight <?php echo $row['net'] < 0 ? 'amount-negative' : ''; ?>">
                                        <?php echo $row['net'] < 0 ? '−' : ''; ?>PKR <?php echo number_format(abs($row['net']), 2); ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="8" class="no-data">No sales or sale returns found for this period</td></tr>
                        <?php endif; ?>
                    </tbody>
                    <?php if (count($salesReportRows) > 0): ?>
                    <tfoot>
                        <tr class="footer-row">
                            <td colspan="5"><strong>Period Total (Net)</strong></td>
                            <td colspan="2"></td>
                            <td class="highlight"><strong>PKR <?php echo number_format($totalSalesAmount, 2); ?></strong></td>
                        </tr>
                    </tfoot>
                    <?php endif; ?>
                </table>
            </div>

        <?php elseif ($activeReport == 'today-purchases' || $activeReport == 'total-purchases'): ?>
            <div class="report-header-section">
                <h2><?php echo $reports[$activeReport]['icon']; ?> <?php echo $reports[$activeReport]['name']; ?></h2>
                <div class="summary-card purchases">
                    <div class="summary-label">Total Purchases</div>
                    <div class="summary-value">PKR <?php echo number_format($totalPurchasesAmount, 2); ?></div>
                </div>
            </div>
            <div class="table-container">
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Bill No</th>
                            <th>Supplier</th>
                            <th>Total Amount</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($purchasesData) > 0): ?>
                            <?php foreach ($purchasesData as $purchase): ?>
                                <tr>
                                    <td><?php echo date('d-m-Y', strtotime($purchase['purchase_date'])); ?></td>
                                    <td><?php echo htmlspecialchars($purchase['bill_no']); ?></td>
                                    <td><?php echo htmlspecialchars($purchase['supplier_name'] ?? 'N/A'); ?></td>
                                    <td class="highlight">PKR <?php echo number_format($purchase['total_amount'], 2); ?></td>
                                    <td><?php echo htmlspecialchars($purchase['notes'] ?? '-'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="5" class="no-data">No purchases found for this period</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($activeReport == 'expenses'): ?>
            <div class="report-header-section">
                <h2><?php echo $reports[$activeReport]['icon']; ?> <?php echo $reports[$activeReport]['name']; ?></h2>
                <div class="summary-card expenses">
                    <div class="summary-label">Total Expenses</div>
                    <div class="summary-value">PKR <?php echo number_format($totalExpensesAmount, 2); ?></div>
                </div>
            </div>
            <div class="table-container">
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Type</th>
                            <th>Description</th>
                            <th>Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($expensesData) > 0): ?>
                            <?php foreach ($expensesData as $expense): ?>
                                <tr>
                                    <td><?php echo date('d-m-Y', strtotime($expense['date'])); ?></td>
                                    <td><span class="badge expense"><?php echo htmlspecialchars($expense['type']); ?></span></td>
                                    <td><?php echo htmlspecialchars($expense['description']); ?></td>
                                    <td class="highlight">PKR <?php echo number_format($expense['amount'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="4" class="no-data">No expenses found for this period</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($activeReport == 'customers'): ?>
            <div class="report-header-section">
                <h2><?php echo $reports[$activeReport]['icon']; ?> <?php echo $reports[$activeReport]['name']; ?></h2>
                <div class="summary-card customers">
                    <div class="summary-label">Total Customers</div>
                    <div class="summary-value"><?php echo count($customersData); ?></div>
                </div>
            </div>
            <div class="table-container">
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Contact</th>
                            <th>City</th>
                            <th>Registration Date</th>
                            <th>Total Sales</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($customersData) > 0): ?>
                            <?php foreach ($customersData as $customer): ?>
                                <tr>
                                    <td><?php echo $customer['id']; ?></td>
                                    <td><?php echo htmlspecialchars(($customer['title'] ?? '') . ' ' . ($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? '')); ?></td>
                                    <td><?php echo htmlspecialchars($customer['contact_no'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($customer['city_id'] ?? '-'); ?></td>
                                    <td><?php echo date('d-m-Y', strtotime($customer['registration_date'])); ?></td>
                                    <td class="highlight">PKR <?php echo number_format($customer['total_sales'], 2); ?></td>
                                    <td><span class="badge <?php echo $customer['status'] == 'ACTIVE' ? 'active' : 'inactive'; ?>"><?php echo $customer['status']; ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="7" class="no-data">No customers found</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($activeReport == 'suppliers'): ?>
            <div class="report-header-section">
                <h2><?php echo $reports[$activeReport]['icon']; ?> <?php echo $reports[$activeReport]['name']; ?></h2>
                <div class="summary-card suppliers">
                    <div class="summary-label">Total Suppliers</div>
                    <div class="summary-value"><?php echo count($suppliersData); ?></div>
                </div>
            </div>
            <div class="table-container">
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Contact</th>
                            <th>City</th>
                            <th>Total Purchases</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($suppliersData) > 0): ?>
                            <?php foreach ($suppliersData as $supplier): ?>
                                <tr>
                                    <td><?php echo $supplier['id']; ?></td>
                                    <td><?php echo htmlspecialchars($supplier['person'] ?? $supplier['title']); ?></td>
                                    <td><?php echo htmlspecialchars($supplier['contact_no'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($supplier['city'] ?? '-'); ?></td>
                                    <td class="highlight">PKR <?php echo number_format($supplier['total_purchases'], 2); ?></td>
                                    <td><span class="badge <?php echo $supplier['status'] == 'ACTIVE' ? 'active' : 'inactive'; ?>"><?php echo $supplier['status']; ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="6" class="no-data">No suppliers found</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($activeReport == 'inventory'): ?>
            <div class="report-header-section">
                <h2><?php echo $reports[$activeReport]['icon']; ?> <?php echo $reports[$activeReport]['name']; ?></h2>
                <div class="summary-card inventory">
                    <div class="summary-label">Total Items</div>
                    <div class="summary-value"><?php echo count($inventoryData); ?></div>
                </div>
            </div>
            <div class="table-container">
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>Barcode</th>
                            <th>Item Name</th>
                            <th>Category</th>
                            <th>Purchase Rate</th>
                            <th>Sale Rate</th>
                            <th>Stock</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($inventoryData) > 0): ?>
                            <?php foreach ($inventoryData as $item): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($item['barcode']); ?></td>
                                    <td><?php echo htmlspecialchars($item['name']); ?></td>
                                    <td><?php echo htmlspecialchars($item['category_title'] ?? '-'); ?></td>
                                    <td>PKR <?php echo number_format($item['purchase_rate'], 2); ?></td>
                                    <td>PKR <?php echo number_format($item['sale_rate'], 2); ?></td>
                                    <td class="<?php echo $item['stock'] < 10 ? 'low-stock' : ''; ?>"><?php echo number_format($item['stock'], 0); ?></td>
                                    <td><span class="badge <?php echo $item['status'] == 'ACTIVE' ? 'active' : 'inactive'; ?>"><?php echo $item['status']; ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="7" class="no-data">No items found</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($activeReport == 'transactions'): ?>
            <div class="report-header-section">
                <h2><?php echo $reports[$activeReport]['icon']; ?> <?php echo $reports[$activeReport]['name']; ?></h2>
                <div class="summary-card transactions">
                    <div class="summary-label">Total Transactions</div>
                    <div class="summary-value"><?php echo count($transactionsData); ?></div>
                </div>
            </div>
            <div class="table-container">
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Description</th>
                            <th>Debit Account</th>
                            <th>Credit Account</th>
                            <th>Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($transactionsData) > 0): ?>
                            <?php foreach ($transactionsData as $trans): ?>
                                <tr>
                                    <td><?php echo date('d-m-Y', strtotime($trans['transaction_date'])); ?></td>
                                    <td><?php echo htmlspecialchars($trans['description']); ?></td>
                                    <td><?php echo htmlspecialchars($trans['debit_name']); ?></td>
                                    <td><?php echo htmlspecialchars($trans['credit_name']); ?></td>
                                    <td class="highlight">PKR <?php echo number_format($trans['amount'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="5" class="no-data">No transactions found for this period</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>
    * {
        box-sizing: border-box;
    }

    .main-content {
        padding-top: 70px;
        padding-left: 1.5rem;
        padding-right: 1.5rem;
        padding-bottom: 2rem;
        min-height: 100vh;
        background: linear-gradient(135deg, #f0f9ff 0%, #fdf6ff 50%, #f0fdf4 100%);
    }

    .breadcrumb {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        margin-bottom: 1.5rem;
        padding: 0.75rem 1.25rem;
        background: rgba(255, 255, 255, 0.9);
        backdrop-filter: blur(10px);
        border-radius: 12px;
        border: 1px solid rgba(255, 255, 255, 0.8);
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
    }

    .breadcrumb-link {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        color: #4f46e5;
        text-decoration: none;
        font-weight: 600;
        font-size: 0.9rem;
        transition: all 0.2s;
    }

    .breadcrumb-link:hover {
        color: #4338ca;
        transform: translateX(2px);
    }

    .breadcrumb-icon {
        font-size: 1rem;
    }

    .breadcrumb-separator {
        color: #9ca3af;
        font-size: 1.1rem;
    }

    .breadcrumb-current {
        color: #374151;
        font-weight: 700;
        font-size: 0.9rem;
    }

    .reports-nav {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 0.75rem;
        margin-bottom: 1.75rem;
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(12px);
        padding: 1rem;
        border-radius: 16px;
        border: 1px solid rgba(255, 255, 255, 0.9);
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.06);
    }

    @media (max-width: 1024px) {
        .reports-nav {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    @media (max-width: 640px) {
        .reports-nav {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    .report-nav-item {
        display: flex;
        align-items: center;
        gap: 0.6rem;
        padding: 0.8rem 1rem;
        background: linear-gradient(145deg, #f9fafb 0%, #f3f4f6 100%);
        color: #4b5563;
        text-decoration: none;
        border-radius: 12px;
        font-size: 0.875rem;
        font-weight: 600;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        border: 1px solid transparent;
    }

    .report-nav-item:hover {
        background: linear-gradient(145deg, #ffffff 0%, #f9fafb 100%);
        transform: translateY(-3px);
        box-shadow: 0 8px 25px rgba(79, 70, 229, 0.15);
        border-color: #e5e7eb;
    }

    .report-nav-item.active {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        box-shadow: 0 8px 30px rgba(102, 126, 234, 0.4);
        border: none;
    }

    .report-nav-icon {
        font-size: 1.25rem;
    }

    .filters-section {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(12px);
        padding: 1.5rem;
        border-radius: 16px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.06);
        margin-bottom: 1.75rem;
        border: 1px solid rgba(255, 255, 255, 0.9);
    }

    .filters-form {
        margin: 0;
    }

    .filters-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 1.25rem;
        align-items: end;
    }

    .filters-grid.expanded {
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    }

    .filter-group {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .filter-group.buttons {
        flex-direction: row;
        gap: 0.875rem;
    }

    .filter-group label {
        font-weight: 700;
        color: #374151;
        font-size: 0.875rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .filter-input {
        padding: 0.875rem 1.125rem;
        border: 2px solid #e5e7eb;
        border-radius: 12px;
        font-size: 0.95rem;
        transition: all 0.25s;
        background: #fafafa;
    }

    .filter-input:focus {
        outline: none;
        border-color: #667eea;
        background: white;
        box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
    }

    .button-group {
        display: flex;
        gap: 0.875rem;
        width: 100%;
    }

    .btn-filter,
    .btn-print {
        padding: 0.875rem 1.25rem;
        border: none;
        border-radius: 12px;
        font-size: 0.9rem;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        display: flex;
        align-items: center;
        gap: 0.5rem;
        justify-content: center;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .btn-filter {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        flex: 1;
        box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
    }

    .btn-filter:hover {
        transform: translateY(-3px);
        box-shadow: 0 8px 30px rgba(102, 126, 234, 0.45);
    }

    .btn-print {
        background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
        color: #374151;
        flex: 1;
        border: 1px solid #e5e7eb;
    }

    .btn-print:hover {
        background: linear-gradient(135deg, #e5e7eb 0%, #d1d5db 100%);
        transform: translateY(-3px);
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    }

    .report-content {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(12px);
        padding: 2rem;
        border-radius: 20px;
        box-shadow: 0 4px 30px rgba(0, 0, 0, 0.08);
        border: 1px solid rgba(255, 255, 255, 0.9);
    }

    .report-header-section {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: 2rem;
        padding-bottom: 1.5rem;
        border-bottom: 2px solid #f3f4f6;
        flex-wrap: wrap;
        gap: 1rem;
    }

    .report-header-section h2 {
        flex: 0 1 auto;
        min-width: 200px;
        margin: 0;
        font-size: 1.75rem;
        color: #1f2937;
        font-weight: 800;
        letter-spacing: -0.5px;
    }

    .summary-card {
        padding: 1.25rem 1.75rem;
        border-radius: 16px;
        text-align: right;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
        transition: transform 0.3s;
    }

    .summary-card:hover {
        transform: scale(1.02);
    }

    .summary-card.sales {
        background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    }

    .summary-cards-row {
        display: flex;
        flex-direction: row;
        flex-wrap: nowrap;
        gap: 1rem;
        align-items: stretch;
        flex: 1 1 520px;
        max-width: 100%;
        justify-content: flex-end;
    }

    .summary-cards-row .summary-card {
        flex: 1 1 0;
        min-width: 150px;
        max-width: 220px;
        text-align: center;
        padding: 1rem 1.25rem;
    }

    .summary-cards-row .summary-label {
        text-align: center;
    }

    .summary-cards-row .summary-value {
        font-size: 1.35rem;
        margin-top: 0.35rem;
        line-height: 1.2;
        word-break: break-word;
    }

    .summary-card.gross {
        background: linear-gradient(135deg, #34d399 0%, #10b981 100%);
        box-shadow: 0 4px 20px rgba(16, 185, 129, 0.35);
    }

    .summary-card.returns {
        background: linear-gradient(135deg, #fb923c 0%, #ea580c 100%);
        box-shadow: 0 4px 20px rgba(234, 88, 12, 0.35);
    }

    .summary-card.net {
        background: linear-gradient(135deg, #059669 0%, #047857 100%);
        box-shadow: 0 4px 20px rgba(4, 120, 87, 0.4);
    }

    .summary-card.purchases {
        background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    }

    .summary-card.expenses {
        background: linear-gradient(135deg, #ec4899 0%, #db2777 100%);
    }

    .summary-card.customers {
        background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);
    }

    .summary-card.suppliers {
        background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
    }

    .summary-card.inventory {
        background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%);
    }

    .summary-card.transactions {
        background: linear-gradient(135deg, #1f2937 0%, #111827 100%);
    }

    .summary-label {
        font-size: 0.8rem;
        color: rgba(255,255,255,0.92);
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1px;
    }

    .summary-value {
        font-size: 2.25rem;
        color: white;
        font-weight: 900;
        margin-top: 0.5rem;
        letter-spacing: -1px;
    }

    .table-container {
        overflow-x: auto;
        border-radius: 12px;
        border: 1px solid #e5e7eb;
    }

    .report-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.925rem;
    }

    .report-table th {
        background: linear-gradient(135deg, #f9fafb 0%, #f3f4f6 100%);
        color: #374151;
        padding: 1.125rem 1.25rem;
        text-align: left;
        font-weight: 800;
        border-bottom: 2px solid #e5e7eb;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        font-size: 0.775rem;
    }

    .report-table td {
        padding: 1rem 1.25rem;
        border-bottom: 1px solid #f3f4f6;
        color: #4b5563;
        font-weight: 500;
    }

    .report-table tbody tr {
        transition: all 0.2s;
    }

    .report-table tbody tr:hover {
        background: linear-gradient(135deg, #f0f9ff 0%, #fef6ff 100%);
    }

    .no-data {
        text-align: center;
        padding: 3rem !important;
        color: #9ca3af !important;
        font-style: italic;
        font-size: 1rem;
        font-weight: 500;
    }

    .highlight {
        font-weight: 800;
        color: #1f2937;
    }

    .low-stock {
        color: #dc2626;
        font-weight: 800;
    }

    .badge {
        display: inline-block;
        padding: 0.375rem 0.875rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .badge.cash {
        background: #d1fae5;
        color: #065f46;
    }

    .badge.credit {
        background: #fef3c7;
        color: #92400e;
    }

    .badge.expense {
        background: #fce7f3;
        color: #9d174d;
    }

    .badge.active {
        background: #d1fae5;
        color: #065f46;
    }

    .badge.inactive {
        background: #f3f4f6;
        color: #6b7280;
    }

    @media (max-width: 1024px) {
        .reports-nav {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    @media (max-width: 900px) {
        .filters-grid {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    @media (max-width: 640px) {
        .main-content {
            padding-left: 1rem !important;
            padding-right: 1rem !important;
        }

        .filters-grid {
            grid-template-columns: 1fr;
        }

        .filter-group.buttons {
            flex-direction: column;
        }

        .report-header-section {
            flex-direction: column;
            align-items: stretch;
        }

        .summary-cards-row {
            width: 100%;
            flex: 1 1 100%;
            justify-content: stretch;
        }

        .summary-cards-row .summary-card {
            min-width: 0;
            max-width: none;
            flex: 1 1 0;
            text-align: center;
            padding: 0.85rem 0.5rem;
        }

        .summary-cards-row .summary-value {
            font-size: 1rem;
        }

        .report-header-section > .summary-card {
            width: 100%;
            text-align: left;
        }

        .report-table {
            font-size: 0.825rem;
        }

        .report-table th,
        .report-table td {
            padding: 0.75rem;
        }
    }

    @media print {
        body {
            background: white;
        }

        .sidebar,
        .header,
        .breadcrumb,
        .reports-nav,
        .filters-section {
            display: none !important;
        }

        .main-content {
            padding: 0;
            background: white;
            margin-left: 0 !important;
            width: 100% !important;
        }

        .report-content {
            box-shadow: none;
            padding: 0;
            background: white;
            border: none;
        }
    }
</style>

</body>
</html>