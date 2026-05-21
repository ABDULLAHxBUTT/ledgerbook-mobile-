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

require_once __DIR__ . '/../includes/purchase-receipt.php';

$receiptDoc = null;
$receiptCompany = [];
if ($isReceipt && isset($_GET['id'])) {
    $receiptDoc = ledgerbook_load_purchase_receipt($pdo, $_GET['id'], 'purchase');
    if (!$receiptDoc) {
        $error = 'Purchase receipt not found.';
        $view = 'list';
        $isReceipt = false;
    } else {
        $receiptCompany = ledgerbook_get_company($pdo);
    }
}
$detailPurchase = null;
$detailPurchaseItems = [];
$detailItemCount = 1;

if ($isDetail && isset($_GET['id'])) {
    $purchaseId = $_GET['id'];
    try {
        $stmt = $pdo->prepare("SELECT p.*, s.person as supplier_name FROM purchases p LEFT JOIN suppliers s ON p.supplier_id = s.id WHERE p.id = ?");
        $stmt->execute([$purchaseId]);
        $detailPurchase = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($detailPurchase) {
            $stmt = $pdo->prepare("SELECT pi.*, i.name as item_name FROM purchase_items pi LEFT JOIN items i ON pi.item_id = i.id WHERE pi.purchase_id = ?");
            $stmt->execute([$purchaseId]);
            $detailPurchaseItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $detailItemCount = count($detailPurchaseItems);
        }
    } catch(PDOException $e) {
        $error = 'Error: ' . $e->getMessage();
    }
}

$suppliers = [];
try {
    $stmt = $pdo->query("SELECT * FROM suppliers WHERE status = 'ACTIVE' ORDER BY id ASC");
    $suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
}

$items = [];
try {
    $stmt = $pdo->query("SELECT * FROM items WHERE status = 'ACTIVE' ORDER BY id ASC");
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
}

try {
    $stmt = $pdo->query("SELECT MAX(id) as max_id FROM purchases");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $nextBillNo = $result['max_id'] ? $result['max_id'] + 1 : 1;
    $billNo = 'PUR-' . str_pad($nextBillNo, 6, '0', STR_PAD_LEFT);
} catch(PDOException $e) {
    $billNo = 'PUR-000001';
}

