(() => {
    const input = document.getElementById('verifyPdf');
    const result = document.getElementById('hashResult');
    if (!input || !result) return;

    const signal = window.appPageSignal;
    const t = window.appText;
    let referenceHash;

    async function hashPdf(pdf) {
        const digest = await crypto.subtle.digest('SHA-256', await pdf.arrayBuffer());
        return Array.from(new Uint8Array(digest), byte => byte.toString(16).padStart(2, '0')).join('');
    }

    function getReferenceHash() {
        if (input.dataset.hash) return input.dataset.hash.toLowerCase();
        referenceHash ??= window.SopForm.createPublishedPdf(input.dataset.referenceUrl).then(hashPdf).catch(error => {
            referenceHash = undefined;
            throw error;
        });
        return referenceHash;
    }

    input.addEventListener('change', async () => {
        const file = input.files[0];
        if (!file) {
            result.textContent = t('Pilih salinan PDF untuk diperiksa.');
            return;
        }
        if (file.size > 20 * 1024 * 1024) {
            result.textContent = t('Ukuran berkas melebihi batas 20 MB.');
            return;
        }
        if (!window.crypto?.subtle) {
            result.textContent = t('Pemeriksaan PDF memerlukan HTTPS atau localhost.');
            return;
        }
        result.textContent = t('Memeriksa berkas…');
        try {
            const [hash, expected] = await Promise.all([hashPdf(file), getReferenceHash()]);
            if (signal?.aborted || file !== input.files[0]) return;
            result.textContent = t(hash === expected
                ? 'Cocok. Berkas identik dengan PDF acuan revisi ini.'
                : 'Berbeda. Sidik berkas tidak cocok dengan PDF acuan revisi ini.');
        } catch {
            if (!signal?.aborted && file === input.files[0]) {
                result.textContent = t('Pemeriksaan PDF gagal. Coba lagi.');
            }
        }
    }, { signal });
})();
