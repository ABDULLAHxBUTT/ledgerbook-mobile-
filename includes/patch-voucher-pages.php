<?php

function patch_number_to_words($content) {
    $content = preg_replace('/function numberToWords\(\$number\)/', 'function numberToWords($number, $appendOnly = true)', $content, 1);
    $content = str_replace('return $negative . numberToWords(abs($number));', 'return $negative . numberToWords(abs($number), false);', $content);
    $content = preg_replace('/numberToWords\(\$remainder\)(?!\s*,)/', 'numberToWords($remainder, false)', $content);
    $content = preg_replace('/numberToWords\(\$numBaseUnits\)(?!\s*,)/', 'numberToWords($numBaseUnits, false)', $content);
    $content = str_replace("return ucwords(\$string) . ' Only';", "return ucwords(\$string) . (\$appendOnly ? ' Only' : '');", $content);
    $content = preg_replace('/\$hundreds = \$number \/ 100;/', '$hundreds = (int) ($number / 100);', $content, 1);
    return $content;
}

function patch_file($path, $voucherType) {
    $content = file_get_contents($path);
    $content = patch_number_to_words($content);

    if (strpos($content, 'ledgerbook-voucher-print.php') === false) {
        $insert = "\nrequire_once __DIR__ . '/../includes/ledgerbook-voucher-print.php';\n\n";
        $insert .= "if (isset(\$_GET['print_voucher']) && !empty(\$_GET['print_voucher'])) {\n";
        $insert .= "    \$printData = ledgerbook_prepare_voucher_print(\$pdo, trim(\$_GET['print_voucher']), '{$voucherType}', 'numberToWords');\n";
        $insert .= "    if (\$printData) {\n";
        $insert .= "        ledgerbook_render_voucher_print(\$printData, ledgerbook_get_company_for_voucher(\$pdo), true);\n";
        $insert .= "        exit;\n";
        $insert .= "    }\n";
        $insert .= "}\n\n";
        $content = preg_replace('/\nif \(\$_SERVER\[\'REQUEST_METHOD\'\] == \'POST\' && isset\(\$_POST\[\'save_voucher\'\]\)\)/', $insert . '$0', $content, 1);
    }

    $content = preg_replace(
        '/\$pdo->commit\(\);\s*\$_SESSION\[\'success\'\] = \'([^\']+)\';\s*\$_SESSION\[\'saved_voucher_no\'\] = \$voucherNo;\s*\$_SESSION\[\'saved_do_print\'\] = \$doPrint;\s*header\(\'Location: [^\']+\'\);/s',
        "\$pdo->commit();\n            if (\$doPrint) {\n                header('Location: ' . basename(__FILE__) . '?print_voucher=' . urlencode(\$voucherNo));\n                exit;\n            }\n            \$_SESSION['success'] = '$1';\n            header('Location: ' . basename(__FILE__));",
        $content,
        1
    );

  $sessionBlock = <<<'PHP'
if (isset($_SESSION['success'])) {
    $success = $_SESSION['success'];
    unset($_SESSION['success']);
}

PHP;
    $content = preg_replace(
        '/if \(isset\(\$_SESSION\[\'success\'\]\)\) \{.*?\n\}/s',
        $sessionBlock,
        $content,
        1
    );

    $content = preg_replace(
        '/if \(isset\(\$_GET\[\'print_voucher\'\]\).*?(?=\n\$cashAccount|\n\$bankAccount|\n\$accounts)/s',
        '',
        $content,
        1
    );

    $content = preg_replace(
        '/\n<\?php if \(\$savedVoucher\): \?>.*?<\?php endif; \?>\n/s',
        "\n",
        $content,
        1
    );

    $content = preg_replace(
        '/\n    function printVoucher\(\) \{\s*window\.print\(\);\s*\}\n/',
        "\n",
        $content,
        1
    );

    file_put_contents($path, $content);
    echo "patched: $path\n";
}

$base = dirname(__DIR__) . '/settings/';
patch_file($base . 'cash-payment.php', 'CASH_PAYMENT');
patch_file($base . 'bank-payment.php', 'BANK_PAYMENT');
patch_file($base . 'bank-receipt.php', 'BANK_RECEIPT');

// cash-receipt.php - update require path only
$cr = file_get_contents($base . 'cash-receipt.php');
$cr = str_replace('cash-receipt-voucher-print.php', 'ledgerbook-voucher-print.php', $cr);
$cr = str_replace(
    "ledgerbook_prepare_cash_receipt_voucher_print(\$pdo, trim(\$_GET['print_voucher']), 'numberToWords');",
    "ledgerbook_prepare_voucher_print(\$pdo, trim(\$_GET['print_voucher']), 'CASH_RECEIPT', 'numberToWords');",
    $cr
);
$cr = str_replace(
    'ledgerbook_render_cash_receipt_voucher_print($printData, ledgerbook_get_company_for_voucher($pdo), true);',
    'ledgerbook_render_voucher_print($printData, ledgerbook_get_company_for_voucher($pdo), true);',
    $cr
);
file_put_contents($base . 'cash-receipt.php', $cr);
echo "patched: cash-receipt.php\n";
