<?php
session_start();
require '../config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$success = '';
$error = '';
$savedVoucherNo = '';
$savedVoucher = null;

function generateVoucherNo($pdo, $type) {
    $prefix = 'JV';
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM vouchers WHERE voucher_type = ?");
    $stmt->execute([$type]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $count = $result['count'] + 1;
    return $prefix . '-' . str_pad($count, 4, '0', STR_PAD_LEFT);
}

function numberToWords($number) {
    $hyphen = '-';
    $conjunction = ' and ';
    $separator = ', ';
    $negative = 'negative ';
    $decimal = ' point ';
    $dictionary = array(
        0 => 'zero',
        1 => 'one',
        2 => 'two',
        3 => 'three',
        4 => 'four',
        5 => 'five',
        6 => 'six',
        7 => 'seven',
        8 => 'eight',
        9 => 'nine',
        10 => 'ten',
        11 => 'eleven',
        12 => 'twelve',
        13 => 'thirteen',
        14 => 'fourteen',
        15 => 'fifteen',
        16 => 'sixteen',
        17 => 'seventeen',
        18 => 'eighteen',
        19 => 'nineteen',
        20 => 'twenty',
        30 => 'thirty',
        40 => 'forty',
        50 => 'fifty',
        60 => 'sixty',
        70 => 'seventy',
        80 => 'eighty',
        90 => 'ninety',
        100 => 'hundred',
        1000 => 'thousand',
        1000000 => 'million',
        1000000000 => 'billion'
    );

    if (!is_numeric($number)) {
        return false;
    }

    if (($number >= 0 && (int) $number < 0) || (int) $number < 0 - PHP_INT_MAX) {
        trigger_error(
            'numberToWords only accepts numbers between -' . PHP_INT_MAX . ' and ' . PHP_INT_MAX,
            E_USER_WARNING
        );
        return false;
    }

    if ($number < 0) {
        return $negative . numberToWords(abs($number));
    }

    $string = $fraction = null;

    if (strpos($number, '.') !== false) {
        list($number, $fraction) = explode('.', $number);
    }

    switch (true) {
        case $number < 21:
            $string = $dictionary[$number];
            break;
        case $number < 100:
            $tens = ((int) ($number / 10)) * 10;
            $units = $number % 10;
            $string = $dictionary[$tens];
            if ($units) {
                $string .= $hyphen . $dictionary[$units];
            }
            break;
        case $number < 1000:
            $hundreds = $number / 100;
            $remainder = $number % 100;
            $string = $dictionary[$hundreds] . ' ' . $dictionary[100];
            if ($remainder) {
                $string .= $conjunction . numberToWords($remainder);
            }
            break;
        default:
            $baseUnit = pow(1000, floor(log($number, 1000)));
            $numBaseUnits = (int) ($number / $baseUnit);
            $remainder = $number % $baseUnit;
            $string = numberToWords($numBaseUnits) . ' ' . $dictionary[$baseUnit];
            if ($remainder) {
                $string .= $remainder < 100 ? $conjunction : $separator;
                $string .= numberToWords($remainder);
            }
            break;
    }

    if (null !== $fraction && is_numeric($fraction)) {
        $string .= $decimal;
        $words = array();
        foreach (str_split((string) $fraction) as $number) {
            $words[] = $dictionary[$number];
        }
        $string .= implode(' ', $words);
    }

    return ucwords($string) . ' Only';
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_voucher'])) {
    $voucherDate = trim($_POST['voucher_date']);
    $debitAccounts = $_POST['debit_account_id'] ?? [];
    $creditAccounts = $_POST['credit_account_id'] ?? [];
    $descriptions = $_POST['description'] ?? [];
    $amounts = $_POST['amount'] ?? [];
    $doPrint = isset($_POST['do_print']) ? true : false;
    
    if (empty($voucherDate) || empty($debitAccounts)) {
        $error = 'Please add at least one entry';
    } else {
        try {
            $pdo->beginTransaction();
            
            $voucherNo = generateVoucherNo($pdo, 'JOURNAL');
            $createdBy = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : NULL;
            $totalAmount = 0;
            
            $savedEntries = [];
            foreach ($debitAccounts as $i => $debitAccId) {
                if (!empty($debitAccId) && !empty($creditAccounts[$i]) && !empty($amounts[$i]) && $amounts[$i] > 0) {
                    $totalAmount += $amounts[$i];
                    $desc = $descriptions[$i] ?? '';
                    
                    $stmt = $pdo->prepare("INSERT INTO vouchers (voucher_no, voucher_type, voucher_date, description, debit_account_id, credit_account_id, amount, created_by, created_at, updated_at) VALUES (?, 'JOURNAL', ?, ?, ?, ?, ?, ?, NOW(), NOW())");
                    $stmt->execute([$voucherNo, $voucherDate, $desc, $debitAccId, $creditAccounts[$i], $amounts[$i], $createdBy]);
                    
                    $stmt = $pdo->prepare("INSERT INTO transactions (transaction_date, description, debit_account_id, credit_account_id, amount, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
                    $stmt->execute([$voucherDate, "Journal Voucher - $voucherNo: " . $desc, $debitAccId, $creditAccounts[$i], $amounts[$i], $createdBy]);
                    
                    $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$amounts[$i], $debitAccId]);
                    
                    $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$amounts[$i], $creditAccounts[$i]]);
                    
                    $stmt = $pdo->prepare("SELECT code, name FROM chart_of_accounts WHERE id = ? LIMIT 1");
                    $stmt->execute([$debitAccId]);
                    $debitAcc = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    $stmt = $pdo->prepare("SELECT code, name FROM chart_of_accounts WHERE id = ? LIMIT 1");
                    $stmt->execute([$creditAccounts[$i]]);
                    $creditAcc = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    $savedEntries[] = [
                        'debit_code' => $debitAcc['code'],
                        'debit_name' => $debitAcc['name'],
                        'credit_code' => $creditAcc['code'],
                        'credit_name' => $creditAcc['name'],
                        'description' => $descriptions[$i] ?? '',
                        'amount' => $amounts[$i]
                    ];
                }
            }
            
            $pdo->commit();
            $_SESSION['success'] = 'Journal Voucher saved successfully! Voucher No: ' . $voucherNo;
            $_SESSION['saved_voucher_no'] = $voucherNo;
            $_SESSION['saved_do_print'] = $doPrint;
            $_SESSION['saved_entries'] = $savedEntries;
            $_SESSION['saved_total'] = $totalAmount;
            header('Location: journal-voucher.php');
            exit;
        } catch(PDOException $e) {
            $pdo->rollBack();
            $error = 'Error: ' . $e->getMessage();
        }
    }
}

