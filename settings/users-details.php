<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

// Define all available permissions
$allPermissions = [
    'dashboard' => 'Dashboard',
    'settings' => 'Settings',
    'users' => 'Users Management',
    'purchases' => 'Purchases',
    'purchase_returns' => 'Purchase Returns',
    'sales' => 'Sales',
    'sale_returns' => 'Sale Returns',
    'customers' => 'Customers',
    'suppliers' => 'Suppliers',
    'employees' => 'Employees',
    'items' => 'Items',
    'categories' => 'Categories',
    'vouchers' => 'Vouchers',
    'journal_voucher' => 'Journal Voucher',
    'cash_receipt' => 'Cash Receipt',
    'cash_payment' => 'Cash Payment',
    'bank_receipt' => 'Bank Receipt',
    'bank_payment' => 'Bank Payment',
    'chart_of_accounts' => 'Chart of Accounts',
    'transactions' => 'Transactions',
    'reports' => 'Reports',
    'comprehensive_reports' => 'Comprehensive Reports',
    'salary_expenses' => 'Salary & Expenses',
    'accounting_dashboard' => 'Accounting Dashboard',
    'company_details' => 'Company Details',
    'password_settings' => 'Password Settings'
];

$success = '';
$error = '';
$isEdit = false;
$userId = null;

$username = '';
$password = '';
$confirm_password = '';
$first_name = '';
$last_name = '';
$designation = '';
$contact_no = '';
$email = '';
$email_app_password = '';
$address = '';
$userPermissions = [];

