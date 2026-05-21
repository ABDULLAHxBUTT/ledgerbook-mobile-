<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$success = '';
$error = '';
$activeTab = isset($_GET['tab']) ? $_GET['tab'] : 'all';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add_account'])) {
        $name = trim($_POST['account_name']);
        $type = trim($_POST['account_type']);
        $subcategoryId = !empty($_POST['subcategory']) ? $_POST['subcategory'] : NULL;
        
        if (empty($name) || empty($type)) {
            $error = 'Account Name and Type are required';
        } else {
            try {
                $stmt = $pdo->query("SELECT MAX(id) as max_id FROM chart_of_accounts");
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                $nextCode = ($result['max_id'] + 1) * 1000;
                
                $stmt = $pdo->prepare("INSERT INTO chart_of_accounts (code, name, type, parent_id, balance, status, created_at, updated_at) VALUES (?, ?, ?, ?, 0, 'ACTIVE', NOW(), NOW())");
                $stmt->execute([$nextCode, $name, $type, $subcategoryId]);
                $success = 'Account added successfully!';
            } catch(PDOException $e) {
                $error = 'Error: ' . $e->getMessage();
            }
        }
    } elseif (isset($_POST['add_subcategory'])) {
        $name = trim($_POST['subcategory_name']);
        
        if (empty($name)) {
            $error = 'Subcategory Name is required';
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO subcategories (name, created_at, updated_at) VALUES (?, NOW(), NOW())");
                $stmt->execute([$name]);
                $success = 'Subcategory added successfully!';
            } catch(PDOException $e) {
                $error = 'Error: ' . $e->getMessage();
            }
        }
    } elseif (isset($_POST['delete_empty'])) {
        try {
            $stmt = $pdo->prepare("DELETE FROM chart_of_accounts WHERE balance = 0");
            $stmt->execute();
            $success = 'Empty accounts deleted successfully!';
        } catch(PDOException $e) {
            $error = 'Error: ' . $e->getMessage();
        }
    } elseif (isset($_POST['delete_account'])) {
        $accountId = $_POST['account_id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM chart_of_accounts WHERE id = ?");
            $stmt->execute([$accountId]);
            $success = 'Account deleted successfully!';
        } catch(PDOException $e) {
            $error = 'Error: ' . $e->getMessage();
        }
    } elseif (isset($_POST['delete_subcategory'])) {
        $subcategoryId = $_POST['subcategory_id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM subcategories WHERE id = ?");
            $stmt->execute([$subcategoryId]);
            $success = 'Subcategory deleted successfully!';
        } catch(PDOException $e) {
            $error = 'Error: ' . $e->getMessage();
        }
    } elseif (isset($_POST['subcategory_id_select']) && isset($_POST['account_id'])) {
        $accountId = $_POST['account_id'];
        $subcategoryId = !empty($_POST['subcategory_id_select']) ? $_POST['subcategory_id_select'] : NULL;
        try {
            $stmt = $pdo->prepare("UPDATE chart_of_accounts SET parent_id = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$subcategoryId, $accountId]);
            $success = 'Account subcategory updated successfully!';
        } catch(PDOException $e) {
            $error = 'Error: ' . $e->getMessage();
        }
    }
}

$assets = [];
$liabilities = [];
$capital = [];
$income = [];
$expenses = [];
$subcategories = [];

