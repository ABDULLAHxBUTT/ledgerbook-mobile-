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
$filter_designation = '';

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $deleteId = $_GET['delete'];
    try {
        $stmt = $pdo->prepare("DELETE FROM employees WHERE id = ?");
        $stmt->execute([$deleteId]);
        $success = 'Employee deleted successfully!';
    } catch(PDOException $e) {
        $error = 'Error deleting employee: ' . $e->getMessage();
    }
}

$isEdit = false;
$employeeId = null;
$first_name = '';
$last_name = '';
$designation = '';
$salary_amount = 0;
$cnic = '';
$email = '';
$contact_no = '';
$telephone = '';
$address = '';
$city = '';
$registration_date = date('Y-m-d');

if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $employeeId = $_GET['edit'];
    $isEdit = true;
    try {
        $stmt = $pdo->prepare("SELECT * FROM employees WHERE id = ?");
        $stmt->execute([$employeeId]);
        $employee = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($employee) {
            $first_name = $employee['first_name'] ?? '';
            $last_name = $employee['last_name'] ?? '';
            $designation = $employee['designation'] ?? '';
            $salary_amount = $employee['salary_amount'] ?? 0;
            $cnic = $employee['cnic'] ?? '';
            $email = $employee['email'] ?? '';
            $contact_no = $employee['contact_no'] ?? '';
            $telephone = $employee['telephone'] ?? '';
            $address = $employee['address'] ?? '';
            $city = $employee['city'] ?? '';
            $registration_date = $employee['registration_date'] ?? date('Y-m-d');
        }
    } catch(PDOException $e) {
        $error = 'Error loading employee: ' . $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $first_name = trim($_POST['first_name']);
    $last_name = trim($_POST['last_name']);
    $designation = trim($_POST['designation']);
    $salary_amount = trim($_POST['salary_amount']);
    $cnic = trim($_POST['cnic']);
    $email = trim($_POST['email']);
    $contact_no = trim($_POST['contact_no']);
    $telephone = trim($_POST['telephone']);
    $address = trim($_POST['address']);
    $city = trim($_POST['city']);
    $registration_date = trim($_POST['registration_date']);

    try {
        if ($isEdit) {
            $stmt = $pdo->prepare("UPDATE employees SET first_name = ?, last_name = ?, designation = ?, salary_type = 'MONTHLY', salary_amount = ?, cnic = ?, email = ?, contact_no = ?, telephone = ?, address = ?, city = ?, registration_date = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$first_name, $last_name, $designation, $salary_amount, $cnic, $email, $contact_no, $telephone, $address, $city, $registration_date, $employeeId]);
            $success = 'Employee updated successfully!';
        } else {
            $stmt = $pdo->prepare("INSERT INTO employees (first_name, last_name, designation, salary_type, salary_amount, cnic, email, contact_no, telephone, address, city, registration_date, created_at, updated_at) VALUES (?, ?, ?, 'MONTHLY', ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
            $stmt->execute([$first_name, $last_name, $designation, $salary_amount, $cnic, $email, $contact_no, $telephone, $address, $city, $registration_date]);
            $success = 'Employee added successfully!';
            $first_name = '';
            $last_name = '';
            $designation = '';
            $salary_amount = 0;
            $cnic = '';
            $email = '';
            $contact_no = '';
            $telephone = '';
            $address = '';
            $city = '';
            $registration_date = date('Y-m-d');
        }
    } catch(PDOException $e) {
        $error = 'Error: ' . $e->getMessage();
    }
}

$filter_name = isset($_GET['filter_name']) ? trim($_GET['filter_name']) : '';
$filter_designation = isset($_GET['filter_designation']) ? trim($_GET['filter_designation']) : '';

$where = [];
$params = [];
if ($filter_name) {
    $where[] = "(first_name LIKE ? OR last_name LIKE ? OR CONCAT(first_name, ' ', last_name) LIKE ?)";
    $params[] = "%$filter_name%";
    $params[] = "%$filter_name%";
    $params[] = "%$filter_name%";
}
if ($filter_designation) {
    $where[] = "designation LIKE ?";
    $params[] = "%$filter_designation%";
}

$sql = "SELECT * FROM employees";
if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY id ASC";

$employees = [];
try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $error = 'Error: ' . $e->getMessage();
}

$designations = [];
try {
    $stmt = $pdo->query("SELECT DISTINCT designation FROM employees WHERE designation IS NOT NULL AND designation != '' ORDER BY designation ASC");
    $designations = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch(PDOException $e) {
}

$totalSalary = 0;
foreach ($employees as $emp) {
    $totalSalary += $emp['salary_amount'] ?? 0;
}

$pageTitle = $isEdit ? 'Edit Employee' : 'Employees Management';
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
        <span class="breadcrumb-current"><?php echo $isEdit ? 'Edit Employee' : 'Employees Management'; ?></span>
    </div>

    <div class="view-toggle">
        <a href="?view=list" class="toggle-btn <?php echo $view == 'list' && !$isEdit ? 'active' : ''; ?>">List</a>
        <a href="?view=new" class="toggle-btn <?php echo $view == 'new' || $isEdit ? 'active' : ''; ?>"><?php echo $isEdit ? 'Edit' : 'New'; ?></a>
    </div>

    <?php if ($success): ?>
        <div class="success-message"><?php echo $success; ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error-message"><?php echo $error; ?></div>
    <?php endif; ?>

    <?php if ($view == 'list'): ?>
        <div class="filters-container">
            <form method="GET" class="filters-form">
                <input type="hidden" name="view" value="list">
                <div class="filter-group">
                    <label>Employee Name:</label>
                    <input type="text" name="filter_name" value="<?php echo htmlspecialchars($filter_name); ?>" placeholder="Search by name">
                </div>
                <div class="filter-group">
                    <label>Designation:</label>
                    <select name="filter_designation">
                        <option value="">All Designations</option>
                        <?php foreach ($designations as $d): ?>
                            <option value="<?php echo htmlspecialchars($d); ?>" <?php echo $filter_designation == $d ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($d); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary">Filter</button>
                    <a href="?view=list" class="btn btn-secondary">Clear</a>
                </div>
            </form>
        </div>

        <div class="employees-table-container">
            <table class="employees-table">
                <thead>
                    <tr>
                        <th>SR#</th>
                        <th>FULL NAME</th>
                        <th>DESIGNATION</th>
                        <th>CONTACT NO.</th>
                        <th>SALARY TYPE</th>
                        <th>SALARY</th>
                        <th>ACTION</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($employees) > 0): ?>
                        <?php foreach ($employees as $index => $employee): ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td><?php echo htmlspecialchars(($employee['first_name'] ?? '') . ' ' . ($employee['last_name'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars($employee['designation'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($employee['contact_no'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($employee['salary_type'] ?? 'MONTHLY'); ?></td>
                                <td><?php echo number_format($employee['salary_amount'] ?? 0, 2); ?></td>
                                <td class="actions">
                                    <a href="?edit=<?php echo $employee['id']; ?>&view=new" class="action-btn" title="Edit" style="text-decoration: none; display: inline-flex; align-items: center; justify-content: center;">✏️</a>
                                    <button class="action-btn delete" title="Delete" onclick="if(confirm('Are you sure you want to delete this employee?')) window.location.href='?delete=<?php echo $employee['id']; ?>&view=<?php echo $view; ?>'">❌</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="total-row">
                            <td colspan="5" style="text-align: right; font-weight: 600;">TOTAL</td>
                            <td style="font-weight: 600;"><?php echo number_format($totalSalary, 2); ?></td>
                            <td></td>
                        </tr>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="empty-message">No employees found</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="employee-form-container">
            <form method="POST" action="" class="employee-form">
                <div class="form-section">
                    <div class="form-group">
                        <label>Reg Date :</label>
                        <input type="date" name="registration_date" value="<?php echo htmlspecialchars($registration_date); ?>" readonly>
                    </div>

                    <div class="form-group">
                        <label>Designation :</label>
                        <input type="text" name="designation" value="<?php echo htmlspecialchars($designation); ?>">
                    </div>

                    <div class="form-group">
                        <label>Amount :</label>
                        <input type="number" name="salary_amount" value="<?php echo htmlspecialchars($salary_amount); ?>" step="0.01" min="0">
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
                        <label>CNIC :</label>
                        <input type="text" name="cnic" value="<?php echo htmlspecialchars($cnic); ?>">
                    </div>

                    <div class="form-group">
                        <label>Email :</label>
                        <input type="email" name="email" value="<?php echo htmlspecialchars($email); ?>">
                    </div>

                    <div class="form-group">
                        <label>Mobile :</label>
                        <input type="text" name="contact_no" value="<?php echo htmlspecialchars($contact_no); ?>">
                    </div>

                    <div class="form-group">
                        <label>Telephones :</label>
                        <input type="text" name="telephone" value="<?php echo htmlspecialchars($telephone); ?>">
                    </div>

                    <div class="form-group">
                        <label>Address :</label>
                        <textarea name="address" rows="3"><?php echo htmlspecialchars($address); ?></textarea>
                    </div>

                    <div class="form-group">
                        <label>City :</label>
                        <input type="text" name="city" value="<?php echo htmlspecialchars($city); ?>">
                    </div>
                </div>

                <div class="button-group">
                    <button type="submit" class="btn btn-primary"><?php echo $isEdit ? 'Update' : 'Save'; ?></button>
                    <a href="?view=list" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    <?php endif; ?>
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

    .filters-container {
        background: white;
        padding: 1.5rem;
        border-radius: 10px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.1);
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
    }

    .filter-group label {
        font-size: 0.85rem;
        font-weight: 500;
        color: #333;
    }

    .filter-group input,
    .filter-group select {
        padding: 0.5rem;
        border: 1px solid #ddd;
        border-radius: 4px;
        font-size: 0.9rem;
        width: 200px;
    }

    .filter-actions {
        display: flex;
        gap: 0.5rem;
    }

    .btn {
        display: inline-block;
        padding: 0.5rem 1rem;
        background: #007bff;
        color: white;
        text-decoration: none;
        border-radius: 5px;
        font-size: 0.9rem;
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

    .employees-table-container {
        background: white;
        padding: 1rem;
        border-radius: 10px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        overflow-x: auto;
    }

    .employees-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.9rem;
    }

    .employees-table th,
    .employees-table td {
        padding: 0.75rem;
        text-align: left;
        border-bottom: 1px solid #eee;
    }

    .employees-table th {
        background: #f8f9fa;
        font-weight: 600;
        color: #333;
    }

    .employees-table tr:hover {
        background: #f8f9fa;
    }

    .employees-table .total-row {
        background: #e9ecef;
        font-weight: 600;
    }

    .status {
        font-weight: 600;
        font-size: 0.85rem;
    }

    .status.active {
        color: #28a745;
    }

    .status.inactive {
        color: #dc3545;
    }

    .actions {
        display: flex;
        gap: 0.5rem;
    }

    .action-btn {
        background: none;
        border: none;
        cursor: pointer;
        font-size: 1.1rem;
        padding: 0.25rem;
        border-radius: 4px;
        transition: background 0.2s;
    }

    .action-btn:hover {
        background: #f0f0f0;
    }

    .action-btn.delete:hover {
        background: #ffe6e6;
    }

    .empty-message {
        text-align: center;
        color: #999;
        padding: 2rem;
    }

    .employee-form-container {
        background: white;
        padding: 2rem;
        border-radius: 10px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        max-width: 650px;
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

    .form-group label {
        width: 130px;
        flex-shrink: 0;
        color: #333;
        font-weight: 500;
        font-size: 0.9rem;
        text-align: right;
    }

    .form-group input,
    .form-group textarea,
    .form-group select {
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

    .form-group input:focus,
    .form-group textarea:focus,
    .form-group select:focus {
        outline: none;
        border-color: #007bff;
    }

    .form-group input[readonly] {
        background: #f8f9fa;
        cursor: not-allowed;
    }

    .button-group {
        display: flex;
        gap: 1rem;
        margin-top: 1.5rem;
        padding-left: 130px;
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

        .employees-table-container {
            padding: 0.5rem;
        }

        .employees-table {
            font-size: 0.8rem;
        }

        .employees-table th,
        .employees-table td {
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
        .filter-group select {
            width: 100%;
        }

        .filter-actions {
            width: 100%;
            justify-content: flex-start;
        }

        .employee-form-container {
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
        .form-group textarea,
        .form-group select {
            width: 100%;
            max-width: 400px;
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
