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

$defaultSaleReturnNotes = ledgerbook_get_app_setting($pdo, LEDGERBOOK_DEFAULT_SALE_RETURN_NOTES_KEY, '');

$receiptDoc = null;
$receiptCompany = [];
if ($isReceipt && isset($_GET['id'])) {
    $receiptDoc = ledgerbook_load_sale_receipt($pdo, $_GET['id'], 'return');
    if (!$receiptDoc) {
        $error = 'Sale return receipt not found.';
        $view = 'list';
        $isReceipt = false;
    } else {
        $receiptCompany = ledgerbook_get_company_for_sale($pdo);
    }
}
$detailReturn = null;
$detailReturnItems = [];
$detailItemCount = 1;

if ($isDetail && isset($_GET['id'])) {
    $returnId = $_GET['id'];
    try {
        $stmt = $pdo->prepare("SELECT sr.*, c.first_name, c.last_name FROM sale_returns sr LEFT JOIN customers c ON sr.customer_id = c.id WHERE sr.id = ?");
        $stmt->execute([$returnId]);
        $detailReturn = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($detailReturn) {
            $stmt = $pdo->prepare("SELECT sri.*, i.name as item_name FROM sale_return_items sri LEFT JOIN items i ON sri.item_id = i.id WHERE sri.sale_return_id = ?");
            $stmt->execute([$returnId]);
            $detailReturnItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $detailItemCount = count($detailReturnItems);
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
    $stmt = $pdo->query("SELECT MAX(id) as max_id FROM sale_returns");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $nextReturnNo = $result['max_id'] ? $result['max_id'] + 1 : 1;
    $returnNo = 'SRT-' . str_pad($nextReturnNo, 6, '0', STR_PAD_LEFT);
} catch(PDOException $e) {
    $returnNo = 'SRT-000001';
}

$today = date('Y-m-d');

$needsRepairCount = 0;
$isAdmin = isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
try {
    $stmt = $pdo->query("
        SELECT COUNT(DISTINCT sr.id)
        FROM sale_returns sr
        INNER JOIN transactions t ON t.description LIKE CONCAT('Sale Return - Return No: ', sr.return_no, '%')
            AND t.description NOT LIKE '%Cost of Goods%'
        INNER JOIN chart_of_accounts da ON t.debit_account_id = da.id AND da.type = 'INCOME'
        WHERE sr.total_amount > 0
    ");
    $needsRepairCount = (int)$stmt->fetchColumn();
} catch (PDOException $e) {
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['repair_old_sale_returns'])) {
    if (!$isAdmin) {
        $error = 'Only administrators can run account repair.';
    } else {
        try {
            $pdo->beginTransaction();
            $fixed = 0;
            $skipped = 0;

            $stmt = $pdo->query("SELECT * FROM sale_returns WHERE total_amount > 0 ORDER BY id ASC");
            $allReturns = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($allReturns as $sr) {
                $amount = (float)$sr['total_amount'];
                $pattern = 'Sale Return - Return No: ' . $sr['return_no'] . '%';

                $stmtT = $pdo->prepare("
                    SELECT t.id, t.debit_account_id, t.credit_account_id, da.type AS debit_type
                    FROM transactions t
                    INNER JOIN chart_of_accounts da ON t.debit_account_id = da.id
                    WHERE t.description LIKE ?
                    AND t.description NOT LIKE '%Cost of Goods%'
                    LIMIT 1
                ");
                $stmtT->execute([$pattern]);
                $tx = $stmtT->fetch(PDO::FETCH_ASSOC);

                if (!$tx) {
                    $skipped++;
                    continue;
                }

                if ($tx['debit_type'] !== 'INCOME') {
                    $skipped++;
                    continue;
                }

                $salesAccountId = (int)$tx['debit_account_id'];
                $paymentAccountId = (int)$tx['credit_account_id'];

                $stmtFix = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?");
                $stmtFix->execute([2 * $amount, $salesAccountId]);

                $stmtTx = $pdo->prepare("UPDATE transactions SET debit_account_id = ?, credit_account_id = ? WHERE id = ?");
                $stmtTx->execute([$paymentAccountId, $salesAccountId, $tx['id']]);

                $fixed++;
            }

            $pdo->commit();
            $needsRepairCount = 0;
            $success = "Account repair complete: {$fixed} sale return(s) fixed" . ($skipped > 0 ? ", {$skipped} skipped (already OK or no entry)." : '.');
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = 'Repair failed: ' . $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_default_sale_return_notes'])) {
    $noteText = isset($_POST['notes']) ? trim($_POST['notes']) : '';
    ledgerbook_set_app_setting($pdo, LEDGERBOOK_DEFAULT_SALE_RETURN_NOTES_KEY, $noteText);
    $defaultSaleReturnNotes = $noteText;
    $_SESSION['success_message'] = $noteText === ''
        ? 'Default return note cleared.'
        : 'Default note saved. It will appear on every new sale return until you change it.';
    header('Location: ' . base_url('settings/sale-returns.php?view=new'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['clear_default_sale_return_notes'])) {
    ledgerbook_delete_app_setting($pdo, LEDGERBOOK_DEFAULT_SALE_RETURN_NOTES_KEY);
    $defaultSaleReturnNotes = '';
    $_SESSION['success_message'] = 'Default return note cleared.';
    header('Location: ' . base_url('settings/sale-returns.php?view=new'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['repair_old_sale_returns']) && !isset($_POST['delete_sale_return']) && !isset($_POST['save_default_sale_return_notes']) && !isset($_POST['clear_default_sale_return_notes'])) {
    $return_no = trim($_POST['return_no']);
    $return_date = trim($_POST['return_date']);
    $sale_type = strtoupper(trim($_POST['sale_type'] ?? 'CREDIT'));
    $customer_id = !empty($_POST['customer_id']) ? $_POST['customer_id'] : NULL;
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
            $item_total = $sale_rates[$i] * $quantities[$i];
            $total_amount += $item_total;
            
            $stmt = $pdo->prepare("SELECT purchase_rate FROM items WHERE id = ?");
            $stmt->execute([$item_ids[$i]]);
            $item = $stmt->fetch(PDO::FETCH_ASSOC);
            $purchase_rate = $item['purchase_rate'] ?? 0;
            $item_cost = $purchase_rate * $quantities[$i];
            $total_cost += $item_cost;
            
            $valid_items[] = [
                'item_id' => $item_ids[$i],
                'sale_rate' => $sale_rates[$i],
                'purchase_rate' => $purchase_rate,
                'quantity' => $quantities[$i],
                'imei' => isset($imeis[$i]) ? trim($imeis[$i]) : '',
                'total' => $item_total,
                'cost' => $item_cost
            ];
        }
    }
    
    if (empty($valid_items)) {
        $error = 'Please add at least one item with quantity';
    } else {
        try {
            $pdo->beginTransaction();
            
            $stmt = $pdo->prepare("INSERT INTO sale_returns (return_no, return_date, customer_id, sale_type, total_amount, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
            $stmt->execute([$return_no, $return_date, $customer_id, $sale_type, $total_amount, $notes]);
            $sale_return_id = $pdo->lastInsertId();
            
            $hasImeiCol = ledgerbook_sale_items_have_imei($pdo);
            foreach ($valid_items as $item) {
                if ($hasImeiCol) {
                    $stmt = $pdo->prepare("INSERT INTO sale_return_items (sale_return_id, item_id, purchase_rate, sale_rate, quantity, imei, total, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
                    $stmt->execute([$sale_return_id, $item['item_id'], $item['purchase_rate'], $item['sale_rate'], $item['quantity'], $item['imei'] !== '' ? $item['imei'] : null, $item['total']]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO sale_return_items (sale_return_id, item_id, purchase_rate, sale_rate, quantity, total, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
                    $stmt->execute([$sale_return_id, $item['item_id'], $item['purchase_rate'], $item['sale_rate'], $item['quantity'], $item['total']]);
                }
                
                $stmt = $pdo->prepare("UPDATE items SET stock = stock + ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$item['quantity'], $item['item_id']]);
            }
            
            if ($total_amount > 0) {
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
                if ($customer_id) {
                    $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ? LIMIT 1");
                    $stmt->execute([$customer_id]);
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
                
                $debitAccountId = ($sale_type == 'CREDIT' && $customerAccountId) ? $customerAccountId : $cashAccountId;
                $creditAccountId = $salesAccountId;
                
                if ($debitAccountId && $creditAccountId) {
                    $transactionDate = $return_date;
                    $description = "Sale Return - Return No: $return_no ($sale_type)";
                    $createdBy = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : NULL;
                    
                    $stmt = $pdo->prepare("INSERT INTO transactions (transaction_date, description, debit_account_id, credit_account_id, amount, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
                    $stmt->execute([$transactionDate, $description, $debitAccountId, $creditAccountId, $total_amount, $createdBy]);
                    
                    $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$total_amount, $debitAccountId]);
                    
                    $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$total_amount, $creditAccountId]);
                }
                
                if ($total_cost > 0 && $inventoryAccountId && $cogsAccountId) {
                    $description = "Cost of Goods Sold (Return) - Return No: $return_no";
                    $createdBy = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : NULL;
                    
                    $stmt = $pdo->prepare("INSERT INTO transactions (transaction_date, description, debit_account_id, credit_account_id, amount, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
                    $stmt->execute([$transactionDate, $description, $inventoryAccountId, $cogsAccountId, $total_cost, $createdBy]);
                    
                    $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$total_cost, $inventoryAccountId]);
                    
                    $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$total_cost, $cogsAccountId]);
                }
            }
            
            $pdo->commit();
            
            header('Location: sale-returns.php?view=receipt&id=' . $sale_return_id);
            exit;
            
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = 'Error: ' . $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_sale_return'])) {
    $saleReturnId = $_POST['sale_return_id'];
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("SELECT * FROM sale_return_items WHERE sale_return_id = ?");
        $stmt->execute([$saleReturnId]);
        $saleReturnItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $total_cost = 0;
        foreach ($saleReturnItems as $item) {
            $stmt = $pdo->prepare("UPDATE items SET stock = stock - ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$item['quantity'], $item['item_id']]);
            
            $total_cost += ($item['purchase_rate'] ?? 0) * $item['quantity'];
        }
        
        $stmt = $pdo->prepare("SELECT * FROM sale_returns WHERE id = ?");
        $stmt->execute([$saleReturnId]);
        $saleReturn = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($saleReturn && $saleReturn['total_amount'] > 0) {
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
            if ($saleReturn['customer_id']) {
                $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ? LIMIT 1");
                $stmt->execute([$saleReturn['customer_id']]);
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
            
            $debitAccountId = (($saleReturn['sale_type'] ?? 'CASH') == 'CREDIT' && $customerAccountId) ? $customerAccountId : $cashAccountId;
            $creditAccountId = $salesAccountId;
            
            if ($debitAccountId && $creditAccountId) {
                $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$saleReturn['total_amount'], $debitAccountId]);
                
                $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$saleReturn['total_amount'], $creditAccountId]);
                
                $description = "Sale Return - Return No: " . $saleReturn['return_no'];
                $stmt = $pdo->prepare("DELETE FROM transactions WHERE description LIKE ?");
                $stmt->execute(["%$description%"]);
            }
            
            if ($total_cost > 0 && $inventoryAccountId && $cogsAccountId) {
                $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$total_cost, $inventoryAccountId]);
                
                $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$total_cost, $cogsAccountId]);
                
                $description = "Cost of Goods Sold (Return) - Return No: " . $saleReturn['return_no'];
                $stmt = $pdo->prepare("DELETE FROM transactions WHERE description LIKE ?");
                $stmt->execute(["%$description%"]);
            }
        }
        
        $stmt = $pdo->prepare("DELETE FROM sale_return_items WHERE sale_return_id = ?");
        $stmt->execute([$saleReturnId]);
        
        $stmt = $pdo->prepare("DELETE FROM sale_returns WHERE id = ?");
        $stmt->execute([$saleReturnId]);
        
        $pdo->commit();
        $_SESSION['success_message'] = 'Sale return deleted successfully!';
        header('Location: ?view=list');
        exit;
    } catch(PDOException $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = 'Error deleting sale return: ' . $e->getMessage();
        header('Location: ?view=list');
        exit;
    }
}