if (isset($_SESSION['success'])) {
    $success = $_SESSION['success'];
    $savedVoucherNo = isset($_SESSION['saved_voucher_no']) ? $_SESSION['saved_voucher_no'] : null;
    $doPrint = isset($_SESSION['saved_do_print']) ? $_SESSION['saved_do_print'] : false;
    
    if ($savedVoucherNo) {
        $savedVoucher = [
            'voucher_no' => $savedVoucherNo,
            'voucher_date' => date('Y-m-d'),
            'total_amount' => $_SESSION['saved_total'],
            'entries' => $_SESSION['saved_entries'],
            'amount_in_words' => numberToWords($_SESSION['saved_total'])
        ];
        
        if ($doPrint && $savedVoucher) {
            echo '<script>window.onload = function() { printVoucher(); };</script>';
        }
    }
    
    unset($_SESSION['success']);
    unset($_SESSION['saved_voucher_no']);
    unset($_SESSION['saved_do_print']);
    unset($_SESSION['saved_entries']);
    unset($_SESSION['saved_total']);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_voucher'])) {
    $voucherNo = $_POST['voucher_no'];
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("SELECT * FROM vouchers WHERE voucher_no = ?");
        $stmt->execute([$voucherNo]);
        $vouchers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($vouchers as $voucher) {
            $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$voucher['amount'], $voucher['debit_account_id']]);
            
            $stmt = $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$voucher['amount'], $voucher['credit_account_id']]);
            
            $stmt = $pdo->prepare("DELETE FROM transactions WHERE description LIKE ? AND amount = ? AND transaction_date = ?");
            $descPattern = "Journal Voucher - " . $voucherNo . "%";
            $stmt->execute([$descPattern, $voucher['amount'], $voucher['voucher_date']]);
        }
        
        $stmt = $pdo->prepare("DELETE FROM vouchers WHERE voucher_no = ?");
        $stmt->execute([$voucherNo]);
        
        $pdo->commit();
        $_SESSION['success'] = 'Journal Voucher deleted successfully!';
        header('Location: journal-voucher.php');
        exit;
    } catch(PDOException $e) {
        $pdo->rollBack();
        $error = 'Error: ' . $e->getMessage();
    }
}

if (isset($_SESSION['success']) && !isset($success)) {
    $success = $_SESSION['success'];
    unset($_SESSION['success']);
}

