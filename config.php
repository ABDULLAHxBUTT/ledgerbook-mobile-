<?php
$host = 'localhost';
$dbname = 'ledgerbook';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $sql = "CREATE TABLE IF NOT EXISTS `company_details` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `title` varchar(255) NOT NULL,
      `slogan` varchar(255) DEFAULT NULL,
      `ntn` varchar(100) DEFAULT NULL,
      `tax` varchar(100) DEFAULT NULL,
      `address` text,
      `contact` varchar(100) DEFAULT NULL,
      `email` varchar(255) DEFAULT NULL,
      `logo` varchar(255) DEFAULT NULL,
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);

    try {
        $stmt = $pdo->query("SELECT username FROM users LIMIT 1");
    } catch(PDOException $e) {
        $pdo->exec("DROP TABLE IF EXISTS users");
    }

    $sql = "CREATE TABLE IF NOT EXISTS `users` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `username` varchar(255) NOT NULL,
      `password` varchar(255) NOT NULL,
      `first_name` varchar(255) DEFAULT NULL,
      `last_name` varchar(255) DEFAULT NULL,
      `designation` varchar(255) DEFAULT NULL,
      `contact_no` varchar(100) DEFAULT NULL,
      `email` varchar(255) NOT NULL,
      `email_app_password` varchar(255) DEFAULT NULL,
      `address` text,
      `cash_in_hand` tinyint(1) DEFAULT 0,
      `role` varchar(50) DEFAULT 'user',
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`),
      UNIQUE KEY `username` (`username`),
      UNIQUE KEY `email` (`email`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);

    $stmt = $pdo->query("SELECT COUNT(*) FROM users");
    if ($stmt->fetchColumn() == 0) {
        $adminPassword = password_hash('admin123', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (username, password, first_name, last_name, designation, email, cash_in_hand, role, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
        $stmt->execute(['admin', $adminPassword, 'M.', 'BILAL', 'Administrator', 'admin@gmail.com', 1, 'admin']);
    }

    $sql = "CREATE TABLE IF NOT EXISTS `suppliers` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `code` varchar(100) DEFAULT NULL,
      `title` varchar(255) NOT NULL,
      `person` varchar(255) DEFAULT NULL,
      `email` varchar(255) DEFAULT NULL,
      `contact_no` varchar(100) DEFAULT NULL,
      `city` varchar(100) DEFAULT NULL,
      `address` text,
      `cnic` varchar(100) DEFAULT NULL,
      `bank_name` varchar(255) DEFAULT NULL,
      `bank_title` varchar(255) DEFAULT NULL,
      `bank_account` varchar(100) DEFAULT NULL,
      `status` varchar(20) DEFAULT 'ACTIVE',
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);

    $sql = "CREATE TABLE IF NOT EXISTS `cities` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `name` varchar(255) NOT NULL,
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`),
      UNIQUE KEY `name` (`name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);

    $sql = "CREATE TABLE IF NOT EXISTS `areas` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `name` varchar(255) NOT NULL,
      `city_id` int(11) DEFAULT NULL,
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`),
      UNIQUE KEY `name_city` (`name`, `city_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);

    $sql = "CREATE TABLE IF NOT EXISTS `customers` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `code` varchar(100) DEFAULT NULL,
      `title` varchar(50) DEFAULT NULL,
      `first_name` varchar(255) DEFAULT NULL,
      `last_name` varchar(255) DEFAULT NULL,
      `account_title` varchar(255) DEFAULT NULL,
      `manual_code` varchar(100) DEFAULT NULL,
      `ntn` varchar(100) DEFAULT NULL,
      `cnic` varchar(100) DEFAULT NULL,
      `email` varchar(255) DEFAULT NULL,
      `contact_no` varchar(100) DEFAULT NULL,
      `city_id` int(11) DEFAULT NULL,
      `area_id` int(11) DEFAULT NULL,
      `address` text,
      `registration_date` date NOT NULL,
      `status` varchar(20) DEFAULT 'ACTIVE',
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);

    $sql = "CREATE TABLE IF NOT EXISTS `employees` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `code` varchar(100) DEFAULT NULL,
      `title` varchar(50) DEFAULT NULL,
      `first_name` varchar(255) DEFAULT NULL,
      `last_name` varchar(255) DEFAULT NULL,
      `account_title` varchar(255) DEFAULT NULL,
      `designation` varchar(255) DEFAULT NULL,
      `salary_type` varchar(20) DEFAULT 'MONTHLY',
      `salary_amount` decimal(12,2) DEFAULT 0,
      `cnic` varchar(100) DEFAULT NULL,
      `email` varchar(255) DEFAULT NULL,
      `contact_no` varchar(100) DEFAULT NULL,
      `telephone` varchar(100) DEFAULT NULL,
      `address` text,
      `city` varchar(255) DEFAULT NULL,
      `bank_title` varchar(255) DEFAULT NULL,
      `bank_account` varchar(100) DEFAULT NULL,
      `registration_date` date NOT NULL,
      `status` varchar(20) DEFAULT 'ACTIVE',
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);

    $sql = "CREATE TABLE IF NOT EXISTS `categories` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `code` varchar(100) DEFAULT NULL,
      `title` varchar(255) NOT NULL,
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);

    $sql = "CREATE TABLE IF NOT EXISTS `items` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `category_id` int(11) DEFAULT NULL,
      `barcode` varchar(255) DEFAULT NULL,
      `name` varchar(255) NOT NULL,
      `details` text,
      `purchase_rate` decimal(15,2) DEFAULT 0,
      `sale_rate` decimal(15,2) DEFAULT 0,
      `stock` decimal(15,2) DEFAULT 0,
      `status` varchar(20) DEFAULT 'ACTIVE',
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);

    $sql = "CREATE TABLE IF NOT EXISTS `purchases` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `bill_no` varchar(100) NOT NULL,
      `purchase_date` date NOT NULL,
      `supplier_id` int(11) DEFAULT NULL,
      `total_amount` decimal(15,2) DEFAULT 0,
      `notes` text,
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`),
      UNIQUE KEY `bill_no` (`bill_no`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);

    $sql = "CREATE TABLE IF NOT EXISTS `purchase_items` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `purchase_id` int(11) NOT NULL,
      `item_id` int(11) NOT NULL,
      `purchase_rate` decimal(15,2) NOT NULL,
      `sale_rate` decimal(15,2) NOT NULL,
      `quantity` decimal(15,2) NOT NULL,
      `total` decimal(15,2) NOT NULL,
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);

    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM sales LIKE 'invoice_no'");
        if ($stmt->fetch()) {
            $pdo->exec("DROP TABLE IF EXISTS sales");
            $pdo->exec("DROP TABLE IF EXISTS sale_items");
        }
    } catch(PDOException $e) {
    }

    $sql = "CREATE TABLE IF NOT EXISTS `sales` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `bill_no` varchar(100) NOT NULL,
      `sale_date` date NOT NULL,
      `customer_id` int(11) DEFAULT NULL,
      `sale_type` enum('CASH','CREDIT') NOT NULL DEFAULT 'CASH',
      `total_amount` decimal(15,2) DEFAULT 0,
      `discount_type` varchar(20) DEFAULT NULL,
      `discount_value` decimal(15,2) DEFAULT 0,
      `discount_amount` decimal(15,2) DEFAULT 0,
      `net_amount` decimal(15,2) DEFAULT 0,
      `notes` text,
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`),
      UNIQUE KEY `bill_no` (`bill_no`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);
    
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM sales LIKE 'sale_type'");
        if (!$stmt->fetch()) {
            $pdo->exec("ALTER TABLE sales ADD COLUMN sale_type enum('CASH','CREDIT') NOT NULL DEFAULT 'CASH' AFTER customer_id");
        }
    } catch(PDOException $e) {
    }

    $sql = "CREATE TABLE IF NOT EXISTS `sale_items` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `sale_id` int(11) NOT NULL,
      `item_id` int(11) NOT NULL,
      `purchase_rate` decimal(15,2) NOT NULL DEFAULT 0,
      `sale_rate` decimal(15,2) NOT NULL,
      `quantity` decimal(15,2) NOT NULL,
      `total` decimal(15,2) NOT NULL,
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);
    
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM sale_items LIKE 'purchase_rate'");
        if (!$stmt->fetch()) {
            $pdo->exec("ALTER TABLE sale_items ADD COLUMN purchase_rate decimal(15,2) NOT NULL DEFAULT 0 AFTER item_id");
        }
    } catch(PDOException $e) {
    }

    $sql = "CREATE TABLE IF NOT EXISTS `sale_returns` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `return_no` varchar(100) NOT NULL,
      `return_date` date NOT NULL,
      `customer_id` int(11) DEFAULT NULL,
      `sale_type` enum('CASH','CREDIT') NOT NULL DEFAULT 'CASH',
      `total_amount` decimal(15,2) DEFAULT 0,
      `notes` text,
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`),
      UNIQUE KEY `return_no` (`return_no`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);
    
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM sale_returns LIKE 'sale_type'");
        if (!$stmt->fetch()) {
            $pdo->exec("ALTER TABLE sale_returns ADD COLUMN sale_type enum('CASH','CREDIT') NOT NULL DEFAULT 'CASH' AFTER customer_id");
        }
    } catch(PDOException $e) {
    }

    $sql = "CREATE TABLE IF NOT EXISTS `sale_return_items` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `sale_return_id` int(11) NOT NULL,
      `item_id` int(11) NOT NULL,
      `purchase_rate` decimal(15,2) NOT NULL DEFAULT 0,
      `sale_rate` decimal(15,2) NOT NULL,
      `quantity` decimal(15,2) NOT NULL,
      `total` decimal(15,2) NOT NULL,
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);
    
    $sql = "CREATE TABLE IF NOT EXISTS `salary_payments` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `payment_date` date NOT NULL,
      `employee_id` int(11) NOT NULL,
      `amount` decimal(15,2) NOT NULL,
      `payment_account_id` int(11) DEFAULT NULL,
      `expense_account_id` int(11) DEFAULT NULL,
      `description` text,
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);
    
    try {
        $pdo->exec("ALTER TABLE `salary_payments` ADD COLUMN IF NOT EXISTS `payment_account_id` int(11) DEFAULT NULL AFTER `amount`");
    } catch (PDOException $e) {}
    
    try {
        $pdo->exec("ALTER TABLE `salary_payments` ADD COLUMN IF NOT EXISTS `expense_account_id` int(11) DEFAULT NULL AFTER `payment_account_id`");
    } catch (PDOException $e) {}
    
    $sql = "CREATE TABLE IF NOT EXISTS `other_expenses` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `expense_date` date NOT NULL,
      `expense_type` varchar(255) NOT NULL,
      `payment_account_id` int(11) DEFAULT NULL,
      `expense_account_id` int(11) DEFAULT NULL,
      `description` text,
      `amount` decimal(15,2) NOT NULL,
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);
    
    try {
        $pdo->exec("ALTER TABLE `other_expenses` ADD COLUMN IF NOT EXISTS `payment_account_id` int(11) DEFAULT NULL AFTER `expense_type`");
    } catch (PDOException $e) {}
    
    try {
        $pdo->exec("ALTER TABLE `other_expenses` ADD COLUMN IF NOT EXISTS `expense_account_id` int(11) DEFAULT NULL AFTER `payment_account_id`");
    } catch (PDOException $e) {}

    $sql = "CREATE TABLE IF NOT EXISTS `chart_of_accounts` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `code` varchar(100) NOT NULL,
      `name` varchar(255) NOT NULL,
      `type` enum('ASSET','LIABILITY','CAPITAL','INCOME','EXPENSE') NOT NULL,
      `balance` decimal(15,2) DEFAULT 0,
      `parent_id` int(11) DEFAULT NULL,
      `status` varchar(20) DEFAULT 'ACTIVE',
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`),
      UNIQUE KEY `code` (`code`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);

    $defaultAccounts = [
        ['1000', 'Cash', 'ASSET', 0, NULL],
        ['1050', 'Bank', 'ASSET', 0, NULL],
        ['1200', 'Inventory', 'ASSET', 0, NULL],
        ['3000', "Owner's Capital", 'CAPITAL', 0, NULL],
        ['4000', 'Sales Revenue', 'INCOME', 0, NULL],
        ['5000', 'Cost of Goods Sold', 'EXPENSE', 0, NULL],
        ['5100', 'Salaries Expense', 'EXPENSE', 0, NULL],
        ['5200', 'Other Expense', 'EXPENSE', 0, NULL],
    ];
    
    foreach ($defaultAccounts as $acc) {
        $code = $acc[0];
        $stmt = $pdo->prepare("SELECT id FROM chart_of_accounts WHERE code = ? LIMIT 1");
        $stmt->execute([$code]);
        if (!$stmt->fetch()) {
            $stmt = $pdo->prepare("INSERT INTO chart_of_accounts (code, name, type, balance, parent_id, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 'ACTIVE', NOW(), NOW())");
            $stmt->execute($acc);
        }
    }
    
    $pdo->exec("UPDATE chart_of_accounts SET status = 'ACTIVE' WHERE status IS NULL OR status = ''");

    $sql = "CREATE TABLE IF NOT EXISTS `subcategories` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `name` varchar(255) NOT NULL,
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);

    $sql = "CREATE TABLE IF NOT EXISTS `transactions` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `transaction_date` date NOT NULL,
      `description` text,
      `debit_account_id` int(11) NOT NULL,
      `credit_account_id` int(11) NOT NULL,
      `amount` decimal(15,2) NOT NULL,
      `created_by` int(11) DEFAULT NULL,
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);
    
    $sql = "CREATE TABLE IF NOT EXISTS `password_resets` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `email` varchar(255) NOT NULL,
      `code` varchar(100) NOT NULL,
      `expires_at` datetime NOT NULL,
      `created_at` datetime NOT NULL,
      PRIMARY KEY (`id`),
      UNIQUE KEY `email_code` (`email`, `code`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);
    
    $sql = "CREATE TABLE IF NOT EXISTS `smtp_settings` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `smtp_host` varchar(255) DEFAULT NULL,
      `smtp_port` int(11) DEFAULT 587,
      `smtp_username` varchar(255) DEFAULT NULL,
      `smtp_password` varchar(255) DEFAULT NULL,
      `smtp_encryption` varchar(20) DEFAULT 'tls',
      `from_email` varchar(255) DEFAULT NULL,
      `from_name` varchar(255) DEFAULT 'Ledger Book',
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);
    
    $stmt = $pdo->query("SELECT COUNT(*) FROM smtp_settings");
    if ($stmt->fetchColumn() == 0) {
        $stmt = $pdo->prepare("INSERT INTO smtp_settings (smtp_host, smtp_port, smtp_encryption, from_name, updated_at) VALUES (?, 587, 'tls', 'Ledger Book', NOW())");
        $stmt->execute(['']);
    }
    
    $sql = "CREATE TABLE IF NOT EXISTS `vouchers` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `voucher_no` varchar(50) NOT NULL,
      `voucher_type` enum('JOURNAL','CASH_RECEIPT','CASH_PAYMENT','BANK_RECEIPT','BANK_PAYMENT') NOT NULL,
      `voucher_date` date NOT NULL,
      `description` text,
      `debit_account_id` int(11) NOT NULL,
      `credit_account_id` int(11) NOT NULL,
      `amount` decimal(15,2) NOT NULL,
      `created_by` int(11) DEFAULT NULL,
      `created_at` datetime NOT NULL,
      `updated_at` datetime NOT NULL,
      PRIMARY KEY (`id`),
      UNIQUE KEY `voucher_no` (`voucher_no`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8";
    $pdo->exec($sql);
    
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'permissions'");
        if (!$stmt->fetch()) {
            $pdo->exec("ALTER TABLE users ADD COLUMN permissions TEXT DEFAULT NULL AFTER cash_in_hand");
        }
    } catch(PDOException $e) {}
} catch(PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

/**
 * App URL path — auto-detects folder under public_html (e.g. '' for root, '/ledgerbook' for subfolder).
 * On live host: uncomment and set if auto-detect is wrong:
 * define('APP_BASE_PATH', '/your-folder-name');
 */
if (!defined('BASE_PATH')) {
    if (defined('APP_BASE_PATH')) {
        $manual = trim((string) APP_BASE_PATH, '/');
        define('BASE_PATH', $manual === '' ? '' : '/' . $manual);
    } else {
        $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
        $appRoot = realpath(__DIR__);
        if ($docRoot && $appRoot) {
            $docRoot = str_replace('\\', '/', $docRoot);
            $appRoot = str_replace('\\', '/', $appRoot);
            if (strpos($appRoot, $docRoot) === 0) {
                $sub = substr($appRoot, strlen($docRoot));
                $sub = rtrim(str_replace('\\', '/', $sub), '/');
                define('BASE_PATH', $sub === '' ? '' : $sub);
            } else {
                define('BASE_PATH', '');
            }
        } else {
            define('BASE_PATH', '');
        }
    }
}

function base_url($path = '') {
    $path = ltrim(str_replace('\\', '/', (string) $path), '/');
    if (BASE_PATH === '') {
        return $path === '' ? '/' : '/' . $path;
    }
    return $path === '' ? BASE_PATH . '/' : BASE_PATH . '/' . $path;
}
?>