$today = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['delete_purchase'])) {
    $bill_no = trim($_POST['bill_no']);
    $purchase_date = trim($_POST['purchase_date']);
    $supplier_id = !empty($_POST['supplier_id']) ? $_POST['supplier_id'] : NULL;
    
    $item_ids = $_POST['item_id'] ?? [];
    $purchase_rates = $_POST['purchase_rate'] ?? [];
    $quantities = $_POST['quantity'] ?? [];
    
    $total_amount = 0;
    $valid_items = [];
    
    for ($i = 0; $i < count($item_ids); $i++) {
        if (!empty($item_ids[$i]) && !empty($quantities[$i]) && $quantities[$i] > 0) {
            $item_total = $purchase_rates[$i] * $quantities[$i];
            $total_amount += $item_total;
            $stmtRate = $pdo->prepare("SELECT sale_rate FROM items WHERE id = ? LIMIT 1");
            $stmtRate->execute([$item_ids[$i]]);
            $itemSaleRate = (float)($stmtRate->fetchColumn() ?: 0);
            $valid_items[] = [
                'item_id' => $item_ids[$i],
                'purchase_rate' => $purchase_rates[$i],
                'sale_rate' => $itemSaleRate,
                'quantity' => $quantities[$i],
                'total' => $item_total
            ];
        }
    }
    
    if (empty($valid_items)) {
        $error = 'Please add at least one item with quantity';
    } else {
        try {
            $pdo->beginTransaction();
            
            $stmt = $pdo->prepare("INSERT INTO purchases (bill_no, purchase_date, supplier_id, total_amount, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())");
            $stmt->execute([$bill_no, $purchase_date, $supplier_id, $total_amount]);
            $purchase_id = $pdo->lastInsertId();
            
            foreach ($valid_items as $item) {
                $stmt = $pdo->prepare("INSERT INTO purchase_items (purchase_id, item_id, purchase_rate, sale_rate, quantity, total, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
                $stmt->execute([$purchase_id, $item['item_id'], $item['purchase_rate'], $item['sale_rate'], $item['quantity'], $item['total']]);
                
                $stmt = $pdo->prepare("UPDATE items SET purchase_rate = ?, stock = stock + ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$item['purchase_rate'], $item['quantity'], $item['item_id']]);
            }
            
            if ($total_amount > 0) {
                $stockAccountId = null;
                $stmt = $pdo->prepare("SELECT id, name, balance FROM chart_of_accounts WHERE code = ? LIMIT 1");
                $stmt->execute(['1200']);
                $stockAccount = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($stockAccount) {
                    $stockAccountId = $stockAccount['id'];
                } else {
                    $stmt = $pdo->prepare("INSERT INTO chart_of_accounts (code, name, type, balance, parent_id, status, created_at, updated_at) VALUES (?, ?, 'ASSET', 0, NULL, 'ACTIVE', NOW(), NOW())");
                    $stmt->execute(['1200', 'Inventory']);
                    $stockAccountId = $pdo->lastInsertId();
                }
                
                $supplierAccountId = null;
                if ($supplier_id) {
                    $stmt = $pdo->prepare("SELECT * FROM suppliers WHERE id = ? LIMIT 1");
                    $stmt->execute([$supplier_id]);
                    $supplier = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($supplier) {
                        $stmt = $pdo->prepare("SELECT id, code, name, balance FROM chart_of_accounts WHERE code = ? LIMIT 1");
                        $supplierCode = '2' . str_pad($supplier['id'], 4, '0', STR_PAD_LEFT);
                        $stmt->execute([$supplierCode]);
                        $supplierAccount = $stmt->fetch(PDO::FETCH_ASSOC);
                        
                        if (!$supplierAccount) {
                            $supplierSubcatId = null;
                            $stmt = $pdo->prepare("SELECT id FROM subcategories WHERE name = ? LIMIT 1");
                            $stmt->execute(['Supplier']);
                            $supplierSubcat = $stmt->fetch(PDO::FETCH_ASSOC);
                            if ($supplierSubcat) {
                                $supplierSubcatId = $supplierSubcat['id'];
                            }
                            
                            $stmt = $pdo->prepare("INSERT INTO chart_of_accounts (code, name, type, balance, parent_id, status, created_at, updated_at) VALUES (?, ?, 'LIABILITY', 0, ?, 'ACTIVE', NOW(), NOW())");
                            $stmt->execute([$supplierCode, $supplier['person'], $supplierSubcatId]);
                            $supplierAccountId = $pdo->lastInsertId();
                        } else {
                            $supplierAccountId = $supplierAccount['id'];
                        }
                    }
                }
                
                if ($stockAccountId && $supplierAccountId) {
                    $transactionDate = $purchase_date;
                    $description = "Purchase - Bill No: $bill_no";
                    $createdBy = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : NULL;
                    
                    $stmt = $pdo->prepare("INSERT INTO transactions (transaction_date, description, debit_account_id, credit_account_id, amount, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
                    $stmt->execute([$transactionDate, $description, $stockAccountId, $supplierAccountId, $total_amount, $createdBy]);
                    
                    $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$total_amount, $stockAccountId]);
                    
                    $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$total_amount, $supplierAccountId]);
                }
            }
            
            $pdo->commit();
            header('Location: purchases.php?view=receipt&id=' . $purchase_id);
            exit;
            
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = 'Error: ' . $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_purchase'])) {
    $purchaseId = $_POST['purchase_id'];
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("SELECT * FROM purchase_items WHERE purchase_id = ?");
        $stmt->execute([$purchaseId]);
        $purchaseItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($purchaseItems as $item) {
            $stmt = $pdo->prepare("UPDATE items SET stock = stock - ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$item['quantity'], $item['item_id']]);
        }
        
        $stmt = $pdo->prepare("SELECT * FROM purchases WHERE id = ?");
        $stmt->execute([$purchaseId]);
        $purchase = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($purchase && $purchase['total_amount'] > 0) {
            $stockAccountId = null;
            $stmt = $pdo->prepare("SELECT id, name, balance FROM chart_of_accounts WHERE code = ? LIMIT 1");
            $stmt->execute(['1200']);
            $stockAccount = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($stockAccount) {
                $stockAccountId = $stockAccount['id'];
            }
            
            $supplierAccountId = null;
            if ($purchase['supplier_id']) {
                $stmt = $pdo->prepare("SELECT * FROM suppliers WHERE id = ? LIMIT 1");
                $stmt->execute([$purchase['supplier_id']]);
                $supplier = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($supplier) {
                    $stmt = $pdo->prepare("SELECT id, code, name, balance FROM chart_of_accounts WHERE code = ? LIMIT 1");
                    $supplierCode = '2' . str_pad($supplier['id'], 4, '0', STR_PAD_LEFT);
                    $stmt->execute([$supplierCode]);
                    $supplierAccount = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($supplierAccount) {
                        $supplierAccountId = $supplierAccount['id'];
                    }
                }
            }
            
            if ($stockAccountId && $supplierAccountId) {
                $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$purchase['total_amount'], $stockAccountId]);
                
                $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$purchase['total_amount'], $supplierAccountId]);
                
                $description = "Purchase - Bill No: " . $purchase['bill_no'];
                $stmt = $pdo->prepare("DELETE FROM transactions WHERE description LIKE ?");
                $stmt->execute(["%$description%"]);
            }
        }
        
        $stmt = $pdo->prepare("DELETE FROM purchase_items WHERE purchase_id = ?");
        $stmt->execute([$purchaseId]);
        
        $stmt = $pdo->prepare("DELETE FROM purchases WHERE id = ?");
        $stmt->execute([$purchaseId]);
        
        $pdo->commit();
        $success = 'Purchase deleted successfully!';
    } catch(PDOException $e) {
        $pdo->rollBack();
        $error = 'Error deleting purchase: ' . $e->getMessage();
    }
}

