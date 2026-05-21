<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$success = '';
$error = '';
$view = isset($_GET['view']) ? $_GET['view'] : 'list';
$isDetail = $view == 'detail';
$isReceipt = $view == 'receipt';

require_once __DIR__ . '/../includes/sale-receipt.php';
require_once __DIR__ . '/../includes/app-settings.php';
ledgerbook_ensure_sale_imei_columns($pdo);

$defaultSaleNotes = ledgerbook_get_app_setting($pdo, LEDGERBOOK_DEFAULT_SALE_NOTES_KEY, '');

$receiptDoc = null;
$receiptCompany = [];
if ($isReceipt && isset($_GET['id'])) {
    $receiptDoc = ledgerbook_load_sale_receipt($pdo, $_GET['id'], 'sale');
    if (!$receiptDoc) {
        $error = 'Sale receipt not found.';
        $view = 'list';
        $isReceipt = false;
    } else {
        $receiptCompany = ledgerbook_get_company_for_sale($pdo);
    }
}
$detailSale = null;
$detailSaleItems = [];
$detailItemCount = 1;

if ($isDetail && isset($_GET['id'])) {
    $saleId = $_GET['id'];
    try {
        $stmt = $pdo->prepare("SELECT s.*, c.first_name, c.last_name FROM sales s LEFT JOIN customers c ON s.customer_id = c.id WHERE s.id = ?");
        $stmt->execute([$saleId]);
        $detailSale = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($detailSale) {
            $stmt = $pdo->prepare("SELECT si.*, i.name as item_name FROM sale_items si LEFT JOIN items i ON si.item_id = i.id WHERE si.sale_id = ?");
            $stmt->execute([$saleId]);
            $detailSaleItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $detailItemCount = count($detailSaleItems);
        }
    } catch(PDOException $e) {
        $error = 'Error: ' . $e->getMessage();
    }
}

$customers = [];
try {
    $stmt = $pdo->query("SELECT c.*, COALESCE(coa.balance, 0) AS remaining_balance FROM customers c LEFT JOIN chart_of_accounts coa ON coa.code = CONCAT('1', LPAD(c.id, 4, '0')) AND coa.type = 'ASSET' WHERE c.status = 'ACTIVE' ORDER BY c.id ASC");
    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
}

$items = [];
try {
    $stmt = $pdo->query("SELECT * FROM items WHERE status = 'ACTIVE' ORDER BY id ASC");
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
}

try {
    $stmt = $pdo->query("SELECT MAX(id) as max_id FROM sales");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $nextBillNo = $result['max_id'] ? $result['max_id'] + 1 : 1;
    $billNo = 'SAL-' . str_pad($nextBillNo, 6, '0', STR_PAD_LEFT);
} catch(PDOException $e) {
    $billNo = 'SAL-000001';
}

