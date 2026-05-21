<?php
session_start();
require '../config.php';
require_once '../includes/permissions.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id']) || !hasPermission('customers')) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden', 'purchases' => []]);
    exit;
}

require_once __DIR__ . '/../includes/customer-payment-voucher.php';
ledgerbook_ensure_customer_payment_vouchers_table($pdo);

$supplierId = isset($_GET['supplier_id']) ? (int) $_GET['supplier_id'] : 0;
if ($supplierId <= 0) {
    echo json_encode(['purchases' => []]);
    exit;
}

try {
    $supplierTotal = ledgerbook_get_supplier_total_balance($pdo, $supplierId);
    $purchases = ledgerbook_fetch_payable_purchases_for_supplier($pdo, $supplierId);
    $out = [];
    foreach ($purchases as $p) {
        $out[] = [
            'id' => (int) $p['id'],
            'bill_no' => $p['bill_no'] ?? '',
            'purchase_date' => $p['purchase_date'] ?? '',
            'net_amount' => (float) ($p['net_amount'] ?? $p['total_amount'] ?? 0),
            'paid_amount' => (float) ($p['paid_amount'] ?? 0),
            'returned_amount' => 0,
            'remaining' => (float) ($p['remaining'] ?? 0),
        ];
    }
    echo json_encode([
        'purchases' => $out,
        'supplier_total_balance' => $supplierTotal,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage(), 'purchases' => []]);
}
