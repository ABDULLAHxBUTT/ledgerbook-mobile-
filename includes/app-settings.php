<?php

function ledgerbook_ensure_app_settings($pdo) {
    static $done = false;
    if ($done) {
        return;
    }
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `app_settings` (
              `setting_key` varchar(100) NOT NULL,
              `setting_value` text,
              `updated_at` datetime NOT NULL,
              PRIMARY KEY (`setting_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8
        ");
    } catch (PDOException $e) {
    }
    $done = true;
}

function ledgerbook_get_app_setting($pdo, $key, $default = '') {
    ledgerbook_ensure_app_settings($pdo);
    try {
        $stmt = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        return $val !== false ? (string) $val : $default;
    } catch (PDOException $e) {
        return $default;
    }
}

function ledgerbook_set_app_setting($pdo, $key, $value) {
    ledgerbook_ensure_app_settings($pdo);
    $stmt = $pdo->prepare("
        INSERT INTO app_settings (setting_key, setting_value, updated_at)
        VALUES (?, ?, NOW())
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
    ");
    $stmt->execute([$key, $value]);
}

function ledgerbook_delete_app_setting($pdo, $key) {
    ledgerbook_ensure_app_settings($pdo);
    $stmt = $pdo->prepare('DELETE FROM app_settings WHERE setting_key = ?');
    $stmt->execute([$key]);
}

const LEDGERBOOK_DEFAULT_SALE_NOTES_KEY = 'default_sale_notes';
const LEDGERBOOK_DEFAULT_SALE_RETURN_NOTES_KEY = 'default_sale_return_notes';