try {
    if ($activeTab == 'all' || $activeTab == 'assets') {
        $stmt = $pdo->prepare("SELECT coa.*, sc.name as subcategory_name FROM chart_of_accounts coa LEFT JOIN subcategories sc ON coa.parent_id = sc.id WHERE coa.type = 'ASSET' ORDER BY coa.code ASC");
        $stmt->execute();
        $assets = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    if ($activeTab == 'all' || $activeTab == 'liabilities') {
        $stmt = $pdo->prepare("SELECT coa.*, sc.name as subcategory_name FROM chart_of_accounts coa LEFT JOIN subcategories sc ON coa.parent_id = sc.id WHERE coa.type = 'LIABILITY' ORDER BY coa.code ASC");
        $stmt->execute();
        $liabilities = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    if ($activeTab == 'all' || $activeTab == 'capital') {
        $stmt = $pdo->prepare("SELECT coa.*, sc.name as subcategory_name FROM chart_of_accounts coa LEFT JOIN subcategories sc ON coa.parent_id = sc.id WHERE coa.type = 'CAPITAL' ORDER BY coa.code ASC");
        $stmt->execute();
        $capital = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    if ($activeTab == 'all' || $activeTab == 'income') {
        $stmt = $pdo->prepare("SELECT coa.*, sc.name as subcategory_name FROM chart_of_accounts coa LEFT JOIN subcategories sc ON coa.parent_id = sc.id WHERE coa.type = 'INCOME' ORDER BY coa.code ASC");
        $stmt->execute();
        $income = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    if ($activeTab == 'all' || $activeTab == 'expenses') {
        $stmt = $pdo->prepare("SELECT coa.*, sc.name as subcategory_name FROM chart_of_accounts coa LEFT JOIN subcategories sc ON coa.parent_id = sc.id WHERE coa.type = 'EXPENSE' ORDER BY coa.code ASC");
        $stmt->execute();
        $expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    $stmt = $pdo->query("SELECT * FROM subcategories ORDER BY name ASC");
    $subcategories = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    die("Error: " . $e->getMessage());
}

$pageTitle = 'Chart of Accounts';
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
        <span class="breadcrumb-current">Chart of Accounts</span>
    </div>

    <div class="accounting-nav">
        <a href="<?php echo BASE_PATH; ?>/settings.php" class="accounting-nav-btn">⚙️ Settings</a>
        <a href="<?php echo BASE_PATH; ?>/settings/accounting-dashboard.php" class="accounting-nav-btn">📊 Dashboard</a>
        <a href="<?php echo BASE_PATH; ?>/settings/transactions.php" class="accounting-nav-btn">📋 Transactions</a>
        <a href="<?php echo BASE_PATH; ?>/settings/bulk-entry.php" class="accounting-nav-btn">📦 Bulk Entry</a>
        <a href="<?php echo BASE_PATH; ?>/settings/reports.php" class="accounting-nav-btn">📈 Reports</a>
        <a href="<?php echo BASE_PATH; ?>/settings/chartofaccounts.php" class="accounting-nav-btn active">📊 Chart of Accounts</a>
    </div>

    <div class="top-bar">
        <h1>Chart of Accounts</h1>
        <div class="top-buttons">
            <button class="btn-add-account" onclick="openModal()">
                <span>+</span>
                <span>Add Account</span>
            </button>
            <form method="POST" action="" style="margin: 0;">
                <button type="submit" name="delete_empty" class="btn-delete-empty">
                    <span>🗑️</span>
                    <span>Delete Empty Accounts</span>
                </button>
            </form>
        </div>
    </div>

    <?php if ($success): ?>
        <div class="success-message"><?php echo $success; ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error-message"><?php echo $error; ?></div>
    <?php endif; ?>

    <div class="search-bar">
        <div class="search-input-wrapper">
            <span class="search-icon">🔍</span>
            <input type="text" class="search-input" placeholder="Search by name, code or sub-category..." id="searchInput">
        </div>
        <div class="filter-tabs">
            <a href="?tab=all" class="filter-tab <?php echo $activeTab == 'all' ? 'active' : ''; ?>">All</a>
            <a href="?tab=assets" class="filter-tab <?php echo $activeTab == 'assets' ? 'active' : ''; ?>">Assets</a>
            <a href="?tab=liabilities" class="filter-tab <?php echo $activeTab == 'liabilities' ? 'active' : ''; ?>">Liabilities</a>
            <a href="?tab=capital" class="filter-tab <?php echo $activeTab == 'capital' ? 'active' : ''; ?>">Capital</a>
            <a href="?tab=income" class="filter-tab <?php echo $activeTab == 'income' ? 'active' : ''; ?>">Income</a>
            <a href="?tab=expenses" class="filter-tab <?php echo $activeTab == 'expenses' ? 'active' : ''; ?>">Expenses</a>
        </div>
    </div>

    <div class="content-grid">
        <div class="accounts-section">
            <?php if ($activeTab == 'all' || $activeTab == 'assets'): ?>
                <div class="account-type-section">
                    <div class="section-header">
                        <h3>Asset Accounts</h3>
                        <span class="account-count"><?php echo count($assets); ?></span>
                    </div>
                    <div class="account-list">
                        <?php if (count($assets) > 0): ?>
                            <?php foreach ($assets as $acc): ?>
                                <div class="account-item">
                                    <div class="account-left">
                                        <div class="account-title">
                                            <span class="account-code"><?php echo htmlspecialchars($acc['code']); ?></span>
                                            <span class="account-name">-</span>
                                            <span class="account-name"><?php echo htmlspecialchars($acc['name']); ?></span>
                                        </div>
                                        <div class="account-subcategory">
                                            <span>Display Subcategory</span>
                                            <form method="POST" action="" style="width: 100%; margin: 0;">
                                                <input type="hidden" name="account_id" value="<?php echo $acc['id']; ?>">
                                                <select class="subcategory-select" name="subcategory_id_select" onchange="this.form.submit()">
                                                    <option value="">No Subcategory</option>
                                                    <?php foreach ($subcategories as $sc): ?>
                                                        <option value="<?php echo $sc['id']; ?>" <?php echo $acc['parent_id'] == $sc['id'] ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($sc['name']); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <input type="hidden" name="action" value="update_subcategory">
                                                <button type="submit" name="update_subcategory" style="display: none;"></button>
                                            </form>
                                        </div>
                                    </div>
                                    <div class="account-right">
                                        <div class="account-balance">
                                            PKR <?php echo number_format($acc['balance'], 2); ?>
                                        </div>
                                        <div class="account-status">
                                            <?php echo $acc['balance'] > 0 ? '✓ Has transactions' : 'No transactions'; ?>
                                        </div>
                                        <div class="account-actions">
                                            <button class="action-btn edit" title="Edit">✏️</button>
                                            <form method="POST" action="" style="margin: 0; display: inline;">
                                                <input type="hidden" name="account_id" value="<?php echo $acc['id']; ?>">
                                                <button type="submit" name="delete_account" class="action-btn delete" title="Delete" onclick="return confirm('Are you sure?')">🗑️</button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="no-accounts">No asset accounts found</div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($activeTab == 'all' || $activeTab == 'liabilities'): ?>
                <div class="account-type-section">
                    <div class="section-header">
                        <h3>Liability Accounts</h3>
                        <span class="account-count"><?php echo count($liabilities); ?></span>
                    </div>
                    <div class="account-list">
                        <?php if (count($liabilities) > 0): ?>
                            <?php foreach ($liabilities as $acc): ?>
                                <div class="account-item">
                                    <div class="account-left">
                                        <div class="account-title">
                                            <span class="account-code"><?php echo htmlspecialchars($acc['code']); ?></span>
                                            <span class="account-name">-</span>
                                            <span class="account-name"><?php echo htmlspecialchars($acc['name']); ?></span>
                                        </div>
                                        <div class="account-subcategory">
                                            <span>Display Subcategory</span>
                                            <form method="POST" action="" style="width: 100%; margin: 0;">
                                                <input type="hidden" name="account_id" value="<?php echo $acc['id']; ?>">
                                                <select class="subcategory-select" name="subcategory_id_select" onchange="this.form.submit()">
                                                    <option value="">No Subcategory</option>
                                                    <?php foreach ($subcategories as $sc): ?>
                                                        <option value="<?php echo $sc['id']; ?>" <?php echo $acc['parent_id'] == $sc['id'] ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($sc['name']); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <input type="hidden" name="action" value="update_subcategory">
                                                <button type="submit" name="update_subcategory" style="display: none;"></button>
                                            </form>
                                        </div>
                                    </div>
                                    <div class="account-right">
                                        <div class="account-balance">
                                            PKR <?php echo number_format($acc['balance'], 2); ?>
                                        </div>
                                        <div class="account-status">
                                            <?php echo $acc['balance'] > 0 ? '✓ Has transactions' : 'No transactions'; ?>
                                        </div>
                                        <div class="account-actions">
                                            <button class="action-btn edit" title="Edit">✏️</button>
                                            <form method="POST" action="" style="margin: 0; display: inline;">
                                                <input type="hidden" name="account_id" value="<?php echo $acc['id']; ?>">
                                                <button type="submit" name="delete_account" class="action-btn delete" title="Delete" onclick="return confirm('Are you sure?')">🗑️</button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="no-accounts">No liability accounts found</div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($activeTab == 'all' || $activeTab == 'capital'): ?>
                <div class="account-type-section">
                    <div class="section-header">
                        <h3>Capital Accounts</h3>
                        <span class="account-count"><?php echo count($capital); ?></span>
                    </div>
                    <div class="account-list">
                        <?php if (count($capital) > 0): ?>
                            <?php foreach ($capital as $acc): ?>
                                <div class="account-item">
                                    <div class="account-left">
                                        <div class="account-title">
                                            <span class="account-code"><?php echo htmlspecialchars($acc['code']); ?></span>
                                            <span class="account-name">-</span>
                                            <span class="account-name"><?php echo htmlspecialchars($acc['name']); ?></span>
                                        </div>
                                        <div class="account-subcategory">
                                            <span>Display Subcategory</span>
                                            <form method="POST" action="" style="width: 100%; margin: 0;">
                                                <input type="hidden" name="account_id" value="<?php echo $acc['id']; ?>">
                                                <select class="subcategory-select" name="subcategory_id_select" onchange="this.form.submit()">
                                                    <option value="">No Subcategory</option>
                                                    <?php foreach ($subcategories as $sc): ?>
                                                        <option value="<?php echo $sc['id']; ?>" <?php echo $acc['parent_id'] == $sc['id'] ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($sc['name']); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <input type="hidden" name="action" value="update_subcategory">
                                                <button type="submit" name="update_subcategory" style="display: none;"></button>
                                            </form>
                                        </div>
                                    </div>
                                    <div class="account-right">
                                        <div class="account-balance">
                                            PKR <?php echo number_format($acc['balance'], 2); ?>
                                        </div>
                                        <div class="account-status">
                                            <?php echo $acc['balance'] > 0 ? '✓ Has transactions' : 'No transactions'; ?>
                                        </div>
                                        <div class="account-actions">
                                            <button class="action-btn edit" title="Edit">✏️</button>
                                            <form method="POST" action="" style="margin: 0; display: inline;">
                                                <input type="hidden" name="account_id" value="<?php echo $acc['id']; ?>">
                                                <button type="submit" name="delete_account" class="action-btn delete" title="Delete" onclick="return confirm('Are you sure?')">🗑️</button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="no-accounts">No capital accounts found</div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($activeTab == 'all' || $activeTab == 'income'): ?>
                <div class="account-type-section">
                    <div class="section-header">
                        <h3>Income Accounts</h3>
                        <span class="account-count"><?php echo count($income); ?></span>
                    </div>
                    <div class="account-list">
                        <?php if (count($income) > 0): ?>
                            <?php foreach ($income as $acc): ?>
                                <div class="account-item">
                                    <div class="account-left">
                                        <div class="account-title">
                                            <span class="account-code"><?php echo htmlspecialchars($acc['code']); ?></span>
                                            <span class="account-name">-</span>
                                            <span class="account-name"><?php echo htmlspecialchars($acc['name']); ?></span>
                                        </div>
                                        <div class="account-subcategory">
                                            <span>Display Subcategory</span>
                                            <form method="POST" action="" style="width: 100%; margin: 0;">
                                                <input type="hidden" name="account_id" value="<?php echo $acc['id']; ?>">
                                                <select class="subcategory-select" name="subcategory_id_select" onchange="this.form.submit()">
                                                    <option value="">No Subcategory</option>
                                                    <?php foreach ($subcategories as $sc): ?>
                                                        <option value="<?php echo $sc['id']; ?>" <?php echo $acc['parent_id'] == $sc['id'] ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($sc['name']); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <input type="hidden" name="action" value="update_subcategory">
                                                <button type="submit" name="update_subcategory" style="display: none;"></button>
                                            </form>
                                        </div>
                                    </div>
                                    <div class="account-right">
                                        <div class="account-balance">
                                            PKR <?php echo number_format($acc['balance'], 2); ?>
                                        </div>
                                        <div class="account-status">
                                            <?php echo $acc['balance'] > 0 ? '✓ Has transactions' : 'No transactions'; ?>
                                        </div>
                                        <div class="account-actions">
                                            <button class="action-btn edit" title="Edit">✏️</button>
                                            <form method="POST" action="" style="margin: 0; display: inline;">
                                                <input type="hidden" name="account_id" value="<?php echo $acc['id']; ?>">
                                                <button type="submit" name="delete_account" class="action-btn delete" title="Delete" onclick="return confirm('Are you sure?')">🗑️</button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="no-accounts">No income accounts found</div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($activeTab == 'all' || $activeTab == 'expenses'): ?>
                <div class="account-type-section">
                    <div class="section-header">
                        <h3>Expense Accounts</h3>
                        <span class="account-count"><?php echo count($expenses); ?></span>
                    </div>
                    <div class="account-list">
                        <?php if (count($expenses) > 0): ?>
                            <?php foreach ($expenses as $acc): ?>
                                <div class="account-item">
                                    <div class="account-left">
                                        <div class="account-title">
                                            <span class="account-code"><?php echo htmlspecialchars($acc['code']); ?></span>
                                            <span class="account-name">-</span>
                                            <span class="account-name"><?php echo htmlspecialchars($acc['name']); ?></span>
                                        </div>
                                        <div class="account-subcategory">
                                            <span>Display Subcategory</span>
                                            <form method="POST" action="" style="width: 100%; margin: 0;">
                                                <input type="hidden" name="account_id" value="<?php echo $acc['id']; ?>">
                                                <select class="subcategory-select" name="subcategory_id_select" onchange="this.form.submit()">
                                                    <option value="">No Subcategory</option>
                                                    <?php foreach ($subcategories as $sc): ?>
                                                        <option value="<?php echo $sc['id']; ?>" <?php echo $acc['parent_id'] == $sc['id'] ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($sc['name']); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <input type="hidden" name="action" value="update_subcategory">
                                                <button type="submit" name="update_subcategory" style="display: none;"></button>
                                            </form>
                                        </div>
                                    </div>
                                    <div class="account-right">
                                        <div class="account-balance">
                                            PKR <?php echo number_format($acc['balance'], 2); ?>
                                        </div>
                                        <div class="account-status">
                                            <?php echo $acc['balance'] > 0 ? '✓ Has transactions' : 'No transactions'; ?>
                                        </div>
                                        <div class="account-actions">
                                            <button class="action-btn edit" title="Edit">✏️</button>
                                            <form method="POST" action="" style="margin: 0; display: inline;">
                                                <input type="hidden" name="account_id" value="<?php echo $acc['id']; ?>">
                                                <button type="submit" name="delete_account" class="action-btn delete" title="Delete" onclick="return confirm('Are you sure?')">🗑️</button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="no-accounts">No expense accounts found</div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="subcategory-section">
            <div class="subcategory-card">
                <h3>Create Sub-Category</h3>
                <p class="subcategory-desc">Manage sub-categories for account grouping and selection.</p>
                <form method="POST" action="">
                    <div class="form-group">
                        <label>Sub-Category Name</label>
                        <input type="text" name="subcategory_name" placeholder="e.g., Bank Accounts" required>
                    </div>
                    <button type="submit" name="add_subcategory" class="btn-create-subcategory">
                        <span>+</span>
                        <span>Create Sub-Category</span>
                    </button>
                </form>
            </div>
            <div class="subcategory-list-card">
                <h3>CREATED SUB-CATEGORIES</h3>
                <div class="subcategory-list">
                    <?php if (count($subcategories) > 0): ?>
                        <?php foreach ($subcategories as $sc): ?>
                            <div class="subcategory-tag-wrapper">
                                <span class="subcategory-tag"><?php echo htmlspecialchars($sc['name']); ?></span>
                                <form method="POST" action="" style="margin: 0; display: inline;">
                                    <input type="hidden" name="subcategory_id" value="<?php echo $sc['id']; ?>">
                                    <button type="submit" name="delete_subcategory" class="delete-subcategory-btn" onclick="return confirm('Are you sure you want to delete this subcategory?')">×</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p style="color: #64748b; font-size: 0.9rem;">No subcategories yet</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="addAccountModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Add Account</h2>
            <button class="modal-close" onclick="closeModal()">&times;</button>
        </div>
        <form method="POST" action="" class="modal-form">
            <div class="form-group">
                <label>Account Name</label>
                <input type="text" name="account_name" required>
            </div>
            <div class="form-group">
                <label>Account Type</label>
                <select name="account_type" required>
                    <option value="">Select Type</option>
                    <option value="ASSET">Asset</option>
                    <option value="LIABILITY">Liability</option>
                    <option value="CAPITAL">Capital</option>
                    <option value="INCOME">Income</option>
                    <option value="EXPENSE">Expense</option>
                </select>
            </div>
            <div class="form-group">
                <label>Sub-Category</label>
                <select name="subcategory">
                    <option value="">No Subcategory</option>
                    <?php foreach ($subcategories as $sc): ?>
                        <option value="<?php echo $sc['id']; ?>"><?php echo htmlspecialchars($sc['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="modal-buttons">
                <button type="button" class="btn-cancel" onclick="closeModal()">Cancel</button>
                <button type="submit" name="add_account" class="btn-save">Save Account</button>
            </div>
        </form>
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

    .top-buttons {
        display: flex;
        gap: 1rem;
    }

    .btn-add-account {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.7rem 1.5rem;
        background: linear-gradient(135deg, #818cf8 0%, #6366f1 100%);
        color: white;
        border: none;
        border-radius: 8px;
        font-size: 0.9rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s;
    }

    .btn-add-account:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(99, 102, 241, 0.4);
    }

    .btn-delete-empty {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.7rem 1.5rem;
        background: #dc2626;
        color: white;
        border: none;
        border-radius: 8px;
        font-size: 0.9rem;
        font-weight: 600;
        cursor: pointer;
        transition: background 0.2s;
    }

    .btn-delete-empty:hover {
        background: #b91c1c;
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

    .search-bar {
        display: flex;
        gap: 1rem;
        margin-bottom: 1.5rem;
        background: rgba(255,255,255,0.05);
        padding: 1rem;
        border-radius: 12px;
        border: 1px solid rgba(255,255,255,0.1);
        flex-wrap: wrap;
    }

    .search-input-wrapper {
        flex: 1;
        display: flex;
        align-items: center;
        gap: 0.5rem;
        background: rgba(0,0,0,0.3);
        padding: 0.7rem 1rem;
        border-radius: 8px;
        border: 1px solid rgba(255,255,255,0.1);
        min-width: 300px;
    }

    .search-icon {
        color: #64748b;
    }

    .search-input {
        flex: 1;
        background: none;
        border: none;
        color: #e2e8f0;
        font-size: 0.9rem;
        outline: none;
    }

    .search-input::placeholder {
        color: #64748b;
    }

    .filter-tabs {
        display: flex;
        gap: 0.5rem;
        flex-wrap: wrap;
    }

    .filter-tab {
        padding: 0.5rem 1rem;
        background: rgba(255,255,255,0.05);
        color: #94a3b8;
        text-decoration: none;
        border-radius: 8px;
        font-size: 0.9rem;
        border: 1px solid rgba(255,255,255,0.1);
        transition: all 0.2s;
    }

    .filter-tab:hover {
        background: rgba(255,255,255,0.1);
    }

    .filter-tab.active {
        background: #3b82f6;
        color: white;
        border-color: #3b82f6;
    }

    .content-grid {
        display: grid;
        grid-template-columns: 1fr 320px;
        gap: 1.5rem;
    }

    .account-type-section {
        background: linear-gradient(145deg, rgba(56, 78, 106, 0.4) 0%, rgba(15, 23, 42, 0.6) 100%);
        border-radius: 12px;
        border: 1px solid rgba(255,255,255,0.1);
        overflow: hidden;
        margin-bottom: 1.5rem;
        border-left: 4px solid #3b82f6;
    }

    .section-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 1rem 1.25rem;
        background: rgba(0,0,0,0.2);
    }

    .section-header h3 {
        color: #cbd5e1;
        font-size: 0.95rem;
        font-weight: 600;
        margin: 0;
    }

    .account-count {
        background: #3b82f6;
        color: white;
        font-size: 0.8rem;
        padding: 0.25rem 0.6rem;
        border-radius: 12px;
        font-weight: 600;
    }

    .account-list {
        padding: 1rem;
    }

    .account-item {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        padding: 1rem;
        margin-bottom: 0.75rem;
        background: rgba(0,0,0,0.2);
        border-radius: 8px;
        flex-wrap: wrap;
        gap: 1rem;
    }

    .account-left {
        flex: 1;
        min-width: 250px;
    }

    .account-title {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        margin-bottom: 0.75rem;
    }

    .account-code {
        color: #60a5fa;
        font-size: 0.9rem;
        font-weight: 600;
    }

    .account-name {
        color: #e2e8f0;
        font-size: 0.9rem;
        font-weight: 500;
    }

    .account-subcategory {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .account-subcategory span {
        color: #64748b;
        font-size: 0.8rem;
    }

    .subcategory-select {
        padding: 0.5rem;
        background: rgba(255,255,255,0.05);
        color: #e2e8f0;
        border: 1px solid rgba(255,255,255,0.1);
        border-radius: 6px;
        width: 100%;
        max-width: 250px;
    }
    
    .subcategory-select option {
        background: #1e293b;
        color: #e2e8f0;
    }

    .account-right {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        gap: 0.5rem;
    }

    .account-balance {
        color: #f8fafc;
        font-size: 1rem;
        font-weight: 700;
    }

    .account-status {
        color: #64748b;
        font-size: 0.8rem;
    }

    .account-actions {
        display: flex;
        gap: 0.5rem;
    }

    .action-btn {
        padding: 0.5rem 0.75rem;
        border: none;
        border-radius: 6px;
        cursor: pointer;
        font-size: 0.9rem;
        transition: background 0.2s;
    }

    .action-btn.edit {
        background: #475569;
        color: #e2e8f0;
    }

    .action-btn.edit:hover {
        background: #334155;
    }

    .action-btn.delete {
        background: #dc2626;
        color: white;
    }

    .action-btn.delete:hover {
        background: #b91c1c;
    }

    .no-accounts {
        color: #64748b;
        padding: 2rem;
        text-align: center;
        font-size: 0.9rem;
    }

    .subcategory-section {
        position: sticky;
        top: 80px;
        height: fit-content;
    }

    .subcategory-card {
        background: rgba(0,0,0,0.3);
        border-radius: 12px;
        border: 1px solid rgba(255,255,255,0.1);
        padding: 1.5rem;
        margin-bottom: 1.5rem;
    }

    .subcategory-card h3 {
        color: #f8fafc;
        font-size: 1.1rem;
        margin: 0 0 0.5rem 0;
    }

    .subcategory-desc {
        color: #94a3b8;
        font-size: 0.85rem;
        margin-bottom: 1.25rem;
    }

    .subcategory-list-card {
        background: rgba(0,0,0,0.3);
        border-radius: 12px;
        border: 1px solid rgba(255,255,255,0.1);
        padding: 1.5rem;
    }

    .subcategory-list-card h3 {
        color: #94a3b8;
        font-size: 0.85rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin: 0 0 1rem 0;
    }

    .subcategory-list {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
    }

    .subcategory-tag-wrapper {
        display: flex;
        align-items: center;
        background: rgba(255,255,255,0.05);
        border-radius: 20px;
        border: 1px solid rgba(255,255,255,0.1);
        overflow: hidden;
    }
    
    .subcategory-tag {
        color: #cbd5e1;
        padding: 0.4rem 0.9rem;
        font-size: 0.85rem;
    }
    
    .delete-subcategory-btn {
        background: #dc2626;
        color: white;
        border: none;
        padding: 0.4rem 0.7rem;
        cursor: pointer;
        font-size: 1rem;
        font-weight: bold;
        transition: background 0.2s;
    }
    
    .delete-subcategory-btn:hover {
        background: #b91c1c;
    }

    .form-group {
        margin-bottom: 1.25rem;
    }

    .form-group label {
        display: block;
        color: #cbd5e1;
        font-size: 0.9rem;
        font-weight: 500;
        margin-bottom: 0.5rem;
    }

    .form-group input,
    .form-group select {
        width: 100%;
        padding: 0.75rem;
        background: rgba(0,0,0,0.3);
        color: #e2e8f0;
        border: 1px solid rgba(255,255,255,0.1);
        border-radius: 6px;
        font-size: 0.9rem;
    }

    .form-group input:focus,
    .form-group select:focus {
        outline: none;
        border-color: #60a5fa;
    }

    .form-group input::placeholder {
        color: #64748b;
    }

    .btn-create-subcategory {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        padding: 0.8rem;
        background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
        color: white;
        border: none;
        border-radius: 8px;
        font-size: 0.9rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s;
    }

    .btn-create-subcategory:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(59, 130, 246, 0.4);
    }

    .modal {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0,0,0,0.7);
        z-index: 1000;
        align-items: center;
        justify-content: center;
    }

    .modal.active {
        display: flex;
    }

    .modal-content {
        background: linear-gradient(145deg, #1e293b 0%, #0f172a 100%);
        border-radius: 12px;
        border: 1px solid rgba(255,255,255,0.1);
        width: 100%;
        max-width: 500px;
        margin: 1rem;
    }

    .modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid rgba(255,255,255,0.1);
    }

    .modal-header h2 {
        color: #f8fafc;
        font-size: 1.2rem;
        margin: 0;
    }

    .modal-close {
        background: none;
        border: none;
        color: #94a3b8;
        font-size: 1.5rem;
        cursor: pointer;
        padding: 0;
        width: 30px;
        height: 30px;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .modal-close:hover {
        color: #e2e8f0;
    }

    .modal-form {
        padding: 1.5rem;
    }

    .modal-buttons {
        display: flex;
        gap: 1rem;
        justify-content: flex-end;
        margin-top: 1.5rem;
    }

    .btn-cancel {
        padding: 0.7rem 1.5rem;
        background: #64748b;
        color: white;
        border: none;
        border-radius: 8px;
        font-size: 0.9rem;
        font-weight: 500;
        cursor: pointer;
    }

    .btn-cancel:hover {
        background: #475569;
    }

    .btn-save {
        padding: 0.7rem 1.5rem;
        background: linear-gradient(135deg, #818cf8 0%, #6366f1 100%);
        color: white;
        border: none;
        border-radius: 8px;
        font-size: 0.9rem;
        font-weight: 600;
        cursor: pointer;
    }

    .btn-save:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(99, 102, 241, 0.4);
    }

    @media (max-width: 1024px) {
        .content-grid {
            grid-template-columns: 1fr;
        }

        .subcategory-section {
            position: static;
        }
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

        .top-buttons {
            width: 100%;
            flex-wrap: wrap;
        }

        .btn-add-account,
        .btn-delete-empty {
            flex: 1;
            justify-content: center;
        }

        .search-bar {
            flex-direction: column;
        }

        .search-input-wrapper {
            min-width: auto;
            width: 100%;
        }

        .account-item {
            flex-direction: column;
        }

        .account-right {
            align-items: flex-start;
            width: 100%;
        }
    }
</style>

<script>
    function openModal() {
        document.getElementById('addAccountModal').classList.add('active');
    }

    function closeModal() {
        document.getElementById('addAccountModal').classList.remove('active');
    }

    document.getElementById('addAccountModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeModal();
        }
    });
</script>

</body>
</html>
