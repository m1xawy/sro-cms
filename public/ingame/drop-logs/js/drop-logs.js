document.addEventListener('DOMContentLoaded', function () {
    var rowsEl = document.getElementById('dropRows');
    var scrollEl = document.getElementById('dropScroll');
    var filterClass = document.getElementById('filterClass');
    var filterType = document.getElementById('filterType');
    var filterDegree = document.getElementById('filterDegree');
    var onlySos = document.getElementById('onlySos');
    var onlySom = document.getElementById('onlySom');
    var onlySun = document.getElementById('onlySun');
    var searchInput = document.getElementById('searchInput');
    var searchForm = document.getElementById('searchForm');
    var head = document.getElementById('dropTableHead');

    var allData = [];
    var sortState = { key: 'date', dir: 'desc' };
    var isLoading = false;

    // Filter definitions (ported from old native script.js)
    var filterDefinitions = {
        degrees: [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12],
        weaponTypes: [
            { code: '', name: 'Choose' }, { code: 'blade', name: 'Blade' }, { code: 'bow', name: 'Bow' },
            { code: 'glavie', name: 'Glavie' }, { code: 'spear', name: 'Spear' }, { code: 'sword', name: 'Sword' }
        ],
        euWeaponTypes: [
            { code: '', name: 'Choose' }, { code: 'axe', name: 'Axe' }, { code: 'crossbow', name: 'Crossbow' },
            { code: 'dagger', name: 'Dagger' }, { code: 'darkstaff', name: 'Dark Staff' }, { code: 'harp', name: 'Harp' },
            { code: 'staff', name: 'Staff' }, { code: 'sword', name: 'Sword' }, { code: 'tstaff', name: 'Two-Hand Staff' },
            { code: 'tsword', name: 'Two-Hand Sword' }
        ],
        armorTypes: [
            { code: '', name: 'Choose' }, { code: 'clothes', name: 'Clothes' },
            { code: 'heavy', name: 'Heavy' }, { code: 'light', name: 'Light' }
        ],
        accessoryTypes: [
            { code: '', name: 'Choose' }, { code: 'earring', name: 'Earring' },
            { code: 'necklace', name: 'Necklace' }, { code: 'ring', name: 'Ring' }
        ]
    };

    var classPatterns = {
        'CH_WEAPON': function(code) { return code.indexOf('ITEM_CH_') === 0 && (code.indexOf('BLADE') >= 0 || code.indexOf('BOW') >= 0 || code.indexOf('SPEAR') >= 0 || code.indexOf('SWORD') >= 0 || code.indexOf('TBLADE') >= 0); },
        'EU_WEAPON': function(code) { return code.indexOf('ITEM_EU_') === 0 && (code.indexOf('AXE') >= 0 || code.indexOf('CROSSBOW') >= 0 || code.indexOf('DAGGER') >= 0 || code.indexOf('DARKSTAFF') >= 0 || code.indexOf('HARP') >= 0 || code.indexOf('STAFF') >= 0 || code.indexOf('SWORD') >= 0 || code.indexOf('TSTAFF') >= 0 || code.indexOf('TSWORD') >= 0); },
        'CH_ARMOR': function(code) { return code.indexOf('ITEM_CH_') === 0 && (code.indexOf('CLOTHES') >= 0 || code.indexOf('HEAVY') >= 0 || code.indexOf('LIGHT') >= 0) && code.indexOf('SHIELD') < 0; },
        'EU_ARMOR': function(code) { return code.indexOf('ITEM_EU_') === 0 && (code.indexOf('CLOTHES') >= 0 || code.indexOf('HEAVY') >= 0 || code.indexOf('LIGHT') >= 0) && code.indexOf('SHIELD') < 0; },
        'CH_ACCESSORY': function(code) { return code.indexOf('ITEM_CH_') === 0 && (code.indexOf('EARRING') >= 0 || code.indexOf('NECKLACE') >= 0 || code.indexOf('RING') >= 0); },
        'EU_ACCESSORY': function(code) { return code.indexOf('ITEM_EU_') === 0 && (code.indexOf('EARRING') >= 0 || code.indexOf('NECKLACE') >= 0 || code.indexOf('RING') >= 0); },
        'CH_SHIELD': function(code) { return code.indexOf('ITEM_CH_') === 0 && code.indexOf('SHIELD') >= 0; },
        'EU_SHIELD': function(code) { return code.indexOf('ITEM_EU_') === 0 && code.indexOf('SHIELD') >= 0; }
    };

    var subTypePatterns = {
        'blade': function(code) { return code.indexOf('BLADE') >= 0; }, 'bow': function(code) { return code.indexOf('BOW') >= 0; },
        'glavie': function(code) { return code.indexOf('TBLADE') >= 0; }, 'spear': function(code) { return code.indexOf('SPEAR') >= 0; },
        'sword': function(code) { return code.indexOf('SWORD') >= 0 && code.indexOf('TSWORD') < 0; }, 'axe': function(code) { return code.indexOf('AXE') >= 0; },
        'crossbow': function(code) { return code.indexOf('CROSSBOW') >= 0; }, 'dagger': function(code) { return code.indexOf('DAGGER') >= 0; },
        'darkstaff': function(code) { return code.indexOf('DARKSTAFF') >= 0; }, 'harp': function(code) { return code.indexOf('HARP') >= 0; },
        'staff': function(code) { return code.indexOf('STAFF') >= 0 && code.indexOf('DARKSTAFF') < 0 && code.indexOf('TSTAFF') < 0; },
        'tstaff': function(code) { return code.indexOf('TSTAFF') >= 0; }, 'tsword': function(code) { return code.indexOf('TSWORD') >= 0; },
        'clothes': function(code) { return code.indexOf('CLOTHES') >= 0; }, 'heavy': function(code) { return code.indexOf('HEAVY') >= 0; },
        'light': function(code) { return code.indexOf('LIGHT') >= 0; }, 'earring': function(code) { return code.indexOf('EARRING') >= 0; },
        'necklace': function(code) { return code.indexOf('NECKLACE') >= 0; }, 'ring': function(code) { return code.indexOf('RING') >= 0; }
    };

    function getAreaFromMobCode(mobCode) {
        if (!mobCode) return 'Unknown';
        var areas = {
            'MOB_CH_TIGER': 'South-Tiger Mt.', 'MOB_CH_WOLF': 'South-Karakoram', 'MOB_KA_EARTH': "The Earth's Room",
            'MOB_KA_KAILA': "Kaila's Room", 'MOB_CH_GNOLL': 'Jangan', 'MOB_CH_BEAR': 'Mt. Roc field',
            'MOB_EU_SYLPH': 'Peak of Tail', 'MOB_EU_DEATH': 'Ravine of Death', 'MOB_QIN_SHI': 'Enterance of Qin-Shi Tomb',
            'MOB_OA_': 'Alexandria', 'MOB_TK_': 'Taklamakan', 'MOB_FG_': 'Flame Mountain', 'MOB_SD_': 'Samarkand',
            'MOB_KT_': 'Constantinople', 'MOB_RM_': 'Rome'
        };
        for (var key in areas) { if (mobCode.indexOf(key) >= 0) return areas[key]; }
        var parts = mobCode.split('_');
        if (parts.length >= 3) return parts[2].charAt(0).toUpperCase() + parts[2].slice(1).toLowerCase();
        return 'Unknown';
    }

    function normalizeRow(item) {
        return {
            item: item.ItemName || item.ItemCode || 'Unknown',
            itemClass: '',
            type: item.Type || '',
            degree: item.Degree != null ? Number(item.Degree) : '',
            lv: item.CurLevel != null ? Number(item.CurLevel) : 0,
            character: item.CharName16 || 'Unknown',
            area: getAreaFromMobCode(item.MobCode),
            monster: item.MobName || item.MobCode || 'Unknown',
            date: item.DateFormatted || item.EventTime || '',
            eventTime: item.EventTime || '',
            iconUrl: item.IconUrl || '',
            code: item.ItemCode || ''
        };
    }

    function getSoxFilter() {
        if (onlySos.checked) return 'SOS';
        if (onlySom.checked) return 'SOM';
        if (onlySun.checked) return 'SUN';
        return '';
    }

    function rebuildSelectOptions(select, options, keepValue) {
        var prev = keepValue ? select.value : '';
        select.innerHTML = '';
        options.forEach(function (opt) {
            var o = document.createElement('option');
            o.value = opt.code;
            o.textContent = opt.name;
            select.appendChild(o);
        });
        if (prev) select.value = prev;
        if (select.value !== prev) select.selectedIndex = 0;
        // Sync SRO UI custom dropdown label
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function onClassChange() {
        var classValue = filterClass.value;
        var subTypes = [];
        if (classValue.indexOf('_WEAPON') >= 0) {
            subTypes = classValue.indexOf('CH_') === 0 ? filterDefinitions.weaponTypes : filterDefinitions.euWeaponTypes;
        } else if (classValue.indexOf('_ARMOR') >= 0) {
            subTypes = filterDefinitions.armorTypes;
        } else if (classValue.indexOf('_ACCESSORY') >= 0) {
            subTypes = filterDefinitions.accessoryTypes;
        } else {
            subTypes = [{ code: '', name: 'Choose' }];
        }
        rebuildSelectOptions(filterType, subTypes, true);
        render();
    }

    function populateStaticFilters() {
        // Degrees 1-12
        var degreeOptions = [{ code: '', name: 'Choose' }];
        filterDefinitions.degrees.forEach(function (d) {
            degreeOptions.push({ code: String(d), name: 'Degree ' + d });
        });
        rebuildSelectOptions(filterDegree, degreeOptions, false);
        // Reset type options
        rebuildSelectOptions(filterType, [{ code: '', name: 'Choose' }], false);
    }

    function parseDateValue(row) {
        // Prefer raw EventTime (ISO-ish) for stable sorting
        var raw = row.eventTime || row.date || '';
        var t = Date.parse(raw);
        if (!isNaN(t)) return t;
        // Fallback: "dd.mm.yyyy | hh:mm:ss"
        var m = String(row.date || '').match(/(\d{2})\.(\d{2})\.(\d{4})\s*\|?\s*(\d{2}):(\d{2}):(\d{2})/);
        if (m) return new Date(+m[3], +m[2] - 1, +m[1], +m[4], +m[5], +m[6]).getTime();
        return 0;
    }

    function render() {
        var q = searchInput.value.trim().toLowerCase();
        var cls = filterClass.value;
        var type = filterType.value;
        var deg = filterDegree.value;
        var sox = getSoxFilter();
        var patternFn = classPatterns[cls] || null;
        var subTypeFn = (type && subTypePatterns[type]) ? subTypePatterns[type] : null;

        var list = allData.filter(function (row) {
            var code = row.code || '';
            if (row.type !== 'SOS' && row.type !== 'SOM' && row.type !== 'SUN') return false;
            if (sox && row.type !== sox) return false;
            if (patternFn && !patternFn(code)) return false;
            if (subTypeFn && !subTypeFn(code)) return false;
            if (deg && String(row.degree) !== String(deg)) return false;
            if (q) {
                var hay = (row.item + ' ' + row.character + ' ' + row.area + ' ' + row.monster + ' ' + row.date).toLowerCase();
                if (hay.indexOf(q) === -1) return false;
            }
            return true;
        });

        list.sort(function (a, b) {
            var k = sortState.key;
            var dir = sortState.dir === 'asc' ? 1 : -1;
            if (k === 'lv') return ((Number(a.lv) || 0) - (Number(b.lv) || 0)) * dir;
            if (k === 'date') return (parseDateValue(a) - parseDateValue(b)) * dir;
            var av = String(a[k] || '');
            var bv = String(b[k] || '');
            return av.localeCompare(bv) * dir;
        });

        rowsEl.innerHTML = '';

        if (!list.length) {
            var empty = document.createElement('div');
            empty.className = 'sro-log-empty';
            empty.textContent = isLoading ? 'Loading drop logs...' : 'No drop logs match the current filter.';
            rowsEl.appendChild(empty);
        } else {
            list.forEach(function (row) {
                var el = document.createElement('div');
                el.className = 'sro-log-row';

                var itemCell = document.createElement('span');
                itemCell.className = 'sro-log-item';

                var icon = document.createElement('span');
                icon.className = 'sro-log-item__icon'
                    + (row.type === 'SOM' ? ' sro-log-item__icon--som' : '')
                    + (row.type === 'SUN' ? ' sro-log-item__icon--sun' : '');

                if (row.iconUrl) {
                    var img = document.createElement('img');
                    img.src = row.iconUrl;
                    img.alt = '';
                    img.style.width = '18px';
                    img.style.height = '18px';
                    img.style.display = 'block';
                    img.onerror = function () {
                        this.style.display = 'none';
                        icon.textContent = row.type === 'SUN' ? '☀' : (row.type === 'SOM' ? '◈' : '•');
                    };
                    icon.textContent = '';
                    icon.appendChild(img);
                } else {
                    icon.textContent = row.type === 'SUN' ? '☀' : (row.type === 'SOM' ? '◈' : '•');
                }

                var name = document.createElement('span');
                name.className = 'sro-log-item__name';
                name.textContent = row.item;

                itemCell.appendChild(icon);
                itemCell.appendChild(name);
                el.appendChild(itemCell);

                [
                    { text: String(row.lv || '?') },
                    { text: row.character },
                    { text: row.area },
                    { text: row.monster },
                    { text: row.date, cls: 'sro-log-date' }
                ].forEach(function (c) {
                    var sp = document.createElement('span');
                    if (c.cls) sp.className = c.cls;
                    sp.textContent = c.text;
                    el.appendChild(sp);
                });

                el.addEventListener('click', function () {
                    rowsEl.querySelectorAll('.sro-log-row[data-selected]').forEach(function (r) {
                        r.removeAttribute('data-selected');
                    });
                    el.setAttribute('data-selected', '');
                });

                rowsEl.appendChild(el);
            });
        }

        // Refresh custom scrollbar after content changes
        var viewport = scrollEl.querySelector('.sro-scroll__viewport') || scrollEl;
        viewport.dispatchEvent(new Event('scroll'));
        window.dispatchEvent(new Event('resize'));
    }

    function loadData() {
        if (isLoading) return;
        isLoading = true;
        rowsEl.innerHTML = '<div class="sro-log-empty">Loading drop logs...</div>';

        var apiUrl = window.DROP_LOGS_API_URL || '/api/drop-logs';
        var xhr = new XMLHttpRequest();
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4) return;
            isLoading = false;
            if (xhr.status === 200) {
                try {
                    var response = JSON.parse(xhr.responseText);
                    var ok = response && (response.success === true || response.status === 'success');
                    if (ok) {
                        var data = response.data || [];
                        allData = data.map(normalizeRow);
                        render();
                    } else {
                        rowsEl.innerHTML = '<div class="sro-log-empty">Error: ' + escapeHtml((response && (response.error || response.message)) || 'Unknown error') + '</div>';
                    }
                } catch (e) {
                    rowsEl.innerHTML = '<div class="sro-log-empty">Error parsing data.</div>';
                }
            } else {
                rowsEl.innerHTML = '<div class="sro-log-empty">HTTP Error: ' + xhr.status + ' (' + escapeHtml(apiUrl) + ')</div>';
            }
        };
        xhr.open('GET', apiUrl, true);
        xhr.send();
    }

    function escapeHtml(text) {
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(text || ''));
        return div.innerHTML;
    }

    // Exclusive checkboxes (same behavior as old script)
    [onlySos, onlySom, onlySun].forEach(function (cb) {
        cb.addEventListener('change', function () {
            if (!cb.checked) { render(); return; }
            [onlySos, onlySom, onlySun].forEach(function (other) {
                if (other !== cb) other.checked = false;
            });
            // If a checkbox is selected, clear Type select to avoid confusion
            filterType.value = '';
            render();
        });
    });

    filterClass.addEventListener('change', onClassChange);
    filterType.addEventListener('change', render);
    filterDegree.addEventListener('change', render);

    searchForm.addEventListener('submit', function (e) {
        e.preventDefault();
        render();
    });
    searchInput.addEventListener('input', render);

    head.addEventListener('click', function (e) {
        var btn = e.target.closest('button[data-key]');
        if (!btn) return;
        var key = btn.getAttribute('data-key');
        if (sortState.key === key) {
            sortState.dir = sortState.dir === 'asc' ? 'desc' : 'asc';
        } else {
            sortState.key = key;
            sortState.dir = key === 'date' ? 'desc' : 'asc';
        }
        head.querySelectorAll('button[data-key]').forEach(function (b) {
            b.removeAttribute('data-sort-dir');
        });
        btn.setAttribute('data-sort-dir', sortState.dir);
        render();
    });

    // Default sort indicator
    var dateBtn = head.querySelector('button[data-key="date"]');
    if (dateBtn) dateBtn.setAttribute('data-sort-dir', 'desc');

    // Mark "Choose" (empty value) options in custom dropdown popups as placeholder-colored
    function markPlaceholderOptions() {
        document.querySelectorAll('.sro-dropdown__popup').forEach(function (popup) {
            var list = popup.querySelector('.sro-dropdown__list');
            if (!list) return;
            var items = list.querySelectorAll('.sro-dropdown__option');
            items.forEach(function (li) {
                if (li.textContent.trim() === 'Choose') li.setAttribute('data-placeholder-option', 'true');
            });
        });
    }
    document.addEventListener('click', function () { setTimeout(markPlaceholderOptions, 0); });
    setTimeout(markPlaceholderOptions, 100);

    populateStaticFilters();

    // Load real data from Laravel API
    loadData();
    setInterval(loadData, 60000);
});
