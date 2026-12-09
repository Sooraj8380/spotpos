<script>
window.AdminAuthValidator = (function () {
    const defaultPolicy = @json($passwordPolicy ?? \App\Support\AdminPasswordPolicy::clientConfig());

    function bindPasswordToggle(buttonId, inputId, iconId) {
        const btn = document.getElementById(buttonId);
        const input = document.getElementById(inputId);
        const icon = document.getElementById(iconId);
        if (!btn || !input || !icon) return;

        btn.addEventListener('click', function () {
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.replace('bi-eye', 'bi-eye-slash');
                btn.setAttribute('aria-label', 'Hide password');
            } else {
                input.type = 'password';
                icon.classList.replace('bi-eye-slash', 'bi-eye');
                btn.setAttribute('aria-label', 'Show password');
            }
        });
    }

    function validateName(value) {
        const trimmed = (value || '').trim().replace(/\s+/g, ' ');
        if (!trimmed) {
            return 'Full name is required.';
        }
        if (trimmed.length < 2) {
            return 'Full name must be at least 2 characters.';
        }
        if (trimmed.length > 50) {
            return 'Full name must not exceed 50 characters.';
        }
        if (!/^\p{L}[\p{L}\s.'-]{1,49}$/u.test(trimmed)) {
            return 'Full name must start with a letter and only contain letters, spaces, dots, apostrophes, or hyphens.';
        }
        return '';
    }

    function validateEmail(value) {
        const trimmed = (value || '').trim().toLowerCase();
        if (!trimmed) {
            return 'Email address is required.';
        }
        if (trimmed.length > 50) {
            return 'Email address must not exceed 50 characters.';
        }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(trimmed)) {
            return 'Please enter a valid email address.';
        }
        return '';
    }

    function validatePhone(value) {
        const trimmed = (value || '').trim();
        if (!trimmed) {
            return '';
        }
        if (trimmed.length < 7 || trimmed.length > 25) {
            return 'Phone number must be between 7 and 25 characters.';
        }
        if (!/^\+?[0-9\s\-()]{7,25}$/.test(trimmed)) {
            return 'Phone number may only contain digits, spaces, hyphens, parentheses, and an optional leading +.';
        }
        return '';
    }

    function evaluatePassword(password, options = {}) {
        const policy = options.policy || defaultPolicy;
        const pwd = password || '';
        const lowerPwd = pwd.toLowerCase();
        const email = (options.email || '').trim().toLowerCase();
        const name = (options.name || '').trim().toLowerCase();

        let containsPersonalInfo = false;
        if (email.includes('@')) {
            const localPart = email.split('@')[0].trim();
            if (localPart.length >= 3 && lowerPwd.includes(localPart)) {
                containsPersonalInfo = true;
            }
        }
        if (!containsPersonalInfo && name) {
            const tokens = name.split(/[\s.'-]+/).filter(Boolean);
            for (const token of tokens) {
                if (token.length >= 3 && lowerPwd.includes(token)) {
                    containsPersonalInfo = true;
                    break;
                }
            }
        }

        let forbiddenWord = '';
        for (const fragment of (policy.forbiddenFragments || [])) {
            if (lowerPwd.includes(fragment)) {
                forbiddenWord = fragment;
                break;
            }
        }

        const checks = {
            length: pwd.length >= policy.minLength && pwd.length <= policy.maxLength,
            uppercase: /[A-Z]/.test(pwd),
            lowercase: /[a-z]/.test(pwd),
            number: /[0-9]/.test(pwd),
            special: /[^A-Za-z0-9\s]/.test(pwd),
            noSpaces: pwd.length > 0 && !/\s/.test(pwd),
            noRepeats: pwd.length > 0 && !/(.)\1\1/.test(pwd),
            noWeakOrPersonal: pwd.length > 0 && !forbiddenWord && !containsPersonalInfo,
        };

        const messages = [];
        if (pwd.length === 0) {
            messages.push('Password is required.');
        } else {
            if (pwd.length < policy.minLength) {
                messages.push(`Password must be at least ${policy.minLength} characters long.`);
            }
            if (pwd.length > policy.maxLength) {
                messages.push(`Password must not exceed ${policy.maxLength} characters.`);
            }
            if (!checks.noSpaces) {
                messages.push('Password must not contain spaces or whitespace.');
            }
            if (!checks.uppercase) {
                messages.push('Password must include at least one uppercase letter (A-Z).');
            }
            if (!checks.lowercase) {
                messages.push('Password must include at least one lowercase letter (a-z).');
            }
            if (!checks.number) {
                messages.push('Password must include at least one number (0-9).');
            }
            if (!checks.special) {
                messages.push('Password must include at least one special character (e.g. !@#$%^&*).');
            }
            if (!checks.noRepeats) {
                messages.push('Password must not contain 3 or more identical characters in a row.');
            }
            if (forbiddenWord) {
                messages.push(`Password cannot contain common or predictable words (such as "${forbiddenWord}").`);
            } else if (containsPersonalInfo) {
                messages.push('Password must not contain your name or email username.');
            }
        }

        const passedCount = Object.values(checks).filter(Boolean).length;

        return {
            valid: messages.length === 0,
            checks,
            passedCount,
            totalCount: Object.keys(checks).length,
            firstError: messages[0] || '',
        };
    }

    function setFieldState(inputEl, feedbackEl, errorMessage, touched = true) {
        if (!inputEl) return true;
        if (!touched && !inputEl.value) {
            inputEl.classList.remove('is-invalid', 'is-valid');
            if (feedbackEl) feedbackEl.textContent = '';
            return true;
        }
        if (errorMessage) {
            inputEl.classList.remove('is-valid');
            inputEl.classList.add('is-invalid');
            if (feedbackEl) {
                feedbackEl.textContent = errorMessage;
                feedbackEl.classList.add('d-block');
            }
            return false;
        }
        inputEl.classList.remove('is-invalid');
        if (inputEl.value !== '') {
            inputEl.classList.add('is-valid');
        }
        if (feedbackEl) {
            feedbackEl.textContent = '';
            feedbackEl.classList.remove('d-block');
        }
        return true;
    }

    function updateChecklist(containerEl, checks, hasInput) {
        if (!containerEl) return;
        const items = containerEl.querySelectorAll('[data-rule]');
        items.forEach((item) => {
            const key = item.getAttribute('data-rule');
            const icon = item.querySelector('i');
            const passed = Boolean(checks[key]);
            item.classList.toggle('is-met', hasInput && passed);
            item.classList.toggle('is-failed', hasInput && !passed);
            if (icon) {
                icon.className = 'bi ' + (hasInput ? (passed ? 'bi-check-circle-fill' : 'bi-x-circle-fill') : 'bi-circle');
            }
        });
    }

    return {
        policy: defaultPolicy,
        bindPasswordToggle,
        validateName,
        validateEmail,
        validatePhone,
        evaluatePassword,
        setFieldState,
        updateChecklist,
    };
})();
</script>
