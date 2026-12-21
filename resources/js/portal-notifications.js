// Kemas kini panel notifikasi dan notis melalui Reverb atau semakan berkala, termasuk tindakan Baca Semua.

// Pasang kemas kini, kawalan panel dan pengesahan Baca Semua bagi portal.
export function initPortalNotifications(onNotificationUpdate, onAssetUpdate, Swal) {
    let refreshPanels;
    const pendingPanelMarkup = new WeakMap();
    const renderedPanelMarkup = new WeakMap();
    let confirmingPanel = null;

    // Ganti kandungan panel dengan HTML terkini dan catat kandungan yang sudah dipaparkan.
    const renderPanel = (panel, html) => {
        pendingPanelMarkup.delete(panel);
        const items = panel.querySelector('[data-notification-items]') ?? panel;
        if (renderedPanelMarkup.get(panel) !== html && items.innerHTML !== html) {
            items.innerHTML = html;
        }
        renderedPanelMarkup.set(panel, html);
    };

    // Tangguh penggantian HTML jika staf sedang menggunakan kawalan dalam panel.
    const updatePanel = (panel, html) => {
        if (!panel) {
            return;
        }

        // Mengganti HTML ketika pautan atau butang masih fokus akan memutuskan navigasi papan kekunci.
        if (panel === confirmingPanel || (!panel.hidden && panel.contains(document.activeElement))) {
            pendingPanelMarkup.set(panel, html);
            return;
        }

        renderPanel(panel, html);
    };

    // Blade membekalkan URL endpoint API notifikasi melalui atribut data-notification-feed-url.
    const notificationFeedUrl = document.body.dataset.notificationFeedUrl;
    const staffId = document.body.dataset.staffId;

    if (notificationFeedUrl) {
        const statusMessages = document.querySelectorAll('[data-notification-refresh-status]');
        let notificationRequest;
        let refreshTimer;
        let sessionExpired = false;

        // Paparkan status semasa jika kiraan notifikasi tidak dapat dikemas kini.
        const setRefreshStatus = (message) => {
            statusMessages.forEach((status) => {
                if (status.textContent !== message) {
                    status.textContent = message;
                }
            });
        };

        // Ambil kiraan dan kandungan kedua-dua panel tanpa memuat semula halaman.
        refreshPanels = async () => {
            if (sessionExpired) {
                return 'expired';
            }

            notificationRequest?.abort();
            const request = new AbortController();
            notificationRequest = request;

            try {
                // Hantar permintaan GET kepada API dan minta respons dalam format JSON.
                const response = await fetch(notificationFeedUrl, {
                    cache: 'no-store',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    signal: request.signal,
                });

                if (request.signal.aborted) {
                    return 'superseded';
                }

                if (response.status === 401) {
                    sessionExpired = true;
                    window.clearInterval(refreshTimer);
                    setRefreshStatus('');
                    return 'expired';
                }

                if (!response.ok) {
                    throw new Error(`Permintaan notifikasi gagal: ${response.status}`);
                }

                const data = await response.json();
                // Akaun staf boleh menerima beberapa kemas kini sebelum respons pertama selesai.
                if (request.signal.aborted) {
                    return 'superseded';
                }
                // Gunakan respons API untuk mengemas kini kiraan dan panel tanpa memuat semula halaman.
                const notifBadge = document.getElementById('notifBadge');
                const noticeBadge = document.getElementById('noticeBadge');
                const notifPanel = document.getElementById('notifPanel');
                const noticePanel = document.getElementById('noticePanel');

                if (notifBadge) {
                    notifBadge.textContent = data.jumlahNotification;
                }

                if (noticeBadge) {
                    noticeBadge.textContent = data.jumlahNotice;
                }

                updatePanel(notifPanel, data.html);
                updatePanel(noticePanel, data.htmlNotice);
                setRefreshStatus('');
                return 'updated';
            } catch (error) {
                if (!request.signal.aborted && error.name !== 'AbortError') {
                    // Kekalkan kiraan terakhir hingga semakan sedia ada berjaya semula.
                    setRefreshStatus('Kiraan sementara. Kemas kini tergendala.');
                    console.error('Gagal memuat notifikasi dan notis:', error);
                    return 'failed';
                }
                return 'superseded';
            } finally {
                if (notificationRequest === request) {
                    notificationRequest = null;
                }
            }
        };

        if (staffId) {
            // Semak panel hanya apabila tab kelihatan dan tiada permintaan sedang berjalan.
            const refreshVisiblePage = () => {
                if (document.visibilityState === 'visible' && !notificationRequest) {
                    refreshPanels();
                }
            };
            refreshTimer = window.setInterval(refreshVisiblePage, 15000);
            document.addEventListener('visibilitychange', refreshVisiblePage);

            // Segarkan panel dan senarai yang berkaitan apabila isyarat Reverb diterima.
            const handleNotificationUpdate = (event) => {
                refreshPanels();
                if (event?.refreshLists !== false) {
                    onNotificationUpdate?.();
                }
            };
            import('./echo.js')
                .then(() => {
                    const channel = window.Echo.private('staff-notifications');
                    channel.listen('.notification.created', handleNotificationUpdate);
                    if (onAssetUpdate) {
                        channel.listen('.asset.inventory.updated', onAssetUpdate);
                    }
                    channel.subscribed(() => handleNotificationUpdate());
                })
                .catch((error) => {
                    console.error('Gagal menyambung notifikasi masa nyata:', error);
                });
        }
    }

    const notificationToggle = document.getElementById('notifToggle');
    const notificationPanel = document.getElementById('notifPanel');
    const noticeToggle = document.getElementById('noticeToggle');
    const noticePanel = document.getElementById('noticePanel');

    if (!notificationToggle || !notificationPanel || !noticeToggle || !noticePanel) {
        return;
    }

    const panels = [[notificationToggle, notificationPanel], [noticeToggle, noticePanel]];
    let readAllInProgress = false;

    // Masukkan kemas kini tertunda apabila pengesahan atau interaksi staf selesai.
    const renderPendingPanel = (panel) => {
        if (panel !== confirmingPanel && pendingPanelMarkup.has(panel)) {
            renderPanel(panel, pendingPanelMarkup.get(panel));
        }
    };

    // Sahkan tindakan dan kemas kini panel tanpa memuat semula halaman supaya draf kekal.
    if (Swal) {
        document.addEventListener('submit', async (event) => {
            const form = event.target;
            if (!(form instanceof HTMLFormElement) || !form.matches('[data-read-all]')) {
                return;
            }

            event.preventDefault();
            if (readAllInProgress) {
                return;
            }

            const panel = form.closest('.notif-panel');
            confirmingPanel = panel;
            readAllInProgress = true;
            const button = form.querySelector('button[type="submit"]');

            try {
                const type = form.dataset.readAll === 'notis' ? 'notis' : 'notifikasi';
                const result = await Swal.fire({
                    icon: 'warning',
                    title: `Tanda 'Dibaca' semua?`,
                    text: `Semua ${type} yang belum dibaca akan ditanda termasuk yang tidak dipaparkan.`,
                    showCancelButton: true,
                    confirmButtonText: 'Ya',
                    cancelButtonText: 'Batal',
                    cancelButtonColor: '#6c757d',
                    focusCancel: true,
                    allowOutsideClick: false,
                });

                if (!result.isConfirmed) {
                    return;
                }

                if (button) {
                    button.disabled = true;
                }
                form.setAttribute('aria-busy', 'true');

                let response;
                const request = new AbortController();
                const timeout = window.setTimeout(() => request.abort(), 15000);
                try {
                    response = await fetch(form.action, {
                        method: 'POST',
                        body: new FormData(form),
                        credentials: 'same-origin',
                        signal: request.signal,
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    });
                } catch (error) {
                    console.error('Gagal menghantar permintaan baca semua:', error);
                } finally {
                    window.clearTimeout(timeout);
                }

                if (!response || response.redirected || response.status !== 204) {
                    let message = 'Status baca semua tidak dapat dipastikan. Semak panel sebelum mencuba lagi.';
                    if (response?.status === 401) {
                        message = 'Sesi telah tamat. Salin draf anda sebelum log masuk semula.';
                    } else if (response?.status === 419) {
                        message = 'Sesi atau token keselamatan telah tamat. Salin draf anda sebelum memuat semula halaman.';
                    }
                    await Swal.fire({ icon: 'error', title: 'Baca semua tidak dapat disahkan', text: message, confirmButtonText: 'OK' });
                    return;
                }

                // Buang paparan lama supaya status yang sudah dibaca tidak muncul semula.
                pendingPanelMarkup.delete(panel);
                confirmingPanel = null;
                if (form.contains(document.activeElement)) {
                    panels.find(([, currentPanel]) => currentPanel === panel)?.[0].focus();
                }

                const refreshResult = await refreshPanels?.();
                if (refreshResult === 'failed' || refreshResult === undefined || refreshResult === 'expired') {
                    await Swal.fire({
                        icon: 'warning',
                        title: 'Paparan belum dikemas kini',
                        text: refreshResult === 'expired'
                            ? 'Baca semua berjaya, tetapi sesi telah tamat. Salin draf anda sebelum log masuk semula.'
                            : 'Baca semua berjaya, tetapi panel belum dapat dikemas kini. Buka semula panel untuk menyemak.',
                        confirmButtonText: 'OK',
                    });
                }
            } catch (error) {
                console.error('Gagal memproses baca semua:', error);
                window.alert('Baca semua tidak dapat disahkan. Semak panel sebelum mencuba lagi.');
            } finally {
                confirmingPanel = null;
                readAllInProgress = false;
                if (button) {
                    button.disabled = false;
                }
                form.removeAttribute('aria-busy');
                if (panel && !panel.contains(document.activeElement)) {
                    renderPendingPanel(panel);
                }
            }
        });
        window.portalReadAllConfirmationReady = true;
    }

    // Selaraskan paparan panel dengan keadaan butang untuk pembaca skrin.
    const setPanelOpen = (toggle, panel, open) => {
        panel.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        if (!open) {
            renderPendingPanel(panel);
        }
    };

    panels.forEach(([toggle, panel]) => {
        panel.addEventListener('focusout', (event) => {
            if (!panel.contains(event.relatedTarget)) {
                renderPendingPanel(panel);
            }
        });

        toggle.addEventListener('click', () => {
            const open = panel.hidden;
            panels.forEach(([otherToggle, otherPanel]) => {
                setPanelOpen(otherToggle, otherPanel, otherPanel === panel && open);
            });

            // Semak data ketika panel dibuka walaupun sambungan Reverb terputus.
            if (open) {
                refreshPanels?.();
            }
        });
    });

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Node)) {
            return;
        }

        panels.forEach(([toggle, panel]) => {
            if (!toggle.contains(event.target) && !panel.contains(event.target)) {
                setPanelOpen(toggle, panel, false);
            }
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !(event.target instanceof Node)) {
            return;
        }

        const openPanel = panels.find(([toggle, panel]) =>
            !panel.hidden && (toggle.contains(event.target) || panel.contains(event.target))
        );

        if (openPanel) {
            const [toggle, panel] = openPanel;
            event.preventDefault();
            setPanelOpen(toggle, panel, false);
            toggle.focus();
        }
    });
}