if (isset($_GET['print_voucher']) && !empty($_GET['print_voucher'])) {
    $printVoucherNo = $_GET['print_voucher'];
    
    $stmt = $pdo->prepare("SELECT v.*, d.code as debit_code, d.name as debit_name, c.code as credit_code, c.name as credit_name 
                           FROM vouchers v 
                           LEFT JOIN chart_of_accounts d ON v.debit_account_id = d.id 
                           LEFT JOIN chart_of_accounts c ON v.credit_account_id = c.id 
                           WHERE v.voucher_no = ? 
                           ORDER BY v.id ASC");
    $stmt->execute([$printVoucherNo]);
    $printVoucherEntries = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if ($printVoucherEntries) {
        $totalAmount = 0;
        $savedEntries = [];
        foreach ($printVoucherEntries as $e) {
            $totalAmount += $e['amount'];
            $savedEntries[] = [
                'debit_code' => $e['debit_code'],
                'debit_name' => $e['debit_name'],
                'credit_code' => $e['credit_code'],
                'credit_name' => $e['credit_name'],
                'description' => $e['description'],
                'amount' => $e['amount']
            ];
        }
        $savedVoucher = [
            'voucher_no' => $printVoucherNo,
            'voucher_date' => $printVoucherEntries[0]['voucher_date'],
            'total_amount' => $totalAmount,
            'entries' => $savedEntries,
            'amount_in_words' => numberToWords($totalAmount)
        ];
        
        echo '<script>window.onload = function() { printVoucher(); };</script>';
    }
}

$accounts = [];
try {
    $stmt = $pdo->query("SELECT * FROM chart_of_accounts WHERE type IN ('ASSET','LIABILITY','CAPITAL','INCOME','EXPENSE') ORDER BY code ASC");
    $accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    die("Error: " . $e->getMessage());
}

$voucherGroups = [];
try {
    $stmt = $pdo->prepare("SELECT v.*, d.code as debit_code, d.name as debit_name, c.code as credit_code, c.name as credit_name 
                           FROM vouchers v 
                           LEFT JOIN chart_of_accounts d ON v.debit_account_id = d.id 
                           LEFT JOIN chart_of_accounts c ON v.credit_account_id = c.id 
                           WHERE v.voucher_type = 'JOURNAL' 
                           ORDER BY v.voucher_date DESC, v.id DESC");
    $stmt->execute();
    $allVouchers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($allVouchers as $v) {
        if (!isset($voucherGroups[$v['voucher_no']])) {
            $voucherGroups[$v['voucher_no']] = [
                'voucher_no' => $v['voucher_no'],
                'voucher_date' => $v['voucher_date'],
                'entries' => [],
                'total_amount' => 0
            ];
        }
        $voucherGroups[$v['voucher_no']]['entries'][] = $v;
        $voucherGroups[$v['voucher_no']]['total_amount'] += $v['amount'];
    }
} catch(PDOException $e) {
    die("Error: " . $e->getMessage());
}

$pageTitle = 'Journal Voucher';
require '../includes/header.php';
?>

<style>
    :root {
        --primary-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        --dark-bg: #0f172a;
        --card-bg: #1e293b;
        --text-primary: #f1f5f9;
        --text-secondary: #94a3b8;
    }
    
    .main-content {
        padding-top: 70px;
        padding-left: 1.5rem;
        padding-right: 1.5rem;
        padding-bottom: 1.5rem;
        min-height: 100vh;
        background: var(--dark-bg);
    }
    
    .breadcrumb {
        display: none;
    }
    
    .voucher-nav {
        display: flex;
        gap: 1rem;
        background: var(--card-bg);
        padding: 1rem;
        border-radius: 16px;
        margin-bottom: 1.5rem;
        box-shadow: 0 4px 20px rgba(0,0,0,0.3);
    }
    
    .voucher-nav-btn {
        flex: 1;
        padding: 1.25rem 1rem;
        background: rgba(255,255,255,0.05);
        border: 2px solid rgba(255,255,255,0.1);
        color: var(--text-secondary);
        border-radius: 12px;
        font-weight: 700;
        font-size: 0.95rem;
        cursor: pointer;
        transition: all 0.3s;
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.5rem;
        text-decoration: none;
    }
    
    .voucher-nav-btn:hover {
        background: rgba(255,255,255,0.08);
        border-color: rgba(255,255,255,0.2);
    }
    
    .voucher-nav-btn.active {
        background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
        border-color: #7c3aed;
        color: white !important;
        box-shadow: 0 4px 20px rgba(124, 58, 237, 0.6);
    }
    
    .voucher-nav-btn .icon {
        font-size: 1.5rem;
    }
    
    .voucher-form-container {
        background: var(--card-bg);
        padding: 1.75rem;
        border-radius: 16px;
        margin-bottom: 1.5rem;
        box-shadow: 0 4px 20px rgba(0,0,0,0.3);
    }
    
    .voucher-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 1.5rem;
        padding-bottom: 1rem;
        border-bottom: 2px solid rgba(255,255,255,0.1);
        flex-wrap: wrap;
        gap: 1rem;
    }
    
    .voucher-title {
        color: var(--text-primary);
        font-size: 1.75rem;
        font-weight: 800;
        letter-spacing: 0.5px;
    }
    
    .voucher-info {
        display: flex;
        gap: 1.5rem;
        flex-wrap: wrap;
    }
    
    .voucher-info-item {
        display: flex;
        flex-direction: column;
        gap: 0.35rem;
    }
    
    .voucher-info-item label {
        color: var(--text-secondary);
        font-size: 0.8rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1px;
    }
    
    .voucher-info-item input,
    .voucher-info-item .voucher-info-value {
        background: rgba(255,255,255,0.05);
        border: 1px solid rgba(255,255,255,0.1);
        color: #8b5cf6;
        padding: 0.5rem 1rem;
        border-radius: 8px;
        font-weight: 700;
        font-size: 1rem;
        text-align: center;
        min-width: 120px;
    }
    
    .form-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: 1.25rem;
        margin-bottom: 1.5rem;
    }
    
    .form-group {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }
    
    .form-group label {
        color: var(--text-primary);
        font-weight: 700;
        font-size: 1.05rem;
    }
    
    .form-group input,
    .form-group select {
        width: 100%;
        padding: 0.75rem 1rem;
        background: rgba(255,255,255,0.05);
        border: 2px solid rgba(255,255,255,0.15);
        color: var(--text-primary);
        border-radius: 10px;
        font-size: 0.95rem;
        transition: all 0.3s;
    }
    
    .form-group input:focus,
    .form-group select:focus {
        outline: none;
        border-color: #8b5cf6;
        box-shadow: 0 0 0 3px rgba(139, 92, 246, 0.2);
    }
    
    .form-group select option {
        background: #1e293b;
        color: var(--text-primary);
    }
    
    .add-entry-row {
        display: flex;
        gap: 1rem;
        align-items: flex-end;
        margin-bottom: 1.5rem;
        flex-wrap: wrap;
    }
    
    .add-entry-row .form-group {
        flex: 1;
        min-width: 140px;
    }
    
    .add-btn {
        background: linear-gradient(135deg, #64748b 0%, #475569 100%);
        color: white;
        border: none;
        padding: 0.75rem 1.5rem;
        border-radius: 10px;
        font-weight: 800;
        font-size: 1rem;
        cursor: pointer;
        transition: all 0.3s;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    
    .add-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 15px rgba(100, 116, 139, 0.4);
    }
    
    .entries-table-container {
        background: rgba(255,255,255,0.03);
        border: 2px solid rgba(255,255,255,0.1);
        border-radius: 12px;
        padding: 0.75rem;
        margin-bottom: 1.5rem;
        overflow-x: auto;
    }
    
    .entries-title {
        color: var(--text-primary);
        font-weight: 700;
        font-size: 1.1rem;
        margin-bottom: 1rem;
    }
    
    .entries-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 800px;
    }
    
    .entries-table th {
        background: rgba(0,0,0,0.3);
        color: var(--text-secondary);
        padding: 0.55rem 0.8rem;
        text-align: left;
        font-weight: 700;
        font-size: 0.85rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    
    .entries-table th:nth-child(1),
    .entries-table td:nth-child(1) {
        width: 20%;
    }
    
    .entries-table th:nth-child(2),
    .entries-table td:nth-child(2) {
        width: 20%;
    }
    
    .entries-table th:nth-child(3),
    .entries-table td:nth-child(3) {
        width: 20%;
    }
    
    .entries-table th:nth-child(4),
    .entries-table td:nth-child(4) {
        width: 20%;
        text-align: right;
    }
    
    .entries-table th:nth-child(5),
    .entries-table td:nth-child(5) {
        width: 20%;
        text-align: center;
    }
    
    .entries-table td {
        padding: 0.55rem 0.8rem;
        border-bottom: 1px solid rgba(255,255,255,0.05);
        color: var(--text-primary);
    }
    
    .entries-table .total-row {
        background: rgba(0,0,0,0.2);
        font-weight: 800;
        font-size: 1.1rem;
    }
    
    .remove-btn {
        background: #dc2626;
        color: white;
        border: none;
        padding: 0.35rem 0.75rem;
        border-radius: 6px;
        font-weight: 700;
        cursor: pointer;
        font-size: 0.85rem;
    }
    
    .action-buttons {
        display: flex;
        gap: 1rem;
        justify-content: center;
        flex-wrap: wrap;
    }
    
    .action-btn {
        padding: 0.85rem 2rem;
        border: none;
        border-radius: 10px;
        font-weight: 800;
        font-size: 1rem;
        cursor: pointer;
        transition: all 0.3s;
        display: flex;
        align-items: center;
        gap: 0.6rem;
    }
    
    .action-btn.primary {
        background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);
        color: white;
    }
    
    .action-btn.primary:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 20px rgba(139, 92, 246, 0.4);
    }
    
    .action-btn.success {
        background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
        color: white;
    }
    
    .action-btn.success:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 20px rgba(34, 197, 94, 0.4);
    }
    
    .action-btn.secondary {
        background: linear-gradient(135deg, #64748b 0%, #475569 100%);
        color: white;
    }
    
    .history-section {
        background: var(--card-bg);
        padding: 1.5rem;
        border-radius: 16px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.3);
    }

    .history-table-wrapper {
        overflow-x: auto;
    }
    
    .history-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 1rem;
        flex-wrap: wrap;
        gap: 1rem;
    }
    
    .history-title {
        color: var(--text-primary);
        font-size: 1.25rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 1px;
    }
    
    .history-filters {
        display: flex;
        gap: 0.75rem;
        flex-wrap: wrap;
    }
    
    .history-filters input,
    .history-filters select {
        background: rgba(255,255,255,0.05);
        border: 2px solid rgba(255,255,255,0.15);
        color: var(--text-primary);
        padding: 0.6rem 1rem;
        border-radius: 10px;
    }
    
    .history-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 800px;
    }
    
    .history-table th {
        background: rgba(0,0,0,0.3);
        color: var(--text-secondary);
        padding: 0.55rem 0.8rem;
        text-align: left;
        font-weight: 700;
        font-size: 0.9rem;
        text-transform: uppercase;
    }
    
    .history-table td {
        padding: 0.55rem 0.8rem;
        border-bottom: 1px solid rgba(255,255,255,0.05);
        color: var(--text-primary);
    }
    
    .voucher-badge {
        display: inline-block;
        background: rgba(139, 92, 246, 0.2);
        color: #a78bfa;
        padding: 0.25rem 0.75rem;
        border-radius: 999px;
        font-weight: 800;
        font-size: 0.95rem;
    }
    
    .entries-count-badge {
        display: inline-block;
        background: rgba(100, 116, 139, 0.3);
        color: #94a3b8;
        padding: 0.15rem 0.6rem;
        border-radius: 999px;
        font-size: 0.75rem;
        font-weight: 700;
        margin-top: 0.35rem;
    }
    
    .history-actions {
        display: flex;
        gap: 0.5rem;
    }
    
    .history-action-btn {
        padding: 0.4rem 0.75rem;
        border: none;
        border-radius: 8px;
        font-weight: 700;
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 0.35rem;
        font-size: 0.85rem;
    }
    
    .history-action-btn.delete {
        background: #dc2626;
        color: white;
    }
    
    .history-action-btn.print {
        background: #3b82f6;
        color: white;
        text-decoration: none;
    }
    
    .success-message,
    .error-message {
        padding: 1rem 1.25rem;
        border-radius: 10px;
        margin-bottom: 1.5rem;
        font-weight: 600;
    }
    
    .success-message {
        background: rgba(34, 197, 94, 0.2);
        color: #4ade80;
        border: 1px solid rgba(34, 197, 94, 0.4);
    }
    
    .error-message {
        background: rgba(220, 38, 38, 0.2);
        color: #fca5a5;
        border: 1px solid rgba(220, 38, 38, 0.4);
    }
    
    .expand-btn {
        background: rgba(255,255,255,0.1);
        border: none;
        color: var(--text-secondary);
        padding: 0.35rem 0.6rem;
        border-radius: 6px;
        cursor: pointer;
    }
    
    .expanded-entries {
        background: rgba(0,0,0,0.2);
        margin-top: 0.5rem;
        padding: 0.75rem;
        border-radius: 8px;
        font-size: 0.85rem;
    }
    
    .expanded-entries-row {
        display: grid;
        grid-template-columns: 1fr 1fr 1fr;
        gap: 0.5rem;
        padding: 0.5rem 0;
        border-bottom: 1px solid rgba(255,255,255,0.05);
    }
    
    .print-voucher {
        display: none;
        background: white;
        padding: 2rem;
        max-width: 900px;
        margin: 0 auto;
    }
    
    @media print {
        body * {
            visibility: hidden;
        }
        .print-voucher, .print-voucher * {
            visibility: visible;
        }
        .print-voucher {
            display: block !important;
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
        }
    }
    
    .print-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: 2rem;
        padding-bottom: 1rem;
        border-bottom: 3px double #000;
    }
    
    .company-info {
        text-align: left;
    }
    
    .company-name {
        font-size: 2rem;
        font-weight: 900;
        margin: 0;
        color: #000;
    }
    
    .company-tagline {
        font-size: 1rem;
        color: #555;
        margin: 0.25rem 0 0;
    }
    
    .voucher-meta {
        text-align: right;
        display: flex;
        gap: 2rem;
        align-items: flex-start;
    }
    
    .voucher-number-box {
        border: 3px solid #000;
        padding: 1.5rem 2.5rem;
        min-width: 120px;
        text-align: center;
    }
    
    .voucher-number-display {
        font-size: 2.5rem;
        font-weight: 900;
    }
    
    .voucher-details {
        text-align: left;
    }
    
    .voucher-details p {
        margin: 0.25rem 0;
        font-size: 0.95rem;
    }
    
    .voucher-details strong {
        font-weight: 700;
    }
    
    .print-title {
        text-align: center;
        font-size: 1.5rem;
        font-weight: 900;
        padding: 0.75rem;
        border: 3px solid #000;
        margin: 1.5rem 0;
    }
    
    .print-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 1rem;
    }
    
    .print-table th {
        background: #ddd;
        padding: 0.75rem;
        text-align: left;
        font-weight: 800;
        border: 2px solid #000;
    }
    
    .print-table td {
        padding: 0.75rem;
        border: 2px solid #000;
        vertical-align: top;
    }
    
    .print-table .account-code {
        font-weight: 700;
    }
    
    .print-table .text-right {
        text-align: right;
    }
    
    .print-footer {
        margin-top: 2rem;
        padding-top: 1rem;
        border-top: 2px solid #000;
    }
    
    .footer-row {
        display: grid;
        grid-template-columns: 1fr 1fr 1fr 1fr;
        gap: 0;
    }
    
    .footer-cell {
        padding: 0.75rem;
        border: 2px solid #000;
    }
    
    @media (max-width: 900px) {
        .main-content {
            padding-left: 0.5rem !important;
            padding-right: 0.5rem !important;
        }
        
        .entries-table-container {
            padding: 0.5rem;
            border-radius: 8px;
        }
        
        .entries-table th,
        .entries-table td {
            padding: 0.4rem 0.5rem;
            font-size: 0.8rem;
        }
        
        .voucher-nav {
            flex-wrap: wrap;
        }
        
        .voucher-nav-btn {
            flex: 1 1 45%;
        }
        
        .form-grid {
            grid-template-columns: 1fr;
        }
        
        .add-entry-row {
            flex-direction: column;
            align-items: stretch;
        }
        
        .add-entry-row .form-group {
            width: 100%;
        }
    }
