<?php
session_start();
require 'config.php';
require_once 'includes/permissions.php';

if (isset($_SESSION['user_id'])) {
    requirePermission('dashboard');
}

$pageTitle = 'Ledger Book';
require 'includes/header.php';
?>

<?php if (isset($_SESSION['user_id'])): ?>
    <?php require 'includes/sidebar.php'; ?>
    <div class="main-content">
        <div class="dashboard">
            <h1>Dashboard</h1>
            
            <?php
            $totalSales = 0;
            $totalPurchases = 0;
            $totalIncome = 0;
            $totalExpenses = 0;
            
            try {
                $stmt = $pdo->query("SELECT COALESCE(SUM(net_amount), 0) as total FROM sales");
                $totalSales = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
                
                $stmt = $pdo->query("SELECT COALESCE(SUM(net_amount), 0) as total FROM purchases");
                $totalPurchases = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
                
                $stmt = $pdo->query("SELECT COALESCE(SUM(balance), 0) as total FROM chart_of_accounts WHERE type = 'INCOME'");
                $totalIncome = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
                
                $stmt = $pdo->query("SELECT COALESCE(SUM(balance), 0) as total FROM chart_of_accounts WHERE type = 'EXPENSE'");
                $totalExpenses = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
            } catch(PDOException $e) {}
            
            $dailySales = [];
            $monthlySales = [];
            $monthlyPurchases = [];
            
            try {
                $stmt = $pdo->query("SELECT sale_date, SUM(net_amount) as total FROM sales GROUP BY sale_date ORDER BY sale_date ASC LIMIT 30");
                $dailySales = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                $stmt = $pdo->query("SELECT DATE_FORMAT(sale_date, '%Y-%m') as month, SUM(net_amount) as total FROM sales GROUP BY DATE_FORMAT(sale_date, '%Y-%m') ORDER BY month ASC LIMIT 12");
                $monthlySales = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                $stmt = $pdo->query("SELECT DATE_FORMAT(purchase_date, '%Y-%m') as month, SUM(total_amount) as total FROM purchases GROUP BY DATE_FORMAT(purchase_date, '%Y-%m') ORDER BY month ASC LIMIT 12");
                $monthlyPurchases = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } catch(PDOException $e) {}
            ?>
            
            <div class="dashboard-cards">
                <div class="card sales">
                    <div class="card-icon">💰</div>
                    <div class="card-content">
                        <h3>PKR <?php echo number_format($totalSales, 2); ?></h3>
                        <p>Total Sales</p>
                    </div>
                </div>
                <div class="card purchases">
                    <div class="card-icon">🛒</div>
                    <div class="card-content">
                        <h3>PKR <?php echo number_format($totalPurchases, 2); ?></h3>
                        <p>Total Purchases</p>
                    </div>
                </div>
                <div class="card income">
                    <div class="card-icon">📈</div>
                    <div class="card-content">
                        <h3>PKR <?php echo number_format($totalIncome, 2); ?></h3>
                        <p>Total Income</p>
                    </div>
                </div>
                <div class="card expense">
                    <div class="card-icon">📉</div>
                    <div class="card-content">
                        <h3>PKR <?php echo number_format($totalExpenses, 2); ?></h3>
                        <p>Total Expenses</p>
                    </div>
                </div>
            </div>

            <div class="dashboard-grid">
                <div class="chart-container">
                    <div class="section-header">
                        <h2>Daily Sales (Last 30 Days)</h2>
                    </div>
                    <canvas id="dailySalesChart"></canvas>
                </div>

                <div class="chart-container">
                    <div class="section-header">
                        <h2>Monthly Sales vs Purchases (Last 12 Months)</h2>
                    </div>
                    <canvas id="monthlySalesChart"></canvas>
                </div>

                <div class="quick-actions full-width">
                    <div class="section-header">
                        <h2>Quick Actions</h2>
                    </div>
                    <div class="quick-links">
                        <a href="settings/purchases.php?view=new" class="quick-link">
                            <span class="quick-icon">🛒</span>
                            <span>New Purchase</span>
                        </a>
                        <a href="settings/sales.php?view=new" class="quick-link">
                            <span class="quick-icon">💰</span>
                            <span>New Sale</span>
                        </a>
                        <a href="settings/supplier-management.php?view=new" class="quick-link">
                            <span class="quick-icon">🏢</span>
                            <span>New Supplier</span>
                        </a>
                        <a href="settings/customer-management.php?view=new" class="quick-link">
                            <span class="quick-icon">👤</span>
                            <span>New Customer</span>
                        </a>
                        <a href="settings/accounting-dashboard.php" class="quick-link">
                            <span class="quick-icon">📊</span>
                            <span>Accounting Dashboard</span>
                        </a>
                        <a href="settings/chartofaccounts.php" class="quick-link">
                            <span class="quick-icon">📋</span>
                            <span>Chart of Accounts</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        const dailySalesData = <?php echo json_encode($dailySales); ?>;
        const monthlySalesData = <?php echo json_encode($monthlySales); ?>;
        const monthlyPurchasesData = <?php echo json_encode($monthlyPurchases); ?>;
        
        const dailyLabels = dailySalesData.map(item => item.sale_date);
        const dailyValues = dailySalesData.map(item => parseFloat(item.total));
        
        const allMonths = new Set();
        monthlySalesData.forEach(item => allMonths.add(item.month));
        monthlyPurchasesData.forEach(item => allMonths.add(item.month));
        const sortedMonths = Array.from(allMonths).sort();
        
        const monthlyLabels = sortedMonths.map(month => {
            const [year, m] = month.split('-');
            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            return months[parseInt(m) - 1] + ' ' + year;
        });
        
        const salesByMonth = {};
        monthlySalesData.forEach(item => { salesByMonth[item.month] = parseFloat(item.total); });
        
        const purchasesByMonth = {};
        monthlyPurchasesData.forEach(item => { purchasesByMonth[item.month] = parseFloat(item.total); });
        
        const monthlySalesValues = sortedMonths.map(month => salesByMonth[month] || 0);
        const monthlyPurchasesValues = sortedMonths.map(month => purchasesByMonth[month] || 0);
        
        const dailyCtx = document.getElementById('dailySalesChart').getContext('2d');
        new Chart(dailyCtx, {
            type: 'line',
            data: {
                labels: dailyLabels,
                datasets: [{
                    label: 'Daily Sales',
                    data: dailyValues,
                    borderColor: 'rgb(71, 85, 105)',
                    backgroundColor: 'rgba(71, 85, 105, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: true
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });
        
        const monthlyCtx = document.getElementById('monthlySalesChart').getContext('2d');
        new Chart(monthlyCtx, {
            type: 'bar',
            data: {
                labels: monthlyLabels,
                datasets: [
                    {
                        label: 'Sales',
                        data: monthlySalesValues,
                        backgroundColor: 'rgba(71, 85, 105, 0.8)',
                        borderColor: 'rgb(71, 85, 105)',
                        borderWidth: 1
                    },
                    {
                        label: 'Purchases',
                        data: monthlyPurchasesValues,
                        backgroundColor: 'rgba(239, 68, 68, 0.8)',
                        borderColor: 'rgb(239, 68, 68)',
                        borderWidth: 1
                    }
                ]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: true
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });
    </script>
    
    <style>
        .main-content {
            overflow-x: hidden;
            padding-top: 70px;
            padding-left: 1.5rem;
            padding-right: 1.5rem;
            padding-bottom: 2rem;
            min-height: 100vh;
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 50%, #dee2e6 100%);
        }
        .dashboard {
            width: 100%;
            overflow-x: hidden;
        }
        .dashboard h1 {
            margin-bottom: 2rem;
            color: #1f2937;
            font-size: 2rem;
            font-weight: 800;
            letter-spacing: -0.5px;
        }
        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
            width: 100%;
        }
        .card {
            padding: 1.75rem;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(12px);
            border-radius: 20px;
            display: flex;
            align-items: center;
            gap: 1.5rem;
            box-shadow: 0 4px 30px rgba(0, 0, 0, 0.08);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            width: 100%;
            box-sizing: border-box;
            border: 1px solid rgba(255, 255, 255, 0.9);
        }
        .card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.12);
        }
        .card-icon {
            font-size: 2.75rem;
            width: 80px;
            height: 80px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 16px;
            background: linear-gradient(135deg, #475569 0%, #334155 100%);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }
        .card.sales .card-icon {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            box-shadow: 0 4px 15px rgba(16, 185, 129, 0.3);
        }
        .card.purchases .card-icon {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            box-shadow: 0 4px 15px rgba(239, 68, 68, 0.3);
        }
        .card.income .card-icon {
            background: linear-gradient(135deg, #64748b 0%, #475569 100%);
            box-shadow: 0 4px 15px rgba(71, 85, 105, 0.3);
        }
        .card.expense .card-icon {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            box-shadow: 0 4px 15px rgba(245, 158, 11, 0.3);
        }
        .card-content h3 {
            font-size: 1.75rem;
            color: #1f2937;
            margin-bottom: 0.25rem;
            font-weight: 900;
            letter-spacing: -0.5px;
        }
        .card-content p {
            color: #6b7280;
            font-weight: 700;
            margin: 0;
            font-size: 0.925rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .dashboard-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.75rem;
            width: 100%;
            box-sizing: border-box;
        }
        .chart-container,
        .quick-actions {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(12px);
            padding: 2rem;
            border-radius: 20px;
            box-shadow: 0 4px 30px rgba(0, 0, 0, 0.08);
            width: 100%;
            box-sizing: border-box;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.9);
        }
        .chart-container canvas {
            max-width: 100%;
            width: 100% !important;
            height: auto !important;
        }
        .quick-actions.full-width {
            grid-column: 1 / -1;
        }
        .section-header {
            margin-bottom: 1.75rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid #f3f4f6;
        }
        .section-header h2 {
            font-size: 1.35rem;
            color: #1f2937;
            font-weight: 800;
            margin: 0;
            letter-spacing: -0.25px;
        }
        .quick-links {
            display: grid;
            grid-template-columns: repeat(6, 1fr);
            gap: 1rem;
            width: 100%;
        }
        .quick-link {
            padding: 1.25rem;
            background: linear-gradient(145deg, #f9fafb 0%, #f3f4f6 100%);
            border-radius: 16px;
            display: flex;
            align-items: center;
            gap: 1.125rem;
            text-decoration: none;
            color: #1f2937;
            font-weight: 700;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border: 1px solid transparent;
        }
        .quick-link:hover {
            background: linear-gradient(145deg, #ffffff 0%, #f9fafb 100%);
            transform: translateY(-4px);
            box-shadow: 0 8px 25px rgba(73, 80, 87, 0.15);
            border-color: #e5e7eb;
        }
        .quick-icon {
            font-size: 1.75rem;
        }
        @media (max-width: 1100px) {
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
        }
        @media (max-width: 1400px) {
            .quick-links {
                grid-template-columns: repeat(4, 1fr);
            }
        }
        @media (max-width: 1200px) {
            .dashboard-cards {
                grid-template-columns: repeat(4, 1fr);
            }
            .card {
                padding: 1.25rem;
            }
            .card-content h3 {
                font-size: 1.25rem;
            }
            .card-content p {
                font-size: 0.8rem;
            }
            .card-icon {
                width: 60px;
                height: 60px;
                font-size: 1.75rem;
            }
            .quick-links {
                grid-template-columns: repeat(4, 1fr);
            }
        }
        @media (max-width: 900px) {
            .main-content {
                padding-left: 1rem !important;
                padding-right: 1rem !important;
            }
            .dashboard h1 {
                font-size: 1.75rem;
            }
            .dashboard-cards {
                grid-template-columns: repeat(4, 1fr);
            }
            .card {
                padding: 1rem;
                gap: 1rem;
            }
            .card-content h3 {
                font-size: 1.1rem;
            }
            .card-content p {
                font-size: 0.75rem;
            }
            .card-icon {
                width: 50px;
                height: 50px;
                font-size: 1.5rem;
            }
            .quick-links {
                grid-template-columns: repeat(4, 1fr);
            }
            .quick-link {
                padding: 1rem;
            }
        }
        @media (max-width: 700px) {
            .dashboard-cards {
                grid-template-columns: repeat(2, 1fr);
            }
            .quick-links {
                grid-template-columns: repeat(2, 1fr);
            }
        }
    </style>
<?php else: ?>
    <div class="home-container">
        <div class="hero-section">
            <div class="hero-content">
                <h1 class="hero-title">Professional <span class="highlight">Accounting System</span></h1>
                <p class="hero-subtitle">Manage your finances with ease. Track purchases, sales, inventory, and more with our complete ledger book solution.</p>
                <div class="hero-buttons">
                    <a href="login.php" class="btn-primary">Get Started</a>
                </div>
            </div>
            
            <div class="hero-illustration">
                <div class="card-stack">
                    <div class="card-front">
                        <div class="card-header">Ledger Book</div>
                        <div class="card-stats">
                            <div class="stat">
                                <span class="stat-label">Total Assets</span>
                                <span class="stat-value">PKR 500,000</span>
                            </div>
                            <div class="stat">
                                <span class="stat-label">Total Sales</span>
                                <span class="stat-value">PKR 250,000</span>
                            </div>
                        </div>
                    </div>
                    <div class="card-back"></div>
                </div>
            </div>
        </div>

        <div class="features-section">
            <div class="feature-card">
                <div class="feature-icon">📊</div>
                <h3>Real-time Dashboard</h3>
                <p>Get complete overview of your financial status with our professional dashboard.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon">🛒</div>
                <h3>Purchase Management</h3>
                <p>Track all your purchases and manage supplier payments efficiently.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon">💰</div>
                <h3>Sales Management</h3>
                <p>Record sales with barcode scanning and manage customer accounts easily.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon">📦</div>
                <h3>Inventory Control</h3>
                <p>Keep track of your stock levels with automatic updates on every transaction.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon">📋</div>
                <h3>Ledger Management</h3>
                <p>Maintain complete supplier and customer ledgers with running balances.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon">📈</div>
                <h3>Financial Reports</h3>
                <p>View detailed transaction history and analyze your business performance.</p>
            </div>
        </div>
    </div>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 50%, #dee2e6 100%);
            min-height: 100vh;
        }

        .home-container {
            padding-top: 80px;
        }

        .hero-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 4rem;
            padding: 5rem 2rem;
            max-width: 1400px;
            margin: 0 auto;
            align-items: center;
        }

        .hero-title {
            font-size: 3.5rem;
            font-weight: 900;
            color: #1f2937;
            line-height: 1.1;
            margin-bottom: 1.75rem;
            letter-spacing: -1px;
        }

        .highlight {
            background: linear-gradient(135deg, #495057 0%, #343a40 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .hero-subtitle {
            font-size: 1.25rem;
            color: #6b7280;
            line-height: 1.8;
            margin-bottom: 2.5rem;
            font-weight: 500;
        }

        .hero-buttons {
            display: flex;
            gap: 1.25rem;
        }

        .btn-primary {
            padding: 1.125rem 3rem;
            background: linear-gradient(135deg, #495057 0%, #343a40 100%);
            color: white;
            border: none;
            border-radius: 14px;
            font-size: 1.05rem;
            font-weight: 800;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 20px rgba(73, 80, 87, 0.4);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .btn-primary:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 40px rgba(73, 80, 87, 0.5);
        }

        .hero-illustration {
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .card-stack {
            position: relative;
            width: 420px;
            height: 480px;
        }

        .card-front {
            position: absolute;
            top: 0;
            left: 0;
            width: 380px;
            height: 450px;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(12px);
            border-radius: 24px;
            box-shadow: 0 25px 70px rgba(0, 0, 0, 0.12);
            padding: 2.5rem;
            z-index: 10;
            border: 1px solid rgba(255, 255, 255, 0.9);
        }

        .card-back {
            position: absolute;
            top: 35px;
            left: 35px;
            width: 380px;
            height: 450px;
            background: linear-gradient(135deg, #495057 0%, #343a40 100%);
            border-radius: 24px;
            opacity: 0.25;
            box-shadow: 0 25px 70px rgba(73, 80, 87, 0.3);
        }

        .card-header {
            font-size: 1.75rem;
            font-weight: 900;
            background: linear-gradient(135deg, #495057 0%, #343a40 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 2.5rem;
            text-align: center;
            letter-spacing: -0.5px;
        }

        .card-stats {
            display: flex;
            flex-direction: column;
            gap: 1.75rem;
        }

        .stat {
            background: linear-gradient(145deg, #f9fafb 0%, #f3f4f6 100%);
            padding: 1.75rem;
            border-radius: 16px;
            text-align: center;
            border: 1px solid #e5e7eb;
        }

        .stat-label {
            display: block;
            font-size: 0.8rem;
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            margin-bottom: 0.75rem;
            font-weight: 700;
        }

        .stat-value {
            display: block;
            font-size: 1.85rem;
            font-weight: 900;
            color: #1f2937;
            letter-spacing: -0.5px;
        }

        .features-section {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 2rem;
            padding: 5rem 2rem;
            max-width: 1400px;
            margin: 0 auto;
        }

        .feature-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(12px);
            padding: 2.5rem;
            border-radius: 20px;
            box-shadow: 0 4px 30px rgba(0, 0, 0, 0.08);
            text-align: center;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border: 1px solid rgba(255, 255, 255, 0.9);
        }

        .feature-card:hover {
            transform: translateY(-10px) scale(1.03);
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.12);
        }

        .feature-icon {
            font-size: 4rem;
            margin-bottom: 1.25rem;
        }

        .feature-card h3 {
            font-size: 1.35rem;
            color: #1f2937;
            margin-bottom: 1rem;
            font-weight: 800;
            letter-spacing: -0.25px;
        }

        .feature-card p {
            color: #6b7280;
            line-height: 1.7;
            font-size: 1rem;
            font-weight: 500;
        }

        @media (max-width: 1024px) {
            .hero-section {
                grid-template-columns: 1fr;
                padding: 3rem 1.5rem;
                text-align: center;
                gap: 2.5rem;
            }

            .hero-title {
                font-size: 2.25rem;
            }

            .hero-buttons {
                justify-content: center;
            }

            .card-stack {
                width: 320px;
                height: 380px;
            }

            .card-front {
                width: 300px;
                height: 360px;
                padding: 2rem;
            }

            .card-back {
                width: 300px;
                height: 360px;
                top: 25px;
                left: 25px;
            }

            .features-section {
                padding: 3rem 1.5rem;
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 640px) {
            .hero-section {
                padding: 2.5rem 1rem;
            }

            .hero-title {
                font-size: 1.75rem;
            }

            .hero-subtitle {
                font-size: 1rem;
            }

            .features-section {
                grid-template-columns: 1fr;
                padding: 2.5rem 1rem;
            }

            .card-stack {
                width: 290px;
                height: 350px;
            }

            .card-front {
                width: 270px;
                height: 330px;
                padding: 1.5rem;
            }

            .card-back {
                width: 270px;
                height: 330px;
                top: 20px;
                left: 20px;
            }

            .stat {
                padding: 1.25rem;
            }

            .stat-value {
                font-size: 1.5rem;
            }

            .card-header {
                font-size: 1.5rem;
                margin-bottom: 1.75rem;
            }
        }
    </style>
<?php endif; ?>

</body>
</html>