$today = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_default_sale_notes'])) {
    $noteText = isset($_POST['notes']) ? trim($_POST['notes']) : '';
    ledgerbook_set_app_setting($pdo, LEDGERBOOK_DEFAULT_SALE_NOTES_KEY, $noteText);
    $defaultSaleNotes = $noteText;
    $_SESSION['success_message'] = $noteText === ''
        ? 'Default sale note cleared.'
        : 'Default note saved. It will appear on every new sale until you change it.';
    header('Location: ' . base_url('settings/sales.php?view=new'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['clear_default_sale_notes'])) {
    ledgerbook_delete_app_setting($pdo, LEDGERBOOK_DEFAULT_SALE_NOTES_KEY);
    $defaultSaleNotes = '';
    $_SESSION['success_message'] = 'Default sale note cleared.';
    header('Location: ' . base_url('settings/sales.php?view=new'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['save_default_sale_notes']) && !isset($_POST['clear_default_sale_notes']) && !isset($_POST['delete_sale'])) {
    $bill_no = trim($_POST['bill_no']);
    $sale_date = trim($_POST['sale_date']);
    $sale_type = strtoupper(trim($_POST['sale_type'] ?? 'CREDIT'));
    $customer_id = !empty($_POST['customer_id']) ? $_POST['customer_id'] : NULL;
    $discount_type = !empty($_POST['discount_type']) ? $_POST['discount_type'] : NULL;
    $discount_value = !empty($_POST['discount_value']) ? $_POST['discount_value'] : 0;
    $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';
    
    $item_ids = $_POST['item_id'] ?? [];
    $sale_rates = $_POST['sale_rate'] ?? [];
    $quantities = $_POST['quantity'] ?? [];
    $imeis = $_POST['imei'] ?? [];
    
    $total_amount = 0;
    $total_cost = 0;
    $valid_items = [];
    
    for ($i = 0; $i < count($item_ids); $i++) {
        if (!empty($item_ids[$i]) && !empty($quantities[$i]) && $quantities[$i] > 0) {
            $rate = isset($sale_rates[$i]) ? (float)$sale_rates[$i] : 0;
            if ($rate <= 0) {
                $error = 'Please enter sale rate for every item.';
                break;
            }
            $item_total = $rate * $quantities[$i];
            $total_amount += $item_total;
            
            $stmt = $pdo->prepare("SELECT purchase_rate FROM items WHERE id = ?");
            $stmt->execute([$item_ids[$i]]);
            $item = $stmt->fetch(PDO::FETCH_ASSOC);
            $purchase_rate = $item['purchase_rate'] ?? 0;
            $item_cost = $purchase_rate * $quantities[$i];
            $total_cost += $item_cost;
            
            $valid_items[] = [
                'item_id' => $item_ids[$i],
                'sale_rate' => $rate,
                'purchase_rate' => $purchase_rate,
                'quantity' => $quantities[$i],
                'imei' => isset($imeis[$i]) ? trim($imeis[$i]) : '',
                'total' => $item_total,
                'cost' => $item_cost
            ];
        }
    }
    
    if (!empty($error)) {
    } elseif (empty($valid_items)) {
        $error = 'Please add at least one item with quantity';
    } else {
        try {
            $pdo->beginTransaction();
            
            $discount_amount = 0;
            if ($discount_type && $discount_value > 0) {
                if ($discount_type == 'PERCENT') {
                    $discount_amount = ($total_amount * $discount_value) / 100;
                } else {
                    $discount_amount = $discount_value;
                }
            }
            $net_amount = $total_amount - $discount_amount;
            
            $stmt = $pdo->prepare("INSERT INTO sales (bill_no, sale_date, customer_id, sale_type, total_amount, discount_type, discount_value, discount_amount, net_amount, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
            $stmt->execute([$bill_no, $sale_date, $customer_id, $sale_type, $total_amount, $discount_type, $discount_value, $discount_amount, $net_amount, $notes]);
            $sale_id = $pdo->lastInsertId();
            
            $hasImeiCol = ledgerbook_sale_items_have_imei($pdo);
            foreach ($valid_items as $item) {
                if ($hasImeiCol) {
                    $stmt = $pdo->prepare("INSERT INTO sale_items (sale_id, item_id, purchase_rate, sale_rate, quantity, imei, total, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
                    $stmt->execute([$sale_id, $item['item_id'], $item['purchase_rate'], $item['sale_rate'], $item['quantity'], $item['imei'] !== '' ? $item['imei'] : null, $item['total']]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO sale_items (sale_id, item_id, purchase_rate, sale_rate, quantity, total, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
                    $stmt->execute([$sale_id, $item['item_id'], $item['purchase_rate'], $item['sale_rate'], $item['quantity'], $item['total']]);
                }
                
                $stmt = $pdo->prepare("UPDATE items SET stock = stock - ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$item['quantity'], $item['item_id']]);
            }
            
            if ($net_amount > 0) {
                $cashAccountId = null;
                $stmt = $pdo->prepare("SELECT id, name, balance FROM chart_of_accounts WHERE code = ? LIMIT 1");
                $stmt->execute(['1000']);
                $cashAccount = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($cashAccount) {
                    $cashAccountId = $cashAccount['id'];
                } else {
                    $stmt = $pdo->prepare("INSERT INTO chart_of_accounts (code, name, type, balance, parent_id, status, created_at, updated_at) VALUES (?, ?, 'ASSET', 0, NULL, 'ACTIVE', NOW(), NOW())");
                    $stmt->execute(['1000', 'Cash']);
                    $cashAccountId = $pdo->lastInsertId();
                }
                
                $salesAccountId = null;
                $stmt = $pdo->prepare("SELECT id, name, balance FROM chart_of_accounts WHERE code = ? LIMIT 1");
                $stmt->execute(['4000']);
                $salesAccount = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($salesAccount) {
                    $salesAccountId = $salesAccount['id'];
                }
                
                $inventoryAccountId = null;
                $stmt = $pdo->prepare("SELECT id, name, balance FROM chart_of_accounts WHERE code = ? LIMIT 1");
                $stmt->execute(['1200']);
                $inventoryAccount = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($inventoryAccount) {
                    $inventoryAccountId = $inventoryAccount['id'];
                }
                
                $cogsAccountId = null;
                $stmt = $pdo->prepare("SELECT id, name, balance FROM chart_of_accounts WHERE code = ? LIMIT 1");
                $stmt->execute(['5000']);
                $cogsAccount = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($cogsAccount) {
                    $cogsAccountId = $cogsAccount['id'];
                } else {
                    $stmt = $pdo->prepare("INSERT INTO chart_of_accounts (code, name, type, balance, parent_id, status, created_at, updated_at) VALUES (?, ?, 'EXPENSE', 0, NULL, 'ACTIVE', NOW(), NOW())");
                    $stmt->execute(['5000', 'Cost of Goods Sold']);
                    $cogsAccountId = $pdo->lastInsertId();
                }
                
                $customerAccountId = null;
                if ($customer_id) {
                    $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ? LIMIT 1");
                    $stmt->execute([$customer_id]);
                    $customer = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($customer) {
                        $stmt = $pdo->prepare("SELECT id, code, name, balance FROM chart_of_accounts WHERE code = ? LIMIT 1");
                        $customerCode = '1' . str_pad($customer['id'], 4, '0', STR_PAD_LEFT);
                        $stmt->execute([$customerCode]);
                        $customerAccount = $stmt->fetch(PDO::FETCH_ASSOC);
                        
                        if (!$customerAccount) {
                            $customerSubcatId = null;
                            $stmt = $pdo->prepare("SELECT id FROM subcategories WHERE name = ? LIMIT 1");
                            $stmt->execute(['Customer']);
                            $customerSubcat = $stmt->fetch(PDO::FETCH_ASSOC);
                            if ($customerSubcat) {
                                $customerSubcatId = $customerSubcat['id'];
                            }
                            
                            $stmt = $pdo->prepare("INSERT INTO chart_of_accounts (code, name, type, balance, parent_id, status, created_at, updated_at) VALUES (?, ?, 'ASSET', 0, ?, 'ACTIVE', NOW(), NOW())");
                            $stmt->execute([$customerCode, $customer['first_name'] . ' ' . $customer['last_name'], $customerSubcatId]);
                            $customerAccountId = $pdo->lastInsertId();
                        } else {
                            $customerAccountId = $customerAccount['id'];
                        }
                    }
                }
                
                $debitAccountId = ($sale_type == 'CREDIT' && $customerAccountId) ? $customerAccountId : $cashAccountId;
                
                $transactionDate = $sale_date;
                
                if ($debitAccountId && $salesAccountId) {
                    $description = "Sale - Bill No: $bill_no ($sale_type)";
                    $createdBy = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : NULL;
                    
                    $stmt = $pdo->prepare("INSERT INTO transactions (transaction_date, description, debit_account_id, credit_account_id, amount, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
                    $stmt->execute([$transactionDate, $description, $debitAccountId, $salesAccountId, $net_amount, $createdBy]);
                    
                    $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$net_amount, $debitAccountId]);
                    
                    $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$net_amount, $salesAccountId]);
                }
                
                if ($total_cost > 0 && $inventoryAccountId && $cogsAccountId) {
                    $description = "Cost of Goods Sold - Bill No: $bill_no ($sale_type)";
                    $createdBy = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : NULL;
                    
                    $stmt = $pdo->prepare("INSERT INTO transactions (transaction_date, description, debit_account_id, credit_account_id, amount, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
                    $stmt->execute([$transactionDate, $description, $cogsAccountId, $inventoryAccountId, $total_cost, $createdBy]);
                    
                    $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$total_cost, $cogsAccountId]);
                    
                    $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$total_cost, $inventoryAccountId]);
                }
            }
            
            $pdo->commit();
            
            header('Location: sales.php?view=receipt&id=' . $sale_id);
            exit;
            
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = 'Error: ' . $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_sale'])) {
    $saleId = $_POST['sale_id'];
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("SELECT * FROM sale_items WHERE sale_id = ?");
        $stmt->execute([$saleId]);
        $saleItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $total_cost = 0;
        foreach ($saleItems as $item) {
            $stmt = $pdo->prepare("UPDATE items SET stock = stock + ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$item['quantity'], $item['item_id']]);
            
            $total_cost += ($item['purchase_rate'] ?? 0) * $item['quantity'];
        }
        
        $stmt = $pdo->prepare("SELECT * FROM sales WHERE id = ?");
        $stmt->execute([$saleId]);
        $sale = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($sale && $sale['net_amount'] > 0) {
            $cashAccountId = null;
            $stmt = $pdo->prepare("SELECT id, name, balance FROM chart_of_accounts WHERE code = ? LIMIT 1");
            $stmt->execute(['1000']);
            $cashAccount = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($cashAccount) {
                $cashAccountId = $cashAccount['id'];
            }
            
            $salesAccountId = null;
            $stmt = $pdo->prepare("SELECT id, name, balance FROM chart_of_accounts WHERE code = ? LIMIT 1");
            $stmt->execute(['4000']);
            $salesAccount = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($salesAccount) {
                $salesAccountId = $salesAccount['id'];
            }
            
            $inventoryAccountId = null;
            $stmt = $pdo->prepare("SELECT id, name, balance FROM chart_of_accounts WHERE code = ? LIMIT 1");
            $stmt->execute(['1200']);
            $inventoryAccount = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($inventoryAccount) {
                $inventoryAccountId = $inventoryAccount['id'];
            }
            
            $cogsAccountId = null;
            $stmt = $pdo->prepare("SELECT id, name, balance FROM chart_of_accounts WHERE code = ? LIMIT 1");
            $stmt->execute(['5000']);
            $cogsAccount = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($cogsAccount) {
                $cogsAccountId = $cogsAccount['id'];
            }
            
            $customerAccountId = null;
            if ($sale['customer_id']) {
                $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ? LIMIT 1");
                $stmt->execute([$sale['customer_id']]);
                $customer = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($customer) {
                    $stmt = $pdo->prepare("SELECT id, code, name, balance FROM chart_of_accounts WHERE code = ? LIMIT 1");
                    $customerCode = '1' . str_pad($customer['id'], 4, '0', STR_PAD_LEFT);
                    $stmt->execute([$customerCode]);
                    $customerAccount = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($customerAccount) {
                        $customerAccountId = $customerAccount['id'];
                    }
                }
            }
            
            $debitAccountId = (($sale['sale_type'] ?? 'CASH') == 'CREDIT' && $customerAccountId) ? $customerAccountId : $cashAccountId;
            
            if ($debitAccountId && $salesAccountId) {
                $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$sale['net_amount'], $debitAccountId]);
                
                $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$sale['net_amount'], $salesAccountId]);
                
                $description = "Sale - Bill No: " . $sale['bill_no'];
                $stmt = $pdo->prepare("DELETE FROM transactions WHERE description LIKE ?");
                $stmt->execute(["%$description%"]);
            }
            
            if ($total_cost > 0 && $inventoryAccountId && $cogsAccountId) {
                $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$total_cost, $cogsAccountId]);
                
                $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$total_cost, $inventoryAccountId]);
                
                $description = "Cost of Goods Sold - Bill No: " . $sale['bill_no'];
                $stmt = $pdo->prepare("DELETE FROM transactions WHERE description LIKE ?");
                $stmt->execute(["%$description%"]);
            }
        }
        
        $stmt = $pdo->prepare("DELETE FROM sale_items WHERE sale_id = ?");
        $stmt->execute([$saleId]);
        
        $stmt = $pdo->prepare("DELETE FROM sales WHERE id = ?");
        $stmt->execute([$saleId]);
        
        $pdo->commit();
        $_SESSION['success_message'] = 'Sale deleted successfully!';
        header('Location: ?view=list');
        exit;
    } catch(PDOException $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = 'Error deleting sale: ' . $e->getMessage();
        header('Location: ?view=list');
        exit;
    }
}

