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

$filter_name = '';
$filter_contact = '';
$filter_city = '';

$isEdit = false;
$supplierId = null;
$code = '';
$title = '';
$person = '';
$email = '';
$contact_no = '';
$city = '';
$address = '';
$cnic = '';
$bank_name = '';
$bank_title = '';
$bank_account = '';
$status = 'ACTIVE';

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $deleteId = $_GET['delete'];
    try {
        $pdo->beginTransaction();
        
        $accountCode = '2' . str_pad($deleteId, 4, '0', STR_PAD_LEFT);
        $stmt = $pdo->prepare("DELETE FROM chart_of_accounts WHERE code = ? AND type = 'LIABILITY'");
        $stmt->execute([$accountCode]);
        
        $stmt = $pdo->prepare("DELETE FROM suppliers WHERE id = ?");
        $stmt->execute([$deleteId]);
        
        $pdo->commit();
        $success = 'Supplier and account deleted successfully!';
    } catch(PDOException $e) {
        $pdo->rollBack();
        $error = 'Error deleting supplier: ' . $e->getMessage();
    }
}

if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $supplierId = $_GET['edit'];
    $isEdit = true;
    try {
        $stmt = $pdo->prepare("SELECT * FROM suppliers WHERE id = ?");
        $stmt->execute([$supplierId]);
        $supplier = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($supplier) {
            $code = '';
            $title = $supplier['person'] ?? $supplier['title'] ?? '';
            $person = $supplier['person'] ?? '';
            $email = $supplier['email'] ?? '';
            $contact_no = $supplier['contact_no'] ?? '';
            $city = $supplier['city'] ?? '';
            $address = $supplier['address'] ?? '';
            $cnic = $supplier['cnic'] ?? '';
            $bank_name = $supplier['bank_name'] ?? '';
            $bank_title = $supplier['bank_title'] ?? '';
            $bank_account = $supplier['bank_account'] ?? '';
            $status = $supplier['status'] ?? 'ACTIVE';
        }
    } catch(PDOException $e) {
        $error = 'Error loading supplier: ' . $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $code = '';
    $title = trim($_POST['person']);
    $person = trim($_POST['person']);
    $email = trim($_POST['email']);
    $contact_no = trim($_POST['contact_no']);
    $city = trim($_POST['city']);
    $address = trim($_POST['address']);
    $cnic = trim($_POST['cnic']);
    $bank_name = '';
    $bank_title = '';
    $bank_account = '';
    $status = isset($_POST['status']) ? $_POST['status'] : 'ACTIVE';

    if (empty($person)) {
        $error = 'Person name is required';
    } else {
        try {
            if ($isEdit) {
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare("UPDATE suppliers SET code = ?, title = ?, person = ?, email = ?, contact_no = ?, city = ?, address = ?, cnic = ?, bank_name = ?, bank_title = ?, bank_account = ?, status = ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$code, $title, $person, $email, $contact_no, $city, $address, $cnic, $bank_name, $bank_title, $bank_account, $status, $supplierId]);
                    
                    $accountCode = '2' . str_pad($supplierId, 4, '0', STR_PAD_LEFT);
                    $stmt = $pdo->prepare("UPDATE chart_of_accounts SET name = ?, updated_at = NOW() WHERE code = ? AND type = 'LIABILITY'");
                    $stmt->execute([$title, $accountCode]);
                    
                    $pdo->commit();
                    $success = 'Supplier and account updated successfully!';
                } catch(PDOException $e) {
                    $pdo->rollBack();
                    $error = 'Error: ' . $e->getMessage();
                }
            } else {
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare("INSERT INTO suppliers (code, title, person, email, contact_no, city, address, cnic, bank_name, bank_title, bank_account, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
                    $stmt->execute([$code, $title, $person, $email, $contact_no, $city, $address, $cnic, $bank_name, $bank_title, $bank_account, $status]);
                    
                    $supplierId = $pdo->lastInsertId();
                    
                    $subcatId = null;
                    $stmt = $pdo->prepare("SELECT id FROM subcategories WHERE name = ? LIMIT 1");
                    $stmt->execute(['Supplier']);
                    $subcat = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if (!$subcat) {
                        $stmt = $pdo->prepare("INSERT INTO subcategories (name, created_at, updated_at) VALUES (?, NOW(), NOW())");
                        $stmt->execute(['Supplier']);
                        $subcatId = $pdo->lastInsertId();
                    } else {
                        $subcatId = $subcat['id'];
                    }
                    
                    $accountCode = '2' . str_pad($supplierId, 4, '0', STR_PAD_LEFT);
                    $accountName = $title;
                    
                    $stmt = $pdo->prepare("INSERT INTO chart_of_accounts (code, name, type, parent_id, balance, status, created_at, updated_at) VALUES (?, ?, 'LIABILITY', ?, 0, 'ACTIVE', NOW(), NOW())");
                    $stmt->execute([$accountCode, $accountName, $subcatId]);
                    
                    $pdo->commit();
                    $success = 'Supplier added successfully! Account created in Liabilities.';
                    $code = '';
                    $title = '';
                    $person = '';
                    $email = '';
                    $contact_no = '';
                    $city = '';
                    $address = '';
                    $cnic = '';
                    $bank_name = '';
                    $bank_title = '';
                    $bank_account = '';
                    $status = 'ACTIVE';
                } catch(PDOException $e) {
                    $pdo->rollBack();
                    $error = 'Error: ' . $e->getMessage();
                }
            }
        } catch(PDOException $e) {
            $error = 'Error: ' . $e->getMessage();
        }
    }
}