$purchases = [];
try {
    $stmt = $pdo->prepare("SELECT p.*, s.person as supplier_name FROM purchases p LEFT JOIN suppliers s ON p.supplier_id = s.id ORDER BY p.id DESC");
    $stmt->execute();
    $purchases = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($purchases as &$purchase) {
        $stmt = $pdo->prepare("SELECT pi.*, i.name as item_name FROM purchase_items pi LEFT JOIN items i ON pi.item_id = i.id WHERE pi.purchase_id = ?");
        $stmt->execute([$purchase['id']]);
        $purchase['items'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch(PDOException $e) {
    $error = 'Error: ' . $e->getMessage();
}

$pageTitle = 'Purchases';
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
        <span class="breadcrumb-current">Purchases</span>
    </div>

    <div class="view-toggle">
        <a href="?view=list" class="toggle-btn <?php echo $view == 'list' ? 'active' : ''; ?>">List</a>
        <?php if (!$isDetail && !$isReceipt): ?>
            <a href="?view=new" class="toggle-btn <?php echo $view == 'new' ? 'active' : ''; ?>">New Purchase</a>
        <?php endif; ?>
    </div>

    <?php if ($isReceipt && $receiptDoc): ?>
        <?php ledgerbook_render_purchase_receipt($receiptDoc, $receiptCompany, true, $pdo); ?>
    <?php elseif (!$isReceipt): ?>

    <?php if ($success): ?>
        <div class="success-message"><?php echo $success; ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error-message"><?php echo $error; ?></div>
    <?php endif; ?>

    <?php if ($view == 'list'): ?>
        <div class="purchases-table-container">
            <table class="purchases-table">
                <thead>
                    <tr>
                        <th>SR#</th>
                        <th>BILL NO</th>
                        <th>DATE</th>
                        <th>SUPPLIER</th>
                        <th>TOTAL AMOUNT</th>
                        <th>ITEMS</th>
                        <th>ACTION</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($purchases) > 0): ?>
                        <?php foreach ($purchases as $index => $purchase): ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td><?php echo htmlspecialchars($purchase['bill_no'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($purchase['purchase_date'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($purchase['supplier_name'] ?? ''); ?></td>
                                <td>PKR <?php echo number_format($purchase['total_amount'] ?? 0, 2); ?></td>
                                <td>
                                    <?php if (isset($purchase['items']) && count($purchase['items']) > 0): ?>
                                        <div style="font-size: 0.85rem;">
                                            <?php foreach ($purchase['items'] as $item): ?>
                                                <div style="margin-bottom: 0.25rem;">
                                                    <strong><?php echo htmlspecialchars($item['item_name']); ?></strong><br>
                                                    <span style="color: #666;">Qty: <?php echo $item['quantity']; ?> | Rate: PKR <?php echo number_format($item['purchase_rate'], 2); ?> | Total: PKR <?php echo number_format($item['total'], 2); ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="actions">
                                    <a href="?view=detail&id=<?php echo $purchase['id']; ?>" class="action-btn" title="View">👁️</a>
                                    <a href="?view=receipt&id=<?php echo $purchase['id']; ?>" class="action-btn" title="Print Receipt">🖨️</a>
                                    <form method="POST" action="" style="margin: 0; display: inline;">
                                        <input type="hidden" name="purchase_id" value="<?php echo $purchase['id']; ?>">
                                        <button type="submit" name="delete_purchase" class="action-btn delete" title="Delete" onclick="return confirm('Are you sure you want to delete this purchase?')">❌</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="empty-message">No purchases found</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="purchase-form-container">
            <form method="POST" action="" class="purchase-form" id="purchaseForm">
                <div class="form-section">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Date :</label>
                            <input type="date" name="purchase_date" value="<?php echo htmlspecialchars($isDetail ? ($detailPurchase['purchase_date'] ?? '') : $today); ?>" <?php echo $isDetail ? 'readonly' : 'required'; ?> style="background: <?php echo $isDetail ? '#f8f9fa' : 'white'; ?>;">
                        </div>
                        <div class="form-group">
                            <label>Bill No :</label>
                            <input type="text" name="bill_no" value="<?php echo htmlspecialchars($isDetail ? ($detailPurchase['bill_no'] ?? '') : $billNo); ?>" readonly style="background: #f8f9fa;">
                        </div>
                        <div class="form-group">
                            <label>Supplier Name :</label>
                            <?php if ($isDetail): ?>
                                <input type="text" value="<?php echo htmlspecialchars($detailPurchase['supplier_name'] ?? ''); ?>" readonly style="background: #f8f9fa;">
                            <?php else: ?>
                                <div class="searchable-dropdown">
                                    <input type="text" class="dropdown-input" id="supplier_input" name="supplier_display" placeholder="Search or select supplier..." autocomplete="off">
                                    <input type="hidden" id="supplier_id" name="supplier_id">
                                    <div class="dropdown-options" id="supplier_options">
                                        <div class="dropdown-option" data-value="">Select Supplier</div>
                                        <?php foreach ($suppliers as $s): ?>
                                            <div class="dropdown-option" data-value="<?php echo $s['id']; ?>" data-account="<?php echo htmlspecialchars($s['person'] ?? ''); ?>" data-person="<?php echo htmlspecialchars($s['person'] ?? ''); ?>">
                                                <?php echo htmlspecialchars($s['person'] ?? ''); ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label>Supplier Account :</label>
                            <input type="text" id="supplier_account" readonly style="background: #f8f9fa;" value="<?php echo htmlspecialchars($isDetail ? ($detailPurchase['supplier_name'] ?? '') : ''); ?>">
                        </div>
                    </div>
                </div>

                <hr class="form-divider">

                <div class="items-section">
                    <h3>Items</h3>
                    <div id="itemsContainer">
                        <?php if ($isDetail): ?>
                            <?php for ($i = 0; $i < $detailItemCount; $i++): ?>
                                <?php $item = $detailPurchaseItems[$i] ?? []; ?>
                                <div class="item-row" data-row="<?php echo $i; ?>">
                                    <div class="item-col">
                                        <label>Item :</label>
                                        <input type="text" value="<?php echo htmlspecialchars($item['item_name'] ?? ''); ?>" readonly style="background: #f8f9fa;">
                                    </div>
                                    <div class="item-col">
                                        <label>Purchase Rate :</label>
                                        <input type="text" value="<?php echo number_format($item['purchase_rate'] ?? 0, 2); ?>" readonly style="background: #f8f9fa;">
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
                                        <input type="text" class="dropdown-input item-input" placeholder="Select item..." data-row="0">
                                        <input type="hidden" class="item-id" name="item_id[]" data-row="0">
                                        <div class="dropdown-options item-options" data-row="0">
                                            <div class="dropdown-option" data-value="">Select Item</div>
                                            <?php foreach ($items as $item): ?>
                                                <div class="dropdown-option" data-value="<?php echo $item['id']; ?>" 
                                                     data-purchase-rate="<?php echo $item['purchase_rate'] ?? 0; ?>" 
                                                     data-name="<?php echo htmlspecialchars($item['name'] ?? ''); ?>">
                                                    <?php echo htmlspecialchars($item['name'] ?? ''); ?> - <?php echo htmlspecialchars($item['barcode'] ?? ''); ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="item-col">
                                    <label>Purchase Rate :</label>
                                    <input type="number" step="0.01" class="purchase-rate-input" name="purchase_rate[]" data-row="0" value="0" min="0">
                                </div>
                                <div class="item-col">
                                    <label>Quantity :</label>
                                    <input type="number" step="0.01" class="quantity-input" name="quantity[]" data-row="0" value="0" min="0">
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
                        <span class="total-amount"><?php echo $isDetail ? 'PKR ' . number_format($detailPurchase['total_amount'] ?? 0, 2) : 'PKR 0.00'; ?></span>
                    </div>
                </div>

                <div class="button-group">
                    <?php if (!$isDetail): ?>
                        <button type="submit" class="btn btn-primary">Save Purchase</button>
                    <?php elseif ($isDetail && !empty($detailPurchase['id'])): ?>
                        <a href="?view=receipt&id=<?php echo (int)$detailPurchase['id']; ?>" class="btn btn-primary" style="text-decoration:none;display:inline-flex;align-items:center;">🖨️ Print Receipt</a>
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

    .purchases-table-container {
        background: white;
        padding: 1rem;
        border-radius: 20px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.08), 0 1px 2px rgba(0,0,0,0.06);
        overflow-x: auto;
    }

    .purchases-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.925rem;
    }

    .purchases-table th,
    .purchases-table td {
        padding: 1rem 1.25rem;
        text-align: left;
    }

    .purchases-table th {
        background: #f8fafc;
        font-weight: 700;
        color: #475569;
        text-transform: uppercase;
        letter-spacing: 0.75px;
        font-size: 0.75rem;
        border-bottom: 2px solid #e2e8f0;
    }

    .purchases-table tr {
        border-bottom: 1px solid #f1f5f9;
        transition: background 0.15s ease;
    }

    .purchases-table tr:hover {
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

    .purchase-form-container {
        background: white;
        padding: 1.25rem;
        border-radius: 24px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.08), 0 1px 2px rgba(0,0,0,0.06);
        max-width: 1300px;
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

    .form-group input:focus,
    .form-group textarea:focus,
    .form-group select:focus {
        outline: none;
        border-color: #3b82f6;
        background: white;
        box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1);
    }

    .form-group textarea {
        resize: vertical;
        min-height: 100px;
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

    .item-row {
        display: grid;
        grid-template-columns: 2fr 1.2fr 1fr 1.2fr auto;
        gap: 1rem;
        margin-bottom: 1.25rem;
        align-items: end;
        padding: 0.875rem;
        background: #f8fafc;
        border-radius: 16px;
        border: 1px solid #f1f5f9;
        transition: all 0.2s ease;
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
        z-index: 1000;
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

        .purchases-table-container {
            padding: 1rem;
        }

        .purchases-table {
            font-size: 0.85rem;
        }

        .purchases-table th,
        .purchases-table td {
            padding: 0.75rem;
        }

        .purchase-form-container {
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

document.addEventListener('DOMContentLoaded', function() {
    function initSupplierDropdown() {
        const input = document.getElementById('supplier_input');
        const options = document.getElementById('supplier_options');
        const hidden = document.getElementById('supplier_id');
        const account = document.getElementById('supplier_account');
        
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
                if (account) {
                    account.value = this.getAttribute('data-account') || '';
                }
                options.classList.remove('show');
            });
        });
    }
    
    if (!isDetail) {
        initSupplierDropdown();
    }
    
    document.addEventListener('click', function() {
        document.querySelectorAll('.dropdown-options').forEach(o => o.classList.remove('show'));
    });
    
    if (!isDetail) {
        setupItemRow(0);
        calculateTotal();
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
    const quantityInput = row.querySelector('.quantity-input');
    const itemTotal = row.querySelector('.item-total');
    
    if (itemInput && itemOptions) {
        const allOptions = Array.from(itemOptions.querySelectorAll('.dropdown-option'));
        
        itemInput.addEventListener('click', function(e) {
            e.stopPropagation();
            document.querySelectorAll('.dropdown-options').forEach(o => {
                if (o !== itemOptions) o.classList.remove('show');
            });
            itemOptions.classList.toggle('show');
        });
        
        itemInput.addEventListener('input', function() {
            const search = this.value.toLowerCase();
            allOptions.forEach(option => {
                const text = option.textContent.toLowerCase();
                option.style.display = text.includes(search) ? 'block' : 'none';
            });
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
                itemOptions.classList.remove('show');
                calculateRowTotal(rowNum);
            });
        });
    }
    
    if (purchaseRateInput) {
        purchaseRateInput.addEventListener('input', function() {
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
    
    const purchaseRate = parseFloat(row.querySelector('.purchase-rate-input').value) || 0;
    const quantity = parseFloat(row.querySelector('.quantity-input').value) || 0;
    const total = purchaseRate * quantity;
    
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
    
    newRow.querySelectorAll('input').forEach(input => {
        const dataRow = input.getAttribute('data-row');
        if (dataRow !== null) {
            input.setAttribute('data-row', rowCount);
        }
        input.value = input.type === 'hidden' ? '' : (input.classList.contains('purchase-rate-input') || input.classList.contains('quantity-input') ? '0' : '');
    });
    
    newRow.querySelectorAll('.item-input').forEach(input => {
        input.setAttribute('data-row', rowCount);
        input.value = '';
    });
    
    newRow.querySelectorAll('.item-id').forEach(input => {
        input.setAttribute('data-row', rowCount);
        input.value = '';
    });
    
    newRow.querySelectorAll('.purchase-rate-input').forEach(input => {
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