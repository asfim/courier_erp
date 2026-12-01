document.addEventListener('DOMContentLoaded', () => {
    const body = document.body;
    const desktopToggle = document.getElementById('sidebarToggleDesktop');
    const mobileToggle = document.getElementById('sidebarToggleMobile');
    const backdrop = document.getElementById('erpBackdrop');

    if (localStorage.getItem('erp_sidebar_collapsed') === '1') {
        body.classList.add('sidebar-collapsed');
    }

    if (desktopToggle) {
        desktopToggle.addEventListener('click', () => {
            body.classList.toggle('sidebar-collapsed');
            localStorage.setItem('erp_sidebar_collapsed', body.classList.contains('sidebar-collapsed') ? '1' : '0');
        });
    }

    if (mobileToggle) {
        mobileToggle.addEventListener('click', () => {
            body.classList.toggle('sidebar-mobile-open');
        });
    }

    if (backdrop) {
        backdrop.addEventListener('click', () => {
            body.classList.remove('sidebar-mobile-open');
        });
    }

    document.querySelectorAll('.toast').forEach((el) => {
        const toast = new bootstrap.Toast(el, { delay: 5000 });
        toast.show();
    });

    const confirmModalEl = document.getElementById('erpConfirmModal');
    if (confirmModalEl) {
        const confirmModal = new bootstrap.Modal(confirmModalEl);
        const confirmMsg = document.getElementById('erpConfirmMessage');
        const confirmBtn = document.getElementById('erpConfirmSubmit');
        let targetForm = null;

        document.querySelectorAll('[data-confirm]').forEach((trigger) => {
            trigger.addEventListener('click', (event) => {
                event.preventDefault();
                targetForm = trigger.closest('form');
                if (confirmMsg) {
                    confirmMsg.textContent = trigger.getAttribute('data-confirm') || 'Are you sure you want to proceed?';
                }
                confirmModal.show();
            });
        });

        if (confirmBtn) {
            confirmBtn.addEventListener('click', () => {
                if (targetForm) {
                    targetForm.submit();
                }
            });
        }
    }

    document.querySelectorAll('form[data-loading]').forEach((form) => {
        form.addEventListener('submit', () => {
            const btn = form.querySelector('button[type="submit"]');
            if (btn && !btn.disabled) {
                btn.disabled = true;
                const orig = btn.innerHTML;
                btn.dataset.originalHtml = orig;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status"></span>Processing...';
            }
        });
    });

    const presetSelect = document.getElementById('dashboardDatePreset');
    const customDateGroup = document.querySelectorAll('.custom-date-field');
    if (presetSelect && customDateGroup.length) {
        const syncCustomDates = () => {
            const isCustom = presetSelect.value === 'custom';
            customDateGroup.forEach((el) => el.classList.toggle('d-none', !isCustom));
        };
        presetSelect.addEventListener('change', syncCustomDates);
        syncCustomDates();
    }
});
