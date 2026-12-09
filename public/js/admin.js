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

    // Global Token Details Popup Modal ([data-token-url])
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

        tokenTitleEl.textContent = trigger.getAttribute('data-token-number') || 'Token Details';
        tokenOrderBtn?.classList.add('d-none');
        tokenBodyEl.innerHTML = `
            <div class="text-center py-4 text-secondary small">
                <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                Loading token details...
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
            const currency = escapeHtml(data.currency || '₹');

            tokenTitleEl.textContent = data.token_number || 'Token Details';

            if (order.url && tokenOrderBtn) {
                tokenOrderBtn.href = order.url;
                tokenOrderBtn.classList.remove('d-none');
            }

            const itemsRows = (order.items || []).length
                ? order.items.map(function (item) {
                    return `
                        <tr>
                            <td class="fw-medium">${escapeHtml(item.name)}</td>
                            <td class="text-center">${escapeHtml(item.qty)}</td>
                            <td class="text-end fw-semibold">${currency}${escapeHtml(item.line_total)}</td>
                        </tr>
                    `;
                }).join('')
                : '<tr><td colspan="3" class="text-center text-secondary py-3 small">No items found.</td></tr>';

            tokenBodyEl.innerHTML = `
                <div class="row g-4 align-items-stretch">
                    <div class="col-lg-5 d-flex flex-column gap-3">
                        <div class="p-3 rounded-3 border bg-light bg-opacity-50">
                            <div class="text-secondary text-uppercase fw-bold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">Order &amp; Payment</div>
                            <div class="fw-semibold text-dark">${escapeHtml(order.order_number || '—')}</div>
                            <div class="mt-2">
                                <span class="badge-soft ${escapeHtml(order.payment_badge_class || 'badge-soft-secondary')}">${escapeHtml(order.payment_status_label || '—')}</span>
                            </div>
                        </div>

                        <div class="p-3 rounded-3 border bg-light bg-opacity-50">
                            <div class="text-secondary text-uppercase fw-bold mb-1" style="font-size: 0.68rem; letter-spacing: 0.05em;">Customer &amp; Event</div>
                            <div class="fw-semibold text-dark">${escapeHtml(order.customer_name || '—')}</div>
                            <div class="small text-secondary">${escapeHtml(order.customer_mobile || '')}</div>
                            <div class="small text-secondary mt-2">
                                ${data.event ? `${escapeHtml(data.event.name)} (${escapeHtml(data.event.code)})` : 'General'}
                                ${data.issued_at ? ` • ${escapeHtml(data.issued_at)}` : ''}
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-7">
                        <div class="border rounded-3 overflow-hidden h-100 d-flex flex-column bg-white">
                            <div class="px-3 py-2 bg-light border-bottom d-flex justify-content-between align-items-center">
                                <span class="small fw-bold text-dark">Order Items</span>
                                <span class="small fw-bold text-primary">Total: ${currency}${escapeHtml(order.total_amount || '0.00')}</span>
                            </div>
                            <div class="table-responsive flex-fill" style="max-height: 360px; overflow-y: auto;">
                                <table class="table mb-0">
                                    <thead class="sticky-top" style="z-index: 1;">
                                        <tr>
                                            <th>Item</th>
                                            <th class="text-center">Qty</th>
                                            <th class="text-end">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>${itemsRows}</tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            `;
        } catch (err) {
            tokenBodyEl.innerHTML = `
                <div class="alert alert-danger small mb-0">
                    Unable to load token details. Please try again.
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
});
