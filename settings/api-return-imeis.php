<?php
session_start();
require '../config.php';
require_once __DIR__ . '/../includes/sale-receipt.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized', 'imeis' => []]);
    exit;
}

$customerId = isset($_GET['customer_id']) ? (int) $_GET['customer_id'] : 0;
$itemId = isset($_GET['item_id']) ? (int) $_GET['item_id'] : 0;

ledgerbook_ensure_sale_imei_columns($pdo);
$imeis = ledgerbook_fetch_returnable_imeis($pdo, $customerId, $itemId);

echo json_encode(['imeis' => $imeis]);
