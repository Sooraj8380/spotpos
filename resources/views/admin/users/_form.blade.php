@php
    $isEdit = $user->exists;
    $isEditingSuperAdmin = $isEdit && $user->role === \App\Models\User::ROLE_ADMIN;
    $isSelf = $isEdit && (int) $user->id === (int) auth()->id();
    $selectedRole = old('role', $user->role ?: \App\Models\User::ROLE_STAFF);
    $isActiveChecked = (bool) old('is_active', $user->is_active ?? true);
    $cancelUrl = $cancelUrl ?? route('admin.users.index');

    $roleMeta = [
        \App\Models\User::ROLE_ADMIN => [
            'title' => 'Super Admin',
            'desc' => 'Full control over users, products, events, settings, and refunds.',
            'icon' => 'bi-shield-fill-check',
            'iconClass' => 'bg-purple-subtle text-purple',
            'badgeStyle' => 'background:#f3e8ff; color:#7e22ce;',
        ],
        \App\Models\User::ROLE_MANAGER => [
            'title' => 'Operations Manager',
            'desc' => 'Global access across all events, orders, tokens, payments, and analytics.',
            'icon' => 'bi-briefcase-fill',
            'iconClass' => '',
            'badgeStyle' => 'background:#e0f2fe; color:#0369a1;',
        ],
        \App\Models\User::ROLE_STAFF => [
            'title' => 'Stall Handler',
            'desc' => 'Scoped only to assigned city/event stalls, orders, and spot counter.',
            'icon' => 'bi-shop-window',
            'iconClass' => '',
            'badgeStyle' => 'background:#e0e7ff; color:#4338ca;',
        ],
    ];
@endphp

