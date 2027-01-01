/**
 * CredX ERP Financeiro — Scripts Globais (ES6+)
 */
(() => {
    'use strict';

    // Máscara simples de CPF (000.000.000-00)
    document.querySelectorAll('[data-mask="cpf"]').forEach((input) => {
        input.addEventListener('input', () => {
            let v = input.value.replace(/\D/g, '').slice(0, 11);
            v = v.replace(/(\d{3})(\d)/, '$1.$2');
            v = v.replace(/(\d{3})(\d)/, '$1.$2');
            v = v.replace(/(\d{3})(\d{1,2})$/, '$1-$2');
            input.value = v;
        });
    });

    // Máscara simples de CEP (00000-000)
    document.querySelectorAll('[data-mask="cep"]').forEach((input) => {
        input.addEventListener('input', () => {
            let v = input.value.replace(/\D/g, '').slice(0, 8);
            v = v.replace(/^(\d{5})(\d)/, '$1-$2');
            input.value = v;
        });
    });

    // Máscara monetária BRL para inputs financeiros
    document.querySelectorAll('[data-mask="money"]').forEach((input) => {
        input.addEventListener('blur', () => {
            const raw = input.value.replace(/[^\d,.-]/g, '').trim();
            if (!raw) return;
            const normalized = raw.includes(',') || /^\d{1,3}(\.\d{3})+$/.test(raw)
                ? raw.replace(/\./g, '').replace(',', '.')
                : raw;
            const num = parseFloat(normalized);
            if (!Number.isNaN(num)) {
                input.value = num.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }
        });
    });

    // Confirmação explícita em formulários financeiros críticos
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (e) => {
            const msg = form.getAttribute('data-confirm');
            if (msg && !window.confirm(msg)) {
                e.preventDefault();
            }
        });
    });

    // Feedback de carregamento em botões submit
    document.querySelectorAll('form[data-loading]').forEach((form) => {
        form.addEventListener('submit', () => {
            const btn = form.querySelector('button[type="submit"]');
            if (btn && !btn.disabled) {
                btn.dataset.originalHtml = btn.innerHTML;
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Processando...';
            }
        });
    });

    // Registro do Service Worker PWA com detecção de atualização
    if ('serviceWorker' in navigator && window.CREDX_SW_URL) {
        let refreshing = false;
        navigator.serviceWorker.register(window.CREDX_SW_URL).then((reg) => {
            reg.addEventListener('updatefound', () => {
                const newWorker = reg.installing;
                if (!newWorker) return;
                newWorker.addEventListener('statechange', () => {
                    if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
                        const banner = document.getElementById('pwa-update-banner');
                        if (banner) {
                            banner.classList.remove('d-none');
                            const btn = document.getElementById('pwa-update-btn');
                            btn?.addEventListener('click', () => {
                                newWorker.postMessage({ type: 'SKIP_WAITING' });
                            });
                        }
                    }
                });
            });
        }).catch(() => {});

        navigator.serviceWorker.addEventListener('controllerchange', () => {
            if (!refreshing) {
                refreshing = true;
                window.location.reload();
            }
        });
    }

    // Prompt de instalação PWA
    let deferredPrompt = null;
    const installBtn = document.getElementById('pwa-install-btn');
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferredPrompt = e;
        if (installBtn) {
            installBtn.classList.remove('d-none');
        }
    });
    installBtn?.addEventListener('click', async () => {
        if (!deferredPrompt) return;
        deferredPrompt.prompt();
        await deferredPrompt.userChoice;
        deferredPrompt = null;
        installBtn.classList.add('d-none');
    });
})();
