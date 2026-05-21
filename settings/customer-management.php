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

if (isset($_GET['add_city']) && !empty($_GET['add_city'])) {
    $newCity = trim($_GET['add_city']);
    try {
        $stmt = $pdo->prepare("INSERT INTO cities (name, created_at, updated_at) VALUES (?, NOW(), NOW())");
        $stmt->execute([$newCity]);
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
        exit;
    } catch(PDOException $e) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

if (isset($_GET['add_area']) && !empty($_GET['add_area'])) {
    $newArea = trim($_GET['add_area']);
    $cityId = isset($_GET['city_id']) ? $_GET['city_id'] : null;
    try {
        $stmt = $pdo->prepare("INSERT INTO areas (name, city_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())");
        $stmt->execute([$newArea, $cityId]);
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
        exit;
    } catch(PDOException $e) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $deleteId = $_GET['delete'];
    try {
        $pdo->beginTransaction();
        
        $accountCode = '1' . str_pad($deleteId, 4, '0', STR_PAD_LEFT);
        $stmt = $pdo->prepare("DELETE FROM chart_of_accounts WHERE code = ? AND type = 'ASSET'");
        $stmt->execute([$accountCode]);
        
        $stmt = $pdo->prepare("DELETE FROM customers WHERE id = ?");
        $stmt->execute([$deleteId]);
        
        $pdo->commit();
        $success = 'Customer and account deleted successfully!';
    } catch(PDOException $e) {
        $pdo->rollBack();
        $error = 'Error deleting customer: ' . $e->getMessage();
    }
}

$isEdit = false;
$customerId = null;
$title = '';
$first_name = '';
$last_name = '';
$cnic = '';
$email = '';
$contact_no = '';
$city_id = '';
$area_id = '';
$address = '';
$registration_date = date('Y-m-d');

if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $customerId = $_GET['edit'];
    $isEdit = true;
    try {
        $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
        $stmt->execute([$customerId]);
        $customer = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($customer) {
            $title = $customer['title'] ?? '';
            $first_name = $customer['first_name'] ?? '';
            $last_name = $customer['last_name'] ?? '';
            $cnic = $customer['cnic'] ?? '';
            $email = $customer['email'] ?? '';
            $contact_no = $customer['contact_no'] ?? '';
            $city_id = $customer['city_id'] ?? '';
            $area_id = $customer['area_id'] ?? '';
            $address = $customer['address'] ?? '';
            $registration_date = $customer['registration_date'] ?? date('Y-m-d');
        }
    } catch(PDOException $e) {
        $error = 'Error loading customer: ' . $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $title = trim($_POST['title']);
    $first_name = trim($_POST['first_name']);
    $last_name = trim($_POST['last_name']);
    $cnic = trim($_POST['cnic']);
    $email = trim($_POST['email']);
    $contact_no = trim($_POST['contact_no']);
    $city_id = trim($_POST['city_id']);
    $area_id = trim($_POST['area_id']);
    $address = trim($_POST['address']);
    $registration_date = trim($_POST['registration_date']);
    $customerName = trim(($title ? $title . ' ' : '') . $first_name . ' ' . $last_name);

    try {
        $pdo->beginTransaction();
        
        if ($isEdit) {
            $stmt = $pdo->prepare("UPDATE customers SET title = ?, first_name = ?, last_name = ?, cnic = ?, email = ?, contact_no = ?, city_id = ?, area_id = ?, address = ?, registration_date = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$title, $first_name, $last_name, $cnic, $email, $contact_no, $city_id, $area_id, $address, $registration_date, $customerId]);
            
            $accountCode = '1' . str_pad($customerId, 4, '0', STR_PAD_LEFT);
            $stmt = $pdo->prepare("UPDATE chart_of_accounts SET name = ?, updated_at = NOW() WHERE code = ? AND type = 'ASSET'");
            $stmt->execute([$customerName, $accountCode]);
            
            $success = 'Customer and account updated successfully!';
        } else {
            $stmt = $pdo->prepare("INSERT INTO customers (title, first_name, last_name, cnic, email, contact_no, city_id, area_id, address, registration_date, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
            $stmt->execute([$title, $first_name, $last_name, $cnic, $email, $contact_no, $city_id, $area_id, $address, $registration_date]);
            $newCustomerId = $pdo->lastInsertId();
            
            $subcatId = null;
            $stmt = $pdo->prepare("SELECT id FROM subcategories WHERE name = ? LIMIT 1");
            $stmt->execute(['Customer']);
            $subcat = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$subcat) {
                $stmt = $pdo->prepare("INSERT INTO subcategories (name, created_at, updated_at) VALUES (?, NOW(), NOW())");
                $stmt->execute(['Customer']);
                $subcatId = $pdo->lastInsertId();
            } else {
                $subcatId = $subcat['id'];
            }
            
            $accountCode = '1' . str_pad($newCustomerId, 4, '0', STR_PAD_LEFT);
            
            $stmt = $pdo->prepare("INSERT INTO chart_of_accounts (code, name, type, parent_id, balance, status, created_at, updated_at) VALUES (?, ?, 'ASSET', ?, 0, 'ACTIVE', NOW(), NOW())");
            $stmt->execute([$accountCode, $customerName, $subcatId]);
            
            $success = 'Customer added successfully! Account created in Assets.';
            $title = '';
            $first_name = '';
            $last_name = '';
            $cnic = '';
            $email = '';
            $contact_no = '';
            $city_id = '';
            $area_id = '';
            $address = '';
            $registration_date = date('Y-m-d');
        }
        
        $pdo->commit();
    } catch(PDOException $e) {
        $pdo->rollBack();
        $error = 'Error: ' . $e->getMessage();
    }
}

$cities = [];
try {
    $stmt = $pdo->query("SELECT * FROM cities ORDER BY name ASC");
    $cities = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
}

$areas = [];
try {
    $stmt = $pdo->query("SELECT * FROM areas ORDER BY name ASC");
    $areas = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
}

$customers = [];
try {
    $sql = "SELECT c.*, ci.name as city_name, a.name as area_name, coa.balance as remaining_balance
            FROM customers c 
            LEFT JOIN cities ci ON c.city_id = ci.id 
            LEFT JOIN areas a ON c.area_id = a.id 
            LEFT JOIN chart_of_accounts coa ON coa.code = CONCAT('1', LPAD(c.id, 4, '0')) AND coa.type = 'ASSET'
            ORDER BY c.id ASC";
    $stmt = $pdo->query($sql);
    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $error = 'Error: ' . $e->getMessage();
}

$pageTitle = $isEdit ? 'Edit Customer' : 'Customers List';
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
        <span class="breadcrumb-current"><?php echo $isEdit ? 'Edit Customer' : 'Customers List'; ?></span>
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
        <div class="customers-table-container">
            <table class="customers-table">
                <thead>
                    <tr>
                        <th>SR#</th>
                        <th>NAME</th>
                        <th>LOCATION</th>
                        <th>CITY</th>
                        <th>AREA</th>
                        <th>REMAINING BALANCE</th>
                        <th>ACTION</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($customers) > 0): ?>
                        <?php foreach ($customers as $index => $customer): ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td style="cursor: pointer;" onclick="window.location.href='customer-ledger.php?id=<?php echo $customer['id']; ?>'">
                                    <?php echo htmlspecialchars(trim(($customer['title'] ?? '') . ' ' . ($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? ''))); ?>
                                </td>
                                <td><?php echo htmlspecialchars($customer['address'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($customer['city_name'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($customer['area_name'] ?? ''); ?></td>
                                <td style="font-weight: 600; color: <?php echo ($customer['remaining_balance'] ?? 0) > 0 ? '#28a745' : '#6c757d'; ?>">
                                    PKR <?php echo number_format($customer['remaining_balance'] ?? 0, 2); ?>
                                </td>
                                <td class="actions">
                                    <a href="customer-ledger.php?id=<?php echo $customer['id']; ?>" class="action-btn" title="Ledger" style="text-decoration: none; display: inline-flex; align-items: center; justify-content: center;">📋</a>
                                    <a href="?edit=<?php echo $customer['id']; ?>&view=new" class="action-btn" title="Edit" style="text-decoration: none; display: inline-flex; align-items: center; justify-content: center;">✏️</a>
                                    <button class="action-btn delete" title="Delete" onclick="if(confirm('Are you sure you want to delete this customer?')) window.location.href='?delete=<?php echo $customer['id']; ?>&view=<?php echo $view; ?>'">❌</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="empty-message">No customers found</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="customer-form-container">
            <div class="form-header">
                <h2><?php echo $isEdit ? 'Edit Customer' : 'Add New Customer'; ?></h2>
                <p>Fill in the customer details below</p>
            </div>
            <form method="POST" action="" class="customer-form">
                <div class="form-section">
                    <div class="form-group">
                        <label>Registration Date</label>
                        <input type="date" name="registration_date" value="<?php echo htmlspecialchars($registration_date); ?>" readonly>
                    </div>
                </div>

                <hr class="form-divider">

                <div class="form-section">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Title</label>
                            <select name="title">
                                <option value="" <?php echo empty($title) ? 'selected' : ''; ?>>Select</option>
                                <option value="Mr" <?php echo $title == 'Mr' ? 'selected' : ''; ?>>Mr</option>
                                <option value="Mrs" <?php echo $title == 'Mrs' ? 'selected' : ''; ?>>Mrs</option>
                                <option value="Ms" <?php echo $title == 'Ms' ? 'selected' : ''; ?>>Ms</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>First Name <span class="required">*</span></label>
                            <input type="text" name="first_name" value="<?php echo htmlspecialchars($first_name); ?>" placeholder="Enter first name">
                        </div>
                        <div class="form-group">
                            <label>Last Name</label>
                            <input type="text" name="last_name" value="<?php echo htmlspecialchars($last_name); ?>" placeholder="Enter last name">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>CNIC</label>
                            <input type="text" name="cnic" value="<?php echo htmlspecialchars($cnic); ?>" placeholder="Enter CNIC number">
                        </div>
                        <div class="form-group">
                            <label>Email</label>
                            <input type="email" name="email" value="<?php echo htmlspecialchars($email); ?>" placeholder="Enter email address">
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Contact No</label>
                        <input type="text" name="contact_no" value="<?php echo htmlspecialchars($contact_no); ?>" placeholder="Enter contact number">
                    </div>

                    <div class="form-group">
                        <label>City</label>
                        <div class="select-with-add">
                            <select name="city_id" id="city_select">
                                <option value="">Select City</option>
                                <?php foreach ($cities as $city): ?>
                                    <option value="<?php echo $city['id']; ?>" <?php echo $city_id == $city['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($city['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="add-btn" onclick="addNewCity()">+ Add New</button>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Area</label>
                        <div class="select-with-add">
                            <select name="area_id" id="area_select">
                                <option value="">Select Area</option>
                                <?php foreach ($areas as $area): ?>
                                    <option value="<?php echo $area['id']; ?>" <?php echo $area_id == $area['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($area['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="add-btn" onclick="addNewArea()">+ Add New</button>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Address</label>
                        <textarea name="address" rows="3" placeholder="Enter complete address"><?php echo htmlspecialchars($address); ?></textarea>
                    </div>
                </div>

                <div class="button-group">
                    <button type="submit" class="btn btn-primary">
                        <span class="btn-icon">💾</span>
                        <?php echo $isEdit ? 'Update Customer' : 'Save Customer'; ?>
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

    .customers-table-container {
        background: white;
        padding: 0.875rem;
        border-radius: 12px;
        box-shadow: 0 2px 12px rgba(0,0,0,0.06);
        overflow-x: auto;
    }

    .customers-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.875rem;
    }

    .customers-table th,
    .customers-table td {
        padding: 0.625rem;
        text-align: left;
        border-bottom: 1px solid #f1f5f9;
    }

    .customers-table th {
        background: #f8fafc;
        font-weight: 600;
        color: #334155;
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .customers-table tr:hover {
        background: #f8fafc;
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

    .customer-form-container {
        background: white;
        padding: 2rem;
        border-radius: 16px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.08);
        max-width: 700px;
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

    .form-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 1rem;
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

    .form-group input[readonly] {
        background: #f3f4f6;
        cursor: not-allowed;
    }

    .select-with-add {
        display: flex;
        gap: 0.75rem;
        align-items: center;
    }

    .select-with-add select {
        flex: 1;
    }

    .add-btn {
        padding: 0.5rem 1rem;
        background: linear-gradient(135deg, #10b981 0%, #059669 100%);
        color: white;
        border: none;
        border-radius: 8px;
        font-size: 0.875rem;
        font-weight: 500;
        cursor: pointer;
        transition: all 0.2s;
        white-space: nowrap;
    }

    .add-btn:hover {
        background: linear-gradient(135deg, #059669 0%, #047857 100%);
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
    }

    .button-group {
        display: flex;
        gap: 1rem;
        margin-top: 1.75rem;
        padding-top: 1.5rem;
        border-top: 2px solid #f1f5f9;
    }

    .btn {
        display: inline-block;
        padding: 0.625rem 1.25rem;
        background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
        color: white;
        text-decoration: none;
        border-radius: 8px;
        font-size: 0.9375rem;
        font-weight: 500;
        border: none;
        cursor: pointer;
        transition: all 0.2s;
        display: inline-flex;
        align-items: center;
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
        background: #6b7280;
    }

    .btn-secondary:hover {
        background: #4b5563;
    }

    .btn-icon {
        margin-right: 0.5rem;
    }

    @media (max-width: 900px) {
        .main-content {
            padding-left: 0.875rem !important;
            padding-right: 0.875rem !important;
        }

        .customers-table-container {
            padding: 0.625rem;
        }

        .customers-table {
            font-size: 0.8125rem;
        }

        .customers-table th,
        .customers-table td {
            padding: 0.5rem;
        }

        .customer-form-container {
            padding: 1.5rem;
        }

        .form-header {
            padding-bottom: 1.25rem;
            margin-bottom: 1.5rem;
        }

        .form-header h2 {
            font-size: 1.25rem;
        }

        .form-row {
            grid-template-columns: 1fr;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .select-with-add {
            flex-direction: column;
            align-items: stretch;
        }

        .select-with-add select {
            width: 100%;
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
const cities = <?php echo json_encode($cities); ?>;
const areas = <?php echo json_encode($areas); ?>;

function addNewCity() {
    const name = prompt('Enter new city name:');
    if (name && name.trim()) {
        fetch('?add_city=' + encodeURIComponent(name.trim()))
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const select = document.getElementById('city_select');
                    const option = document.createElement('option');
                    option.value = data.id;
                    option.textContent = name.trim();
                    option.selected = true;
                    select.appendChild(option);
                    cities.push({ id: data.id, name: name.trim() });
                    alert('City added successfully!');
                } else {
                    alert('Error: ' + data.error);
                }
            });
    }
}

function addNewArea() {
    const name = prompt('Enter new area name:');
    const cityId = document.getElementById('city_select').value;
    if (name && name.trim()) {
        fetch('?add_area=' + encodeURIComponent(name.trim()) + '&city_id=' + cityId)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const select = document.getElementById('area_select');
                    const option = document.createElement('option');
                    option.value = data.id;
                    option.textContent = name.trim();
                    option.selected = true;
                    select.appendChild(option);
                    areas.push({ id: data.id, name: name.trim(), city_id: cityId });
                    alert('Area added successfully!');
                } else {
                    alert('Error: ' + data.error);
                }
            });
    }
}
</script>

</body>
</html>
