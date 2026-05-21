<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$success = '';
$error = '';
$view = isset($_GET['view']) ? $_GET['view'] : 'list';

$filter_category = '';
$filter_name = '';

$isEdit = false;
$itemId = null;
$category_id = '';
$barcode = '';
$name = '';
$details = '';
$manual_barcode = false;

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $deleteId = $_GET['delete'];
    try {
        $stmt = $pdo->prepare("DELETE FROM items WHERE id = ?");
        $stmt->execute([$deleteId]);
        $success = 'Item deleted successfully!';
    } catch(PDOException $e) {
        $error = 'Error deleting item: ' . $e->getMessage();
    }
}

if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $itemId = $_GET['edit'];
    $isEdit = true;
    try {
        $stmt = $pdo->prepare("SELECT * FROM items WHERE id = ?");
        $stmt->execute([$itemId]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($item) {
            $category_id = $item['category_id'] ?? '';
            $barcode = $item['barcode'] ?? '';
            $name = $item['name'] ?? '';
            $details = $item['details'] ?? '';
        }
    } catch(PDOException $e) {
        $error = 'Error loading item: ' . $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $category_id = !empty($_POST['category_id']) ? $_POST['category_id'] : NULL;
    $manual_barcode = isset($_POST['manual_barcode']) && $_POST['manual_barcode'] == '1';
    
    if ($manual_barcode && !empty($_POST['barcode'])) {
        $barcode = trim($_POST['barcode']);
    } else {
        try {
            $stmt = $pdo->query("SELECT MAX(id) as max_id FROM items");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $nextId = $result['max_id'] ? $result['max_id'] + 1 : 1;
            $barcode = 'ITM-' . str_pad($nextId, 6, '0', STR_PAD_LEFT);
        } catch(PDOException $e) {
            $barcode = 'ITM-000001';
        }
    }
    
    $name = trim($_POST['name']);
    $details = trim($_POST['details']);

    if (empty($name)) {
        $error = 'Item Name is required';
    } else {
        try {
            if ($isEdit) {
                $stmt = $pdo->prepare("UPDATE items SET category_id = ?, barcode = ?, name = ?, details = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$category_id, $barcode, $name, $details, $itemId]);
                $success = 'Item updated successfully!';
            } else {
                $stmt = $pdo->prepare("INSERT INTO items (category_id, barcode, name, details, purchase_rate, sale_rate, stock, status, created_at, updated_at) VALUES (?, ?, ?, ?, 0, 0, 0, 'ACTIVE', NOW(), NOW())");
                $stmt->execute([$category_id, $barcode, $name, $details]);
                $success = 'Item added successfully!';
                $category_id = '';
                $barcode = '';
                $name = '';
                $details = '';
            }
        } catch(PDOException $e) {
            $error = 'Error: ' . $e->getMessage();
        }
    }
}

$categories = [];
try {
    $stmt = $pdo->query("SELECT * FROM categories ORDER BY id ASC");
    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
}

$filter_category = isset($_GET['filter_category']) ? trim($_GET['filter_category']) : '';
$filter_name = isset($_GET['filter_name']) ? trim($_GET['filter_name']) : '';

$where = [];
$params = [];
if ($filter_category) {
    $where[] = "category_id = ?";
    $params[] = $filter_category;
}
if ($filter_name) {
    $where[] = "name LIKE ?";
    $params[] = "%$filter_name%";
}

$sql = "SELECT i.*, c.title as category_title FROM items i LEFT JOIN categories c ON i.category_id = c.id";
if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY i.id ASC";

$items = [];
try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $error = 'Error: ' . $e->getMessage();
}

$pageTitle = $isEdit ? 'Edit Item' : 'Item Management';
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
        <span class="breadcrumb-current"><?php echo $isEdit ? 'Edit Item' : 'Item Management'; ?></span>
    </div>

    <div class="view-toggle">
        <a href="?view=list" class="toggle-btn <?php echo $view == 'list' && !$isEdit ? 'active' : ''; ?>">Search</a>
        <a href="?view=new" class="toggle-btn <?php echo $view == 'new' || $isEdit ? 'active' : ''; ?>"><?php echo $isEdit ? 'Edit' : 'New Item'; ?></a>
    </div>

    <?php if ($success): ?>
        <div class="success-message">✅ <?php echo $success; ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error-message">❌ <?php echo $error; ?></div>
    <?php endif; ?>

    <?php if ($view == 'list'): ?>
        <div class="filters-container">
            <form method="GET" class="filters-form">
                <input type="hidden" name="view" value="list">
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
                    <label>Item Name:</label>
                    <input type="text" name="filter_name" value="<?php echo htmlspecialchars($filter_name); ?>" placeholder="Enter item name">
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary">Search</button>
                    <a href="?view=list" class="btn btn-secondary">Clear</a>
                </div>
            </form>
        </div>

        <div class="items-table-container">
            <table class="items-table">
                <thead>
                    <tr>
                        <th>SR#</th>
                        <th>BARCODE</th>
                        <th>ITEM NAME</th>
                        <th>CATEGORY</th>
                        <th>PURCHASE RATE</th>
                        <th>SALE RATE</th>
                        <th>STOCK</th>
                        <th>STATUS</th>
                        <th>ACTION</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($items) > 0): ?>
                        <?php foreach ($items as $index => $item): ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td><?php echo htmlspecialchars($item['barcode'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($item['name'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($item['category_title'] ?? ''); ?></td>
                                <td><?php echo number_format($item['purchase_rate'] ?? 0, 2); ?></td>
                                <td><?php echo number_format($item['sale_rate'] ?? 0, 2); ?></td>
                                <td><?php echo number_format($item['stock'] ?? 0, 2); ?></td>
                                <td class="status <?php echo strtolower($item['status'] ?? 'active'); ?>">
                                    <?php echo htmlspecialchars($item['status'] ?? 'ACTIVE'); ?>
                                </td>
                                <td class="actions">
                                    <a href="?edit=<?php echo $item['id']; ?>&view=new" class="action-btn" title="Edit" style="text-decoration: none; display: inline-flex; align-items: center; justify-content: center;">✏️</a>
                                    <button class="action-btn delete" title="Delete" onclick="if(confirm('Are you sure you want to delete this item?')) window.location.href='?delete=<?php echo $item['id']; ?>&view=<?php echo $view; ?>'">❌</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" class="empty-message">No items found</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="item-form-container">
            <div class="form-header">
                <h2><?php echo $isEdit ? 'Edit Item' : 'Add New Item'; ?></h2>
                <p>Fill in the item details below</p>
            </div>
            <form method="POST" action="" class="item-form" id="itemForm">
                <div class="form-section">
                    <div class="form-group">
                        <label>Category</label>
                        <div class="searchable-dropdown">
                            <input type="text" class="dropdown-input" id="category_input" name="category_display" value="<?php 
                                if ($category_id) {
                                    foreach ($categories as $c) {
                                        if ($c['id'] == $category_id) {
                                            echo htmlspecialchars($c['title']);
                                            break;
                                        }
                                    }
                                }
                            ?>" placeholder="Search or select category..." autocomplete="off">
                            <input type="hidden" id="category_id" name="category_id" value="<?php echo htmlspecialchars($category_id); ?>">
                            <div class="dropdown-options" id="category_select_options">
                                <div class="dropdown-option" data-value="">Select Category</div>
                                <?php foreach ($categories as $c): ?>
                                    <div class="dropdown-option" data-value="<?php echo $c['id']; ?>"><?php echo htmlspecialchars($c['title']); ?></div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Barcode</label>
                        <div class="barcode-group">
                            <input type="text" name="barcode" id="barcodeInput" value="<?php echo htmlspecialchars($barcode); ?>" <?php echo $isEdit ? '' : 'readonly'; ?> placeholder="Auto-generated">
                            <label class="manual-checkbox">
                                <input type="checkbox" name="manual_barcode" id="manualBarcode" value="1" <?php echo $manual_barcode || $isEdit ? 'checked' : ''; ?>>
                                <span>Manual Barcode</span>
                            </label>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Item Name <span class="required">*</span></label>
                        <input type="text" name="name" value="<?php echo htmlspecialchars($name); ?>" placeholder="Enter item name" required>
                    </div>

                    <div class="form-group">
                        <label>Details</label>
                        <textarea name="details" rows="3" placeholder="Enter item details"><?php echo htmlspecialchars($details); ?></textarea>
                    </div>
                </div>

                <div class="button-group">
                    <button type="submit" class="btn btn-primary">
                        <span class="btn-icon">💾</span>
                        <?php echo $isEdit ? 'Update Item' : 'Save Item'; ?>
                    </button>
                    <a href="?view=list" class="btn btn-secondary">
                        <span class="btn-icon">↩️</span>
                        Cancel
                    </a>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>

<style>
    .main-content {
        padding-top: 70px;
        padding-left: 1.25rem;
        padding-right: 1.25rem;
        padding-bottom: 1.25rem;
        min-height: 100vh;
        background: #f8fafc;
    }

    .breadcrumb {
        display: flex;
        align-items: center;
        gap: 0.625rem;
        margin-bottom: 0.75rem;
        padding: 0.5rem 0;
        background: transparent;
    }

    .breadcrumb-link {
        display: flex;
        align-items: center;
        gap: 0.375rem;
        color: #4b5563;
        text-decoration: none;
        font-weight: 500;
        font-size: 0.875rem;
    }

    .breadcrumb-link:hover {
        color: #111827;
        text-decoration: none;
    }

    .breadcrumb-icon {
        font-size: 0.875rem;
    }

    .breadcrumb-separator {
        color: #9ca3af;
        font-size: 0.875rem;
    }

    .breadcrumb-current {
        color: #111827;
        font-weight: 600;
        font-size: 0.875rem;
    }

    .view-toggle {
        display: flex;
        gap: 0.5rem;
        margin-bottom: 1.25rem;
        justify-content: flex-end;
    }

    .toggle-btn {
        padding: 0.4375rem 1.25rem;
        border: 1px solid #d1d5db;
        background: white;
        color: #4b5563;
        text-decoration: none;
        border-radius: 6px;
        font-size: 0.875rem;
        cursor: pointer;
        transition: all 0.15s;
    }

    .toggle-btn:hover {
        background: #f3f4f6;
        border-color: #9ca3af;
    }

    .toggle-btn.active {
        background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
        color: white;
        border-color: transparent;
        box-shadow: 0 2px 8px rgba(59, 130, 246, 0.3);
    }

    .success-message {
        background: #dcfce7;
        color: #166534;
        padding: 0.75rem 1rem;
        border-radius: 8px;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .error-message {
        background: #fee2e2;
        color: #991b1b;
        padding: 0.75rem 1rem;
        border-radius: 8px;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .filters-container {
        background: white;
        padding: 1.25rem;
        border-radius: 12px;
        box-shadow: 0 2px 12px rgba(0,0,0,0.06);
        margin-bottom: 1.25rem;
    }

    .filters-form {
        display: flex;
        align-items: flex-end;
        gap: 0.875rem;
        flex-wrap: wrap;
    }

    .filter-group {
        display: flex;
        flex-direction: column;
        gap: 0.375rem;
        position: relative;
    }

    .filter-group label {
        font-size: 0.8125rem;
        font-weight: 500;
        color: #475569;
    }

    .filter-group input {
        padding: 0.5rem 0.75rem;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        font-size: 0.875rem;
        width: 210px;
        transition: all 0.2s;
    }

    .filter-group input:focus {
        outline: none;
        border-color: #3b82f6;
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
    }

    .searchable-dropdown {
        position: relative;
    }

    .dropdown-input {
        cursor: pointer;
        width: 210px;
    }

    .dropdown-options {
        display: none;
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        background: white;
        border: 1px solid #e2e8f0;
        border-top: none;
        border-radius: 0 0 8px 8px;
        max-height: 200px;
        overflow-y: auto;
        z-index: 1000;
        box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    }

    .dropdown-options.show {
        display: block;
    }

    .dropdown-option {
        padding: 0.5rem 0.75rem;
        cursor: pointer;
        font-size: 0.875rem;
        transition: background 0.15s;
    }

    .dropdown-option:hover {
        background: #eff6ff;
    }

    .dropdown-option.selected {
        background: #e2e8f0;
        font-weight: 500;
    }

    .filter-actions {
        display: flex;
        gap: 0.5rem;
    }

    .btn {
        display: inline-block;
        padding: 0.5rem 1rem;
        background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
        color: white;
        text-decoration: none;
        border-radius: 8px;
        font-size: 0.875rem;
        font-weight: 500;
        border: none;
        cursor: pointer;
        transition: all 0.2s;
    }

    .btn:hover {
        background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
    }

    .btn-primary {
        background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    }

    .btn-primary:hover {
        background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
    }

    .btn-secondary {
        background: #64748b;
    }

    .btn-secondary:hover {
        background: #475569;
    }

    .items-table-container {
        background: white;
        padding: 0.875rem;
        border-radius: 12px;
        box-shadow: 0 2px 12px rgba(0,0,0,0.06);
        overflow-x: auto;
    }

    .items-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.875rem;
    }

    .items-table th,
    .items-table td {
        padding: 0.625rem;
        text-align: left;
        border-bottom: 1px solid #f1f5f9;
    }

    .items-table th {
        background: #f8fafc;
        font-weight: 600;
        color: #334155;
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .items-table tr:hover {
        background: #f8fafc;
    }

    .status {
        font-weight: 600;
        font-size: 0.8125rem;
    }

    .status.active {
        color: #22c55e;
    }

    .status.inactive {
        color: #ef4444;
    }

    .actions {
        display: flex;
        gap: 0.375rem;
    }

    .action-btn {
        background: none;
        border: none;
        cursor: pointer;
        font-size: 1.0625rem;
        padding: 0.25rem;
        border-radius: 6px;
        transition: all 0.2s;
    }

    .action-btn:hover {
        background: #f1f5f9;
    }

    .action-btn.delete:hover {
        background: #fee2e2;
    }

    .empty-message {
        text-align: center;
        color: #94a3b8;
        padding: 3rem 2rem;
    }

    .item-form-container {
        background: white;
        padding: 2rem;
        border-radius: 16px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.08);
        max-width: 650px;
    }

    .form-header {
        border-bottom: 2px solid #f1f5f9;
        padding-bottom: 1.5rem;
        margin-bottom: 1.75rem;
    }

    .form-header h2 {
        margin: 0;
        font-size: 1.5rem;
        font-weight: 700;
        color: #1e293b;
        letter-spacing: -0.3px;
    }

    .form-header p {
        margin: 0.5rem 0 0 0;
        font-size: 0.9375rem;
        color: #64748b;
    }

    .form-section {
        margin-bottom: 1rem;
    }

    .form-divider {
        border: none;
        border-top: 1px solid #f1f5f9;
        margin: 1.25rem 0;
    }

    .form-group {
        margin-bottom: 1.25rem;
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .form-group label {
        color: #334155;
        font-weight: 600;
        font-size: 0.875rem;
        letter-spacing: 0.2px;
    }

    .form-group label .required {
        color: #ef4444;
        font-weight: 700;
    }

    .barcode-group {
        display: flex;
        align-items: center;
        gap: 1rem;
        flex-wrap: wrap;
    }

    .barcode-group input {
        flex: 1;
        min-width: 200px;
    }

    .manual-checkbox {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        cursor: pointer;
        font-size: 0.875rem;
        color: #374151;
        font-weight: 500;
        white-space: nowrap;
    }

    .form-group input,
    .form-group textarea,
    .form-group select {
        padding: 0.625rem 0.875rem;
        border: 1.5px solid #e2e8f0;
        border-radius: 10px;
        font-size: 0.9375rem;
        width: 100%;
        transition: all 0.2s;
        background: #fafbfc;
    }

    .form-group input:focus,
    .form-group textarea:focus,
    .form-group select:focus {
        outline: none;
        border-color: #3b82f6;
        background: white;
        box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1);
    }

    .form-group input::placeholder,
    .form-group textarea::placeholder {
        color: #94a3b8;
    }

    .form-group textarea {
        resize: vertical;
        min-height: 80px;
    }

    .button-group {
        display: flex;
        gap: 1rem;
        margin-top: 1.75rem;
        padding-top: 1.5rem;
        border-top: 2px solid #f1f5f9;
    }

    .btn-icon {
        margin-right: 0.5rem;
    }

    @media (max-width: 900px) {
        .main-content {
            padding-left: 0.875rem !important;
            padding-right: 0.875rem !important;
        }

        .items-table-container {
            padding: 0.625rem;
        }

        .items-table {
            font-size: 0.8125rem;
        }

        .items-table th,
        .items-table td {
            padding: 0.5rem;
        }

        .filters-form {
            flex-direction: column;
            align-items: stretch;
        }

        .filter-group {
            width: 100%;
        }

        .filter-group input,
        .dropdown-input {
            width: 100% !important;
        }

        .searchable-dropdown {
            width: 100%;
        }

        .filter-actions {
            width: 100%;
            justify-content: flex-start;
        }

        .item-form-container {
            padding: 1.5rem;
        }

        .form-header {
            padding-bottom: 1.25rem;
            margin-bottom: 1.5rem;
        }

        .form-header h2 {
            font-size: 1.25rem;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .barcode-group {
            flex-direction: column;
            align-items: flex-start;
        }

        .barcode-group input {
            width: 100%;
            min-width: auto;
        }

        .button-group {
            flex-direction: column;
        }

        .btn {
            width: 100%;
            text-align: center;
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
    
    initDropdown('category_input', 'category_select_options', 'category_id');
    initDropdown('filter_category_input', 'category_options', 'filter_category');
    
    document.addEventListener('click', function() {
        document.querySelectorAll('.dropdown-options').forEach(o => o.classList.remove('show'));
    });
    
    const manualBarcode = document.getElementById('manualBarcode');
    const barcodeInput = document.getElementById('barcodeInput');
    
    if (manualBarcode && barcodeInput) {
        manualBarcode.addEventListener('change', function() {
            if (this.checked) {
                barcodeInput.readOnly = false;
                barcodeInput.style.background = '#fafbfc';
                <?php if (!$isEdit): ?>
                barcodeInput.value = '';
                <?php endif; ?>
            } else {
                barcodeInput.readOnly = true;
                barcodeInput.style.background = '#f3f4f6';
            }
        });
    }
});
</script>

</body>
</html>