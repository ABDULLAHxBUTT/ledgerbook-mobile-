<?php
session_start();
require 'config.php';
require_once 'includes/permissions.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$pageTitle = 'Settings';
require 'includes/header.php';
?>

<?php require 'includes/sidebar.php'; ?>

<div class="main-content">
    <h2>⚙️ Settings</h2>
    
    <div class="settings-cards">
        <?php if (hasPermission('accounting_dashboard')): ?>
        <a href="<?php echo BASE_PATH; ?>/settings/accounting-dashboard.php" class="setting-card">
            <div class="card-icon">📊</div>
            <div class="card-title">Accounting Dashboard</div>
        </a>
        <?php endif; ?>
        
        <?php if (hasPermission('company_details')): ?>
        <a href="<?php echo BASE_PATH; ?>/company_details.php" class="setting-card">
            <div class="card-icon">🏢</div>
            <div class="card-title">Company Profile</div>
        </a>
        <?php endif; ?>
        
        <?php if (hasPermission('users')): ?>
        <a href="<?php echo BASE_PATH; ?>/settings/users-management.php" class="setting-card">
            <div class="card-icon">👤</div>
            <div class="card-title">User Accounts</div>
        </a>
        <?php endif; ?>
        
        <?php if (hasPermission('password_settings')): ?>
        <a href="<?php echo BASE_PATH; ?>/settings/password-settings.php" class="setting-card">
            <div class="card-icon">🔒</div>
            <div class="card-title">Password & SMTP Settings</div>
        </a>
        <?php endif; ?>
        
        <?php if (hasPermission('suppliers')): ?>
        <a href="<?php echo BASE_PATH; ?>/settings/supplier-management.php" class="setting-card">
            <div class="card-icon">👥</div>
            <div class="card-title">Suppliers</div>
        </a>
        <?php endif; ?>
        
        <?php if (hasPermission('customers')): ?>
        <a href="<?php echo BASE_PATH; ?>/settings/customer-management.php" class="setting-card">
            <div class="card-icon">🧑‍💼</div>
            <div class="card-title">Customers</div>
        </a>
        <a href="<?php echo BASE_PATH; ?>/settings/customer-payment-receipt.php" class="setting-card">
            <div class="card-icon">🧾</div>
            <div class="card-title">Customer Payment & Receipt</div>
        </a>
        <?php endif; ?>
        
        <?php if (hasPermission('employees')): ?>
        <a href="<?php echo BASE_PATH; ?>/settings/employee-management.php" class="setting-card">
            <div class="card-icon">👨‍💼</div>
            <div class="card-title">Employees</div>
        </a>
        <?php endif; ?>
        
        <?php if (hasPermission('categories')): ?>
        <a href="<?php echo BASE_PATH; ?>/settings/category-management.php" class="setting-card">
            <div class="card-icon">🗂️</div>
            <div class="card-title">Category</div>
        </a>
        <?php endif; ?>
        
        <?php if (hasPermission('items')): ?>
        <a href="<?php echo BASE_PATH; ?>/settings/item-management.php" class="setting-card">
            <div class="card-icon">📋</div>
            <div class="card-title">Items</div>
        </a>
        <?php endif; ?>
        
        <?php if (hasPermission('items')): ?>
        <a href="<?php echo BASE_PATH; ?>/settings/stock-audit.php" class="setting-card">
            <div class="card-icon">✅</div>
            <div class="card-title">Stock Audit</div>
        </a>
        <?php endif; ?>
        
        <?php if (hasPermission('chart_of_accounts')): ?>
        <a href="<?php echo BASE_PATH; ?>/settings/chartofaccounts.php" class="setting-card">
            <div class="card-icon">📈</div>
            <div class="card-title">Chart of Accounts</div>
        </a>
        <?php endif; ?>
        
        <?php if (hasPermission('salary_expenses')): ?>
        <a href="<?php echo BASE_PATH; ?>/settings/salary-expenses.php" class="setting-card">
            <div class="card-icon">💸</div>
            <div class="card-title">Salary & Expenses</div>
        </a>
        <?php endif; ?>
    </div>
</div>

<style>
    * {
        box-sizing: border-box;
    }

    .main-content {
        padding-top: 70px;
        padding-left: 1.5rem;
        padding-right: 1.5rem;
        padding-bottom: 1.5rem;
        min-height: 100vh;
        background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 50%, #dee2e6 100%);
    }

    h2 {
        color: #343a40;
        font-size: 2.5rem;
        font-weight: 800;
        margin-bottom: 2rem;
        display: flex;
        align-items: center;
        gap: 0.75rem;
    }

    .settings-cards {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
        gap: 1.5rem;
    }

    .setting-card {
        background: white;
        border-radius: 20px;
        padding: 2rem;
        text-align: center;
        box-shadow: 0 8px 30px rgba(0, 0, 0, 0.08);
        text-decoration: none;
        color: inherit;
        transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        position: relative;
        overflow: hidden;
        border: 1px solid rgba(0, 0, 0, 0.05);
    }

    .setting-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 5px;
        background: linear-gradient(90deg, #6c757d 0%, #495057 100%);
        transform: scaleX(0);
        transition: transform 0.4s ease;
    }

    .setting-card:hover::before {
        transform: scaleX(1);
    }

    .setting-card:hover {
        transform: translateY(-10px) scale(1.02);
        box-shadow: 0 20px 50px rgba(0, 0, 0, 0.15);
        border-color: rgba(0, 0, 0, 0.1);
    }

    .card-icon {
        font-size: 2.5rem;
        margin-bottom: 1.25rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 80px;
        height: 80px;
        border-radius: 50%;
        background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
        transition: all 0.4s ease;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    }

    .setting-card:hover .card-icon {
        background: linear-gradient(135deg, #6c757d 0%, #495057 100%);
        color: white;
        transform: rotate(10deg) scale(1.1);
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.2);
    }

    .card-title {
        font-size: 1.1rem;
        font-weight: 700;
        color: #343a40;
        letter-spacing: 0.3px;
        margin: 0;
    }

    @media (max-width: 900px) {
        .main-content {
            padding-left: 1rem;
            padding-right: 1rem;
        }

        h2 {
            font-size: 2rem;
        }

        .settings-cards {
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 1.25rem;
        }

        .setting-card {
            padding: 1.75rem;
        }

        .card-icon {
            width: 70px;
            height: 70px;
            font-size: 2.25rem;
        }
    }

    @media (max-width: 600px) {
        .settings-cards {
            grid-template-columns: 1fr;
        }

        h2 {
            font-size: 1.75rem;
        }

        .setting-card {
            padding: 2rem;
        }
    }
</style>

</body>
</html>