$sales = [];
try {
    $stmt = $pdo->prepare("SELECT s.*, c.first_name, c.last_name FROM sales s LEFT JOIN customers c ON s.customer_id = c.id ORDER BY s.id DESC");
    $stmt->execute();
    $sales = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($sales as &$sale) {
        $stmt = $pdo->prepare("SELECT si.*, i.name as item_name FROM sale_items si LEFT JOIN items i ON si.item_id = i.id WHERE si.sale_id = ?");
        $stmt->execute([$sale['id']]);
        $sale['items'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    unset($sale); // Important: Unset the reference!
} catch(PDOException $e) {
    $error = 'Error: ' . $e->getMessage();
}

$pageTitle = 'Sales';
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
        <span class="breadcrumb-current">Sales</span>
    </div>

    <div class="view-toggle">
        <a href="?view=list" class="toggle-btn <?php echo $view == 'list' ? 'active' : ''; ?>">List</a>
        <?php if (!$isDetail && !$isReceipt): ?>
            <a href="?view=new" class="toggle-btn <?php echo $view == 'new' ? 'active' : ''; ?>">New Sale</a>
        <?php endif; ?>
        <a href="<?php echo BASE_PATH; ?>/settings/imei-search.php" class="toggle-btn">🔍 IMEI Search</a>
    </div>

    <?php if ($isReceipt && $receiptDoc): ?>
        <?php ledgerbook_render_sale_receipt($receiptDoc, $receiptCompany, true, $pdo); ?>
    <?php elseif (!$isReceipt): ?>

    <?php 
    if (isset($_SESSION['success_message']) && $_SESSION['success_message']) {
        $success = $_SESSION['success_message'];
        $_SESSION['success_message'] = '';
    }
    if (isset($_SESSION['error_message']) && $_SESSION['error_message']) {
        $error = $_SESSION['error_message'];
        $_SESSION['error_message'] = '';
    }
    ?>
    <?php if ($success): ?>
        <div class="success-message"><?php echo $success; ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error-message"><?php echo $error; ?></div>
    <?php endif; ?>

    <?php if ($view == 'list'): ?>
        <div class="sales-table-container">
            <table class="sales-table">
                <thead>
                    <tr>
                        <th>SR#</th>
                        <th>BILL NO</th>
                        <th>DATE</th>
                        <th>TYPE</th>
                        <th>CUSTOMER</th>
                        <th>TOTAL</th>
                        <th>DISCOUNT</th>
                        <th>NET</th>
                        <th>ITEMS</th>
                        <th>ACTION</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($sales) > 0): ?>
                        <?php foreach ($sales as $index => $sale): ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td><?php echo htmlspecialchars($sale['bill_no'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($sale['sale_date'] ?? ''); ?></td>
                                <td>
                                    <?php if (trim($sale['sale_type'] ?? 'CASH') === 'CASH'): ?>
                                        <span style="padding: 0.25rem 0.75rem; border-radius: 10px; font-size: 0.75rem; font-weight: 600; background: #28a745; color: white;">CASH</span>
                                    <?php else: ?>
                                        <span style="padding: 0.25rem 0.75rem; border-radius: 10px; font-size: 0.75rem; font-weight: 600; background: #ffc107; color: #333;"><?php echo htmlspecialchars(trim($sale['sale_type'] ?? 'CREDIT')); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars(($sale['first_name'] ?? '') . ' ' . ($sale['last_name'] ?? '')); ?></td>
                                <td>PKR <?php echo number_format($sale['total_amount'] ?? 0, 2); ?></td>
                                <td>PKR <?php echo number_format($sale['discount_amount'] ?? 0, 2); ?></td>
                                <td>PKR <?php echo number_format($sale['net_amount'] ?? 0, 2); ?></td>
                                <td>
                                    <?php if (isset($sale['items']) && count($sale['items']) > 0): ?>
                                        <div style="font-size: 0.85rem;">
                                            <?php foreach ($sale['items'] as $item): ?>
                                                <div style="margin-bottom: 0.25rem;">
                                                    <strong><?php echo htmlspecialchars($item['item_name']); ?></strong><br>
                                                    <span style="color: #666;">Qty: <?php echo $item['quantity']; ?> | Rate: PKR <?php echo number_format($item['sale_rate'], 2); ?> | Total: PKR <?php echo number_format($item['total'], 2); ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="actions">
                                    <a href="?view=detail&id=<?php echo $sale['id']; ?>" class="action-btn" title="View">👁️</a>
                                    <a href="?view=receipt&id=<?php echo $sale['id']; ?>" class="action-btn" title="Print Receipt">🖨️</a>
                                    <form method="POST" action="" style="margin: 0; display: inline;">
                                        <input type="hidden" name="sale_id" value="<?php echo $sale['id']; ?>">
                                        <button type="submit" name="delete_sale" class="action-btn delete" title="Delete" onclick="return confirm('Are you sure you want to delete this sale?')">❌</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="10" class="empty-message">No sales found</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="sale-form-container">
            <form method="POST" action="" class="sale-form" id="saleForm">
                <div class="form-section">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Date :</label>
                            <input type="date" name="sale_date" value="<?php echo htmlspecialchars($isDetail ? ($detailSale['sale_date'] ?? '') : $today); ?>" <?php echo $isDetail ? 'readonly' : 'required'; ?> style="background: <?php echo $isDetail ? '#f8f9fa' : 'white'; ?>;">
                        </div>
                        <div class="form-group">
                            <label>Bill No :</label>
                            <input type="text" name="bill_no" value="<?php echo htmlspecialchars($isDetail ? ($detailSale['bill_no'] ?? '') : $billNo); ?>" readonly style="background: #f8f9fa;">
                        </div>
                        <div class="form-group">
                            <label>Sale Type :</label>
                            <?php if ($isDetail): ?>
                                <input type="text" value="<?php echo htmlspecialchars($detailSale['sale_type'] ?? ''); ?>" readonly style="background: #f8f9fa;">
                            <?php else: ?>
                                <select name="sale_type" id="sale_type" required>
                                    <option value="CASH">Cash</option>
                                    <option value="CREDIT" selected>Credit</option>
                                </select>
                            <?php endif; ?>
                        </div>
                        <div class="form-group" id="customer_section">
                            <label>Customer Name :</label>
                            <?php if ($isDetail): ?>
                                <input type="text" value="<?php echo htmlspecialchars(($detailSale['first_name'] ?? '') . ' ' . ($detailSale['last_name'] ?? '')); ?>" readonly style="background: #f8f9fa;">
                            <?php else: ?>
                                <div class="searchable-dropdown">
                                    <input type="text" class="dropdown-input" id="customer_input" name="customer_display" placeholder="Search or select customer..." autocomplete="off">
                                    <input type="hidden" id="customer_id" name="customer_id">
                                    <div class="dropdown-options" id="customer_options">
                                        <div class="dropdown-option" data-value="">Select Customer</div>
                                        <?php foreach ($customers as $c): ?>
                                            <div class="dropdown-option" data-value="<?php echo $c['id']; ?>" data-balance="<?php echo (float)($c['remaining_balance'] ?? 0); ?>" data-person="<?php echo htmlspecialchars(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? '')); ?>">
                                                <?php echo htmlspecialchars(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? '')); ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <a href="<?php echo BASE_PATH; ?>/settings/customer-management.php?view=new" class="add-new-link" target="_blank">+ Add New Customer</a>
                            <?php endif; ?>
                        </div>
                        <div class="form-group customer-balance-group" id="customer_balance_wrap" style="display:none;">
                            <label>Previous Balance :</label>
                            <div class="customer-balance-box"><strong id="customer_balance_amount">PKR 0.00</strong></div>
                        </div>
                        <div class="form-group">
                            <label>Discount :</label>
                            <?php if ($isDetail): ?>
                                <div style="display: flex; gap: 0.75rem; align-items: center;">
                                    <input type="text" value="<?php echo htmlspecialchars($detailSale['discount_type'] ?? 'No Discount'); ?>" readonly style="background: #f8f9fa; max-width: 120px;">
                                    <input type="text" value="<?php echo number_format($detailSale['discount_value'] ?? 0, 2); ?>" readonly style="background: #f8f9fa; max-width: 150px;">
                                </div>
                            <?php else: ?>
                                <div class="discount-group">
                                    <select name="discount_type" id="discount_type">
                                        <option value="">No Discount</option>
                                        <option value="PERCENT">Percent (%)</option>
                                        <option value="AMOUNT">Amount (PKR)</option>
                                    </select>
                                    <input type="number" step="0.01" name="discount_value" id="discount_value" value="0" min="0" placeholder="Value">
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <hr class="form-divider">

                <div class="items-section">
                    <h3>Items</h3>
                    <div id="itemsContainer">
                        <?php if ($isDetail): ?>
                            <?php for ($i = 0; $i < $detailItemCount; $i++): ?>
                                <?php $item = $detailSaleItems[$i] ?? []; ?>
                                <div class="item-row" data-row="<?php echo $i; ?>">
                                    <div class="item-col">
                                        <label>Item :</label>
                                        <input type="text" value="<?php echo htmlspecialchars($item['item_name'] ?? ''); ?>" readonly style="background: #f8f9fa;">
                                    </div>
                                    <div class="item-col">
                                        <label>Sale Rate :</label>
                                        <input type="text" value="<?php echo number_format($item['sale_rate'] ?? 0, 2); ?>" readonly style="background: #f8f9fa;">
                                    </div>
                                    <div class="item-col">
                                        <label>Stock :</label>
                                        <input type="text" value="-" readonly style="background: #f8f9fa;">
                                    </div>
                                    <div class="item-col">
                                        <label>Quantity :</label>
                                        <input type="text" value="<?php echo $item['quantity'] ?? 0; ?>" readonly style="background: #f8f9fa;">
                                    </div>
                                    <div class="item-col">
                                        <label>Total :</label>
                                        <input type="text" value="PKR <?php echo number_format($item['total'] ?? 0, 2); ?>" readonly style="background: #f8f9fa;">
                                    </div>
                                </div>
                            <?php endfor; ?>
                        <?php else: ?>
                            <div class="item-row" data-row="0">
                                <div class="item-col">
                                    <label>Item :</label>
                                    <div class="searchable-dropdown">
                                        <input type="text" class="dropdown-input item-input" placeholder="Search or select item..." autocomplete="off" data-row="0">
                                        <input type="hidden" class="item-id" name="item_id[]" data-row="0">
                                        <div class="dropdown-options item-options" data-row="0">
                                            <div class="dropdown-option" data-value="">Select Item</div>
                                            <?php foreach ($items as $item): ?>
                                                <div class="dropdown-option" data-value="<?php echo $item['id']; ?>"
                                                     data-purchase-rate="<?php echo $item['purchase_rate'] ?? 0; ?>"
                                                     data-stock="<?php echo $item['stock'] ?? 0; ?>"
                                                     data-name="<?php echo htmlspecialchars($item['name'] ?? ''); ?>">
                                                    <?php echo htmlspecialchars($item['name'] ?? ''); ?> (Stock: <?php echo htmlspecialchars($item['stock'] ?? 0); ?>)
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="item-col">
                                    <label>Purchase Rate :</label>
                                    <input type="text" class="purchase-rate-input" data-row="0" value="0" readonly style="background: #f8f9fa;">
                                </div>
                                <div class="item-col">
                                    <label>Sale Rate :</label>
                                    <input type="number" step="0.01" class="sale-rate-input" name="sale_rate[]" data-row="0" value="" min="0" placeholder="Enter rate">
                                </div>
                                <div class="item-col">
                                    <label>Stock :</label>
                                    <input type="text" class="stock-input" data-row="0" value="0" readonly style="background: #f8f9fa;">
                                </div>
                                <div class="item-col">
                                    <label>Quantity :</label>
                                    <input type="number" step="0.01" class="quantity-input" name="quantity[]" data-row="0" value="0" min="0">
                                </div>
                                <div class="item-col">
                                    <label>IMEI :</label>
                                    <input type="text" class="imei-input" name="imei[]" data-row="0" placeholder="Product IMEI" maxlength="100">
                                </div>
                                <div class="item-col">
                                    <label>Total :</label>
                                    <input type="text" class="item-total" data-row="0" value="0.00" readonly style="background: #f8f9fa;">
                                </div>
                                <div class="item-col action-col">
                                    <label>&nbsp;</label>
                                    <button type="button" class="add-item-btn" onclick="addItemRow()">+</button>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="total-section">
                    <div class="total-row">
                        <span>Subtotal:</span>
                        <span class="subtotal-amount"><?php echo $isDetail ? 'PKR ' . number_format($detailSale['total_amount'] ?? 0, 2) : 'PKR 0.00'; ?></span>
                    </div>
                    <div class="total-row">
                        <span>Discount:</span>
                        <span class="discount-amount"><?php echo $isDetail ? 'PKR ' . number_format($detailSale['discount_amount'] ?? 0, 2) : 'PKR 0.00'; ?></span>
                    </div>
                    <div class="total-row grand-total">
                        <span>Net Amount:</span>
                        <span class="net-amount"><?php echo $isDetail ? 'PKR ' . number_format($detailSale['net_amount'] ?? 0, 2) : 'PKR 0.00'; ?></span>
                    </div>
                </div>

                <?php if ($isDetail): ?>
                    <div class="form-group">
                        <label>Notes :</label>
                        <textarea rows="3" readonly style="background: #f8f9fa;"><?php echo htmlspecialchars($detailSale['notes'] ?? ''); ?></textarea>
                    </div>
                <?php else:
                    $notesFieldValue = $defaultSaleNotes;
                    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['notes']) && !isset($_POST['save_default_sale_notes']) && !isset($_POST['clear_default_sale_notes'])) {
                        $notesFieldValue = trim($_POST['notes']);
                    }
                ?>
                    <div class="form-group notes-field-group">
                        <label>Customer note <span class="field-hint">(printed on receipt for the buyer)</span></label>
                        <p class="notes-help">Write once, click <strong>Set default note</strong> below — <em>no sale needed</em>. Every new sale will show this text; edit per bill if needed.</p>
                        <textarea name="notes" id="saleNotes" rows="3" placeholder="LCD checked at delivery. No return on this unit."><?php echo htmlspecialchars($notesFieldValue); ?></textarea>
                        <div class="notes-default-row">
                            <button type="submit" name="save_default_sale_notes" value="1" class="btn-save-default" formnovalidate>Set default note (no sale needed)</button>
                            <?php if ($defaultSaleNotes !== ''): ?>
                                <span class="default-note-status">Default note is set</span>
                                <button type="submit" name="clear_default_sale_notes" value="1" class="btn-clear-default" formnovalidate>Clear default</button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="button-group">
                    <?php if (!$isDetail): ?>
                        <button type="submit" class="btn btn-primary">Save Sale</button>
                    <?php elseif ($isDetail && !empty($detailSale['id'])): ?>
                        <a href="?view=receipt&id=<?php echo (int)$detailSale['id']; ?>" class="btn btn-primary" style="text-decoration:none;display:inline-flex;align-items:center;">🖨️ Print Receipt</a>
                    <?php endif; ?>
                    <a href="?view=list" class="btn btn-secondary">Back to List</a>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <?php endif; ?>
