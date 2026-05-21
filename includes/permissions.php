<?php
if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/config.php';
}

function hasPermission($permission) {
    if (!isset($_SESSION['user_id'])) {
        return false;
    }
    
    // Admin has all permissions
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
        return true;
    }
    
    // Check if user has the specific permission
    if (isset($_SESSION['permissions'])) {
        $permissions = json_decode($_SESSION['permissions'], true);
        return is_array($permissions) && in_array($permission, $permissions);
    }
    
    return false;
}

function requirePermission($permission) {
    if (!hasPermission($permission)) {
        header('Location: ' . base_url('index.php'));
        exit;
    }
}

function loadUserPermissions($pdo, $userId) {
    $stmt = $pdo->prepare("SELECT role, permissions FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user) {
        $_SESSION['role'] = $user['role'] ?? 'user';
        $_SESSION['permissions'] = $user['permissions'] ?? null;
    }
}
?>
