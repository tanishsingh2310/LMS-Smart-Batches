(function () {
    'use strict';
    function place() {
        const batch = document.querySelector('.batches-launch');
        const cohort = document.querySelector('.smartcohort-launch');
        if (batch && cohort && batch !== cohort && !batch.contains(cohort) && !cohort.contains(batch)) {
            if (cohort.nextElementSibling !== batch) cohort.insertAdjacentElement('afterend', batch);
        }
    }
    // Native participant rows provide either a bulk checkbox or a profile link.
    function userId(row) {
        const check = row.querySelector('input[type="checkbox"][name^="user"], input[type="checkbox"][name="bulkuser[]"], input[type="checkbox"][id^="user"]');
        if (check) {
            const match = /^user_?(\d+)$/.exec(check.id) || /^user_?(\d+)$/.exec(check.name);
            if (match && Number(match[1]) > 0) return match[1];
            if (check.name === 'bulkuser[]' && /^[1-9]\d*$/.test(check.value)) return check.value;
        }
        const link = row.querySelector('a[href*="/user/view.php?"], a[href*="/user/profile.php?"]');
        if (link) {
            const id = new URL(link.href, document.baseURI).searchParams.get('id');
            if (/^[1-9]\d*$/.test(id || '')) return id;
        }
        return null;
    }
    function init() {
        place();
        if (!document.body || !window.M || !M.cfg || !M.cfg.wwwroot) return;
        const page = new URL(window.location.href);
        if (!/\/user\/index\.php$/.test(page.pathname)) return;
        const endpoint = M.cfg.wwwroot.replace(/\/$/, '') + '/enrol/batches/participant_batches.php';
        let scheduled = false;
        function schedule() {
            if (scheduled) return;
            scheduled = true;
            window.requestAnimationFrame(() => { scheduled = false; update(); });
        }
        function render(cell, names, kind) {
            cell.textContent = '';
            if (!names.length) { cell.textContent = '—'; return; }
            names.forEach(name => {
                const label = document.createElement('span');
                label.className = kind + '-participant-label';
                label.textContent = name;
                cell.appendChild(label);
            });
        }
        async function load(course, key, entries) {
            const ids = [...new Set(entries.map(entry => entry.id))];
            const data = new URLSearchParams({id: course, sesskey: key});
            ids.forEach(id => data.append('users[]', id));
            try {
                const result = await fetch(endpoint, {method: 'POST', credentials: 'same-origin', body: data, cache: 'no-store'});
                if (!result.ok) throw new Error('Batch lookup failed');
                const json = await result.json();
                if (!json.batches || typeof json.batches !== 'object' || !json.divisions || typeof json.divisions !== 'object') throw new Error('Invalid batch response');
                entries.forEach(({cell, id, kind}) => {
                    if (!cell.isConnected || cell.dataset.batchUserid !== id) return;
                    const names = kind === 'division' ? (typeof json.divisions[id] === 'string' ? [json.divisions[id]] : [])
                        : (Array.isArray(json.batches[id]) ? json.batches[id] : []);
                    render(cell, names, kind);
                });
            } catch (error) {
                entries.forEach(({cell, id}) => {
                    if (cell.isConnected && cell.dataset.batchUserid === id) cell.textContent = 'Unavailable';
                });
            }
        }
        function update() {
            place();
            const form = document.getElementById('participantsform');
            if (!form) return;
            const course = form.dataset.courseId || page.searchParams.get('id');
            const key = M.cfg.sesskey || (form.querySelector('input[name="sesskey"]') || {}).value;
            if (!/^[1-9]\d*$/.test(course || '') || !key) return;
            const table = form.querySelector('table#participants') || form.querySelector('table.generaltable');
            if (!table || !table.tHead || !table.tHead.rows.length) return;
            const header = table.tHead.rows[table.tHead.rows.length - 1];
            // Resolve the native column by its stable identifier, not translated text.
            function lastAccess(cell) {
                if (cell.classList.contains('lastaccess') || cell.id.endsWith('_lastaccess') ||
                    cell.dataset.column === 'lastaccess' || cell.dataset.sort === 'lastaccess' ||
                    cell.querySelector('[data-sort="lastaccess"], [data-sortby="lastaccess"], [data-column="lastaccess"]')) return true;
                return Array.from(cell.querySelectorAll('a[href]')).some(link => {
                    const url = new URL(link.href, document.baseURI);
                    return Array.from(url.searchParams.entries()).some(([key, value]) => /sort/i.test(key) && value === 'lastaccess');
                }) || /^last\s+(?:(?:course|site)\s+)?access(?:\s+to\s+course)?$/i.test(cell.textContent.trim());
            }
            const kinds = ['division', 'batch'];
            const nativeHeaders = Array.from(header.cells).filter(cell =>
                !cell.classList.contains('batch-participant-header') && !cell.classList.contains('division-participant-header'));
            const anchor = nativeHeaders.find(lastAccess);
            const insertionIndex = anchor ? nativeHeaders.indexOf(anchor) : nativeHeaders.length;
            // Insert in reverse order so both custom columns remain stable before Last access.
            let beforeHeader = anchor || null;
            for (const kind of [...kinds].reverse()) {
                let th = header.querySelector('.' + kind + '-participant-header');
                if (!th) {
                    th = document.createElement('th');
                    th.className = 'header ' + kind + '-participant-header';
                    th.scope = 'col';
                    th.textContent = kind === 'division' ? 'Division' : 'Batch';
                }
                if (th.parentNode !== header || th.nextElementSibling !== beforeHeader) {
                    header.insertBefore(th, beforeHeader);
                }
                beforeHeader = th;
            }
            const pending = [];
            Array.from(table.tBodies).forEach(body => Array.from(body.rows).forEach(row => {
                const id = userId(row);
                if (!id) {
                    row.querySelectorAll('.batch-participant-cell, .division-participant-cell').forEach(cell => cell.remove());
                    if (row.cells.length === 1 && row.cells[0].hasAttribute('colspan')) {
                        if (row.cells[0].colSpan !== header.cells.length) row.cells[0].colSpan = header.cells.length;
                    }
                    return;
                }
                const nativeCells = Array.from(row.cells).filter(cell =>
                    !cell.classList.contains('batch-participant-cell') && !cell.classList.contains('division-participant-cell'));
                let beforeCell = nativeCells[insertionIndex] || null;
                for (const kind of [...kinds].reverse()) {
                    let cell = row.querySelector('.' + kind + '-participant-cell');
                    if (!cell) {
                        cell = document.createElement('td');
                        cell.className = 'cell ' + kind + '-participant-cell';
                    }
                    if (cell.parentNode !== row || cell.nextElementSibling !== beforeCell) {
                        row.insertBefore(cell, beforeCell);
                    }
                    beforeCell = cell;
                    if (cell.dataset.batchUserid === id) continue;
                    cell.dataset.batchUserid = id;
                    cell.textContent = 'Loading…';
                    pending.push({cell, id, kind});
                }
            }));
            // Bound the request size even when the native table is in show-all mode.
            for (let offset = 0; offset < pending.length; offset += 200) {
                load(course, key, pending.slice(offset, offset + 200));
            }
        }
        const observer = new MutationObserver(schedule);
        observer.observe(document.body, {childList: true, subtree: true});
        update();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
