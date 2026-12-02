(function () {
    const STORAGE_KEY = 'erp_offline_queue_v1';

    function generateKey() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        return 'offline_' + Date.now() + '_' + Math.random().toString(36).slice(2, 10);
    }

    function readQueue() {
        try {
            const raw = localStorage.getItem(STORAGE_KEY);
            return raw ? JSON.parse(raw) : [];
        } catch (e) {
            return [];
        }
    }

    function writeQueue(items) {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(items));
        } catch (e) {
            // ignore storage quota errors
        }
        renderStatus();
    }

    function renderStatus() {
        const badge = document.getElementById('erpNetworkBadge');
        const syncBtn = document.getElementById('erpOfflineSyncBtn');
        const countEl = document.getElementById('erpOfflineQueueCount');
        const queue = readQueue();

        if (badge) {
            if (navigator.onLine) {
                badge.className = 'badge text-bg-light border text-success d-none d-md-inline-flex align-items-center gap-1';
                badge.innerHTML = '<i class="bi bi-wifi"></i> Online';
            } else {
                badge.className = 'badge text-bg-warning d-inline-flex align-items-center gap-1';
                badge.innerHTML = '<i class="bi bi-wifi-off"></i> Offline';
            }
        }

        if (countEl) {
            countEl.textContent = String(queue.length);
        }
        if (syncBtn) {
            syncBtn.classList.toggle('d-none', queue.length === 0);
        }
    }

    async function syncNow() {
        if (!navigator.onLine) {
            renderStatus();
            return;
        }
        const queue = readQueue();
        if (!queue.length) {
            renderStatus();
            return;
        }

        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const syncBtn = document.getElementById('erpOfflineSyncBtn');
        const syncUrl = syncBtn?.getAttribute('data-sync-url') || '/pwa/offline-sync';

        try {
            const resp = await fetch(syncUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({ actions: queue }),
            });
            if (!resp.ok) {
                return;
            }
            const data = await resp.json();
            const results = Array.isArray(data.results) ? data.results : [];
            const doneKeys = new Set(
                results.filter((r) => r.status === 'synced' || r.status === 'duplicate').map((r) => r.idempotency_key)
            );
            writeQueue(queue.filter((item) => !doneKeys.has(item.idempotency_key)));
        } catch (e) {
            renderStatus();
        }
    }

    window.ErpPwaQueue = {
        enqueue(type, payload) {
            const queue = readQueue();
            const item = {
                type,
                idempotency_key: payload.idempotency_key || generateKey(),
                payload,
                queued_at: new Date().toISOString(),
            };
            queue.push(item);
            writeQueue(queue);
            return item;
        },
        all: readQueue,
        syncNow,
    };

    document.addEventListener('DOMContentLoaded', () => {
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/sw.js').catch(() => {});
        }

        const syncBtn = document.getElementById('erpOfflineSyncBtn');
        if (syncBtn) {
            syncBtn.addEventListener('click', syncNow);
        }

        document.querySelectorAll('form[data-offline-action]').forEach((form) => {
            form.addEventListener('submit', (event) => {
                if (navigator.onLine) {
                    return;
                }
                event.preventDefault();
                const payload = Object.fromEntries(new FormData(form).entries());
                window.ErpPwaQueue.enqueue(form.getAttribute('data-offline-action'), payload);
                alert('You are offline. Action queued safely and will sync automatically when connectivity returns.');
            });
        });

        renderStatus();
        if (navigator.onLine) {
            syncNow();
        }
    });

    window.addEventListener('online', () => {
        renderStatus();
        syncNow();
    });
    window.addEventListener('offline', renderStatus);
})();
