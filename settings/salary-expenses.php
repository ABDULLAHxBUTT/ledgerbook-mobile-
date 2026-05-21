<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$success = '';
$error = '';

$employees = [];
try {
    $stmt = $pdo->query("SELECT * FROM employees WHERE status = 'ACTIVE' ORDER BY id ASC");
    $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
}

$expenseTypes = [
    'Rent',
    'Utilities',
    'Maintenance',
    'Office Supplies',
    'Transportation',
    'Marketing',
    'Other'
];

$paymentAccounts = [];
try {
    $stmt = $pdo->query("SELECT * FROM chart_of_accounts WHERE type IN ('ASSET', 'CAPITAL') ORDER BY code ASC");
    $paymentAccounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
}

$expenseAccounts = [];
try {
    $stmt = $pdo->query("SELECT * FROM chart_of_accounts WHERE type = 'EXPENSE' ORDER BY code ASC");
    $expenseAccounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_salary'])) {
    $date = trim($_POST['salary_date']);
    $employeeId = trim($_POST['employee_id']);
    $amount = trim($_POST['salary_amount']);
    $paymentAccountId = trim($_POST['payment_account_id']);
    $expenseAccountId = trim($_POST['expense_account_id']);
    $description = trim($_POST['salary_description'] ?? '');
    
    if (empty($date) || empty($employeeId) || empty($amount) || $amount <= 0 || empty($paymentAccountId) || empty($expenseAccountId)) {
        $error = 'Please fill all required fields';
    } else {
        try {
            $pdo->beginTransaction();
            
            $stmt = $pdo->prepare("INSERT INTO salary_payments (payment_date, employee_id, amount, payment_account_id, expense_account_id, description, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
            $stmt->execute([$date, $employeeId, $amount, $paymentAccountId, $expenseAccountId, $description]);
            $salaryPaymentId = $pdo->lastInsertId();
            
            $createdBy = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : NULL;
            $empName = '';
            $stmt = $pdo->prepare("SELECT first_name, last_name FROM employees WHERE id = ? LIMIT 1");
            $stmt->execute([$employeeId]);
            $emp = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($emp) {
                $empName = ($emp['first_name'] ?? '') . ' ' . ($emp['last_name'] ?? '');
            }
            
            $transactionDesc = "Salary Payment to " . $empName . " - " . ($description ?: '');
            $stmt = $pdo->prepare("INSERT INTO transactions (transaction_date, description, debit_account_id, credit_account_id, amount, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
            $stmt->execute([$date, $transactionDesc, $expenseAccountId, $paymentAccountId, $amount, $createdBy]);
            
            $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$amount, $expenseAccountId]);
            
            $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$amount, $paymentAccountId]);
            
            $pdo->commit();
            $success = 'Salary payment added successfully!';
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = 'Error: ' . $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_expense'])) {
    $date = trim($_POST['expense_date']);
    $type = trim($_POST['expense_type']);
    $paymentAccountId = trim($_POST['expense_payment_account_id']);
    $expenseAccountId = trim($_POST['expense_expense_account_id']);
    $description = trim($_POST['expense_description'] ?? '');
    $amount = trim($_POST['expense_amount']);
    
    if (empty($date) || empty($type) || empty($amount) || $amount <= 0 || empty($paymentAccountId) || empty($expenseAccountId)) {
        $error = 'Please fill all required fields';
    } else {
        try {
            $pdo->beginTransaction();
            
            $stmt = $pdo->prepare("INSERT INTO other_expenses (expense_date, expense_type, payment_account_id, expense_account_id, description, amount, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
            $stmt->execute([$date, $type, $paymentAccountId, $expenseAccountId, $description, $amount]);
            $otherExpenseId = $pdo->lastInsertId();
            
            $createdBy = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : NULL;
            
            $transactionDesc = "Expense - " . $type . " - " . ($description ?: '');
            $stmt = $pdo->prepare("INSERT INTO transactions (transaction_date, description, debit_account_id, credit_account_id, amount, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
            $stmt->execute([$date, $transactionDesc, $expenseAccountId, $paymentAccountId, $amount, $createdBy]);
            
            $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$amount, $expenseAccountId]);
            
            $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$amount, $paymentAccountId]);
            
            $pdo->commit();
            $success = 'Expense added successfully!';
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = 'Error: ' . $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_salary'])) {
    $paymentId = $_POST['payment_id'];
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("SELECT * FROM salary_payments WHERE id = ? LIMIT 1");
        $stmt->execute([$paymentId]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($payment) {
            $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$payment['amount'], $payment['expense_account_id']]);
            
            $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$payment['amount'], $payment['payment_account_id']]);
            
            $stmt = $pdo->prepare("DELETE FROM transactions WHERE description LIKE ? AND amount = ? AND transaction_date = ?");
            $empName = '';
            $stmt2 = $pdo->prepare("SELECT first_name, last_name FROM employees WHERE id = ? LIMIT 1");
            $stmt2->execute([$payment['employee_id']]);
            $emp = $stmt2->fetch(PDO::FETCH_ASSOC);
            if ($emp) {
                $empName = ($emp['first_name'] ?? '') . ' ' . ($emp['last_name'] ?? '');
            }
            $descPattern = "Salary Payment to " . $empName . "%";
            $stmt->execute([$descPattern, $payment['amount'], $payment['payment_date']]);
            
            $stmt = $pdo->prepare("DELETE FROM salary_payments WHERE id = ?");
            $stmt->execute([$paymentId]);
            
            $pdo->commit();
            $success = 'Salary payment deleted successfully!';
        }
    } catch(PDOException $e) {
        $pdo->rollBack();
        $error = 'Error: ' . $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_expense'])) {
    $expenseId = $_POST['expense_id'];
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("SELECT * FROM other_expenses WHERE id = ? LIMIT 1");
        $stmt->execute([$expenseId]);
        $expense = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($expense) {
            $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$expense['amount'], $expense['expense_account_id']]);
            
            $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$expense['amount'], $expense['payment_account_id']]);
            
            $stmt = $pdo->prepare("DELETE FROM transactions WHERE description LIKE ? AND amount = ? AND transaction_date = ?");
            $descPattern = "Expense - " . $expense['expense_type'] . "%";
            $stmt->execute([$descPattern, $expense['amount'], $expense['expense_date']]);
            
            $stmt = $pdo->prepare("DELETE FROM other_expenses WHERE id = ?");
            $stmt->execute([$expenseId]);
            
            $pdo->commit();
            $success = 'Expense deleted successfully!';
        }
    } catch(PDOException $e) {
        $pdo->rollBack();
        $error = 'Error: ' . $e->getMessage();
    }
}

