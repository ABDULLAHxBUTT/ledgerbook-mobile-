<?php

require_once __DIR__ . '/voucher-account-search.php';

function ledgerbook_voucher_customers_json(array $customers): string
{
    $rows = [];
    foreach ($customers as $c) {
        $name = ledgerbook_customer_display_name($c);
        $code = ledgerbook_customer_account_code($c['id']);
        $rows[] = [
            'id' => (string) ($c['id'] ?? ''),
            'code' => (string) $code,
            'name' => (string) $name,
            'label' => (string) $name,
            'totalBalance' => round((float) ($c['account_balance'] ?? 0), 2),
        ];
    }
    return json_encode($rows, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
}

function ledgerbook_voucher_suppliers_json(array $suppliers): string
{
    $rows = [];
    foreach ($suppliers as $s) {
        $name = ledgerbook_supplier_display_name($s);
        $code = ledgerbook_supplier_account_code($s['id']);
        $rows[] = [
            'id' => (string) ($s['id'] ?? ''),
            'code' => (string) $code,
            'name' => (string) $name,
            'label' => (string) $name,
            'totalBalance' => round((float) ($s['account_balance'] ?? 0), 2),
        ];
    }
    return json_encode($rows, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
}

function ledgerbook_render_voucher_party_search_field(string $label, string $side, string $hiddenName): void
{
    $side = $side === 'supplier' ? 'supplier' : 'customer';
    $searchId = $side . 'PartySearch';
    $pickerId = $side . 'PartyPicker';
    $listId = $side . 'PartyList';
    $hiddenId = $side === 'supplier' ? 'supplier_id' : 'customer_id';
    ?>
    <label for="<?php echo htmlspecialchars($searchId); ?>"><?php echo htmlspecialchars($label); ?></label>
    <div class="account-search-wrap" id="<?php echo htmlspecialchars($pickerId); ?>">
        <input type="text" id="<?php echo htmlspecialchars($searchId); ?>" class="account-search-input" placeholder="Search name or account code..." autocomplete="off">
        <input type="hidden" name="<?php echo htmlspecialchars($hiddenName); ?>" id="<?php echo htmlspecialchars($hiddenId); ?>" value="">
        <ul class="account-search-list" id="<?php echo htmlspecialchars($listId); ?>" role="listbox"></ul>
    </div>
    <?php
}
