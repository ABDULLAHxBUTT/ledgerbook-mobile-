<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$success = '';
$error = '';

$smtpHost = '';
$smtpPort = 587;
$smtpUsername = '';
$smtpPassword = 'qaehduvmrvpfgacy';
$smtpEncryption = 'tls';
$fromEmail = '';
$fromName = 'Ledger Book';

try {
    $stmt = $pdo->query("SELECT * FROM smtp_settings ORDER BY id DESC LIMIT 1");
    $smtp = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($smtp) {
        $smtpHost = $smtp['smtp_host'] ?? '';
        $smtpPort = $smtp['smtp_port'] ?? 587;
        $smtpUsername = $smtp['smtp_username'] ?? '';
        $smtpPassword = $smtp['smtp_password'] ?? '';
        $smtpEncryption = $smtp['smtp_encryption'] ?? 'tls';
        $fromEmail = $smtp['from_email'] ?? '';
        $fromName = $smtp['from_name'] ?? 'Ledger Book';
    }
} catch(PDOException $e) {}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action']) && $_POST['action'] == 'change_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        
        if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
            $error = 'All fields are required';
        } elseif ($newPassword != $confirmPassword) {
            $error = 'New passwords do not match';
        } elseif (strlen($newPassword) < 6) {
            $error = 'Password must be at least 6 characters';
        } else {
            try {
                $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($user && password_verify($currentPassword, $user['password'])) {
                    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$hashedPassword, $_SESSION['user_id']]);
                    $success = 'Password changed successfully!';
                } else {
                    $error = 'Current password is incorrect';
                }
            } catch(PDOException $e) {
                $error = 'Error: ' . $e->getMessage();
            }
        }
    } elseif (isset($_POST['action']) && $_POST['action'] == 'save_smtp') {
        $smtpHost = trim($_POST['smtp_host'] ?? '');
        $smtpPort = (int)($_POST['smtp_port'] ?? 587);
        $smtpUsername = trim($_POST['smtp_username'] ?? '');
        $smtpPassword = trim($_POST['smtp_password'] ?? '');
        $smtpEncryption = $_POST['smtp_encryption'] ?? 'tls';
        $fromEmail = trim($_POST['from_email'] ?? '');
        $fromName = trim($_POST['from_name'] ?? 'Ledger Book');
        
        try {
            $stmtCheck = $pdo->query("SELECT COUNT(*) FROM smtp_settings");
            $count = $stmtCheck->fetchColumn();
            
            if ($count > 0) {
                $stmt = $pdo->prepare("UPDATE smtp_settings SET smtp_host = ?, smtp_port = ?, smtp_username = ?, smtp_password = ?, smtp_encryption = ?, from_email = ?, from_name = ?, updated_at = NOW() WHERE id = 1");
                $stmt->execute([$smtpHost, $smtpPort, $smtpUsername, $smtpPassword, $smtpEncryption, $fromEmail, $fromName]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO smtp_settings (smtp_host, smtp_port, smtp_username, smtp_password, smtp_encryption, from_email, from_name, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
                $stmt->execute([$smtpHost, $smtpPort, $smtpUsername, $smtpPassword, $smtpEncryption, $fromEmail, $fromName]);
            }
            $success = 'SMTP settings saved successfully!';
        } catch(PDOException $e) {
            $error = 'Error: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'Password & SMTP Settings';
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
        <span class="breadcrumb-current">Password & SMTP Settings</span>
    </div>

    <?php if ($success): ?>
        <div class="success-message"><?php echo $success; ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error-message"><?php echo $error; ?></div>
    <?php endif; ?>

    <div class="settings-container">
        <div class="settings-section">
            <h2>Change Password</h2>
            <form method="POST" class="settings-form">
                <input type="hidden" name="action" value="change_password">
                
                <div class="form-group">
                    <label>Current Password:</label>
                    <input type="password" name="current_password" required>
                </div>
                
                <div class="form-group">
                    <label>New Password:</label>
                    <input type="password" name="new_password" required>
                </div>
                
                <div class="form-group">
                    <label>Confirm New Password:</label>
                    <input type="password" name="confirm_password" required>
                </div>
                
                <button type="submit" class="btn btn-primary">Change Password</button>
            </form>
        </div>

        <div class="settings-section">
            <h2>SMTP Settings</h2>
            <form method="POST" class="settings-form">
                <input type="hidden" name="action" value="save_smtp">
                
                <div class="form-group">
                    <label>SMTP Host:</label>
                    <input type="text" name="smtp_host" value="<?php echo htmlspecialchars($smtpHost); ?>" placeholder="e.g., smtp.gmail.com">
                </div>
                
                <div class="form-group">
                    <label>SMTP Port:</label>
                    <input type="number" name="smtp_port" value="<?php echo htmlspecialchars($smtpPort); ?>" placeholder="587">
                </div>
                
                <div class="form-group">
                    <label>SMTP Username:</label>
                    <input type="text" name="smtp_username" value="<?php echo htmlspecialchars($smtpUsername); ?>" placeholder="your-email@gmail.com">
                </div>
                
                <div class="form-group">
                    <label>SMTP Password/App Password:</label>
                    <input type="password" name="smtp_password" value="<?php echo htmlspecialchars($smtpPassword); ?>" placeholder="Your app password">
                </div>
                
                <div class="form-group">
                    <label>Encryption:</label>
                    <select name="smtp_encryption">
                        <option value="tls" <?php echo $smtpEncryption == 'tls' ? 'selected' : ''; ?>>TLS</option>
                        <option value="ssl" <?php echo $smtpEncryption == 'ssl' ? 'selected' : ''; ?>>SSL</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>From Email:</label>
                    <input type="email" name="from_email" value="<?php echo htmlspecialchars($fromEmail); ?>" placeholder="noreply@yourdomain.com">
                </div>
                
                <div class="form-group">
                    <label>From Name:</label>
                    <input type="text" name="from_name" value="<?php echo htmlspecialchars($fromName); ?>" placeholder="Ledger Book">
                </div>
                
                <button type="submit" class="btn btn-primary">Save SMTP Settings</button>
                
                <div style="margin-top: 2rem; padding: 1.5rem; background: #fff3cd; border-radius: 12px; border: 1px solid #ffc107;">
                    <h3 style="color: #856404; margin: 0 0 1rem 0; font-size: 1.1rem;">📧 Gmail Setup Instructions</h3>
                    <p style="color: #856404; margin: 0.5rem 0; font-size: 0.9rem;">
                        <strong>Gmail SMTP Settings:</strong><br>
                        • SMTP Host: <code style="background: white; padding: 0.2rem 0.5rem; border-radius: 4px;">smtp.gmail.com</code><br>
                        • SMTP Port: <code style="background: white; padding: 0.2rem 0.5rem; border-radius: 4px;">587</code><br>
                        • Encryption: <code style="background: white; padding: 0.2rem 0.5rem; border-radius: 4px;">TLS</code><br><br>
                        <strong>Important for Gmail:</strong><br>
                        1. Go to your Google Account → Security<br>
                        2. Enable 2-Step Verification<br>
                        3. Create an "App Password" (use this instead of your regular password)<br>
                        4. Use that App Password in SMTP Password field above
                    </p>
                </div>
            </form>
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

    .success-message {
        background: #d4edda;
        color: #155724;
        padding: 1rem;
        border-radius: 10px;
        margin-bottom: 1.5rem;
        border: 1px solid #c3e6cb;
    }

    .error-message {
        background: #f8d7da;
        color: #721c24;
        padding: 1rem;
        border-radius: 10px;
        margin-bottom: 1.5rem;
        border: 1px solid #f5c6cb;
    }

    .settings-container {
        max-width: 900px;
        display: grid;
        gap: 2rem;
    }

    .settings-section {
        background: white;
        padding: 2rem;
        border-radius: 16px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
    }

    .settings-section h2 {
        margin: 0 0 1.5rem 0;
        color: #1a202c;
        font-size: 1.5rem;
        font-weight: 700;
        border-bottom: 2px solid #e9ecef;
        padding-bottom: 0.75rem;
    }

    .settings-form {
        display: flex;
        flex-direction: column;
        gap: 1.25rem;
    }

    .form-group {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .form-group label {
        font-weight: 600;
        color: #4a5568;
        font-size: 0.9rem;
    }

    .form-group input,
    .form-group select {
        padding: 0.75rem 1rem;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        font-size: 0.95rem;
        transition: border-color 0.2s, box-shadow 0.2s;
    }

    .form-group input:focus,
    .form-group select:focus {
        outline: none;
        border-color: #007bff;
        box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.1);
    }

    .btn {
        padding: 0.85rem 2rem;
        border: none;
        border-radius: 10px;
        font-size: 1rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s;
        width: fit-content;
    }

    .btn-primary {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        box-shadow: 0 4px 15px rgba(102, 126, 234, 0.35);
    }

    .btn-primary:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 20px rgba(102, 126, 234, 0.45);
    }

    @media (max-width: 768px) {
        .main-content {
            padding-left: 1rem;
            padding-right: 1rem;
        }

        .settings-section {
            padding: 1.5rem;
        }

        .btn {
            width: 100%;
        }
    }
</style>

</body>
</html>
