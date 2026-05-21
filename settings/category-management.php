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

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $deleteId = $_GET['delete'];
    try {
        $stmt = $pdo->prepare("DELETE FROM categories WHERE id = ?");
        $stmt->execute([$deleteId]);
        $success = 'Category deleted successfully!';
    } catch(PDOException $e) {
        $error = 'Error deleting category: ' . $e->getMessage();
    }
}

$isEdit = false;
$categoryId = null;
$code = '';
$title = '';

try {
    $stmt = $pdo->query("SELECT MAX(id) as max_id FROM categories");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $nextCode = $result['max_id'] ? $result['max_id'] + 1 : 1;
} catch(PDOException $e) {
    $nextCode = 1;
}

if (!$isEdit && empty($code)) {
    $code = $nextCode;
}

if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $categoryId = $_GET['edit'];
    $isEdit = true;
    try {
        $stmt = $pdo->prepare("SELECT * FROM categories WHERE id = ?");
        $stmt->execute([$categoryId]);
        $category = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($category) {
            $code = $category['code'] ?? '';
            $title = $category['title'] ?? '';
        }
    } catch(PDOException $e) {
        $error = 'Error loading category: ' . $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $code = trim($_POST['code']);
    $title = trim($_POST['title']);

    if (empty($title)) {
        $error = 'Title is required';
    } else {
        try {
            if ($isEdit) {
                $stmt = $pdo->prepare("UPDATE categories SET code = ?, title = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$code, $title, $categoryId]);
                $success = 'Category updated successfully!';
            } else {
                $stmt = $pdo->prepare("INSERT INTO categories (code, title, created_at, updated_at) VALUES (?, ?, NOW(), NOW())");
                $stmt->execute([$code, $title]);
                $success = 'Category added successfully!';
                $title = '';
                
                $stmt = $pdo->query("SELECT MAX(id) as max_id FROM categories");
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                $code = $result['max_id'] ? $result['max_id'] + 1 : 1;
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
    $error = 'Error: ' . $e->getMessage();
}

$pageTitle = $isEdit ? 'Edit Category' : 'Item Category Management';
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
        <span class="breadcrumb-current"><?php echo $isEdit ? 'Edit Category' : 'Item Category Management'; ?></span>
    </div>

    <div class="view-toggle">
        <a href="?view=list" class="toggle-btn <?php echo $view == 'list' && !$isEdit ? 'active' : ''; ?>">List</a>
        <a href="?view=new" class="toggle-btn <?php echo $view == 'new' || $isEdit ? 'active' : ''; ?>"><?php echo $isEdit ? 'Edit' : 'Add Category'; ?></a>
    </div>

    <?php if ($success): ?>
        <div class="success-message">✅ <?php echo $success; ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error-message">❌ <?php echo $error; ?></div>
    <?php endif; ?>

    <?php if ($view == 'list'): ?>
        <div class="categories-table-container">
            <table class="categories-table">
                <thead>
                    <tr>
                        <th>SR NO.</th>
                        <th>CODE</th>
                        <th>TITLE</th>
                        <th>ACTION</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($categories) > 0): ?>
                        <?php foreach ($categories as $index => $category): ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td><?php echo htmlspecialchars($category['code'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($category['title'] ?? ''); ?></td>
                                <td class="actions">
                                    <a href="?edit=<?php echo $category['id']; ?>&view=new" class="table-action-btn view" title="Edit">Edit</a>
                                    <button class="table-action-btn delete" title="Delete" onclick="if(confirm('Are you sure you want to delete this category?')) window.location.href='?delete=<?php echo $category['id']; ?>&view=<?php echo $view; ?>'">Delete</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" class="empty-message">No categories found</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="category-form-container">
            <div class="form-header">
                <h2><?php echo $isEdit ? 'Edit Category' : 'Add New Category'; ?></h2>
                <p>Fill in the category details below</p>
            </div>
            <form method="POST" action="" class="category-form">
                <div class="form-group">
                    <label>Category Title <span class="required">*</span></label>
                    <input type="text" name="title" value="<?php echo htmlspecialchars($title); ?>" placeholder="Enter category title" required>
                </div>

                <div class="form-group">
                    <label>Code</label>
                    <input type="text" name="code" value="<?php echo htmlspecialchars($code); ?>" readonly>
                </div>

                <div class="button-group">
                    <button type="submit" class="btn btn-primary">
                        <span class="btn-icon">💾</span>
                        <?php echo $isEdit ? 'Update Category' : 'Save Category'; ?>
                    </button>
                    <a href="?view=list" class="btn btn-secondary">
                        <span class="btn-icon">↩️</span>
                        Cancel
                    </a>
                </div>
            </form>

            <?php if (!$isEdit): ?>
                <div class="categories-table-container" style="margin-top: 2rem;">
                    <table class="categories-table">
                        <thead>
                            <tr>
                                <th>SR.</th>
                                <th>CODE</th>
                                <th>VALUE</th>
                                <th>ACTION</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($categories) > 0): ?>
                                <?php foreach ($categories as $index => $category): ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td><?php echo htmlspecialchars($category['code'] ?? ''); ?></td>
                                        <td><?php echo htmlspecialchars($category['title'] ?? ''); ?></td>
                                        <td class="actions">
                                            <a href="?edit=<?php echo $category['id']; ?>&view=new" class="table-action-btn view" title="Edit">Edit</a>
                                            <button class="table-action-btn delete" title="Delete" onclick="if(confirm('Are you sure you want to delete this category?')) window.location.href='?delete=<?php echo $category['id']; ?>&view=new'">Delete</button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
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

    .categories-table-container {
        background: white;
        padding: 0.875rem;
        border-radius: 12px;
        box-shadow: 0 2px 12px rgba(0,0,0,0.06);
        overflow-x: auto;
    }

    .categories-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.875rem;
    }

    .categories-table th,
    .categories-table td {
        padding: 0.625rem;
        text-align: left;
        border-bottom: 1px solid #f1f5f9;
    }

    .categories-table th {
        background: #f8fafc;
        font-weight: 600;
        color: #334155;
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .categories-table tr:hover {
        background: #f8fafc;
    }

    .actions {
        display: flex;
        gap: 0.5rem;
    }

    .table-action-btn {
        padding: 0.375rem 0.875rem;
        border: none;
        border-radius: 6px;
        font-size: 0.8125rem;
        font-weight: 500;
        cursor: pointer;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: all 0.15s;
    }

    .table-action-btn.view {
        background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
        color: white;
    }

    .table-action-btn.view:hover {
        background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
    }

    .table-action-btn.delete {
        background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
        color: white;
    }

    .table-action-btn.delete:hover {
        background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
    }

    .empty-message {
        text-align: center;
        color: #94a3b8;
        padding: 3rem 2rem;
    }

    .category-form-container {
        background: white;
        padding: 2rem;
        border-radius: 16px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.08);
        max-width: 550px;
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

    .form-group input {
        padding: 0.625rem 0.875rem;
        border: 1.5px solid #e2e8f0;
        border-radius: 10px;
        font-size: 0.9375rem;
        width: 100%;
        transition: all 0.2s;
        background: #fafbfc;
    }

    .form-group input:focus {
        outline: none;
        border-color: #3b82f6;
        background: white;
        box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1);
    }

    .form-group input::placeholder {
        color: #94a3b8;
    }

    .form-group input[readonly] {
        background: #f3f4f6;
        cursor: not-allowed;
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

        .categories-table-container {
            padding: 0.625rem;
        }

        .categories-table {
            font-size: 0.8125rem;
        }

        .categories-table th,
        .categories-table td {
            padding: 0.5rem;
        }

        .category-form-container {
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

</body>
</html>
