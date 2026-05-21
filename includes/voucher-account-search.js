(function (global) {
    const instances = {};

    function init(options) {
        const side = options.side === 'credit' ? 'credit' : 'debit';
        const accounts = options.accounts || [];
        const searchId = side + 'AccountSearch';
        const hiddenId = side + 'AccountId';
        const listId = side + 'AccountList';
        const pickerId = side + 'AccountPicker';
        const input = document.getElementById(searchId);
        const list = document.getElementById(listId);
        const picker = document.getElementById(pickerId);
        const hidden = document.getElementById(hiddenId);

        if (!input || !list || !picker || !hidden) {
            return null;
        }

        let selected = null;
        let highlight = -1;

        function clearSelection() {
            selected = null;
            hidden.value = '';
        }

        function selectAccount(acc) {
            selected = acc;
            hidden.value = acc.id;
            input.value = acc.label;
            list.classList.remove('open');
            highlight = -1;
        }

        function renderList(query) {
            const q = (query || '').toLowerCase().trim();
            const matches = accounts.filter(function (acc) {
                if (!q) {
                    return true;
                }
                const hay = (acc.code + ' ' + acc.name + ' ' + acc.label).toLowerCase();
                return hay.indexOf(q) !== -1;
            }).slice(0, 80);

            list.innerHTML = '';
            if (!matches.length) {
                const empty = document.createElement('li');
                empty.className = 'account-search-empty';
                empty.textContent = 'No account found';
                list.appendChild(empty);
                return;
            }

            matches.forEach(function (acc, index) {
                const li = document.createElement('li');
                li.className = 'account-search-option' + (index === highlight ? ' active' : '');
                li.textContent = acc.label;
                li.setAttribute('role', 'option');
                li.addEventListener('mousedown', function (e) {
                    e.preventDefault();
                    selectAccount(acc);
                });
                list.appendChild(li);
            });
        }

        function pickHighlighted() {
            const options = list.querySelectorAll('.account-search-option');
            if (!options.length) {
                return false;
            }
            const idx = highlight >= 0 ? highlight : 0;
            const label = options[idx].textContent;
            const acc = accounts.find(function (a) {
                return a.label === label;
            });
            if (acc) {
                selectAccount(acc);
                return true;
            }
            return false;
        }

        function resolveSelected() {
            if (selected) {
                return selected;
            }
            if (hidden.value) {
                const found = accounts.find(function (a) {
                    return a.id === hidden.value;
                });
                if (found) {
                    selected = found;
                    return found;
                }
            }
            const q = input.value.trim().toLowerCase();
            if (q) {
                const exact = accounts.find(function (a) {
                    return a.label.toLowerCase() === q || a.code.toLowerCase() === q;
                });
                if (exact) {
                    selectAccount(exact);
                    return exact;
                }
            }
            return null;
        }

        input.addEventListener('focus', function () {
            renderList(input.value);
            list.classList.add('open');
        });

        input.addEventListener('input', function () {
            clearSelection();
            highlight = -1;
            renderList(input.value);
            list.classList.add('open');
        });

        const enterAfterAccount = options.enterAfterAccount || '';

        input.addEventListener('keydown', function (e) {
            const optionNodes = list.querySelectorAll('.account-search-option');
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (!list.classList.contains('open')) {
                    list.classList.add('open');
                    renderList(input.value);
                }
                if (optionNodes.length) {
                    highlight = Math.min(highlight + 1, optionNodes.length - 1);
                    renderList(input.value);
                }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (optionNodes.length) {
                    highlight = Math.max(highlight - 1, 0);
                    renderList(input.value);
                }
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (list.classList.contains('open') && optionNodes.length) {
                    pickHighlighted();
                }
                if (enterAfterAccount && document.getElementById(enterAfterAccount)) {
                    document.getElementById(enterAfterAccount).focus();
                }
            } else if (e.key === 'Escape') {
                list.classList.remove('open');
            }
        });

        document.addEventListener('click', function (e) {
            if (!picker.contains(e.target)) {
                list.classList.remove('open');
            }
        });

        const enterFlow = options.enterFlow || [];
        enterFlow.forEach(function (fieldId, index) {
            const el = document.getElementById(fieldId);
            if (!el) {
                return;
            }
            el.addEventListener('keydown', function (e) {
                if (e.key !== 'Enter') {
                    return;
                }
                e.preventDefault();
                if (index < enterFlow.length - 1) {
                    const next = document.getElementById(enterFlow[index + 1]);
                    if (next) {
                        next.focus();
                    }
                } else if (typeof options.onComplete === 'function') {
                    options.onComplete();
                }
            });
        });

        const api = {
            side: side,
            resolveSelected: resolveSelected,
            clear: function () {
                clearSelection();
                input.value = '';
            },
            focus: function () {
                input.focus();
            },
            getInput: function () {
                return input;
            }
        };

        instances[side] = api;
        return api;
    }

    global.LedgerbookVoucherAccountSearch = {
        init: init,
        get: function (side) {
            return instances[side === 'credit' ? 'credit' : 'debit'] || null;
        }
    };
})(window);
