(() => {
    'use strict';
    const day = 86400000;
    const isoDate = date => date.toISOString().slice(0, 10);
    const formatter = new Intl.DateTimeFormat('fa-IR-u-ca-persian', {timeZone: 'UTC', dateStyle: 'medium'});
    const parts = new Intl.DateTimeFormat('en-US-u-ca-persian', {
        timeZone: 'UTC', year: 'numeric', month: 'numeric', day: 'numeric',
    });
    const monthFormatter = new Intl.DateTimeFormat('fa-IR-u-ca-persian', {timeZone: 'UTC', year: 'numeric', month: 'long'});
    const tehranDay = new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Tehran', dateStyle: 'short'});
    const attached = new WeakSet();
    const dateFor = value => new Date(value + 'T12:00:00Z');
    function persianParts(date) {
        const entries = Object.fromEntries(parts.formatToParts(date).map(part => [part.type, Number(part.value)]));
        return [entries.year, entries.month, entries.day];
    }
    function monthFirst(date) {
        return new Date(date.getTime() - (persianParts(date)[2] - 1) * day);
    }
    function button(container, label, action, className = 'btn btn-outline-secondary btn-sm') {
        const element = document.createElement('button');
        element.type = 'button';
        element.className = className;
        element.textContent = label;
        element.addEventListener('click', action);
        container.append(element);
        return element;
    }
    function enhance(input) {
        if (attached.has(input) || input.hidden || input.closest('[data-gregorian]')) return;
        attached.add(input);
        input.classList.add('visually-hidden');
        input.setAttribute('tabindex', '-1');
        const trigger = button(document.createElement('span'), 'انتخاب تاریخ شمسی', open, 'form-control hesabdar-calendar-trigger');
        trigger.id = input.id ? input.id + '-persian' : '';
        input.after(trigger);
        function update() {
            const iso = input.value.slice(0, 10);
            const date = dateFor(iso);
            trigger.disabled = input.disabled || input.readOnly;
            trigger.textContent = Number.isNaN(date.valueOf()) ? 'انتخاب تاریخ شمسی' : formatter.format(date) + (input.value.includes('T') ? ' | ' + input.value.slice(11, 16) : '');
            trigger.setAttribute('aria-label', 'تاریخ شمسی: ' + trigger.textContent);
        }
        input.addEventListener('change', update);
        input.addEventListener('input', update);
        input.addEventListener('invalid', () => trigger.focus());
        new MutationObserver(update).observe(input, {attributes: true, attributeFilter: ['value', 'disabled', 'readonly']});
        update();
        function open() {
            const original = input.value.slice(0, 10);
            const today = tehranDay.format(new Date());
            let first = monthFirst(dateFor(original || today));
            let selected = original;
            const dialog = document.createElement('dialog');
            dialog.className = 'hesabdar-calendar';
            dialog.setAttribute('aria-label', 'تقویم شمسی');
            const time = document.createElement('input');
            time.type = 'time';
            time.value = input.value.slice(11, 16) || '00:00';
            const header = document.createElement('header');
            const grid = document.createElement('div');
            grid.className = 'hesabdar-calendar-grid';
            const footer = document.createElement('footer');
            dialog.append(header, grid, footer);
            if (input.type === 'datetime-local') {
                const label = document.createElement('label');
                label.textContent = 'ساعت ';
                label.append(time);
                dialog.insertBefore(label, footer);
            }
            button(footer, 'امروز', () => {selected = today; first = monthFirst(dateFor(today)); render();});
            if (!input.required) button(footer, 'پاک کردن', () => {selected = ''; render();});
            button(footer, 'ثبت تاریخ', () => {
                input.value = selected && input.type === 'datetime-local' ? selected + 'T' + (time.value || '00:00') : selected;
                input.dispatchEvent(new Event('input', {bubbles: true}));
                input.dispatchEvent(new Event('change', {bubbles: true}));
                dialog.close();
            }, 'btn btn-primary btn-sm');
            dialog.addEventListener('close', () => {dialog.remove(); update(); trigger.focus();}, {once: true});
            function render() {
                header.replaceChildren();
                grid.replaceChildren();
                button(header, 'ماه قبل', () => {first = monthFirst(new Date(first.getTime() - day)); render();});
                const title = document.createElement('strong');
                title.textContent = monthFormatter.format(first);
                header.append(title);
                button(header, 'ماه بعد', () => {first = monthFirst(new Date(first.getTime() + 32 * day)); render();});
                ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'].forEach(text => {
                    const cell = document.createElement('small'); cell.textContent = text; grid.append(cell);
                });
                const pad = (first.getUTCDay() + 1) % 7;
                for (let i = 0; i < pad; i++) grid.append(document.createElement('span'));
                const reference = persianParts(first)[1];
                for (let i = 0; i < 31; i++) {
                    const date = new Date(first.getTime() + i * day);
                    const [, month, number] = persianParts(date);
                    if (month !== reference) break;
                    const iso = isoDate(date);
                    const cell = button(grid, new Intl.NumberFormat('fa-IR').format(number), () => {
                        selected = iso;
                        for (const sibling of grid.querySelectorAll('button')) {
                            sibling.setAttribute('aria-pressed', String(sibling === cell));
                            sibling.classList.toggle('btn-primary', sibling === cell);
                            sibling.classList.toggle('btn-outline-secondary', sibling !== cell);
                        }
                        cell.focus();
                    }, 'btn btn-sm ' + (iso === selected ? 'btn-primary' : 'btn-outline-secondary'));
                    cell.setAttribute('aria-label', formatter.format(date));
                    cell.setAttribute('aria-pressed', String(iso === selected));
                    if (iso === today) cell.setAttribute('aria-current', 'date');
                    cell.disabled = Boolean((input.min && iso < input.min.slice(0, 10)) || (input.max && iso > input.max.slice(0, 10)));
                }
            }
            render();
            (input.closest('.modal') || document.body).append(dialog);
            dialog.showModal();
        }
    }
    function scan(root) {
        if (root instanceof HTMLInputElement && ['date', 'datetime-local'].includes(root.type)) enhance(root);
        root.querySelectorAll?.('input[type=date], input[type=datetime-local]').forEach(enhance);
    }
    scan(document);
    new MutationObserver(records => records.forEach(record => record.addedNodes.forEach(scan)))
        .observe(document.body, {subtree: true, childList: true});
})();
