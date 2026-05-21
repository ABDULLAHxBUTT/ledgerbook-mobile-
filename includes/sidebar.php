<?php
require_once __DIR__ . '/permissions.php';
?>
<style>
    * {
        box-sizing: border-box;
    }
    
    html, body {
        margin: 0;
        padding: 0;
        overflow-x: hidden;
    }
    
    .hamburger {
        position: fixed;
        top: 0.85rem;
        left: 0.85rem;
        z-index: 1001;
        background: linear-gradient(135deg, #475569 0%, #334155 100%);
        color: white;
        border: none;
        padding: 0.6rem 1rem;
        border-radius: 10px;
        cursor: pointer;
        font-size: 1.1rem;
        box-shadow: 0 4px 15px rgba(71, 85, 105, 0.4);
        transition: all 0.3s;
    }
    .hamburger:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 20px rgba(71, 85, 105, 0.5);
    }
    .sidebar {
        position: fixed;
        top: 0;
        left: -280px;
        width: 280px;
        height: 100%;
        background: linear-gradient(180deg, 
            #1e293b 0%, 
            #334155 30%, 
            #475569 60%, 
            #64748b 100%);
        padding-top: 60px;
        transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        z-index: 999;
        box-shadow: 10px 0 40px rgba(51, 65, 85, 0.4);
        overflow-y: auto;
    }

    @media (min-width: 768px) {
        .sidebar {
            left: 0;
        }
        .main-content {
            margin-left: 280px;
            padding-left: 2rem;
            width: calc(100% - 280px);
        }
    }
    .sidebar::-webkit-scrollbar {
        width: 6px;
    }
    .sidebar::-webkit-scrollbar-track {
        background: rgba(255, 255, 255, 0.1);
    }
    .sidebar::-webkit-scrollbar-thumb {
        background: rgba(255, 255, 255, 0.3);
        border-radius: 3px;
    }
    .sidebar::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: 
            radial-gradient(circle at 10% 20%, rgba(255,255,255,0.1) 0%, transparent 20%),
            radial-gradient(circle at 90% 80%, rgba(255,255,255,0.1) 0%, transparent 20%);
        pointer-events: none;
    }
    .sidebar.open {
        left: 0;
    }

    .sidebar ul {
        list-style: none;
        padding: 0.75rem;
        position: relative;
        z-index: 1;
    }
    .sidebar ul li {
        padding: 0;
        margin-bottom: 0.35rem;
    }
    .sidebar ul li a,
    .sidebar ul li .menu-header {
        color: rgba(255,255,255,0.9);
        text-decoration: none;
        font-size: 0.95rem;
        font-weight: 500;
        display: flex;
        align-items: center;
        gap: 0.85rem;
        padding: 0.85rem 1.25rem;
        cursor: pointer;
        border-radius: 12px;
        transition: all 0.3s;
        position: relative;
        overflow: hidden;
    }
    .sidebar ul li a::before,
    .sidebar ul li .menu-header::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        width: 0;
        height: 100%;
        background: rgba(255,255,255,0.1);
        transition: width 0.3s;
    }
    .sidebar ul li a:hover,
    .sidebar ul li .menu-header:hover {
        color: white;
        background: rgba(255,255,255,0.15);
        transform: translateX(3px);
    }
    .sidebar ul li a:hover::before,
    .sidebar ul li .menu-header:hover::before {
        width: 100%;
    }
    .sidebar ul li a.active {
        background: rgba(255,255,255,0.2);
        color: white;
        font-weight: 600;
        box-shadow: 0 4px 15px rgba(0,0,0,0.1);
    }
    .sidebar ul li .menu-icon {
        font-size: 1.2rem;
        width: 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: rgba(255,255,255,0.1);
        border-radius: 8px;
        flex-shrink: 0;
    }
    .sidebar ul li .submenu {
        display: none;
        background: rgba(0,0,0,0.15);
        border-radius: 10px;
        margin-top: 0.35rem;
        padding: 0.35rem;
        overflow: hidden;
        animation: fadeIn 0.3s ease;
    }
    @keyframes fadeIn {
        from {
            opacity: 0;
            transform: translateY(-10px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
    .sidebar ul li .submenu.show {
        display: block;
    }
    .sidebar ul li .submenu a {
        padding: 0.7rem 1.1rem;
        font-size: 0.875rem;
        color: rgba(255,255,255,0.8);
    }
    .sidebar ul li .submenu a:hover {
        color: white;
        background: rgba(255,255,255,0.15);
    }
    .menu-arrow {
        margin-left: auto;
        transition: transform 0.3s;
        font-size: 0.8rem;
        opacity: 0.7;
    }
    .menu-arrow.rotated {
        transform: rotate(180deg);
    }
    .main-content {
        margin-left: 0;
        padding-top: 80px;
        padding-left: 2rem;
        padding-right: 2rem;
        padding-bottom: 2rem;
        transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        width: 100%;
        min-height: 100vh;
        background: #f8fafc;
    }
    .main-content.sidebar-open {
        margin-left: 280px;
        padding-left: 2rem;
        padding-right: 2rem;
        width: calc(100% - 280px);
    }
</style>

<button class="hamburger" onclick="toggleSidebar()">&#9776;</button>

<div class="sidebar" id="sidebar">
    <div style="height: 30px;"></div>
    <ul>
        <?php if (hasPermission('dashboard')): ?>
            <li><a href="<?php echo BASE_PATH; ?>/index.php"><span class="menu-icon">🏠</span>Dashboard</a></li>
        <?php endif; ?>
        
        <?php if (hasPermission('settings')): ?>
            <li><a href="<?php echo BASE_PATH; ?>/settings.php"><span class="menu-icon">⚙️</span>Settings</a></li>
        <?php endif; ?>
        
        <?php if (hasPermission('purchases') || hasPermission('purchase_returns')): ?>
        <li>
            <div class="menu-header" onclick="toggleSubmenu('purchases')">
                <span class="menu-icon">🛒</span>Purchases <span class="menu-arrow" id="purchases-arrow">▼</span>
            </div>
            <div class="submenu" id="purchases-submenu">
                <?php if (hasPermission('purchases')): ?>
                    <a href="<?php echo BASE_PATH; ?>/settings/purchases.php">Purchases</a>
                <?php endif; ?>
                <?php if (hasPermission('purchase_returns')): ?>
                    <a href="<?php echo BASE_PATH; ?>/settings/purchase-returns.php">Purchase Returns</a>
                <?php endif; ?>
            </div>
        </li>
        <?php endif; ?>
        
        <?php if (hasPermission('customers')): ?>
            <li><a href="<?php echo BASE_PATH; ?>/settings/customer-payment-receipt.php"><span class="menu-icon">🧾</span>Customer Payment & Receipt</a></li>
        <?php endif; ?>
        
        <?php if (hasPermission('sales') || hasPermission('sale_returns')): ?>
        <li>
            <div class="menu-header" onclick="toggleSubmenu('sales')">
                <span class="menu-icon">💰</span>Sales <span class="menu-arrow" id="sales-arrow">▼</span>
            </div>
            <div class="submenu" id="sales-submenu">
                <?php if (hasPermission('sales')): ?>
                    <a href="<?php echo BASE_PATH; ?>/settings/sales.php">Sales</a>
                <?php endif; ?>
                <?php if (hasPermission('sale_returns')): ?>
                    <a href="<?php echo BASE_PATH; ?>/settings/sale-returns.php">Sale Returns</a>
                <?php endif; ?>
                <?php if (hasPermission('sales') || hasPermission('sale_returns')): ?>
                    <a href="<?php echo BASE_PATH; ?>/settings/imei-search.php">IMEI Search</a>
                <?php endif; ?>
            </div>
        </li>
        <?php endif; ?>
        
        <?php if (hasPermission('vouchers') || hasPermission('journal_voucher') || hasPermission('cash_receipt') || hasPermission('cash_payment') || hasPermission('bank_receipt') || hasPermission('bank_payment')): ?>
        <li>
            <div class="menu-header" onclick="toggleSubmenu('vouchers')">
                <span class="menu-icon">📄</span>Vouchers <span class="menu-arrow" id="vouchers-arrow">▼</span>
            </div>
            <div class="submenu" id="vouchers-submenu">
                <?php if (hasPermission('journal_voucher')): ?>
                    <a href="<?php echo BASE_PATH; ?>/settings/journal-voucher.php">Journal Voucher</a>
                <?php endif; ?>
                <?php if (hasPermission('cash_receipt')): ?>
                    <a href="<?php echo BASE_PATH; ?>/settings/cash-receipt.php">Cash Receipt</a>
                <?php endif; ?>
                <?php if (hasPermission('cash_payment')): ?>
                    <a href="<?php echo BASE_PATH; ?>/settings/cash-payment.php">Cash Payment</a>
                <?php endif; ?>
                <?php if (hasPermission('bank_receipt')): ?>
                    <a href="<?php echo BASE_PATH; ?>/settings/bank-receipt.php">Bank Receipt</a>
                <?php endif; ?>
                <?php if (hasPermission('bank_payment')): ?>
                    <a href="<?php echo BASE_PATH; ?>/settings/bank-payment.php">Bank Payment</a>
                <?php endif; ?>
            </div>
        </li>
        <?php endif; ?>
        
        <?php if (hasPermission('accounting_dashboard')): ?>
            <li><a href="<?php echo BASE_PATH; ?>/settings/accounting-dashboard.php"><span class="menu-icon">📊</span>Accounting Dashboard</a></li>
        <?php endif; ?>
        
        <?php if (hasPermission('reports') || hasPermission('comprehensive_reports')): ?>
            <li><a href="<?php echo BASE_PATH; ?>/settings/comprehensive-reports.php"><span class="menu-icon">📈</span>Reports</a></li>
        <?php endif; ?>
    </ul>
</div>

<script>
    function isMobile() {
        return window.innerWidth < 768;
    }

    function toggleSidebar() {
        const sidebar = document.getElementById('sidebar');
        const mainContent = document.querySelector('.main-content');
        
        if (isMobile()) {
            const isCurrentlyOpen = sidebar.style.left === '0px' || sidebar.classList.contains('open');
            if (isCurrentlyOpen) {
                sidebar.style.left = '-280px';
                sidebar.classList.remove('open');
            } else {
                sidebar.style.left = '0';
                sidebar.classList.add('open');
            }
        } else {
            sidebar.classList.toggle('open');
            mainContent.classList.toggle('sidebar-open');
            const isOpen = sidebar.classList.contains('open');
            if (isOpen) {
                sidebar.style.left = '0';
                mainContent.style.marginLeft = '280px';
                mainContent.style.width = 'calc(100% - 280px)';
            } else {
                sidebar.style.left = '-280px';
                mainContent.style.marginLeft = '0';
                mainContent.style.width = '100%';
            }
            localStorage.setItem('sidebarOpen', isOpen ? 'true' : 'false');
        }
    }
    
    function toggleSubmenu(id) {
        const submenu = document.getElementById(id + '-submenu');
        const arrow = document.getElementById(id + '-arrow');
        submenu.classList.toggle('show');
        arrow.classList.toggle('rotated');
    }
    
    document.addEventListener('DOMContentLoaded', function() {
        const sidebar = document.getElementById('sidebar');
        const mainContent = document.querySelector('.main-content');
        
        if (!isMobile()) {
            const sidebarOpen = localStorage.getItem('sidebarOpen');
            if (sidebarOpen !== 'false') {
                sidebar.classList.add('open');
                sidebar.style.left = '0';
                mainContent.style.marginLeft = '280px';
                mainContent.style.width = 'calc(100% - 280px)';
            } else {
                sidebar.style.left = '-280px';
                mainContent.style.marginLeft = '0';
                mainContent.style.width = '100%';
            }
        }
        
        window.addEventListener('resize', function() {
            if (!isMobile()) {
                const sidebarOpen = localStorage.getItem('sidebarOpen');
                if (sidebarOpen !== 'false') {
                    sidebar.style.left = '0';
                    mainContent.style.marginLeft = '280px';
                    mainContent.style.width = 'calc(100% - 280px)';
                } else {
                    sidebar.style.left = '-280px';
                    mainContent.style.marginLeft = '0';
                    mainContent.style.width = '100%';
                }
            } else {
                sidebar.style.left = '-280px';
                mainContent.style.marginLeft = '0';
                mainContent.style.width = '100%';
            }
        });
    });
</script>
