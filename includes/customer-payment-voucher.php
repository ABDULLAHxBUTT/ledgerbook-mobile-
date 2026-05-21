<?php

function ledgerbook_ensure_customer_payment_vouchers_table($pdo) {
    static $done = false;
    if ($done) {
        return;
    }
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `customer_payment_vouchers` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `voucher_no` varchar(50) NOT NULL,
              `entry_type` enum('RECEIPT','PAYMENT') NOT NULL,
              `payment_method` enum('CASH','BANK') NOT NULL,
              `voucher_date` date NOT NULL,
              `customer_id` int(11) NOT NULL,
              `sale_id` int(11) DEFAULT NULL,
              `amount` decimal(15,2) NOT NULL,
              `old_balance` decimal(15,2) NOT NULL DEFAULT 0.00,
              `new_balance` decimal(15,2) NOT NULL DEFAULT 0.00,
              `notes` text,
              `transaction_id` int(11) DEFAULT NULL,
              `created_by` int(11) DEFAULT NULL,
              `created_at` datetime NOT NULL,
              `updated_at` datetime NOT NULL,
              PRIMARY KEY (`id`),
              UNIQUE KEY `voucher_no` (`voucher_no`),
              KEY `customer_id` (`customer_id`),
              KEY `voucher_date` (`voucher_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8
        ");
        try {
            $chk = $pdo->query("SHOW COLUMNS FROM customer_payment_vouchers LIKE 'sale_id'");
            if (!$chk->fetch()) {
                $pdo->exec("ALTER TABLE customer_payment_vouchers ADD COLUMN sale_id int(11) DEFAULT NULL AFTER customer_id");
            }
            $chk = $pdo->query("SHOW COLUMNS FROM customer_payment_vouchers LIKE 'customer_old_balance'");
            if (!$chk->fetch()) {
                $pdo->exec("ALTER TABLE customer_payment_vouchers ADD COLUMN customer_old_balance decimal(15,2) NOT NULL DEFAULT 0.00 AFTER new_balance");
                $pdo->exec("ALTER TABLE customer_payment_vouchers ADD COLUMN customer_new_balance decimal(15,2) NOT NULL DEFAULT 0.00 AFTER customer_old_balance");
            }
            $chk = $pdo->query("SHOW COLUMNS FROM customer_payment_vouchers LIKE 'supplier_id'");
            if (!$chk->fetch()) {
                $pdo->exec("ALTER TABLE customer_payment_vouchers ADD COLUMN supplier_id int(11) DEFAULT NULL AFTER customer_id");
                $pdo->exec("ALTER TABLE customer_payment_vouchers ADD COLUMN purchase_id int(11) DEFAULT NULL AFTER sale_id");
            }
            try {
                $pdo->exec("ALTER TABLE customer_payment_vouchers MODIFY COLUMN customer_id int(11) DEFAULT NULL");
            } catch (PDOException $e) {
            }
            try {
                $pdo->exec("ALTER TABLE customer_payment_vouchers MODIFY COLUMN entry_type enum('RECEIPT','PAYMENT','SUPPLIER_PAYMENT') NOT NULL");
            } catch (PDOException $e) {
            }
        } catch (PDOException $e) {
        }
    } catch (PDOException $e) {
    }
    $done = true;
}

/** Total received on this sale bill via payment vouchers (sales only — not returns). */
function ledgerbook_sale_voucher_paid_total($pdo, $saleId, $excludeVoucherId = 0) {
    ledgerbook_ensure_customer_payment_vouchers_table($pdo);
    $saleId = (int) $saleId;
    $excludeVoucherId = (int) $excludeVoucherId;
    if ($saleId <= 0) {
        return 0.0;
    }
    $sql = "SELECT COALESCE(SUM(amount), 0) FROM customer_payment_vouchers WHERE sale_id = ? AND entry_type = 'RECEIPT'";
    $params = [$saleId];
    if ($excludeVoucherId > 0) {
        $sql .= ' AND id <> ?';
        $params[] = $excludeVoucherId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return round((float) $stmt->fetchColumn(), 2);
}

/**
 * Credit return amount applied to this sale bill (by matching IMEI or item on same sale).
 * Sale return documents never appear in payment list — they reduce the sale's balance due.
 */
function ledgerbook_sale_return_credit_against_sale($pdo, $saleId, $customerId) {
    $saleId = (int) $saleId;
    $customerId = (int) $customerId;
    if ($saleId <= 0 || $customerId <= 0) {
        return 0.0;
    }

    $total = 0.0;

    try {
        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(sri.total), 0)
            FROM sale_return_items sri
            INNER JOIN sale_returns sr ON sri.sale_return_id = sr.id
            INNER JOIN sale_items si ON si.sale_id = ?
                AND TRIM(COALESCE(si.imei, '')) <> ''
                AND TRIM(si.imei) = TRIM(COALESCE(sri.imei, ''))
            WHERE sr.customer_id = ?
              AND UPPER(TRIM(sr.sale_type)) = 'CREDIT'
        ");
        $stmt->execute([$saleId, $customerId]);
        $total += (float) $stmt->fetchColumn();

        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(sri.total), 0)
            FROM sale_return_items sri
            INNER JOIN sale_returns sr ON sri.sale_return_id = sr.id
            INNER JOIN sale_items si ON si.sale_id = ?
                AND si.item_id = sri.item_id
                AND (si.imei IS NULL OR TRIM(si.imei) = '')
                AND (sri.imei IS NULL OR TRIM(sri.imei) = '')
            WHERE sr.customer_id = ?
              AND UPPER(TRIM(sr.sale_type)) = 'CREDIT'
        ");
        $stmt->execute([$saleId, $customerId]);
        $total += (float) $stmt->fetchColumn();
    } catch (PDOException $e) {
        return 0.0;
    }

    return round($total, 2);
}

function ledgerbook_sale_invoice_balance_due($pdo, $saleId, $customerId, $excludeVoucherId = 0) {
    $sale = ledgerbook_get_sale_row_for_payment($pdo, $saleId, $customerId);
    if (!$sale) {
        return null;
    }
    $net = round((float) ($sale['net_amount'] ?? 0), 2);
    $paid = ledgerbook_sale_voucher_paid_total($pdo, $saleId, $excludeVoucherId);
    $returned = ledgerbook_sale_return_credit_against_sale($pdo, $saleId, $customerId);
    $remaining = round($net - $paid - $returned, 2);
    if ($remaining < 0) {
        $remaining = 0.0;
    }
    return [
        'net_amount' => $net,
        'paid_amount' => $paid,
        'returned_amount' => $returned,
        'remaining' => $remaining,
    ];
}

function ledgerbook_get_sale_row_for_payment($pdo, $saleId, $customerId) {
    $saleId = (int) $saleId;
    $customerId = (int) $customerId;
    $stmt = $pdo->prepare("
        SELECT * FROM sales
        WHERE id = ? AND customer_id = ? AND UPPER(TRIM(sale_type)) = 'CREDIT'
        LIMIT 1
    ");
    $stmt->execute([$saleId, $customerId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Credit sales with balance due — fully returned bills are hidden. */
function ledgerbook_fetch_payable_sales_for_customer($pdo, $customerId) {
    $customerId = (int) $customerId;
    if ($customerId <= 0) {
        return [];
    }
    $stmt = $pdo->prepare("
        SELECT s.id, s.bill_no, s.sale_date, s.net_amount, s.sale_type
        FROM sales s
        WHERE s.customer_id = ?
          AND UPPER(TRIM(s.sale_type)) = 'CREDIT'
        ORDER BY s.sale_date DESC, s.id DESC
    ");
    $stmt->execute([$customerId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $out = [];
    foreach ($rows as $sale) {
        $saleId = (int) $sale['id'];
        $bal = ledgerbook_sale_invoice_balance_due($pdo, $saleId, $customerId);
        if (!$bal || $bal['remaining'] <= 0) {
            continue;
        }
        $sale['paid_amount'] = $bal['paid_amount'];
        $sale['returned_amount'] = $bal['returned_amount'];
        $sale['remaining'] = $bal['remaining'];
        $out[] = $sale;
    }
    return $out;
}

function ledgerbook_get_sale_for_payment($pdo, $saleId, $customerId) {
    $sale = ledgerbook_get_sale_row_for_payment($pdo, $saleId, $customerId);
    if (!$sale) {
        return null;
    }
    $bal = ledgerbook_sale_invoice_balance_due($pdo, (int) $saleId, (int) $customerId);
    if (!$bal) {
        return null;
    }
    $sale['paid_amount'] = $bal['paid_amount'];
    $sale['returned_amount'] = $bal['returned_amount'];
    $sale['remaining'] = $bal['remaining'];
    return $sale;
}

function ledgerbook_customer_display_name(array $customer) {
    return trim(($customer['title'] ?? '') . ' ' . ($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? ''));
}

function ledgerbook_customer_account_code($customerId) {
    return '1' . str_pad((int) $customerId, 4, '0', STR_PAD_LEFT);
}

function ledgerbook_get_customer_coa($pdo, $customerId) {
    $code = ledgerbook_customer_account_code($customerId);
    $stmt = $pdo->prepare("SELECT * FROM chart_of_accounts WHERE code = ? AND type = 'ASSET' LIMIT 1");
    $stmt->execute([$code]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Customer total balance (all credit sales / returns / payments in accounts). */
function ledgerbook_get_customer_total_balance($pdo, $customerId) {
    $coa = ledgerbook_get_customer_coa($pdo, $customerId);
    return $coa ? round((float) ($coa['balance'] ?? 0), 2) : 0.0;
}

function ledgerbook_supplier_display_name(array $supplier) {
    return trim((string) ($supplier['person'] ?? $supplier['title'] ?? 'Supplier'));
}

function ledgerbook_supplier_account_code($supplierId) {
    return '2' . str_pad((int) $supplierId, 4, '0', STR_PAD_LEFT);
}

function ledgerbook_get_supplier_coa($pdo, $supplierId) {
    $code = ledgerbook_supplier_account_code($supplierId);
    $stmt = $pdo->prepare("SELECT * FROM chart_of_accounts WHERE code = ? AND type = 'LIABILITY' LIMIT 1");
    $stmt->execute([$code]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function ledgerbook_get_supplier_total_balance($pdo, $supplierId) {
    $coa = ledgerbook_get_supplier_coa($pdo, $supplierId);
    return $coa ? round((float) ($coa['balance'] ?? 0), 2) : 0.0;
}

/**
 * Credit from purchase returns applied to this purchase bill (match item + rate on same bill).
 * Purchase return documents never appear in payment list — they reduce the bill's balance due.
 */
function ledgerbook_purchase_return_credit_against_purchase($pdo, $purchaseId, $supplierId) {
    $purchaseId = (int) $purchaseId;
    $supplierId = (int) $supplierId;
    if ($purchaseId <= 0 || $supplierId <= 0) {
        return 0.0;
    }

    try {
        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(pri.total), 0)
            FROM purchase_return_items pri
            INNER JOIN purchase_returns pr ON pri.purchase_return_id = pr.id
            INNER JOIN purchase_items pi ON pi.purchase_id = ?
                AND pi.item_id = pri.item_id
                AND pi.purchase_rate = pri.purchase_rate
            WHERE pr.supplier_id = ?
        ");
        $stmt->execute([$purchaseId, $supplierId]);
        return round((float) $stmt->fetchColumn(), 2);
    } catch (PDOException $e) {
        return 0.0;
    }
}

/** Payments applied to a purchase bill via supplier payment vouchers. */
function ledgerbook_purchase_voucher_paid_total($pdo, $purchaseId, $excludeVoucherId = 0) {
    ledgerbook_ensure_customer_payment_vouchers_table($pdo);
    $purchaseId = (int) $purchaseId;
    $excludeVoucherId = (int) $excludeVoucherId;
    if ($purchaseId <= 0) {
        return 0.0;
    }
    $sql = "SELECT COALESCE(SUM(amount), 0) FROM customer_payment_vouchers WHERE purchase_id = ? AND entry_type = 'SUPPLIER_PAYMENT'";
    $params = [$purchaseId];
    if ($excludeVoucherId > 0) {
        $sql .= ' AND id <> ?';
        $params[] = $excludeVoucherId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return round((float) $stmt->fetchColumn(), 2);
}

function ledgerbook_purchase_invoice_balance_due($pdo, $purchaseId, $supplierId, $excludeVoucherId = 0) {
    $purchase = ledgerbook_get_purchase_row_for_payment($pdo, $purchaseId, $supplierId);
    if (!$purchase) {
        return null;
    }
    $net = round((float) ($purchase['total_amount'] ?? 0), 2);
    $paid = ledgerbook_purchase_voucher_paid_total($pdo, $purchaseId, $excludeVoucherId);
    $returned = ledgerbook_purchase_return_credit_against_purchase($pdo, $purchaseId, $supplierId);
    $remaining = round($net - $paid - $returned, 2);
    if ($remaining < 0) {
        $remaining = 0.0;
    }
    return [
        'net_amount' => $net,
        'paid_amount' => $paid,
        'returned_amount' => $returned,
        'remaining' => $remaining,
    ];
}

function ledgerbook_get_purchase_row_for_payment($pdo, $purchaseId, $supplierId) {
    $purchaseId = (int) $purchaseId;
    $supplierId = (int) $supplierId;
    $stmt = $pdo->prepare("
        SELECT * FROM purchases
        WHERE id = ? AND supplier_id = ?
        LIMIT 1
    ");
    $stmt->execute([$purchaseId, $supplierId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function ledgerbook_fetch_payable_purchases_for_supplier($pdo, $supplierId) {
    $supplierId = (int) $supplierId;
    if ($supplierId <= 0) {
        return [];
    }
    $stmt = $pdo->prepare("
        SELECT p.id, p.bill_no, p.purchase_date, p.total_amount
        FROM purchases p
        WHERE p.supplier_id = ?
        ORDER BY p.purchase_date DESC, p.id DESC
    ");
    $stmt->execute([$supplierId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $out = [];
    foreach ($rows as $purchase) {
        $purchaseId = (int) $purchase['id'];
        $bal = ledgerbook_purchase_invoice_balance_due($pdo, $purchaseId, $supplierId);
        if (!$bal || $bal['remaining'] <= 0) {
            continue;
        }
        $purchase['paid_amount'] = $bal['paid_amount'];
        $purchase['returned_amount'] = $bal['returned_amount'];
        $purchase['remaining'] = $bal['remaining'];
        $purchase['net_amount'] = $bal['net_amount'];
        $out[] = $purchase;
    }
    return $out;
}

function ledgerbook_get_purchase_for_payment($pdo, $purchaseId, $supplierId) {
    $purchase = ledgerbook_get_purchase_row_for_payment($pdo, $purchaseId, $supplierId);
    if (!$purchase) {
        return null;
    }
    $bal = ledgerbook_purchase_invoice_balance_due($pdo, (int) $purchaseId, (int) $supplierId);
    if (!$bal) {
        return null;
    }
    $purchase['paid_amount'] = $bal['paid_amount'];
    $purchase['returned_amount'] = $bal['returned_amount'];
    $purchase['remaining'] = $bal['remaining'];
    $purchase['net_amount'] = $bal['net_amount'];
    return $purchase;
}

function ledgerbook_voucher_party_display_name(array $row) {
    if (!empty($row['supplier_id']) && !empty($row['person'])) {
        return ledgerbook_supplier_display_name($row);
    }
    return ledgerbook_customer_display_name($row);
}

function ledgerbook_get_cash_or_bank_account($pdo, $paymentMethod) {
    $code = strtoupper($paymentMethod) === 'BANK' ? '1050' : '1000';
    $name = $code === '1050' ? 'Bank' : 'Cash';
    $stmt = $pdo->prepare("SELECT id, code, name, balance FROM chart_of_accounts WHERE code = ? LIMIT 1");
    $stmt->execute([$code]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        return $row;
    }
    $stmt = $pdo->prepare("INSERT INTO chart_of_accounts (code, name, type, balance, parent_id, status, created_at, updated_at) VALUES (?, ?, 'ASSET', 0, NULL, 'ACTIVE', NOW(), NOW())");
    $stmt->execute([$code, $name]);
    return [
        'id' => (int) $pdo->lastInsertId(),
        'code' => $code,
        'name' => $name,
        'balance' => 0,
    ];
}

/** Cash & bank accounts for voucher debit/credit dropdown (system UI only). */
function ledgerbook_fetch_voucher_cash_bank_accounts($pdo) {
    ledgerbook_get_cash_or_bank_account($pdo, 'CASH');
    ledgerbook_get_cash_or_bank_account($pdo, 'BANK');
    $stmt = $pdo->query("
        SELECT id, code, name
        FROM chart_of_accounts
        WHERE code IN ('1000', '1050')
          AND (status IS NULL OR status = 'ACTIVE')
        ORDER BY code ASC
    ");
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function ledgerbook_payment_method_from_account($account) {
    $code = trim((string) ($account['code'] ?? ''));
    return $code === '1050' ? 'BANK' : 'CASH';
}

function ledgerbook_resolve_voucher_payment_account($pdo, $paymentAccountId, $paymentMethod = 'CASH') {
    $paymentAccountId = (int) $paymentAccountId;
    if ($paymentAccountId > 0) {
        $stmt = $pdo->prepare("SELECT id, code, name, balance FROM chart_of_accounts WHERE id = ? AND code IN ('1000', '1050') LIMIT 1");
        $stmt->execute([$paymentAccountId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return $row;
        }
    }
    return ledgerbook_get_cash_or_bank_account($pdo, $paymentMethod);
}

function ledgerbook_next_customer_payment_voucher_no($pdo, $entryType) {
    $entryType = strtoupper($entryType);
    if ($entryType === 'SUPPLIER_PAYMENT') {
        $prefix = 'SPV';
    } elseif ($entryType === 'PAYMENT') {
        $prefix = 'CPV';
    } else {
        $prefix = 'CRV';
    }
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM customer_payment_vouchers WHERE entry_type = ?");
    $stmt->execute([$entryType]);
    $n = (int) $stmt->fetchColumn() + 1;
    return $prefix . '-' . str_pad((string) $n, 6, '0', STR_PAD_LEFT);
}

function ledgerbook_save_customer_payment_voucher($pdo, array $data) {
    ledgerbook_ensure_customer_payment_vouchers_table($pdo);

    $entryType = strtoupper(trim($data['entry_type'] ?? 'RECEIPT'));
    if ($entryType === 'PAYMENT') {
        $entryType = 'SUPPLIER_PAYMENT';
    }
    if (!in_array($entryType, ['RECEIPT', 'SUPPLIER_PAYMENT'], true)) {
        $entryType = 'RECEIPT';
    }
    $isSupplierPayment = ($entryType === 'SUPPLIER_PAYMENT');

    $paymentMethod = strtoupper(trim($data['payment_method'] ?? 'CASH'));
    $paymentAccountId = (int) ($data['payment_account_id'] ?? 0);
    $customerId = (int) ($data['customer_id'] ?? 0);
    $supplierId = (int) ($data['supplier_id'] ?? 0);
    $saleId = (int) ($data['sale_id'] ?? 0);
    $purchaseId = (int) ($data['purchase_id'] ?? 0);
    $amount = round((float) ($data['amount'] ?? 0), 2);
    $voucherDate = trim($data['voucher_date'] ?? date('Y-m-d'));
    $notes = trim($data['notes'] ?? '');
    $createdBy = isset($data['created_by']) ? $data['created_by'] : null;

    if ($amount <= 0) {
        throw new InvalidArgumentException('Amount must be greater than zero.');
    }

    if ($isSupplierPayment) {
        if ($supplierId <= 0) {
            throw new InvalidArgumentException('Please select a supplier.');
        }
        if ($purchaseId <= 0) {
            throw new InvalidArgumentException('Please select a purchase bill.');
        }
    } else {
        if ($customerId <= 0) {
            throw new InvalidArgumentException('Please select a customer.');
        }
        if ($saleId <= 0) {
            throw new InvalidArgumentException('Please select a sale invoice (bill).');
        }
    }

    $pdo->beginTransaction();

    $billNo = '';
    $invoiceOldBalance = 0.0;
    $invoiceNewBalance = 0.0;
    $partyName = '';
    $partyCoa = null;

    if ($isSupplierPayment) {
        $supplierStmt = $pdo->prepare("SELECT * FROM suppliers WHERE id = ? LIMIT 1");
        $supplierStmt->execute([$supplierId]);
        $supplier = $supplierStmt->fetch(PDO::FETCH_ASSOC);
        if (!$supplier) {
            throw new InvalidArgumentException('Supplier not found.');
        }
        $partyCoa = ledgerbook_get_supplier_coa($pdo, $supplierId);
        if (!$partyCoa) {
            throw new InvalidArgumentException('Supplier account is not set up in chart of accounts.');
        }
        $purchase = ledgerbook_get_purchase_for_payment($pdo, $purchaseId, $supplierId);
        if (!$purchase) {
            throw new InvalidArgumentException('Invalid purchase bill or no balance due on this bill.');
        }
        $invoiceRemaining = (float) $purchase['remaining'];
        if ($invoiceRemaining <= 0) {
            $returned = (float) ($purchase['returned_amount'] ?? 0);
            if ($returned > 0) {
                throw new InvalidArgumentException('This bill has no balance due (returned or already paid). Use Purchase Returns only — not Payment & Receipt.');
            }
            throw new InvalidArgumentException('This purchase bill is already fully paid.');
        }
        if ($amount > $invoiceRemaining) {
            throw new InvalidArgumentException('Amount cannot exceed bill balance due (PKR ' . number_format($invoiceRemaining, 2) . ').');
        }
        $invoiceOldBalance = $invoiceRemaining;
        $invoiceNewBalance = round($invoiceOldBalance - $amount, 2);
        $billNo = $purchase['bill_no'] ?? '';
        $partyName = ledgerbook_supplier_display_name($supplier);
        $customerId = 0;
        $saleId = 0;
    } else {
        $customerStmt = $pdo->prepare("SELECT * FROM customers WHERE id = ? LIMIT 1");
        $customerStmt->execute([$customerId]);
        $customer = $customerStmt->fetch(PDO::FETCH_ASSOC);
        if (!$customer) {
            throw new InvalidArgumentException('Customer not found.');
        }
        $partyCoa = ledgerbook_get_customer_coa($pdo, $customerId);
        if (!$partyCoa) {
            throw new InvalidArgumentException('Customer account is not set up in chart of accounts.');
        }
        $sale = ledgerbook_get_sale_for_payment($pdo, $saleId, $customerId);
        if (!$sale) {
            throw new InvalidArgumentException('Invalid sale invoice. Only credit sales with balance due can receive payment here.');
        }
        $invoiceRemaining = (float) $sale['remaining'];
        if ($invoiceRemaining <= 0) {
            $returned = (float) ($sale['returned_amount'] ?? 0);
            if ($returned > 0) {
                throw new InvalidArgumentException('This invoice has no balance due (returned or already paid). Use Sale Returns only — not Payment & Receipt.');
            }
            throw new InvalidArgumentException('This invoice is already fully paid.');
        }
        if ($amount > $invoiceRemaining) {
            throw new InvalidArgumentException('Amount cannot exceed invoice balance due (PKR ' . number_format($invoiceRemaining, 2) . ').');
        }
        $invoiceOldBalance = $invoiceRemaining;
        $invoiceNewBalance = round($invoiceOldBalance - $amount, 2);
        $billNo = $sale['bill_no'] ?? '';
        $partyName = ledgerbook_customer_display_name($customer);
        $supplierId = 0;
        $purchaseId = 0;
    }

    $lock = $pdo->prepare("SELECT id, balance FROM chart_of_accounts WHERE id = ? FOR UPDATE");
    $lock->execute([(int) $partyCoa['id']]);
    $partyCoa = $lock->fetch(PDO::FETCH_ASSOC);

    $cashBank = ledgerbook_resolve_voucher_payment_account($pdo, $paymentAccountId, $paymentMethod);
    $paymentMethod = ledgerbook_payment_method_from_account($cashBank);
    $lockPay = $pdo->prepare("SELECT id, balance FROM chart_of_accounts WHERE id = ? FOR UPDATE");
    $lockPay->execute([(int) $cashBank['id']]);
    $cashBank = $lockPay->fetch(PDO::FETCH_ASSOC);

    $partyTotalBefore = round((float) ($partyCoa['balance'] ?? 0), 2);
    $partyTotalAfter = round($partyTotalBefore - $amount, 2);
    $voucherNo = ledgerbook_next_customer_payment_voucher_no($pdo, $entryType);

    if ($isSupplierPayment) {
        $debitId = (int) $partyCoa['id'];
        $creditId = (int) $cashBank['id'];
        $typeLabel = 'Supplier Payment';
    } else {
        $debitId = (int) $cashBank['id'];
        $creditId = (int) $partyCoa['id'];
        $typeLabel = 'Receipt';
    }

    $description = "Customer Payment Voucher - {$typeLabel} - {$voucherNo}";
    if ($billNo !== '') {
        $description .= " - Bill {$billNo}";
    }
    $description .= " - {$partyName}";
    if ($notes !== '') {
        $description .= ' — ' . $notes;
    }

    $tx = $pdo->prepare("INSERT INTO transactions (transaction_date, description, debit_account_id, credit_account_id, amount, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
    $tx->execute([$voucherDate, $description, $debitId, $creditId, $amount, $createdBy]);
    $transactionId = (int) $pdo->lastInsertId();

    if ($isSupplierPayment) {
        $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?")->execute([$amount, $debitId]);
        $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?")->execute([$amount, $creditId]);
    } else {
        $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ?, updated_at = NOW() WHERE id = ?")->execute([$amount, $debitId]);
        $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?")->execute([$amount, $creditId]);
    }

    $ins = $pdo->prepare("
        INSERT INTO customer_payment_vouchers
        (voucher_no, entry_type, payment_method, voucher_date, customer_id, supplier_id, sale_id, purchase_id, amount,
         old_balance, new_balance, customer_old_balance, customer_new_balance,
         notes, transaction_id, created_by, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
    ");
    $ins->execute([
        $voucherNo,
        $entryType,
        $paymentMethod,
        $voucherDate,
        $customerId > 0 ? $customerId : null,
        $supplierId > 0 ? $supplierId : null,
        $saleId > 0 ? $saleId : null,
        $purchaseId > 0 ? $purchaseId : null,
        $amount,
        $invoiceOldBalance,
        $invoiceNewBalance,
        $partyTotalBefore,
        $partyTotalAfter,
        $notes !== '' ? $notes : null,
        $transactionId,
        $createdBy,
    ]);
    $voucherId = (int) $pdo->lastInsertId();

    $pdo->commit();

    return $voucherId;
}

/**
 * Delete voucher and reverse its transaction (restore customer & cash/bank balances).
 */
function ledgerbook_delete_customer_payment_voucher($pdo, $id) {
    ledgerbook_ensure_customer_payment_vouchers_table($pdo);
    $id = (int) $id;
    if ($id <= 0) {
        throw new InvalidArgumentException('Invalid voucher.');
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT * FROM customer_payment_vouchers WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $voucher = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$voucher) {
        throw new InvalidArgumentException('Voucher not found.');
    }

    $transactionId = (int) ($voucher['transaction_id'] ?? 0);
    if ($transactionId <= 0) {
        $pdo->prepare("DELETE FROM customer_payment_vouchers WHERE id = ?")->execute([$id]);
        $pdo->commit();
        return true;
    }

    $txStmt = $pdo->prepare("SELECT * FROM transactions WHERE id = ? LIMIT 1");
    $txStmt->execute([$transactionId]);
    $tx = $txStmt->fetch(PDO::FETCH_ASSOC);
    if (!$tx) {
        $pdo->prepare("DELETE FROM customer_payment_vouchers WHERE id = ?")->execute([$id]);
        $pdo->commit();
        return true;
    }

    $amount = round((float) ($tx['amount'] ?? 0), 2);
    $debitId = (int) $tx['debit_account_id'];
    $creditId = (int) $tx['credit_account_id'];

    if ($amount > 0 && $debitId > 0 && $creditId > 0) {
        $pdo->prepare("SELECT id FROM chart_of_accounts WHERE id = ? FOR UPDATE")->execute([$debitId]);
        $pdo->prepare("SELECT id FROM chart_of_accounts WHERE id = ? FOR UPDATE")->execute([$creditId]);

        $pdo->prepare("UPDATE chart_of_accounts SET balance = balance - ?, updated_at = NOW() WHERE id = ?")
            ->execute([$amount, $debitId]);
        $pdo->prepare("UPDATE chart_of_accounts SET balance = balance + ?, updated_at = NOW() WHERE id = ?")
            ->execute([$amount, $creditId]);
    }

    $pdo->prepare("DELETE FROM transactions WHERE id = ?")->execute([$transactionId]);
    $pdo->prepare("DELETE FROM customer_payment_vouchers WHERE id = ?")->execute([$id]);

    $pdo->commit();
    return true;
}

function ledgerbook_load_customer_payment_voucher($pdo, $id) {
    ledgerbook_ensure_customer_payment_vouchers_table($pdo);
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $stmt = $pdo->prepare("
        SELECT v.*,
               c.title, c.first_name, c.last_name,
               s.bill_no AS sale_bill_no, s.sale_date, s.net_amount AS sale_net_amount,
               sup.person AS supplier_person, sup.title AS supplier_title,
               p.bill_no AS purchase_bill_no, p.purchase_date, p.total_amount AS purchase_total_amount
        FROM customer_payment_vouchers v
        LEFT JOIN customers c ON v.customer_id = c.id
        LEFT JOIN sales s ON v.sale_id = s.id
        LEFT JOIN suppliers sup ON v.supplier_id = sup.id
        LEFT JOIN purchases p ON v.purchase_id = p.id
        WHERE v.id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return null;
    }

    $isSupplier = strtoupper($row['entry_type'] ?? '') === 'SUPPLIER_PAYMENT';
    $row['is_supplier_voucher'] = $isSupplier;
    $row['party_name'] = ledgerbook_voucher_party_display_name($row);
    $row['customer_name'] = $row['party_name'];
    $row['bill_no'] = $isSupplier ? ($row['purchase_bill_no'] ?? '') : ($row['sale_bill_no'] ?? '');
    $row['sale_net_amount'] = $isSupplier ? ($row['purchase_total_amount'] ?? 0) : ($row['sale_net_amount'] ?? 0);
    $row['sale_date'] = $isSupplier ? ($row['purchase_date'] ?? '') : ($row['sale_date'] ?? '');
    $row['party_total_label'] = $isSupplier ? 'Supplier total balance (all bills)' : 'Customer total balance (all bills)';
    $row['party_after_label'] = $isSupplier ? 'Supplier total balance after this payment' : 'Customer total balance after this payment';

    if ($isSupplier) {
        $row['print_title'] = 'Supplier Payment Voucher';
        $row['amount_label'] = 'Amount Paid';
    } else {
        $row['print_title'] = 'Cash Receipt';
        $row['amount_label'] = 'Amount Received';
    }
    $row['balance_before_label'] = 'Balance Due on This Bill (Before)';
    $row['balance_after_label'] = 'Balance Due on This Bill (After)';

    if (empty($row['customer_old_balance']) && (float) ($row['amount'] ?? 0) > 0) {
        $row['customer_old_balance'] = (float) ($row['customer_new_balance'] ?? 0) + (float) ($row['amount'] ?? 0);
    }
    if ($row['customer_new_balance'] === null || $row['customer_new_balance'] === '') {
        $row['customer_new_balance'] = max(0, (float) $row['customer_old_balance'] - (float) ($row['amount'] ?? 0));
    }

    if ($isSupplier && (int) ($row['purchase_id'] ?? 0) > 0) {
        $bal = ledgerbook_purchase_invoice_balance_due($pdo, (int) $row['purchase_id'], (int) ($row['supplier_id'] ?? 0), (int) $row['id']);
        $row['sale_returned_amount'] = 0;
        $row['sale_paid_before'] = $bal ? $bal['paid_amount'] : 0;
    } elseif (!$isSupplier && (int) ($row['sale_id'] ?? 0) > 0) {
        $bal = ledgerbook_sale_invoice_balance_due($pdo, (int) $row['sale_id'], (int) ($row['customer_id'] ?? 0), (int) $row['id']);
        $row['sale_returned_amount'] = $bal ? $bal['returned_amount'] : 0;
        $row['sale_paid_before'] = $bal ? $bal['paid_amount'] : 0;
    } else {
        $row['sale_returned_amount'] = 0;
        $row['sale_paid_before'] = 0;
    }
    return $row;
}

function ledgerbook_render_customer_payment_voucher($voucher, $company, $autoPrint = true) {
    if (!$voucher) {
        return;
    }
    require_once __DIR__ . '/sale-receipt.php';

    $companyName = htmlspecialchars($company['title'] ?? 'Ledger Book');
    $slogan = htmlspecialchars($company['slogan'] ?? '');
    $address = htmlspecialchars($company['address'] ?? '');
    $contact = htmlspecialchars($company['contact'] ?? '');
    $email = htmlspecialchars($company['email'] ?? '');
    $logo = !empty($company['logo']) ? htmlspecialchars($company['logo']) : '';
    $isSupplierVoucher = !empty($voucher['is_supplier_voucher']);
    $accent = $isSupplierVoucher ? '#dc2626' : '#059669';
    ?>
    <style>
        .cpv-screen { max-width: 720px; margin: 0 auto 2rem; }
        .cpv-toolbar { display: flex; gap: 0.75rem; flex-wrap: wrap; margin-bottom: 1rem; }
        .cpv-toolbar .btn { padding: 0.75rem 1.5rem; border-radius: 10px; font-weight: 700; text-decoration: none; border: none; cursor: pointer; font-size: 0.95rem; color: white; }
        .btn-print-cpv { background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%); }
        .btn-back-cpv { background: #64748b; }
        .cpv-delete-form { display: inline; margin: 0; }
        .btn-delete-cpv { padding: 0.75rem 1.5rem; border-radius: 10px; font-weight: 700; border: none; cursor: pointer; font-size: 0.95rem; color: white; background: #dc2626; }
        .btn-delete-cpv:hover { background: #b91c1c; }
        .cpv-sheet { background: white; border: 1px solid #e2e8f0; border-radius: 12px; padding: 2rem; box-shadow: 0 4px 24px rgba(0,0,0,0.08); }
        .cpv-header { display: flex; justify-content: space-between; gap: 1rem; border-bottom: 3px solid <?php echo $accent; ?>; padding-bottom: 1rem; margin-bottom: 1rem; }
        .cpv-company h1 { margin: 0 0 0.35rem; font-size: 1.5rem; color: #0f172a; }
        .cpv-company p { margin: 0.15rem 0; color: #64748b; font-size: 0.85rem; }
        .cpv-logo { max-height: 60px; max-width: 160px; object-fit: contain; margin-bottom: 0.5rem; }
        .cpv-meta { text-align: right; font-size: 0.9rem; color: #334155; }
        .cpv-meta strong { display: block; color: #64748b; font-size: 0.7rem; text-transform: uppercase; }
        .cpv-title { text-align: center; font-size: 1.4rem; font-weight: 800; color: <?php echo $accent; ?>; margin: 1rem 0; text-transform: uppercase; }
        .cpv-customer { text-align: center; font-size: 1.1rem; font-weight: 700; color: #0f172a; margin-bottom: 0.5rem; }
        .cpv-bill-no { text-align: center; margin: 0 0 1rem; color: #475569; font-size: 0.95rem; }
        .cpv-section-label { font-size: 0.75rem; font-weight: 800; text-transform: uppercase; color: #64748b; margin: 1rem 0 0.5rem; letter-spacing: 0.5px; }
        .cpv-balances { width: 100%; border-collapse: collapse; margin: 0.5rem 0 1rem; font-size: 0.95rem; }
        .cpv-balances tr.cpv-total-row th { background: #eff6ff; color: #1e40af; }
        .cpv-balances tr.cpv-total-row td { background: #eff6ff; color: #1e40af; font-size: 1.2rem; }
        .cpv-balances tr.cpv-net-row th { background: #ecfdf5; color: #047857; font-size: 0.85rem; }
        .cpv-balances tr.cpv-net-row td { background: #ecfdf5; color: #047857; font-size: 1.25rem; }
        .cpv-balances th, .cpv-balances td { padding: 0.85rem 1rem; border: 1px solid #e2e8f0; }
        .cpv-balances th { background: #f8fafc; text-align: left; color: #475569; font-size: 0.8rem; text-transform: uppercase; width: 45%; }
        .cpv-balances td { text-align: right; font-weight: 700; color: #0f172a; }
        .cpv-balances tr.cpv-amount td { color: <?php echo $accent; ?>; font-size: 1.15rem; }
        .cpv-notes { margin-top: 1rem; padding: 0.75rem 1rem; background: #f8fafc; border-radius: 8px; font-size: 0.9rem; color: #475569; }
        .cpv-footer { margin-top: 1.5rem; text-align: center; font-size: 0.8rem; color: #94a3b8; border-top: 1px dashed #cbd5e1; padding-top: 1rem; }
        @media print {
            body * { visibility: hidden; }
            .cpv-sheet, .cpv-sheet * { visibility: visible; }
            .cpv-sheet { position: absolute; left: 0; top: 0; width: 100%; border: none; box-shadow: none; padding: 0.5rem; }
            .cpv-toolbar, .sidebar, .hamburger, .breadcrumb, .view-toggle { display: none !important; }
            .main-content { padding: 0 !important; margin: 0 !important; }
        }
    </style>
    <div class="cpv-screen">
        <div class="cpv-toolbar no-print">
            <button type="button" class="btn btn-print-cpv" onclick="window.print()">🖨️ Print Voucher</button>
            <a href="customer-payment-receipt.php?view=list" class="btn btn-back-cpv">← Back to List</a>
            <a href="customer-payment-receipt.php?view=new" class="btn btn-back-cpv" style="background:#1e40af;">+ New Entry</a>
            <form method="POST" action="customer-payment-receipt.php" class="cpv-delete-form" onsubmit="return confirm('Delete this voucher? Accounts will be reversed.');">
                <input type="hidden" name="delete_voucher" value="1">
                <input type="hidden" name="voucher_id" value="<?php echo (int) ($voucher['id'] ?? 0); ?>">
                <button type="submit" class="btn btn-delete-cpv">🗑️ Delete & Reverse</button>
            </form>
        </div>
        <div class="cpv-sheet" id="printCustomerVoucher">
            <div class="cpv-header">
                <div class="cpv-company">
                    <?php if ($logo): ?>
                        <img src="<?php echo BASE_PATH; ?>/<?php echo $logo; ?>" alt="Logo" class="cpv-logo">
                    <?php endif; ?>
                    <h1><?php echo $companyName; ?></h1>
                    <?php if ($slogan): ?><p><?php echo $slogan; ?></p><?php endif; ?>
                    <?php if ($address): ?><p><?php echo $address; ?></p><?php endif; ?>
                    <?php if ($contact): ?><p>Tel: <?php echo $contact; ?></p><?php endif; ?>
                </div>
                <div class="cpv-meta">
                    <p><strong>Voucher No</strong><?php echo htmlspecialchars($voucher['voucher_no']); ?></p>
                    <p><strong>Date</strong><?php echo date('d-m-Y', strtotime($voucher['voucher_date'])); ?></p>
                </div>
            </div>
            <div class="cpv-title"><?php echo htmlspecialchars($voucher['print_title']); ?></div>
            <div class="cpv-customer"><?php echo htmlspecialchars($voucher['party_name'] ?? $voucher['customer_name']); ?></div>
            <p class="cpv-section-label"><?php echo htmlspecialchars($voucher['party_total_label'] ?? 'Customer total balance (all bills)'); ?></p>
            <table class="cpv-balances">
                <tr class="cpv-total-row">
                    <th>Total balance before this payment</th>
                    <td>PKR <?php echo number_format((float) $voucher['customer_old_balance'], 2); ?></td>
                </tr>
            </table>
            <?php if (!empty($voucher['bill_no'])): ?>
            <p class="cpv-section-label">This invoice</p>
            <table class="cpv-balances">
                <tr><th>Bill / Invoice No</th><td><?php echo htmlspecialchars($voucher['bill_no']); ?></td></tr>
                <?php if (!empty($voucher['sale_date'])): ?>
                <tr><th>Sale date</th><td><?php echo date('d-m-Y', strtotime($voucher['sale_date'])); ?></td></tr>
                <?php endif; ?>
                <tr><th>Bill amount</th><td>PKR <?php echo number_format((float) ($voucher['sale_net_amount'] ?? 0), 2); ?></td></tr>
                <?php if ((float) ($voucher['sale_returned_amount'] ?? 0) > 0): ?>
                <tr><th>Returned (this bill)</th><td>PKR <?php echo number_format((float) $voucher['sale_returned_amount'], 2); ?></td></tr>
                <?php endif; ?>
                <?php if ((float) ($voucher['sale_paid_before'] ?? 0) > 0): ?>
                <tr><th>Paid before (this bill)</th><td>PKR <?php echo number_format((float) $voucher['sale_paid_before'], 2); ?></td></tr>
                <?php endif; ?>
                <tr>
                    <th><?php echo htmlspecialchars($voucher['balance_before_label']); ?></th>
                    <td>PKR <?php echo number_format((float) $voucher['old_balance'], 2); ?></td>
                </tr>
                <tr class="cpv-amount">
                    <th><?php echo htmlspecialchars($voucher['amount_label']); ?></th>
                    <td>PKR <?php echo number_format((float) $voucher['amount'], 2); ?></td>
                </tr>
                <tr>
                    <th><?php echo htmlspecialchars($voucher['balance_after_label']); ?></th>
                    <td>PKR <?php echo number_format((float) $voucher['new_balance'], 2); ?></td>
                </tr>
            </table>
            <?php endif; ?>
            <p class="cpv-section-label">Net balance remaining (<?php echo $isSupplierVoucher ? 'supplier' : 'customer'; ?> total)</p>
            <table class="cpv-balances">
                <tr class="cpv-net-row">
                    <th><?php echo htmlspecialchars($voucher['party_after_label'] ?? 'Total balance after this payment'); ?></th>
                    <td>PKR <?php echo number_format((float) $voucher['customer_new_balance'], 2); ?></td>
                </tr>
            </table>
            <?php if (!empty($voucher['notes'])): ?>
                <div class="cpv-notes"><strong>Remarks:</strong> <?php echo nl2br(htmlspecialchars($voucher['notes'])); ?></div>
            <?php endif; ?>
            <div class="cpv-footer">Customer copy — <?php echo date('d-m-Y H:i'); ?></div>
        </div>
    </div>
    <?php if ($autoPrint): ?>
    <script>window.addEventListener('load', function() { setTimeout(function() { window.print(); }, 400); });</script>
    <?php endif; ?>
    <?php
}
