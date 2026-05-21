<?php
session_start();
require '../config.php';
require_once '../includes/permissions.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

requirePermission('customers');

require_once __DIR__ . '/../includes/customer-payment-voucher.php';
require_once __DIR__ . '/../includes/sale-receipt.php';
require_once __DIR__ . '/../includes/voucher-party-search.php';
ledgerbook_ensure_customer_payment_vouchers_table($pdo);

$success = '';
$error = '';
$view = isset($_GET['view']) ? $_GET['view'] : 'list';
$isReceipt = ($view === 'receipt');
$isNew = ($view === 'new');

$receiptVoucher = null;
$receiptCompany = [];
if ($isReceipt && isset($_GET['id'])) {
    $receiptVoucher = ledgerbook_load_customer_payment_voucher($pdo, $_GET['id']);
    if (!$receiptVoucher) {
        $error = 'Voucher not found.';
        $view = 'list';
        $isReceipt = false;
    } else {
        $receiptCompany = ledgerbook_get_company_for_sale($pdo);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_voucher'])) {
    $deleteId = (int) ($_POST['voucher_id'] ?? 0);
    try {
        ledgerbook_delete_customer_payment_voucher($pdo, $deleteId);
        $_SESSION['cpv_success'] = 'Voucher deleted and accounts reversed.';
        header('Location: customer-payment-receipt.php?view=list');
        exit;
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
        $view = 'list';
    } catch (PDOException $e) {
        $error = 'Delete failed: ' . $e->getMessage();
        $view = 'list';
    }
}

if (isset($_SESSION['cpv_success'])) {
    $success = $_SESSION['cpv_success'];
    unset($_SESSION['cpv_success']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_voucher'])) {
    try {
        $voucherId = ledgerbook_save_customer_payment_voucher($pdo, [
            'entry_type' => $_POST['entry_type'] ?? 'RECEIPT',
            'payment_account_id' => $_POST['payment_account_id'] ?? 0,
            'payment_method' => $_POST['payment_method'] ?? 'CASH',
            'customer_id' => $_POST['customer_id'] ?? 0,
            'supplier_id' => $_POST['supplier_id'] ?? 0,
            'sale_id' => $_POST['sale_id'] ?? 0,
            'purchase_id' => $_POST['purchase_id'] ?? 0,
            'amount' => $_POST['amount'] ?? 0,
            'voucher_date' => $_POST['voucher_date'] ?? date('Y-m-d'),
            'notes' => $_POST['notes'] ?? '',
            'created_by' => $_SESSION['user_id'] ?? null,
        ]);
        header('Location: customer-payment-receipt.php?view=receipt&id=' . (int) $voucherId);
        exit;
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
        $view = 'new';
        $isNew = true;
    } catch (PDOException $e) {
        $error = 'Error: ' . $e->getMessage();
        $view = 'new';
        $isNew = true;
    }
}

$customers = [];
try {
    $stmt = $pdo->query("
        SELECT c.id, c.title, c.first_name, c.last_name,
               COALESCE(coa.balance, 0) AS account_balance
        FROM customers c
        LEFT JOIN chart_of_accounts coa
          ON coa.code = CONCAT('1', LPAD(c.id, 4, '0')) AND coa.type = 'ASSET'
        WHERE c.status = 'ACTIVE'
        ORDER BY c.first_name ASC, c.last_name ASC
    ");
    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = $error ?: ('Error loading customers: ' . $e->getMessage());
}

$suppliers = [];
try {
    $stmt = $pdo->query("
        SELECT s.id, s.person, s.title,
               COALESCE(coa.balance, 0) AS account_balance
        FROM suppliers s
        LEFT JOIN chart_of_accounts coa
          ON coa.code = CONCAT('2', LPAD(s.id, 4, '0')) AND coa.type = 'LIABILITY'
        WHERE s.status = 'ACTIVE'
        ORDER BY s.person ASC
    ");
    $suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = $error ?: ('Error loading suppliers: ' . $e->getMessage());
}

$voucherList = [];
if ($view === 'list') {
    try {
        $stmt = $pdo->query("
            SELECT v.*,
                   c.title, c.first_name, c.last_name,
                   s.bill_no AS sale_bill_no,
                   sup.person AS supplier_person, sup.title AS supplier_title,
                   p.bill_no AS purchase_bill_no
            FROM customer_payment_vouchers v
            LEFT JOIN customers c ON v.customer_id = c.id
            LEFT JOIN sales s ON v.sale_id = s.id
            LEFT JOIN suppliers sup ON v.supplier_id = sup.id
            LEFT JOIN purchases p ON v.purchase_id = p.id
            ORDER BY v.voucher_date DESC, v.id DESC
            LIMIT 200
        ");
        $voucherList = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $error = $error ?: $e->getMessage();
    }
}

$today = date('Y-m-d');
$paymentAccounts = ledgerbook_fetch_voucher_cash_bank_accounts($pdo);
$pageTitle = 'Customer Payment & Receipt';
require '../includes/header.php';
if ($isNew) {
    ledgerbook_voucher_account_search_styles();
}
?>

<?php require '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="breadcrumb">
        <a href="<?php echo BASE_PATH; ?>/settings.php" class="breadcrumb-link"><span class="breadcrumb-icon">⚙️</span> Settings</a>
        <span class="breadcrumb-separator">›</span>
        <span class="breadcrumb-current">Customer Payment & Receipt</span>
    </div>

    <div class="view-toggle">
        <a href="?view=list" class="toggle-btn <?php echo $view === 'list' ? 'active' : ''; ?>">History</a>
        <?php if (!$isReceipt): ?>
            <a href="?view=new" class="toggle-btn <?php echo $isNew ? 'active' : ''; ?>">New Entry</a>
        <?php endif; ?>
    </div>

    <?php if ($success): ?>
        <div class="alert success"><?php echo htmlspecialchars($success); ?></div>
    <?php endif; ?>
    <?php if ($error && !$isReceipt): ?>
        <div class="alert error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if ($isReceipt && $receiptVoucher): ?>
        <?php ledgerbook_render_customer_payment_voucher($receiptVoucher, $receiptCompany, true); ?>

    <?php elseif ($isNew): ?>
        <div class="page-card">
            <h1>Customer Payment & Receipt</h1>
            <p class="subtitle">Receipt: receive from customer against a credit sale bill. Supplier payment: pay supplier against a purchase bill. Debit/Credit in system only — not on print.</p>

            <form method="POST" class="cpv-form" id="cpvForm">
                <input type="hidden" name="save_voucher" value="1">

                <div class="form-row cpv-top-cards">
                    <div class="form-group">
                        <label>Entry type</label>
                        <div class="radio-row">
                            <label class="radio-pill">
                                <input type="radio" name="entry_type" value="RECEIPT" checked>
                                <span class="radio-text-long">Receipt — receive from customer</span>
                                <span class="radio-text-short">Receipt (customer)</span>
                            </label>
                            <label class="radio-pill">
                                <input type="radio" name="entry_type" value="SUPPLIER_PAYMENT">
                                <span class="radio-text-long">Payment — pay to supplier</span>
                                <span class="radio-text-short">Payment (supplier)</span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="accounting-box" id="accountingBox">
                    <p class="accounting-hint">Debit / Credit (system only — not shown on printed voucher)</p>
                    <div class="accounting-cols">
                        <div class="acc-col acc-debit">
                            <span class="acc-side-label">Debit</span>
                            <div id="debitSlot" class="acc-slot"></div>
                        </div>
                        <div class="acc-col acc-credit">
                            <span class="acc-side-label">Credit</span>
                            <div id="creditSlot" class="acc-slot"></div>
                        </div>
                    </div>
                    <select name="payment_account_id" id="payment_account_id" class="acc-select-source">
                        <?php foreach ($paymentAccounts as $acc): ?>
                            <option value="<?php echo (int) $acc['id']; ?>" data-code="<?php echo htmlspecialchars($acc['code']); ?>">
                                <?php echo htmlspecialchars($acc['code'] . ' - ' . $acc['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div id="partyAccountDisplay" class="acc-readonly" style="display:none;"></div>
                </div>

                <div class="form-row two-col cpv-party-date-row">
                    <div id="customerSection" class="form-group">
                        <?php ledgerbook_render_voucher_party_search_field('Customer', 'customer', 'customer_id'); ?>
                    </div>
                    <div id="supplierSection" class="form-group" style="display:none;">
                        <?php ledgerbook_render_voucher_party_search_field('Supplier', 'supplier', 'supplier_id'); ?>
                    </div>
                    <div class="form-group cpv-date-group">
                        <label>Date</label>
                        <input type="date" name="voucher_date" value="<?php echo htmlspecialchars($today); ?>" required>
                    </div>
                </div>

                <div class="balance-preview customer-total-box" id="partyTotalBox" style="display:none;">
                    <span id="partyTotalLabel">Customer total balance (all bills):</span>
                    <strong id="partyTotalAmt">PKR 0.00</strong>
                </div>

                <div class="form-row" id="customerBillRow">
                    <div class="form-group">
                        <label>Sale invoice (bill) — credit sales with balance due</label>
                        <select name="sale_id" id="sale_id" disabled>
                            <option value="">Select customer first</option>
                        </select>
                        <p class="field-hint" id="saleHint">Only credit sale bills with balance due. Fully returned bills are hidden (sale returns stay in Sale Returns).</p>
                    </div>
                </div>

                <div class="form-row" id="supplierBillRow" style="display:none;">
                    <div class="form-group">
                        <label>Purchase bill — unpaid bills with balance due</label>
                        <select name="purchase_id" id="purchase_id" disabled>
                            <option value="">Select supplier first</option>
                        </select>
                        <p class="field-hint" id="purchaseHint">Purchase bills with balance due only. Purchase returns are not listed — they reduce the bill balance (use Purchase Returns module).</p>
                    </div>
                </div>

                <div class="invoice-detail-card" id="invoiceDetailBox" style="display:none;">
                    <h3 class="detail-title">Selected invoice</h3>
                    <div class="detail-grid" id="invoiceDetailGrid"></div>
                    <p class="detail-due">Due on this bill: <strong id="invoicePreviewAmt">PKR 0.00</strong></p>
                </div>

                <div class="form-row two-col">
                    <div class="form-group">
                        <label>Amount (PKR)</label>
                        <input type="number" name="amount" id="amount" step="0.01" min="0.01" placeholder="0.00" required>
                    </div>
                    <div class="form-group">
                        <label>Notes (optional — not on voucher unless you want remarks)</label>
                        <input type="text" name="notes" placeholder="Optional remarks">
                    </div>
                </div>

                <div class="balance-preview customer-total-after" id="partyAfterBox" style="display:none;">
                    <span id="partyAfterLabel">Customer total balance after this payment:</span>
                    <strong id="partyAfterAmt">PKR 0.00</strong>
                </div>

                <div class="btn-row">
                    <button type="submit" class="btn-primary">Save & Print Voucher</button>
                    <a href="?view=list" class="btn-secondary">Cancel</a>
                </div>
            </form>
        </div>

    <?php else: ?>
        <div class="page-card">
            <h1>Customer Payment & Receipt History</h1>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Voucher No</th>
                            <th>Date</th>
                            <th>Type</th>
                            <th>Party</th>
                            <th>Bill No</th>
                            <th>Amount</th>
                            <th>Due Before</th>
                            <th>Due After</th>
                            <th>Total After</th>
                            <th>Via</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($voucherList)): ?>
                            <tr><td colspan="12" class="empty">No vouchers yet. Create a new entry.</td></tr>
                        <?php else: ?>
                            <?php foreach ($voucherList as $i => $v): ?>
                                <tr>
                                    <td><?php echo $i + 1; ?></td>
                                    <td><?php echo htmlspecialchars($v['voucher_no']); ?></td>
                                    <td><?php echo htmlspecialchars($v['voucher_date']); ?></td>
                                    <td>
                                        <?php
                                        $etype = strtoupper($v['entry_type'] ?? '');
                                        $pillClass = $etype === 'RECEIPT' ? 'pill-green' : 'pill-red';
                                        $etypeLabel = $etype === 'RECEIPT' ? 'Receipt' : ($etype === 'SUPPLIER_PAYMENT' ? 'Supplier Pay' : 'Payment');
                                        ?>
                                        <span class="pill <?php echo $pillClass; ?>"><?php echo $etypeLabel; ?></span>
                                    </td>
                                    <td><?php echo htmlspecialchars(ledgerbook_voucher_party_display_name($v)); ?></td>
                                    <td><?php echo htmlspecialchars($v['purchase_bill_no'] ?? $v['sale_bill_no'] ?? '—'); ?></td>
                                    <td>PKR <?php echo number_format((float) $v['amount'], 2); ?></td>
                                    <td>PKR <?php echo number_format((float) $v['old_balance'], 2); ?></td>
                                    <td>PKR <?php echo number_format((float) $v['new_balance'], 2); ?></td>
                                    <td>PKR <?php echo number_format((float) ($v['customer_new_balance'] ?? 0), 2); ?></td>
                                    <td><?php echo htmlspecialchars($v['payment_method']); ?></td>
                                    <td class="action-cell">
                                        <a href="?view=receipt&id=<?php echo (int) $v['id']; ?>" title="Print">🖨️</a>
                                        <?php if (!empty($v['supplier_id'])): ?>
                                            <a href="supplier-ledger.php?id=<?php echo (int) $v['supplier_id']; ?>" title="Ledger">📒</a>
                                        <?php else: ?>
                                            <a href="customer-ledger.php?id=<?php echo (int) $v['customer_id']; ?>" title="Ledger">📒</a>
                                        <?php endif; ?>
                                        <form method="POST" class="inline-delete-form" onsubmit="return confirm('Delete <?php echo htmlspecialchars($v['voucher_no']); ?>? Accounts will be reversed.');">
                                            <input type="hidden" name="delete_voucher" value="1">
                                            <input type="hidden" name="voucher_id" value="<?php echo (int) $v['id']; ?>">
                                            <button type="submit" class="btn-delete-inline" title="Delete & reverse">❌</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<style>
    .main-content { padding: 70px 1.25rem 2rem; min-height: 100vh; background: #f1f5f9; }
    .breadcrumb { display: flex; align-items: center; gap: 0.5rem; margin-bottom: 1rem; flex-wrap: wrap; font-size: 0.9rem; }
    .breadcrumb-link { color: #3b82f6; text-decoration: none; font-weight: 600; }
    .breadcrumb-current { color: #64748b; font-weight: 600; }
    .view-toggle { display: flex; gap: 0.75rem; margin-bottom: 1rem; justify-content: flex-end; flex-wrap: wrap; }
    .toggle-btn { padding: 0.75rem 2rem; border: 2px solid #e2e8f0; background: white; color: #64748b; text-decoration: none; border-radius: 12px; font-weight: 600; }
    .toggle-btn.active { background: linear-gradient(135deg, #1e40af, #3b82f6); color: white; border-color: transparent; }
    .alert { padding: 1rem; border-radius: 10px; margin-bottom: 1rem; }
    .alert.success { background: #dcfce7; color: #166534; }
    .alert.error { background: #fef2f2; color: #b91c1c; }
    .page-card { background: white; border-radius: 16px; padding: 1.5rem; box-shadow: 0 1px 3px rgba(0,0,0,0.08); }
    .page-card h1 { margin: 0 0 0.5rem; font-size: 1.5rem; }
    .subtitle { color: #64748b; margin: 0 0 1.5rem; font-size: 0.9rem; line-height: 1.45; }
    .form-row { margin-bottom: 1rem; }
    .two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
    @media (max-width: 700px) { .two-col { grid-template-columns: 1fr; } }
    .form-group label { display: block; font-weight: 600; font-size: 0.85rem; color: #334155; margin-bottom: 0.4rem; }
    .form-group input, .form-group select { width: 100%; padding: 0.65rem 0.75rem; border: 2px solid #e2e8f0; border-radius: 10px; font-size: 0.95rem; }
    /* Top section: entry type + debit/credit — always 2 cards in one row */
    .cpv-top-cards .radio-row,
    .accounting-cols {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 0.5rem;
    }
    .radio-pill {
        display: flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.55rem 0.5rem;
        background: #f8fafc;
        border: 2px solid #e2e8f0;
        border-radius: 10px;
        cursor: pointer;
        font-size: 0.8rem;
        line-height: 1.25;
        min-width: 0;
    }
    .radio-pill input { flex-shrink: 0; margin: 0; }
    .radio-pill:has(input:checked) { border-color: #3b82f6; background: #eff6ff; }
    .radio-text-short { display: none; }
    .accounting-box {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 0.75rem 0.85rem;
        margin-bottom: 1rem;
    }
    .accounting-hint { margin: 0 0 0.5rem; font-size: 0.75rem; color: #64748b; font-weight: 600; }
    .acc-side-label {
        display: block;
        font-size: 0.65rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        color: #475569;
        margin-bottom: 0.35rem;
    }
    .acc-debit .acc-side-label { color: #1d4ed8; }
    .acc-credit .acc-side-label { color: #047857; }
    .acc-slot { min-width: 0; }
    .acc-slot select {
        width: 100%;
        padding: 0.5rem 0.55rem;
        border: 2px solid #e2e8f0;
        border-radius: 8px;
        font-size: 0.8rem;
        background: white;
    }
    .acc-readonly {
        padding: 0.5rem 0.55rem;
        border: 2px dashed #cbd5e1;
        border-radius: 8px;
        background: #fff;
        font-weight: 600;
        color: #0f172a;
        font-size: 0.78rem;
        line-height: 1.25;
        word-break: break-word;
    }
    .acc-select-source { display: none; }
    @media (max-width: 520px) {
        .radio-pill { font-size: 0.72rem; padding: 0.5rem 0.35rem; }
        .radio-text-long { display: none; }
        .radio-text-short { display: inline; }
        .acc-slot select, .acc-readonly { font-size: 0.72rem; padding: 0.45rem 0.4rem; }
    }
    .balance-preview { background: #eff6ff; border: 1px solid #93c5fd; padding: 0.75rem 1rem; border-radius: 10px; margin-bottom: 1rem; }
    .balance-preview strong { color: #1e40af; margin-left: 0.5rem; }
    .customer-total-box { background: #eff6ff; border-color: #93c5fd; }
    .customer-total-after { background: #ecfdf5; border-color: #6ee7b7; }
    .customer-total-after strong { color: #047857; }
    .invoice-detail-card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1rem 1.25rem; margin-bottom: 1rem; }
    .detail-title { margin: 0 0 0.75rem; font-size: 1rem; color: #334155; }
    .detail-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0.35rem 1rem; font-size: 0.9rem; }
    .detail-grid span { color: #64748b; }
    .detail-grid strong { color: #0f172a; }
    .detail-due { margin: 0.75rem 0 0; font-size: 0.95rem; color: #475569; }
    .detail-due strong { color: #1e40af; font-size: 1.1rem; }
    .field-hint { font-size: 0.8rem; color: #94a3b8; margin: 0.35rem 0 0; }
    .btn-row { display: flex; gap: 1rem; margin-top: 1.5rem; flex-wrap: wrap; }
    .btn-primary { padding: 0.85rem 1.5rem; background: linear-gradient(135deg, #059669, #10b981); color: white; border: none; border-radius: 10px; font-weight: 700; cursor: pointer; }
    .btn-secondary { padding: 0.85rem 1.5rem; background: #64748b; color: white; text-decoration: none; border-radius: 10px; font-weight: 600; display: inline-flex; align-items: center; }
    .table-wrap { overflow-x: auto; }
    .data-table { width: 100%; border-collapse: collapse; font-size: 0.875rem; }
    .data-table th { background: #f8fafc; padding: 0.75rem; text-align: left; font-size: 0.7rem; text-transform: uppercase; color: #64748b; }
    .data-table td { padding: 0.7rem 0.75rem; border-bottom: 1px solid #f1f5f9; }
    .pill { font-size: 0.7rem; font-weight: 700; padding: 0.2rem 0.5rem; border-radius: 6px; }
    .pill-green { background: #dcfce7; color: #166534; }
    .pill-red { background: #fee2e2; color: #b91c1c; }
    .empty { text-align: center; color: #94a3b8; padding: 2rem; }
    .action-cell { white-space: nowrap; }
    .action-cell a { margin-right: 0.35rem; text-decoration: none; }
    .inline-delete-form { display: inline; margin: 0; }
    .btn-delete-inline { background: #fee2e2; border: 1px solid #fca5a5; color: #b91c1c; border-radius: 8px; padding: 0.35rem 0.55rem; cursor: pointer; font-size: 0.9rem; vertical-align: middle; }
    .btn-delete-inline:hover { background: #fecaca; }
    .page-card .account-search-list {
        background: #fff;
        border-color: #cbd5e1;
        box-shadow: 0 8px 24px rgba(15, 23, 42, 0.12);
    }
    .page-card .account-search-option {
        color: #0f172a;
        border-bottom-color: #f1f5f9;
    }
    .page-card .account-search-option:hover,
    .page-card .account-search-option.active {
        background: #eff6ff;
        color: #1e40af;
    }
    .page-card .account-search-empty { color: #64748b; }
</style>

<?php if ($isNew): ?>
<script src="../includes/voucher-party-search.js"></script>
<?php endif; ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const customerHidden = document.getElementById('customer_id');
    const supplierHidden = document.getElementById('supplier_id');
    const saleSel = document.getElementById('sale_id');
    const purchaseSel = document.getElementById('purchase_id');
    const amountInput = document.getElementById('amount');
    const partyTotalBox = document.getElementById('partyTotalBox');
    const partyTotalLabel = document.getElementById('partyTotalLabel');
    const partyTotalAmt = document.getElementById('partyTotalAmt');
    const partyAfterBox = document.getElementById('partyAfterBox');
    const partyAfterLabel = document.getElementById('partyAfterLabel');
    const partyAfterAmt = document.getElementById('partyAfterAmt');
    const invoiceDetailBox = document.getElementById('invoiceDetailBox');
    const invoiceDetailGrid = document.getElementById('invoiceDetailGrid');
    const previewAmt = document.getElementById('invoicePreviewAmt');
    const debitSlot = document.getElementById('debitSlot');
    const creditSlot = document.getElementById('creditSlot');
    const paymentAccountSelect = document.getElementById('payment_account_id');
    const partyAccountDisplay = document.getElementById('partyAccountDisplay');
    const customerSection = document.getElementById('customerSection');
    const supplierSection = document.getElementById('supplierSection');
    const customerBillRow = document.getElementById('customerBillRow');
    const supplierBillRow = document.getElementById('supplierBillRow');
    const entryTypeRadios = document.querySelectorAll('input[name="entry_type"]');
    if (!customerHidden || !saleSel) return;

    let customerPicker = null;
    let supplierPicker = null;
    <?php if ($isNew): ?>
    const customerParties = <?php echo ledgerbook_voucher_customers_json($customers); ?>;
    const supplierParties = <?php echo ledgerbook_voucher_suppliers_json($suppliers); ?>;
    customerPicker = LedgerbookVoucherPartySearch.init({
        key: 'customer',
        parties: customerParties,
        searchId: 'customerPartySearch',
        hiddenId: 'customer_id',
        listId: 'customerPartyList',
        pickerId: 'customerPartyPicker'
    });
    supplierPicker = LedgerbookVoucherPartySearch.init({
        key: 'supplier',
        parties: supplierParties,
        searchId: 'supplierPartySearch',
        hiddenId: 'supplier_id',
        listId: 'supplierPartyList',
        pickerId: 'supplierPartyPicker'
    });
    <?php endif; ?>

    let billsCache = [];
    let partyTotal = 0;

    function getEntryType() {
        const checked = document.querySelector('input[name="entry_type"]:checked');
        return checked ? checked.value : 'RECEIPT';
    }

    function isReceipt() {
        return getEntryType() === 'RECEIPT';
    }

    function activePartyHidden() {
        return isReceipt() ? customerHidden : supplierHidden;
    }

    function activePartyPicker() {
        return isReceipt() ? customerPicker : supplierPicker;
    }

    function activeBillSelect() {
        return isReceipt() ? saleSel : purchaseSel;
    }

    function getPartyAccountLabel() {
        const party = activePartyPicker() ? activePartyPicker().resolveSelected() : null;
        if (!party) {
            return isReceipt() ? 'Select customer first' : 'Select supplier first';
        }
        return party.code ? (party.code + ' - ' + party.name) : party.name;
    }

    function updatePartyAccountDisplay() {
        if (partyAccountDisplay) {
            partyAccountDisplay.textContent = getPartyAccountLabel();
        }
    }

    function syncEntryTypeUi() {
        const receipt = isReceipt();
        if (customerSection) customerSection.style.display = receipt ? '' : 'none';
        if (supplierSection) supplierSection.style.display = receipt ? 'none' : '';
        if (customerBillRow) customerBillRow.style.display = receipt ? '' : 'none';
        if (supplierBillRow) supplierBillRow.style.display = receipt ? 'none' : '';
        if (customerHidden) {
            if (receipt) customerHidden.setAttribute('required', 'required');
            else customerHidden.removeAttribute('required');
        }
        if (supplierHidden) {
            if (receipt) supplierHidden.removeAttribute('required');
            else supplierHidden.setAttribute('required', 'required');
        }
        if (receipt && supplierPicker) {
            supplierPicker.clear();
        }
        if (!receipt && customerPicker) {
            customerPicker.clear();
        }
        if (saleSel) {
            if (receipt) saleSel.setAttribute('required', 'required');
            else saleSel.removeAttribute('required');
        }
        if (purchaseSel) {
            if (receipt) purchaseSel.removeAttribute('required');
            else purchaseSel.setAttribute('required', 'required');
        }
        if (partyTotalLabel) {
            partyTotalLabel.textContent = receipt
                ? 'Customer total balance (all bills):'
                : 'Supplier total balance (all bills):';
        }
        if (partyAfterLabel) {
            partyAfterLabel.textContent = receipt
                ? 'Customer total balance after this payment:'
                : 'Supplier total balance after this payment:';
        }
        invoiceDetailBox.style.display = 'none';
        partyTotalBox.style.display = 'none';
        partyAfterBox.style.display = 'none';
        billsCache = [];
        partyTotal = 0;
        updatePartyAccountDisplay();
        mountAccountingLayout();
    }

    function mountAccountingLayout() {
        if (!debitSlot || !creditSlot || !paymentAccountSelect || !partyAccountDisplay) {
            return;
        }
        partyAccountDisplay.style.display = 'block';
        debitSlot.innerHTML = '';
        creditSlot.innerHTML = '';
        if (isReceipt()) {
            debitSlot.appendChild(paymentAccountSelect);
            creditSlot.appendChild(partyAccountDisplay);
        } else {
            debitSlot.appendChild(partyAccountDisplay);
            creditSlot.appendChild(paymentAccountSelect);
        }
        paymentAccountSelect.style.display = 'block';
    }

    function formatMoney(n) {
        return 'PKR ' + parseFloat(n || 0).toFixed(2);
    }

    function detailRow(label, value) {
        return '<span>' + label + '</span><strong>' + value + '</strong>';
    }

    function updatePartyAfter() {
        const amt = parseFloat(amountInput.value) || 0;
        const hidden = activePartyHidden();
        if (!hidden || !hidden.value) {
            partyAfterBox.style.display = 'none';
            return;
        }
        const after = Math.max(0, partyTotal - amt);
        partyAfterBox.style.display = 'block';
        partyAfterAmt.textContent = formatMoney(after);
    }

    function updateInvoicePreview() {
        const billSel = activeBillSelect();
        const opt = billSel.options[billSel.selectedIndex];
        if (!opt || !opt.value) {
            invoiceDetailBox.style.display = 'none';
            amountInput.removeAttribute('max');
            updatePartyAfter();
            return;
        }
        const b = billsCache.find(function(x) { return String(x.id) === opt.value; });
        const remaining = parseFloat(opt.getAttribute('data-remaining') || 0);
        const dateKey = isReceipt() ? 'sale_date' : 'purchase_date';
        invoiceDetailBox.style.display = 'block';
        previewAmt.textContent = formatMoney(remaining);
        if (b) {
            let html =
                detailRow('Bill No', b.bill_no) +
                detailRow('Date', b[dateKey] || '') +
                detailRow('Bill amount', formatMoney(b.net_amount));
            if (parseFloat(b.returned_amount || 0) > 0) {
                html += detailRow('Returned', formatMoney(b.returned_amount));
            }
            html += detailRow('Paid already', formatMoney(b.paid_amount)) +
                detailRow('Due on this bill', formatMoney(b.remaining));
            invoiceDetailGrid.innerHTML = html;
        }
        amountInput.setAttribute('max', remaining);
        if (!amountInput.value || parseFloat(amountInput.value) > remaining) {
            amountInput.value = remaining > 0 ? remaining.toFixed(2) : '';
        }
        updatePartyAfter();
    }

    function showPartyTotal(total) {
        partyTotal = parseFloat(total) || 0;
        const hidden = activePartyHidden();
        if (!hidden || !hidden.value) {
            partyTotalBox.style.display = 'none';
            return;
        }
        partyTotalBox.style.display = 'block';
        partyTotalAmt.textContent = formatMoney(partyTotal);
        updatePartyAfter();
    }

    async function loadBills(partyId) {
        const billSel = activeBillSelect();
        billSel.innerHTML = '<option value="">Loading...</option>';
        billSel.disabled = true;
        invoiceDetailBox.style.display = 'none';
        partyAfterBox.style.display = 'none';
        billsCache = [];
        partyTotal = 0;
        if (!partyId) {
            billSel.innerHTML = '<option value="">' + (isReceipt() ? 'Select customer first' : 'Select supplier first') + '</option>';
            partyTotalBox.style.display = 'none';
            return;
        }
        const url = isReceipt()
            ? 'api-customer-sales-for-payment.php?customer_id=' + encodeURIComponent(partyId)
            : 'api-supplier-purchases-for-payment.php?supplier_id=' + encodeURIComponent(partyId);
        try {
            const res = await fetch(url);
            const data = await res.json();
            if (isReceipt()) {
                billsCache = data.sales || [];
                showPartyTotal(data.customer_total_balance);
            } else {
                billsCache = data.purchases || [];
                showPartyTotal(data.supplier_total_balance);
            }
            billSel.innerHTML = '';
            if (billsCache.length === 0) {
                billSel.innerHTML = '<option value="">No unpaid bills</option>';
                return;
            }
            billSel.appendChild(new Option(isReceipt() ? 'Select sale bill' : 'Select purchase bill', ''));
            billsCache.forEach(function(b) {
                const dateVal = b.sale_date || b.purchase_date || '';
                const label = b.bill_no + ' — ' + dateVal + ' — Due ' + formatMoney(b.remaining);
                const opt = new Option(label, String(b.id));
                opt.setAttribute('data-remaining', b.remaining);
                opt.setAttribute('data-net', b.net_amount);
                opt.setAttribute('data-paid', b.paid_amount);
                billSel.appendChild(opt);
            });
            billSel.disabled = false;
        } catch (e) {
            billSel.innerHTML = '<option value="">Error loading bills</option>';
        }
    }

    function onPartyChanged() {
        updatePartyAccountDisplay();
        const hidden = activePartyHidden();
        const picker = activePartyPicker();
        const party = picker ? picker.resolveSelected() : null;
        if (!party || !hidden || !hidden.value) {
            partyTotalBox.style.display = 'none';
            partyAfterBox.style.display = 'none';
            loadBills('');
            return;
        }
        showPartyTotal(party.totalBalance);
        loadBills(party.id);
    }

    if (customerHidden) {
        customerHidden.addEventListener('change', function() {
            if (isReceipt()) onPartyChanged();
        });
    }
    if (supplierHidden) {
        supplierHidden.addEventListener('change', function() {
            if (!isReceipt()) onPartyChanged();
        });
    }

    entryTypeRadios.forEach(function(radio) {
        radio.addEventListener('change', syncEntryTypeUi);
    });

    syncEntryTypeUi();

    saleSel.addEventListener('change', updateInvoicePreview);
    if (purchaseSel) purchaseSel.addEventListener('change', updateInvoicePreview);

    amountInput.addEventListener('input', function() {
        const billSel = activeBillSelect();
        const opt = billSel.options[billSel.selectedIndex];
        if (opt && opt.value) {
            const max = parseFloat(opt.getAttribute('data-remaining') || 0);
            if (parseFloat(this.value) > max) {
                this.value = max.toFixed(2);
            }
        }
        updatePartyAfter();
    });

    document.getElementById('cpvForm').addEventListener('submit', function(e) {
        if (isReceipt()) {
            if (customerPicker) customerPicker.resolveSelected();
            if (!customerHidden.value) {
                e.preventDefault();
                alert('Please select a customer.');
                return;
            }
        } else {
            if (supplierPicker) supplierPicker.resolveSelected();
            if (!supplierHidden.value) {
                e.preventDefault();
                alert('Please select a supplier.');
                return;
            }
        }
    });
});
</script>

</body>
</html>
