<?php

function ledgerbook_voucher_accounts_json(array $accounts): string
{
    return json_encode(array_values(array_map(static function ($acc) {
        return [
            'id' => (string) ($acc['id'] ?? ''),
            'code' => (string) ($acc['code'] ?? ''),
            'name' => (string) ($acc['name'] ?? ''),
            'label' => ($acc['code'] ?? '') . ' - ' . ($acc['name'] ?? ''),
        ];
    }, $accounts)), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
}

function ledgerbook_voucher_account_search_styles(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    ?>
    <style>
        .account-search-wrap { position: relative; width: 100%; }
        .account-search-input { width: 100%; }
        .account-search-list {
            display: none;
            position: absolute;
            left: 0;
            right: 0;
            top: calc(100% + 4px);
            z-index: 100;
            max-height: 220px;
            overflow-y: auto;
            margin: 0;
            padding: 0;
            list-style: none;
            background: #1e293b;
            border: 2px solid rgba(59, 130, 246, 0.5);
            border-radius: 10px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.45);
        }
        .account-search-list.open { display: block; }
        .account-search-option {
            padding: 0.55rem 0.75rem;
            font-size: 0.9rem;
            color: var(--text-primary);
            cursor: pointer;
            border-bottom: 1px solid rgba(255, 255, 255, 0.06);
        }
        .account-search-option:hover,
        .account-search-option.active {
            background: rgba(59, 130, 246, 0.25);
            color: #fff;
        }
        .account-search-empty {
            padding: 0.65rem 0.75rem;
            color: var(--text-secondary);
            font-size: 0.85rem;
        }
    </style>
    <?php
}

function ledgerbook_render_voucher_account_search_field(string $label, string $side): void
{
    $side = $side === 'credit' ? 'credit' : 'debit';
    $searchId = $side . 'AccountSearch';
    $pickerId = $side . 'AccountPicker';
    $listId = $side . 'AccountList';
    $hiddenId = $side . 'AccountId';
    ?>
    <div class="form-group">
        <label for="<?php echo htmlspecialchars($searchId); ?>"><?php echo htmlspecialchars($label); ?></label>
        <div class="account-search-wrap" id="<?php echo htmlspecialchars($pickerId); ?>">
            <input type="text" id="<?php echo htmlspecialchars($searchId); ?>" class="account-search-input" placeholder="Search code or name..." autocomplete="off">
            <input type="hidden" id="<?php echo htmlspecialchars($hiddenId); ?>" value="">
            <ul class="account-search-list" id="<?php echo htmlspecialchars($listId); ?>" role="listbox"></ul>
        </div>
    </div>
    <?php
}