if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $userId = $_GET['id'];
    $isEdit = true;
    
    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user) {
            $username = $user['username'] ?? '';
            $first_name = $user['first_name'] ?? '';
            $last_name = $user['last_name'] ?? '';
            $designation = $user['designation'] ?? '';
            $contact_no = $user['contact_no'] ?? '';
            $email = $user['email'] ?? '';
            $email_app_password = $user['email_app_password'] ?? '';
            $address = $user['address'] ?? '';
            
            // Load permissions
            if (!empty($user['permissions'])) {
                $userPermissions = json_decode($user['permissions'], true) ?: [];
            }
        }
    } catch(PDOException $e) {
        $error = 'Error loading user: ' . $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);
    $confirm_password = trim($_POST['confirm_password']);
    $first_name = trim($_POST['first_name']);
    $last_name = trim($_POST['last_name']);
    $designation = trim($_POST['designation']);
    $contact_no = trim($_POST['contact_no']);
    $email = trim($_POST['email']);
    $email_app_password = trim($_POST['email_app_password']);
    $address = trim($_POST['address']);
    
    // Get selected permissions
    $userPermissions = isset($_POST['permissions']) ? $_POST['permissions'] : [];
    $permissionsJson = json_encode($userPermissions);
    
    $role = 'user';

    if (empty($username) || empty($email)) {
        $error = 'Username and Email are required';
    } elseif (!$isEdit && (empty($password) || $password !== $confirm_password)) {
        $error = 'Password is required and must match confirmation';
    } elseif ($isEdit && !empty($password) && $password !== $confirm_password) {
        $error = 'Passwords do not match';
    } else {
        try {
            if ($isEdit) {
                if (!empty($password)) {
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("UPDATE users SET username = ?, password = ?, first_name = ?, last_name = ?, designation = ?, contact_no = ?, email = ?, email_app_password = ?, address = ?, permissions = ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$username, $hashedPassword, $first_name, $last_name, $designation, $contact_no, $email, $email_app_password, $address, $permissionsJson, $userId]);
                } else {
                    $stmt = $pdo->prepare("UPDATE users SET username = ?, first_name = ?, last_name = ?, designation = ?, contact_no = ?, email = ?, email_app_password = ?, address = ?, permissions = ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$username, $first_name, $last_name, $designation, $contact_no, $email, $email_app_password, $address, $permissionsJson, $userId]);
                }
                $success = 'User updated successfully!';
            } else {
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (username, password, first_name, last_name, designation, contact_no, email, email_app_password, address, permissions, role, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
                $stmt->execute([$username, $hashedPassword, $first_name, $last_name, $designation, $contact_no, $email, $email_app_password, $address, $permissionsJson, $role]);
                $success = 'User created successfully!';
                
                $username = '';
                $password = '';
                $confirm_password = '';
                $first_name = '';
                $last_name = '';
                $designation = '';
                $contact_no = '';
                $email = '';
                $email_app_password = '';
                $address = '';
                $userPermissions = [];
            }
        } catch(PDOException $e) {
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                if (strpos($e->getMessage(), 'username') !== false) {
                    $error = 'Username already exists';
                } elseif (strpos($e->getMessage(), 'email') !== false) {
                    $error = 'Email already exists';
                } else {
                    $error = 'Username or Email already exists';
                }
            } else {
                $error = 'Error: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = $isEdit ? 'Edit User' : 'Users Accounts';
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
        <span class="breadcrumb-current"><?php echo $isEdit ? 'Edit User' : 'Users Accounts'; ?></span>
    </div>

    <div class="view-toggle">
        <a href="<?php echo BASE_PATH; ?>/settings/users-management.php?view=list" class="toggle-btn">List</a>
        <a href="<?php echo BASE_PATH; ?>/settings/users-details.php" class="toggle-btn <?php echo !$isEdit ? 'active' : ''; ?>"><?php echo $isEdit ? 'New User' : 'Details'; ?></a>
    </div>

    <?php if ($success): ?>
        <div class="success-message"><?php echo $success; ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error-message"><?php echo $error; ?></div>
    <?php endif; ?>

    <div class="user-form-container">
        <form method="POST" action="" class="user-form">
            <div class="form-section">
                <div class="form-group">
                    <label>User Name :</label>
                    <input type="text" name="username" value="<?php echo htmlspecialchars($username); ?>" required>
                </div>

                <div class="form-group">
                    <label>Password :</label>
                    <input type="password" name="password" <?php echo !$isEdit ? 'required' : ''; ?>>
                    <span style="font-size: 0.8rem; color: #666; margin-left: 0.5rem;"><?php echo $isEdit ? '(Leave blank to keep current)' : ''; ?></span>
                </div>

                <div class="form-group">
                    <label>Confirm Password :</label>
                    <input type="password" name="confirm_password" <?php echo !$isEdit ? 'required' : ''; ?>>
                </div>
            </div>

            <hr class="form-divider">

            <div class="form-section">
                <div class="form-group">
                    <label>First Name :</label>
                    <input type="text" name="first_name" value="<?php echo htmlspecialchars($first_name); ?>">
                </div>

                <div class="form-group">
                    <label>Last Name :</label>
                    <input type="text" name="last_name" value="<?php echo htmlspecialchars($last_name); ?>">
                </div>

                <div class="form-group">
                    <label>Designation :</label>
                    <input type="text" name="designation" value="<?php echo htmlspecialchars($designation); ?>">
                </div>

                <div class="form-group">
                    <label>Contact.No :</label>
                    <input type="text" name="contact_no" value="<?php echo htmlspecialchars($contact_no); ?>">
                </div>

                <div class="form-group">
                    <label>Email :</label>
                    <input type="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required>
                </div>

                <div class="form-group">
                    <label>Email App Password :</label>
                    <input type="text" name="email_app_password" value="<?php echo htmlspecialchars($email_app_password); ?>">
                </div>

                <div class="form-group">
                    <label>Address :</label>
                    <textarea name="address" rows="3"><?php echo htmlspecialchars($address); ?></textarea>
                </div>
            </div>

            <hr class="form-divider">

            <div class="form-section">
                <h3 style="margin-bottom: 1rem; color: #333;">Permissions</h3>
                <div class="permissions-grid">
                    <?php foreach ($allPermissions as $permKey => $permName): ?>
                        <div class="permission-item">
                            <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                                <input type="checkbox" name="permissions[]" value="<?php echo $permKey; ?>" 
                                    <?php echo in_array($permKey, $userPermissions) ? 'checked' : ''; ?>>
                                <?php echo $permName; ?>
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="button-group">
                <button type="submit" class="btn btn-primary"><?php echo $isEdit ? 'Update' : 'Save'; ?></button>
                <a href="<?php echo BASE_PATH; ?>/settings/users-management.php?view=list" class="btn btn-secondary">Cancel</a>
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

    .view-toggle {
        display: flex;
        gap: 0.5rem;
        margin-bottom: 1.5rem;
        justify-content: flex-end;
    }

    .toggle-btn {
        padding: 0.5rem 1.5rem;
        border: 1px solid #ddd;
        background: white;
        color: #333;
        text-decoration: none;
        border-radius: 5px 5px 0 0;
        font-size: 0.9rem;
        cursor: pointer;
        transition: all 0.2s;
    }

    .toggle-btn:hover {
        background: #f8f9fa;
    }

    .toggle-btn.active {
        background: #007bff;
        color: white;
        border-color: #007bff;
    }

    .success-message {
        background: #d4edda;
        color: #155724;
        padding: 1rem;
        border-radius: 5px;
        margin-bottom: 1rem;
    }

    .error-message {
        background: #f8d7da;
        color: #721c24;
        padding: 1rem;
        border-radius: 5px;
        margin-bottom: 1rem;
    }

    .user-form-container {
        background: white;
        padding: 2rem;
        border-radius: 10px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        max-width: 800px;
    }

    .form-section {
        margin-bottom: 1rem;
    }

    .form-divider {
        border: none;
        border-top: 1px solid #eee;
        margin: 1.5rem 0;
    }

    .form-group {
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        flex-wrap: wrap;
    }

    .form-group.checkbox-group {
        align-items: flex-start;
    }

    .form-group label {
        width: 150px;
        flex-shrink: 0;
        color: #333;
        font-weight: 500;
        font-size: 0.9rem;
        text-align: right;
    }

    .form-group input,
    .form-group textarea {
        padding: 0.35rem 0.6rem;
        border: 1px solid #ddd;
        border-radius: 4px;
        font-size: 0.85rem;
        width: 280px;
        flex-shrink: 0;
    }

    .form-group textarea {
        resize: vertical;
    }

    .form-group input[type="checkbox"] {
        width: auto;
        margin-top: 0.25rem;
    }

    .form-group input:focus,
    .form-group textarea:focus {
        outline: none;
        border-color: #007bff;
    }

    .permissions-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
        gap: 0.75rem;
        margin-top: 1rem;
    }

    .permission-item {
        background: #f8f9fa;
        padding: 0.5rem 0.75rem;
        border-radius: 6px;
        border: 1px solid #e9ecef;
    }

    .permission-item label {
        color: #495057;
        font-size: 0.9rem;
        cursor: pointer;
    }

    .permission-item input[type="checkbox"] {
        cursor: pointer;
    }

    .button-group {
        display: flex;
        gap: 1rem;
        margin-top: 1.5rem;
        padding-left: 150px;
    }

    .btn {
        display: inline-block;
        padding: 0.6rem 1.5rem;
        background: #007bff;
        color: white;
        text-decoration: none;
        border-radius: 5px;
        font-size: 0.95rem;
        border: none;
        cursor: pointer;
        transition: background 0.2s;
    }

    .btn:hover {
        background: #0056b3;
    }

    .btn-primary {
        background: #007bff;
    }

    .btn-primary:hover {
        background: #0056b3;
    }

    .btn-secondary {
        background: #6c757d;
    }

    .btn-secondary:hover {
        background: #545b62;
    }

    @media (max-width: 900px) {
        .main-content {
            padding-left: 1rem !important;
            padding-right: 1rem !important;
        }

        .user-form-container {
            padding: 1.5rem;
        }

        .form-group {
            flex-direction: column;
            align-items: flex-start;
            gap: 0.35rem;
        }

        .form-group label {
            width: 100%;
            text-align: left;
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            max-width: 400px;
        }

        .permissions-grid {
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
        }

        .button-group {
            padding-left: 0;
            flex-direction: column;
        }

        .btn {
            width: 100%;
            text-align: center;
        }
    }
</style>

</body>
</html>
