<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$categories = [];
try {
    $stmt = $pdo->query("SELECT * FROM categories ORDER BY id ASC");
    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {}

$allItems = [];
try {
    $stmt = $pdo->query("SELECT * FROM items ORDER BY name ASC");
    $allItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {}

$filter_category = '';
$filter_item_id = '';

if (isset($_GET['filter_category'])) {
    $filter_category = trim($_GET['filter_category']);
}
if (isset($_GET['filter_item_id'])) {
    $filter_item_id = trim($_GET['filter_item_id']);
}

$items = [];
$finalItems = [];
try {
    $sql = "SELECT i.*, c.title as category_name 
            FROM items i 
            LEFT JOIN categories c ON i.category_id = c.id 
            WHERE 1=1";
    $params = [];
    
    if ($filter_category) {
        $sql .= " AND i.category_id = ?";
        $params[] = $filter_category;
    }
    if ($filter_item_id) {
        $sql .= " AND i.id = ?";
        $params[] = $filter_item_id;
    }
    
    $sql .= " ORDER BY i.name ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($items as $item) {
        $itemId = $item['id'];
        
        $stmtP = $pdo->prepare("SELECT COALESCE(SUM(quantity), 0) FROM purchase_items WHERE item_id = ?");
        $stmtP->execute([$itemId]);
        $totalPurchased = (float)$stmtP->fetchColumn();
        
        $stmtPr = $pdo->prepare("SELECT COALESCE(SUM(quantity), 0) FROM purchase_return_items WHERE item_id = ?");
        $stmtPr->execute([$itemId]);
        $totalPurchaseReturned = (float)$stmtPr->fetchColumn();
        
        $stmtS = $pdo->prepare("SELECT COALESCE(SUM(quantity), 0) FROM sale_items WHERE item_id = ?");
        $stmtS->execute([$itemId]);
        $totalSold = (float)$stmtS->fetchColumn();
        
        $stmtSr = $pdo->prepare("SELECT COALESCE(SUM(quantity), 0) FROM sale_return_items WHERE item_id = ?");
        $stmtSr->execute([$itemId]);
        $totalSaleReturned = (float)$stmtSr->fetchColumn();
        
        $item['total_purchased'] = $totalPurchased;
        $item['total_purchase_returned'] = $totalPurchaseReturned;
        $item['total_sold'] = $totalSold;
        $item['total_sale_returned'] = $totalSaleReturned;
        $item['net_purchased'] = $totalPurchased - $totalPurchaseReturned;
        $item['net_sold'] = $totalSold - $totalSaleReturned;
        $item['present_stock'] = $item['net_purchased'] - $item['net_sold'];
        
        $finalItems[] = $item;
    }
    
    $items = $finalItems;
} catch(PDOException $e) {
    $error = 'Error: ' . $e->getMessage();
}

$pageTitle = 'Stock Audit';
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
        <span class="breadcrumb-current">Stock Audit</span>
    </div>

    <div class="audit-container">
        <div class="audit-header">
            <h1>Stock Audit</h1>
            <div class="report-info">
                Report generated on: <?php echo date('d-m-Y'); ?>
            </div>
        </div>

        <div class="filters-container">
            <form method="GET" class="filters-form">
                <div class="filter-group">
                    <label>Category:</label>
                    <div class="searchable-dropdown">
                        <input type="text" class="dropdown-input" id="filter_category_input" name="filter_category_display" value="<?php 
                            if ($filter_category) {
                                foreach ($categories as $c) {
                                    if ($c['id'] == $filter_category) {
                                        echo htmlspecialchars($c['title']);
                                        break;
                                    }
                                }
                            }
                        ?>" placeholder="Search or select..." autocomplete="off">
                        <input type="hidden" id="filter_category" name="filter_category" value="<?php echo htmlspecialchars($filter_category); ?>">
                        <div class="dropdown-options" id="category_options">
                            <div class="dropdown-option" data-value="">All Categories</div>
                            <?php foreach ($categories as $c): ?>
                                <div class="dropdown-option" data-value="<?php echo $c['id']; ?>"><?php echo htmlspecialchars($c['title']); ?></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="filter-group">
                    <label>Item:</label>
                    <div class="searchable-dropdown">
                        <input type="text" class="dropdown-input" id="filter_item_input" name="filter_item_display" value="<?php 
                            if ($filter_item_id) {
                                foreach ($allItems as $i) {
                                    if ($i['id'] == $filter_item_id) {
                                        echo htmlspecialchars($i['name']);
                                        break;
                                    }
                                }
                            }
                        ?>" placeholder="Search or select item..." autocomplete="off">
                        <input type="hidden" id="filter_item_id" name="filter_item_id" value="<?php echo htmlspecialchars($filter_item_id); ?>">
                        <div class="dropdown-options" id="item_options">
                            <div class="dropdown-option" data-value="">All Items</div>
                            <?php foreach ($allItems as $i): ?>
                                <div class="dropdown-option" data-value="<?php echo $i['id']; ?>"><?php echo htmlspecialchars($i['name']); ?></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary">Search</button>
                    <a href="?" class="btn btn-secondary">Clear</a>
                </div>
            </form>
        </div>

        <div class="audit-table-container">
            <table class="audit-table">
                <thead>
                    <tr>
                        <th>SR#</th>
                        <th>CODE</th>
                        <th>ITEM</th>
                        <th>CATEGORY</th>
                        <th>TOTAL PURCHASED</th>
                        <th>PURCHASE RETURN</th>
                        <th>TOTAL SOLD</th>
                        <th>SALE RETURN</th>
                        <th>PRESENT STOCK</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $grandPurchased = 0;
                    $grandPurchaseReturned = 0;
                    $grandSold = 0;
                    $grandSaleReturned = 0;
                    $grandPresent = 0;
                    ?>
                    <?php if (count($items) > 0): ?>
                        <?php foreach ($items as $index => $item): ?>
                            <?php 
                            $grandPurchased += $item['total_purchased'];
                            $grandPurchaseReturned += $item['total_purchase_returned'];
                            $grandSold += $item['total_sold'];
                            $grandSaleReturned += $item['total_sale_returned'];
                            $grandPresent += $item['present_stock'];
                            ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td><?php echo htmlspecialchars($item['barcode'] ?? ''); ?></td>
                                <td class="item-name"><?php echo htmlspecialchars($item['name'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($item['category_name'] ?? ''); ?></td>
                                <td class="col-purchased"><?php echo number_format($item['total_purchased'], 2); ?></td>
                                <td class="col-return"><?php echo number_format($item['total_purchase_returned'], 2); ?></td>
                                <td class="col-sold"><?php echo number_format($item['total_sold'], 2); ?></td>
                                <td class="col-return"><?php echo number_format($item['total_sale_returned'], 2); ?></td>
                                <td class="col-present" style="color: <?php echo $item['present_stock'] > 0 ? '#28a745' : ($item['present_stock'] < 0 ? '#dc3545' : '#6c757d'); ?>">
                                    <?php echo number_format($item['present_stock'], 2); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" class="empty-message">No items found</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr class="footer-row">
                        <td colspan="4"><strong>TOTAL</strong></td>
                        <td class="col-purchased"><strong><?php echo number_format($grandPurchased, 2); ?></strong></td>
                        <td class="col-return"><strong><?php echo number_format($grandPurchaseReturned, 2); ?></strong></td>
                        <td class="col-sold"><strong><?php echo number_format($grandSold, 2); ?></strong></td>
                        <td class="col-return"><strong><?php echo number_format($grandSaleReturned, 2); ?></strong></td>
                        <td class="col-present" style="color: <?php echo $grandPresent > 0 ? '#28a745' : ($grandPresent < 0 ? '#dc3545' : '#6c757d'); ?>">
                            <strong><?php echo number_format($grandPresent, 2); ?></strong>
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="audit-actions">
            <button class="btn-print" onclick="window.print()">🖨️ Print</button>
        </div>
    </div>
</div>

<style>
    .main-content {
        padding-top: 70px;
        padding-left: 1.5rem;
        padding-right: 1.5rem;
        padding-bottom: 1.5rem;
        min-height: 100vh;
        background: #f8fafc;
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

    .audit-container {
        max-width: 1400px;
        margin: 0 auto;
    }

    .audit-header {
        background: white;
        padding: 1.5rem 2rem;
        border-radius: 16px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
        margin-bottom: 1.5rem;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 1rem;
    }

    .audit-header h1 {
        margin: 0;
        color: #1a202c;
        font-size: 1.75rem;
        font-weight: 800;
    }

    .report-info {
        color: #64748b;
        font-weight: 500;
    }

    .audit-table-container {
        background: white;
        padding: 1.5rem;
        border-radius: 16px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
        overflow-x: auto;
        margin-bottom: 1.5rem;
    }

    .audit-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.9rem;
    }

    .audit-table th,
    .audit-table td {
        padding: 1rem;
        text-align: left;
        border-bottom: 1px solid #e2e8f0;
    }

    .audit-table th {
        background: #f7fafc;
        font-weight: 700;
        color: #4a5568;
        text-transform: uppercase;
        font-size: 0.8rem;
        letter-spacing: 0.5px;
    }

    .audit-table tbody tr:hover {
        background: #f8f9fa;
    }

    .item-name {
        font-weight: 600;
        color: #1a202c;
    }

    .col-purchased {
        font-weight: 700;
        color: #007bff;
    }

    .col-sold {
        font-weight: 700;
        color: #e67e22;
    }

    .col-return {
        font-weight: 700;
        color: #dc3545;
    }

    .col-present {
        font-weight: 700;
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

    .empty-message {
        text-align: center;
        color: #999;
        padding: 4rem 2rem;
    }

    .filters-container {
        background: white;
        padding: 1.5rem;
        border-radius: 16px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.08);
        margin-bottom: 1.5rem;
    }

    .filters-form {
        display: flex;
        align-items: flex-end;
        gap: 1rem;
        flex-wrap: wrap;
    }

    .filter-group {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
        position: relative;
    }

    .filter-group label {
        font-size: 0.85rem;
        font-weight: 500;
        color: #333;
    }

    .filter-group input {
        padding: 0.5rem;
        border: 1px solid #ddd;
        border-radius: 8px;
        font-size: 0.9rem;
        width: 220px;
    }

    .searchable-dropdown {
        position: relative;
    }

    .dropdown-input {
        cursor: pointer;
        width: 220px;
    }

    .dropdown-options {
        display: none;
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        background: white;
        border: 1px solid #ddd;
        border-top: none;
        border-radius: 0 0 8px 8px;
        max-height: 200px;
        overflow-y: auto;
        z-index: 1000;
        box-shadow: 0 4px 10px rgba(0,0,0,0.1);
    }

    .dropdown-options.show {
        display: block;
    }

    .dropdown-option {
        padding: 0.5rem;
        cursor: pointer;
        font-size: 0.9rem;
        transition: background 0.15s;
    }

    .dropdown-option:hover {
        background: #f0f7ff;
    }

    .dropdown-option.selected {
        background: #e9ecef;
        font-weight: 500;
    }

    .filter-actions {
        display: flex;
        gap: 0.5rem;
    }

    .btn {
        display: inline-block;
        padding: 0.6rem 1.2rem;
        background: #007bff;
        color: white;
        text-decoration: none;
        border-radius: 8px;
        font-size: 0.9rem;
        border: none;
        cursor: pointer;
        transition: all 0.2s;
    }

    .btn:hover {
        background: #0056b3;
        transform: translateY(-1px);
    }

    .btn-primary {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    }

    .btn-primary:hover {
        background: linear-gradient(135deg, #5a6fd6 0%, #6a4190 100%);
    }

    .btn-secondary {
        background: #6c757d;
    }

    .btn-secondary:hover {
        background: #545b62;
    }

    .audit-actions {
        text-align: right;
    }

    .btn-print {
        padding: 0.85rem 2rem;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        border: none;
        border-radius: 12px;
        font-size: 1rem;
        font-weight: 600;
        cursor: pointer;
        box-shadow: 0 4px 15px rgba(102, 126, 234, 0.35);
        transition: all 0.3s;
    }

    .btn-print:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 20px rgba(102, 126, 234, 0.45);
    }

    @media print {
        .sidebar,
        .hamburger,
        header,
        .breadcrumb,
        .filters-container,
        .audit-actions {
            display: none !important;
        }
        .main-content {
            padding: 0 !important;
            background: white !important;
            margin: 0 !important;
        }
        .audit-table-container {
            box-shadow: none !important;
            border: 1px solid #e2e8f0;
        }
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    function initDropdown(inputId, optionsId, hiddenId) {
        const input = document.getElementById(inputId);
        const options = document.getElementById(optionsId);
        const hidden = document.getElementById(hiddenId);
        
        if (!input || !options) return;
        
        const allOptions = Array.from(options.querySelectorAll('.dropdown-option'));
        
        input.addEventListener('click', function(e) {
            e.stopPropagation();
            document.querySelectorAll('.dropdown-options').forEach(o => {
                if (o !== options) o.classList.remove('show');
            });
            options.classList.toggle('show');
        });
        
        input.addEventListener('input', function() {
            const search = this.value.toLowerCase();
            allOptions.forEach(option => {
                const text = option.textContent.toLowerCase();
                option.style.display = text.includes(search) ? 'block' : 'none';
            });
        });
        
        allOptions.forEach(option => {
            option.addEventListener('click', function() {
                input.value = this.textContent;
                if (hidden) {
                    hidden.value = this.getAttribute('data-value');
                }
                options.classList.remove('show');
            });
        });
    }
    
    initDropdown('filter_category_input', 'category_options', 'filter_category');
    initDropdown('filter_item_input', 'item_options', 'filter_item_id');
    
    document.addEventListener('click', function() {
        document.querySelectorAll('.dropdown-options').forEach(o => o.classList.remove('show'));
    });
});
</script>

</body>
</html>
