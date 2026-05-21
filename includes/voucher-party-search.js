(function (global) {
    const instances = {};

    function init(options) {
        const key = options.key || 'party';
        const parties = options.parties || [];
        const searchId = options.searchId;
        const hiddenId = options.hiddenId;
        const listId = options.listId;
        const pickerId = options.pickerId;
        const input = document.getElementById(searchId);
        const list = document.getElementById(listId);
        const picker = document.getElementById(pickerId);
        const hidden = document.getElementById(hiddenId);

        if (!input || !list || !picker || !hidden) {
            return null;
        }

        let selected = null;
        let highlight = -1;

        function fireChange() {
            hidden.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function clearSelection() {
            selected = null;
            hidden.value = '';
        }

        function selectParty(party) {
            selected = party;
            hidden.value = party.id;
            input.value = party.label;
            list.classList.remove('open');
            highlight = -1;
            fireChange();
            if (typeof options.onSelect === 'function') {
                options.onSelect(party);
            }
        }

        function renderList(query) {
            const q = (query || '').toLowerCase().trim();
            const matches = parties.filter(function (p) {
                if (!q) {
                    return true;
                }
                const hay = (p.code + ' ' + p.name + ' ' + p.label).toLowerCase();
                return hay.indexOf(q) !== -1;
            }).slice(0, 80);

            list.innerHTML = '';
            if (!matches.length) {
                const empty = document.createElement('li');
                empty.className = 'account-search-empty';
                empty.textContent = 'No match found';
                list.appendChild(empty);
                return;
            }

            matches.forEach(function (p, index) {
                const li = document.createElement('li');
                li.className = 'account-search-option' + (index === highlight ? ' active' : '');
                li.textContent = p.label;
                li.setAttribute('role', 'option');
                li.addEventListener('mousedown', function (e) {
                    e.preventDefault();
                    selectParty(p);
                });
                list.appendChild(li);
            });
        }

        function pickHighlighted() {
            const nodes = list.querySelectorAll('.account-search-option');
            if (!nodes.length) {
                return false;
            }
            const idx = highlight >= 0 ? highlight : 0;
            const label = nodes[idx].textContent;
            const party = parties.find(function (p) {
                return p.label === label;
            });
            if (party) {
                selectParty(party);
                return true;
            }
            return false;
        }

        function resolveSelected() {
            if (selected) {
                return selected;
            }
            if (hidden.value) {
                const found = parties.find(function (p) {
                    return String(p.id) === String(hidden.value);
                });
                if (found) {
                    selected = found;
                    return found;
                }
            }
            const q = input.value.trim().toLowerCase();
            if (q) {
                const exact = parties.find(function (p) {
                    return p.label.toLowerCase() === q || p.code.toLowerCase() === q || p.name.toLowerCase() === q;
                });
                if (exact) {
                    selectParty(exact);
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

        input.addEventListener('keydown', function (e) {
            const nodes = list.querySelectorAll('.account-search-option');
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (!list.classList.contains('open')) {
                    list.classList.add('open');
                    renderList(input.value);
                }
                if (nodes.length) {
                    highlight = Math.min(highlight + 1, nodes.length - 1);
                    renderList(input.value);
                }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (nodes.length) {
                    highlight = Math.max(highlight - 1, 0);
                    renderList(input.value);
                }
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (list.classList.contains('open') && nodes.length) {
                    pickHighlighted();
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

        const api = {
            key: key,
            resolveSelected: resolveSelected,
            clear: function () {
                clearSelection();
                input.value = '';
                fireChange();
            },
            focus: function () {
                input.focus();
            },
            setById: function (id) {
                if (!id) {
                    api.clear();
                    return;
                }
                const party = parties.find(function (p) {
                    return String(p.id) === String(id);
                });
                if (party) {
                    selectParty(party);
                }
            }
        };

        instances[key] = api;
        return api;
    }

    global.LedgerbookVoucherPartySearch = {
        init: init,
        get: function (key) {
            return instances[key] || null;
        }
    };
})(window);
