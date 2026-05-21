<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$view = isset($_GET['view']) ? $_GET['view'] : 'list';
$success = '';
$error = '';

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $deleteId = $_GET['delete'];
    try {
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$deleteId]);
        $success = 'User deleted successfully!';
    } catch(PDOException $e) {
        $error = 'Error deleting user: ' . $e->getMessage();
    }
}

$users = [];
try {
    $stmt = $pdo->query("SELECT * FROM users ORDER BY id ASC");
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $error = 'Error: ' . $e->getMessage();
}

$pageTitle = 'Users Accounts';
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
        <span class="breadcrumb-current">Users Accounts</span>
    </div>

    <div class="view-toggle">
        <a href="?view=list" class="toggle-btn <?php echo $view == 'list' ? 'active' : ''; ?>">List</a>
        <a href="<?php echo BASE_PATH; ?>/settings/users-details.php" class="toggle-btn <?php echo $view == 'details' ? 'active' : ''; ?>">New User</a>
    </div>

    <?php if ($success): ?>
        <div class="success-message"><?php echo $success; ?></div>
    <?php endif; ?>
    
    <?php if ($error): ?>
        <div class="error-message"><?php echo $error; ?></div>
    <?php endif; ?>

    <?php if ($view == 'list'): ?>
        <div class="users-table-container">
            <table class="users-table">
                <thead>
                    <tr>
                        <th>SR.</th>
                        <th>USER NAME</th>
                        <th>FULL NAME</th>
                        <th>DESIGNATION</th>
                        <th>EMAIL</th>
                        <th>ACTION</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($users) > 0): ?>
                        <?php foreach ($users as $index => $user): ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td><?php echo htmlspecialchars($user['username'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars($user['designation'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($user['email'] ?? ''); ?></td>
                                <td class="actions">
                                    <a href="<?php echo BASE_PATH; ?>/settings/users-details.php?id=<?php echo $user['id']; ?>" class="action-btn" title="Edit" style="text-decoration: none; display: inline-flex; align-items: center; justify-content: center;">✏️</a>
                                    <button class="action-btn delete" title="Delete" onclick="if(confirm('Are you sure you want to delete this user?')) window.location.href='?delete=<?php echo $user['id']; ?>'">❌</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 2rem;">No users found</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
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

    .users-table-container {
        background: white;
        border-radius: 8px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        overflow-x: auto;
    }

    .users-table {
        width: 100%;
        border-collapse: collapse;
    }

    .users-table th,
    .users-table td {
        padding: 0.75rem 1rem;
        text-align: left;
        border-bottom: 1px solid #eee;
    }

    .users-table th {
        background: #f8f9fa;
        font-weight: 600;
        color: #333;
        font-size: 0.85rem;
    }

    .users-table td {
        font-size: 0.9rem;
    }

    .users-table tbody tr:hover {
        background: #f8f9fa;
    }

    .actions {
        display: flex;
        gap: 0.25rem;
    }

    .action-btn {
        padding: 0.35rem 0.5rem;
        border: none;
        background: #007bff;
        color: white;
        border-radius: 4px;
        cursor: pointer;
        font-size: 0.85rem;
    }

    .action-btn:hover {
        background: #0056b3;
    }

    .action-btn.delete {
        background: #dc3545;
    }

    .action-btn.delete:hover {
        background: #c82333;
    }

    @media (max-width: 900px) {
        .main-content {
            padding-left: 1rem !important;
            padding-right: 1rem !important;
        }

        .users-table {
            font-size: 0.8rem;
        }

        .users-table th,
        .users-table td {
            padding: 0.5rem;
        }
    }
</style>

</body>
</html>