$saleReturns = [];
try {
    $stmt = $pdo->prepare("SELECT sr.*, c.first_name, c.last_name FROM sale_returns sr LEFT JOIN customers c ON sr.customer_id = c.id ORDER BY sr.id DESC");
    $stmt->execute();
    $saleReturns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($saleReturns as &$return) {
        $stmt = $pdo->prepare("SELECT sri.*, i.name as item_name FROM sale_return_items sri LEFT JOIN items i ON sri.item_id = i.id WHERE sri.sale_return_id = ?");
        $stmt->execute([$return['id']]);
        $return['items'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch(PDOException $e) {
    $error = 'Error: ' . $e->getMessage();
}

$pageTitle = 'Sale Returns';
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
        <span class="breadcrumb-current">Sale Returns</span>
    </div>

    <div class="view-toggle">
        <a href="?view=list" class="toggle-btn <?php echo $view == 'list' ? 'active' : ''; ?>">Return History</a>
        <?php if (!$isDetail && !$isReceipt): ?>
            <a href="?view=new" class="toggle-btn <?php echo $view == 'new' ? 'active' : ''; ?>">New Return</a>
        <?php endif; ?>
        <a href="<?php echo BASE_PATH; ?>/settings/imei-search.php" class="toggle-btn imei-search-link">🔍 IMEI Search</a>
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

    <?php if ($view == 'list' && $isAdmin && $needsRepairCount > 0): ?>
        <div class="repair-notice">
            <div class="repair-notice-text">
                <strong><?php echo $needsRepairCount; ?> purani sale return(s)</strong> ki wajah se Sales Revenue galat ho sakti hai (pehle wala bug).
                Ek dafa repair chalao — delete / dubara entry ki zaroorat nahi.
            </div>
            <form method="POST" onsubmit="return confirm('Purani sale returns ke accounts theek kiye jayenge. Continue?');">
                <button type="submit" name="repair_old_sale_returns" value="1" class="btn-repair">Fix old sale return accounts</button>
            </form>
        </div>
    <?php endif; ?>

    <?php if ($view == 'list'): ?>
        <div class="sales-table-container">
            <table class="sales-table">
                <thead>
                    <tr>
                        <th>SR#</th>
                        <th>RETURN NO</th>
                        <th>DATE</th>
                        <th>TYPE</th>
                        <th>CUSTOMER</th>
                        <th>TOTAL</th>
                        <th>ITEMS</th>
                        <th>ACTION</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($saleReturns) > 0): ?>
                        <?php foreach ($saleReturns as $index => $return): ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td><?php echo htmlspecialchars($return['return_no'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($return['return_date'] ?? ''); ?></td>
                                <td>
                                    <?php
                                    $saleType = strtoupper(trim($return['sale_type'] ?? 'CASH'));
                                    $isCash = $saleType == 'CASH';
                                    ?>
                                    <span style="padding: 0.25rem 0.75rem; border-radius: 10px; font-size: 0.75rem; font-weight: 600; <?php echo $isCash ? 'background: #28a745; color: white;' : 'background: #ffc107; color: #333;'; ?>">
                                        <?php echo htmlspecialchars($saleType); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars(($return['first_name'] ?? '') . ' ' . ($return['last_name'] ?? '')); ?></td>
                                <td>PKR <?php echo number_format($return['total_amount'] ?? 0, 2); ?></td>
                                <td>
                                    <?php if (isset($return['items']) && count($return['items']) > 0): ?>
                                        <div style="font-size: 0.85rem;">
                                            <?php foreach ($return['items'] as $item): ?>
                                                <div style="margin-bottom: 0.25rem;">
                                                    <strong><?php echo htmlspecialchars($item['item_name']); ?></strong><br>
                                                    <span style="color: #666;">Qty: <?php echo $item['quantity']; ?> | Rate: PKR <?php echo number_format($item['sale_rate'], 2); ?> | Total: PKR <?php echo number_format($item['total'], 2); ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="actions">
                                    <a href="?view=detail&id=<?php echo $return['id']; ?>" class="action-btn" title="View">👁️</a>
                                    <a href="?view=receipt&id=<?php echo $return['id']; ?>" class="action-btn" title="Print Receipt">🖨️</a>
                                    <form method="POST" action="" style="margin: 0; display: inline;">
                                        <input type="hidden" name="sale_return_id" value="<?php echo $return['id']; ?>">
                                        <button type="submit" name="delete_sale_return" class="action-btn delete" title="Delete" onclick="return confirm('Are you sure you want to delete this sale return?')">❌</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="empty-message">No sale returns found</td>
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
                            <input type="date" name="return_date" value="<?php echo htmlspecialchars($isDetail ? ($detailReturn['return_date'] ?? '') : $today); ?>" <?php echo $isDetail ? 'readonly' : 'required'; ?> style="background: <?php echo $isDetail ? '#f8f9fa' : 'white'; ?>;">
                        </div>
                        <div class="form-group">
                            <label>Return No :</label>
                            <input type="text" name="return_no" value="<?php echo htmlspecialchars($isDetail ? ($detailReturn['return_no'] ?? '') : $returnNo); ?>" readonly style="background: #f8f9fa;">
                        </div>
                        <div class="form-group">
                            <label>Return Type :</label>
                            <?php if ($isDetail): ?>
                                <input type="text" value="<?php echo htmlspecialchars($detailReturn['sale_type'] ?? ''); ?>" readonly style="background: #f8f9fa;">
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
                                <input type="text" value="<?php echo htmlspecialchars(($detailReturn['first_name'] ?? '') . ' ' . ($detailReturn['last_name'] ?? '')); ?>" readonly style="background: #f8f9fa;">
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
                    </div>
                </div>

                <hr class="form-divider">

                <div class="items-section">
                    <h3>Items</h3>
                    <div id="itemsContainer">
                        <?php if ($isDetail): ?>
                            <?php for ($i = 0; $i < $detailItemCount; $i++): ?>
                                <?php $item = $detailReturnItems[$i] ?? []; ?>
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
                                        <label>IMEI :</label>
                                        <input type="text" value="<?php echo htmlspecialchars($item['imei'] ?? '—'); ?>" readonly style="background: #f8f9fa;">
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
                                                     data-sale-rate="<?php echo $item['sale_rate'] ?? 0; ?>"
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
                                    <label>Sale Rate :</label>
                                    <input type="number" step="0.01" class="sale-rate-input" name="sale_rate[]" data-row="0" value="" min="0" placeholder="Rate">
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
                                    <label>IMEI (sold to customer) :</label>
                                    <div class="searchable-dropdown">
                                        <input type="text" class="dropdown-input imei-input" name="imei[]" placeholder="Search IMEI..." autocomplete="off" data-row="0">
                                        <div class="dropdown-options imei-options" data-row="0">
                                            <div class="dropdown-option" data-value="">Select customer & item first</div>
                                        </div>
                                    </div>
                                    <small class="imei-hint" style="color:#64748b;font-size:0.75rem;">Pick IMEI from this customer&apos;s sales</small>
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
                        <span>Total Amount:</span>
                        <span class="total-amount"><?php echo $isDetail ? 'PKR ' . number_format($detailReturn['total_amount'] ?? 0, 2) : 'PKR 0.00'; ?></span>
                    </div>
                </div>

                <?php if ($isDetail): ?>
                    <div class="form-group">
                        <label>Notes :</label>
                        <textarea rows="3" readonly style="background: #f8f9fa;"><?php echo htmlspecialchars($detailReturn['notes'] ?? ''); ?></textarea>
                    </div>
                <?php else:
                    $notesFieldValue = $defaultSaleReturnNotes;
                    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['notes']) && !isset($_POST['save_default_sale_return_notes']) && !isset($_POST['clear_default_sale_return_notes'])) {
                        $notesFieldValue = trim($_POST['notes']);
                    }
                ?>
                    <div class="form-group notes-field-group">
                        <label>Customer note <span class="field-hint">(printed on receipt for the buyer)</span></label>
                        <p class="notes-help">Write once, click <strong>Set default note</strong> below — <em>no return needed</em>. Every new return will show this text.</p>
                        <textarea name="notes" id="saleReturnNotes" rows="3" placeholder="Return processed as per shop policy."><?php echo htmlspecialchars($notesFieldValue); ?></textarea>
                        <div class="notes-default-row">
                            <button type="submit" name="save_default_sale_return_notes" value="1" class="btn-save-default" formnovalidate>Set default note (no return needed)</button>
                            <?php if ($defaultSaleReturnNotes !== ''): ?>
                                <span class="default-note-status">Default note is set</span>
                                <button type="submit" name="clear_default_sale_return_notes" value="1" class="btn-clear-default" formnovalidate>Clear default</button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="button-group">
                    <?php if (!$isDetail): ?>
                        <button type="submit" class="btn btn-primary">Save Return</button>
                    <?php elseif ($isDetail && !empty($detailReturn['id'])): ?>
                        <a href="?view=receipt&id=<?php echo (int)$detailReturn['id']; ?>" class="btn btn-primary" style="text-decoration:none;display:inline-flex;align-items:center;">🖨️ Print Receipt</a>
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

    .repair-notice {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        background: #fffbeb;
        border: 1px solid #fcd34d;
        border-left: 5px solid #f59e0b;
        padding: 1rem 1.25rem;
        border-radius: 14px;
        margin-bottom: 1rem;
    }

    .repair-notice-text {
        color: #92400e;
        font-size: 0.95rem;
        line-height: 1.5;
        flex: 1;
        min-width: 220px;
    }

    .btn-repair {
        padding: 0.75rem 1.25rem;
        background: linear-gradient(135deg, #d97706 0%, #f59e0b 100%);
        color: white;
        border: none;
        border-radius: 10px;
        font-weight: 700;
        cursor: pointer;
        white-space: nowrap;
    }

    .btn-repair:hover {
        filter: brightness(1.05);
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

    .sale-form-container {
        background: white;
        padding: 1.25rem;
        border-radius: 24px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.08), 0 1px 2px rgba(0,0,0,0.06);
        max-width: 1500px;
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

    .customer-balance-box {
        padding: 0.75rem 1rem;
        background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
        border: 1px solid #f59e0b;
        border-radius: 12px;
        font-size: 1.05rem;
        color: #92400e;
    }
    .customer-balance-group label { color: #b45309; }
    .items-section,
    #itemsContainer { overflow: visible; }

    .items-section h3::before {
        content: '📦';
        font-size: 1.4rem;
    }

    .item-row {
        display: grid;
        grid-template-columns: 2fr 1fr 0.75fr 0.75fr 1.35fr 1fr auto;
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
        font-size: 1.3rem;
        font-weight: 700;
        color: rgba(255,255,255,0.95);
    }

    .total-amount {
        color: white;
        font-size: 2rem;
        background: rgba(255,255,255,0.15);
        padding: 0.75rem 1.75rem;
        border-radius: 14px;
        backdrop-filter: blur(10px);
        font-weight: 800;
        letter-spacing: 0.5px;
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

        .sale-form-container {
            padding: 1rem;
        }

        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            max-width: 100%;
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
const basePath = <?php echo json_encode(BASE_PATH); ?>;

function escapeHtml(text) {
    const d = document.createElement('div');
    d.textContent = text == null ? '' : String(text);
    return d.innerHTML;
}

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
            options.classList.add('show');
        });

        input.addEventListener('input', function() {
            const search = this.value.toLowerCase();
            allOptions.forEach(option => {
                const text = option.textContent.toLowerCase();
                option.style.display = text.includes(search) ? 'block' : 'none';
            });
            options.classList.add('show');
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
                refreshAllImeiRows();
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
        const returnForm = document.querySelector('.sale-form-container form');
        if (returnForm) {
            returnForm.addEventListener('submit', function() {
                document.querySelectorAll('.imei-input').forEach(inp => {
                    if (inp.dataset.imeiValue) {
                        inp.value = inp.dataset.imeiValue;
                    }
                });
            });
        }
    }
});

function refreshAllImeiRows() {
    document.querySelectorAll('#itemsContainer .item-row').forEach(row => {
        const rowNum = row.getAttribute('data-row');
        if (rowNum !== null) {
            loadImeiOptions(parseInt(rowNum, 10));
        }
    });
}

async function loadImeiOptions(rowNum) {
    const customerId = document.getElementById('customer_id')?.value;
    const container = document.getElementById('itemsContainer');
    const row = container?.querySelector(`.item-row[data-row="${rowNum}"]`);
    if (!row) return;

    const itemId = row.querySelector('.item-id')?.value;
    const imeiOptions = row.querySelector('.imei-options');
    const imeiInput = row.querySelector('.imei-input');
    if (!imeiOptions || !imeiInput) return;

    imeiInput.value = '';

    if (!customerId || !itemId) {
        imeiOptions.innerHTML = '<div class="dropdown-option" data-value="">Select customer & item first</div>';
        setupImeiDropdown(rowNum);
        return;
    }

    imeiOptions.innerHTML = '<div class="dropdown-option" data-value="">Loading IMEIs...</div>';

    try {
        const res = await fetch(basePath + '/settings/api-return-imeis.php?customer_id=' + encodeURIComponent(customerId) + '&item_id=' + encodeURIComponent(itemId));
        const data = await res.json();
        const list = data.imeis || [];

        if (list.length === 0) {
            imeiOptions.innerHTML = '<div class="dropdown-option" data-value="">No IMEI on file — type manually if needed</div>';
        } else {
            let html = '<div class="dropdown-option" data-value="">— Select IMEI (optional) —</div>';
            list.forEach(entry => {
                const label = entry.imei + ' — ' + (entry.bill_no || '') + ' (' + (entry.sale_date || '') + ')';
                html += '<div class="dropdown-option" data-value="' + escapeHtml(entry.imei) + '" data-sale-rate="' + entry.sale_rate + '" data-label="' + escapeHtml(label) + '">' + escapeHtml(label) + '</div>';
            });
            imeiOptions.innerHTML = html;
        }
        setupImeiDropdown(rowNum);
    } catch (err) {
        imeiOptions.innerHTML = '<div class="dropdown-option" data-value="">Could not load IMEIs</div>';
        setupImeiDropdown(rowNum);
    }
}

function setupImeiDropdown(rowNum) {
    const row = document.getElementById('itemsContainer')?.querySelector(`.item-row[data-row="${rowNum}"]`);
    if (!row) return;

    const imeiInput = row.querySelector('.imei-input');
    const imeiOptions = row.querySelector('.imei-options');
    if (!imeiInput || !imeiOptions) return;

    if (imeiInput.dataset.imeiBound === '1') {
        return;
    }
    imeiInput.dataset.imeiBound = '1';

    imeiInput.addEventListener('click', function(e) {
        e.stopPropagation();
        document.querySelectorAll('.dropdown-options').forEach(o => {
            if (o !== imeiOptions) o.classList.remove('show');
        });
        imeiOptions.classList.add('show');
    });

    imeiInput.addEventListener('focus', function() {
        document.querySelectorAll('.dropdown-options').forEach(o => {
            if (o !== imeiOptions) o.classList.remove('show');
        });
        imeiOptions.classList.add('show');
    });

    imeiInput.addEventListener('input', function() {
        const search = this.value.toLowerCase();
        imeiOptions.querySelectorAll('.dropdown-option').forEach(option => {
            const text = option.textContent.toLowerCase();
            option.style.display = text.includes(search) ? 'block' : 'none';
        });
        imeiOptions.classList.add('show');
    });

    imeiOptions.addEventListener('click', function(e) {
        const option = e.target.closest('.dropdown-option');
        if (!option || !row.contains(option)) return;
        e.stopPropagation();
        const val = option.getAttribute('data-value') || '';
        imeiInput.value = val;
        if (val) {
            imeiInput.dataset.imeiValue = val;
            const saleRateInput = row.querySelector('.sale-rate-input');
            const quantityInput = row.querySelector('.quantity-input');
            const rate = parseFloat(option.getAttribute('data-sale-rate') || 0);
            if (saleRateInput && rate > 0) {
                saleRateInput.value = rate;
            }
            if (quantityInput) {
                quantityInput.value = '1';
            }
            calculateRowTotal(rowNum);
        } else {
            delete imeiInput.dataset.imeiValue;
        }
        imeiOptions.classList.remove('show');
    });
}

function setupItemRow(rowNum) {
    const container = document.getElementById('itemsContainer');
    const row = container.querySelector(`.item-row[data-row="${rowNum}"]`);
    if (!row || row.dataset.itemInit === '1') return;
    row.dataset.itemInit = '1';

    const itemInput = row.querySelector('.item-input');
    const itemOptions = row.querySelector('.item-options');
    const itemIdInput = row.querySelector('.item-id');
    const saleRateInput = row.querySelector('.sale-rate-input');
    const stockInput = row.querySelector('.stock-input');
    const quantityInput = row.querySelector('.quantity-input');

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
                if (stockInput) {
                    stockInput.value = this.getAttribute('data-stock') || 0;
                }
                if (quantityInput) {
                    quantityInput.value = '1';
                }
                itemOptions.classList.remove('show');
                loadImeiOptions(rowNum);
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

    setupImeiDropdown(rowNum);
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
    let total = 0;

    rows.forEach(row => {
        const itemTotal = parseFloat(row.querySelector('.item-total').value) || 0;
        total += itemTotal;
    });

    document.querySelector('.total-amount').textContent = 'PKR ' + total.toFixed(2);
}

function addItemRow() {
    rowCount++;
    const container = document.getElementById('itemsContainer');
    const templateRow = container.querySelector('.item-row[data-row="0"]');
    const newRow = templateRow.cloneNode(true);

    newRow.setAttribute('data-row', rowCount);
    delete newRow.dataset.itemInit;
    newRow.querySelectorAll('.imei-input').forEach(inp => {
        delete inp.dataset.imeiBound;
    });

    newRow.querySelectorAll('[data-row]').forEach(el => {
        el.setAttribute('data-row', rowCount);
    });

    newRow.querySelectorAll('input').forEach(input => {
        if (input.classList.contains('sale-rate-input')) {
            input.value = '';
        } else if (input.classList.contains('quantity-input') || input.classList.contains('stock-input')) {
            input.value = '0';
        } else if (input.type !== 'hidden') {
            input.value = '';
        } else {
            input.value = '';
        }
    });

    const imeiOpts = newRow.querySelector('.imei-options');
    if (imeiOpts) {
        imeiOpts.innerHTML = '<div class="dropdown-option" data-value="">Select customer & item first</div>';
    }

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