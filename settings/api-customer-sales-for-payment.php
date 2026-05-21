<?php
session_start();
require '../config.php';
require_once '../includes/permissions.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id']) || !hasPermission('customers')) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden', 'sales' => []]);
    exit;
}

require_once __DIR__ . '/../includes/customer-payment-voucher.php';
ledgerbook_ensure_customer_payment_vouchers_table($pdo);

$customerId = isset($_GET['customer_id']) ? (int) $_GET['customer_id'] : 0;
if ($customerId <= 0) {
    echo json_encode(['sales' => []]);
    exit;
}

try {
    $customerTotal = ledgerbook_get_customer_total_balance($pdo, $customerId);
    $sales = ledgerbook_fetch_payable_sales_for_customer($pdo, $customerId);
    $out = [];
    foreach ($sales as $s) {
        $out[] = [
            'id' => (int) $s['id'],
            'bill_no' => $s['bill_no'] ?? '',
            'sale_date' => $s['sale_date'] ?? '',
            'net_amount' => (float) ($s['net_amount'] ?? 0),
            'paid_amount' => (float) ($s['paid_amount'] ?? 0),
            'returned_amount' => (float) ($s['returned_amount'] ?? 0),
            'remaining' => (float) ($s['remaining'] ?? 0),
        ];
    }
    echo json_encode([
        'sales' => $out,
        'customer_total_balance' => $customerTotal,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage(), 'sales' => []]);
}
