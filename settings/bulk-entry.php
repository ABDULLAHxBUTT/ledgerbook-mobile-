<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_all'])) {
    try {
        $pdo->beginTransaction();
        
        $dates = $_POST['date'];
        $descriptions = $_POST['description'];
        $debitAccounts = $_POST['debit_account'];
        $creditAccounts = $_POST['credit_account'];
        $amounts = $_POST['amount'];
        
        $count = 0;
        for ($i = 0; $i < count($dates); $i++) {
            if (!empty($dates[$i]) && !empty($debitAccounts[$i]) && !empty($creditAccounts[$i]) && !empty($amounts[$i]) && $amounts[$i] > 0) {
                $stmt = $pdo->prepare("INSERT INTO transactions (transaction_date, description, debit_account_id, credit_account_id, amount, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
                $stmt->execute([
                    $dates[$i],
                    $descriptions[$i] ?? '',
                    $debitAccounts[$i],
                    $creditAccounts[$i],
                    $amounts[$i],
                    $_SESSION['user_id'] ?? NULL
                ]);
                
                $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ? WHERE id = ?");
                $stmt->execute([$amounts[$i], $debitAccounts[$i]]);
                
                $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ? WHERE id = ?");
                $stmt->execute([$amounts[$i], $creditAccounts[$i]]);
                
                $count++;
            }
        }
        
        $pdo->commit();
        $success = $count . ' transaction(s) saved successfully!';
    } catch(PDOException $e) {
        $pdo->rollBack();
        $error = 'Error: ' . $e->getMessage();
    }
}

$accounts = [];
try {
    $stmt = $pdo->query("SELECT * FROM chart_of_accounts WHERE type IN ('ASSET','LIABILITY','CAPITAL','INCOME','EXPENSE') ORDER BY code ASC");
    $accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    die("Error: " . $e->getMessage());
}

$pageTitle = 'Bulk Transaction Entry';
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
        <span class="breadcrumb-current">Bulk Transaction Entry</span>
    </div>

    <div class="accounting-nav">
        <a href="<?php echo BASE_PATH; ?>/settings.php" class="accounting-nav-btn">⚙️ Settings</a>
        <a href="<?php echo BASE_PATH; ?>/settings/accounting-dashboard.php" class="accounting-nav-btn">📊 Dashboard</a>
        <a href="<?php echo BASE_PATH; ?>/settings/transactions.php" class="accounting-nav-btn">📋 Transactions</a>
        <a href="<?php echo BASE_PATH; ?>/settings/bulk-entry.php" class="accounting-nav-btn active">📦 Bulk Entry</a>
        <a href="<?php echo BASE_PATH; ?>/settings/reports.php" class="accounting-nav-btn">📈 Reports</a>
        <a href="<?php echo BASE_PATH; ?>/settings/chartofaccounts.php" class="accounting-nav-btn">📊 Chart of Accounts</a>
    </div>

    <h1>Bulk Transaction Entry</h1>

    <?php if ($success): ?>
        <div class="success-message"><?php echo $success; ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error-message"><?php echo $error; ?></div>
    <?php endif; ?>

    <form method="POST" action="" id="bulkEntryForm">
        <div class="bulk-entry-container">
            <table class="bulk-entry-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Description</th>
                        <th>Debit Account</th>
                        <th>Credit Account</th>
                        <th>Amount</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody id="transactionRows">
                    <tr class="transaction-row">
                        <td>
                            <input type="date" name="date[]" value="<?php echo date('Y-m-d'); ?>" required class="date-input">
                        </td>
                        <td>
                            <input type="text" name="description[]" placeholder="Description" class="description-input">
                        </td>
                        <td>
                            <div class="searchable-dropdown">
                                <input type="text" class="dropdown-search" placeholder="Type to search account..." data-dropdown="debit-0">
                                <input type="hidden" name="debit_account[]" class="debit-account-hidden">
                                <div class="dropdown-list" id="debit-0">
                                    <?php foreach ($accounts as $acc): ?>
                                        <div class="dropdown-item" data-id="<?php echo $acc['id']; ?>" data-text="<?php echo htmlspecialchars($acc['code'] . ' - ' . $acc['name']); ?>">
                                            <?php echo htmlspecialchars($acc['code'] . ' - ' . $acc['name']); ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="searchable-dropdown">
                                <input type="text" class="dropdown-search" placeholder="Type to search account..." data-dropdown="credit-0">
                                <input type="hidden" name="credit_account[]" class="credit-account-hidden">
                                <div class="dropdown-list" id="credit-0">
                                    <?php foreach ($accounts as $acc): ?>
                                        <div class="dropdown-item" data-id="<?php echo $acc['id']; ?>" data-text="<?php echo htmlspecialchars($acc['code'] . ' - ' . $acc['name']); ?>">
                                            <?php echo htmlspecialchars($acc['code'] . ' - ' . $acc['name']); ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </td>
                        <td>
                            <input type="number" name="amount[]" step="0.01" min="0" placeholder="0.00" class="amount-input" required>
                        </td>
                        <td>
                            <button type="button" class="remove-row-btn" disabled>🗑️</button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="button-group">
            <button type="button" class="btn-add-row" onclick="addRow()">
                <span>+</span>
                <span>Add Row</span>
            </button>
            <button type="submit" name="save_all" class="btn-save-all">
                <span>💾</span>
                <span>Save All</span>
            </button>
        </div>
    </form>