$filter_name = isset($_GET['filter_name']) ? trim($_GET['filter_name']) : '';
$filter_contact = isset($_GET['filter_contact']) ? trim($_GET['filter_contact']) : '';
$filter_city = isset($_GET['filter_city']) ? trim($_GET['filter_city']) : '';

$where = [];
$params = [];
if ($filter_name) {
    $where[] = "title LIKE ?";
    $params[] = "%$filter_name%";
}
if ($filter_contact) {
    $where[] = "(contact_no LIKE ? OR email LIKE ?)";
    $params[] = "%$filter_contact%";
    $params[] = "%$filter_contact%";
}
if ($filter_city) {
    $where[] = "city LIKE ?";
    $params[] = "%$filter_city%";
}

$sql = "SELECT s.*, coa.balance as remaining_balance FROM suppliers s LEFT JOIN chart_of_accounts coa ON coa.code = CONCAT('2', LPAD(s.id, 4, '0')) AND coa.type = 'LIABILITY'";
if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY s.id ASC";

$suppliers = [];
try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $error = 'Error: ' . $e->getMessage();
}

$allSuppliers = [];
try {
    $stmt = $pdo->query("SELECT DISTINCT title, city FROM suppliers ORDER BY title ASC");
    $allSuppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
}

$pageTitle = $isEdit ? 'Edit Supplier' : 'Suppliers List';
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
        <span class="breadcrumb-current"><?php echo $isEdit ? 'Edit Supplier' : 'Suppliers List'; ?></span>
    </div>

    <div class="view-toggle">
        <a href="?view=list" class="toggle-btn <?php echo $view == 'list' && !$isEdit ? 'active' : ''; ?>">List</a>
        <a href="?view=new" class="toggle-btn <?php echo $view == 'new' || $isEdit ? 'active' : ''; ?>"><?php echo $isEdit ? 'Edit' : 'New'; ?></a>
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
                    <label>Supplier Name:</label>
                    <div class="searchable-dropdown">
                        <input type="text" class="dropdown-input" id="filter_name" name="filter_name" value="<?php echo htmlspecialchars($filter_name); ?>" placeholder="Search or select..." autocomplete="off">
                        <div class="dropdown-options" id="name_options">
                            <div class="dropdown-option" data-value="">All Suppliers</div>
                            <?php foreach ($allSuppliers as $s): ?>
                                <div class="dropdown-option" data-value="<?php echo htmlspecialchars($s['title']); ?>"><?php echo htmlspecialchars($s['title']); ?></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="filter-group">
                    <label>Phone or Email:</label>
                    <input type="text" name="filter_contact" value="<?php echo htmlspecialchars($filter_contact); ?>" placeholder="Enter phone or email">
                </div>
                <div class="filter-group">
                    <label>City:</label>
                    <div class="searchable-dropdown">
                        <input type="text" class="dropdown-input" id="filter_city" name="filter_city" value="<?php echo htmlspecialchars($filter_city); ?>" placeholder="Search or select..." autocomplete="off">
                        <div class="dropdown-options" id="city_options">
                            <div class="dropdown-option" data-value="">All Cities</div>
                            <?php 
                            $cities = [];
                            foreach ($allSuppliers as $s) {
                                if ($s['city'] && !in_array($s['city'], $cities)) {
                                    $cities[] = $s['city'];
                                }
                            }
                            sort($cities);
                            foreach ($cities as $c): ?>
                                <div class="dropdown-option" data-value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary">Filter</button>
                    <a href="?view=list" class="btn btn-secondary">Clear</a>
                </div>
            </form>
        </div>

        <div class="suppliers-table-container">
            <table class="suppliers-table">
                <thead>
                    <tr>
                        <th>SR#</th>
                        <th>PERSON</th>
                        <th>EMAIL</th>
                        <th>CONTACTNO</th>
                        <th>CITY</th>
                        <th>REMAINING BALANCE</th>
                        <th>ACTION</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($suppliers) > 0): ?>
                        <?php foreach ($suppliers as $index => $supplier): ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td style="cursor: pointer;" onclick="window.location.href='supplier-ledger.php?id=<?php echo $supplier['id']; ?>'">
                                    <?php echo htmlspecialchars($supplier['person'] ?? ''); ?>
                                </td>
                                <td><?php echo htmlspecialchars($supplier['email'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($supplier['contact_no'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($supplier['city'] ?? ''); ?></td>
                                <td style="font-weight: 600; color: <?php echo ($supplier['remaining_balance'] ?? 0) > 0 ? '#dc3545' : '#28a745'; ?>">
                                    PKR <?php echo number_format($supplier['remaining_balance'] ?? 0, 2); ?>
                                </td>
                                <td class="actions">
                                    <a href="supplier-ledger.php?id=<?php echo $supplier['id']; ?>" class="action-btn" title="Ledger" style="text-decoration: none; display: inline-flex; align-items: center; justify-content: center;">📋</a>
                                    <a href="?edit=<?php echo $supplier['id']; ?>&view=new" class="action-btn" title="Edit" style="text-decoration: none; display: inline-flex; align-items: center; justify-content: center;">✏️</a>
                                    <button class="action-btn delete" title="Delete" onclick="if(confirm('Are you sure you want to delete this supplier?')) window.location.href='?delete=<?php echo $supplier['id']; ?>&view=<?php echo $view; ?>'">❌</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="empty-message">No suppliers found</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="supplier-form-container">
            <div class="form-header">
                <h2><?php echo $isEdit ? 'Edit Supplier' : 'Add New Supplier'; ?></h2>
                <p>Fill in the supplier details below</p>
            </div>
            <form method="POST" action="" class="supplier-form" id="supplierForm">
                <div class="form-section">
                    <div class="form-group">
                        <label>Person Name <span class="required">*</span></label>
                        <input type="text" name="person" id="personInput" value="<?php echo htmlspecialchars($person); ?>" placeholder="Enter person name" required>
                    </div>

                    <div class="form-group">
                        <label>CNIC</label>
                        <input type="text" name="cnic" value="<?php echo htmlspecialchars($cnic); ?>" placeholder="Enter CNIC number">
                    </div>

                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" value="<?php echo htmlspecialchars($email); ?>" placeholder="Enter email address">
                    </div>

                    <div class="form-group">
                        <label>Contact Number</label>
                        <input type="text" name="contact_no" value="<?php echo htmlspecialchars($contact_no); ?>" placeholder="Enter contact number">
                    </div>

                    <div class="form-group">
                        <label>City</label>
                        <input type="text" name="city" value="<?php echo htmlspecialchars($city); ?>" placeholder="Enter city">
                    </div>

                    <div class="form-group">
                        <label>Address</label>
                        <textarea name="address" rows="3" placeholder="Enter complete address"><?php echo htmlspecialchars($address); ?></textarea>
                    </div>
                </div>

                <div class="button-group">
                    <button type="submit" class="btn btn-primary">
                        <span class="btn-icon">💾</span>
                        <?php echo $isEdit ? 'Update Supplier' : 'Save Supplier'; ?>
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
        gap: 0.5rem;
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
        background: #3b82f6;
        color: white;
        border-color: #3b82f6;
    }

    .success-message {
        background: #f0fdf4;
        color: #166534;
        padding: 0.75rem 1rem;
        border-radius: 6px;
        border: 1px solid #bbf7d0;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .error-message {
        background: #fef2f2;
        color: #991b1b;
        padding: 0.75rem 1rem;
        border-radius: 6px;
        border: 1px solid #fecaca;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .filters-container {
        background: white;
        padding: 1.25rem;
        border-radius: 8px;
        border: 1px solid #e5e7eb;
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
        background: #3b82f6;
        color: white;
        text-decoration: none;
        border-radius: 6px;
        font-size: 0.875rem;
        font-weight: 500;
        border: none;
        cursor: pointer;
        transition: background 0.15s;
    }

    .btn:hover {
        background: #2563eb;
    }

    .btn-primary {
        background: #3b82f6;
    }

    .btn-primary:hover {
        background: #2563eb;
    }

    .btn-secondary {
        background: #6b7280;
    }

    .btn-secondary:hover {
        background: #4b5563;
    }

    .suppliers-table-container {
        background: white;
        padding: 1rem;
        border-radius: 8px;
        border: 1px solid #e5e7eb;
        overflow-x: auto;
    }

    .suppliers-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.875rem;
    }

    .suppliers-table th,
    .suppliers-table td {
        padding: 0.75rem 0.875rem;
        text-align: left;
        border-bottom: 1px solid #e5e7eb;
    }

    .suppliers-table th {
        background: #f9fafb;
        font-weight: 600;
        color: #374151;
        font-size: 0.8125rem;
    }

    .suppliers-table tr:hover {
        background: #f9fafb;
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

    .supplier-form-container {
        background: white;
        padding: 2rem;
        border-radius: 8px;
        border: 1px solid #e5e7eb;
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
        margin: 1.5rem 0;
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

    .form-group input,
    .form-group textarea,
    .form-group select {
        padding: 0.5rem 0.75rem;
        border: 1px solid #d1d5db;
        border-radius: 6px;
        font-size: 0.875rem;
        width: 100%;
        transition: all 0.15s;
    }

    .form-group input:focus,
    .form-group textarea:focus,
    .form-group select:focus {
        outline: none;
        border-color: #3b82f6;
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
    }

    .form-group input::placeholder,
    .form-group textarea::placeholder {
        color: #9ca3af;
    }

    .form-group textarea {
        resize: vertical;
        min-height: 70px;
    }

    .button-group {
        display: flex;
        gap: 1rem;
        margin-top: 1.5rem;
        padding-top: 1.25rem;
        border-top: 1px solid #e5e7eb;
    }

    .btn-icon {
        margin-right: 0.5rem;
    }

    @media (max-width: 900px) {
        .main-content {
            padding-left: 0.875rem !important;
            padding-right: 0.875rem !important;
        }

        .suppliers-table-container {
            padding: 0.625rem;
        }

        .suppliers-table {
            font-size: 0.8125rem;
        }

        .suppliers-table th,
        .suppliers-table td {
            padding: 0.5rem;
        }

        .filters-form {
            flex-direction: column;
            align-items: stretch;
        }

        .filter-group {
            width: 100%;
        }

        .filter-group input {
            width: 100%;
        }

        .searchable-dropdown {
            width: 100%;
        }

        .filter-actions {
            width: 100%;
            justify-content: flex-start;
        }

        .supplier-form-container {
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
    function initDropdown(inputId, optionsId) {
        const input = document.getElementById(inputId);
        const options = document.getElementById(optionsId);
        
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
                const value = option.getAttribute('data-value').toLowerCase();
                option.style.display = value.includes(search) ? 'block' : 'none';
            });
        });
        
        allOptions.forEach(option => {
            option.addEventListener('click', function() {
                input.value = this.getAttribute('data-value');
                options.classList.remove('show');
                input.closest('form').dispatchEvent(new Event('submit'));
            });
        });
    }
    
    initDropdown('filter_name', 'name_options');
    initDropdown('filter_city', 'city_options');
    
    document.addEventListener('click', function() {
        document.querySelectorAll('.dropdown-options').forEach(o => o.classList.remove('show'));
    });
});
</script>

</body>
</html>