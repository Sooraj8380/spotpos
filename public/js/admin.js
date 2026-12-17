window.addEventListener('pageshow', function (event) {
    if (event.persisted) {
        document.documentElement.style.display = 'none';
        window.location.reload();
    }
});

document.addEventListener('DOMContentLoaded', function () {
    // Mobile sidebar drawer toggle
    const sidebar = document.getElementById('adminSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const toggleBtn = document.getElementById('sidebarToggleBtn');

    function closeSidebar() {
        sidebar?.classList.remove('show');
        backdrop?.classList.remove('show');
    }

    toggleBtn?.addEventListener('click', function () {
        sidebar?.classList.toggle('show');
        backdrop?.classList.toggle('show');
    });

    backdrop?.addEventListener('click', closeSidebar);

    // Desktop sidebar collapse toggle (icon-only mode)
    const collapseBtn = document.getElementById('sidebarCollapseBtn');
    const SIDEBAR_STORAGE_KEY = 'spotpos_sidebar_collapsed';
    const sidebarLinks = sidebar ? Array.from(sidebar.querySelectorAll('.sidebar-link')) : [];
    const sidebarTooltips = new Map();

    function syncSidebarTooltips() {
        const isDesktop = window.innerWidth >= 992;
        const isCollapsed = isDesktop && document.documentElement.classList.contains('sidebar-collapsed');

        sidebarLinks.forEach(function (link) {
            const existing = sidebarTooltips.get(link);
            if (isCollapsed) {
                if (!existing && typeof bootstrap !== 'undefined' && bootstrap.Tooltip) {
                    const label = link.querySelector('span')?.textContent?.trim();
                    if (label) {
                        const tooltip = new bootstrap.Tooltip(link, {
                            title: label,
                            placement: 'right',
                            trigger: 'hover focus',
                            container: 'body',
                        });
                        sidebarTooltips.set(link, tooltip);
                    }
                }
            } else if (existing) {
                existing.dispose();
                sidebarTooltips.delete(link);
            }
        });
    }

    function applyCollapsedState(collapsed, persist) {
        const isDesktop = window.innerWidth >= 992;
        const shouldCollapse = Boolean(collapsed) && isDesktop;
        document.documentElement.classList.toggle('sidebar-collapsed', shouldCollapse);

        if (collapseBtn) {
            collapseBtn.setAttribute('aria-expanded', shouldCollapse ? 'false' : 'true');
            collapseBtn.setAttribute('title', shouldCollapse ? 'Expand sidebar' : 'Collapse sidebar');
            collapseBtn.setAttribute('aria-label', shouldCollapse ? 'Expand sidebar' : 'Collapse sidebar');
        }

        if (persist) {
            try {
                localStorage.setItem(SIDEBAR_STORAGE_KEY, collapsed ? '1' : '0');
            } catch (e) {}
        }

        syncSidebarTooltips();
    }

    if (collapseBtn) {
        let initialCollapsed = false;
        try {
            initialCollapsed = localStorage.getItem(SIDEBAR_STORAGE_KEY) === '1';
        } catch (e) {}
        applyCollapsedState(initialCollapsed, false);

        collapseBtn.addEventListener('click', function () {
            const nextCollapsed = !document.documentElement.classList.contains('sidebar-collapsed');
            applyCollapsedState(nextCollapsed, true);
            window.setTimeout(function () {
                window.dispatchEvent(new Event('resize'));
            }, 240);
        });

        window.addEventListener('resize', function () {
            let savedCollapsed = false;
            try {
                savedCollapsed = localStorage.getItem(SIDEBAR_STORAGE_KEY) === '1';
            } catch (e) {}
            applyCollapsedState(savedCollapsed, false);
        });
    }

    // Initialize Bootstrap toasts
    document.querySelectorAll('.toast').forEach(function (toastEl) {
        const toast = new bootstrap.Toast(toastEl, { delay: 4500 });
        toast.show();
    });

    // Reusable Bootstrap modal confirm handler for destructive forms
    const confirmModalEl = document.getElementById('confirmActionModal');
    const confirmTitleEl = document.getElementById('confirmActionModalTitle');
    const confirmMessageEl = document.getElementById('confirmActionModalMessage');
    const confirmSubmitBtn = document.getElementById('confirmActionModalSubmit');
    const confirmModal = confirmModalEl ? new bootstrap.Modal(confirmModalEl) : null;
    let pendingConfirmForm = null;

    confirmSubmitBtn?.addEventListener('click', function () {
        if (!pendingConfirmForm) return;
        const formToSubmit = pendingConfirmForm;
        pendingConfirmForm = null;
        formToSubmit.dataset.confirmed = '1';
        confirmModal?.hide();
        formToSubmit.submit();
    });

    confirmModalEl?.addEventListener('hidden.bs.modal', function () {
        pendingConfirmForm = null;
    });

    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (form.dataset.confirmed === '1') {
                return;
            }

            e.preventDefault();
            const msg = form.getAttribute('data-confirm') || 'Are you sure you want to proceed?';
            const isDelete = Boolean(form.querySelector('input[name="_method"][value="DELETE"]'));
            const title = form.getAttribute('data-confirm-title') || (isDelete ? 'Confirm Delete' : 'Confirm Action');
            const btnLabel = form.getAttribute('data-confirm-btn') || (isDelete ? 'Delete' : 'Confirm');
            const btnClass = form.getAttribute('data-confirm-btn-class') || 'btn-danger';

            if (!confirmModal || !confirmMessageEl || !confirmTitleEl || !confirmSubmitBtn) {
                return;
            }

            confirmTitleEl.textContent = title;
            confirmMessageEl.textContent = msg;
            confirmSubmitBtn.textContent = btnLabel;
            confirmSubmitBtn.className = 'btn btn-sm ' + btnClass;
            pendingConfirmForm = form;
            confirmModal.show();
        });
    });

    // Reusable password visibility toggle for any [data-password-toggle] button
    document.querySelectorAll('[data-password-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetSelector = btn.getAttribute('data-password-toggle');
            const input = targetSelector ? document.querySelector(targetSelector) : null;
            if (!input) return;

            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';

            const icon = btn.querySelector('i');
            if (icon) {
                icon.className = isHidden ? 'bi bi-eye-slash' : 'bi bi-eye';
            }
            btn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
            btn.setAttribute('title', isHidden ? 'Hide password' : 'Show password');
        });
    });

    // Global Token Preview Popup Modal ([data-token-url])
    const tokenModalEl = document.getElementById('tokenDetailsModal');
    const tokenTitleEl = document.getElementById('tokenDetailsModalTitle');
    const tokenBodyEl = document.getElementById('tokenDetailsModalBody');
    const tokenOrderBtn = document.getElementById('tokenDetailsOpenOrderBtn');
    const tokenModal = tokenModalEl ? new bootstrap.Modal(tokenModalEl) : null;

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, function (ch) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
        });
    }

    document.addEventListener('click', async function (event) {
        const trigger = event.target.closest('[data-token-url]');
        if (!trigger || !tokenModal || !tokenTitleEl || !tokenBodyEl) {
            return;
        }

        event.preventDefault();
        const url = trigger.getAttribute('data-token-url');
        if (!url) return;

        tokenTitleEl.textContent = trigger.getAttribute('data-token-number') || 'Token Preview';
        tokenOrderBtn?.classList.add('d-none');
        tokenBodyEl.innerHTML = `
            <div class="text-center py-4 text-secondary small">
                <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                Loading token preview...
            </div>
        `;
        tokenModal.show();

        try {
            const res = await fetch(url, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (!res.ok) {
                throw new Error('Failed to fetch token details');
            }
            const data = await res.json();
            const order = data.order || {};
            const rawCurrency = String(data.currency || '₹');
            const currency = escapeHtml(rawCurrency === '₹' ? 'INR ' : rawCurrency);
            const paperWidth = Number(data.paper_width || 80) <= 58 ? 58 : 80;
            const shopName = String(data.shop_name || 'SpotPOS Cafe & Bistro').toUpperCase();
            const paymentLabel = String(
                order.payment_status === 'success' ? 'PAID' : (order.payment_status || order.payment_status_label || '—')
            ).toUpperCase();
            const totalItems = order.total_products ?? (order.items || []).reduce(function (sum, item) {
                return sum + Number(item.qty || 0);
            }, 0);

            tokenTitleEl.textContent = data.token_number || 'Token Preview';

            if (order.url && tokenOrderBtn) {
                tokenOrderBtn.href = order.url;
                tokenOrderBtn.classList.remove('d-none');
            }

            const eventMetaHtml = data.event
                ? `
                    <tr>
                        <td class="meta-label">Event</td>
                        <td class="meta-sep">:</td>
                        <td class="meta-val">${escapeHtml(data.event.name || '—')}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">City</td>
                        <td class="meta-sep">:</td>
                        <td class="meta-val">${escapeHtml(data.event.place || '—')}</td>
                    </tr>
                `
                : '';

            const itemsRows = (order.items || []).length
                ? order.items.map(function (item) {
                    return `
                        <tr>
                            <td class="item-name">${escapeHtml(item.name)}</td>
                            <td class="qty-col">x${escapeHtml(item.qty)}</td>
                            <td class="price-col">${escapeHtml(item.line_subtotal ?? item.line_total ?? '0.00')}</td>
                        </tr>
                    `;
                }).join('')
                : '<tr><td colspan="3" class="center">No items found.</td></tr>';

            const notesHtml = order.notes
                ? `
                    <div class="divider"></div>
                    <table class="meta-table">
                        <tr>
                            <td class="meta-label">Note</td>
                            <td class="meta-sep">:</td>
                            <td class="meta-val">${escapeHtml(order.notes)}</td>
                        </tr>
                    </table>
                `
                : '';

            const logoHtml = data.logo_url
                ? `<div class="center shop-logo-wrap"><img src="${escapeHtml(data.logo_url)}" alt="${escapeHtml(shopName)} Logo" class="shop-logo"></div>`
                : '';

            const brandingHtml = data.branding_image_url
                ? `<div class="center footer-branding-wrap"><img src="${escapeHtml(data.branding_image_url)}" alt="Branding" class="footer-branding-img"></div>`
                : '';

            tokenBodyEl.innerHTML = `
                <div class="thermal-ticket-preview ${paperWidth === 58 ? 'is-58mm' : 'is-80mm'}">
                    ${logoHtml}

                    <div class="divider"></div>
                    <div class="center token-label">ORDER TOKEN</div>
                    <div class="token-box">${escapeHtml(data.token_number || '—')}</div>
                    <div class="token-datetime-wrap">
                        <span class="token-datetime">${escapeHtml(data.issued_at || '—')}</span>
                    </div>
                    <div class="divider"></div>

                    <table class="meta-table">
                        ${eventMetaHtml}
                        <tr>
                            <td class="meta-label">Order No</td>
                            <td class="meta-sep">:</td>
                            <td class="meta-val">${escapeHtml(order.order_number || '—')}</td>
                        </tr>
                        <tr>
                            <td class="meta-label">Customer</td>
                            <td class="meta-sep">:</td>
                            <td class="meta-val">${escapeHtml(order.customer_name || '—')}</td>
                        </tr>
                        <tr>
                            <td class="meta-label">Payment</td>
                            <td class="meta-sep">:</td>
                            <td class="meta-val">${escapeHtml(paymentLabel)}</td>
                        </tr>
                    </table>

                    <div style="margin-top: 6px;">
                        <table class="items-table">
                            <thead>
                                <tr>
                                    <th>ITEM</th>
                                    <th class="qty-col">QTY</th>
                                    <th class="price-col">PRICE</th>
                                </tr>
                            </thead>
                            <tbody>${itemsRows}</tbody>
                        </table>
                    </div>

                    <div class="divider"></div>

                    <table class="summary-table">
                        <tr>
                            <td>Total Items:</td>
                            <td class="right">${escapeHtml(totalItems)}</td>
                        </tr>
                        <tr>
                            <td>Subtotal:</td>
                            <td class="right">${escapeHtml(order.subtotal || '0.00')}</td>
                        </tr>
                        <tr>
                            <td>GST: 40%</td>
                            <td class="right">${escapeHtml(order.gst_amount || '0.00')}</td>
                        </tr>
                        <tr>
                            <td class="bold">Total Paid:</td>
                            <td class="right bold">${currency}${escapeHtml(order.total_amount || '0.00')}</td>
                        </tr>
                    </table>

                    ${notesHtml}

                    <div class="divider"></div>
                    <div class="footer-msg">Please collect your order at the counter as per your token number.</div>
                    <div class="footer-thanks">Thank you for your order!</div>
                    ${brandingHtml}
                    <div class="footer-quote">
                        <div>A Visionary Mind.</div>
                        <div>An Innovative Approach.</div>
                        <div>A Lasting Impact.</div>
                    </div>
                </div>
            `;
        } catch (err) {
            tokenBodyEl.innerHTML = `
                <div class="alert alert-danger small mb-0">
                    Unable to load token preview. Please try again.
                </div>
            `;
        }
    });

    // Reusable Searchable Select Dropdown ([data-searchable-select] & .form-select)
    const searchableSelectInstances = [];

    function closeAllSearchableSelects(exceptWrapper) {
        searchableSelectInstances.forEach(function (instance) {
            if (instance.wrapper !== exceptWrapper) {
                instance.close(false);
            }
        });
    }

    function initSearchableSelect(select) {
        if (!select || select.dataset.searchableInitialized === '1') {
            return;
        }
        select.dataset.searchableInitialized = '1';

        const wrapper = document.createElement('div');
        wrapper.className = 'searchable-select';
        if (select.classList.contains('form-select-sm')) {
            wrapper.classList.add('is-sm');
        }
        if (select.style.minWidth) {
            wrapper.style.minWidth = select.style.minWidth;
        }
        if (select.style.width) {
            wrapper.style.width = select.style.width;
        }

        select.parentNode.insertBefore(wrapper, select);
        wrapper.appendChild(select);
        select.classList.add('searchable-select-native');
        select.tabIndex = -1;
        select.setAttribute('aria-hidden', 'true');

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'searchable-select-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');

        const labelSpan = document.createElement('span');
        labelSpan.className = 'searchable-select-label';
        const chevron = document.createElement('i');
        chevron.className = 'bi bi-chevron-down searchable-select-chevron';
        trigger.appendChild(labelSpan);
        trigger.appendChild(chevron);

        const menu = document.createElement('div');
        menu.className = 'searchable-select-menu';

        const searchWrap = document.createElement('div');
        searchWrap.className = 'searchable-select-search';
        searchWrap.innerHTML = '<i class="bi bi-search searchable-select-search-icon"></i>';

        const searchInput = document.createElement('input');
        searchInput.type = 'text';
        searchInput.className = 'form-control form-control-sm searchable-select-input';
        searchInput.placeholder = select.getAttribute('data-search-placeholder') || 'Search...';
        searchInput.autocomplete = 'off';
        searchInput.setAttribute('aria-label', searchInput.placeholder);

        const clearBtn = document.createElement('button');
        clearBtn.type = 'button';
        clearBtn.className = 'searchable-select-clear';
        clearBtn.setAttribute('aria-label', 'Clear search');
        clearBtn.innerHTML = '<i class="bi bi-x-lg"></i>';

        searchWrap.appendChild(searchInput);
        searchWrap.appendChild(clearBtn);

        const optionsList = document.createElement('ul');
        optionsList.className = 'searchable-select-options';
        optionsList.setAttribute('role', 'listbox');

        const emptyState = document.createElement('div');
        emptyState.className = 'searchable-select-empty d-none';
        emptyState.textContent = select.getAttribute('data-empty-text') || 'No matching options found.';

        menu.appendChild(searchWrap);
        menu.appendChild(optionsList);
        menu.appendChild(emptyState);

        wrapper.appendChild(trigger);
        wrapper.appendChild(menu);

        let activeIndex = -1;
        let visibleItems = [];

        function getSelectedText() {
            const selectedOption = select.options[select.selectedIndex];
            return selectedOption ? selectedOption.textContent.trim() : '';
        }

        function updateTriggerLabel() {
            labelSpan.textContent = getSelectedText();
        }

        function setActiveIndex(nextIndex) {
            visibleItems.forEach(function (item) {
                item.classList.remove('is-active');
            });
            if (!visibleItems.length) {
                activeIndex = -1;
                return;
            }
            activeIndex = Math.max(0, Math.min(nextIndex, visibleItems.length - 1));
            const activeItem = visibleItems[activeIndex];
            activeItem.classList.add('is-active');
            activeItem.scrollIntoView({ block: 'nearest' });
        }

        function renderOptions(query) {
            const needle = String(query || '').trim().toLowerCase();
            optionsList.innerHTML = '';
            visibleItems = [];
            activeIndex = -1;

            Array.from(select.options).forEach(function (opt) {
                const label = opt.textContent.trim();
                const searchSource = ((opt.getAttribute('data-search-text') || '') + ' ' + label).toLowerCase();
                if (needle && !searchSource.includes(needle)) {
                    return;
                }

                const li = document.createElement('li');
                li.className = 'searchable-select-option';
                li.setAttribute('role', 'option');
                li.dataset.value = opt.value;

                const isSelected = opt.value === select.value;
                if (isSelected) {
                    li.classList.add('is-selected');
                    li.setAttribute('aria-selected', 'true');
                }

                const textSpan = document.createElement('span');
                textSpan.className = 'text-truncate';
                textSpan.textContent = label;
                li.appendChild(textSpan);

                if (isSelected) {
                    const checkIcon = document.createElement('i');
                    checkIcon.className = 'bi bi-check2 flex-shrink-0';
                    li.appendChild(checkIcon);
                }

                li.addEventListener('click', function () {
                    chooseValue(opt.value);
                });

                optionsList.appendChild(li);
                visibleItems.push(li);
            });

            emptyState.classList.toggle('d-none', visibleItems.length > 0);
            clearBtn.classList.toggle('visible', needle.length > 0);

            if (visibleItems.length > 0) {
                const selectedIdx = visibleItems.findIndex(function (item) {
                    return item.classList.contains('is-selected');
                });
                setActiveIndex(selectedIdx >= 0 ? selectedIdx : 0);
            }
        }

        function syncSelectAttributes() {
            wrapper.classList.toggle('d-none', select.classList.contains('d-none'));
            wrapper.classList.toggle('is-invalid', select.classList.contains('is-invalid'));
            trigger.disabled = select.disabled;
        }

        function open() {
            if (select.disabled) {
                return;
            }
            updateTriggerLabel();
            closeAllSearchableSelects(wrapper);
            wrapper.classList.add('is-open');
            trigger.setAttribute('aria-expanded', 'true');
            menu.classList.remove('align-end', 'open-up');
            searchInput.value = '';
            renderOptions('');

            const rect = menu.getBoundingClientRect();
            if (rect.right > window.innerWidth - 12) {
                menu.classList.add('align-end');
            }
            if (rect.bottom > window.innerHeight - 12 && rect.top > window.innerHeight - rect.bottom) {
                menu.classList.add('open-up');
            }

            requestAnimationFrame(function () {
                searchInput.focus();
            });
        }

        function close(restoreFocus) {
            if (!wrapper.classList.contains('is-open')) {
                return;
            }
            wrapper.classList.remove('is-open');
            trigger.setAttribute('aria-expanded', 'false');
            if (restoreFocus) {
                trigger.focus();
            }
        }

        function chooseValue(value) {
            const changed = select.value !== value;
            if (changed) {
                select.value = value;
                updateTriggerLabel();
            }
            close(false);
            if (changed) {
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        trigger.addEventListener('click', function () {
            if (wrapper.classList.contains('is-open')) {
                close(false);
            } else {
                open();
            }
        });

        trigger.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                open();
            }
        });

        searchInput.addEventListener('input', function () {
            renderOptions(searchInput.value);
        });

        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                setActiveIndex(activeIndex + 1);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                setActiveIndex(activeIndex - 1);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (visibleItems.length > 0) {
                    const target = visibleItems[activeIndex >= 0 ? activeIndex : 0];
                    if (target) {
                        chooseValue(target.dataset.value);
                    }
                }
            } else if (e.key === 'Escape') {
                e.preventDefault();
                close(true);
            } else if (e.key === 'Tab') {
                close(false);
            }
        });

        clearBtn.addEventListener('click', function () {
            searchInput.value = '';
            renderOptions('');
            searchInput.focus();
        });

        const nativeValueDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
        if (nativeValueDesc && nativeValueDesc.configurable) {
            Object.defineProperty(select, 'value', {
                configurable: true,
                get: function () {
                    return nativeValueDesc.get.call(this);
                },
                set: function (val) {
                    nativeValueDesc.set.call(this, val);
                    updateTriggerLabel();
                }
            });
        }

        select.addEventListener('change', updateTriggerLabel);

        if (select.form) {
            select.form.addEventListener('reset', function () {
                requestAnimationFrame(updateTriggerLabel);
            });
        }

        if (select.id) {
            document.querySelectorAll('label[for="' + CSS.escape(select.id) + '"]').forEach(function (lbl) {
                lbl.addEventListener('click', function (e) {
                    e.preventDefault();
                    trigger.focus();
                    open();
                });
            });
        }

        if (typeof MutationObserver !== 'undefined') {
            new MutationObserver(syncSelectAttributes).observe(select, {
                attributes: true,
                attributeFilter: ['class', 'disabled']
            });
        }

        syncSelectAttributes();
        updateTriggerLabel();
        searchableSelectInstances.push({ wrapper: wrapper, close: close });
    }

    document.querySelectorAll('select[data-searchable-select], select.form-select:not([data-no-search])').forEach(function (select) {
        if (!select.hasAttribute('data-searchable-select') && select.options.length <= 5) {
            return;
        }
        initSearchableSelect(select);
    });

    document.addEventListener('click', function (e) {
        if (!e.target.closest('.searchable-select')) {
            closeAllSearchableSelects(null);
        }
    });

    // Global Stall PC Auto-Print Engine (Pull Queue + Hidden Thermal Iframe)
    window.SpotPosAutoPrinter = (function () {
        const tabId = Date.now() + '-' + Math.random().toString(36).slice(2, 8);
        let config = null;
        let pollTimer = null;
        let isPolling = false;
        let isProcessing = false;
        const jobQueue = [];
        const queuedJobIds = new Set();

        const topbarPill = document.getElementById('autoPrintTopbarPill');
        const topbarDot = document.getElementById('autoPrintTopbarDot');
        const topbarText = document.getElementById('autoPrintTopbarText');

        function csrfToken() {
            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        }

        function enabledStorageKey(eventId) {
            return 'spotpos_autoprint_enabled_' + eventId;
        }

        function leaderStorageKey(eventId) {
            return 'spotpos_autoprint_leader_' + eventId;
        }

        function isEnabled(eventId) {
            const id = eventId || config?.event_id;
            if (!id) return false;
            try {
                return localStorage.getItem(enabledStorageKey(id)) !== '0';
            } catch (e) {
                return true;
            }
        }

        function setEnabled(enabled, eventId) {
            const id = eventId || config?.event_id;
            if (!id) return;
            try {
                localStorage.setItem(enabledStorageKey(id), enabled ? '1' : '0');
            } catch (e) {
                // Ignore storage quota error
            }
            updateStatusUi(enabled ? 'listening' : 'paused', enabled ? 'Auto-Print Ready' : 'Auto-Print Paused');
            if (enabled) {
                pollNow();
            }
        }

        function claimLeadership(eventId) {
            const key = leaderStorageKey(eventId);
            const now = Date.now();
            try {
                const raw = localStorage.getItem(key);
                if (raw) {
                    const current = JSON.parse(raw);
                    if (current && current.tabId !== tabId && current.expiresAt > now) {
                        return false;
                    }
                }
                localStorage.setItem(key, JSON.stringify({ tabId: tabId, expiresAt: now + 7000 }));
                return true;
            } catch (e) {
                return true;
            }
        }

        function releaseLeadership() {
            if (!config?.event_id) return;
            const key = leaderStorageKey(config.event_id);
            try {
                const raw = localStorage.getItem(key);
                if (raw) {
                    const current = JSON.parse(raw);
                    if (current && current.tabId === tabId) {
                        localStorage.removeItem(key);
                    }
                }
            } catch (e) {
                // Ignore
            }
        }

        function updateStatusUi(state, label) {
            if (topbarPill && config && config.auto_print) {
                topbarPill.classList.remove('d-none');
                topbarPill.classList.add('d-inline-flex');
                if (topbarDot) {
                    topbarDot.className = 'rounded-circle d-inline-block ' + (
                        state === 'printing' ? 'bg-primary' :
                        state === 'error' ? 'bg-danger' :
                        state === 'paused' ? 'bg-secondary' :
                        state === 'standby' ? 'bg-info' : 'bg-success'
                    );
                }
                if (topbarText) {
                    topbarText.textContent = label + (config.event_code ? ' (' + config.event_code + ')' : '');
                }
            } else if (topbarPill) {
                topbarPill.classList.add('d-none');
                topbarPill.classList.remove('d-inline-flex');
            }

            window.dispatchEvent(new CustomEvent('spotpos:autoprint-state', {
                detail: { state: state, label: label, config: config }
            }));
        }

        function showToast(message, variant) {
            const container = document.querySelector('.toast-container');
            if (!container || typeof bootstrap === 'undefined') return;
            const bg = variant === 'danger' ? 'text-bg-danger' : (variant === 'warning' ? 'text-bg-warning' : 'text-bg-success');
            const icon = variant === 'danger' ? 'bi-exclamation-triangle-fill' : 'bi-printer-fill';
            const toastEl = document.createElement('div');
            toastEl.className = 'toast align-items-center ' + bg + ' border-0 shadow';
            toastEl.setAttribute('role', 'alert');
            toastEl.innerHTML = `
                <div class="d-flex">
                    <div class="toast-body small fw-medium">
                        <i class="bi ${icon} me-1"></i> ${escapeHtml(message)}
                    </div>
                    <button type="button" class="btn-close ${variant === 'warning' ? '' : 'btn-close-white'} me-2 m-auto" data-bs-dismiss="toast"></button>
                </div>
            `;
            container.appendChild(toastEl);
            const toast = new bootstrap.Toast(toastEl, { delay: 4500 });
            toastEl.addEventListener('hidden.bs.toast', function () {
                toastEl.remove();
            });
            toast.show();
        }

        function playAlertBeep() {
            try {
                const AudioCtx = window.AudioContext || window.webkitAudioContext;
                if (!AudioCtx) return;
                const ctx = new AudioCtx();
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(880, ctx.currentTime);
                gain.gain.setValueAtTime(0.06, ctx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.18);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start();
                osc.stop(ctx.currentTime + 0.18);
            } catch (e) {
                // Ignore audio restrictions before first user interaction
            }
        }

        function getOrCreatePrintFrame() {
            let frame = document.getElementById('spotposSilentPrintFrame');
            if (!frame) {
                frame = document.createElement('iframe');
                frame.id = 'spotposSilentPrintFrame';
                frame.title = 'SpotPOS Thermal Token Print Frame';
                frame.style.position = 'fixed';
                frame.style.right = '0';
                frame.style.bottom = '0';
                frame.style.width = '1px';
                frame.style.height = '1px';
                frame.style.border = '0';
                frame.style.opacity = '0';
                frame.style.pointerEvents = 'none';
                document.body.appendChild(frame);
            }
            return frame;
        }

        function printReceiptViaIframe(receiptUrl) {
            return new Promise(function (resolve, reject) {
                if (!receiptUrl) {
                    reject(new Error('Missing receipt URL.'));
                    return;
                }

                const frame = getOrCreatePrintFrame();
                let settled = false;
                let loadTimeout = null;
                let afterPrintTimeout = null;

                function cleanup() {
                    if (loadTimeout) clearTimeout(loadTimeout);
                    if (afterPrintTimeout) clearTimeout(afterPrintTimeout);
                    frame.onload = null;
                    frame.onerror = null;
                }

                function finishOk() {
                    if (settled) return;
                    settled = true;
                    cleanup();
                    resolve();
                }

                function finishErr(err) {
                    if (settled) return;
                    settled = true;
                    cleanup();
                    reject(err);
                }

                loadTimeout = setTimeout(function () {
                    finishErr(new Error('Timed out loading token ticket for printing.'));
                }, 12000);

                frame.onerror = function () {
                    finishErr(new Error('Failed to load token ticket iframe.'));
                };

                frame.onload = function () {
                    clearTimeout(loadTimeout);
                    const win = frame.contentWindow;
                    if (!win) {
                        finishErr(new Error('Print frame window unavailable.'));
                        return;
                    }

                    setTimeout(function () {
                        try {
                            const onAfterPrint = function () {
                                win.removeEventListener('afterprint', onAfterPrint);
                                setTimeout(finishOk, 150);
                            };
                            win.addEventListener('afterprint', onAfterPrint);

                            // Fallback resolution in case browser suppresses afterprint inside hidden iframe
                            afterPrintTimeout = setTimeout(function () {
                                win.removeEventListener('afterprint', onAfterPrint);
                                finishOk();
                            }, 15000);

                            win.focus();
                            win.print();
                        } catch (err) {
                            finishErr(err instanceof Error ? err : new Error('Browser print trigger failed.'));
                        }
                    }, 150);
                };

                const sep = receiptUrl.includes('?') ? '&' : '?';
                frame.src = receiptUrl + sep + '_print_ts=' + Date.now();
            });
        }

        async function ackJob(ackUrl, status, errorMessage) {
            if (!ackUrl) return;
            try {
                await fetch(ackUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        status: status,
                        error_message: errorMessage || null,
                    }),
                });
            } catch (e) {
                // Non-fatal; backend stale-claim window recovers un-acked jobs
            }
        }

        async function processQueue() {
            if (isProcessing || jobQueue.length === 0) {
                return;
            }

            isProcessing = true;
            try {
                while (jobQueue.length > 0) {
                    const job = jobQueue.shift();
                    const label = job.token_number || job.order_number || ('Job #' + job.id);
                    updateStatusUi('printing', 'Printing ' + label + '...');
                    playAlertBeep();

                    try {
                        await printReceiptViaIframe(job.receipt_url);
                        await ackJob(job.ack_url, 'success', null);
                        showToast('Token ' + label + ' sent to printer.', 'success');
                    } catch (err) {
                        const msg = err?.message || 'Browser print failed.';
                        await ackJob(job.ack_url, 'failed', msg);
                        showToast('Print failed for ' + label + ': ' + msg, 'danger');
                    } finally {
                        queuedJobIds.delete(job.id);
                        window.dispatchEvent(new CustomEvent('spotpos:print-job-updated', { detail: job }));
                    }
                }
            } finally {
                isProcessing = false;
                if (config && isEnabled(config.event_id)) {
                    updateStatusUi('listening', 'Auto-Print Ready');
                }
            }
        }

        async function pollNow() {
            if (!config || !config.queue_url || !config.auto_print) {
                return;
            }
            if (!isEnabled(config.event_id)) {
                updateStatusUi('paused', 'Auto-Print Paused');
                return;
            }
            if (!claimLeadership(config.event_id)) {
                updateStatusUi('standby', 'Active in Another Tab');
                return;
            }
            if (isPolling) {
                return;
            }

            isPolling = true;
            try {
                if (!isProcessing) {
                    updateStatusUi('listening', 'Auto-Print Ready');
                }
                const res = await fetch(config.queue_url, {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                if (!res.ok) return;
                const data = await res.json();
                if (data.paused_for_agent) {
                    updateStatusUi('standby', 'USB Agent Active');
                    return;
                }
                const jobs = Array.isArray(data.jobs) ? data.jobs : [];
                jobs.forEach(function (job) {
                    if (!queuedJobIds.has(job.id)) {
                        queuedJobIds.add(job.id);
                        jobQueue.push(job);
                    }
                });
                if (jobQueue.length > 0) {
                    processQueue();
                }
            } catch (e) {
                updateStatusUi('error', 'Print Queue Offline');
            } finally {
                isPolling = false;
            }
        }

        function configure(nextConfig) {
            if (pollTimer) {
                clearInterval(pollTimer);
                pollTimer = null;
            }
            releaseLeadership();

            config = nextConfig && nextConfig.event_id ? nextConfig : null;
            if (!config || !config.auto_print || !config.queue_url) {
                updateStatusUi('disabled', 'Auto-Print Off');
                return;
            }

            pollNow();
            pollTimer = setInterval(pollNow, 2500);
        }

        async function printUrlNow(receiptUrl, label) {
            updateStatusUi('printing', 'Printing ' + (label || 'Token') + '...');
            try {
                await printReceiptViaIframe(receiptUrl);
                showToast('Token ' + (label || '') + ' sent to printer.', 'success');
            } catch (err) {
                showToast('Unable to print ' + (label || 'token') + ': ' + (err?.message || 'Error'), 'danger');
            } finally {
                if (config && isEnabled(config.event_id)) {
                    updateStatusUi('listening', 'Auto-Print Ready');
                } else {
                    updateStatusUi('disabled', 'Auto-Print Off');
                }
            }
        }

        window.addEventListener('beforeunload', releaseLeadership);
        window.addEventListener('storage', function (e) {
            if (config?.event_id && e.key === enabledStorageKey(config.event_id)) {
                pollNow();
            }
        });

        if (topbarPill) {
            topbarPill.style.cursor = 'pointer';
            topbarPill.addEventListener('click', function () {
                if (!config || !config.auto_print || !config.event_id) return;
                const nextEnabled = !isEnabled(config.event_id);
                setEnabled(nextEnabled, config.event_id);
                const toggleEl = document.getElementById('counterAutoPrintToggle');
                if (toggleEl) {
                    toggleEl.checked = nextEnabled;
                }
            });
        }

        const bootstrapEl = document.getElementById('spotposAutoPrintBootstrap');
        if (bootstrapEl) {
            try {
                const bootConfig = JSON.parse(bootstrapEl.getAttribute('data-config') || 'null');
                if (bootConfig) {
                    configure(bootConfig);
                }
            } catch (e) {
                // Ignore invalid bootstrap JSON
            }
        }

        return {
            configure: configure,
            setEnabled: setEnabled,
            isEnabled: isEnabled,
            printUrlNow: printUrlNow,
            pollNow: pollNow,
            showToast: showToast,
            getState: function () { return { config: config, isProcessing: isProcessing }; },
        };
    })();
});
