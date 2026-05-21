-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: May 17, 2026 at 09:18 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `ledgerbook`
--

-- --------------------------------------------------------

--
-- Table structure for table `app_settings`
--

CREATE TABLE `app_settings` (
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `app_settings`
--

INSERT INTO `app_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES
('default_sale_notes', 'lcd check at delivery', '2026-05-17 18:30:26');

-- --------------------------------------------------------

--
-- Table structure for table `areas`
--

CREATE TABLE `areas` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `city_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `categories`
--

CREATE TABLE `categories` (
  `id` int(11) NOT NULL,
  `code` varchar(100) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `categories`
--

INSERT INTO `categories` (`id`, `code`, `title`, `created_at`, `updated_at`) VALUES
(1, '1', 'iphone', '2026-05-17 17:16:03', '2026-05-17 17:16:03');

-- --------------------------------------------------------

--
-- Table structure for table `chart_of_accounts`
--

CREATE TABLE `chart_of_accounts` (
  `id` int(11) NOT NULL,
  `code` varchar(100) NOT NULL,
  `name` varchar(255) NOT NULL,
  `type` enum('ASSET','LIABILITY','CAPITAL','INCOME','EXPENSE') NOT NULL,
  `balance` decimal(15,2) DEFAULT 0.00,
  `parent_id` int(11) DEFAULT NULL,
  `status` varchar(20) DEFAULT 'ACTIVE',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `chart_of_accounts`
--

INSERT INTO `chart_of_accounts` (`id`, `code`, `name`, `type`, `balance`, `parent_id`, `status`, `created_at`, `updated_at`) VALUES
(1, '1000', 'Cash', 'ASSET', 0.00, NULL, 'ACTIVE', '2026-05-17 17:03:51', '2026-05-17 17:49:50'),
(2, '1050', 'Bank', 'ASSET', 0.00, NULL, 'ACTIVE', '2026-05-17 17:03:51', '2026-05-17 17:03:51'),
(3, '1200', 'Inventory', 'ASSET', 38000.00, NULL, 'ACTIVE', '2026-05-17 17:03:51', '2026-05-17 18:09:39'),
(4, '3000', 'Owner\'s Capital', 'CAPITAL', 0.00, NULL, 'ACTIVE', '2026-05-17 17:03:51', '2026-05-17 17:03:51'),
(5, '4000', 'Sales Revenue', 'INCOME', 2800.00, NULL, 'ACTIVE', '2026-05-17 17:03:51', '2026-05-17 18:09:39'),
(6, '5000', 'Cost of Goods Sold', 'EXPENSE', 2000.00, NULL, 'ACTIVE', '2026-05-17 17:03:51', '2026-05-17 18:09:39'),
(7, '5100', 'Salaries Expense', 'EXPENSE', 0.00, NULL, 'ACTIVE', '2026-05-17 17:03:51', '2026-05-17 17:03:51'),
(8, '5200', 'Other Expense', 'EXPENSE', 0.00, NULL, 'ACTIVE', '2026-05-17 17:03:51', '2026-05-17 17:03:51'),
(9, '20001', 'butt', 'LIABILITY', 40000.00, 1, 'ACTIVE', '2026-05-17 17:15:45', '2026-05-17 18:08:19'),
(10, '10001', 'Mrs Abdullah Amir', 'ASSET', 2800.00, 2, 'ACTIVE', '2026-05-17 17:37:15', '2026-05-17 18:09:39');

-- --------------------------------------------------------

--
-- Table structure for table `cities`
--

CREATE TABLE `cities` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `cities`
--

INSERT INTO `cities` (`id`, `name`, `created_at`, `updated_at`) VALUES
(1, 'khi', '2026-05-17 17:37:11', '2026-05-17 17:37:11');

-- --------------------------------------------------------

--
-- Table structure for table `company_details`
--

CREATE TABLE `company_details` (
  `id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `slogan` varchar(255) DEFAULT NULL,
  `ntn` varchar(100) DEFAULT NULL,
  `tax` varchar(100) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `contact` varchar(100) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `logo` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `customers`
--

CREATE TABLE `customers` (
  `id` int(11) NOT NULL,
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
  `address` text DEFAULT NULL,
  `registration_date` date NOT NULL,
  `status` varchar(20) DEFAULT 'ACTIVE',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `customers`
--

INSERT INTO `customers` (`id`, `code`, `title`, `first_name`, `last_name`, `account_title`, `manual_code`, `ntn`, `cnic`, `email`, `contact_no`, `city_id`, `area_id`, `address`, `registration_date`, `status`, `created_at`, `updated_at`) VALUES
(1, NULL, 'Mrs', 'Abdullah', 'Amir', NULL, NULL, NULL, '12345-7654321-1', 'abdul.sulanza@gmail.com', '03451203192', 1, 0, '115b, pechs block 2 karchi', '2026-05-17', 'ACTIVE', '2026-05-17 17:37:15', '2026-05-17 17:37:15');

-- --------------------------------------------------------

--
-- Table structure for table `employees`
--

CREATE TABLE `employees` (
  `id` int(11) NOT NULL,
  `code` varchar(100) DEFAULT NULL,
  `title` varchar(50) DEFAULT NULL,
  `first_name` varchar(255) DEFAULT NULL,
  `last_name` varchar(255) DEFAULT NULL,
  `account_title` varchar(255) DEFAULT NULL,
  `designation` varchar(255) DEFAULT NULL,
  `salary_type` varchar(20) DEFAULT 'MONTHLY',
  `salary_amount` decimal(12,2) DEFAULT 0.00,
  `cnic` varchar(100) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `contact_no` varchar(100) DEFAULT NULL,
  `telephone` varchar(100) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `city` varchar(255) DEFAULT NULL,
  `bank_title` varchar(255) DEFAULT NULL,
  `bank_account` varchar(100) DEFAULT NULL,
  `registration_date` date NOT NULL,
  `status` varchar(20) DEFAULT 'ACTIVE',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `items`
--

CREATE TABLE `items` (
  `id` int(11) NOT NULL,
  `category_id` int(11) DEFAULT NULL,
  `barcode` varchar(255) DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `details` text DEFAULT NULL,
  `purchase_rate` decimal(15,2) DEFAULT 0.00,
  `sale_rate` decimal(15,2) DEFAULT 0.00,
  `stock` decimal(15,2) DEFAULT 0.00,
  `status` varchar(20) DEFAULT 'ACTIVE',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `items`
--

INSERT INTO `items` (`id`, `category_id`, `barcode`, `name`, `details`, `purchase_rate`, `sale_rate`, `stock`, `status`, `created_at`, `updated_at`) VALUES
(1, 1, 'ITM-000001', 'iphone battery', '', 1200.00, 0.00, 29.00, 'ACTIVE', '2026-05-17 17:16:16', '2026-05-17 17:50:23'),
(2, 1, 'ITM-000002', 'panal', '', 800.00, 0.00, 4.00, 'ACTIVE', '2026-05-17 18:07:59', '2026-05-17 18:09:39');

-- --------------------------------------------------------

--
-- Table structure for table `manual_expenses`
--

CREATE TABLE `manual_expenses` (
  `id` int(11) NOT NULL,
  `expense_date` date NOT NULL,
  `category` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `amount` decimal(15,2) NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `other_expenses`
--

CREATE TABLE `other_expenses` (
  `id` int(11) NOT NULL,
  `expense_date` date NOT NULL,
  `expense_type` varchar(255) NOT NULL,
  `payment_account_id` int(11) DEFAULT NULL,
  `expense_account_id` int(11) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `amount` decimal(15,2) NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `password_resets`
--

CREATE TABLE `password_resets` (
  `id` int(11) NOT NULL,
  `email` varchar(255) NOT NULL,
  `code` varchar(100) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `purchases`
--

CREATE TABLE `purchases` (
  `id` int(11) NOT NULL,
  `bill_no` varchar(100) NOT NULL,
  `purchase_date` date NOT NULL,
  `supplier_id` int(11) DEFAULT NULL,
  `total_amount` decimal(15,2) DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `purchases`
--

INSERT INTO `purchases` (`id`, `bill_no`, `purchase_date`, `supplier_id`, `total_amount`, `notes`, `created_at`, `updated_at`) VALUES
(1, 'PUR-000001', '2026-05-17', 1, 60000.00, NULL, '2026-05-17 17:16:37', '2026-05-17 17:16:37'),
(2, 'PUR-000002', '2026-05-17', 1, 4000.00, NULL, '2026-05-17 18:08:19', '2026-05-17 18:08:19');

-- --------------------------------------------------------

--
-- Table structure for table `purchase_items`
--

CREATE TABLE `purchase_items` (
  `id` int(11) NOT NULL,
  `purchase_id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `purchase_rate` decimal(15,2) NOT NULL,
  `sale_rate` decimal(15,2) NOT NULL,
  `quantity` decimal(15,2) NOT NULL,
  `total` decimal(15,2) NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `purchase_items`
--

INSERT INTO `purchase_items` (`id`, `purchase_id`, `item_id`, `purchase_rate`, `sale_rate`, `quantity`, `total`, `created_at`, `updated_at`) VALUES
(16, 1, 1, 1200.00, 0.00, 50.00, 60000.00, '2026-05-17 17:16:37', '2026-05-17 17:16:37'),
(17, 2, 2, 800.00, 0.00, 5.00, 4000.00, '2026-05-17 18:08:19', '2026-05-17 18:08:19');

-- --------------------------------------------------------

--
-- Table structure for table `purchase_returns`
--

CREATE TABLE `purchase_returns` (
  `id` int(11) NOT NULL,
  `return_no` varchar(100) NOT NULL,
  `return_date` date NOT NULL,
  `supplier_id` int(11) DEFAULT NULL,
  `total_amount` decimal(15,2) DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `purchase_returns`
--

INSERT INTO `purchase_returns` (`id`, `return_no`, `return_date`, `supplier_id`, `total_amount`, `notes`, `created_at`, `updated_at`) VALUES
(1, 'PRT-000001', '2026-05-17', 1, 24000.00, NULL, '2026-05-17 17:17:46', '2026-05-17 17:17:46');

-- --------------------------------------------------------

--
-- Table structure for table `purchase_return_items`
--

CREATE TABLE `purchase_return_items` (
  `id` int(11) NOT NULL,
  `purchase_return_id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `purchase_rate` decimal(15,2) NOT NULL,
  `sale_rate` decimal(15,2) NOT NULL,
  `quantity` decimal(15,2) NOT NULL,
  `total` decimal(15,2) NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `purchase_return_items`
--

INSERT INTO `purchase_return_items` (`id`, `purchase_return_id`, `item_id`, `purchase_rate`, `sale_rate`, `quantity`, `total`, `created_at`, `updated_at`) VALUES
(1, 1, 1, 1200.00, 0.00, 20.00, 24000.00, '2026-05-17 17:17:46', '2026-05-17 17:17:46');

-- --------------------------------------------------------

--
-- Table structure for table `salary_payments`
--

CREATE TABLE `salary_payments` (
  `id` int(11) NOT NULL,
  `payment_date` date NOT NULL,
  `employee_id` int(11) NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `payment_account_id` int(11) DEFAULT NULL,
  `expense_account_id` int(11) DEFAULT NULL,
  `payment_account` varchar(100) DEFAULT 'CASH',
  `description` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `sales`
--

CREATE TABLE `sales` (
  `id` int(11) NOT NULL,
  `bill_no` varchar(100) NOT NULL,
  `sale_date` date NOT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `sale_type` enum('CASH','CREDIT') NOT NULL DEFAULT 'CASH',
  `total_amount` decimal(15,2) DEFAULT 0.00,
  `discount_type` varchar(20) DEFAULT NULL,
  `discount_value` decimal(15,2) DEFAULT 0.00,
  `discount_amount` decimal(15,2) DEFAULT 0.00,
  `net_amount` decimal(15,2) DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `sales`
--

INSERT INTO `sales` (`id`, `bill_no`, `sale_date`, `customer_id`, `sale_type`, `total_amount`, `discount_type`, `discount_value`, `discount_amount`, `net_amount`, `notes`, `created_at`, `updated_at`) VALUES
(1, 'SAL-000001', '2026-05-17', 1, 'CREDIT', 1500.00, NULL, 0.00, 0.00, 1500.00, '', '2026-05-17 17:37:56', '2026-05-17 17:37:56'),
(2, 'SAL-000002', '2026-05-17', 1, 'CREDIT', 1550.00, NULL, 0.00, 0.00, 1550.00, '', '2026-05-17 17:40:01', '2026-05-17 17:40:01'),
(3, 'SAL-000003', '2026-05-17', 1, 'CREDIT', 1300.00, NULL, 0.00, 0.00, 1300.00, '', '2026-05-17 18:09:39', '2026-05-17 18:09:39');

-- --------------------------------------------------------

--
-- Table structure for table `sale_items`
--

CREATE TABLE `sale_items` (
  `id` int(11) NOT NULL,
  `sale_id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `purchase_rate` decimal(15,2) NOT NULL DEFAULT 0.00,
  `sale_rate` decimal(15,2) NOT NULL,
  `quantity` decimal(15,2) NOT NULL,
  `imei` varchar(100) DEFAULT NULL,
  `total` decimal(15,2) NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `sale_items`
--

INSERT INTO `sale_items` (`id`, `sale_id`, `item_id`, `purchase_rate`, `sale_rate`, `quantity`, `imei`, `total`, `created_at`, `updated_at`) VALUES
(1, 1, 1, 1200.00, 1500.00, 1.00, '2244557788954', 1500.00, '2026-05-17 17:37:56', '2026-05-17 17:37:56'),
(2, 2, 1, 1200.00, 1550.00, 1.00, '441122557788', 1550.00, '2026-05-17 17:40:01', '2026-05-17 17:40:01'),
(3, 3, 2, 800.00, 1300.00, 1.00, '2244557788954', 1300.00, '2026-05-17 18:09:39', '2026-05-17 18:09:39');

-- --------------------------------------------------------

--
-- Table structure for table `sale_returns`
--

CREATE TABLE `sale_returns` (
  `id` int(11) NOT NULL,
  `return_no` varchar(100) NOT NULL,
  `return_date` date NOT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `sale_type` enum('CASH','CREDIT') NOT NULL DEFAULT 'CASH',
  `total_amount` decimal(15,2) DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `sale_returns`
--

INSERT INTO `sale_returns` (`id`, `return_no`, `return_date`, `customer_id`, `sale_type`, `total_amount`, `notes`, `created_at`, `updated_at`) VALUES
(2, 'SRT-000001', '2026-05-17', 1, 'CREDIT', 1550.00, '', '2026-05-17 17:50:23', '2026-05-17 17:50:23');

-- --------------------------------------------------------

--
-- Table structure for table `sale_return_items`
--

CREATE TABLE `sale_return_items` (
  `id` int(11) NOT NULL,
  `sale_return_id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `purchase_rate` decimal(15,2) NOT NULL,
  `sale_rate` decimal(15,2) NOT NULL,
  `quantity` decimal(15,2) NOT NULL,
  `imei` varchar(100) DEFAULT NULL,
  `total` decimal(15,2) NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `sale_return_items`
--

INSERT INTO `sale_return_items` (`id`, `sale_return_id`, `item_id`, `purchase_rate`, `sale_rate`, `quantity`, `imei`, `total`, `created_at`, `updated_at`) VALUES
(5, 2, 1, 1200.00, 1550.00, 1.00, '441122557788', 1550.00, '2026-05-17 17:50:23', '2026-05-17 17:50:23');

-- --------------------------------------------------------

--
-- Table structure for table `smtp_settings`
--

CREATE TABLE `smtp_settings` (
  `id` int(11) NOT NULL,
  `smtp_host` varchar(255) DEFAULT NULL,
  `smtp_port` int(11) DEFAULT 587,
  `smtp_username` varchar(255) DEFAULT NULL,
  `smtp_password` varchar(255) DEFAULT NULL,
  `smtp_encryption` varchar(20) DEFAULT 'tls',
  `from_email` varchar(255) DEFAULT NULL,
  `from_name` varchar(255) DEFAULT 'Ledger Book',
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `smtp_settings`
--

INSERT INTO `smtp_settings` (`id`, `smtp_host`, `smtp_port`, `smtp_username`, `smtp_password`, `smtp_encryption`, `from_email`, `from_name`, `updated_at`) VALUES
(1, 'smtp.gmail.com', 587, 'abdul.sulanza@gmail.com', 'qaehduvmrvpfgacy', 'tls', 'abdul.sulanza@gmail.com', 'Ledger Book', '2026-05-14 14:23:09');

-- --------------------------------------------------------

--
-- Table structure for table `subcategories`
--

CREATE TABLE `subcategories` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `subcategories`
--

INSERT INTO `subcategories` (`id`, `name`, `created_at`, `updated_at`) VALUES
(1, 'Supplier', '2026-05-17 17:15:45', '2026-05-17 17:15:45'),
(2, 'Customer', '2026-05-17 17:37:15', '2026-05-17 17:37:15');

-- --------------------------------------------------------

--
-- Table structure for table `suppliers`
--

CREATE TABLE `suppliers` (
  `id` int(11) NOT NULL,
  `code` varchar(100) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `person` varchar(255) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `contact_no` varchar(100) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `cnic` varchar(100) DEFAULT NULL,
  `bank_name` varchar(255) DEFAULT NULL,
  `bank_title` varchar(255) DEFAULT NULL,
  `bank_account` varchar(100) DEFAULT NULL,
  `status` varchar(20) DEFAULT 'ACTIVE',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `suppliers`
--

INSERT INTO `suppliers` (`id`, `code`, `title`, `person`, `email`, `contact_no`, `city`, `address`, `cnic`, `bank_name`, `bank_title`, `bank_account`, `status`, `created_at`, `updated_at`) VALUES
(1, '', 'butt', 'butt', 'abdul.sulanza@gmail.com', '03172743983', 'karchi', '115b, pechs block 2 karchi', '12345-7654321-1', '', '', '', 'ACTIVE', '2026-05-17 17:15:45', '2026-05-17 17:15:45');

-- --------------------------------------------------------

--
-- Table structure for table `transactions`
--

CREATE TABLE `transactions` (
  `id` int(11) NOT NULL,
  `transaction_date` date NOT NULL,
  `description` text DEFAULT NULL,
  `debit_account_id` int(11) NOT NULL,
  `credit_account_id` int(11) NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `transactions`
--

INSERT INTO `transactions` (`id`, `transaction_date`, `description`, `debit_account_id`, `credit_account_id`, `amount`, `created_by`, `created_at`, `updated_at`) VALUES
(1, '2026-05-17', 'Purchase - Bill No: PUR-000001', 3, 9, 60000.00, 1, '2026-05-17 17:16:37', '2026-05-17 17:16:37'),
(2, '2026-05-17', 'Purchase Return - Return No: PRT-000001', 9, 3, 24000.00, NULL, '2026-05-17 17:17:46', '2026-05-17 17:17:46'),
(3, '2026-05-17', 'Sale - Bill No: SAL-000001 (CREDIT)', 10, 5, 1500.00, 1, '2026-05-17 17:37:56', '2026-05-17 17:37:56'),
(4, '2026-05-17', 'Cost of Goods Sold - Bill No: SAL-000001 (CREDIT)', 6, 3, 1200.00, 1, '2026-05-17 17:37:56', '2026-05-17 17:37:56'),
(5, '2026-05-17', 'Sale - Bill No: SAL-000002 (CREDIT)', 10, 5, 1550.00, 1, '2026-05-17 17:40:01', '2026-05-17 17:40:01'),
(6, '2026-05-17', 'Cost of Goods Sold - Bill No: SAL-000002 (CREDIT)', 6, 3, 1200.00, 1, '2026-05-17 17:40:01', '2026-05-17 17:40:01'),
(9, '2026-05-17', 'Sale Return - Return No: SRT-000001 (CREDIT)', 10, 5, 1550.00, 1, '2026-05-17 17:50:23', '2026-05-17 17:50:23'),
(10, '2026-05-17', 'Cost of Goods Sold (Return) - Return No: SRT-000001', 3, 6, 1200.00, 1, '2026-05-17 17:50:23', '2026-05-17 17:50:23'),
(11, '2026-05-17', 'Purchase - Bill No: PUR-000002', 3, 9, 4000.00, 1, '2026-05-17 18:08:19', '2026-05-17 18:08:19'),
(12, '2026-05-17', 'Sale - Bill No: SAL-000003 (CREDIT)', 10, 5, 1300.00, 1, '2026-05-17 18:09:39', '2026-05-17 18:09:39'),
(13, '2026-05-17', 'Cost of Goods Sold - Bill No: SAL-000003 (CREDIT)', 6, 3, 800.00, 1, '2026-05-17 18:09:39', '2026-05-17 18:09:39');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `first_name` varchar(255) DEFAULT NULL,
  `last_name` varchar(255) DEFAULT NULL,
  `designation` varchar(255) DEFAULT NULL,
  `contact_no` varchar(100) DEFAULT NULL,
  `email` varchar(255) NOT NULL,
  `email_app_password` varchar(255) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `cash_in_hand` tinyint(1) DEFAULT 0,
  `permissions` text DEFAULT NULL,
  `role` varchar(50) DEFAULT 'user',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `password`, `first_name`, `last_name`, `designation`, `contact_no`, `email`, `email_app_password`, `address`, `cash_in_hand`, `permissions`, `role`, `created_at`, `updated_at`) VALUES
(1, 'Admin', '$2y$10$IGCb/7z4gcklxHRmXJnt0.tnl930F3679YnrDl5UT9MNWsWVYunrK', 'Abdullah', 'Butt', 'Administrator', '03451203192', 'admin@gmail.com', '', '', 1, NULL, 'admin', '2026-05-12 22:35:34', '2026-05-14 22:06:00'),
(2, 'Abdullah', '$2y$10$BHTa0Gnd5LyXIK9TSTWzyuBwhWIylWYzeOLw2xPSHUhr5GMR0lsF.', 'Abdullah', 'Amir', 'developer', '03451203192', 'abdul.sulanza@gmail.com', 'abdul.sulanza@gmail.com', '115b, pechs block 2 karchi', 0, NULL, 'user', '2026-05-12 22:35:34', '2026-05-14 15:49:38'),
(7, 'user1', '$2y$10$qnG6x.mkd0FpCQI/dkil1eYirScRiKig7.m/gojcI0gD1XEkVeifK', 'user1', 'Amir', 'user', '03172743983', 'user@gmail.com', 'user123', '115b, pechs block 2 karchi', 0, '[\"dashboard\",\"settings\",\"purchases\",\"purchase_returns\",\"sales\",\"sale_returns\",\"customers\",\"suppliers\",\"items\",\"categories\"]', 'user', '2026-05-14 22:00:58', '2026-05-14 22:00:58');

-- --------------------------------------------------------

--
-- Table structure for table `vouchers`
--

CREATE TABLE `vouchers` (
  `id` int(11) NOT NULL,
  `voucher_no` varchar(50) NOT NULL,
  `voucher_type` enum('JOURNAL','CASH_RECEIPT','CASH_PAYMENT','BANK_RECEIPT','BANK_PAYMENT') NOT NULL,
  `voucher_date` date NOT NULL,
  `description` text DEFAULT NULL,
  `debit_account_id` int(11) NOT NULL,
  `credit_account_id` int(11) NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `app_settings`
--
ALTER TABLE `app_settings`
  ADD PRIMARY KEY (`setting_key`);

--
-- Indexes for table `areas`
--
ALTER TABLE `areas`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name_city` (`name`,`city_id`);

--
-- Indexes for table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `chart_of_accounts`
--
ALTER TABLE `chart_of_accounts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indexes for table `cities`
--
ALTER TABLE `cities`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `company_details`
--
ALTER TABLE `company_details`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `customers`
--
ALTER TABLE `customers`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `employees`
--
ALTER TABLE `employees`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `items`
--
ALTER TABLE `items`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `manual_expenses`
--
ALTER TABLE `manual_expenses`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `other_expenses`
--
ALTER TABLE `other_expenses`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email_code` (`email`,`code`);

--
-- Indexes for table `purchases`
--
ALTER TABLE `purchases`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `bill_no` (`bill_no`);

--
-- Indexes for table `purchase_items`
--
ALTER TABLE `purchase_items`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `purchase_returns`
--
ALTER TABLE `purchase_returns`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `return_no` (`return_no`);

--
-- Indexes for table `purchase_return_items`
--
ALTER TABLE `purchase_return_items`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `salary_payments`
--
ALTER TABLE `salary_payments`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `sales`
--
ALTER TABLE `sales`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `bill_no` (`bill_no`);

--
-- Indexes for table `sale_items`
--
ALTER TABLE `sale_items`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `sale_returns`
--
ALTER TABLE `sale_returns`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `return_no` (`return_no`);

--
-- Indexes for table `sale_return_items`
--
ALTER TABLE `sale_return_items`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `smtp_settings`
--
ALTER TABLE `smtp_settings`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `subcategories`
--
ALTER TABLE `subcategories`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `suppliers`
--
ALTER TABLE `suppliers`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `transactions`
--
ALTER TABLE `transactions`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `vouchers`
--
ALTER TABLE `vouchers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `voucher_no` (`voucher_no`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `areas`
--
ALTER TABLE `areas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `chart_of_accounts`
--
ALTER TABLE `chart_of_accounts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `cities`
--
ALTER TABLE `cities`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `company_details`
--
ALTER TABLE `company_details`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `customers`
--
ALTER TABLE `customers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `employees`
--
ALTER TABLE `employees`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `items`
--
ALTER TABLE `items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `manual_expenses`
--
ALTER TABLE `manual_expenses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `other_expenses`
--
ALTER TABLE `other_expenses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `password_resets`
--
ALTER TABLE `password_resets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `purchases`
--
ALTER TABLE `purchases`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `purchase_items`
--
ALTER TABLE `purchase_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `purchase_returns`
--
ALTER TABLE `purchase_returns`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `purchase_return_items`
--
ALTER TABLE `purchase_return_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `salary_payments`
--
ALTER TABLE `salary_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `sales`
--
ALTER TABLE `sales`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `sale_items`
--
ALTER TABLE `sale_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `sale_returns`
--
ALTER TABLE `sale_returns`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `sale_return_items`
--
ALTER TABLE `sale_return_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `smtp_settings`
--
ALTER TABLE `smtp_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `subcategories`
--
ALTER TABLE `subcategories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `suppliers`
--
ALTER TABLE `suppliers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `transactions`
--
ALTER TABLE `transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `vouchers`
--
ALTER TABLE `vouchers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
