export function initPortalNotifications(onNotificationUpdate, onAssetUpdate) {
    let refreshPanels;
    const pendingPanelMarkup = new WeakMap();
    const renderedPanelMarkup = new WeakMap();

    const renderPanel = (panel, html) => {
        pendingPanelMarkup.delete(panel);
        const items = panel.querySelector('[data-notification-items]') ?? panel;
        if (renderedPanelMarkup.get(panel) !== html && items.innerHTML !== html) {
            items.innerHTML = html;
        }
        renderedPanelMarkup.set(panel, html);
    };

    const updatePanel = (panel, html) => {
        if (!panel) {
            return;
        }

        // Mengganti HTML ketika pautan atau butang masih fokus akan memutuskan navigasi papan kekunci.
        if (!panel.hidden && panel.contains(document.activeElement)) {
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

        const setRefreshStatus = (message) => {
            statusMessages.forEach((status) => {
                if (status.textContent !== message) {
                    status.textContent = message;
                }
            });
        };

        refreshPanels = async () => {
            if (sessionExpired) {
                return;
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
                    return;
                }

                if (response.status === 401) {
                    sessionExpired = true;
                    window.clearInterval(refreshTimer);
                    setRefreshStatus('');
                    return;
                }

                if (!response.ok) {
                    throw new Error(`Permintaan notifikasi gagal: ${response.status}`);
                }

                const data = await response.json();
                // Akaun staf boleh menerima beberapa kemas kini sebelum respons pertama selesai.
                if (request.signal.aborted) {
                    return;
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
            } catch (error) {
                if (!request.signal.aborted && error.name !== 'AbortError') {
                    // Kekalkan kiraan terakhir hingga semakan sedia ada berjaya semula.
                    setRefreshStatus('Kiraan sementara. Kemas kini tergendala.');
                    console.error('Gagal memuat notifikasi dan notis:', error);
                }
            } finally {
                if (notificationRequest === request) {
                    notificationRequest = null;
                }
            }
        };

        if (staffId) {
            // Semak semula acara yang terlepas, tanpa membuat permintaan ketika tab tersembunyi.
            const refreshVisiblePage = () => {
                if (document.visibilityState === 'visible' && !notificationRequest) {
                    refreshPanels();
                }
            };
            refreshTimer = window.setInterval(refreshVisiblePage, 15000);
            document.addEventListener('visibilitychange', refreshVisiblePage);

            // Isyarat notis biasa hanya menyegarkan loceng dan panel; aduan baharu turut menyegarkan senarai.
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

    const renderPendingPanel = (panel) => {
        if (pendingPanelMarkup.has(panel)) {
            renderPanel(panel, pendingPanelMarkup.get(panel));
        }
    };

    // Pastikan keadaan visual dan keadaan untuk pembaca skrin sentiasa sepadan.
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
