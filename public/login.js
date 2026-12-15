(() => {
    const password = document.getElementById('password');
    const passwordToggle = document.getElementById('password-toggle');
    const showIcon = document.getElementById('password-show-icon');
    const hideIcon = document.getElementById('password-hide-icon');

    passwordToggle.hidden = false;
    passwordToggle.addEventListener('click', () => {
        const showPassword = password.type === 'password';
        const label = showPassword ? passwordToggle.dataset.hideLabel : passwordToggle.dataset.showLabel;

        password.type = showPassword ? 'text' : 'password';
        passwordToggle.setAttribute('aria-label', label);
        passwordToggle.title = label;
        showIcon.toggleAttribute('hidden', showPassword);
        hideIcon.toggleAttribute('hidden', !showPassword);
    });

    const refresh = document.getElementById('captcha-refresh');
    const image = document.getElementById('captcha-image');
    const id = document.getElementById('captcha-id');
    const answer = document.getElementById('captcha');
    const status = document.getElementById('captcha-status');
    const submit = document.getElementById('login-submit');
    let refreshing = false;

    refresh.addEventListener('click', async (event) => {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (refreshing) return;

        refreshing = true;
        refresh.setAttribute('aria-disabled', 'true');
        submit.disabled = true;
        status.hidden = false;
        status.classList.remove('text-danger');
        status.textContent = window.appText('Memuat kode baru…');

        try {
            const response = await fetch(refresh.dataset.captchaUrl, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
            });
            if (!response.ok) throw new Error();

            const challenge = await response.json();
            if (!/^[a-z0-9]{32}$/i.test(challenge.id) || !challenge.image?.startsWith('data:image/png;base64,')) throw new Error();

            image.src = challenge.image;
            id.value = challenge.id;
            answer.value = '';
            answer.classList.remove('is-invalid');
            answer.removeAttribute('aria-invalid');
            answer.setAttribute('aria-describedby', 'captcha-hint');
            document.getElementById('captcha-error')?.remove();
            status.textContent = window.appText('Kode baru sudah dimuat.');
            answer.focus();
        } catch {
            status.classList.add('text-danger');
            status.textContent = window.appText('Kode baru gagal dimuat. Coba klik Ganti kode lagi.');
        } finally {
            refreshing = false;
            refresh.removeAttribute('aria-disabled');
            submit.disabled = false;
        }
    });
})();
