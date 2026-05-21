<?php
require '../config.php';

try {
    $pdo->beginTransaction();
    
    // Create Inventory subcategory if not exists
    $stmt = $pdo->prepare("SELECT id FROM subcategories WHERE name = ? LIMIT 1");
    $stmt->execute(['Inventory']);
    $inventorySubcat = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$inventorySubcat) {
        $stmt = $pdo->prepare("INSERT INTO subcategories (name, created_at, updated_at) VALUES (?, NOW(), NOW())");
        $stmt->execute(['Inventory']);
        $inventorySubcatId = $pdo->lastInsertId();
        echo "Created 'Inventory' subcategory with ID: $inventorySubcatId<br>";
    } else {
        $inventorySubcatId = $inventorySubcat['id'];
        echo "Found existing 'Inventory' subcategory with ID: $inventorySubcatId<br>";
    }
    
    // Create Stock account if not exists
    $stmt = $pdo->prepare("SELECT id FROM chart_of_accounts WHERE code = ? LIMIT 1");
    $stmt->execute(['1300']);
    $stockAccount = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$stockAccount) {
        $stmt = $pdo->prepare("INSERT INTO chart_of_accounts (code, name, type, parent_id, balance, status, created_at, updated_at) VALUES (?, ?, 'ASSET', ?, 0, 'ACTIVE', NOW(), NOW())");
        $stmt->execute(['1300', 'Stock', $inventorySubcatId]);
        echo "Created 'Stock' account with code 1300<br>";
    } else {
        echo "Found existing 'Stock' account<br>";
        // Update parent_id to Inventory subcategory if not set
        $stmt = $pdo->prepare("UPDATE chart_of_accounts SET parent_id = ?, updated_at = NOW() WHERE code = ? AND (parent_id IS NULL OR parent_id != ?)");
        $stmt->execute([$inventorySubcatId, '1300', $inventorySubcatId]);
        echo "Ensured Stock account has Inventory subcategory<br>";
    }
    
    $pdo->commit();
    echo "<br>All setup completed successfully!";
    
} catch(PDOException $e) {
    $pdo->rollBack();
    echo "Error: " . $e->getMessage();
}
?>