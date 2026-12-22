const NAME_HEADER_RE = /nama|name|peserta|participant|user|student|siswa|kursus|course|bootcamp|event|quiz|sesi|session|organisasi|organization|mitra|sekolah|school|paket|package|label|topic|topik|pertanyaan|question|judul|title|chapter|fokus/i;
const SKIP_HEADER_RE = /^(#|no\.?|id|pilih|select|thumbnail|foto|avatar|kode|code|key|tanggal|date|waktu|time)$/i;
const ACTION_HEADER_RE = /^(aksi|action|actions)$/i;
const FALLBACK_ACTION_HEADER_RE = /^(detail|video)$/i;
const EMPTY_PLACEHOLDERS = new Set(['', '-', '—', '–', 'n/a', 'null']);
const SIZE_CLASS_RE = /\b(w-8|h-8|w-10|h-10|w-12|h-12)\b/;
const CENTER_CLASS_RE = /\b(rounded-full|place-items-center|justify-center)\b/;
const EMPHASIS_SELECTOR = 'b, strong, h1, h2, h3, h4, .font-bold, .font-semibold, .font-extrabold, .font-medium';

function normalizeText(value) {
    return (value || '').replace(/\s+/g, ' ').trim();
}

function isPlaceholder(text) {
    return EMPTY_PLACEHOLDERS.has(text.toLowerCase());
}

function isAvatarOrIconBox(el) {
    if (!el || el.nodeType !== Node.ELEMENT_NODE) {
        return false;
    }

    const tag = el.tagName.toLowerCase();
    if (tag === 'svg' || tag === 'img' || el.closest('svg')) {
        return true;
    }

    const cls = typeof el.className === 'string' ? el.className : '';
    if (/\bavatar\b/i.test(cls)) {
        return true;
    }

    if (SIZE_CLASS_RE.test(cls) && CENTER_CLASS_RE.test(cls)) {
        const text = normalizeText(el.textContent);
        if (text.length <= 3) {
            return true;
        }
    }

    return false;
}

function isInsideAvatarOrIconBox(node, stopAt) {
    let cur = node.nodeType === Node.ELEMENT_NODE ? node : node.parentElement;
    while (cur && cur !== stopAt) {
        if (isAvatarOrIconBox(cur)) {
            return true;
        }
        cur = cur.parentElement;
    }
    return false;
}

function detectCheckboxColumn(table) {
    for (const tbody of table.tBodies) {
        for (const row of tbody.rows) {
            if (row.cells.length <= 1) {
                continue;
            }
            for (let i = 0; i < row.cells.length; i++) {
                const cell = row.cells[i];
                const cb = cell.querySelector('input[type="checkbox"]');
                if (!cb) {
                    continue;
                }
                const text = normalizeText(cell.textContent);
                if (text === '') {
                    return i;
                }
            }
            return -1;
        }
    }
    return -1;
}

function isActionColumn(colIdx, headers, cell) {
    const header = headers[colIdx] || '';
    if (ACTION_HEADER_RE.test(header)) {
        return true;
    }
    if (colIdx === headers.length - 1 && FALLBACK_ACTION_HEADER_RE.test(header) && cell && cell.querySelector('a, button, form')) {
        return true;
    }
    return false;
}

function detectNameColumn(table, headers, checkboxColIndex) {
    const explicit = table.dataset.mobileNameCol;
    if (explicit !== undefined && explicit !== '') {
        const parsed = Number.parseInt(explicit, 10);
        if (Number.isInteger(parsed) && parsed >= 0 && parsed < headers.length) {
            return parsed;
        }
    }

    for (let i = 0; i < headers.length; i++) {
        if (i === checkboxColIndex || ACTION_HEADER_RE.test(headers[i])) {
            continue;
        }
        if (NAME_HEADER_RE.test(headers[i])) {
            return i;
        }
    }

    const sampleRow = table.tBodies[0]?.rows?.[0];
    for (let i = 0; i < headers.length; i++) {
        if (i === checkboxColIndex || ACTION_HEADER_RE.test(headers[i]) || SKIP_HEADER_RE.test(headers[i])) {
            continue;
        }
        const sampleCell = sampleRow?.cells?.[i];
        if (sampleCell && sampleCell.querySelector('img') && normalizeText(sampleCell.textContent) === '') {
            continue;
        }
        return i;
    }

    return 0;
}

function extractTextLines(cell) {
    const lines = [];
    const walker = document.createTreeWalker(cell, NodeFilter.SHOW_TEXT, {
        acceptNode(node) {
            if (isInsideAvatarOrIconBox(node, cell)) {
                return NodeFilter.FILTER_REJECT;
            }
            return NodeFilter.FILTER_ACCEPT;
        },
    });

    let current;
    while ((current = walker.nextNode())) {
        const parts = (current.nodeValue || '').split(/\r?\n/);
        for (const part of parts) {
            const clean = normalizeText(part);
            if (!isPlaceholder(clean)) {
                lines.push(clean);
            }
        }
    }

    return lines;
}

function extractRowName(row, nameColIndex, checkboxColIndex, headers) {
    if (row.dataset.mobileName) {
        const explicit = normalizeText(row.dataset.mobileName);
        if (explicit) {
            return explicit;
        }
    }

    const cell = row.cells[nameColIndex];
    if (cell) {
        const tagged = cell.querySelector('[data-mobile-name]');
        if (tagged) {
            const taggedText = normalizeText(tagged.textContent);
            if (!isPlaceholder(taggedText)) {
                return taggedText;
            }
        }

        const emphasisEls = cell.querySelectorAll(EMPHASIS_SELECTOR);
        for (const el of emphasisEls) {
            if (isInsideAvatarOrIconBox(el, cell)) {
                continue;
            }
            const text = normalizeText(el.textContent);
            if (!isPlaceholder(text)) {
                return text;
            }
        }

        const lines = extractTextLines(cell);
        if (lines.length > 0) {
            return lines[0];
        }
    }

    // Fallback: combine up to 2 short meaningful values from other non-checkbox, non-action cells
    const parts = [];
    for (let i = 0; i < row.cells.length; i++) {
        if (i === checkboxColIndex || i === nameColIndex) {
            continue;
        }
        const other = row.cells[i];
        if (isActionColumn(i, headers, other)) {
            continue;
        }
        const lines = extractTextLines(other);
        if (lines.length > 0) {
            parts.push(lines[0]);
            if (parts.length >= 2) {
                break;
            }
        }
    }

    if (parts.length > 0) {
        return parts.join(' · ');
    }

    return '-';
}

function createDialog() {
    const dialog = document.createElement('dialog');
    dialog.className = 'mlist-sheet';
    dialog.setAttribute('aria-modal', 'true');
    dialog.innerHTML = `
        <div class="mlist-sheet-panel">
            <div class="mlist-sheet-handle" aria-hidden="true"></div>
            <div class="mlist-sheet-header">
                <h3 class="mlist-sheet-title"></h3>
                <button type="button" class="mlist-sheet-close" aria-label="Tutup">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
                </button>
            </div>
            <div class="mlist-sheet-body"></div>
            <div class="mlist-sheet-actions" hidden></div>
        </div>
    `;
    return dialog;
}

function createChevron() {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('class', 'mlist-chevron');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2.2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    const path = document.createElementNS(ns, 'path');
    path.setAttribute('d', 'm9 18 6-6-6-6');
    svg.appendChild(path);
    return svg;
}

function enhanceTable(table) {
    if (table.dataset.mlistEnhanced === 'true') {
        return;
    }
    if (table.dataset.mobileTable === 'off' || table.closest('[data-mobile-table="off"]')) {
        return;
    }
    if (!table.tBodies || table.tBodies.length === 0) {
        return;
    }

    let totalRows = 0;
    for (const tbody of table.tBodies) {
        totalRows += tbody.rows.length;
    }
    if (totalRows === 0) {
        return;
    }

    const headerRow = table.tHead?.rows?.[0];
    if (!headerRow || headerRow.cells.length === 0) {
        return;
    }

    const headers = Array.from(headerRow.cells).map((cell) => normalizeText(cell.textContent));
    const checkboxColIndex = detectCheckboxColumn(table);
    const nameColIndex = detectNameColumn(table, headers, checkboxColIndex);

    const list = document.createElement('ul');
    list.className = 'mlist-mobile';
    list.setAttribute('role', 'list');

    const dialog = createDialog();
    const titleEl = dialog.querySelector('.mlist-sheet-title');
    const bodyEl = dialog.querySelector('.mlist-sheet-body');
    const actionsEl = dialog.querySelector('.mlist-sheet-actions');
    const closeBtn = dialog.querySelector('.mlist-sheet-close');

    let restoreQueue = [];

    const restoreNodes = () => {
        for (const item of restoreQueue) {
            for (const node of item.nodes) {
                item.cell.appendChild(node);
            }
        }
        restoreQueue = [];
        bodyEl.replaceChildren();
        actionsEl.replaceChildren();
        actionsEl.hidden = true;
        document.documentElement.classList.remove('mlist-scroll-lock');
    };

    const openDetail = (row, titleText) => {
        if (restoreQueue.length > 0) {
            restoreNodes();
        }

        titleEl.textContent = titleText;
        let hasActions = false;

        Array.from(row.cells).forEach((cell, idx) => {
            if (idx === checkboxColIndex) {
                return;
            }
            const nodes = Array.from(cell.childNodes);
            if (nodes.length === 0) {
                return;
            }

            restoreQueue.push({ cell, nodes });

            if (isActionColumn(idx, headers, cell)) {
                hasActions = true;
                for (const node of nodes) {
                    actionsEl.appendChild(node);
                }
            } else {
                const field = document.createElement('div');
                field.className = 'mlist-detail-field';

                const labelText = headers[idx] || '';
                if (labelText) {
                    const label = document.createElement('div');
                    label.className = 'mlist-detail-label';
                    label.textContent = labelText;
                    field.appendChild(label);
                }

                const value = document.createElement('div');
                value.className = 'mlist-detail-value';
                for (const node of nodes) {
                    value.appendChild(node);
                }
                field.appendChild(value);
                bodyEl.appendChild(field);
            }
        });

        actionsEl.hidden = !hasActions;
        document.documentElement.classList.add('mlist-scroll-lock');

        if (!dialog.open) {
            dialog.showModal();
        }
        bodyEl.scrollTop = 0;
    };

    dialog.addEventListener('close', restoreNodes);

    closeBtn.addEventListener('click', () => {
        if (dialog.open) {
            dialog.close();
        }
    });

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog && dialog.open) {
            dialog.close();
            return;
        }

        const btn = event.target.closest('button');
        if (
            btn &&
            btn.type === 'button' &&
            btn !== closeBtn &&
            !btn.closest('.mlist-sheet-header')
        ) {
            queueMicrotask(() => {
                if (dialog.open) {
                    dialog.close();
                }
            });
        }
    });

    const desktopMq = window.matchMedia('(min-width: 768px)');
    const handleViewportChange = () => {
        if (desktopMq.matches && dialog.open) {
            dialog.close();
        }
    };
    if (typeof desktopMq.addEventListener === 'function') {
        desktopMq.addEventListener('change', handleViewportChange);
    } else if (typeof desktopMq.addListener === 'function') {
        desktopMq.addListener(handleViewportChange);
    }

    for (const tbody of table.tBodies) {
        for (const row of tbody.rows) {
            if (row.cells.length === 1 && row.cells[0].colSpan > 1) {
                const emptyLi = document.createElement('li');
                emptyLi.className = 'mlist-empty';
                for (const child of row.cells[0].childNodes) {
                    emptyLi.appendChild(child.cloneNode(true));
                }
                list.appendChild(emptyLi);
                continue;
            }

            const titleText = extractRowName(row, nameColIndex, checkboxColIndex, headers);
            const li = document.createElement('li');
            li.className = 'mlist-row';

            if (checkboxColIndex !== -1) {
                const origCb = row.cells[checkboxColIndex]?.querySelector('input[type="checkbox"]');
                if (origCb) {
                    const cbLabel = document.createElement('label');
                    cbLabel.className = 'mlist-check-wrap';
                    const mobileCb = document.createElement('input');
                    mobileCb.type = 'checkbox';
                    mobileCb.className = 'mlist-check';
                    mobileCb.checked = origCb.checked;
                    mobileCb.setAttribute('aria-label', `Pilih ${titleText}`);

                    mobileCb.addEventListener('change', () => {
                        origCb.checked = mobileCb.checked;
                        origCb.dispatchEvent(new Event('change', { bubbles: true }));
                    });
                    origCb.addEventListener('change', () => {
                        mobileCb.checked = origCb.checked;
                    });

                    cbLabel.appendChild(mobileCb);
                    li.appendChild(cbLabel);
                }
            }

            const trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.className = 'mlist-trigger';

            const nameSpan = document.createElement('span');
            nameSpan.className = 'mlist-name';
            nameSpan.textContent = titleText;

            trigger.appendChild(nameSpan);
            trigger.appendChild(createChevron());
            trigger.addEventListener('click', () => openDetail(row, titleText));

            li.appendChild(trigger);
            list.appendChild(li);
        }
    }

    table.dataset.mlistEnhanced = 'true';
    table.insertAdjacentElement('afterend', list);

    const wrap = table.closest('.overflow-x-auto');
    if (wrap) {
        wrap.classList.add('mlist-wrap-enhanced');
        wrap.insertAdjacentElement('afterend', dialog);
    } else {
        list.insertAdjacentElement('afterend', dialog);
    }
}

export function initMobileLists(root = document) {
    if (!root || typeof root.querySelectorAll !== 'function') {
        return;
    }
    const tables = root.querySelectorAll('table');
    tables.forEach((table) => enhanceTable(table));
}
