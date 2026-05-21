<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$supplierId = isset($_GET['id']) ? $_GET['id'] : null;
if (!$supplierId) {
    header('Location: supplier-management.php');
    exit;
}

$success = '';
$error = '';

$supplier = null;
$remainingBalance = 0;
$supplierAccountId = null;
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
    
    if (!$supplierAccount) {
        header('Location: supplier-management.php');
        exit;
    }
    
    $remainingBalance = $supplierAccount['balance'];
    $supplierAccountId = $supplierAccount['id'];
    
} catch(PDOException $e) {
    die("Error: " . $e->getMessage());
}

$accounts = [];
try {
    $stmt = $pdo->query("SELECT * FROM chart_of_accounts WHERE type = 'ASSET' ORDER BY code ASC");
    $accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $error = 'Error: ' . $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $date = trim($_POST['date'] ?? date('Y-m-d'));
    $amount = trim($_POST['amount'] ?? 0);
    $accountId = trim($_POST['account_id'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    
    $amount = (float)$amount;
    
    if ($amount <= 0) {
        $error = 'Amount must be greater than 0';
    } elseif ($amount > $remainingBalance) {
        $error = 'Amount cannot be greater than remaining balance (PKR ' . number_format($remainingBalance, 2) . ')';
    } elseif (empty($accountId)) {
        $error = 'Please select an account';
    } else {
        try {
            $pdo->beginTransaction();
            
            $transactionDate = $date;
            $description = "Payment to Supplier - " . ($supplier['person'] ?? '');
            $createdBy = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : NULL;
            
            $stmt = $pdo->prepare("INSERT INTO transactions (transaction_date, description, debit_account_id, credit_account_id, amount, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
            $stmt->execute([$transactionDate, $description, $supplierAccountId, $accountId, $amount, $createdBy]);
            
            $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$amount, $supplierAccountId]);
            
            $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$amount, $accountId]);
            
            $pdo->commit();
            $success = 'Payment made successfully!';
            
            $remainingBalance -= $amount;
            
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = 'Error: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'Payment to Supplier - ' . ($supplier['person'] ?? 'Supplier');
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
        <a href="supplier-management.php" class="breadcrumb-link">Suppliers List</a>
        <span class="breadcrumb-separator">›</span>
        <span class="breadcrumb-current">Make Payment</span>
    </div>

    <?php if ($success): ?>
        <div class="success-message"><?php echo $success; ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error-message"><?php echo $error; ?></div>
    <?php endif; ?>

    <div class="payment-container">
        <div class="supplier-info">
            <h1>Payment to <?php echo htmlspecialchars($supplier['person'] ?? 'Supplier'); ?></h1>
            <div class="balance-display">
                <div class="balance-label">Remaining Balance</div>
                <div class="balance-value" style="color: <?php echo $remainingBalance > 0 ? '#dc3545' : '#28a745'; ?>">
                    PKR <?php echo number_format($remainingBalance, 2); ?>
                </div>
            </div>
        </div>

        <form method="POST" action="" class="payment-form">
            <div class="form-group">
                <label>Date :</label>
                <input type="date" name="date" value="<?php echo htmlspecialchars(date('Y-m-d')); ?>" required>
            </div>

            <div class="form-group">
                <label>Amount :</label>
                <input type="number" name="amount" step="0.01" min="0" max="<?php echo $remainingBalance; ?>" placeholder="Enter amount" required>
                <small style="color: #666;">Max: PKR <?php echo number_format($remainingBalance, 2); ?></small>
            </div>

            <div class="form-group">
                <label>Pay From :</label>
                <select name="account_id" required>
                    <option value="">Select Account</option>
                    <?php foreach ($accounts as $acc): ?>
                        <option value="<?php echo $acc['id']; ?>">
                            <?php echo htmlspecialchars($acc['code'] . ' - ' . $acc['name'] . ' (PKR ' . number_format($acc['balance'], 2) . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label>Notes (Optional) :</label>
                <textarea name="notes" rows="3"></textarea>
            </div>

            <div class="button-group">
                <button type="submit" class="btn-submit">Make Payment</button>
                <a href="supplier-ledger.php?id=<?php echo $supplierId; ?>" class="btn-cancel">Cancel</a>
            </div>
        </form>
    </div>
</div>

<style>
    .main-content {
        padding-top: 70px;
        padding-left: 1.5rem;
        padding-right: 1.5rem;
        padding-bottom: 1.5rem;
        min-height: 100vh;
    }

    .breadcrumb {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        margin-bottom: 1.5rem;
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
        border-radius: 5px;
        margin-bottom: 1.5rem;
    }

    .error-message {
        background: #f8d7da;
        color: #721c24;
        padding: 1rem;
        border-radius: 5px;
        margin-bottom: 1.5rem;
    }

    .payment-container {
        max-width: 600px;
        margin: 0 auto;
    }

    .supplier-info {
        background: white;
        padding: 2rem;
        border-radius: 16px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        margin-bottom: 1.5rem;
        text-align: center;
    }

    .supplier-info h1 {
        margin: 0 0 1.5rem 0;
        color: #333;
        font-size: 1.5rem;
    }

    .balance-display {
        padding: 1.5rem;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        border-radius: 12px;
    }

    .balance-label {
        color: rgba(255,255,255,0.8);
        font-size: 0.9rem;
        margin-bottom: 0.5rem;
    }

    .balance-value {
        color: white;
        font-size: 2rem;
        font-weight: 700;
    }

    .payment-form {
        background: white;
        padding: 2rem;
        border-radius: 16px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    }

    .form-group {
        margin-bottom: 1.5rem;
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .form-group label {
        font-weight: 600;
        color: #333;
        font-size: 0.9rem;
    }

    .form-group input,
    .form-group select,
    .form-group textarea {
        padding: 0.75rem;
        border: 1px solid #ddd;
        border-radius: 8px;
        font-size: 0.9rem;
    }

    .form-group input:focus,
    .form-group select:focus,
    .form-group textarea:focus {
        outline: none;
        border-color: #007bff;
    }

    .button-group {
        display: flex;
        gap: 1rem;
        margin-top: 2rem;
    }

    .btn-submit {
        flex: 1;
        padding: 1rem;
        background: linear-gradient(135deg, #28a745 0%, #218838 100%);
        color: white;
        border: none;
        border-radius: 8px;
        font-size: 1rem;
        font-weight: 600;
        cursor: pointer;
    }

    .btn-submit:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(40, 167, 69, 0.4);
    }

    .btn-cancel {
        flex: 1;
        padding: 1rem;
        background: #6c757d;
        color: white;
        text-decoration: none;
        border-radius: 8px;
        font-size: 1rem;
        font-weight: 600;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .btn-cancel:hover {
        background: #545b62;
    }
</style>

</body>
</html>