</div>

<style>
    * {
        box-sizing: border-box;
    }

    html, body {
        overflow-x: hidden;
    }

    .main-content {
        padding-top: 70px;
        padding-left: 1.5rem;
        padding-right: 1.5rem;
        padding-bottom: 4rem;
        min-height: 100vh;
        background: linear-gradient(135deg, #1a2332 0%, #0f172a 100%);
    }

    .breadcrumb {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        margin-bottom: 1rem;
        padding: 0.6rem 1rem;
        background: rgba(255,255,255,0.1);
        border-radius: 6px;
    }

    .breadcrumb-link {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        color: #60a5fa;
        text-decoration: none;
        font-weight: 500;
        font-size: 0.9rem;
    }

    .breadcrumb-link:hover {
        text-decoration: underline;
    }

    .breadcrumb-icon {
        font-size: 1rem;
    }

    .breadcrumb-separator {
        color: #94a3b8;
        font-size: 1.1rem;
    }

    .breadcrumb-current {
        color: #e2e8f0;
        font-weight: 600;
        font-size: 0.9rem;
    }

    .accounting-nav {
        display: flex;
        gap: 0.5rem;
        flex-wrap: wrap;
        margin-bottom: 1.5rem;
        padding: 0.75rem;
        background: rgba(255,255,255,0.05);
        border-radius: 8px;
        border: 1px solid rgba(255,255,255,0.1);
    }

    .accounting-nav-btn {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.5rem 0.9rem;
        background: rgba(255,255,255,0.08);
        color: #cbd5e1;
        text-decoration: none;
        border-radius: 6px;
        font-size: 0.85rem;
        font-weight: 500;
        transition: all 0.2s;
        white-space: nowrap;
    }

    .accounting-nav-btn:hover {
        background: rgba(255,255,255,0.15);
        color: #f1f5f9;
    }

    .accounting-nav-btn.active {
        background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
        color: white;
        font-weight: 600;
    }

    h1 {
        color: #f8fafc;
        font-size: 1.8rem;
        margin-bottom: 1.5rem;
    }

    .success-message {
        background: #166534;
        color: #86efac;
        padding: 1rem;
        border-radius: 8px;
        margin-bottom: 1rem;
        border: 1px solid #15803d;
    }

    .error-message {
        background: #7f1d1d;
        color: #fca5a5;
        padding: 1rem;
        border-radius: 8px;
        margin-bottom: 1rem;
        border: 1px solid #991b1b;
    }

    .bulk-entry-container {
        background: linear-gradient(145deg, rgba(56, 78, 106, 0.4) 0%, rgba(15, 23, 42, 0.6) 100%);
        border-radius: 12px;
        border: 1px solid rgba(255,255,255,0.1);
        padding: 1.5rem;
        padding-bottom: 3rem;
        margin-bottom: 1.5rem;
        box-shadow: 0 10px 40px rgba(0,0,0,0.3);
        overflow-x: auto;
        position: relative;
    }

    .bulk-entry-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 1000px;
    }

    .bulk-entry-table th {
        background: #1e3a5f;
        color: #60a5fa;
        padding: 1rem;
        text-align: left;
        font-weight: 600;
        font-size: 0.9rem;
        border-bottom: 2px solid rgba(255,255,255,0.1);
    }

    .bulk-entry-table td {
        padding: 1rem;
        border-bottom: 1px solid rgba(255,255,255,0.05);
    }

    .transaction-row:hover {
        background: rgba(255,255,255,0.02);
    }

    .date-input,
    .description-input,
    .amount-input {
        width: 100%;
        padding: 0.6rem 0.8rem;
        background: rgba(0,0,0,0.3);
        color: #e2e8f0;
        border: 1px solid rgba(255,255,255,0.1);
        border-radius: 6px;
        font-size: 0.9rem;
    }

    .date-input:focus,
    .description-input:focus,
    .amount-input:focus {
        outline: none;
        border-color: #60a5fa;
        box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.1);
    }

    .date-input::placeholder,
    .description-input::placeholder,
    .amount-input::placeholder {
        color: #64748b;
    }

    .searchable-dropdown {
        position: relative;
        width: 100%;
    }

    .dropdown-search {
        width: 100%;
        padding: 0.6rem 0.8rem;
        background: rgba(0,0,0,0.3);
        color: #e2e8f0;
        border: 1px solid rgba(255,255,255,0.1);
        border-radius: 6px;
        font-size: 0.9rem;
    }

    .dropdown-search:focus {
        outline: none;
        border-color: #60a5fa;
    }

    .dropdown-list {
        position: fixed;
        background: #1e293b;
        border: 1px solid rgba(255,255,255,0.2);
        border-radius: 6px;
        max-height: 350px;
        overflow-y: auto;
        z-index: 999999;
        display: none;
        box-shadow: 0 10px 40px rgba(0,0,0,0.5);
    }

    .dropdown-list.active {
        display: block;
    }

    .dropdown-item {
        padding: 0.8rem 1rem;
        color: #e2e8f0;
        cursor: pointer;
        font-size: 0.95rem;
        transition: background 0.15s;
    }

    .dropdown-item:hover {
        background: rgba(96, 165, 250, 0.2);
    }

    .remove-row-btn {
        padding: 0.5rem 0.75rem;
        background: #dc2626;
        color: white;
        border: none;
        border-radius: 6px;
        cursor: pointer;
        font-size: 0.9rem;
        transition: background 0.2s;
    }

    .remove-row-btn:hover:not(:disabled) {
        background: #b91c1c;
    }

    .remove-row-btn:disabled {
        opacity: 0.3;
        cursor: not-allowed;
    }

    .button-group {
        display: flex;
        gap: 1rem;
        margin-top: 1.5rem;
    }

    .btn-add-row {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.75rem 1.5rem;
        background: linear-gradient(135deg, #818cf8 0%, #6366f1 100%);
        color: white;
        border: none;
        border-radius: 8px;
        font-size: 0.95rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s;
    }

    .btn-add-row:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(99, 102, 241, 0.4);
    }

    .btn-save-all {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.75rem 1.5rem;
        background: linear-gradient(135deg, #22d3ee 0%, #0ea5e9 100%);
        color: white;
        border: none;
        border-radius: 8px;
        font-size: 0.95rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s;
        box-shadow: 0 4px 12px rgba(14, 165, 233, 0.4);
    }

    .btn-save-all:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 16px rgba(14, 165, 233, 0.5);
    }

    @media (max-width: 900px) {
        .main-content {
            padding-left: 1rem !important;
            padding-right: 1rem !important;
        }

        .bulk-entry-table {
            min-width: 800px;
        }

        .bulk-entry-table th,
        .bulk-entry-table td {
            padding: 0.75rem 0.8rem;
            font-size: 0.85rem;
        }

        .date-input,
        .description-input,
        .amount-input,
        .dropdown-search {
            padding: 0.5rem 0.65rem;
            font-size: 0.85rem;
        }

        .button-group {
            flex-direction: column;
        }

        .btn-add-row,
        .btn-save-all {
            width: 100%;
            justify-content: center;
        }
    }

    @media (max-width: 600px) {
        .bulk-entry-table {
            min-width: 750px;
        }

        .accounting-nav {
            gap: 0.35rem;
        }

        .accounting-nav-btn {
            padding: 0.4rem 0.7rem;
            font-size: 0.8rem;
        }
    }