</style>

<?php require '../includes/sidebar.php'; ?>

<div class="main-content">
    <?php if ($success): ?>
        <div class="success-message"><?php echo $success; ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error-message"><?php echo $error; ?></div>
    <?php endif; ?>

    <div class="voucher-nav">
        <a href="cash-payment.php" class="voucher-nav-btn">
            <span class="icon">💵</span>
            Cash Payment
        </a>
        <a href="cash-receipt.php" class="voucher-nav-btn">
            <span class="icon">💸</span>
            Cash Receipt
        </a>
        <a href="bank-payment.php" class="voucher-nav-btn">
            <span class="icon">💳</span>
            Bank Payment
        </a>
        <a href="bank-receipt.php" class="voucher-nav-btn">
            <span class="icon">🏦</span>
            Bank Receipt
        </a>
        <button class="voucher-nav-btn active">
            <span class="icon">📄</span>
            Journal Voucher
        </button>
    </div>

    <div class="voucher-form-container">
        <form method="POST" action="" id="voucherForm">
            <div class="voucher-header">
                <div class="voucher-info">
                    <div class="voucher-info-item">
                        <label>Voucher No</label>
                        <div class="voucher-info-value" id="voucherNoDisplay">JV-<?php echo str_pad(count($voucherGroups) + 1, 4, '0', STR_PAD_LEFT); ?></div>
                    </div>
                    <div class="voucher-info-item">
                        <label>Date</label>
                        <input type="date" name="voucher_date" id="voucherDate" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                </div>
                <div class="voucher-title">JOURNAL VOUCHER</div>
            </div>

            <div class="add-entry-row">
                <div class="form-group">
                    <label>Debit Account</label>
                    <select id="debitAccountSelect">
                        <option value="">Select account</option>
                        <?php foreach ($accounts as $acc): ?>
                            <option value="<?php echo $acc['id']; ?>" data-code="<?php echo htmlspecialchars($acc['code']); ?>" data-name="<?php echo htmlspecialchars($acc['name']); ?>">
                                <?php echo htmlspecialchars($acc['code'] . ' - ' . $acc['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Credit Account</label>
                    <select id="creditAccountSelect">
                        <option value="">Select account</option>
                        <?php foreach ($accounts as $acc): ?>
                            <option value="<?php echo $acc['id']; ?>" data-code="<?php echo htmlspecialchars($acc['code']); ?>" data-name="<?php echo htmlspecialchars($acc['name']); ?>">
                                <?php echo htmlspecialchars($acc['code'] . ' - ' . $acc['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <input type="text" id="descriptionInput" placeholder="Enter description">
                </div>
                <div class="form-group">
                    <label>Amount</label>
                    <input type="number" id="amountInput" step="0.01" min="0.01" placeholder="0.00">
                </div>
                <button type="button" class="add-btn" onclick="addEntry()">
                    <span>+</span> Add
                </button>
            </div>

            <div class="entries-table-container">
                <div class="entries-title">Entries</div>
                <table class="entries-table">
                    <thead>
                        <tr>
                            <th>Debit Account</th>
                            <th>Credit Account</th>
                            <th>Description</th>
                            <th style="text-align: right;">Amount</th>
                            <th style="width: 80px;">Action</th>
                        </tr>
                    </thead>
                    <tbody id="entriesTableBody">
                    </tbody>
                    <tfoot>
                        <tr class="total-row">
                            <td colspan="3" style="text-align: right;">Total:</td>
                            <td style="text-align: right;" id="totalAmount">PKR 0.00</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="action-buttons">
                <button type="submit" name="save_voucher" class="action-btn primary">
                    <span>🖨️</span> Save & Print Voucher
                </button>
            </div>
            <input type="hidden" name="do_print" id="doPrint" value="1">
        </form>
    </div>

    <div class="history-section">
        <div class="history-header">
            <div class="history-title">Voucher History</div>
            <div class="history-filters">
                <input type="text" id="historySearch" placeholder="Search vouchers...">
                <select id="historyFilter">
                    <option value="">All Vouchers</option>
                </select>
                <button class="add-btn" style="padding: 0.6rem 1rem;">🔄</button>
            </div>
        </div>

        <div class="history-table-wrapper">
            <table class="history-table">
            <thead>
                <tr>
                    <th>Voucher No</th>
                    <th>Date</th>
                    <th>Debit Account</th>
                    <th>Credit Account</th>
                    <th style="text-align: right;">Amount</th>
                    <th style="width: 150px;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($voucherGroups) > 0): ?>
                    <?php foreach ($voucherGroups as $vg): ?>
                        <tr>
                            <td>
                                <div class="voucher-badge"><?php echo htmlspecialchars($vg['voucher_no']); ?></div>
                                <div class="entries-count-badge"><?php echo count($vg['entries']); ?> entries</div>
                            </td>
                            <td><?php echo htmlspecialchars($vg['voucher_date']); ?></td>
                            <td>
                                <?php 
                                $debitNames = [];
                                foreach ($vg['entries'] as $e) {
                                    $debitNames[] = ($e['debit_code'] ?? '') . ' - ' . ($e['debit_name'] ?? '');
                                }
                                echo implode(', ', array_slice($debitNames, 0, 2));
                                if (count($debitNames) > 2) echo '...';
                                ?>
                            </td>
                            <td>
                                <?php 
                                $creditNames = [];
                                foreach ($vg['entries'] as $e) {
                                    $creditNames[] = ($e['credit_code'] ?? '') . ' - ' . ($e['credit_name'] ?? '');
                                }
                                echo implode(', ', array_slice($creditNames, 0, 2));
                                if (count($creditNames) > 2) echo '...';
                                ?>
                            </td>
                            <td style="text-align: right; color: #a78bfa; font-weight: 800; font-size: 1.05rem;">
                                PKR <?php echo number_format($vg['total_amount'], 2); ?>
                            </td>
                            <td>
                                <div class="history-actions">
                                    <form method="POST" action="" style="margin: 0;">
                                        <input type="hidden" name="voucher_no" value="<?php echo $vg['voucher_no']; ?>">
                                        <button type="submit" name="delete_voucher" class="history-action-btn delete" onclick="return confirm('Are you sure you want to delete this voucher?')">
                                            🗑️
                                        </button>
                                    </form>
                                    <a href="journal-voucher.php?print_voucher=<?php echo urlencode($vg['voucher_no']); ?>" class="history-action-btn print" style="text-decoration: none;">
                                        🖨️
                                    </a>
                                    <button type="button" class="expand-btn" onclick="toggleExpand(this)">▼</button>
                                </div>
                                <div class="expanded-entries" style="display: none;">
                                    <?php foreach ($vg['entries'] as $e): ?>
                                        <div class="expanded-entries-row">
                                            <div><?php echo htmlspecialchars(($e['debit_code'] ?? '') . ' - ' . ($e['debit_name'] ?? '')); ?></div>
                                            <div><?php echo htmlspecialchars(($e['credit_code'] ?? '') . ' - ' . ($e['credit_name'] ?? '')); ?></div>
                                            <div style="text-align: right;">PKR <?php echo number_format($e['amount'], 2); ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" style="text-align: center; color: var(--text-secondary); padding: 2rem;">No vouchers found</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>

<?php if ($savedVoucher): ?>
<div class="print-voucher" id="printVoucher">
    <div class="print-header">
        <div class="company-info">
            <h1 class="company-name">Ledger Book</h1>
            <p class="company-tagline">Professional Accounting</p>
        </div>
        <div class="voucher-meta">
            <div class="voucher-number-box">
                <div class="voucher-number-display"><?php echo htmlspecialchars(substr($savedVoucher['voucher_no'], 3)); ?></div>
            </div>
            <div class="voucher-details">
                <p><strong>Voucher No:</strong><br><?php echo htmlspecialchars($savedVoucher['voucher_no']); ?></p>
                <p><strong>Vchr/Chq Date</strong><br><?php echo htmlspecialchars($savedVoucher['voucher_date']); ?></p>
                <p><strong>Financial Year :</strong><br><?php echo date('Y') . '-' . (date('y') + 1); ?></p>
            </div>
        </div>
    </div>
    
    <div class="print-title">Journal Voucher</div>
    
    <table class="print-table">
        <thead>
            <tr>
                <th>Account No (Debit)</th>
                <th>Account No (Credit)</th>
                <th>Description</th>
                <th style="text-align: right;">Amount</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($savedVoucher['entries'] as $entry): ?>
                <tr>
                    <td>
                        <span class="account-code">[<?php echo htmlspecialchars($entry['debit_code']); ?>]</span><br>
                        <?php echo htmlspecialchars($entry['debit_name']); ?>
                    </td>
                    <td>
                        <span class="account-code">[<?php echo htmlspecialchars($entry['credit_code']); ?>]</span><br>
                        <?php echo htmlspecialchars($entry['credit_name']); ?>
                    </td>
                    <td><?php echo htmlspecialchars($entry['description']); ?></td>
                    <td class="text-right">PKR <?php echo number_format($entry['amount'], 2); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    
    <div class="print-footer">
        <div class="footer-row">
            <div class="footer-cell" style="grid-column: span 2;">
                <strong>Amount:</strong> <?php echo htmlspecialchars($savedVoucher['amount_in_words']); ?>
            </div>
            <div class="footer-cell text-right"><strong>Total :</strong></div>
            <div class="footer-cell text-right">
                <strong>PKR <?php echo number_format($savedVoucher['total_amount'], 2); ?></strong>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
    let entries = [];
    let totalAmount = 0;

    function addEntry() {
        const debitAccountSelect = document.getElementById('debitAccountSelect');
        const debitOption = debitAccountSelect.options[debitAccountSelect.selectedIndex];
        
        const creditAccountSelect = document.getElementById('creditAccountSelect');
        const creditOption = creditAccountSelect.options[creditAccountSelect.selectedIndex];
        
        const description = document.getElementById('descriptionInput').value;
        const amount = parseFloat(document.getElementById('amountInput').value);

        if (!debitOption || !debitOption.value || !creditOption || !creditOption.value || isNaN(amount) || amount <= 0) {
            alert('Please select both accounts and enter valid amount');
            return;
        }

        const entry = {
            id: Date.now(),
            debit_account_id: debitOption.value,
            debit_code: debitOption.dataset.code,
            debit_name: debitOption.dataset.name,
            credit_account_id: creditOption.value,
            credit_code: creditOption.dataset.code,
            credit_name: creditOption.dataset.name,
            description: description,
            amount: amount
        };

        entries.push(entry);
        renderEntries();
        
        debitAccountSelect.value = '';
        creditAccountSelect.value = '';
        document.getElementById('descriptionInput').value = '';
        document.getElementById('amountInput').value = '';
    }

    function removeEntry(id) {
        entries = entries.filter(e => e.id !== id);
        renderEntries();
    }

    function renderEntries() {
        const tbody = document.getElementById('entriesTableBody');
        tbody.innerHTML = '';
        totalAmount = 0;

        entries.forEach(entry => {
            totalAmount += entry.amount;
            const row = document.createElement('tr');
            
            const cell1 = document.createElement('td');
            cell1.textContent = entry.debit_code + ' - ' + entry.debit_name;
            
            const cell2 = document.createElement('td');
            cell2.textContent = entry.credit_code + ' - ' + entry.credit_name;
            
            const cell3 = document.createElement('td');
            cell3.textContent = entry.description;
            
            const cell4 = document.createElement('td');
            cell4.style.textAlign = 'right';
            cell4.textContent = 'PKR ' + entry.amount.toFixed(2);
            
            const cell5 = document.createElement('td');
            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'remove-btn';
            removeBtn.textContent = 'Remove';
            removeBtn.onclick = function() { removeEntry(entry.id); };
            cell5.appendChild(removeBtn);
            
            row.appendChild(cell1);
            row.appendChild(cell2);
            row.appendChild(cell3);
            row.appendChild(cell4);
            row.appendChild(cell5);
            tbody.appendChild(row);
        });

        document.getElementById('totalAmount').textContent = 'PKR ' + totalAmount.toFixed(2);

        updateVoucherInputs();
    }

    function updateVoucherInputs() {
        const existingInputs = document.querySelectorAll('#entriesTableBody input[type=hidden]');
        existingInputs.forEach(input => input.remove());

        entries.forEach((entry, index) => {
            const input1 = document.createElement('input');
            input1.type = 'hidden';
            input1.name = 'debit_account_id[]';
            input1.value = entry.debit_account_id;
            document.getElementById('entriesTableBody').appendChild(input1);

            const input2 = document.createElement('input');
            input2.type = 'hidden';
            input2.name = 'credit_account_id[]';
            input2.value = entry.credit_account_id;
            document.getElementById('entriesTableBody').appendChild(input2);

            const input3 = document.createElement('input');
            input3.type = 'hidden';
            input3.name = 'description[]';
            input3.value = entry.description;
            document.getElementById('entriesTableBody').appendChild(input3);

            const input4 = document.createElement('input');
            input4.type = 'hidden';
            input4.name = 'amount[]';
            input4.value = entry.amount;
            document.getElementById('entriesTableBody').appendChild(input4);
        });
    }

    function toggleExpand(btn) {
        const expandedDiv = btn.closest('td').querySelector('.expanded-entries');
        if (expandedDiv.style.display === 'none') {
            expandedDiv.style.display = 'block';
            btn.textContent = '▲';
        } else {
            expandedDiv.style.display = 'none';
            btn.textContent = '▼';
        }
    }
    
    function printVoucher() {
        window.print();
    }

    document.getElementById('amountInput').addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            addEntry();
        }
    });

    const historySearchInput = document.getElementById('historySearch');
    const historyFilterSelect = document.getElementById('historyFilter');
    const historyTableBody = document.querySelector('.history-table tbody');
    const allHistoryRows = historyTableBody ? Array.from(historyTableBody.querySelectorAll('tr')) : [];

    function filterHistory() {
        const searchTerm = historySearchInput.value.toLowerCase();
        
        allHistoryRows.forEach(row => {
            const voucherNo = row.querySelector('.voucher-badge')?.textContent?.toLowerCase() || '';
            const debitText = row.cells[2]?.textContent?.toLowerCase() || '';
            const creditText = row.cells[3]?.textContent?.toLowerCase() || '';
            
            const matchesSearch = voucherNo.includes(searchTerm) || 
                                 debitText.includes(searchTerm) || 
                                 creditText.includes(searchTerm);
            
            row.style.display = matchesSearch ? '' : 'none';
        });
    }

    function resetHistory() {
        historySearchInput.value = '';
        historyFilterSelect.value = '';
        allHistoryRows.forEach(row => {
            row.style.display = '';
        });
    }

    if (historySearchInput) {
        historySearchInput.addEventListener('input', filterHistory);
    }

    const addBtn = document.querySelector('.history-filters .add-btn');
    if (addBtn) {
        addBtn.addEventListener('click', resetHistory);
    }
</script>

</body>
</html>