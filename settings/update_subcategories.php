<?php
require '../config.php';

try {
    $pdo->beginTransaction();
    
    // Check if "Supplier" subcategory exists, if not create it
    $stmt = $pdo->prepare("SELECT id FROM subcategories WHERE name = ? LIMIT 1");
    $stmt->execute(['Supplier']);
    $supplierSubcat = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$supplierSubcat) {
        $stmt = $pdo->prepare("INSERT INTO subcategories (name, created_at, updated_at) VALUES (?, NOW(), NOW())");
        $stmt->execute(['Supplier']);
        $supplierSubcatId = $pdo->lastInsertId();
        echo "Created 'Supplier' subcategory with ID: $supplierSubcatId<br>";
    } else {
        $supplierSubcatId = $supplierSubcat['id'];
        echo "Found existing 'Supplier' subcategory with ID: $supplierSubcatId<br>";
    }
    
    // Get VENDOR subcategory ID if it exists
    $stmt = $pdo->prepare("SELECT id FROM subcategories WHERE name = ? LIMIT 1");
    $stmt->execute(['VENDOR']);
    $vendorSubcat = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($vendorSubcat) {
        $vendorSubcatId = $vendorSubcat['id'];
        echo "Found existing 'VENDOR' subcategory with ID: $vendorSubcatId<br>";
        
        // Update all accounts using VENDOR to use Supplier
        $stmt = $pdo->prepare("UPDATE chart_of_accounts SET parent_id = ?, updated_at = NOW() WHERE parent_id = ?");
        $stmt->execute([$supplierSubcatId, $vendorSubcatId]);
        $count = $stmt->rowCount();
        echo "Updated $count accounts from 'VENDOR' to 'Supplier'<br>";
        
        // Delete the old VENDOR subcategory
        $stmt = $pdo->prepare("DELETE FROM subcategories WHERE id = ?");
        $stmt->execute([$vendorSubcatId]);
        echo "Deleted 'VENDOR' subcategory<br>";
    } else {
        echo "No 'VENDOR' subcategory found<br>";
    }
    
    $pdo->commit();
    echo "<br>All operations completed successfully!";
    
} catch(PDOException $e) {
    $pdo->rollBack();
    echo "Error: " . $e->getMessage();
}
?>