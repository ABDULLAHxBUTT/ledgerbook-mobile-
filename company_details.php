<?php
session_start();
require 'config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$success = '';
$error = '';
$uploadDir = 'uploads/';

if (!file_exists($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $title = trim($_POST['title']);
    $slogan = trim($_POST['slogan']);
    $ntn = trim($_POST['ntn']);
    $tax = trim($_POST['tax']);
    $address = trim($_POST['address']);
    $contact = trim($_POST['contact']);
    $email = trim($_POST['email']);
    $logo = null;

    try {
        $stmt = $pdo->query("SELECT * FROM company_details LIMIT 1");
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if (isset($_FILES['logo']) && $_FILES['logo']['error'] == 0) {
            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
            if (in_array($_FILES['logo']['type'], $allowedTypes)) {
                $extension = pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION);
                $filename = 'logo_' . time() . '.' . $extension;
                $filepath = $uploadDir . $filename;
                
                if (move_uploaded_file($_FILES['logo']['tmp_name'], $filepath)) {
                    $logo = $filepath;
                    if ($existing && $existing['logo']) {
                        @unlink($existing['logo']);
                    }
                }
            }
        } else if ($existing) {
            $logo = $existing['logo'];
        }

        if ($existing) {
            $stmt = $pdo->prepare("UPDATE company_details SET 
                title = ?, slogan = ?, ntn = ?, tax = ?, address = ?, contact = ?, email = ?, logo = ?, updated_at = NOW()");
            $stmt->execute([$title, $slogan, $ntn, $tax, $address, $contact, $email, $logo]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO company_details 
                (title, slogan, ntn, tax, address, contact, email, logo, created_at, updated_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
            $stmt->execute([$title, $slogan, $ntn, $tax, $address, $contact, $email, $logo]);
        }
        $success = 'Company details saved successfully!';
    } catch(PDOException $e) {
        $error = 'Error: ' . $e->getMessage();
    }
}

$company = null;
try {
    $stmt = $pdo->query("SELECT * FROM company_details LIMIT 1");
    $company = $stmt->fetch(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
}

$pageTitle = 'Company Details';
require 'includes/header.php';
?>

<?php require 'includes/sidebar.php'; ?>

<div class="main-content">
    <div class="breadcrumb">
        <a href="<?php echo BASE_PATH; ?>/settings.php" class="breadcrumb-link">
            <span class="breadcrumb-icon">⚙️</span>
            Settings
        </a>
        <span class="breadcrumb-separator">›</span>
        <span class="breadcrumb-current">Company Profile</span>
    </div>
    
    <h2 style="margin-bottom: 2rem; color: #333;">Company Profile</h2>
    
    <?php if ($success): ?>
        <div style="background: #d4edda; color: #155724; padding: 1rem; border-radius: 5px; margin-bottom: 1rem;">
            <?php echo $success; ?>
        </div>
    <?php endif; ?>
    
    <?php if ($error): ?>
        <div style="background: #f8d7da; color: #721c24; padding: 1rem; border-radius: 5px; margin-bottom: 1rem;">
            <?php echo $error; ?>
        </div>
    <?php endif; ?>
    
    <form method="POST" action="" class="company-form" enctype="multipart/form-data">
        <div class="form-grid">
            <div class="form-fields">
                <div class="form-group">
                    <label>Title :</label>
                    <input type="text" name="title" value="<?php echo htmlspecialchars($company['title'] ?? ''); ?>" required>
                </div>
                
                <div class="form-group">
                    <label>Slogan :</label>
                    <input type="text" name="slogan" value="<?php echo htmlspecialchars($company['slogan'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label>NTN :</label>
                    <input type="text" name="ntn" value="<?php echo htmlspecialchars($company['ntn'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label>Tax# :</label>
                    <input type="text" name="tax" value="<?php echo htmlspecialchars($company['tax'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label>Address :</label>
                    <input type="text" name="address" value="<?php echo htmlspecialchars($company['address'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label>Contact :</label>
                    <input type="text" name="contact" value="<?php echo htmlspecialchars($company['contact'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label>Email :</label>
                    <input type="email" name="email" value="<?php echo htmlspecialchars($company['email'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label>Logo :</label>
                    <input type="file" name="logo" accept="image/*">
                </div>
            </div>
            
            <div class="logo-preview">
                <?php if ($company && $company['logo']): ?>
                    <div class="logo-container">
                        <img src="<?php echo htmlspecialchars($company['logo']); ?>" alt="Company Logo">
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="button-group">
            <button type="submit" class="btn btn-primary">Save</button>
            <a href="<?php echo BASE_PATH; ?>/settings.php" class="btn btn-secondary">Back to Settings</a>
        </div>
    </form>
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
    
    h2 {
        margin-bottom: 1rem !important;
        font-size: 1.5rem;
    }
    
    .company-form {
        background: white;
        padding: 1.5rem;
        border-radius: 10px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        width: 100%;
    }
    
    .form-grid {
        display: flex;
        gap: 2rem;
        align-items: flex-start;
        flex-wrap: nowrap;
    }
    
    .form-fields {
        flex-shrink: 0;
    }
    
    .form-group {
        margin-bottom: 0.85rem;
        display: flex;
        align-items: center;
        gap: 0.75rem;
    }
    
    .form-group label {
        width: 90px;
        flex-shrink: 0;
        color: #333;
        font-weight: 500;
        font-size: 0.9rem;
    }
    
    .form-group input {
        padding: 0.35rem 0.6rem;
        border: 1px solid #ddd;
        border-radius: 4px;
        font-size: 0.85rem;
        width: 280px;
        flex-shrink: 0;
    }
    
    .form-group input:focus {
        outline: none;
        border-color: #007bff;
    }
    
    .logo-preview {
        display: flex;
        align-items: flex-start;
    }
    
    .logo-container {
        border: 1px solid #ddd;
        padding: 0.75rem;
        text-align: center;
        border-radius: 6px;
        width: 100%;
    }
    
    .logo-container img {
        max-width: 100%;
        max-height: 180px;
        display: block;
        margin: 0 auto;
    }
    
    .button-group {
        display: flex;
        gap: 1rem;
        margin-top: 1rem;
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
    
    @media (max-width: 1100px) {
        .main-content.sidebar-open {
            margin-left: 0 !important;
            padding-left: 1rem !important;
            padding-right: 1rem !important;
        }
        
        .form-grid {
            gap: 1.5rem;
        }
        
        .form-group input {
            width: 240px;
        }
    }
    
    @media (max-width: 900px) {
        .main-content {
            padding-left: 1rem !important;
            padding-right: 1rem !important;
        }
        
        .form-grid {
            flex-direction: column-reverse;
            align-items: flex-start;
            gap: 1.5rem;
        }
        
        .form-group {
            flex-direction: column;
            align-items: flex-start;
            gap: 0.35rem;
        }
        
        .form-group label {
            width: 100%;
        }
        
        .form-group input {
            width: 100%;
            max-width: 400px;
        }
    }
    
    @media (max-width: 600px) {
        .company-form {
            padding: 1rem;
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