$salaryPayments = [];
try {
    $stmt = $pdo->prepare("SELECT sp.*, e.first_name, e.last_name, e.salary_amount, 
                                  p.code as payment_account_code, p.name as payment_account_name,
                                  ex.code as expense_account_code, ex.name as expense_account_name
                           FROM salary_payments sp 
                           LEFT JOIN employees e ON sp.employee_id = e.id 
                           LEFT JOIN chart_of_accounts p ON sp.payment_account_id = p.id
                           LEFT JOIN chart_of_accounts ex ON sp.expense_account_id = ex.id
                           ORDER BY sp.payment_date DESC, sp.id DESC");
    $stmt->execute();
    $salaryPayments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    die("Error: " . $e->getMessage());
}

$otherExpenses = [];
try {
    $stmt = $pdo->prepare("SELECT oe.*, p.code as payment_account_code, p.name as payment_account_name,
                                  ex.code as expense_account_code, ex.name as expense_account_name
                           FROM other_expenses oe 
                           LEFT JOIN chart_of_accounts p ON oe.payment_account_id = p.id
                           LEFT JOIN chart_of_accounts ex ON oe.expense_account_id = ex.id
                           ORDER BY oe.expense_date DESC, oe.id DESC");
    $stmt->execute();
    $otherExpenses = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    die("Error: " . $e->getMessage());
}

$pageTitle = 'Salary & Expenses';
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
        <span class="breadcrumb-current">Salary & Expenses</span>
    </div>

    <h2 style="margin-bottom: 1.5rem; color: #333;">Salary & Expenses</h2>

    <?php if ($success): ?>
        <div class="success-message"><?php echo $success; ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error-message"><?php echo $error; ?></div>
    <?php endif; ?>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 1.5rem; margin-bottom: 1.5rem;">
        <div class="form-container">
            <h3 style="color: #333; margin-bottom: 1.25rem;">💼 Salary Payment</h3>
            <form method="POST" action="">
                <div class="form-group">
                    <label>Date</label>
                    <input type="date" name="salary_date" value="<?php echo date('Y-m-d'); ?>" required>
                </div>
                <div class="form-group">
                    <label>Employee</label>
                    <select name="employee_id" id="employee_id" required onchange="fetchEmployeeSalary()">
                        <option value="">Select Employee</option>
                        <?php foreach ($employees as $emp): ?>
                            <option value="<?php echo $emp['id']; ?>" data-salary="<?php echo $emp['salary_amount']; ?>">
                                <?php echo htmlspecialchars(($emp['first_name'] ?? '') . ' ' . ($emp['last_name'] ?? '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Salary Amount</label>
                    <input type="number" name="salary_amount" id="salary_amount" step="0.01" min="0.01" placeholder="0.00" required>
                </div>
                <div class="form-group">
                    <label>Payment Account (Asset)</label>
                    <select name="payment_account_id" id="payment_account_id" required>
                        <option value="">Select Account</option>
                        <?php foreach ($paymentAccounts as $acc): ?>
                            <option value="<?php echo $acc['id']; ?>">
                                <?php echo htmlspecialchars($acc['code'] . ' - ' . $acc['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Expense Account</label>
                    <select name="expense_account_id" id="expense_account_id" required>
                        <option value="">Select Account</option>
                        <?php foreach ($expenseAccounts as $acc): ?>
                            <option value="<?php echo $acc['id']; ?>">
                                <?php echo htmlspecialchars($acc['code'] . ' - ' . $acc['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Description (Optional)</label>
                    <input type="text" name="salary_description" placeholder="e.g., Monthly salary, Bonus, etc.">
                </div>
                <button type="submit" name="add_salary" class="btn-primary">
                    Pay Salary
                </button>
            </form>
        </div>

        <div class="form-container">
            <h3 style="color: #333; margin-bottom: 1.25rem;">💰 Other Expenses</h3>
            <form method="POST" action="">
                <div class="form-group">
                    <label>Date</label>
                    <input type="date" name="expense_date" value="<?php echo date('Y-m-d'); ?>" required>
                </div>
                <div class="form-group">
                    <label>Expense Type</label>
                    <select name="expense_type" required>
                        <option value="">Select Type</option>
                        <?php foreach ($expenseTypes as $type): ?>
                            <option value="<?php echo htmlspecialchars($type); ?>">
                                <?php echo htmlspecialchars($type); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Payment Account (Asset)</label>
                    <select name="expense_payment_account_id" required>
                        <option value="">Select Account</option>
                        <?php foreach ($paymentAccounts as $acc): ?>
                            <option value="<?php echo $acc['id']; ?>">
                                <?php echo htmlspecialchars($acc['code'] . ' - ' . $acc['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Expense Account</label>
                    <select name="expense_expense_account_id" required>
                        <option value="">Select Account</option>
                        <?php foreach ($expenseAccounts as $acc): ?>
                            <option value="<?php echo $acc['id']; ?>">
                                <?php echo htmlspecialchars($acc['code'] . ' - ' . $acc['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Amount</label>
                    <input type="number" name="expense_amount" step="0.01" min="0.01" placeholder="0.00" required>
                </div>
                <div class="form-group">
                    <label>Description (Optional)</label>
                    <input type="text" name="expense_description" placeholder="e.g., Office stationery, Electricity bill, etc.">
                </div>
                <button type="submit" name="add_expense" class="btn-primary">
                    Add Expense
                </button>
            </form>
        </div>
    </div>

    <div class="table-container">
        <h3 style="color: #333; margin-bottom: 1rem;">📋 Salary Payment History</h3>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Employee</th>
                    <th>Payment Account</th>
                    <th>Expense Account</th>
                    <th>Description</th>
                    <th>Amount</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($salaryPayments) > 0): ?>
                    <?php foreach ($salaryPayments as $payment): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($payment['payment_date']); ?></td>
                            <td>
                                <strong><?php echo htmlspecialchars(($payment['first_name'] ?? '') . ' ' . ($payment['last_name'] ?? '')); ?></strong>
                            </td>
                            <td>
                                <span style="background: #e3f2fd; color: #1976d2; padding: 0.25rem 0.75rem; border-radius: 10px; font-size: 0.8rem; font-weight: 600;">
                                    <?php echo htmlspecialchars(($payment['payment_account_code'] ?? '') . ' - ' . ($payment['payment_account_name'] ?? '-')); ?>
                                </span>
                            </td>
                            <td>
                                <span style="background: #ffebee; color: #c62828; padding: 0.25rem 0.75rem; border-radius: 10px; font-size: 0.8rem; font-weight: 600;">
                                    <?php echo htmlspecialchars(($payment['expense_account_code'] ?? '') . ' - ' . ($payment['expense_account_name'] ?? '-')); ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars($payment['description'] ?? '-'); ?></td>
                            <td style="color: #dc3545; font-weight: 600;">
                                PKR <?php echo number_format($payment['amount'], 2); ?>
                            </td>
                            <td>
                                <form method="POST" action="" style="margin: 0; display: inline;">
                                    <input type="hidden" name="payment_id" value="<?php echo $payment['id']; ?>">
                                    <button type="submit" name="delete_salary" class="btn-danger" onclick="return confirm('Are you sure?')">
                                        Delete
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" class="empty-state">No salary payments found</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="table-container">
        <h3 style="color: #333; margin-bottom: 1rem;">📜 Other Expenses History</h3>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Payment Account</th>
                    <th>Expense Account</th>
                    <th>Description</th>
                    <th>Amount</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($otherExpenses) > 0): ?>
                    <?php foreach ($otherExpenses as $expense): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($expense['expense_date']); ?></td>
                            <td>
                                <span style="background: #e9ecef; padding: 0.25rem 0.75rem; border-radius: 10px; font-size: 0.8rem; font-weight: 600;">
                                    <?php echo htmlspecialchars($expense['expense_type']); ?>
                                </span>
                            </td>
                            <td>
                                <span style="background: #e3f2fd; color: #1976d2; padding: 0.25rem 0.75rem; border-radius: 10px; font-size: 0.8rem; font-weight: 600;">
                                    <?php echo htmlspecialchars(($expense['payment_account_code'] ?? '') . ' - ' . ($expense['payment_account_name'] ?? '-')); ?>
                                </span>
                            </td>
                            <td>
                                <span style="background: #ffebee; color: #c62828; padding: 0.25rem 0.75rem; border-radius: 10px; font-size: 0.8rem; font-weight: 600;">
                                    <?php echo htmlspecialchars(($expense['expense_account_code'] ?? '') . ' - ' . ($expense['expense_account_name'] ?? '-')); ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars($expense['description'] ?? '-'); ?></td>
                            <td style="color: #dc3545; font-weight: 600;">
                                PKR <?php echo number_format($expense['amount'], 2); ?>
                            </td>
                            <td>
                                <form method="POST" action="" style="margin: 0; display: inline;">
                                    <input type="hidden" name="expense_id" value="<?php echo $expense['id']; ?>">
                                    <button type="submit" name="delete_expense" class="btn-danger" onclick="return confirm('Are you sure?')">
                                        Delete
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" class="empty-state">No other expenses found</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
    function fetchEmployeeSalary() {
        const select = document.getElementById('employee_id');
        const selectedOption = select.options[select.selectedIndex];
        const salaryInput = document.getElementById('salary_amount');
        
        if (selectedOption && selectedOption.dataset.salary) {
            salaryInput.value = parseFloat(selectedOption.dataset.salary).toFixed(2);
        } else {
            salaryInput.value = '';
        }
    }
</script>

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

    .success-message {
        background: #d4edda;
        color: #155724;
        padding: 1rem;
        border-radius: 8px;
        margin-bottom: 1rem;
        border: 1px solid #c3e6cb;
    }

    .error-message {
        background: #f8d7da;
        color: #721c24;
        padding: 1rem;
        border-radius: 8px;
        margin-bottom: 1rem;
        border: 1px solid #f5c6cb;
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
        overflow-x: auto;
    }

    .data-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.9rem;
        min-width: 800px;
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

    .btn-danger {
        background: #dc3545;
        color: white;
        border: none;
        padding: 0.4rem 0.8rem;
        border-radius: 6px;
        font-size: 0.85rem;
        font-weight: 500;
        cursor: pointer;
        transition: background 0.2s;
    }

    .btn-danger:hover {
        background: #c82333;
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
            font-size: 0.85rem;
            min-width: 750px;
        }

        .data-table th,
        .data-table td {
            padding: 0.7rem 0.75rem;
        }
    }

    @media (max-width: 600px) {
        .data-table {
            min-width: 700px;
        }
    }
</style>

</body>
</html>