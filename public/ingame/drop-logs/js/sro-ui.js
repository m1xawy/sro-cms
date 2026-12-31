/*!
 * Silkroad Web UI Framework — Vanilla JS Runtime (zero dependencies)
 * Works directly with css/sro-ui.css.
 */
(function (global) {
    'use strict';

    var CHROME_PARTS = [
        'sro-p-lu', 'sro-p-t', 'sro-p-ru',
        'sro-p-l',  'sro-p-c', 'sro-p-r',
        'sro-p-ld', 'sro-p-b', 'sro-p-rd'
    ];

    function createChrome() {
        var chrome = document.createElement('span');
        chrome.className = 'sro-frame__chrome';
        chrome.setAttribute('aria-hidden', 'true');
        for (var i = 0; i < CHROME_PARTS.length; i++) {
            var part = document.createElement('span');
            part.className = CHROME_PARTS[i];
            chrome.appendChild(part);
        }
        return chrome;
    }

    function ensureChrome(el) {
        if (!el || el.querySelector(':scope > .sro-frame__chrome')) return;
        el.insertBefore(createChrome(), el.firstChild);
    }

    function initFrames(root) {
        var frames = root.querySelectorAll('.sro-frame, .sro-card');
        for (var i = 0; i < frames.length; i++) {
            ensureChrome(frames[i]);
        }
    }

    /* ------------------------------------------------------------------ *
     * Tabs (.sro-tabs)
     * ------------------------------------------------------------------ */
    function activateTab(container, tab) {
        var tabs = Array.prototype.slice.call(container.querySelectorAll(':scope > .sro-tabs__list [role="tab"], :scope > .sro-subtabs__list [role="tab"]'));
        var targetId = tab.getAttribute('aria-controls') || tab.getAttribute('data-sro-tab');

        tabs.forEach(function (t) {
            var active = t === tab;
            t.setAttribute('aria-selected', active ? 'true' : 'false');
            t.tabIndex = active ? 0 : -1;
        });

        var panels = Array.prototype.slice.call(container.querySelectorAll(':scope > .sro-tabs__panel, :scope > .sro-subtabs__panel'));
        panels.forEach(function (p) {
            var match = targetId
                ? (p.id === targetId || p.getAttribute('data-sro-panel') === targetId)
                : false;
            p.hidden = !match;
        });

        var activePanel = panels.find(function (p) { return !p.hidden; });
        if (activePanel) {
            activePanel.querySelectorAll('.sro-scroll').forEach(function (scroll) {
                if (typeof scroll._sroScrollUpdate === 'function') scroll._sroScrollUpdate();
            });
        }

        container.dispatchEvent(new CustomEvent('sro:tab-change', {
            bubbles: true,
            detail: { tab: tab, panelId: targetId }
        }));
    }

    function initTabs(root) {
        var groups = root.querySelectorAll('.sro-tabs, .sro-subtabs');
        groups.forEach(function (group) {
            if (group.dataset.sroTabsInit) return;
            group.dataset.sroTabsInit = '1';

            var list = group.querySelector(':scope > .sro-tabs__list, :scope > .sro-subtabs__list');
            if (!list) return;

            var tabs = Array.prototype.slice.call(list.querySelectorAll('[role="tab"]'));
            if (!tabs.length) return;

            var initial = tabs.find(function (t) {
                return t.getAttribute('aria-selected') === 'true' && !t.disabled;
            }) || tabs.find(function (t) { return !t.disabled; });

            if (initial) activateTab(group, initial);

            list.addEventListener('click', function (e) {
                var tab = e.target.closest('[role="tab"]');
                if (!tab || !list.contains(tab) || tab.disabled || tab.getAttribute('aria-disabled') === 'true') return;
                activateTab(group, tab);
            });

            list.addEventListener('keydown', function (e) {
                var current = e.target.closest('[role="tab"]');
                if (!current) return;
                var enabled = tabs.filter(function (t) {
                    return !t.disabled && t.getAttribute('aria-disabled') !== 'true';
                });
                var idx = enabled.indexOf(current);
                if (idx === -1) return;

                var nextIdx = idx;
                if (e.key === 'ArrowRight') nextIdx = (idx + 1) % enabled.length;
                else if (e.key === 'ArrowLeft') nextIdx = (idx - 1 + enabled.length) % enabled.length;
                else if (e.key === 'Home') nextIdx = 0;
                else if (e.key === 'End') nextIdx = enabled.length - 1;
                else return;

                e.preventDefault();
                enabled[nextIdx].focus();
                activateTab(group, enabled[nextIdx]);
            });
        });
    }

    /* ------------------------------------------------------------------ *
     * Custom Silkroad Dropdown (<select data-sro-select>)
     * ------------------------------------------------------------------ */
    var openDropdown = null;
    var openCombo = null;

    function closeStaticCombo() {
        if (!openCombo) return;
        openCombo.popup.hidden = true;
        openCombo.trigger.setAttribute('aria-expanded', 'false');
        openCombo = null;
    }

    function closeDropdown(dd) {
        if (!dd) return;
        dd.popup.hidden = true;
        dd.trigger.setAttribute('aria-expanded', 'false');
        dd.trigger.removeAttribute('data-selected');
        if (openDropdown === dd) openDropdown = null;
    }

    function positionDropdown(dd) {
        var rect = dd.trigger.getBoundingClientRect();
        var vw = window.innerWidth;
        var vh = window.innerHeight;
        var spaceBelow = vh - rect.bottom - 8;
        var spaceAbove = rect.top - 8;

        dd.popup.style.setProperty('--sro-dropdown-min', Math.round(rect.width) + 'px');
        dd.popup.style.minWidth = Math.round(rect.width) + 'px';
        dd.popup.style.setProperty('--sro-available-width', Math.max(120, vw - 16) + 'px');

        var popH = dd.popup.offsetHeight || 160;
        var openUp = spaceBelow < popH && spaceAbove > spaceBelow;
        var avail = openUp ? spaceAbove : spaceBelow;

        dd.popup.style.setProperty('--sro-available-height', Math.max(72, avail) + 'px');
        dd.popup.style.left = Math.max(8, Math.min(rect.left, vw - dd.popup.offsetWidth - 8)) + 'px';

        if (openUp) {
            dd.popup.style.top = Math.max(8, rect.top - Math.min(popH, avail) - 2) + 'px';
        } else {
            dd.popup.style.top = Math.round(rect.bottom + 2) + 'px';
        }
    }

    function optionMarkup(opt) {
        var option = opt || {};
        var label = option.label !== undefined ? option.label : (option.textContent || '');
        var icon = option.icon || option.getAttribute && option.getAttribute('data-icon');
        var empty = option.empty || option.getAttribute && option.getAttribute('data-empty');
        var wrap = document.createElement('span');
        wrap.className = 'mpl-option';
        if (icon) {
            var img = document.createElement('img');
            img.src = icon;
            img.alt = '';
            img.width = 20;
            img.height = 20;
            img.draggable = false;
            wrap.appendChild(img);
        } else if (empty) {
            var box = document.createElement('span');
            box.className = 'mpl-option-empty';
            wrap.appendChild(box);
        }
        var text = document.createElement('span');
        text.textContent = label;
        wrap.appendChild(text);
        return wrap;
    }

    function escapeHtml(value) {
        return String(value === undefined || value === null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function initDropdowns(root) {
        var selects = root.querySelectorAll('select[data-sro-select]');
        selects.forEach(function (select) {
            if (select.dataset.sroSelectInit) return;
            select.dataset.sroSelectInit = '1';

            var wrap = document.createElement('div');
            wrap.className = 'sro-dropdown';
            if (select.style && select.style.width) wrap.style.width = select.style.width;
            if (select.disabled) wrap.classList.add('sro-dropdown--disabled');

            var trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.className = 'sro-frame sro-field__control sro-skin-field sro-dropdown__field';
            trigger.setAttribute('role', 'combobox');
            trigger.setAttribute('aria-haspopup', 'listbox');
            trigger.setAttribute('aria-expanded', 'false');
            if (select.getAttribute('aria-label')) trigger.setAttribute('aria-label', select.getAttribute('aria-label'));
            if (select.getAttribute('aria-labelledby')) trigger.setAttribute('aria-labelledby', select.getAttribute('aria-labelledby'));
            if (select.getAttribute('title')) trigger.setAttribute('title', select.getAttribute('title'));
            trigger.disabled = select.disabled;

            var valueEl = document.createElement('span');
            valueEl.className = 'sro-dropdown__value';

            var arrow = document.createElement('span');
            arrow.className = 'sro-field__arrow sro-dropdown__arrow sro-skin-icon-dropdown';
            arrow.setAttribute('aria-hidden', 'true');

            trigger.appendChild(valueEl);
            trigger.appendChild(arrow);
            ensureChrome(trigger);

            var popup = document.createElement('div');
            popup.className = 'sro-frame sro-skin-inset-black sro-dropdown__popup';
            popup.hidden = true;
            ensureChrome(popup);

            var scroll = document.createElement('div');
            scroll.className = 'sro-scroll sro-dropdown__scroll';

            var viewport = document.createElement('div');
            viewport.className = 'sro-scroll__viewport';

            var list = document.createElement('ul');
            list.className = 'sro-dropdown__list';
            list.setAttribute('role', 'listbox');

            viewport.appendChild(list);
            scroll.appendChild(viewport);
            popup.appendChild(scroll);
            initScrolls(popup);

            var parent = select.parentNode;
            var insideInset = parent.classList && parent.classList.contains('sro-field__control');
            if (insideInset) {
                parent.parentNode.insertBefore(wrap, parent);
                parent.remove();
            } else {
                parent.insertBefore(wrap, select);
            }

            wrap.appendChild(select);
            select.classList.add('sro-dropdown__native');
            select.tabIndex = -1;
            wrap.appendChild(trigger);
            document.body.appendChild(popup);

            var dd = { wrap: wrap, select: select, trigger: trigger, valueEl: valueEl, popup: popup, list: list, activeIndex: -1 };

            function syncLabel() {
                var opt = select.options[select.selectedIndex];
                valueEl.innerHTML = '';
                if (opt) {
                    var hasVisual = opt.hasAttribute('data-icon') || opt.hasAttribute('data-empty');
                    if (hasVisual) {
                        valueEl.appendChild(optionMarkup(opt));
                    } else {
                        valueEl.textContent = opt.textContent;
                    }
                    if (opt.value === '') trigger.setAttribute('data-placeholder', '');
                    else trigger.removeAttribute('data-placeholder');
                } else {
                    valueEl.textContent = 'Select...';
                    trigger.setAttribute('data-placeholder', '');
                }
            }

            function renderOptions() {
                list.innerHTML = '';
                Array.prototype.forEach.call(select.options, function (opt, i) {
                    var li = document.createElement('li');
                    li.className = 'sro-dropdown__option';
                    li.setAttribute('role', 'option');
                    li.setAttribute('data-index', String(i));
                    var hasVisual = opt.hasAttribute('data-icon') || opt.hasAttribute('data-empty');
                    if (hasVisual) {
                        li.appendChild(optionMarkup(opt));
                    } else {
                        li.textContent = opt.textContent;
                    }
                    if (opt.selected) li.setAttribute('aria-selected', 'true');
                    if (opt.disabled) li.setAttribute('aria-disabled', 'true');
                    list.appendChild(li);
                });
            }

            function setActive(index) {
                var items = list.querySelectorAll('.sro-dropdown__option');
                items.forEach(function (el) { el.removeAttribute('data-active'); });
                if (index >= 0 && index < items.length) {
                    items[index].setAttribute('data-active', '');
                    items[index].scrollIntoView({ block: 'nearest' });
                    dd.activeIndex = index;
                }
            }

            function choose(index) {
                var opt = select.options[index];
                if (!opt || opt.disabled) return;
                select.selectedIndex = index;
                syncLabel();
                select.dispatchEvent(new Event('change', { bubbles: true }));
                closeDropdown(dd);
                trigger.focus();
            }

            function open() {
                if (select.disabled) return;
                if (openDropdown && openDropdown !== dd) closeDropdown(openDropdown);
                renderOptions();
                popup.hidden = false;
                trigger.setAttribute('aria-expanded', 'true');
                trigger.setAttribute('data-selected', 'true');
                positionDropdown(dd);
                if (typeof scroll._sroScrollUpdate === 'function') scroll._sroScrollUpdate();
                setActive(select.selectedIndex);
                openDropdown = dd;
            }

            trigger.addEventListener('click', function () {
                if (popup.hidden) open();
                else closeDropdown(dd);
            });

            trigger.addEventListener('keydown', function (e) {
                var count = select.options.length;
                if (popup.hidden) {
                    if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        open();
                    }
                    return;
                }

                if (e.key === 'Escape') {
                    e.preventDefault();
                    closeDropdown(dd);
                } else if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    var next = dd.activeIndex;
                    for (var i = 0; i < count; i++) {
                        next = (next + 1) % count;
                        if (!select.options[next].disabled) { setActive(next); break; }
                    }
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    var prev = dd.activeIndex;
                    for (var j = 0; j < count; j++) {
                        prev = (prev - 1 + count) % count;
                        if (!select.options[prev].disabled) { setActive(prev); break; }
                    }
                } else if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    choose(dd.activeIndex);
                } else if (e.key === 'Tab') {
                    closeDropdown(dd);
                }
            });

            list.addEventListener('click', function (e) {
                var li = e.target.closest('.sro-dropdown__option');
                if (!li) return;
                choose(parseInt(li.getAttribute('data-index'), 10));
            });

            list.addEventListener('mousemove', function (e) {
                var li = e.target.closest('.sro-dropdown__option');
                if (li) setActive(parseInt(li.getAttribute('data-index'), 10));
            });

            select.addEventListener('change', syncLabel);
            syncLabel();
        });
    }

    /* ------------------------------------------------------------------ *
     * Static Macro Comboboxes ([role="combobox"][data-sro-options])
     * ------------------------------------------------------------------ */
    function applyComboValue(combo, opt) {
        var trigger = combo.trigger;
        trigger.setAttribute('data-sro-value', opt.label);

        if (trigger.classList.contains('mpl-item')) {
            var icon = trigger.querySelector('.sro-slot__icon');
            if (icon && opt.icon) {
                icon.src = opt.icon;
                icon.alt = opt.label;
            }
            trigger.setAttribute('aria-label', opt.label);
        } else if (trigger.classList.contains('mpl-equip')) {
            var equipIcon = trigger.querySelector('.sro-slot__icon');
            if (equipIcon) {
                if (opt.icon) {
                    equipIcon.src = opt.icon;
                    equipIcon.alt = opt.label;
                } else {
                    equipIcon.removeAttribute('src');
                    equipIcon.alt = '';
                }
            }
            var equipText = trigger.querySelector('.mpl-equip-text');
            if (equipText) equipText.textContent = (opt.label === 'None' ? '' : opt.label);
        } else {
            var valueEl = trigger.querySelector('.sro-dropdown__value');
            if (valueEl) {
                valueEl.innerHTML = '';
                valueEl.appendChild(optionMarkup(opt));
            }
        }

        trigger.dispatchEvent(new CustomEvent('sro:combobox-change', {
            bubbles: true,
            detail: { value: opt.label, index: combo.valueIndex, option: opt }
        }));
    }

    function initStaticComboboxes(root) {
        var triggers = root.querySelectorAll('[role="combobox"][data-sro-options]');
        triggers.forEach(function (trigger) {
            if (trigger.dataset.sroComboInit) return;
            trigger.dataset.sroComboInit = '1';

            var options = [];
            try {
                options = JSON.parse(trigger.getAttribute('data-sro-options') || '[]');
            } catch (_) {
                options = [];
            }
            if (!Array.isArray(options) || !options.length) return;

            trigger.setAttribute('aria-haspopup', 'listbox');
            trigger.setAttribute('aria-expanded', 'false');

            var popup = document.createElement('div');
            popup.className = 'sro-frame sro-skin-inset-black sro-dropdown__popup sro-static-combo-popup';
            popup.hidden = true;
            ensureChrome(popup);

            var scroll = document.createElement('div');
            scroll.className = 'sro-scroll sro-dropdown__scroll';
            var viewport = document.createElement('div');
            viewport.className = 'sro-scroll__viewport';
            var list = document.createElement('ul');
            list.className = 'sro-dropdown__list';
            list.setAttribute('role', 'listbox');
            viewport.appendChild(list);
            scroll.appendChild(viewport);
            popup.appendChild(scroll);
            document.body.appendChild(popup);
            initScrolls(popup);

            var initialValue = trigger.getAttribute('data-sro-value');
            if (initialValue === null) {
                var currentText = trigger.querySelector('.mpl-option, .mpl-equip-text');
                if (currentText) initialValue = currentText.textContent.trim();
            }
            var selectedIndex = options.findIndex(function (o) {
                return String(o.label) === String(initialValue);
            });
            if (selectedIndex < 0) selectedIndex = 0;

            var combo = {
                trigger: trigger,
                popup: popup,
                list: list,
                scroll: scroll,
                options: options,
                valueIndex: selectedIndex,
                activeIndex: selectedIndex
            };

            function render() {
                list.innerHTML = '';
                options.forEach(function (opt, i) {
                    var li = document.createElement('li');
                    li.className = 'sro-dropdown__option';
                    li.setAttribute('role', 'option');
                    li.setAttribute('data-index', String(i));
                    if (i === combo.valueIndex) li.setAttribute('aria-selected', 'true');
                    if (opt.disabled) li.setAttribute('aria-disabled', 'true');
                    var rendered = optionMarkup(opt);
                    if (!opt.icon && !opt.empty) {
                        li.textContent = opt.label;
                    } else {
                        li.appendChild(rendered);
                    }
                    list.appendChild(li);
                });
            }

            function setActive(index) {
                var items = list.querySelectorAll('.sro-dropdown__option');
                items.forEach(function (el) { el.removeAttribute('data-active'); });
                if (index >= 0 && index < items.length) {
                    items[index].setAttribute('data-active', '');
                    if (typeof items[index].scrollIntoView === 'function') {
                        items[index].scrollIntoView({ block: 'nearest' });
                    }
                    combo.activeIndex = index;
                }
            }

            function choose(index) {
                var opt = options[index];
                if (!opt || opt.disabled) return;
                combo.valueIndex = index;
                applyComboValue(combo, opt);
                closeStaticCombo();
                trigger.focus();
            }

            trigger._sroSetValue = function (value) {
                var idx = options.findIndex(function (o) {
                    return String(o.label) === String(value);
                });
                if (idx < 0 || options[idx].disabled) return false;
                combo.valueIndex = idx;
                applyComboValue(combo, options[idx]);
                return true;
            };

            function open() {
                if (openDropdown) closeDropdown(openDropdown);
                if (openCombo && openCombo !== combo) closeStaticCombo();
                render();
                popup.hidden = false;
                trigger.setAttribute('aria-expanded', 'true');
                positionDropdown({ trigger: trigger, popup: popup });
                if (typeof scroll._sroScrollUpdate === 'function') scroll._sroScrollUpdate();
                setActive(combo.valueIndex);
                openCombo = combo;
            }

            trigger.addEventListener('click', function (e) {
                e.preventDefault();
                if (popup.hidden) open();
                else closeStaticCombo();
            });

            trigger.addEventListener('keydown', function (e) {
                if (popup.hidden) {
                    if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        open();
                    }
                    return;
                }
                if (e.key === 'Escape') {
                    e.preventDefault();
                    closeStaticCombo();
                } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    var dir = e.key === 'ArrowDown' ? 1 : -1;
                    var next = combo.activeIndex;
                    for (var i = 0; i < options.length; i++) {
                        next = (next + dir + options.length) % options.length;
                        if (!options[next].disabled) { setActive(next); break; }
                    }
                } else if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    choose(combo.activeIndex);
                } else if (e.key === 'Tab') {
                    closeStaticCombo();
                }
            });

            list.addEventListener('click', function (e) {
                var li = e.target.closest('.sro-dropdown__option');
                if (!li) return;
                choose(parseInt(li.getAttribute('data-index'), 10));
            });

            list.addEventListener('mousemove', function (e) {
                var li = e.target.closest('.sro-dropdown__option');
                if (li) setActive(parseInt(li.getAttribute('data-index'), 10));
            });
        });
    }

    /* ------------------------------------------------------------------ *
     * Number Steppers (.sro-stepper)
     * ------------------------------------------------------------------ */
    function initSteppers(root) {
        var steppers = root.querySelectorAll('.sro-stepper');
        steppers.forEach(function (stepper) {
            if (stepper.dataset.sroStepperInit) return;
            stepper.dataset.sroStepperInit = '1';

            var input = stepper.querySelector('input[type="number"], .sro-stepper__input');
            var minus = stepper.querySelector('[data-sro-step="down"], .sro-skin-icon-minus');
            var plus = stepper.querySelector('[data-sro-step="up"], .sro-skin-icon-plus');
            if (!input) return;

            function readBound(attr, ariaAttr, fallback) {
                if (input.getAttribute(attr) !== null && input.getAttribute(attr) !== '') return parseFloat(input.getAttribute(attr));
                if (input.getAttribute(ariaAttr) !== null && input.getAttribute(ariaAttr) !== '') return parseFloat(input.getAttribute(ariaAttr));
                return fallback;
            }

            function getMin() { return readBound('min', 'aria-valuemin', -Infinity); }
            function getMax() { return readBound('max', 'aria-valuemax', Infinity); }
            function getStep() {
                var step = parseFloat(input.step);
                if (!isFinite(step) || step <= 0) step = parseFloat(input.getAttribute('data-step'));
                return isFinite(step) && step > 0 ? step : 1;
            }

            function commit(next, notify) {
                var min = getMin();
                var max = getMax();
                if (isNaN(next)) next = isFinite(min) ? min : 0;
                next = Math.min(max, Math.max(min, next));
                input.value = String(next);
                input.setAttribute('aria-valuenow', String(next));
                if (notify) {
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                }
                syncDisabled();
            }

            function step(dir) {
                if (input.disabled) return;
                var s = getStep();
                var cur = parseFloat(input.value);
                if (isNaN(cur)) cur = isFinite(getMin()) ? getMin() : 0;
                commit(cur + dir * s, true);
            }

            function syncDisabled() {
                var min = getMin();
                var max = getMax();
                var cur = parseFloat(input.value);
                if (isNaN(cur)) cur = 0;
                if (minus) minus.disabled = input.disabled || cur <= min;
                if (plus) plus.disabled = input.disabled || cur >= max;
            }

            if (minus) minus.addEventListener('click', function () { step(-1); });
            if (plus) plus.addEventListener('click', function () { step(1); });
            input.addEventListener('input', syncDisabled);
            input.addEventListener('change', function () {
                commit(parseFloat(input.value), false);
            });
            input.addEventListener('blur', function () {
                commit(parseFloat(input.value), false);
            });
            if (input.value !== '') input.setAttribute('aria-valuenow', String(parseFloat(input.value)));
            syncDisabled();
        });
    }

    /* ------------------------------------------------------------------ *
     * Sliders (.sro-slider)
     * ------------------------------------------------------------------ */
    function initSliders(root) {
        var sliders = root.querySelectorAll('.sro-slider');
        sliders.forEach(function (slider) {
            if (slider.dataset.sroSliderInit) return;
            slider.dataset.sroSliderInit = '1';

            var track = slider.querySelector('.sro-slider__track');
            var groove = slider.querySelector('.sro-slider__groove');
            var thumb = slider.querySelector('.sro-slider__thumb');
            var prevBtn = slider.querySelector('.sro-slider__arrow--prev');
            var nextBtn = slider.querySelector('.sro-slider__arrow--next');
            var out = slider.querySelector('[data-sro-slider-value]');
            var hidden = slider.querySelector('input[type="hidden"]');

            if (!groove || !thumb) return;

            var min = parseFloat(slider.dataset.min || thumb.getAttribute('aria-valuemin') || '0');
            var max = parseFloat(slider.dataset.max || thumb.getAttribute('aria-valuemax') || '100');
            var stepSize = parseFloat(slider.dataset.step || slider.getAttribute('data-step') || '1');
            var rawValue = slider.dataset.value !== undefined
                ? slider.dataset.value
                : (thumb.getAttribute('aria-valuenow') !== null ? thumb.getAttribute('aria-valuenow') : min);
            var value = parseFloat(rawValue);
            if (isNaN(value)) value = isFinite(min) ? min : 0;
            var disabled = slider.hasAttribute('data-disabled');

            var syncInput = null;
            var syncSelector = slider.getAttribute('data-sro-slider-sync');
            if (syncSelector) {
                syncInput = document.getElementById(syncSelector.replace(/^#/, '')) || slider.querySelector(syncSelector);
            } else {
                var gauge = slider.closest ? slider.closest('.mpl-gauge') : null;
                if (gauge) syncInput = gauge.querySelector('.sro-field__input');
            }

            function clamp(v) {
                var stepped = Math.round((v - min) / stepSize) * stepSize + min;
                return Math.min(max, Math.max(min, stepped));
            }

            function render() {
                var ratio = max === min ? 0 : (value - min) / (max - min);
                slider.style.setProperty('--sro-slider-ratio', String(ratio));
                thumb.style.setProperty('--sro-slider-ratio', String(ratio));
                slider.dataset.value = String(value);
                thumb.setAttribute('aria-valuemin', String(min));
                thumb.setAttribute('aria-valuemax', String(max));
                thumb.setAttribute('aria-valuenow', String(value));
                thumb.setAttribute('aria-valuetext', String(value) + (slider.getAttribute('data-sro-slider-unit') || '%'));
                if (out) out.textContent = String(value);
                if (hidden) hidden.value = String(value);
                if (syncInput && String(syncInput.value) !== String(value)) syncInput.value = String(value);
                if (prevBtn) prevBtn.disabled = disabled || value <= min;
                if (nextBtn) nextBtn.disabled = disabled || value >= max;
                if (track) track.classList.toggle('sro-slider__track--disabled', disabled);
            }

            if (syncInput) {
                var onInputChange = function () {
                    var next = parseFloat(syncInput.value);
                    if (isNaN(next)) return;
                    var clamped = clamp(next);
                    value = clamped;
                    render();
                    slider.dispatchEvent(new CustomEvent('sro:slider-change', {
                        bubbles: true,
                        detail: { value: value }
                    }));
                };
                syncInput.addEventListener('input', onInputChange);
                syncInput.addEventListener('change', function () {
                    onInputChange();
                    syncInput.value = String(value);
                });
            }

            function setValue(next) {
                if (disabled) return;
                var clamped = clamp(next);
                if (clamped === value) return;
                value = clamped;
                render();
                slider.dispatchEvent(new CustomEvent('sro:slider-change', {
                    bubbles: true,
                    detail: { value: value }
                }));
            }

            function valueFromPointer(clientX) {
                var rect = groove.getBoundingClientRect();
                var ratio = rect.width > 0 ? (clientX - rect.left) / rect.width : 0;
                ratio = Math.min(1, Math.max(0, ratio));
                return min + ratio * (max - min);
            }

            var dragging = false;
            groove.addEventListener('pointerdown', function (e) {
                if (disabled) return;
                dragging = true;
                groove.setPointerCapture(e.pointerId);
                setValue(valueFromPointer(e.clientX));
                thumb.focus();
            });
            groove.addEventListener('pointermove', function (e) {
                if (!dragging || disabled) return;
                setValue(valueFromPointer(e.clientX));
            });
            groove.addEventListener('pointerup', function (e) {
                if (!dragging) return;
                dragging = false;
                try { groove.releasePointerCapture(e.pointerId); } catch (_) {}
            });

            thumb.addEventListener('keydown', function (e) {
                if (disabled) return;
                if (e.key === 'ArrowRight' || e.key === 'ArrowUp') { e.preventDefault(); setValue(value + stepSize); }
                else if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') { e.preventDefault(); setValue(value - stepSize); }
                else if (e.key === 'Home') { e.preventDefault(); setValue(min); }
                else if (e.key === 'End') { e.preventDefault(); setValue(max); }
            });

            if (prevBtn) prevBtn.addEventListener('click', function () { setValue(value - stepSize); });
            if (nextBtn) nextBtn.addEventListener('click', function () { setValue(value + stepSize); });

            render();
        });
    }

    /* ------------------------------------------------------------------ *
     * Tables (sortable + selectable)
     * ------------------------------------------------------------------ */
    function initTables(root) {
        var tables = root.querySelectorAll('table.sro-table');
        tables.forEach(function (table) {
            if (table.dataset.sroTableInit) return;
            table.dataset.sroTableInit = '1';

            if (table.hasAttribute('data-sro-selectable')) {
                var tbody = table.querySelector('tbody');
                if (tbody) {
                    tbody.addEventListener('click', function (e) {
                        var tr = e.target.closest('tr');
                        if (!tr || !tbody.contains(tr)) return;
                        tbody.querySelectorAll('tr[data-selected]').forEach(function (r) {
                            r.removeAttribute('data-selected');
                        });
                        tr.setAttribute('data-selected', '');
                        table.dispatchEvent(new CustomEvent('sro:row-select', {
                            bubbles: true,
                            detail: { row: tr }
                        }));
                    });
                }
            }

            var headers = table.querySelectorAll('thead th[data-sort]');
            headers.forEach(function (th, colIdx) {
                th.addEventListener('click', function () {
                    var tbody = table.querySelector('tbody');
                    if (!tbody) return;
                    var type = th.getAttribute('data-sort');
                    var currentDir = th.getAttribute('data-sort-dir');
                    var dir = currentDir === 'asc' ? 'desc' : 'asc';

                    headers.forEach(function (h) { h.removeAttribute('data-sort-dir'); });
                    th.setAttribute('data-sort-dir', dir);

                    var allTh = Array.prototype.slice.call(th.parentNode.children);
                    var index = allTh.indexOf(th);
                    var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr'));

                    rows.sort(function (a, b) {
                        var av = (a.children[index] ? a.children[index].textContent : '').trim();
                        var bv = (b.children[index] ? b.children[index].textContent : '').trim();
                        if (type === 'number') {
                            var an = parseFloat(av.replace(/[^0-9.-]/g, '')) || 0;
                            var bn = parseFloat(bv.replace(/[^0-9.-]/g, '')) || 0;
                            return dir === 'asc' ? an - bn : bn - an;
                        }
                        if (type === 'date') {
                            var ad = parseLogDate(av);
                            var bd = parseLogDate(bv);
                            if (ad !== null && bd !== null) {
                                return dir === 'asc' ? ad - bd : bd - ad;
                            }
                        }
                        return dir === 'asc' ? av.localeCompare(bv) : bv.localeCompare(av);
                    });

                    rows.forEach(function (r) { tbody.appendChild(r); });
                });
            });
        });
    }

    /* ------------------------------------------------------------------ *
     * Windows (close + optional drag)
     * ------------------------------------------------------------------ */
    function initWindows(root) {
        var windows = root.querySelectorAll('.sro-window');
        windows.forEach(function (win) {
            if (win.dataset.sroWindowInit) return;
            win.dataset.sroWindowInit = '1';

            var closeBtn = win.querySelector(':scope > .sro-window__close');
            if (closeBtn && !win.closest('dialog')) {
                closeBtn.addEventListener('click', function () {
                    var ev = new CustomEvent('sro:window-close', { bubbles: true, cancelable: true });
                    win.dispatchEvent(ev);
                    if (!ev.defaultPrevented) win.classList.add('is-closed');
                });
            }

            if (win.hasAttribute('data-sro-draggable')) {
                var bar = win.querySelector(':scope > .sro-window__titlebar');
                if (!bar) return;
                var dragging = false, startX = 0, startY = 0, ox = 0, oy = 0;

                bar.addEventListener('pointerdown', function (e) {
                    if (e.target.closest('button')) return;
                    dragging = true;
                    startX = e.clientX - ox;
                    startY = e.clientY - oy;
                    bar.setPointerCapture(e.pointerId);
                });

                bar.addEventListener('pointermove', function (e) {
                    if (!dragging) return;
                    ox = e.clientX - startX;
                    oy = e.clientY - startY;
                    win.style.transform = 'translate(' + Math.round(ox) + 'px, ' + Math.round(oy) + 'px)';
                });

                bar.addEventListener('pointerup', function (e) {
                    if (!dragging) return;
                    dragging = false;
                    try { bar.releasePointerCapture(e.pointerId); } catch (_) {}
                });
            }
        });
    }

    /* ------------------------------------------------------------------ *
     * Dialogs (<dialog class="sro-dialog">)
     * ------------------------------------------------------------------ */
    function initDialogs() {
        if (document.body.dataset.sroDialogsInit) return;
        document.body.dataset.sroDialogsInit = '1';

        document.addEventListener('click', function (e) {
            var opener = e.target.closest('[data-sro-open]');
            if (opener) {
                var sel = opener.getAttribute('data-sro-open');
                var target = sel ? document.querySelector(sel) : null;
                if (target) {
                    if (target.tagName === 'DIALOG' && typeof target.showModal === 'function') {
                        ensureChrome(target.querySelector('.sro-frame'));
                        target.showModal();
                    } else {
                        target.classList.remove('is-closed');
                        target.style.transform = '';
                    }
                }
                return;
            }

            var closer = e.target.closest('[data-sro-close]');
            if (closer) {
                var dlg = closer.closest('dialog');
                if (dlg && typeof dlg.close === 'function') dlg.close();
                return;
            }

            var clickedDialog = e.target.closest('dialog.sro-dialog');
            if (clickedDialog && e.target === clickedDialog && typeof clickedDialog.close === 'function') {
                clickedDialog.close();
            }
        });
    }

    /* ------------------------------------------------------------------ *
     * Tooltips ([data-sro-tooltip-target] or [data-sro-tooltip])
     * ------------------------------------------------------------------ */
    var sharedTooltip = null;

    function getSharedTooltip() {
        if (sharedTooltip) return sharedTooltip;
        var el = document.createElement('div');
        el.className = 'sro-frame sro-skin-tooltip sro-tooltip';
        el.setAttribute('role', 'tooltip');
        el.setAttribute('data-open', 'false');
        el.setAttribute('data-interactive', 'false');

        var title = document.createElement('div');
        title.className = 'sro-tooltip__title';
        var content = document.createElement('div');
        content.className = 'sro-tooltip__content';
        var hint = document.createElement('div');
        hint.className = 'sro-tooltip__hint';

        el.appendChild(title);
        el.appendChild(content);
        el.appendChild(hint);
        ensureChrome(el);
        document.body.appendChild(el);

        sharedTooltip = { el: el, title: title, content: content, hint: hint };
        return sharedTooltip;
    }

    function showTooltipFor(anchor) {
        var tip = getSharedTooltip();
        var titleText = anchor.getAttribute('data-sro-tooltip-title') || '';
        var bodyText = anchor.getAttribute('data-sro-tooltip') || '';
        var hintText = anchor.getAttribute('data-sro-tooltip-hint') || '';

        tip.title.textContent = titleText;
        tip.title.hidden = !titleText;
        tip.content.textContent = bodyText;
        tip.content.hidden = !bodyText;
        tip.hint.textContent = hintText;
        tip.hint.hidden = !hintText;

        tip.el.setAttribute('data-open', 'true');

        var r = anchor.getBoundingClientRect();
        var vw = window.innerWidth;
        var vh = window.innerHeight;
        var tw = tip.el.offsetWidth;
        var th = tip.el.offsetHeight;

        var left = r.left + r.width / 2 - tw / 2;
        left = Math.max(8, Math.min(left, vw - tw - 8));

        var top = r.top - th - 8;
        if (top < 8) top = Math.min(vh - th - 8, r.bottom + 8);

        tip.el.style.left = Math.round(left) + 'px';
        tip.el.style.top = Math.round(top) + 'px';
    }

    function hideTooltip() {
        if (sharedTooltip) sharedTooltip.el.setAttribute('data-open', 'false');
    }

    function initTooltips() {
        if (document.body.dataset.sroTooltipsInit) return;
        document.body.dataset.sroTooltipsInit = '1';

        document.addEventListener('pointerenter', function (e) {
            var anchor = e.target.closest('[data-sro-tooltip], [data-sro-tooltip-title]');
            if (anchor) showTooltipFor(anchor);
        }, true);

        document.addEventListener('pointerleave', function (e) {
            var anchor = e.target.closest('[data-sro-tooltip], [data-sro-tooltip-title]');
            if (anchor) hideTooltip();
        }, true);

        document.addEventListener('focusin', function (e) {
            var anchor = e.target.closest('[data-sro-tooltip], [data-sro-tooltip-title]');
            if (anchor) showTooltipFor(anchor);
        });

        document.addEventListener('focusout', function (e) {
            if (e.target.closest('[data-sro-tooltip], [data-sro-tooltip-title]')) hideTooltip();
        });
    }

    /* ------------------------------------------------------------------ *
     * Toasts / Progress / Cooldown Helpers
     * ------------------------------------------------------------------ */
    function getToastContainer() {
        var box = document.querySelector('.sro-toasts');
        if (!box) {
            box = document.createElement('div');
            box.className = 'sro-toasts';
            box.setAttribute('aria-live', 'polite');
            document.body.appendChild(box);
        }
        return box;
    }

    function toast(message, options) {
        options = options || {};
        var box = getToastContainer();
        var item = document.createElement('div');
        item.className = 'sro-frame sro-skin-dialog-message sro-toast';

        var title = options.title ? '<div class="sro-accent" style="font-weight:700;margin-bottom:2px;"></div>' : '';
        item.innerHTML = title + '<div class="sro-toast__msg"></div>';
        if (options.title) item.firstChild.textContent = options.title;
        item.querySelector('.sro-toast__msg').textContent = String(message);

        ensureChrome(item);
        box.appendChild(item);

        var ms = typeof options.duration === 'number' ? options.duration : 3200;
        if (ms > 0) {
            setTimeout(function () { item.remove(); }, ms);
        }
        return item;
    }

    function setProgress(el, ratio, text) {
        if (typeof el === 'string') el = document.querySelector(el);
        if (!el) return;
        var clamped = Math.min(1, Math.max(0, Number(ratio) || 0));
        el.style.setProperty('--sro-ratio', String(clamped));
        if (text !== undefined) {
            var label = el.querySelector('.sro-progress__text');
            if (label) label.textContent = String(text);
        }
    }

    function setCooldown(slotEl, seconds, duration) {
        if (typeof slotEl === 'string') slotEl = document.querySelector(slotEl);
        if (!slotEl) return;
        var total = duration || seconds;
        var cd = slotEl.querySelector('.sro-slot__cooldown');
        var digits = slotEl.querySelector('.sro-slot__cooldown-digits');
        if (!cd) {
            cd = document.createElement('span');
            cd.className = 'sro-slot__cooldown';
            slotEl.appendChild(cd);
        }
        if (!digits) {
            digits = document.createElement('span');
            digits.className = 'sro-slot__cooldown-digits';
            slotEl.appendChild(digits);
        }

        var remaining = Math.max(0, seconds);
        var started = performance.now();

        function tick(now) {
            var elapsed = (now - started) / 1000;
            var left = Math.max(0, remaining - elapsed);
            var ratio = total > 0 ? left / total : 0;
            cd.style.setProperty('--sro-cd', String(ratio));
            digits.textContent = left > 0 ? String(Math.ceil(left)) : '';
            if (left > 0) {
                requestAnimationFrame(tick);
            } else {
                cd.remove();
                digits.remove();
            }
        }
        requestAnimationFrame(tick);
    }

    /* ------------------------------------------------------------------ *
     * Custom Silkroad Scrollbar (.sro-scroll)
     * ------------------------------------------------------------------ */
    function initScrolls(root) {
        var containers = root.querySelectorAll('.sro-scroll');
        containers.forEach(function (container) {
            if (container.dataset.sroScrollInit) return;
            container.dataset.sroScrollInit = '1';

            var viewport = container.querySelector(':scope > .sro-scroll__viewport');
            if (!viewport) {
                viewport = document.createElement('div');
                viewport.className = 'sro-scroll__viewport';
                while (container.firstChild) {
                    viewport.appendChild(container.firstChild);
                }
                container.appendChild(viewport);
            }

            var bar = container.querySelector(':scope > .sro-scroll__bar');
            if (bar) {
                var existingThumb = bar.querySelector('.sro-scroll__thumb');
                if (existingThumb) {
                    existingThumb.style.height = '';
                    existingThumb.style.transform = '';
                }
            }
            if (!bar) {
                bar = document.createElement('div');
                bar.className = 'sro-scroll__bar';
                bar.setAttribute('aria-hidden', 'true');

                var upBtn = document.createElement('button');
                upBtn.type = 'button';
                upBtn.tabIndex = -1;
                upBtn.className = 'sro-icon-button sro-scroll__arrow sro-skin-icon-up';

                var track = document.createElement('div');
                track.className = 'sro-scroll__track';

                var thumb = document.createElement('div');
                thumb.className = 'sro-scroll__thumb';
                track.appendChild(thumb);

                var downBtn = document.createElement('button');
                downBtn.type = 'button';
                downBtn.tabIndex = -1;
                downBtn.className = 'sro-icon-button sro-scroll__arrow sro-skin-icon-down';

                bar.appendChild(upBtn);
                bar.appendChild(track);
                bar.appendChild(downBtn);
                container.appendChild(bar);
            } else {
                var upBtn = bar.querySelector('.sro-skin-icon-up') || bar.children[0];
                var track = bar.querySelector('.sro-scroll__track');
                var thumb = bar.querySelector('.sro-scroll__thumb');
                var downBtn = bar.querySelector('.sro-skin-icon-down') || bar.children[2];
            }

            function update() {
                var maxScroll = viewport.scrollHeight - viewport.clientHeight;
                var hasOverflow = maxScroll > 1;

                container.classList.toggle('sro-scroll--overflow', hasOverflow);
                bar.classList.toggle('sro-scroll__bar--idle', !hasOverflow);

                if (upBtn) upBtn.disabled = !hasOverflow || viewport.scrollTop <= 0;
                if (downBtn) downBtn.disabled = !hasOverflow || viewport.scrollTop >= maxScroll - 1;

                if (!hasOverflow || !track || !thumb) return;

                var trackH = track.clientHeight;
                var thumbH = thumb.offsetHeight || Math.round(16 * (parseFloat(getComputedStyle(thumb).getPropertyValue('--sro-scale')) || 1));
                var maxTop = Math.max(0, trackH - thumbH);
                var top = maxScroll > 0 ? Math.round((viewport.scrollTop / maxScroll) * maxTop) : 0;

                thumb.style.height = '';
                thumb.style.transform = '';
                thumb.style.top = top + 'px';
            }

            function scrollByStep(delta) {
                viewport.scrollTop += delta;
                update();
            }

            var repeatTimer = null;
            var repeatInterval = null;

            function stopRepeat() {
                clearTimeout(repeatTimer);
                clearInterval(repeatInterval);
                repeatTimer = null;
                repeatInterval = null;
            }

            function bindArrow(btn, dir) {
                if (!btn) return;
                btn.addEventListener('pointerdown', function (e) {
                    if (btn.disabled) return;
                    e.preventDefault();
                    scrollByStep(dir * 32);
                    stopRepeat();
                    repeatTimer = setTimeout(function () {
                        repeatInterval = setInterval(function () {
                            scrollByStep(dir * 24);
                        }, 45);
                    }, 300);
                });
                ['pointerup', 'pointerleave', 'pointercancel'].forEach(function (evName) {
                    btn.addEventListener(evName, stopRepeat);
                });
            }

            bindArrow(upBtn, -1);
            bindArrow(downBtn, 1);

            if (track && thumb) {
                var dragging = false;
                var dragStartY = 0;
                var dragStartTop = 0;

                thumb.addEventListener('pointerdown', function (e) {
                    if (bar.classList.contains('sro-scroll__bar--idle')) return;
                    e.preventDefault();
                    e.stopPropagation();
                    dragging = true;
                    dragStartY = e.clientY;
                    dragStartTop = parseFloat(thumb.style.top) || 0;
                    thumb.classList.add('is-dragging');
                    thumb.setPointerCapture(e.pointerId);
                });

                thumb.addEventListener('pointermove', function (e) {
                    if (!dragging) return;
                    var maxScroll = viewport.scrollHeight - viewport.clientHeight;
                    var maxTop = Math.max(1, track.clientHeight - thumb.offsetHeight);
                    var nextTop = Math.min(maxTop, Math.max(0, dragStartTop + (e.clientY - dragStartY)));
                    viewport.scrollTop = (nextTop / maxTop) * maxScroll;
                    update();
                });

                thumb.addEventListener('pointerup', function (e) {
                    if (!dragging) return;
                    dragging = false;
                    thumb.classList.remove('is-dragging');
                    try { thumb.releasePointerCapture(e.pointerId); } catch (_) {}
                });

                track.addEventListener('pointerdown', function (e) {
                    if (e.target === thumb || bar.classList.contains('sro-scroll__bar--idle')) return;
                    var rect = thumb.getBoundingClientRect();
                    var dir = e.clientY < rect.top ? -1 : 1;
                    scrollByStep(dir * Math.max(40, viewport.clientHeight * 0.8));
                });
            }

            viewport.addEventListener('scroll', update, { passive: true });
            window.addEventListener('resize', update);

            if (typeof ResizeObserver === 'function') {
                var ro = new ResizeObserver(update);
                ro.observe(viewport);
                ro.observe(container);
            }

            if (typeof MutationObserver === 'function') {
                var mo = new MutationObserver(update);
                mo.observe(viewport, { childList: true, subtree: true, characterData: true });
            }

            container._sroScrollUpdate = update;
            update();
        });
    }

    function parseLogDate(value) {
        var months = { jan: 0, feb: 1, mar: 2, apr: 3, may: 4, jun: 5, jul: 6, aug: 7, sep: 8, oct: 9, nov: 10, dec: 11 };
        var text = String(value || '').trim();
        var m = /^(\d{1,2})\/([A-Za-z]{3})\/(\d{4})\s+(\d{1,2}):(\d{2})$/.exec(text);
        if (m) {
            var mon = months[m[2].toLowerCase()];
            if (mon === undefined) return null;
            return new Date(Number(m[3]), mon, Number(m[1]), Number(m[4]), Number(m[5])).getTime();
        }
        var parsed = Date.parse(text);
        return isNaN(parsed) ? null : parsed;
    }

    function leadingZero(n) {
        n = String(n);
        return n.length < 2 ? '0' + n : n;
    }

    /* ------------------------------------------------------------------ *
     * Macro page behaviour (tabs content, skills queue, logs, alchemy)
     * ------------------------------------------------------------------ */
    function initMacro(root) {
        var windows = root.querySelectorAll('.mpl-window');
        windows.forEach(function (win) {
            if (win.dataset.sroMacroInit) return;
            win.dataset.sroMacroInit = '1';

            win.querySelectorAll('.mpl-footer [data-sro-action]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var action = btn.getAttribute('data-sro-action');
                    if (action === 'save') {
                        toast('Macro settings saved.', { title: 'Save' });
                        win.dispatchEvent(new CustomEvent('sro:macro-save', { bubbles: true }));
                    } else if (action === 'cancel') {
                        toast('Changes discarded.', { title: 'Cancel' });
                        win.dispatchEvent(new CustomEvent('sro:macro-cancel', { bubbles: true }));
                    }
                });
            });

            /* Party target selector for Auto-Skills */
            var skillsPage = win.querySelector('[data-page="skills"]');
            if (skillsPage) {
                var targetBox = skillsPage.querySelector('#skills-target');
                skillsPage.addEventListener('sro:tab-change', function (e) {
                    var group = e.target;
                    if (!group || !group.classList || !group.classList.contains('mpl-sub')) return;
                    var selected = group.querySelector(':scope > .sro-tabs__list [role="tab"][aria-selected="true"]');
                    var panelId = selected ? selected.getAttribute('aria-controls') : '';
                    if (targetBox) targetBox.hidden = panelId !== 'skills-panel-party';
                });
            }

            /* Auto-Skills palette + queue */
            win.querySelectorAll('.mpl-skills').forEach(function (section) {
                var palette = section.querySelector('.mpl-palette');
                var queue = section.querySelector('.mpl-use .mpl-queue');
                if (!palette || !queue) return;

                var selectedPalette = null;
                var selectedButton = null;
                var queueList = queue.querySelector('.sro-slot-grid__cells');
                var queueArea = (queueList && queueList.getAttribute('aria-label')
                    ? queueList.getAttribute('aria-label').replace(/,\s*in order$/, '')
                    : 'Attack skills');
                var paletteButtons = palette.querySelectorAll('.mpl-cell > button.sro-slot');
                var queueButtons = queue.querySelectorAll('.mpl-cell > button.sro-slot');

                function readSkill(btn) {
                    if (!btn) return null;
                    var img = btn.querySelector('img.sro-slot__icon');
                    if (!img || !img.getAttribute('src')) return null;
                    var label = btn.getAttribute('aria-label') || '';
                    var name = label.split(',')[0].trim();
                    return { name: name, src: img.getAttribute('src') };
                }

                function clearPaletteSelection() {
                    if (selectedButton) {
                        selectedButton.setAttribute('aria-selected', 'false');
                        selectedButton.classList.remove('sro-slot--selected');
                    }
                    selectedButton = null;
                    selectedPalette = null;
                }

                function queuePosition(btn) {
                    var label = btn.getAttribute('aria-label') || '';
                    var m = /position\s+(\d+)/.exec(label);
                    return m ? Number(m[1]) : 1;
                }

                function fillQueueSlot(btn, skill) {
                    var pos = queuePosition(btn);
                    btn.innerHTML = '<img class="sro-slot__icon" alt="" width="32" height="32" draggable="false" decoding="async" src="' + skill.src + '">';
                    btn.setAttribute('aria-label', skill.name + ', ' + queueArea + ', position ' + pos);
                    btn.removeAttribute('data-empty');
                }

                function clearQueueSlot(btn) {
                    var pos = queuePosition(btn);
                    btn.innerHTML = '';
                    btn.setAttribute('aria-label', queueArea + ', position ' + pos + ', empty');
                    btn.setAttribute('data-empty', '');
                }

                paletteButtons.forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var skill = readSkill(btn);
                        if (!skill) return;
                        if (selectedButton === btn) {
                            clearPaletteSelection();
                            return;
                        }
                        clearPaletteSelection();
                        selectedPalette = skill;
                        selectedButton = btn;
                        btn.setAttribute('aria-selected', 'true');
                        btn.classList.add('sro-slot--selected');
                    });
                    btn.addEventListener('dblclick', function () {
                        var skill = readSkill(btn);
                        if (!skill) return;
                        var empty = Array.prototype.slice.call(queueButtons).find(function (q) {
                            return !readSkill(q);
                        });
                        if (empty) {
                            fillQueueSlot(empty, skill);
                            clearPaletteSelection();
                        }
                    });
                });

                queueButtons.forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var current = readSkill(btn);
                        if (selectedPalette) {
                            fillQueueSlot(btn, selectedPalette);
                            clearPaletteSelection();
                        } else if (current) {
                            clearQueueSlot(btn);
                        }
                    });
                });
            });

            /* Pet-Filter pick logs: filter + sort */
            var logs = win.querySelector('.mpl-logs');
            if (logs) {
                var logTable = logs.querySelector('table.mpl-log-table');
                var logBody = logTable ? logTable.querySelector('tbody') : null;
                if (logTable && logBody) {
                    var applyLogs = function () {
                        var values = {};
                        logs.querySelectorAll('.mpl-log-filters [role="combobox"]').forEach(function (trigger) {
                            var key = trigger.getAttribute('aria-label') || '';
                            var textEl = trigger.querySelector('.mpl-option');
                            values[key] = textEl ? textEl.textContent.trim() : 'All';
                        });
                        var rows = Array.prototype.slice.call(logBody.querySelectorAll('tr'));
                        rows.forEach(function (row) {
                            var dateText = row.children[3] ? row.children[3].textContent.trim() : '';
                            var m = /^(\d{1,2})\/([A-Za-z]{3})\/(\d{4})/.exec(dateText);
                            var visible = true;
                            if (m) {
                                if (values.Day && values.Day !== 'All' && leadingZero(Number(m[1])) !== values.Day) visible = false;
                                if (values.Month && values.Month !== 'All' && m[2].toLowerCase() !== values.Month.toLowerCase()) visible = false;
                                if (values.Year && values.Year !== 'All' && m[3] !== values.Year) visible = false;
                            }
                            row.hidden = !visible;
                        });

                        var sortMode = values.Sort || 'Newest';
                        rows.sort(function (a, b) {
                            var aDate = parseLogDate(a.children[3] ? a.children[3].textContent : '') || 0;
                            var bDate = parseLogDate(b.children[3] ? b.children[3].textContent : '') || 0;
                            var aItem = a.children[1] ? a.children[1].textContent.trim() : '';
                            var bItem = b.children[1] ? b.children[1].textContent.trim() : '';
                            var aArea = a.children[2] ? a.children[2].textContent.trim() : '';
                            var bArea = b.children[2] ? b.children[2].textContent.trim() : '';
                            if (sortMode === 'Oldest') return aDate - bDate;
                            if (sortMode === 'Item (A-Z)') return aItem.localeCompare(bItem);
                            if (sortMode === 'Item (Z-A)') return bItem.localeCompare(aItem);
                            if (sortMode === 'Area') return aArea.localeCompare(bArea) || bDate - aDate;
                            return bDate - aDate;
                        });
                        rows.forEach(function (row) { logBody.appendChild(row); });
                        var visibleIndex = 0;
                        rows.forEach(function (row) {
                            if (!row.hidden) {
                                visibleIndex += 1;
                                if (row.children[0]) row.children[0].textContent = String(visibleIndex);
                            }
                        });
                    };
                    logs.addEventListener('sro:combobox-change', function (e) {
                        if (e.target.closest && e.target.closest('.mpl-log-filters')) applyLogs();
                    });
                    applyLogs();
                }
            }

            /* Auto-Alchemy inventory, queue and buttons */
            var alchemyPage = win.querySelector('[data-page="alchemy"]');
            if (alchemyPage) {
                var inventory = alchemyPage.querySelector('.mpl-alc-inventory');
                var preview = alchemyPage.querySelector('.mpl-alc-item');
                var config = alchemyPage.querySelector('.mpl-alc-config');
                var tasksTable = alchemyPage.querySelector('table.mpl-alc-tasks');
                var tasksBody = tasksTable ? tasksTable.querySelector('tbody') : null;
                var message = alchemyPage.querySelector('.mpl-alc-message');
                var startBtn = alchemyPage.querySelector('.mpl-alc-actions [data-alc-action="start"]');
                var removeBtn = alchemyPage.querySelector('.mpl-alc-actions [data-alc-action="remove"]');
                var taskCounter = tasksBody ? tasksBody.querySelectorAll('tr').length : 0;
                var running = false;
                var modeDescriptions = {
                    'Plus (D1-11)': 'Raises the plus of 1st to 11th degree items to the target.',
                    'Plus (D12+)': 'Raises the plus of 12th degree and higher items to the target. From +5, it starts only with Use Proof ticked.',
                    'White Stats': 'Uses Attribute Stones until each ticked white stat reaches its value.',
                    'Blue Stats': 'Uses Magic Stones until each ticked blue stat reaches its value.',
                    'Fate': 'Uses Wheels of Fate until the target lines, or the ticked blue lines, are reached: | stops at any of them, & only at all of them.'
                };

                function setMessage(text) {
                    if (message) message.textContent = text;
                }

                function comboText(combo) {
                    if (!combo) return '';
                    var option = combo.querySelector('.sro-dropdown__value .mpl-option') || combo.querySelector('.mpl-option');
                    return option ? option.textContent.trim() : '';
                }

                function configFieldCombo(labelText) {
                    if (!config) return null;
                    var fields = config.querySelectorAll('.mpl-alc-field');
                    for (var i = 0; i < fields.length; i++) {
                        var label = fields[i].querySelector('.mpl-alc-label');
                        if (label && label.textContent.trim() === labelText) {
                            return fields[i].querySelector('[role="combobox"]');
                        }
                    }
                    return null;
                }

                function configRows() {
                    if (!config) return [];
                    return Array.prototype.slice.call(config.querySelectorAll('.mpl-alc-table tbody tr'));
                }

                function rowInfo(row) {
                    var head = row.querySelector('th[scope="row"]');
                    var name = head ? head.textContent.trim() : '';
                    var input = row.querySelector('.sro-stepper__input');
                    var checkbox = row.querySelector('input[type="checkbox"]');
                    return {
                        row: row,
                        head: head,
                        name: name,
                        value: input ? input.value.trim() : '',
                        on: !!(checkbox && checkbox.checked),
                        checkbox: checkbox,
                        fullWidth: !!(head && head.colSpan > 1)
                    };
                }

                function specialCheckbox(labelText) {
                    var rows = configRows();
                    for (var i = 0; i < rows.length; i++) {
                        var info = rowInfo(rows[i]);
                        if (info.name === labelText) return info.checkbox;
                    }
                    return null;
                }

                function specialValue(labelText) {
                    var rows = configRows();
                    for (var i = 0; i < rows.length; i++) {
                        var info = rowInfo(rows[i]);
                        if (info.name === labelText && info.value !== '') return info.value;
                    }
                    return '';
                }

                function statRows() {
                    return configRows().map(rowInfo).filter(function (info) {
                        if (!info.name || info.fullWidth) return false;
                        if (info.name === 'Desired Plus' || info.name === 'Target Lines') return false;
                        return !!info.checkbox;
                    });
                }

                function buildSummary(modeText) {
                    var active = statRows().filter(function (info) { return info.on; });
                    if (/^Plus/.test(modeText)) {
                        var plus = parseInt(specialValue('Desired Plus'), 10);
                        if (isNaN(plus)) plus = 9;
                        var plusParts = ['Desired +' + plus];
                        active.forEach(function (info) { plusParts.push(info.name + info.value); });
                        var proof = specialCheckbox('Use Proof');
                        if (/D12/.test(modeText) && proof && proof.checked) plusParts.push('Use Proof');
                        return plusParts.join(', ');
                    }
                    if (/^Fate$/i.test(modeText)) {
                        var lines = parseInt(specialValue('Target Lines'), 10);
                        if (isNaN(lines)) lines = 8;
                        var fateParts = ['[' + lines + '] Target Lines'];
                        active.forEach(function (info) {
                            var shortName = info.name.length <= 3 ? info.name.toUpperCase() : info.name;
                            fateParts.push('| ' + info.value + ' ' + shortName + ' lines');
                        });
                        return fateParts.join(' ');
                    }
                    if (!active.length) return null;
                    var parts = [];
                    var catalyst = specialCheckbox('Use Catalyst');
                    if (catalyst && catalyst.checked) parts.push('Use Catalyst');
                    active.forEach(function (info) { parts.push(info.name + ' ' + info.value + '%'); });
                    return parts.join(', ');
                }

                if (inventory) {
                    var invButtons = inventory.querySelectorAll('.sro-slot-grid__cells button.sro-slot');
                    invButtons.forEach(function (slot) {
                        slot.addEventListener('click', function () {
                            var label = slot.getAttribute('aria-label') || '';
                            if (!label || label.indexOf('Empty slot') === 0) return;
                            invButtons.forEach(function (other) {
                                other.setAttribute('aria-selected', other === slot ? 'true' : 'false');
                                other.classList.toggle('sro-slot--selected', other === slot);
                                if (other === slot) other.setAttribute('data-selected', 'true');
                                else other.removeAttribute('data-selected');
                            });
                            var parts = label.split(',');
                            var itemName = parts[0].trim();
                            var itemType = parts.length > 1 ? parts[parts.length - 1].trim() : '';
                            var img = slot.querySelector('img.sro-slot__icon');
                            if (preview) {
                                var pImg = preview.querySelector('img.sro-slot__icon');
                                if (pImg && img) {
                                    pImg.setAttribute('src', img.getAttribute('src') || '');
                                    pImg.setAttribute('alt', itemName);
                                }
                                var pText = preview.querySelector('span:not(.sro-slot)');
                                if (pText) pText.textContent = itemName;
                                var pSlot = preview.querySelector('.sro-slot');
                                if (pSlot) pSlot.setAttribute('aria-label', itemName);
                            }
                            var typeCombo = configFieldCombo('Item Type');
                            if (typeCombo && typeCombo._sroSetValue) typeCombo._sroSetValue(itemType);
                        });
                    });
                }

                if (config) {
                    config.addEventListener('sro:combobox-change', function (e) {
                        var field = e.target.closest ? e.target.closest('.mpl-alc-field') : null;
                        if (!field) return;
                        var labelEl = field.querySelector('.mpl-alc-label');
                        if (labelEl && labelEl.textContent.trim() === 'Mode') {
                            var value = e.detail && e.detail.value;
                            if (message && modeDescriptions[value]) message.textContent = modeDescriptions[value];
                        }
                    });
                    config.addEventListener('change', function (e) {
                        if (!e.target.matches || !e.target.matches('input[type="checkbox"]')) return;
                        var row = e.target.closest('tr');
                        if (row) {
                            if (e.target.checked) row.setAttribute('data-on', 'true');
                            else row.removeAttribute('data-on');
                        }
                    });
                    config.querySelectorAll('.mpl-alc-table tbody tr').forEach(function (row) {
                        var rowHead = row.querySelector('th[scope="row"]');
                        if (!rowHead || rowHead.colSpan > 1) return;
                        var toggle = row.querySelector('input[type="checkbox"]');
                        if (toggle) {
                            if (toggle.checked) row.setAttribute('data-on', 'true');
                            else row.removeAttribute('data-on');
                        }
                    });
                }

                function selectedInventoryItem() {
                    if (!inventory) return null;
                    var active = inventory.querySelector('.sro-slot-grid__cells button.sro-slot[aria-selected="true"]')
                        || inventory.querySelector('.sro-slot-grid__cells button.sro-slot[data-selected="true"]');
                    if (!active) return null;
                    var label = active.getAttribute('aria-label') || '';
                    if (!label || label.indexOf('Empty slot') === 0) return null;
                    var parts = label.split(',');
                    return {
                        slot: active,
                        label: label,
                        name: parts[0].trim(),
                        type: parts.length > 1 ? parts[parts.length - 1].trim() : ''
                    };
                }

                function renumberTasks() {
                    if (!tasksBody) return;
                    var rows = tasksBody.querySelectorAll('tr');
                    rows.forEach(function (row, i) {
                        var input = row.querySelector('input[type="checkbox"]');
                        var label = row.querySelector('.sro-check__label');
                        var sr = label ? label.querySelector('.sr-only') : null;
                        var id = 'alchemy-task-' + (i + 1);
                        if (input) input.id = id;
                        var lab = row.querySelector('label.sro-check');
                        if (lab) lab.setAttribute('for', id);
                        if (label) label.id = id + '-label';
                        if (input) input.setAttribute('aria-labelledby', id + '-label');
                        if (sr) sr.textContent = 'Select task ' + (i + 1);
                    });
                }

                function syncStatuses() {
                    if (!tasksBody) return;
                    var rows = tasksBody.querySelectorAll('tr');
                    rows.forEach(function (row, i) {
                        var cell = row.children[3];
                        if (!cell) return;
                        var status = running && i === 0 ? 'Running' : 'Queued';
                        cell.setAttribute('data-status', status.toLowerCase());
                        cell.textContent = status;
                    });
                }

                function updateButtons() {
                    var rows = tasksBody ? tasksBody.querySelectorAll('tr') : [];
                    if (startBtn) {
                        startBtn.disabled = rows.length === 0;
                        startBtn.classList.toggle('sro-skin-button-green', !running);
                        startBtn.classList.toggle('sro-skin-button-red', running);
                        var startLabel = startBtn.querySelector('.sro-button__label');
                        if (startLabel) startLabel.textContent = running ? 'Stop' : 'Start';
                    }
                    if (removeBtn) {
                        removeBtn.disabled = !tasksBody || !tasksBody.querySelector('input[type="checkbox"]:checked');
                    }
                }

                function addTask() {
                    if (!tasksBody) return;
                    var item = selectedInventoryItem();
                    if (!item) {
                        setMessage('Select an item from the inventory first.');
                        return;
                    }
                    var modeCombo = configFieldCombo('Mode');
                    var modeText = comboText(modeCombo) || 'White Stats';

                    if (/D12/.test(modeText)) {
                        var proof = specialCheckbox('Use Proof');
                        var plusValue = parseInt(specialValue('Desired Plus'), 10);
                        if (isNaN(plusValue)) plusValue = 9;
                        if (proof && !proof.checked && plusValue > 5) {
                            setMessage('From +5, Plus (D12+) starts only with Use Proof ticked.');
                            return;
                        }
                    }

                    var summary = buildSummary(modeText);
                    if (!summary) {
                        setMessage('Tick at least one stat (On) for this task.');
                        return;
                    }

                    var nextId = tasksBody.children.length + 1;
                    var now = new Date();
                    var time = leadingZero(now.getHours()) + ':' + leadingZero(now.getMinutes());
                    var row = document.createElement('tr');
                    var checkboxId = 'alchemy-task-' + nextId;
                    row.innerHTML = '<td data-align="start"><label class="sro-check" for="' + checkboxId + '">'
                        + '<input id="' + checkboxId + '" class="sro-check__input" aria-labelledby="' + checkboxId + '-label" type="checkbox">'
                        + '<span class="sro-check__box sro-bitmap sro-skin-check" aria-hidden="true"></span>'
                        + '<span class="sro-check__text"><span id="' + checkboxId + '-label" class="sro-check__label">'
                        + '<span class="sr-only">Select task ' + nextId + '</span></span></span></label></td>'
                        + '<th scope="row" data-align="start"><span></span></th>'
                        + '<td data-align="start">' + time + '</td>'
                        + '<td data-status="queued" data-align="start">Queued</td>';
                    var methodSpan = row.querySelector('th span');
                    methodSpan.textContent = modeText;
                    methodSpan.setAttribute('title', item.name + ': ' + summary);
                    tasksBody.appendChild(row);
                    renumberTasks();
                    syncStatuses();
                    updateButtons();
                    setMessage('Task ' + nextId + ' added.');
                }

                if (tasksBody && removeBtn) {
                    tasksBody.addEventListener('click', function (e) {
                        if (e.target.closest('label.sro-check, input')) return;
                        var tr = e.target.closest('tr');
                        if (!tr) return;
                        var cb = tr.querySelector('input[type="checkbox"]');
                        if (!cb) return;
                        cb.checked = !cb.checked;
                        cb.dispatchEvent(new Event('change', { bubbles: true }));
                        updateButtons();
                    });
                    tasksBody.addEventListener('change', function (e) {
                        if (e.target.matches && e.target.matches('input[type="checkbox"]')) updateButtons();
                    });
                }

                alchemyPage.querySelectorAll('.mpl-alc-actions [data-alc-action]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var action = btn.getAttribute('data-alc-action');
                        if (action === 'add') {
                            addTask();
                        } else if (action === 'remove') {
                            if (!tasksBody) return;
                            var checked = Array.prototype.slice.call(tasksBody.querySelectorAll('input[type="checkbox"]:checked'))
                                .map(function (cb) { return cb.closest('tr'); });
                            if (!checked.length) return;
                            checked.forEach(function (row) { if (row) row.remove(); });
                            if (!tasksBody.querySelector('tr')) running = false;
                            renumberTasks();
                            syncStatuses();
                            updateButtons();
                        } else if (action === 'reset') {
                            if (!tasksBody) return;
                            tasksBody.innerHTML = '';
                            running = false;
                            updateButtons();
                            syncStatuses();
                        } else if (action === 'start') {
                            if (!tasksBody) return;
                            if (!tasksBody.querySelector('tr')) {
                                running = false;
                                updateButtons();
                                return;
                            }
                            running = !running;
                            syncStatuses();
                            updateButtons();
                        } else if (action === 'log') {
                            if (!tasksBody) return;
                            var rows = tasksBody.querySelectorAll('tr');
                            if (!rows.length) {
                                toast('Alchemy log is empty.', { title: 'Log' });
                                return;
                            }
                            var lines = [];
                            rows.forEach(function (row, i) {
                                var method = row.querySelector('th');
                                var status = row.children[3];
                                lines.push((i + 1) + '. ' + (method ? method.textContent.trim() : 'Task')
                                    + ' - ' + (status ? status.textContent.trim() : 'Queued'));
                            });
                            toast(lines.join(' | '), { title: 'Alchemy log', duration: 5000 });
                        }
                    });
                });

                syncStatuses();
                updateButtons();
            }
        });
    }

    function init(root) {
        root = root || document;
        initFrames(root);
        initTabs(root);
        initDropdowns(root);
        initStaticComboboxes(root);
        initSteppers(root);
        initSliders(root);
        initScrolls(root);
        initTables(root);
        initWindows(root);
        initMacro(root);
        initDialogs();
        initTooltips();
    }

    document.addEventListener('click', function (e) {
        if (openDropdown && !openDropdown.wrap.contains(e.target) && !openDropdown.popup.contains(e.target)) {
            closeDropdown(openDropdown);
        }
        if (openCombo && !openCombo.trigger.contains(e.target) && !openCombo.popup.contains(e.target)) {
            closeStaticCombo();
        }
    });

    window.addEventListener('resize', function () {
        if (openDropdown) positionDropdown(openDropdown);
        if (openCombo) positionDropdown({ trigger: openCombo.trigger, popup: openCombo.popup });
    });

    window.addEventListener('scroll', function () {
        if (openDropdown) positionDropdown(openDropdown);
        if (openCombo) positionDropdown({ trigger: openCombo.trigger, popup: openCombo.popup });
    }, true);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { init(document); });
    } else {
        init(document);
    }

    global.SroUI = {
        init: init,
        ensureChrome: ensureChrome,
        toast: toast,
        setProgress: setProgress,
        setCooldown: setCooldown,
        setScale: function (scale) {
            document.documentElement.style.setProperty('--sro-scale', String(scale));
        },
        setClientFont: function (enabled) {
            document.body.classList.toggle('sro-client', !!enabled);
        },
        refresh: function (root) {
            init(root || document);
        }
    };
})(window);
