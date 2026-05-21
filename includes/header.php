<?php
if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/config.php';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($pageTitle) ? $pageTitle : 'Ledger Book'; ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .header {
            background: linear-gradient(135deg, #e2e8f0 0%, #cbd5e1 50%, #94a3b8 100%);
            padding: 0.9rem 1.5rem 0.9rem 5.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1000;
            box-shadow: 0 4px 20px rgba(100, 116, 139, 0.25);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid rgba(71, 85, 105, 0.3);
        }
        .header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: 
                radial-gradient(circle at 10% 30%, rgba(59, 130, 246, 0.08) 0%, transparent 25%),
                radial-gradient(circle at 90% 70%, rgba(168, 85, 247, 0.06) 0%, transparent 25%);
            pointer-events: none;
        }
        .header .logo {
            color: #1e293b;
            font-size: 1.6rem;
            font-weight: 800;
            letter-spacing: 0.8px;
            position: relative;
            z-index: 1;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-right: 2rem;
        }
        .header .logo img {
            height: 45px;
            width: auto;
        }
        .header ul {
            list-style: none;
            display: flex;
            gap: 2rem;
            align-items: center;
            position: relative;
            z-index: 1;
        }
        .header ul li a {
            color: #475569;
            text-decoration: none;
            font-size: 0.95rem;
            font-weight: 600;
            transition: all 0.3s;
            padding: 0.5rem 1rem;
            border-radius: 8px;
        }
        .header ul li a:hover {
            color: #1e293b;
            background: rgba(59, 130, 246, 0.1);
            transform: translateY(-1px);
        }
        .user-info {
            color: #64748b;
            font-size: 0.9rem;
            font-weight: 600;
            padding: 0.5rem 1rem;
            background: rgba(59, 130, 246, 0.08);
            border-radius: 8px;
            border: 1px solid rgba(59, 130, 246, 0.15);
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.65rem 1.5rem;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            text-decoration: none;
            border-radius: 12px;
            font-size: 0.95rem;
            border: none;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.35);
            position: relative;
            overflow: hidden;
        }
        .btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s;
        }
        .btn:hover::before {
            left: 100%;
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.45);
        }
        .btn:active {
            transform: translateY(0);
        }
        .btn-logout {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%) !important;
            box-shadow: 0 4px 15px rgba(239, 68, 68, 0.35) !important;
            color: white !important;
        }
        .btn-logout:hover {
            box-shadow: 0 8px 25px rgba(239, 68, 68, 0.45) !important;
        }
        
        @media (max-width: 768px) {
            .header {
                padding: 0.75rem 1rem 0.75rem 4.5rem;
            }
            .header ul {
                gap: 0.8rem;
            }
            .user-info {
                font-size: 0.8rem;
                padding: 0.35rem 0.7rem;
            }
            .btn {
                padding: 0.5rem 1rem;
                font-size: 0.85rem;
            }
            .header .logo img {
                height: 35px;
            }
            .header .logo {
                margin-right: 1rem;
            }
        }
        
        @media (max-width: 480px) {
            .header {
                padding: 0.65rem 0.8rem 0.65rem 4rem;
            }
            .header ul {
                gap: 0.5rem;
            }
            .user-info {
                font-size: 0.75rem;
                padding: 0.3rem 0.6rem;
            }
            .btn {
                padding: 0.45rem 0.85rem;
                font-size: 0.8rem;
            }
            .header .logo {
                margin-right: 0.5rem;
            }
        }
    </style>
</head>
<body>
    <header class="header">
        <div class="logo">
            <img src="<?php echo BASE_PATH; ?>/uploads/logo-menu.png" alt="Ledger Book Logo">
            <h4 href="">SulanzaBooks</h4>
        </div>
        <ul>
            <!-- <li><a href="<?php echo BASE_PATH; ?>/index.php">Home</a></li> -->
            <?php if (isset($_SESSION['user_id'])): ?>
                <!-- <li class="user-info">Welcome, <?php echo htmlspecialchars($_SESSION['email'] ?? 'User'); ?></li> -->
                <li><a href="<?php echo BASE_PATH; ?>/logout.php" class="btn btn-logout" style="padding: 0.5rem 1.25rem;">Logout</a></li>
            <?php else: ?>
                <li><a href="<?php echo BASE_PATH; ?>/login.php" class="btn">Login</a></li>
            <?php endif; ?>
        </ul>
    </header>
