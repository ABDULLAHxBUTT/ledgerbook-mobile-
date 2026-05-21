<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$assets = [];
$liabilities = [];
$capital = [];
$income = [];
$expenses = [];

function groupAccountsBySubcategory($accounts) {
    $grouped = [];
    foreach ($accounts as $acc) {
        $subcatId = $acc['parent_id'] ?? null;
        if ($subcatId === null || $subcatId === '') {
            $grouped['No Subcategory'][] = $acc;
        } else {
            $grouped[$subcatId][] = $acc;
        }
    }
    return $grouped;
}

try {
    $stmt = $pdo->prepare("SELECT coa.*, sc.name as subcategory_name 
                           FROM chart_of_accounts coa 
                           LEFT JOIN subcategories sc ON coa.parent_id = sc.id 
                           WHERE coa.type = 'ASSET' 
                           ORDER BY sc.name, coa.code ASC");
    $stmt->execute();
    $assets = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $stmt = $pdo->prepare("SELECT coa.*, sc.name as subcategory_name 
                           FROM chart_of_accounts coa 
                           LEFT JOIN subcategories sc ON coa.parent_id = sc.id 
                           WHERE coa.type = 'LIABILITY' 
                           ORDER BY sc.name, coa.code ASC");
    $stmt->execute();
    $liabilities = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $stmt = $pdo->prepare("SELECT coa.*, sc.name as subcategory_name 
                           FROM chart_of_accounts coa 
                           LEFT JOIN subcategories sc ON coa.parent_id = sc.id 
                           WHERE coa.type = 'CAPITAL' 
                           ORDER BY sc.name, coa.code ASC");
    $stmt->execute();
    $capital = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $stmt = $pdo->prepare("SELECT coa.*, sc.name as subcategory_name 
                           FROM chart_of_accounts coa 
                           LEFT JOIN subcategories sc ON coa.parent_id = sc.id 
                           WHERE coa.type = 'INCOME' 
                           ORDER BY sc.name, coa.code ASC");
    $stmt->execute();
    $income = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $stmt = $pdo->prepare("SELECT coa.*, sc.name as subcategory_name 
                           FROM chart_of_accounts coa 
                           LEFT JOIN subcategories sc ON coa.parent_id = sc.id 
                           WHERE coa.type = 'EXPENSE' 
                           ORDER BY sc.name, coa.code ASC");
    $stmt->execute();
    $expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $totalAssets = 0;
    foreach ($assets as $acc) {
        $totalAssets += $acc['balance'];
    }
    
    $totalLiabilities = 0;
    foreach ($liabilities as $acc) {
        $totalLiabilities += $acc['balance'];
    }
    
    $totalCapital = 0;
    foreach ($capital as $acc) {
        $totalCapital += $acc['balance'];
    }
    
    $totalIncome = 0;
    foreach ($income as $acc) {
        $totalIncome += $acc['balance'];
    }
    
    $totalExpenses = 0;
    foreach ($expenses as $acc) {
        $totalExpenses += $acc['balance'];
    }
} catch(PDOException $e) {
    die("Error: " . $e->getMessage());
}

$pageTitle = 'Accounting Dashboard';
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
        <span class="breadcrumb-current">Accounting Dashboard</span>
    </div>

    <div class="accounting-nav">
        <a href="<?php echo BASE_PATH; ?>/settings.php" class="accounting-nav-btn">⚙️ Settings</a>
        <a href="<?php echo BASE_PATH; ?>/settings/accounting-dashboard.php" class="accounting-nav-btn active">📊 Dashboard</a>
        <a href="<?php echo BASE_PATH; ?>/settings/transactions.php" class="accounting-nav-btn">📋 Transactions</a>
        <a href="<?php echo BASE_PATH; ?>/settings/bulk-entry.php" class="accounting-nav-btn">📦 Bulk Entry</a>
        <a href="<?php echo BASE_PATH; ?>/settings/reports.php" class="accounting-nav-btn">📈 Reports</a>
        <a href="<?php echo BASE_PATH; ?>/settings/chartofaccounts.php" class="accounting-nav-btn">📊 Chart of Accounts</a>
    </div>

    <h1 style="color: #333; margin-bottom: 1.5rem;">Dashboard</h1>

    <div class="summary-cards">
        <div class="summary-card">
            <div class="summary-label">TOTAL ASSETS</div>
            <div class="summary-value">PKR <?php echo number_format($totalAssets, 2); ?></div>
        </div>
        <div class="summary-card">
            <div class="summary-label">TOTAL LIABILITIES</div>
            <div class="summary-value">PKR <?php echo number_format($totalLiabilities, 2); ?></div>
        </div>
        <div class="summary-card">
            <div class="summary-label">TOTAL CAPITAL</div>
            <div class="summary-value">PKR <?php echo number_format($totalCapital, 2); ?></div>
        </div>
        <div class="summary-card">
            <div class="summary-label">TOTAL INCOME</div>
            <div class="summary-value">PKR <?php echo number_format($totalIncome, 2); ?></div>
        </div>
        <div class="summary-card">
            <div class="summary-label">TOTAL EXPENSES</div>
            <div class="summary-value">PKR <?php echo number_format($totalExpenses, 2); ?></div>
        </div>
    </div>

    <div class="account-sections">
        <div class="account-section assets-section">
            <div class="section-header">
                <h3>ASSETS</h3>
                <span class="account-count"><?php echo count($assets); ?></span>
                <span class="section-icon">📋</span>
            </div>
            <div class="account-list">
                <?php if (count($assets) > 0): ?>
                    <?php 
                    $currentSubcat = null;
                    foreach ($assets as $acc): 
                        $subcatName = $acc['subcategory_name'] ?? 'No Subcategory';
                        if ($subcatName !== $currentSubcat):
                            $currentSubcat = $subcatName;
                    ?>
                        <div class="subcategory-header">
                            <?php echo htmlspecialchars(strtoupper($subcatName)); ?>
                        </div>
                    <?php endif; ?>
                        <div class="account-item">
                            <div class="account-code"><?php echo htmlspecialchars($acc['code']); ?></div>
                            <div class="account-name"><?php echo htmlspecialchars($acc['name']); ?></div>
                            <div class="account-balance">PKR <?php echo number_format($acc['balance'], 2); ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="no-accounts">No accounts</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="account-section liabilities-section">
            <div class="section-header">
                <h3>LIABILITIES</h3>
                <span class="account-count"><?php echo count($liabilities); ?></span>
                <span class="section-icon">🔗</span>
            </div>
            <div class="account-list">
                <?php if (count($liabilities) > 0): ?>
                    <?php 
                    $currentSubcat = null;
                    foreach ($liabilities as $acc): 
                        $subcatName = $acc['subcategory_name'] ?? 'No Subcategory';
                        if ($subcatName !== $currentSubcat):
                            $currentSubcat = $subcatName;
                    ?>
                        <div class="subcategory-header">
                            <?php echo htmlspecialchars(strtoupper($subcatName)); ?>
                        </div>
                    <?php endif; ?>
                        <div class="account-item">
                            <div class="account-code"><?php echo htmlspecialchars($acc['code']); ?></div>
                            <div class="account-name"><?php echo htmlspecialchars($acc['name']); ?></div>
                            <div class="account-balance">PKR <?php echo number_format($acc['balance'], 2); ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="no-accounts">No accounts</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="account-section capital-section">
            <div class="section-header">
                <h3>CAPITAL</h3>
                <span class="account-count"><?php echo count($capital); ?></span>
                <span class="section-icon">⭐</span>
            </div>
            <div class="account-list">
                <?php if (count($capital) > 0): ?>
                    <?php 
                    $currentSubcat = null;
                    foreach ($capital as $acc): 
                        $subcatName = $acc['subcategory_name'] ?? 'No Subcategory';
                        if ($subcatName !== $currentSubcat):
                            $currentSubcat = $subcatName;
                    ?>
                        <div class="subcategory-header">
                            <?php echo htmlspecialchars(strtoupper($subcatName)); ?>
                        </div>
                    <?php endif; ?>
                        <div class="account-item">
                            <div class="account-code"><?php echo htmlspecialchars($acc['code']); ?></div>
                            <div class="account-name"><?php echo htmlspecialchars($acc['name']); ?></div>
                            <div class="account-balance">PKR <?php echo number_format($acc['balance'], 2); ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="no-accounts">No accounts</div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="account-sections">
        <div class="account-section income-section">
            <div class="section-header">
                <h3>INCOME</h3>
                <span class="account-count"><?php echo count($income); ?></span>
                <span class="section-icon">💰</span>
            </div>
            <div class="account-list">
                <?php if (count($income) > 0): ?>
                    <?php 
                    $currentSubcat = null;
                    foreach ($income as $acc): 
                        $subcatName = $acc['subcategory_name'] ?? 'No Subcategory';
                        if ($subcatName !== $currentSubcat):
                            $currentSubcat = $subcatName;
                    ?>
                        <div class="subcategory-header">
                            <?php echo htmlspecialchars(strtoupper($subcatName)); ?>
                        </div>
                    <?php endif; ?>
                        <div class="account-item">
                            <div class="account-code"><?php echo htmlspecialchars($acc['code']); ?></div>
                            <div class="account-name"><?php echo htmlspecialchars($acc['name']); ?></div>
                            <div class="account-balance">PKR <?php echo number_format($acc['balance'], 2); ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="no-accounts">No accounts</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="account-section expenses-section">
            <div class="section-header">
                <h3>EXPENSES</h3>
                <span class="account-count"><?php echo count($expenses); ?></span>
                <span class="section-icon">📉</span>
            </div>
            <div class="account-list">
                <?php if (count($expenses) > 0): ?>
                    <?php 
                    $currentSubcat = null;
                    foreach ($expenses as $acc): 
                        $subcatName = $acc['subcategory_name'] ?? 'No Subcategory';
                        if ($subcatName !== $currentSubcat):
                            $currentSubcat = $subcatName;
                    ?>
                        <div class="subcategory-header">
                            <?php echo htmlspecialchars(strtoupper($subcatName)); ?>
                        </div>
                    <?php endif; ?>
                        <div class="account-item">
                            <div class="account-code"><?php echo htmlspecialchars($acc['code']); ?></div>
                            <div class="account-name"><?php echo htmlspecialchars($acc['name']); ?></div>
                            <div class="account-balance">PKR <?php echo number_format($acc['balance'], 2); ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="no-accounts">No accounts</div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="key-indicators">
        <h3>KEY INDICATORS</h3>
        <div class="indicator-item">
            <div class="indicator-icon assets-icon">🏦</div>
            <div class="indicator-label">TOTAL ASSETS</div>
            <div class="indicator-value">PKR <?php echo number_format($totalAssets, 2); ?></div>
        </div>
        <div class="indicator-item">
            <div class="indicator-icon liabilities-icon">📤</div>
            <div class="indicator-label">TOTAL LIABILITIES</div>
            <div class="indicator-value">PKR <?php echo number_format($totalLiabilities, 2); ?></div>
        </div>
        <div class="indicator-item">
            <div class="indicator-icon capital-icon">⭐</div>
            <div class="indicator-label">TOTAL CAPITAL</div>
            <div class="indicator-value">PKR <?php echo number_format($totalCapital, 2); ?></div>
        </div>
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

    h1 {
        color: #f8fafc !important;
        font-size: 1.8rem;
    }

    .summary-cards {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 1.5rem;
        margin-bottom: 1.5rem;
    }

    @media (min-width: 1200px) {
        .summary-cards {
            grid-template-columns: repeat(5, 1fr);
        }
    }

    .summary-card {
        background: rgba(0,0,0,0.3);
        padding: 1.5rem;
        border-radius: 12px;
        border: 1px solid rgba(255,255,255,0.1);
        text-align: center;
    }

    .summary-label {
        color: #94a3b8;
        font-size: 0.85rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-bottom: 0.5rem;
    }

    .summary-value {
        color: #f8fafc;
        font-size: 1.5rem;
        font-weight: 700;
    }

    .account-sections {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 1.5rem;
        margin-bottom: 1.5rem;
    }

    .account-section {
        background: linear-gradient(145deg, rgba(56, 78, 106, 0.4) 0%, rgba(15, 23, 42, 0.6) 100%);
        border-radius: 12px;
        border: 1px solid rgba(255,255,255,0.1);
        overflow: hidden;
    }

    .key-indicators {
        background: rgba(0,0,0,0.3);
        border-radius: 12px;
        border: 1px solid rgba(255,255,255,0.1);
        padding: 1.25rem;
        margin-top: 1.5rem;
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 1rem;
    }

    .key-indicators h3 {
        grid-column: 1 / -1;
        color: #cbd5e1;
        font-size: 0.9rem;
        font-weight: 600;
        margin: 0 0 0.5rem 0;
    }

    .section-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 1rem 1.25rem;
        border-bottom: 1px solid rgba(255,255,255,0.1);
    }

    .section-header h3 {
        color: #cbd5e1;
        font-size: 0.9rem;
        font-weight: 600;
        margin: 0;
    }

    .account-count {
        background: #3b82f6;
        color: white;
        font-size: 0.75rem;
        padding: 0.2rem 0.5rem;
        border-radius: 10px;
        font-weight: 600;
    }

    .section-icon {
        color: #94a3b8;
        font-size: 1rem;
    }

    .account-list {
        padding: 1rem;
        max-height: 300px;
        overflow-y: auto;
    }

    .subcategory-header {
        font-size: 0.85rem;
        font-weight: 700;
        color: #94a3b8;
        padding: 0.5rem 0;
        margin-bottom: 0.5rem;
        border-bottom: 1px solid rgba(255,255,255,0.1);
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .account-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 0.75rem;
        margin-bottom: 0.5rem;
        background: rgba(0,0,0,0.2);
        border-radius: 6px;
        border-left: 3px solid #3b82f6;
    }

    .liabilities-section .account-item {
        border-left-color: #f59e0b;
    }

    .capital-section .account-item {
        border-left-color: #10b981;
    }

    .income-section .account-item {
        border-left-color: #22c55e;
    }

    .expenses-section .account-item {
        border-left-color: #ef4444;
    }

    .account-code {
        color: #64748b;
        font-size: 0.8rem;
        font-weight: 600;
        min-width: 60px;
    }

    .account-name {
        color: #e2e8f0;
        font-size: 0.85rem;
        flex: 1;
        margin-left: 0.5rem;
    }

    .account-balance {
        color: #f8fafc;
        font-size: 0.85rem;
        font-weight: 600;
    }

    .no-accounts {
        color: #64748b;
        padding: 2rem;
        text-align: center;
        font-size: 0.9rem;
    }

    .indicator-item {
        margin-bottom: 1rem;
        padding: 1rem;
        background: rgba(255,255,255,0.05);
        border-radius: 8px;
        display: grid;
        grid-template-columns: 40px 1fr;
        gap: 0.75rem;
        align-items: center;
    }

    .indicator-icon {
        width: 40px;
        height: 40px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        font-size: 1.2rem;
    }

    .assets-icon {
        background: rgba(59, 130, 246, 0.2);
    }

    .liabilities-icon {
        background: rgba(239, 68, 68, 0.2);
    }

    .capital-icon {
        background: rgba(16, 185, 129, 0.2);
    }

    .indicator-label {
        color: #94a3b8;
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-bottom: 0.25rem;
    }

    .indicator-value {
        color: #f8fafc;
        font-size: 0.95rem;
        font-weight: 700;
    }

    @media (max-width: 1200px) {
        .account-sections {
            grid-template-columns: 1fr 1fr;
        }
    }

    @media (max-width: 900px) {
        .main-content {
            padding-left: 1rem !important;
            padding-right: 1rem !important;
        }

        .summary-cards {
            grid-template-columns: 1fr;
        }

        .account-sections {
            grid-template-columns: 1fr;
        }

        .key-indicators {
            grid-template-columns: 1fr;
        }
    }
</style>

</body>
</html>
