<?php
session_start();
require '../config.php';
require_once '../includes/permissions.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

if (!hasPermission('sales') && !hasPermission('sale_returns')) {
    header('Location: ' . base_url('index.php'));
    exit;
}

require_once __DIR__ . '/../includes/imei-lookup.php';
ledgerbook_ensure_sale_imei_columns($pdo);

$search = isset($_GET['q']) ? ledgerbook_normalize_imei($_GET['q']) : '';
$result = ledgerbook_search_imei_history($pdo, $search);

$events = $result['events'] ?? [];
$imeisFound = $result['imeis_found'] ?? [];
$summaries = $result['summaries'] ?? [];
$recent = $result['recent'] ?? [];
$recentTotal = (int) ($result['recent_total'] ?? 0);
if ($search === '' && $recentTotal === 0 && !empty($recent)) {
    $recentTotal = count($recent);
}
$error = $result['error'] ?? '';

$pageTitle = 'IMEI Search';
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
        <a href="<?php echo BASE_PATH; ?>/settings/sale-returns.php" class="breadcrumb-link">Sale Returns</a>
        <span class="breadcrumb-separator">›</span>
        <span class="breadcrumb-current">IMEI Search</span>
    </div>

    <div class="view-toggle">
        <a href="<?php echo BASE_PATH; ?>/settings/sale-returns.php?view=list" class="toggle-btn">Return History</a>
        <a href="<?php echo BASE_PATH; ?>/settings/sale-returns.php?view=new" class="toggle-btn">New Return</a>
        <a href="<?php echo BASE_PATH; ?>/settings/imei-search.php" class="toggle-btn active">🔍 IMEI Search</a>
    </div>

    <div class="page-header">
        <h1>🔍 IMEI Search</h1>
        <p class="page-subtitle">Search any phone IMEI to view full history: sales, returns, customer, rates, and product details.</p>
    </div>

    <div class="search-panel">
        <form method="GET" action="" class="search-form" id="imeiSearchForm">
            <div class="search-input-wrap">
                <label for="q">IMEI Number</label>
                <input type="text" name="q" id="q" value="<?php echo htmlspecialchars($search); ?>"
                       placeholder="Enter or paste IMEI..." autocomplete="off" autofocus>
            </div>
            <button type="submit" class="btn-search">Search</button>
            <?php if ($search !== ''): ?>
                <a href="imei-search.php" class="btn-clear">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($error): ?>
        <div class="error-message"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if ($search === '' && !empty($recent)): ?>
        <div class="section-card">
            <div class="recent-header">
                <h2>Recent IMEIs (Sales)</h2>
                <span class="recent-total-badge">Total: <?php echo number_format($recentTotal); ?></span>
            </div>
            <p class="hint">One row per IMEI. Click a row to see every sale and return for that IMEI (all products).</p>
            <div class="table-wrap">
                <table class="recent-imei-table">
                    <thead>
                        <tr>
                            <th>IMEI</th>
                            <th>Sales</th>
                            <th>Last Customer</th>
                            <th>Last Item</th>
                            <th>Last Sale Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent as $row):
                            $imeiQ = ledgerbook_normalize_imei($row['imei'] ?? '');
                        ?>
                            <tr class="recent-imei-row" onclick="window.location.href='?q=<?php echo urlencode($imeiQ); ?>'" role="link" tabindex="0">
                                <td class="imei-cell"><?php echo htmlspecialchars($imeiQ); ?></td>
                                <td><?php echo (int) ($row['sale_count'] ?? 1); ?></td>
                                <td><?php echo htmlspecialchars(trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))); ?></td>
                                <td><?php echo htmlspecialchars($row['item_name'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($row['last_sale_date'] ?? ''); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($recentTotal > count($recent)): ?>
                <p class="hint" style="margin-top:0.75rem;">Showing latest <?php echo count($recent); ?> of <?php echo number_format($recentTotal); ?> IMEI(s). Use search for others.</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($search !== '' && empty($events)): ?>
        <div class="section-card empty-state">
            <p>No sale or sale return found for this IMEI.</p>
            <p class="hint">Enter the full IMEI or search by partial digits.</p>
        </div>
    <?php endif; ?>

    <?php foreach ($imeisFound as $imeiKey): ?>
        <?php $sum = $summaries[$imeiKey] ?? null; ?>
        <?php if ($sum): ?>
        <div class="section-card summary-card status-<?php echo htmlspecialchars($sum['status_class']); ?>">
            <div class="summary-top">
                <div>
                    <span class="label">IMEI</span>
                    <h2 class="imei-display"><?php echo htmlspecialchars($sum['imei']); ?></h2>
                </div>
                <span class="status-badge"><?php echo htmlspecialchars($sum['status']); ?></span>
            </div>
            <div class="summary-grid">
                <div class="summary-item">
                    <span class="label">Customer</span>
                    <strong><?php echo htmlspecialchars($sum['customer_name']); ?></strong>
                    <?php if (!empty($sum['customer_id'])): ?>
                        <a class="mini-link" href="<?php echo BASE_PATH; ?>/settings/customer-ledger.php?id=<?php echo (int)$sum['customer_id']; ?>">Ledger →</a>
                    <?php endif; ?>
                </div>
                <div class="summary-item">
                    <span class="label">Product / Item</span>
                    <strong><?php echo htmlspecialchars($sum['item_name']); ?></strong>
                    <?php if ($sum['barcode']): ?>
                        <span class="muted">Code: <?php echo htmlspecialchars($sum['barcode']); ?></span>
                    <?php endif; ?>
                </div>
                <div class="summary-item">
                    <span class="label">Last sale rate</span>
                    <strong>PKR <?php echo number_format($sum['last_sale_rate'], 2); ?></strong>
                </div>
                <div class="summary-item">
                    <span class="label">Purchase rate (line)</span>
                    <strong>PKR <?php echo number_format($sum['last_purchase_rate'], 2); ?></strong>
                </div>
                <div class="summary-item">
                    <span class="label">Catalog rates</span>
                    <strong>Sale: PKR <?php echo number_format($sum['catalog_sale_rate'], 2); ?></strong>
                    <span class="muted">Purchase: PKR <?php echo number_format($sum['catalog_purchase_rate'], 2); ?></span>
                </div>
                <div class="summary-item">
                    <span class="label">Activity</span>
                    <strong><?php echo (int)$sum['sale_count']; ?> sale(s), <?php echo (int)$sum['return_count']; ?> return(s)</strong>
                    <span class="muted"><?php echo htmlspecialchars($sum['first_event_date']); ?> → <?php echo htmlspecialchars($sum['last_event_date']); ?></span>
                </div>
            </div>
            <?php if (!empty($sum['item_details'])): ?>
                <p class="item-details"><span class="label">Item details:</span> <?php echo htmlspecialchars($sum['item_details']); ?></p>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="section-card">
            <h2>History — <?php echo htmlspecialchars($imeiKey); ?></h2>
            <div class="table-wrap">
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Date</th>
                            <th>Type</th>
                            <th>Bill / Return No</th>
                            <th>Customer</th>
                            <th>Item</th>
                            <th>Sale Rate</th>
                            <th>Purchase Rate</th>
                            <th>Qty</th>
                            <th>Line Total</th>
                            <th>Pay Type</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $n = 0;
                        foreach ($events as $ev):
                            if (ledgerbook_normalize_imei($ev['imei'] ?? '') !== $imeiKey) {
                                continue;
                            }
                            $n++;
                            $isSale = ($ev['event_type'] ?? '') === 'sale';
                            $detailUrl = $isSale
                                ? 'sales.php?view=detail&id=' . (int)($ev['ref_id'] ?? 0)
                                : 'sale-returns.php?view=detail&id=' . (int)($ev['ref_id'] ?? 0);
                            $receiptUrl = $isSale
                                ? 'sales.php?view=receipt&id=' . (int)($ev['ref_id'] ?? 0)
                                : 'sale-returns.php?view=receipt&id=' . (int)($ev['ref_id'] ?? 0);
                        ?>
                        <tr class="<?php echo $isSale ? 'row-sale' : 'row-return'; ?>">
                            <td><?php echo $n; ?></td>
                            <td><?php echo htmlspecialchars($ev['event_date'] ?? ''); ?></td>
                            <td><span class="type-pill"><?php echo $isSale ? 'SALE' : 'RETURN'; ?></span></td>
                            <td><?php echo htmlspecialchars($ev['ref_no'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars(trim($ev['customer_name'] ?? '') ?: '—'); ?></td>
                            <td><?php echo htmlspecialchars($ev['item_name'] ?? ''); ?></td>
                            <td>PKR <?php echo number_format((float)($ev['sale_rate'] ?? 0), 2); ?></td>
                            <td>PKR <?php echo number_format((float)($ev['purchase_rate'] ?? 0), 2); ?></td>
                            <td><?php echo htmlspecialchars($ev['quantity'] ?? ''); ?></td>
                            <td>PKR <?php echo number_format((float)($ev['line_total'] ?? 0), 2); ?></td>
                            <td><?php echo htmlspecialchars($ev['sale_type'] ?? ''); ?></td>
                            <td class="actions">
                                <a href="<?php echo htmlspecialchars($detailUrl); ?>" title="View">👁️</a>
                                <a href="<?php echo htmlspecialchars($receiptUrl); ?>" title="Receipt">🖨️</a>
                            </td>
                        </tr>
                        <?php if (!empty($ev['header_notes'])): ?>
                        <tr class="notes-row">
                            <td colspan="12"><em>Notes: <?php echo htmlspecialchars($ev['header_notes']); ?></em></td>
                        </tr>
                        <?php endif; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<style>
    .main-content {
        padding-top: 70px;
        padding: 70px 1.25rem 2rem;
        min-height: 100vh;
        background: #f1f5f9;
    }
    .breadcrumb {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        margin-bottom: 1rem;
        flex-wrap: wrap;
        font-size: 0.9rem;
    }
    .breadcrumb-link { color: #3b82f6; text-decoration: none; font-weight: 600; }
    .breadcrumb-current { color: #64748b; font-weight: 600; }
    .view-toggle {
        display: flex;
        gap: 0.75rem;
        margin-bottom: 1rem;
        justify-content: flex-end;
        flex-wrap: wrap;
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
    .page-header { margin-bottom: 1.25rem; }
    .page-header h1 { margin: 0 0 0.35rem; font-size: 1.75rem; color: #0f172a; }
    .page-subtitle { margin: 0; color: #64748b; }
    .search-panel {
        background: white;
        padding: 1.25rem;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.08);
        margin-bottom: 1.25rem;
    }
    .search-form {
        display: flex;
        flex-wrap: wrap;
        gap: 1rem;
        align-items: flex-end;
    }
    .search-input-wrap { flex: 1; min-width: 220px; }
    .search-input-wrap label {
        display: block;
        font-size: 0.8rem;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
        margin-bottom: 0.35rem;
    }
    .search-input-wrap input {
        width: 100%;
        padding: 0.85rem 1rem;
        border: 2px solid #e2e8f0;
        border-radius: 12px;
        font-size: 1.05rem;
    }
    .search-input-wrap input:focus {
        outline: none;
        border-color: #3b82f6;
        box-shadow: 0 0 0 4px rgba(59,130,246,0.15);
    }
    .btn-search {
        padding: 0.85rem 1.5rem;
        background: linear-gradient(135deg, #1e40af, #3b82f6);
        color: white;
        border: none;
        border-radius: 12px;
        font-weight: 700;
        cursor: pointer;
    }
    .btn-clear {
        padding: 0.85rem 1.25rem;
        background: #e2e8f0;
        color: #334155;
        border-radius: 12px;
        text-decoration: none;
        font-weight: 600;
    }
    .section-card {
        background: white;
        border-radius: 16px;
        padding: 1.25rem;
        margin-bottom: 1.25rem;
        box-shadow: 0 1px 3px rgba(0,0,0,0.08);
    }
    .section-card h2 { margin: 0 0 1rem; font-size: 1.2rem; color: #0f172a; }
    .hint { color: #64748b; font-size: 0.9rem; margin: 0 0 1rem; }
    .recent-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        flex-wrap: wrap;
        margin-bottom: 0.5rem;
    }
    .recent-header h2 { margin: 0; }
    .recent-total-badge {
        background: #1e40af;
        color: white;
        padding: 0.4rem 0.9rem;
        border-radius: 999px;
        font-size: 0.85rem;
        font-weight: 700;
    }
    .recent-imei-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.9rem;
    }
    .recent-imei-table th {
        background: #f8fafc;
        padding: 0.75rem;
        text-align: left;
        font-size: 0.7rem;
        text-transform: uppercase;
        color: #64748b;
        border-bottom: 2px solid #e2e8f0;
    }
    .recent-imei-table td {
        padding: 0.75rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .recent-imei-row {
        cursor: pointer;
        transition: background 0.15s;
    }
    .recent-imei-row:hover {
        background: #eff6ff;
    }
    .imei-cell {
        font-family: ui-monospace, monospace;
        font-weight: 600;
        color: #1e40af;
    }
    .summary-card.status-sold { border-left: 5px solid #16a34a; }
    .summary-card.status-returned { border-left: 5px solid #ea580c; }
    .summary-top {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 1rem;
        margin-bottom: 1rem;
    }
    .imei-display { font-family: ui-monospace, monospace; letter-spacing: 0.5px; }
    .status-badge {
        padding: 0.35rem 0.85rem;
        border-radius: 999px;
        font-size: 0.8rem;
        font-weight: 700;
        background: #f1f5f9;
        color: #334155;
    }
    .status-sold .status-badge { background: #dcfce7; color: #166534; }
    .status-returned .status-badge { background: #ffedd5; color: #9a3412; }
    .summary-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
        gap: 1rem;
    }
    .summary-item .label {
        display: block;
        font-size: 0.7rem;
        text-transform: uppercase;
        color: #94a3b8;
        font-weight: 700;
    }
    .summary-item strong { display: block; color: #0f172a; }
    .summary-item .muted { font-size: 0.85rem; color: #64748b; }
    .mini-link { font-size: 0.8rem; color: #3b82f6; }
    .item-details { margin: 1rem 0 0; padding-top: 1rem; border-top: 1px solid #e2e8f0; color: #475569; }
    .table-wrap { overflow-x: auto; }
    .history-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.875rem;
    }
    .history-table th {
        background: #f8fafc;
        padding: 0.75rem;
        text-align: left;
        font-size: 0.7rem;
        text-transform: uppercase;
        color: #64748b;
        border-bottom: 2px solid #e2e8f0;
    }
    .history-table td {
        padding: 0.7rem 0.75rem;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: top;
    }
    .row-sale { background: #f0fdf4; }
    .row-return { background: #fff7ed; }
    .type-pill {
        font-size: 0.7rem;
        font-weight: 800;
        padding: 0.2rem 0.5rem;
        border-radius: 6px;
        background: #e2e8f0;
    }
    .row-sale .type-pill { background: #bbf7d0; color: #166534; }
    .row-return .type-pill { background: #fed7aa; color: #9a3412; }
    .notes-row td { font-size: 0.8rem; color: #64748b; background: #fafafa !important; }
    .actions a { margin-right: 0.35rem; text-decoration: none; }
    .error-message {
        background: #fef2f2;
        color: #b91c1c;
        padding: 1rem;
        border-radius: 12px;
        margin-bottom: 1rem;
        border-left: 4px solid #ef4444;
    }
    .empty-state { text-align: center; color: #64748b; }
</style>

</body>
</html>
