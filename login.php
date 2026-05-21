<?php
session_start();
require 'config.php';

if (isset($_SESSION['user_id'])) {
    header('Location: settings.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);

    if (empty($email) || empty($password)) {
        $error = 'Please fill in all fields';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['permissions'] = $user['permissions'];
            header('Location: settings.php');
            exit;
        } else {
            $error = 'Invalid email or password';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Ledger Book</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 50%, #495057 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
            position: relative;
            overflow: hidden;
        }

        body::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 50%;
            height: 100%;
            background: #495057;
            border-radius: 0 0 0 100px;
        }
        
        .container {
            background: white;
            border-radius: 24px;
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.15);
            width: 100%;
            max-width: 460px;
            overflow: hidden;
            position: relative;
            z-index: 10;
            animation: slideUp 0.5s ease-out;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .header {
            padding: 3rem 2.5rem 2rem;
            text-align: center;
        }
        
        .logo-section {
            margin-bottom: 2rem;
        }

        .logo-img {
            height: 90px;
            width: auto;
            filter: drop-shadow(0 4px 15px rgba(73, 80, 87, 0.2));
        }

        .welcome-text {
            margin-bottom: 0.5rem;
            color: #343a40;
            font-size: 1.75rem;
            font-weight: 800;
            letter-spacing: -0.5px;
        }

        .sub-text {
            color: #64748b;
            font-size: 0.95rem;
            font-weight: 500;
        }
        
        .form-container {
            padding: 0 2.5rem 2.5rem;
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            color: #475569;
            font-weight: 700;
            font-size: 0.825rem;
            text-transform: uppercase;
            letter-spacing: 0.75px;
        }
        
        .form-group input {
            width: 100%;
            padding: 0.875rem 1.25rem;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 1rem;
            transition: all 0.25s;
            background: #f8fafc;
            font-weight: 500;
        }
        
        .form-group input:focus {
            outline: none;
            border-color: #495057;
            background: white;
            box-shadow: 0 0 0 4px rgba(73, 80, 87, 0.1);
        }

        .form-group input::placeholder {
            color: #94a3b8;
            font-weight: 400;
        }
        
        .btn {
            width: 100%;
            padding: 1rem;
            background: linear-gradient(135deg, #495057 0%, #343a40 100%);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 1rem;
            font-weight: 800;
            cursor: pointer;
            transition: all 0.3s;
            box-shadow: 0 4px 15px rgba(73, 80, 87, 0.3);
            text-transform: uppercase;
            letter-spacing: 0.75px;
            margin-top: 0.5rem;
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(73, 80, 87, 0.4);
        }
        
        .btn:active {
            transform: translateY(0);
        }
        
        .error {
            background: #fef2f2;
            color: #b91c1c;
            padding: 1rem;
            border-radius: 12px;
            margin-bottom: 1.5rem;
            border: 1px solid #fecaca;
            text-align: center;
            font-weight: 600;
            font-size: 0.95rem;
        }
        
        .forgot-link {
            text-align: right;
            margin-top: 0.75rem;
            margin-bottom: 1.5rem;
        }
        
        .forgot-link a {
            color: #495057;
            text-decoration: none;
            font-weight: 700;
            font-size: 0.875rem;
            transition: all 0.2s;
        }
        
        .forgot-link a:hover {
            color: #343a40;
            text-decoration: underline;
        }
        
        .home-link {
            text-align: center;
            margin-top: 1.5rem;
        }
        
        .home-link a {
            color: #64748b;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.875rem;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
        }
        
        .home-link a:hover {
            color: #1e293b;
        }
        
        @media (max-width: 480px) {
            body::before {
                display: none;
            }

            body {
                background: #f8f9fa;
            }

            .container {
                border-radius: 20px;
            }
            
            .header,
            .form-container {
                padding: 2.5rem 1.75rem;
            }

            .form-container {
                padding-top: 0;
            }

            .logo-img {
                height: 75px;
            }

            .welcome-text {
                font-size: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="logo-section">
                <img src="<?php echo BASE_PATH; ?>/uploads/logo-menu.png" alt="Ledger Book Logo" class="logo-img">
            </div>
            <div class="welcome-text">Welcome Back</div>
            <div class="sub-text">Please enter your credentials to login</div>
        </div>
        
        <div class="form-container">
            <?php if ($error): ?>
                <div class="error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <div class="form-group">
                    <label>Email Address</label>
                    <div style="position: relative;">
                        <span style="position: absolute; left: 1rem; top: 50%; transform: translateY(-50%); color: #94a3b8;">✉️</span>
                        <input type="email" name="email" placeholder="name@company.com" required autofocus style="padding-left: 3rem;">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Password</label>
                    <div style="position: relative;">
                        <span style="position: absolute; left: 1rem; top: 50%; transform: translateY(-50%); color: #94a3b8;">🔒</span>
                        <input type="password" name="password" placeholder="••••••••" required style="padding-left: 3rem;">
                    </div>
                </div>
                
                <div class="forgot-link">
                    <a href="forgot-password.php">Forgot Password?</a>
                </div>
                
                <button type="submit" class="btn">Sign In to Portal</button>
            </form>
            
            <div class="home-link">
                <a href="index.php">← Back to Home</a>
            </div>
        </div>
    </div>
</body>
</html>
