<?php
session_start();
require 'config.php';
require __DIR__ . '/vendor/autoload.php';

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = trim($_POST['email'] ?? '');
    
    if (empty($email)) {
        $error = 'Email is required';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email format';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user) {
                $code = str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
                
                $stmt = $pdo->prepare("DELETE FROM password_resets WHERE email = ?");
                $stmt->execute([$email]);
                
                $stmt = $pdo->prepare("INSERT INTO password_resets (email, code, expires_at, created_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR), NOW())");
                $stmt->execute([$email, $code]);
                
                $_SESSION['reset_email'] = $email;
                $_SESSION['reset_code'] = $code;
                
                $emailSent = false;
                $emailError = '';
                try {
                    $stmtSmtp = $pdo->query("SELECT * FROM smtp_settings ORDER BY id DESC LIMIT 1");
                    $smtp = $stmtSmtp->fetch(PDO::FETCH_ASSOC);
                    
                    if ($smtp && !empty($smtp['smtp_host']) && !empty($smtp['smtp_username']) && !empty($smtp['smtp_password'])) {
                        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
                        
                        try {
                            $mail->isSMTP();
                            $mail->Host = $smtp['smtp_host'];
                            $mail->SMTPAuth = true;
                            $mail->Username = $smtp['smtp_username'];
                            $mail->Password = $smtp['smtp_password'];
                            $mail->SMTPSecure = $smtp['smtp_encryption'] == 'ssl' ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS : PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                            $mail->Port = $smtp['smtp_port'];
                            
                            $mail->setFrom($smtp['from_email'] ?? $smtp['smtp_username'], $smtp['from_name'] ?? 'Ledger Book');
                            $mail->addAddress($email);
                            
                            $mail->Subject = 'Password Reset Code - Ledger Book';
                            $mail->Body = "Your password reset code is: $code\n\nThis code will expire in 1 hour.\n\nIf you didn't request this, please ignore this email.";
                            
                            $mail->send();
                            $emailSent = true;
                        } catch (PHPMailer\PHPMailer\Exception $e) {
                            $emailError = $e->getMessage();
                            $emailSent = false;
                        }
                    } else {
                        $emailError = 'SMTP settings not configured properly';
                    }
                } catch (Exception $e) {
                    $emailError = $e->getMessage();
                    $emailSent = false;
                }
                
                if ($emailSent) {
                    $success = 'Reset code sent to your email! Please check your inbox.';
                } else {
                    $success = 'Reset code generated! (Email sending failed)';
                    if (!empty($emailError)) {
                        $success .= '<br><br><strong>Error:</strong> ' . htmlspecialchars($emailError);
                    }
                    $success .= '<br><br><strong>Code for testing:</strong> <span style="font-size: 1.5rem; color: #667eea; font-weight: 800;">' . $code . '</span>';
                }
                
                header('Location: reset-password.php?email=' . urlencode($email) . '&code=' . urlencode($code));
                exit;
            } else {
                $error = 'No account found with this email';
            }
        } catch(PDOException $e) {
            $error = 'Error: ' . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - Ledger Book</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }
        
        .container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            width: 100%;
            max-width: 450px;
            overflow: hidden;
        }
        
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 2.5rem 2rem;
            text-align: center;
        }
        
        .header h1 {
            color: white;
            font-size: 1.8rem;
            margin-bottom: 0.5rem;
        }
        
        .header p {
            color: rgba(255, 255, 255, 0.9);
            font-size: 0.95rem;
        }
        
        .form-container {
            padding: 2.5rem 2rem;
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            color: #4a5568;
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .form-group input {
            width: 100%;
            padding: 0.9rem 1rem;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 1rem;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        
        .form-group input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
        }
        
        .btn {
            width: 100%;
            padding: 1rem;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(102, 126, 234, 0.5);
        }
        
        .btn:active {
            transform: translateY(0);
        }
        
        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            border: 1px solid #c3e6cb;
            text-align: center;
        }
        
        .error-message {
            background: #f8d7da;
            color: #721c24;
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            border: 1px solid #f5c6cb;
            text-align: center;
        }
        
        .back-link {
            text-align: center;
            margin-top: 1.5rem;
        }
        
        .back-link a {
            color: #667eea;
            text-decoration: none;
            font-weight: 600;
        }
        
        .back-link a:hover {
            text-decoration: underline;
        }
        
        @media (max-width: 480px) {
            .container {
                border-radius: 16px;
            }
            
            .header,
            .form-container {
                padding: 2rem 1.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🔐 Forgot Password</h1>
            <p>Enter your email to receive reset code</p>
        </div>
        
        <div class="form-container">
            <?php if ($success): ?>
                <div class="success-message"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="error-message"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="form-group">
                    <label>Email Address</label>
                    <input type="email" name="email" placeholder="your-email@example.com" required autofocus>
                </div>
                
                <button type="submit" class="btn">Send Reset Code</button>
            </form>
            
            <div class="back-link">
                <a href="login.php">← Back to Login</a>
            </div>
        </div>
    </div>
</body>
</html>