</div>

<style>
    * {
        box-sizing: border-box;
    }

    .main-content {
        padding-top: 70px;
        padding-left: 1rem;
        padding-right: 1rem;
        padding-bottom: 1rem;
        min-height: 100vh;
        background: #f3f4f6;
    }

    .breadcrumb {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        margin-bottom: 1rem;
        padding: 0.6rem 1rem;
        background: white;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.08), 0 1px 2px rgba(0,0,0,0.06);
    }

    .breadcrumb-link {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        color: #64748b;
        text-decoration: none;
        font-weight: 600;
        font-size: 0.925rem;
        transition: color 0.2s ease;
    }

    .breadcrumb-link:hover {
        color: #0f172a;
    }

    .breadcrumb-icon {
        font-size: 1.15rem;
    }

    .breadcrumb-separator {
        color: #cbd5e1;
        font-size: 1.1rem;
    }

    .breadcrumb-current {
        color: #0f172a;
        font-weight: 700;
        font-size: 0.975rem;
    }

    .view-toggle {
        display: flex;
        gap: 0.75rem;
        margin-bottom: 1rem;
        justify-content: flex-end;
    }

    .toggle-btn {
        padding: 0.75rem 2rem;
        border: 2px solid #e2e8f0;
        background: white;
        color: #64748b;
        text-decoration: none;
        border-radius: 12px;
        font-size: 0.925rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.25s ease;
    }

    .toggle-btn:hover {
        background: #f8fafc;
        border-color: #cbd5e1;
        color: #334155;
    }

    .toggle-btn.active {
        background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%);
        color: white;
        border-color: transparent;
        box-shadow: 0 4px 14px rgba(59, 130, 246, 0.35);
    }

    .success-message {
        background: white;
        color: #059669;
        padding: 1.125rem 1.5rem;
        border-radius: 14px;
        margin-bottom: 1rem;
        box-shadow: 0 1px 3px rgba(0,0,0,0.08), 0 1px 2px rgba(0,0,0,0.06);
        border-left: 5px solid #10b981;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 0.75rem;
    }

    .success-message::before {
        content: '✅';
        font-size: 1.25rem;
    }

    .error-message {
        background: white;
        color: #dc2626;
        padding: 1.125rem 1.5rem;
        border-radius: 14px;
        margin-bottom: 1rem;
        box-shadow: 0 1px 3px rgba(0,0,0,0.08), 0 1px 2px rgba(0,0,0,0.06);
        border-left: 5px solid #ef4444;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 0.75rem;
    }

    .error-message::before {
        content: '❌';
        font-size: 1.25rem;
    }

    .sales-table-container {
        background: white;
        padding: 1rem;
        border-radius: 20px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.08), 0 1px 2px rgba(0,0,0,0.06);
        overflow-x: auto;
    }

    .sales-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.925rem;
    }

    .sales-table th,
    .sales-table td {
        padding: 1rem 1.25rem;
        text-align: left;
    }

    .sales-table th {
        background: #f8fafc;
        font-weight: 700;
        color: #475569;
        text-transform: uppercase;
        letter-spacing: 0.75px;
        font-size: 0.75rem;
        border-bottom: 2px solid #e2e8f0;
    }

    .sales-table tr {
        border-bottom: 1px solid #f1f5f9;
        transition: background 0.15s ease;
    }

    .sales-table tr:hover {
        background: #f8fafc;
    }

    .actions {
        display: flex;
        gap: 0.625rem;
    }

    .action-btn {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        cursor: pointer;
        font-size: 1rem;
        padding: 0.5rem 0.75rem;
        border-radius: 10px;
        transition: all 0.2s ease;
    }

    .action-btn:hover {
        background: #e2e8f0;
        border-color: #cbd5e1;
        transform: scale(1.05);
    }

    .empty-message {
        text-align: center;
        color: #94a3b8;
        padding: 4rem 2rem;
        font-size: 1rem;
        font-weight: 500;
    }

    .customer-balance-box {
        padding: 0.75rem 1rem;
        background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
        border: 1px solid #f59e0b;
        border-radius: 12px;
        font-size: 1.05rem;
        color: #92400e;
    }
    .customer-balance-group label { color: #b45309; }

    .sale-form-container {
        background: white;
        padding: 1.25rem;
        border-radius: 24px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.08), 0 1px 2px rgba(0,0,0,0.06);
        max-width: 1500px;
    }

    .barcode-section {
        margin-bottom: 1.25rem;
        padding: 0.875rem;
        background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
        border-radius: 16px;
        border: 1px solid #bae6fd;
    }

    .barcode-section label {
        display: block;
        margin-bottom: 0.75rem;
        font-weight: 700;
        color: #0369a1;
        font-size: 0.95rem;
        letter-spacing: 0.25px;
    }

    .barcode-input {
        width: 100%;
        padding: 0.875rem 1.125rem;
        border: 2px solid #38bdf8;
        border-radius: 12px;
        font-size: 1.1rem;
        background: white;
        transition: all 0.2s ease;
    }

    .barcode-input:focus {
        outline: none;
        border-color: #0ea5e9;
        box-shadow: 0 0 0 4px rgba(56, 189, 248, 0.2);
    }

    .form-section {
        margin-bottom: 1.25rem;
    }

    .form-row {
        display: flex;
        gap: 1rem;
        flex-wrap: wrap;
    }

    .form-group {
        margin-bottom: 0.875rem;
        display: flex;
        align-items: flex-start;
        gap: 1rem;
        flex-wrap: wrap;
        flex-direction: column;
    }

    .form-group label {
        color: #334155;
        font-weight: 600;
        font-size: 0.9rem;
        margin-bottom: 0.5rem;
        display: block;
    }

    .form-group input,
    .form-group textarea,
    .form-group select {
        padding: 0.5rem 0.75rem;
        border: 2px solid #e2e8f0;
        border-radius: 10px;
        font-size: 0.875rem;
        width: 100%;
        max-width: 220px;
        transition: all 0.2s ease;
        background: white;
        color: #0f172a;
    }

    .form-group textarea {
        resize: vertical;
        min-height: 100px;
    }

    .notes-field-group textarea {
        max-width: 100%;
    }

    .field-hint {
        font-weight: 500;
        color: #94a3b8;
        font-size: 0.8rem;
    }

    .notes-help {
        margin: 0 0 0.5rem;
        font-size: 0.85rem;
        color: #64748b;
        line-height: 1.4;
    }

    .notes-default-row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.75rem;
        margin-top: 0.5rem;
    }

    .btn-save-default,
    .btn-clear-default {
        padding: 0.45rem 0.9rem;
        border-radius: 8px;
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        border: 1px solid #cbd5e1;
        background: #f8fafc;
        color: #334155;
    }

    .btn-save-default:hover {
        background: #eff6ff;
        border-color: #93c5fd;
        color: #1e40af;
    }

    .btn-clear-default:hover {
        background: #fef2f2;
        border-color: #fca5a5;
        color: #b91c1c;
    }

    .default-note-status {
        font-size: 0.8rem;
        color: #16a34a;
        font-weight: 600;
    }

    .form-group input:focus,
    .form-group textarea:focus,
    .form-group select:focus {
        outline: none;
        border-color: #3b82f6;
        background: white;
        box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1);
    }

    .add-new-link {
        color: #3b82f6;
        text-decoration: none;
        font-size: 0.875rem;
        margin-top: 0.25rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
    }

    .add-new-link:hover {
        text-decoration: underline;
    }

    .discount-group {
        display: flex;
        gap: 0.75rem;
        align-items: center;
        flex-wrap: wrap;
    }

    .discount-group select,
    .discount-group input {
        width: auto;
        flex: 1;
        min-width: 100px;
    }

    .form-divider {
        border: none;
        border-top: 1px solid #e2e8f0;
        margin: 1.25rem 0;
    }

    .items-section {
        margin-bottom: 1.25rem;
    }

    .items-section h3 {
        color: #0f172a;
        margin-bottom: 0.875rem;
        font-size: 1.35rem;
        font-weight: 700;
        display: flex;
        align-items: center;
        gap: 0.75rem;
    }

    .items-section h3::before {
        content: '📦';
        font-size: 1.4rem;
    }

    .items-section,
    #itemsContainer {
        overflow: visible;
    }

    .item-row {
        display: grid;
        grid-template-columns: 2fr 1fr 1fr 0.75fr 0.75fr 1.1fr 1fr auto;
        gap: 1rem;
        margin-bottom: 1.25rem;
        align-items: end;
        padding: 0.875rem;
        background: #f8fafc;
        border-radius: 16px;
        border: 1px solid #f1f5f9;
        transition: all 0.2s ease;
        overflow: visible;
        position: relative;
        z-index: 1;
    }

    .item-row:has(.dropdown-options.show) {
        z-index: 50;
    }

    .item-row:hover {
        box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        border-color: #e2e8f0;
    }

    .item-col {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .item-col label {
        font-size: 0.825rem;
        color: #64748b;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .item-col input {
        padding: 0.65rem 0.875rem;
        border: 2px solid #e2e8f0;
        border-radius: 10px;
        font-size: 0.9rem;
        width: 100%;
        background: white;
        transition: all 0.2s ease;
    }

    .item-col input:focus {
        outline: none;
        border-color: #3b82f6;
        box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1);
    }

    .item-col .searchable-dropdown {
        width: 100%;
    }

    .item-col .dropdown-input {
        width: 100%;
    }

    .action-col {
        display: flex;
        justify-content: flex-end;
    }

    .add-item-btn {
        padding: 0.7rem 1.2rem;
        background: linear-gradient(135deg, #16a34a 0%, #22c55e 100%);
        color: white;
        border: none;
        border-radius: 12px;
        cursor: pointer;
        font-size: 1.4rem;
        font-weight: 700;
        width: 48px;
        height: 48px;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.25s ease;
        box-shadow: 0 4px 12px rgba(34, 197, 94, 0.3);
    }

    .add-item-btn:hover {
        transform: scale(1.1) rotate(90deg);
        box-shadow: 0 6px 20px rgba(34, 197, 94, 0.4);
    }

    .remove-item-btn {
        padding: 0.7rem 1.2rem;
        background: linear-gradient(135deg, #dc2626 0%, #ef4444 100%);
        color: white;
        border: none;
        border-radius: 12px;
        cursor: pointer;
        font-size: 1.4rem;
        font-weight: 700;
        width: 48px;
        height: 48px;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.25s ease;
        box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
    }

    .remove-item-btn:hover {
        transform: scale(1.1);
        box-shadow: 0 6px 20px rgba(239, 68, 68, 0.4);
    }

    .total-section {
        background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%);
        padding: 1.25rem;
        border-radius: 18px;
        margin-bottom: 1.25rem;
        box-shadow: 0 4px 20px rgba(59, 130, 246, 0.25);
    }

    .total-row {
        display: flex;
        justify-content: flex-end;
        align-items: center;
        gap: 1.25rem;
        font-size: 1.1rem;
        margin-bottom: 0.75rem;
        color: rgba(255,255,255,0.9);
    }

    .total-row.grand-total {
        font-size: 1.6rem;
        font-weight: 800;
        color: white;
        border-top: 2px solid rgba(255,255,255,0.2);
        padding-top: 1rem;
        margin-top: 1rem;
        margin-bottom: 0;
    }

    .searchable-dropdown {
        position: relative;
    }

    .dropdown-input {
        cursor: pointer;
    }

    .dropdown-options {
        display: none;
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        background: white;
        border: 2px solid #e2e8f0;
        border-top: none;
        border-radius: 0 0 12px 12px;
        max-height: 260px;
        overflow-y: auto;
        z-index: 2000;
        box-shadow: 0 10px 25px rgba(0,0,0,0.1);
    }

    .dropdown-options.show {
        display: block;
    }

    .dropdown-option {
        padding: 0.75rem 1rem;
        cursor: pointer;
        font-size: 0.925rem;
        transition: all 0.15s ease;
        border-bottom: 1px solid #f1f5f9;
    }

    .dropdown-option:last-child {
        border-bottom: none;
    }

    .dropdown-option:hover {
        background: #f8fafc;
    }

    .button-group {
        display: flex;
        gap: 1rem;
        margin-top: 1.25rem;
    }

    .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.625rem;
        padding: 0.875rem 2.25rem;
        background: linear-gradient(135deg, #64748b 0%, #475569 100%);
        color: white;
        text-decoration: none;
        border-radius: 12px;
        font-size: 1rem;
        font-weight: 600;
        border: none;
        cursor: pointer;
        transition: all 0.25s ease;
        box-shadow: 0 4px 12px rgba(71, 85, 105, 0.25);
    }

    .btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 20px rgba(71, 85, 105, 0.35);
    }

    .btn-primary {
        background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%);
        box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
    }

    .btn-primary:hover {
        box-shadow: 0 6px 20px rgba(59, 130, 246, 0.4);
    }

    .btn-secondary {
        background: linear-gradient(135deg, #64748b 0%, #475569 100%);
    }

    @media (max-width: 1200px) {
        .item-row {
            grid-template-columns: 1fr 1fr;
        }
    }

    @media (max-width: 900px) {
        .main-content {
            padding-left: 1.25rem !important;
            padding-right: 1.25rem !important;
        }

        .sales-table-container {
            padding: 1rem;
        }

        .sales-table {
            font-size: 0.85rem;
        }

        .sales-table th,
        .sales-table td {
            padding: 0.75rem;
        }

        .customer-balance-box {
        padding: 0.75rem 1rem;
        background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
        border: 1px solid #f59e0b;
        border-radius: 12px;
        font-size: 1.05rem;
        color: #92400e;
    }
    .customer-balance-group label { color: #b45309; }

    .sale-form-container {
            padding: 1rem;
        }

        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            max-width: 100%;
        }

        .discount-group {
            flex-direction: column;
            width: 100%;
        }

        .discount-group select,
        .discount-group input {
            width: 100%;
        }

        .button-group {
            flex-direction: column;
        }

        .btn {
            width: 100%;
            text-align: center;
        }

        .item-row {
            grid-template-columns: 1fr;
        }
    }
</style>

<script>
let rowCount = 1;
const itemsData = <?php echo json_encode($items); ?>;
const isDetail = <?php echo $isDetail ? 'true' : 'false'; ?>;

document.addEventListener('DOMContentLoaded', function() {

    
    function initCustomerDropdown() {
        const input = document.getElementById('customer_input');
        const options = document.getElementById('customer_options');
        const hidden = document.getElementById('customer_id');
        
        if (!input || !options) return;
        
        const allOptions = Array.from(options.querySelectorAll('.dropdown-option'));
        
        input.addEventListener('click', function(e) {
            e.stopPropagation();
            document.querySelectorAll('.dropdown-options').forEach(o => {
                if (o !== options) o.classList.remove('show');
            });
            options.classList.toggle('show');
        });
        
        input.addEventListener('input', function() {
            const search = this.value.toLowerCase();
            allOptions.forEach(option => {
                const text = option.textContent.toLowerCase();
                option.style.display = text.includes(search) ? 'block' : 'none';
            });
        });
        
        allOptions.forEach(option => {
            option.addEventListener('click', function() {
                const personValue = this.getAttribute('data-person');
                input.value = personValue || this.textContent;
                if (hidden) {
                    hidden.value = this.getAttribute('data-value');
                }
                const balWrap = document.getElementById('customer_balance_wrap');
                const balAmt = document.getElementById('customer_balance_amount');
                const cid = this.getAttribute('data-value');
                if (balWrap && balAmt) {
                    if (cid) {
                        const bal = parseFloat(this.getAttribute('data-balance') || 0);
                        balWrap.style.display = 'block';
                        balAmt.textContent = 'PKR ' + bal.toFixed(2);
                    } else {
                        balWrap.style.display = 'none';
                        balAmt.textContent = 'PKR 0.00';
                    }
                }
                options.classList.remove('show');
            });
        });
    }
    
    if (!isDetail) {
        initCustomerDropdown();
    }
    
    document.addEventListener('click', function() {
        document.querySelectorAll('.dropdown-options').forEach(o => o.classList.remove('show'));
    });
    
    if (!isDetail) {
        setupItemRow(0);
        calculateTotal();
        
        const discountType = document.getElementById('discount_type');
        if (discountType) {
            discountType.addEventListener('change', function() {
                calculateTotal();
            });
        }
        
        const discountValue = document.getElementById('discount_value');
        if (discountValue) {
            discountValue.addEventListener('input', function() {
                calculateTotal();
            });
        }
        
        const saleForm = document.getElementById('saleForm');
        if (saleForm) {
            saleForm.addEventListener('submit', function(e) {
                const clickedBtn = e.submitter || document.activeElement;
                if (clickedBtn && (clickedBtn.name === 'save_default_sale_notes' || clickedBtn.name === 'clear_default_sale_notes')) {
                    return;
                }
                const customerId = document.getElementById('customer_id');
                if (!customerId || !customerId.value) {
                    e.preventDefault();
                    alert('Please select a customer first!');
                    return false;
                }
                const container = document.getElementById('itemsContainer');
                const rows = container.querySelectorAll('.item-row');
                let hasItem = false;
                for (const row of rows) {
                    const itemId = row.querySelector('.item-id');
                    if (itemId && itemId.value) {
                        hasItem = true;
                        const rate = parseFloat(row.querySelector('.sale-rate-input')?.value) || 0;
                        if (rate <= 0) {
                            e.preventDefault();
                            alert('Please enter sale rate for all items.');
                            return false;
                        }
                    }
                }
                if (!hasItem) {
                    e.preventDefault();
                    alert('Please add at least one item.');
                    return false;
                }
            });
        }
    }
});

function setupItemRow(rowNum) {
    const container = document.getElementById('itemsContainer');
    const row = container.querySelector(`.item-row[data-row="${rowNum}"]`);
    if (!row) return;
    
    const itemInput = row.querySelector('.item-input');
    const itemOptions = row.querySelector('.item-options');
    const itemIdInput = row.querySelector('.item-id');
    const purchaseRateInput = row.querySelector('.purchase-rate-input');
    const saleRateInput = row.querySelector('.sale-rate-input');
    const stockInput = row.querySelector('.stock-input');
    const quantityInput = row.querySelector('.quantity-input');
    const itemTotal = row.querySelector('.item-total');
    
    if (itemInput && itemOptions) {
        const allOptions = Array.from(itemOptions.querySelectorAll('.dropdown-option'));
        
        itemInput.addEventListener('click', function(e) {
            e.stopPropagation();
            document.querySelectorAll('.dropdown-options').forEach(o => {
                if (o !== itemOptions) o.classList.remove('show');
            });
            itemOptions.classList.add('show');
        });

        itemInput.addEventListener('focus', function() {
            document.querySelectorAll('.dropdown-options').forEach(o => {
                if (o !== itemOptions) o.classList.remove('show');
            });
            itemOptions.classList.add('show');
        });
        
        itemInput.addEventListener('input', function() {
            const search = this.value.toLowerCase();
            allOptions.forEach(option => {
                const text = option.textContent.toLowerCase();
                option.style.display = text.includes(search) ? 'block' : 'none';
            });
            itemOptions.classList.add('show');
        });
        
        allOptions.forEach(option => {
            option.addEventListener('click', function() {
                itemInput.value = this.getAttribute('data-name');
                if (itemIdInput) {
                    itemIdInput.value = this.getAttribute('data-value');
                }
                if (purchaseRateInput) {
                    purchaseRateInput.value = this.getAttribute('data-purchase-rate') || 0;
                }
                if (saleRateInput) {
                    saleRateInput.value = '';
                }
                if (stockInput) {
                    stockInput.value = this.getAttribute('data-stock') || 0;
                }
                if (quantityInput) {
                    quantityInput.value = '1';
                }
                itemOptions.classList.remove('show');
                calculateRowTotal(rowNum);
            });
        });
    }
    
    if (saleRateInput) {
        saleRateInput.addEventListener('input', function() {
            calculateRowTotal(rowNum);
        });
    }
    
    if (quantityInput) {
        quantityInput.addEventListener('input', function() {
            calculateRowTotal(rowNum);
        });
    }
}

function calculateRowTotal(rowNum) {
    const container = document.getElementById('itemsContainer');
    const row = container.querySelector(`.item-row[data-row="${rowNum}"]`);
    if (!row) return;
    
    const saleRate = parseFloat(row.querySelector('.sale-rate-input').value) || 0;
    const quantity = parseFloat(row.querySelector('.quantity-input').value) || 0;
    const total = saleRate * quantity;
    
    row.querySelector('.item-total').value = total.toFixed(2);
    calculateTotal();
}

function calculateTotal() {
    const container = document.getElementById('itemsContainer');
    const rows = container.querySelectorAll('.item-row');
    let subtotal = 0;
    
    rows.forEach(row => {
        const itemTotal = parseFloat(row.querySelector('.item-total').value) || 0;
        subtotal += itemTotal;
    });
    
    const discountType = document.getElementById('discount_type').value;
    const discountValue = parseFloat(document.getElementById('discount_value').value) || 0;
    let discountAmount = 0;
    
    if (discountType && discountValue > 0) {
        if (discountType === 'PERCENT') {
            discountAmount = (subtotal * discountValue) / 100;
        } else {
            discountAmount = discountValue;
        }
    }
    
    const netAmount = subtotal - discountAmount;
    
    document.querySelector('.subtotal-amount').textContent = 'PKR ' + subtotal.toFixed(2);
    document.querySelector('.discount-amount').textContent = 'PKR ' + discountAmount.toFixed(2);
    document.querySelector('.net-amount').textContent = 'PKR ' + netAmount.toFixed(2);
}

function addItemRow() {
    rowCount++;
    const container = document.getElementById('itemsContainer');
    const templateRow = container.querySelector('.item-row[data-row="0"]');
    const newRow = templateRow.cloneNode(true);
    
    newRow.setAttribute('data-row', rowCount);
    
    newRow.querySelectorAll('input').forEach(input => {
        const dataRow = input.getAttribute('data-row');
        if (dataRow !== null) {
            input.setAttribute('data-row', rowCount);
        }
        if (input.classList.contains('sale-rate-input')) {
            input.value = '';
        } else if (input.classList.contains('quantity-input') || input.classList.contains('purchase-rate-input')) {
            input.value = '0';
        } else if (input.type !== 'hidden') {
            input.value = '';
        }
    });
    
    newRow.querySelectorAll('.item-input').forEach(input => {
        input.setAttribute('data-row', rowCount);
        input.value = '';
    });
    
    newRow.querySelectorAll('.item-id').forEach(input => {
        input.setAttribute('data-row', rowCount);
        input.value = '';
    });
    
    newRow.querySelectorAll('.sale-rate-input').forEach(input => {
        input.setAttribute('data-row', rowCount);
        input.value = '';
    });
    
    newRow.querySelectorAll('.purchase-rate-input').forEach(input => {
        input.setAttribute('data-row', rowCount);
        input.value = '0';
    });
    
    newRow.querySelectorAll('.imei-input').forEach(input => {
        input.setAttribute('data-row', rowCount);
        input.value = '';
    });
    
    newRow.querySelectorAll('.stock-input').forEach(input => {
        input.setAttribute('data-row', rowCount);
        input.value = '0';
    });
    
    newRow.querySelectorAll('.quantity-input').forEach(input => {
        input.setAttribute('data-row', rowCount);
        input.value = '0';
    });
    
    newRow.querySelectorAll('.item-total').forEach(input => {
        input.setAttribute('data-row', rowCount);
        input.value = '0.00';
    });
    
    newRow.querySelectorAll('.item-options').forEach(options => {
        options.setAttribute('data-row', rowCount);
        options.classList.remove('show');
    });
    
    const addBtn = newRow.querySelector('.add-item-btn');
    if (addBtn) {
        addBtn.textContent = '×';
        addBtn.className = 'remove-item-btn';
        addBtn.onclick = function() {
            removeItemRow(rowCount);
        };
    }
    
    container.appendChild(newRow);
    setupItemRow(rowCount);
}

function removeItemRow(rowNum) {
    const container = document.getElementById('itemsContainer');
    const row = container.querySelector(`.item-row[data-row="${rowNum}"]`);
    if (row) {
        row.remove();
        calculateTotal();
    }
}
</script>

</body>
</html>