</style>

<script>
    let rowCounter = 1;
    const accounts = <?php echo json_encode(array_map(function($acc) {
        return ['id' => $acc['id'], 'text' => $acc['code'] . ' - ' . $acc['name']];
    }, $accounts)); ?>;

    function addRow() {
        const tbody = document.getElementById('transactionRows');
        const newRow = document.createElement('tr');
        newRow.className = 'transaction-row';
        newRow.innerHTML = `
            <td>
                <input type="date" name="date[]" value="<?php echo date('Y-m-d'); ?>" required class="date-input">
            </td>
            <td>
                <input type="text" name="description[]" placeholder="Description" class="description-input">
            </td>
            <td>
                <div class="searchable-dropdown">
                    <input type="text" class="dropdown-search" placeholder="Type to search account..." data-dropdown="debit-${rowCounter}">
                    <input type="hidden" name="debit_account[]" class="debit-account-hidden">
                    <div class="dropdown-list" id="debit-${rowCounter}">
                        ${accounts.map(acc => `<div class="dropdown-item" data-id="${acc.id}" data-text="${acc.text}">${acc.text}</div>`).join('')}
                    </div>
                </div>
            </td>
            <td>
                <div class="searchable-dropdown">
                    <input type="text" class="dropdown-search" placeholder="Type to search account..." data-dropdown="credit-${rowCounter}">
                    <input type="hidden" name="credit_account[]" class="credit-account-hidden">
                    <div class="dropdown-list" id="credit-${rowCounter}">
                        ${accounts.map(acc => `<div class="dropdown-item" data-id="${acc.id}" data-text="${acc.text}">${acc.text}</div>`).join('')}
                    </div>
                </div>
            </td>
            <td>
                <input type="number" name="amount[]" step="0.01" min="0" placeholder="0.00" class="amount-input" required>
            </td>
            <td>
                <button type="button" class="remove-row-btn" onclick="removeRow(this)">🗑️</button>
            </td>
        `;
        tbody.appendChild(newRow);
        rowCounter++;
        attachDropdownEvents(newRow);
    }

    function removeRow(btn) {
        const row = btn.closest('tr');
        const allRows = document.querySelectorAll('.transaction-row');
        if (allRows.length > 1) {
            row.remove();
        }
    }

    function attachDropdownEvents(container) {
        const dropdowns = container.querySelectorAll('.searchable-dropdown');
        dropdowns.forEach(dropdown => {
            const searchInput = dropdown.querySelector('.dropdown-search');
            const dropdownList = dropdown.querySelector('.dropdown-list');
            const hiddenInput = dropdown.querySelector('input[type="hidden"]');
            const items = dropdownList.querySelectorAll('.dropdown-item');

            function positionDropdown() {
                const rect = searchInput.getBoundingClientRect();
                dropdownList.style.left = rect.left + 'px';
                dropdownList.style.top = (rect.bottom + 6) + 'px';
                dropdownList.style.width = rect.width + 'px';
            }

            searchInput.addEventListener('focus', () => {
                positionDropdown();
                dropdownList.classList.add('active');
            });

            searchInput.addEventListener('input', (e) => {
                const searchTerm = e.target.value.toLowerCase();
                items.forEach(item => {
                    const text = item.textContent.toLowerCase();
                    item.style.display = text.includes(searchTerm) ? 'block' : 'none';
                });
                positionDropdown();
                dropdownList.classList.add('active');
            });

            items.forEach(item => {
                item.addEventListener('click', () => {
                    searchInput.value = item.dataset.text;
                    hiddenInput.value = item.dataset.id;
                    dropdownList.classList.remove('active');
                });
            });

            document.addEventListener('click', (e) => {
                if (!dropdown.contains(e.target)) {
                    dropdownList.classList.remove('active');
                }
            });

            window.addEventListener('scroll', () => {
                if (dropdownList.classList.contains('active')) {
                    positionDropdown();
                }
            });

            window.addEventListener('resize', () => {
                if (dropdownList.classList.contains('active')) {
                    positionDropdown();
                }
            });
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        attachDropdownEvents(document);
    });
</script>

</body>
</html>