<div class="row g-3">
    {{-- Left Column: Account Details & Security --}}
    <div class="{{ $isEditingSuperAdmin ? 'col-12' : 'col-lg-8' }}">
        <div class="saas-card">
            <div class="saas-card-header flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <a href="{{ $cancelUrl }}" class="btn btn-sm btn-light border btn-icon" title="Back" aria-label="Back">
                        <i class="bi bi-arrow-left"></i>
                    </a>
                    <span class="rounded-3 bg-primary bg-opacity-10 text-primary d-inline-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                        <i class="bi {{ $isEdit ? 'bi-person-gear' : 'bi-person-plus-fill' }} fs-6"></i>
                    </span>
                    <div>
                        <h3 class="h6 fw-bold mb-0">Account Details</h3>
                        <div class="text-secondary" style="font-size: 0.76rem;">
                            {{ $isEdit ? 'Update personal info, contact details, or reset login password' : 'Set up profile details and strong login credentials' }}
                        </div>
                    </div>
                </div>
                @if ($isEditingSuperAdmin)
                    <span class="badge-soft badge-soft-purple"><i class="bi bi-shield-fill-check"></i> Super Admin</span>
                @elseif ($isEdit)
                    @if ($user->isLockedOut())
                        <span class="badge-soft badge-soft-danger"><i class="bi bi-lock-fill"></i> Locked</span>
                    @elseif ($user->is_active)
                        <span class="badge-soft badge-soft-success"><i class="bi bi-check-circle-fill"></i> Active</span>
                    @else
                        <span class="badge-soft badge-soft-secondary"><i class="bi bi-pause-circle-fill"></i> Inactive</span>
                    @endif
                @endif
            </div>

            <div class="saas-card-body">
                <!-- Profile & Contact Section -->
                <div class="form-section-label mb-3">
                    <i class="bi bi-person-vcard text-primary"></i>
                    <span>Profile &amp; Contact Information</span>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label for="user_name" class="form-label small fw-medium mb-0">
                                Full Name <span class="text-danger">*</span>
                            </label>
                            <span id="userNameCharCount" class="small text-secondary" style="font-size: 0.74rem;">0 / 50</span>
                        </div>
                        <div class="input-group input-group-clean">
                            <span class="input-group-text"><i class="bi bi-person"></i></span>
                            <input
                                type="text"
                                id="user_name"
                                name="name"
                                minlength="2"
                                maxlength="50"
                                value="{{ old('name', $user->name) }}"
                                class="form-control @error('name') is-invalid @enderror"
                                placeholder="e.g. Aarav Sharma"
                                autocomplete="name"
                                required
                            >
                        </div>
                        <div id="userNameFeedback" class="invalid-feedback @error('name') d-block @enderror">@error('name'){{ $message }}@enderror</div>
                    </div>

                    <div class="col-md-6">
                        <label for="user_email" class="form-label small fw-medium mb-1">
                            Email Address <span class="text-danger">*</span>
                        </label>
                        <div class="input-group input-group-clean">
                            <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                            <input
                                type="email"
                                id="user_email"
                                name="email"
                                maxlength="50"
                                value="{{ old('email', $user->email) }}"
                                class="form-control @error('email') is-invalid @enderror"
                                placeholder="handler@spotpos.com"
                                autocomplete="email"
                                required
                            >
                        </div>
                        <div id="userEmailFeedback" class="invalid-feedback @error('email') d-block @enderror">@error('email'){{ $message }}@enderror</div>
                    </div>

                    <div class="col-md-6">
                        <label for="user_phone" class="form-label small fw-medium mb-1">
                            Phone Number <span class="text-secondary fw-normal">(Optional)</span>
                        </label>
                        <div class="input-group input-group-clean">
                            <span class="input-group-text"><i class="bi bi-telephone"></i></span>
                            <input
                                type="tel"
                                id="user_phone"
                                name="phone"
                                maxlength="25"
                                value="{{ old('phone', $user->phone) }}"
                                class="form-control @error('phone') is-invalid @enderror"
                                placeholder="+91 98765 43210"
                                autocomplete="tel"
                            >
                        </div>
                        <div id="userPhoneFeedback" class="invalid-feedback @error('phone') d-block @enderror">@error('phone'){{ $message }}@enderror</div>
                        <div class="form-text" style="font-size: 0.74rem;">Digits, spaces, hyphens, parentheses, optional leading +.</div>
                    </div>
                </div>

                <hr class="my-4" style="border-color: #e2e8f0; opacity: 1;">

                <!-- Password & Security Section -->
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div class="form-section-label mb-0">
                        <i class="bi bi-shield-lock text-primary"></i>
                        <span>{{ $isEdit ? 'Change Password' : 'Password & Security' }}</span>
                    </div>
                    <span class="badge-soft {{ $isEdit ? 'badge-soft-secondary' : 'badge-soft-info' }}">
                        {{ $isEdit ? 'Optional — leave blank to keep current' : 'Required for new account' }}
                    </span>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="user_password" class="form-label small fw-medium mb-1">
                            {{ $isEdit ? 'New Password' : 'Password' }}
                            @if (! $isEdit)
                                <span class="text-danger">*</span>
                            @endif
                        </label>
                        <div class="input-group input-group-clean">
                            <span class="input-group-text"><i class="bi bi-key"></i></span>
                            <input
                                type="password"
                                id="user_password"
                                name="password"
                                maxlength="{{ $passwordPolicy['maxLength'] ?? 50 }}"
                                class="form-control @error('password') is-invalid @enderror"
                                placeholder="{{ $isEdit ? 'Enter new password to change' : 'Minimum ' . ($passwordPolicy['minLength'] ?? 12) . ' characters' }}"
                                autocomplete="new-password"
                                {{ $isEdit ? '' : 'required' }}
                            >
                            <button
                                type="button"
                                class="btn btn-outline-secondary"
                                data-password-toggle="#user_password"
                                aria-label="Show password"
                                title="Show password"
                            >
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        <div id="userPasswordFeedback" class="invalid-feedback @error('password') d-block @enderror">@error('password'){{ $message }}@enderror</div>
                    </div>

                    <div class="col-md-6">
                        <label for="user_password_confirmation" class="form-label small fw-medium mb-1">
                            {{ $isEdit ? 'Confirm New Password' : 'Confirm Password' }}
                            @if (! $isEdit)
                                <span class="text-danger">*</span>
                            @endif
                        </label>
                        <div class="input-group input-group-clean">
                            <span class="input-group-text"><i class="bi bi-lock-fill"></i></span>
                            <input
                                type="password"
                                id="user_password_confirmation"
                                name="password_confirmation"
                                maxlength="{{ $passwordPolicy['maxLength'] ?? 50 }}"
                                class="form-control @error('password_confirmation') is-invalid @enderror"
                                placeholder="{{ $isEdit ? 'Re-enter new password' : 'Re-enter password' }}"
                                autocomplete="new-password"
                                {{ $isEdit ? '' : 'required' }}
                            >
                            <button
                                type="button"
                                class="btn btn-outline-secondary"
                                data-password-toggle="#user_password_confirmation"
                                aria-label="Show password"
                                title="Show password"
                            >
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        <div id="userConfirmFeedback" class="invalid-feedback @error('password_confirmation') d-block @enderror">@error('password_confirmation'){{ $message }}@enderror</div>
                    </div>

                    <!-- Live Password Strength & Policy Checklist -->
                    <div class="col-12 {{ $isEdit && !$errors->has('password') ? 'd-none' : '' }}" id="userPasswordPolicyBox">
                        <div class="mb-2">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="text-secondary" style="font-size: 0.75rem;">Password strength</span>
                                <span id="userStrengthLabel" class="fw-semibold" style="font-size: 0.75rem; color: #64748b;">Not entered</span>
                            </div>
                            <div class="strength-bar-track">
                                <div id="userStrengthBarFill" class="strength-bar-fill"></div>
                            </div>
                        </div>

                        <div class="password-checklist" id="userPasswordChecklist">
                            <div class="small fw-semibold text-dark mb-2" style="font-size: 0.76rem;">
                                <i class="bi bi-shield-check me-1 text-primary"></i> Password Security Requirements
                            </div>
                            <div class="row g-1">
                                <div class="col-sm-6 col-md-3 password-rule" data-rule="length"><i class="bi bi-circle"></i> {{ $passwordPolicy['minLength'] ?? 12 }}–{{ $passwordPolicy['maxLength'] ?? 50 }} chars</div>
                                <div class="col-sm-6 col-md-3 password-rule" data-rule="uppercase"><i class="bi bi-circle"></i> Uppercase (A-Z)</div>
                                <div class="col-sm-6 col-md-3 password-rule" data-rule="lowercase"><i class="bi bi-circle"></i> Lowercase (a-z)</div>
                                <div class="col-sm-6 col-md-3 password-rule" data-rule="number"><i class="bi bi-circle"></i> Number (0-9)</div>
                                <div class="col-sm-6 col-md-3 password-rule" data-rule="special"><i class="bi bi-circle"></i> Special symbol</div>
                                <div class="col-sm-6 col-md-3 password-rule" data-rule="noSpaces"><i class="bi bi-circle"></i> No spaces</div>
                                <div class="col-sm-6 col-md-3 password-rule" data-rule="noRepeats"><i class="bi bi-circle"></i> No 3+ repeats</div>
                                <div class="col-sm-6 col-md-3 password-rule" data-rule="noWeakOrPersonal"><i class="bi bi-circle"></i> No weak/personal</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="saas-card-body border-top d-flex flex-wrap justify-content-between align-items-center gap-2 bg-light bg-opacity-50 py-2 px-3">
                <span class="text-secondary" style="font-size: 0.76rem;">
                    <span class="text-danger">*</span> Required fields
                </span>
                <div class="d-flex gap-2">
                    <a href="{{ $cancelUrl }}" class="btn btn-sm btn-outline-secondary">Cancel</a>
                    <button type="submit" class="btn btn-sm btn-primary px-3">
                        <i class="bi {{ $isEdit ? 'bi-check2-circle' : 'bi-person-plus-fill' }} me-1"></i>
                        {{ $submitLabel ?? ($isEdit ? 'Save Changes' : 'Create User') }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    @if ($isEditingSuperAdmin)
        <input type="hidden" name="role" value="{{ \App\Models\User::ROLE_ADMIN }}">
        <input type="hidden" name="is_active" value="1">
    @else
        {{-- Right Column: Role & Account Status --}}
        <div class="col-lg-4">
            <div class="d-flex flex-column gap-3">
                <div class="saas-card">
                    <div class="saas-card-header">
                        <h3 class="h6 fw-bold mb-0">
                            <i class="bi bi-person-badge me-1 text-primary"></i> Role &amp; Account Status
                        </h3>
                    </div>
                    <div class="saas-card-body">
                        <div class="form-section-label mb-2">
                            <span>Access Role <span class="text-danger">*</span></span>
                        </div>

                        <div class="d-flex flex-column gap-2 mb-3" id="userRoleOptions">
                            @foreach (\App\Models\User::ADMIN_ROLES as $roleKey => $roleLabel)
                                @php($meta = $roleMeta[$roleKey] ?? ['title' => $roleLabel, 'desc' => '', 'icon' => 'bi-person', 'badgeStyle' => 'background:#f1f5f9; color:#475569;'])
                                @php($isSelected = $selectedRole === $roleKey)
                                <label class="role-option-card {{ $isSelected ? 'is-selected' : '' }}" for="role_option_{{ $roleKey }}">
                                    <input
                                        type="radio"
                                        class="form-check-input mt-1 flex-shrink-0 user-role-radio"
                                        name="role"
                                        id="role_option_{{ $roleKey }}"
                                        value="{{ $roleKey }}"
                                        {{ $isSelected ? 'checked' : '' }}
                                        required
                                    >
                                    <span class="role-option-icon" style="{{ $meta['badgeStyle'] }}">
                                        <i class="bi {{ $meta['icon'] }}"></i>
                                    </span>
                                    <span class="min-w-0 flex-grow-1">
                                        <span class="d-block fw-semibold text-dark" style="font-size: 0.86rem;">{{ $meta['title'] }}</span>
                                        <span class="d-block text-secondary" style="font-size: 0.74rem; line-height: 1.35;">{{ $meta['desc'] }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        @error('role')
                            <div class="invalid-feedback d-block mb-3">{{ $message }}</div>
                        @enderror

                        <!-- Dynamic Role Guidance -->
                        <div id="roleScopeNoteStaff" class="rounded-3 p-2 px-3 mb-3 border {{ $selectedRole === \App\Models\User::ROLE_STAFF ? '' : 'd-none' }}" style="background: #f8fafc; font-size: 0.76rem; color: #475569;">
                            <i class="bi bi-geo-alt-fill text-primary me-1"></i>
                            @if ($isEdit)
                                Event and stall assignments for Stall Handlers are managed separately on the <strong>Assign Events</strong> page.
                            @else
                                After creating this Stall Handler, assign them to city events from the <strong>Assign Events</strong> action.
                            @endif
                        </div>
                        <div id="roleScopeNoteGlobal" class="rounded-3 p-2 px-3 mb-3 border {{ $selectedRole !== \App\Models\User::ROLE_STAFF ? '' : 'd-none' }}" style="background: #f8fafc; font-size: 0.76rem; color: #475569;">
                            <i class="bi bi-globe2 text-primary me-1"></i>
                            This role automatically receives global access across all active and past events.
                        </div>

                        <!-- Account Active Switch (hidden when Super Admin is selected) -->
                        <div id="accountStatusSection" class="{{ $selectedRole === \App\Models\User::ROLE_ADMIN ? 'd-none' : '' }}">
                            <div class="form-section-label mb-2">
                                <span>Account Status</span>
                            </div>
                            <input type="hidden" name="is_active" value="0">
                            <div class="status-toggle-card {{ $isActiveChecked ? 'is-active' : 'is-inactive' }}" id="statusToggleCard">
                                <div class="form-check form-switch mb-1">
                                    <input
                                        class="form-check-input"
                                        type="checkbox"
                                        id="is_active"
                                        name="is_active"
                                        value="1"
                                        {{ $isActiveChecked ? 'checked' : '' }}
                                    >
                                    <label class="form-check-label small fw-semibold text-dark" for="is_active">
                                        Account Active
                                    </label>
                                </div>
                                <div id="statusToggleHelp" class="text-secondary" style="font-size: 0.74rem;">
                                    {{ $isActiveChecked ? 'User can sign in and access their authorized console.' : 'Login is disabled until this account is reactivated.' }}
                                </div>
                            </div>
                        </div>

                        @if ($isSelf)
                            <div class="mt-2 p-2 px-3 rounded-3 bg-warning-subtle text-warning-emphasis" style="font-size: 0.74rem;">
                                <i class="bi bi-info-circle-fill me-1"></i> You are editing your own logged-in account. You cannot deactivate or downgrade your own session.
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>

@push('scripts')
@include('admin.auth._password_policy')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const validator = window.AdminAuthValidator;
    const isEditMode = @json($isEdit);
    const form = document.getElementById('userAccountForm');

    const nameInput = document.getElementById('user_name');
    const emailInput = document.getElementById('user_email');
    const phoneInput = document.getElementById('user_phone');
    const passwordInput = document.getElementById('user_password');
    const confirmInput = document.getElementById('user_password_confirmation');

    const nameFeedback = document.getElementById('userNameFeedback');
    const emailFeedback = document.getElementById('userEmailFeedback');
    const phoneFeedback = document.getElementById('userPhoneFeedback');
    const passwordFeedback = document.getElementById('userPasswordFeedback');
    const confirmFeedback = document.getElementById('userConfirmFeedback');
    const nameCharCount = document.getElementById('userNameCharCount');

    const policyBox = document.getElementById('userPasswordPolicyBox');
    const checklist = document.getElementById('userPasswordChecklist');
    const strengthFill = document.getElementById('userStrengthBarFill');
    const strengthLabel = document.getElementById('userStrengthLabel');

    const roleRadios = Array.from(document.querySelectorAll('.user-role-radio'));
    const roleNoteStaff = document.getElementById('roleScopeNoteStaff');
    const roleNoteGlobal = document.getElementById('roleScopeNoteGlobal');

    const activeSwitch = document.getElementById('is_active');
    const accountStatusSection = document.getElementById('accountStatusSection');
    const statusCard = document.getElementById('statusToggleCard');
    const statusHelp = document.getElementById('statusToggleHelp');

    function updateNameCounter() {
        if (!nameInput || !nameCharCount) return;
        nameCharCount.textContent = (nameInput.value || '').length + ' / 50';
    }

    function validateUserName(value) {
        const trimmed = (value || '').trim().replace(/\s+/g, ' ');
        if (!trimmed) return 'Full name is required.';
        if (trimmed.length < 2) return 'Full name must be at least 2 characters.';
        if (trimmed.length > 50) return 'Full name must not exceed 50 characters.';
        return '';
    }

    function checkName(touched = true) {
        return validator.setFieldState(nameInput, nameFeedback, validateUserName(nameInput?.value), touched);
    }

    function checkEmail(touched = true) {
        return validator.setFieldState(emailInput, emailFeedback, validator.validateEmail(emailInput?.value), touched);
    }

    function checkPhone(touched = true) {
        return validator.setFieldState(phoneInput, phoneFeedback, validator.validatePhone(phoneInput?.value), touched);
    }

    function updateStrengthMeter(result, hasInput) {
        if (!strengthFill || !strengthLabel) return;
        if (!hasInput) {
            strengthFill.style.width = '0%';
            strengthFill.style.backgroundColor = '#e2e8f0';
            strengthLabel.textContent = 'Not entered';
            strengthLabel.style.color = '#64748b';
            return;
        }

        const pct = Math.round((result.passedCount / result.totalCount) * 100);
        strengthFill.style.width = pct + '%';

        if (result.valid) {
            strengthFill.style.backgroundColor = '#16a34a';
            strengthLabel.textContent = 'High Security';
            strengthLabel.style.color = '#15803d';
        } else if (result.passedCount >= 6) {
            strengthFill.style.backgroundColor = '#eab308';
            strengthLabel.textContent = 'Almost There';
            strengthLabel.style.color = '#a16207';
        } else if (result.passedCount >= 4) {
            strengthFill.style.backgroundColor = '#f97316';
            strengthLabel.textContent = 'Fair';
            strengthLabel.style.color = '#c2410c';
        } else {
            strengthFill.style.backgroundColor = '#dc2626';
            strengthLabel.textContent = 'Weak';
            strengthLabel.style.color = '#b91c1c';
        }
    }

    function syncPolicyBoxVisibility() {
        if (!policyBox || !isEditMode) return;
        const hasAnyPwd = Boolean((passwordInput?.value || '') || (confirmInput?.value || ''));
        if (hasAnyPwd) {
            policyBox.classList.remove('d-none');
        } else if (!passwordFeedback?.textContent?.trim()) {
            policyBox.classList.add('d-none');
        }
    }

    function checkPassword(touched = true) {
        const val = passwordInput?.value || '';
        const confirmVal = confirmInput?.value || '';

        if (isEditMode && val === '' && confirmVal === '') {
            validator.updateChecklist(checklist, {}, false);
            updateStrengthMeter({ passedCount: 0, totalCount: 8, valid: false }, false);
            passwordInput?.classList.remove('is-invalid', 'is-valid');
            if (passwordFeedback) {
                passwordFeedback.textContent = '';
                passwordFeedback.classList.remove('d-block');
            }
            syncPolicyBoxVisibility();
            return true;
        }

        const result = validator.evaluatePassword(val, {
            name: nameInput?.value || '',
            email: emailInput?.value || '',
        });

        validator.updateChecklist(checklist, result.checks, val.length > 0);
        updateStrengthMeter(result, val.length > 0);
        syncPolicyBoxVisibility();

        return validator.setFieldState(passwordInput, passwordFeedback, result.firstError, touched);
    }

    function checkConfirm(touched = true) {
        const pwdVal = passwordInput?.value || '';
        const val = confirmInput?.value || '';

        if (isEditMode && pwdVal === '' && val === '') {
            confirmInput?.classList.remove('is-invalid', 'is-valid');
            if (confirmFeedback) {
                confirmFeedback.textContent = '';
                confirmFeedback.classList.remove('d-block');
            }
            return true;
        }

        let error = '';
        if (!val) {
            error = 'Please confirm the password.';
        } else if (val !== pwdVal) {
            error = 'Password confirmation does not match.';
        }
        return validator.setFieldState(confirmInput, confirmFeedback, error, touched);
    }

    function syncRoleUI() {
        let selectedVal = '';
        roleRadios.forEach(function (radio) {
            const card = radio.closest('.role-option-card');
            if (card) {
                card.classList.toggle('is-selected', radio.checked);
            }
            if (radio.checked) {
                selectedVal = radio.value;
            }
        });

        const isStaff = selectedVal === @json(\App\Models\User::ROLE_STAFF);
        const isSuperAdmin = selectedVal === @json(\App\Models\User::ROLE_ADMIN);
        roleNoteStaff?.classList.toggle('d-none', !isStaff);
        roleNoteGlobal?.classList.toggle('d-none', isStaff);
        if (accountStatusSection) {
            accountStatusSection.classList.toggle('d-none', isSuperAdmin);
            if (isSuperAdmin && activeSwitch) {
                activeSwitch.checked = true;
                syncStatusUI();
            }
        }
    }

    function syncStatusUI() {
        if (!activeSwitch || !statusCard || !statusHelp) return;
        const active = activeSwitch.checked;
        statusCard.classList.toggle('is-active', active);
        statusCard.classList.toggle('is-inactive', !active);
        statusHelp.textContent = active
            ? 'User can sign in and access their authorized console.'
            : 'Login is disabled until this account is reactivated.';
    }

    updateNameCounter();
    syncRoleUI();
    syncStatusUI();

    nameInput?.addEventListener('input', function () {
        updateNameCounter();
        checkName(true);
        if (passwordInput?.value) checkPassword(true);
    });

    emailInput?.addEventListener('input', function () {
        checkEmail(true);
        if (passwordInput?.value) checkPassword(true);
    });

    phoneInput?.addEventListener('input', function () {
        checkPhone(true);
    });

    passwordInput?.addEventListener('input', function () {
        checkPassword(true);
        if (confirmInput?.value || passwordInput.value) checkConfirm(true);
    });

    confirmInput?.addEventListener('input', function () {
        checkConfirm(true);
        if (isEditMode && passwordInput?.value === '' && confirmInput.value !== '') {
            checkPassword(true);
        } else if (isEditMode && passwordInput?.value === '' && confirmInput.value === '') {
            checkPassword(false);
        }
    });

    roleRadios.forEach(function (radio) {
        radio.addEventListener('change', syncRoleUI);
    });

    activeSwitch?.addEventListener('change', syncStatusUI);

    form?.addEventListener('submit', function (event) {
        const okName = checkName(true);
        const okEmail = checkEmail(true);
        const okPhone = checkPhone(true);
        const okPassword = checkPassword(true);
        const okConfirm = checkConfirm(true);

        if (!okName || !okEmail || !okPhone || !okPassword || !okConfirm) {
            event.preventDefault();
            event.stopPropagation();
            const firstInvalid = form.querySelector('.is-invalid');
            if (firstInvalid) firstInvalid.focus();
        }
    });
});
</script>
@endpush
