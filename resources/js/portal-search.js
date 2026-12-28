// Kemas kini carian, penapis dan halaman senarai portal melalui permintaan AJAX serta isyarat Reverb.

// Bawa penapis semasa dan mulakan carian baharu dari halaman pertama.
function buildSearchUrl(form, origin) {
    const url = new URL(form.action, origin);
    new FormData(form).forEach((value, key) => {
        url.searchParams.set(key, value);
    });
    url.searchParams.delete('page');
    return url;
}

// Kemas kini halaman aset yang sedang dipaparkan tanpa membuka semula dialog.
function buildLiveRefreshUrl(address, resultsData) {
    const url = new URL(address);
    if (resultsData?.liveCategory) {
        url.searchParams.set('category', resultsData.liveCategory);
        if (resultsData.livePage) {
            url.searchParams.set('page', resultsData.livePage);
        }
        ['open_disposal', 'open_asset', 'goto_license', 'detail_tab'].forEach((key) => url.searchParams.delete(key));
    }
    return url;
}

// Pulihkan fokus hanya apabila penggantian hasil mengalihkannya ke badan halaman.
function restoreResultsFocus(results, pageSize, detailsControls, searchInput) {
    if (pageSize && document.activeElement === document.body) {
        pageSize.focus({ preventScroll: true });
    }
    if (detailsControls && document.activeElement === document.body) {
        const detailsButton = results.querySelector(
            `.complaint-details-toggle[aria-controls="${CSS.escape(detailsControls)}"]`
        );
        (detailsButton ?? searchInput)?.focus({ preventScroll: true });
    }
}

// Pasang kawalan senarai dan pulangkan fungsi untuk meminta kemas kini latar.
export function initPortalSearch(showSystemAlert, prepareLiveResults) {
    const asyncSearchLoaders = new Map();
    let refreshLiveSearch;

    const sources = [
        ...document.querySelectorAll('[data-auto-submit-search]'),
        ...document.querySelectorAll('[data-live-results]'),
    ];

    sources.forEach((form) => {
        const resultsOnly = form.hasAttribute?.('data-live-results');
        const searchInput = form.querySelector('[data-auto-submit-query]');
        const filters = form.querySelectorAll('[data-auto-submit-filter]');
        const searchStatus = form.dataset.searchStatusTarget
            ? document.getElementById(form.dataset.searchStatusTarget)
            : null;
        const showSearchLoadingSpinner = form.hasAttribute?.('data-search-loading') ?? false;
        const resultsContainer = resultsOnly
            ? form
            : document.getElementById(form.dataset.resultsTarget || 'assetResults');
        const summaryTarget = form.dataset.summaryTarget
            ? document.getElementById(form.dataset.summaryTarget)
            : null;
        const categoryTabs = document.querySelectorAll('[data-asset-category-tab]');
        let searchTimer;
        let activeSearch;
        let searchInFlight = false;
        let liveTimer;
        let liveRefreshPending = false;

        // Bawa carian semasa apabila staf bertukar kategori aset.
        const syncCategoryTabSearch = (search) => {
            const normalizedSearch = search.trim();

            categoryTabs.forEach((tab) => {
                const tabUrl = new URL(tab.href, window.location.origin);

                if (normalizedSearch) {
                    tabUrl.searchParams.set('q', normalizedSearch);
                } else {
                    tabUrl.searchParams.delete('q');
                }

                tab.href = `${tabUrl.pathname}${tabUrl.search}${tabUrl.hash}`;
            });
        };

        if (!resultsContainer) {
            console.error(new Error(`Hasil carian "${form.dataset.resultsTarget}" tidak ditemui.`));
            return;
        }

        const sortField = Array.from(filters).find((filter) => filter.name === 'sort');
        const isYearFilteredList = ['assetResults', 'complaintResults'].includes(resultsContainer.id);
        const yearField = isYearFilteredList
            ? Array.from(filters).find((filter) => filter.name === 'year')
            : undefined;
        const statusField = isYearFilteredList
            ? Array.from(filters).find((filter) => filter.name === 'status')
            : undefined;
        let appliedYear = yearField?.value;
        let appliedStatus = statusField?.value;
        let appliedSearch = isYearFilteredList ? searchInput?.value : undefined;
        // Cari pilihan saiz halaman dalam hasil semasa kerana elemen ini boleh diganti.
        const getPageSizeField = () => resultsContainer.querySelector?.('select[name="per_page"]');
        let appliedSort = sortField?.value;
        let appliedPageSize = getPageSizeField()?.value;

        // Semak sama ada kemas kini latar boleh dibuat tanpa mengganggu staf.
        const canRefreshLive = () => document.visibilityState === 'visible'
            && !form.contains(document.activeElement)
            && !resultsContainer.contains(document.activeElement)
            && !document.querySelector?.('dialog[open]')
            && !resultsContainer.querySelector('details[open], [data-pagination-jump]:not([hidden])');

        // Gabungkan isyarat Reverb dan tunggu hingga carian atau interaksi selesai.
        const scheduleLiveRefresh = () => {
            if (!liveRefreshPending || liveTimer || searchInFlight || searchTimer) {
                return;
            }

            liveTimer = window.setTimeout(() => {
                liveTimer = undefined;
                if (!searchInFlight && !searchTimer && canRefreshLive()) {
                    liveRefreshPending = false;
                    const url = buildLiveRefreshUrl(window.location.href, resultsContainer.dataset);
                    loadResults(url, true);
                }
            }, 350);
        };

        // Ambil senarai terkini, utamakan permintaan baharu dan kekalkan kawalan carian.
        const loadResults = async (targetUrl, background = false, correctedAssetPage = false) => {
            activeSearch?.abort();
            const request = new AbortController();
            activeSearch = request;
            searchInFlight = true;
            if (!background && searchStatus) {
                searchStatus.textContent = 'Memuatkan hasil carian...';
                if (showSearchLoadingSpinner) {
                    searchStatus.setAttribute('aria-busy', 'true');
                }
            }

            try {
                const response = await fetch(targetUrl, {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        // Bezakan bacaan latar daripada carian atau pagination yang dibuat oleh staf.
                        ...(background ? { 'X-Portal-Live-Refresh': '1' } : {}),
                    },
                    signal: request.signal,
                    ...(background ? { cache: 'no-store' } : {}),
                });

                if (!response.ok) {
                    throw new Error(`Carian gagal (${response.status}).`);
                }

                const responseDocument = new DOMParser().parseFromString(
                    await response.text(),
                    'text/html'
                );
                const updatedResults = responseDocument.getElementById(resultsContainer.id);
                const updatedSummary = summaryTarget
                    ? responseDocument.getElementById(summaryTarget.id)
                    : null;

                if (!updatedResults) {
                    throw new Error(`Senarai hasil carian "${resultsContainer.id}" tidak ditemui dalam respons.`);
                }

                if (summaryTarget && !updatedSummary) {
                    throw new Error(`Ringkasan carian "${summaryTarget.id}" tidak ditemui dalam respons.`);
                }

                if (request.signal.aborted) {
                    return;
                }

                // Tangguhkan kemas kini latar jika pengguna sedang menggunakan senarai.
                if (background && (searchTimer || !canRefreshLive())) {
                    liveRefreshPending = true;
                    return;
                }

                if (background && resultsContainer.id === 'assetResults') {
                    const page = Number(updatedResults.dataset?.livePage);
                    const lastPage = Number(updatedResults.dataset?.liveLastPage);
                    const hasValidPagination = Number.isSafeInteger(page) && page >= 1
                        && Number.isSafeInteger(lastPage) && lastPage >= 1;
                    if (correctedAssetPage && !hasValidPagination) {
                        return;
                    }
                    if (hasValidPagination && page > lastPage) {
                        // Cuba sekali sahaja dan kekalkan senarai lama sementara menunggu halaman yang sah.
                        if (!correctedAssetPage) {
                            const correctedUrl = new URL(targetUrl);
                            correctedUrl.searchParams.set('page', lastPage);
                            return loadResults(correctedUrl, true, true);
                        }
                        return;
                    }
                }

                const updatedYear = yearField
                    ? responseDocument.getElementById(yearField.id)
                    : null;
                if (yearField && (!updatedYear || !updatedYear.value)) {
                    throw new Error('Pilihan tahun tidak ditemui dalam respons.');
                }

                let detailsControls;
                if (!background && resultsContainer.id === 'complaintResults') {
                    // Simpan respons yang sudah diterima sehingga staf selesai membaca butiran aduan.
                    let dialog = resultsContainer.querySelector('.complaint-details-dialog[open]');
                    const waitedForDialog = Boolean(dialog);
                    while (dialog && !request.signal.aborted) {
                        await new Promise((resolve) => {
                            // Tamatkan penangguhan apabila dialog ditutup atau permintaan dibatalkan.
                            const finish = () => {
                                dialog.removeEventListener('close', finish);
                                request.signal.removeEventListener('abort', finish);
                                resolve();
                            };
                            dialog.addEventListener('close', finish, { once: true });
                            request.signal.addEventListener('abort', finish, { once: true });
                        });
                        dialog = resultsContainer.querySelector('.complaint-details-dialog[open]');
                    }
                    if (request.signal.aborted) return;

                    if (waitedForDialog && resultsContainer.contains(document.activeElement)) {
                        detailsControls = document.activeElement.closest('.complaint-details-toggle')?.getAttribute('aria-controls');
                    }
                }

                const serverMarkup = updatedResults.innerHTML;
                if (background) {
                    // Bandingkan label dalam paparan yang sama supaya Reverb tidak menggantikan senarai yang serupa.
                    prepareLiveResults?.(updatedResults);
                }
                if (updatedYear) {
                    if (yearField.innerHTML !== updatedYear.innerHTML) {
                        yearField.innerHTML = updatedYear.innerHTML;
                    }
                    appliedYear = updatedYear.value;
                    yearField.value = appliedYear;
                    if (resultsContainer.id === 'assetResults') {
                        yearField.dispatchEvent(new Event('asset-year-sync'));
                        categoryTabs.forEach((tab) => {
                            const tabUrl = new URL(tab.href, window.location.origin);
                            if (appliedYear === 'all') {
                                tabUrl.searchParams.delete('year');
                            } else {
                                tabUrl.searchParams.set('year', appliedYear);
                            }
                            tab.href = `${tabUrl.pathname}${tabUrl.search}${tabUrl.hash}`;
                        });
                    }
                }
                if (background || resultsContainer.id === 'assetResults') {
                    // Kiraan kategori dan tahun juga perlu berubah selepas penapisan biasa.
                    document.querySelectorAll('[data-live-search-value]').forEach((value) => {
                        const updatedValue = responseDocument.getElementById(value.id);
                        if (updatedValue) {
                            value.textContent = updatedValue.textContent;
                        }
                    });
                }
                if (!background || resultsContainer.innerHTML !== updatedResults.innerHTML) {
                    const pageSize = getPageSizeField();
                    const hadPageSizeFocus = !background && pageSize && document.activeElement === pageSize;
                    resultsContainer.innerHTML = serverMarkup;
                    restoreResultsFocus(resultsContainer, hadPageSizeFocus ? getPageSizeField() : null, detailsControls, searchInput);
                }
                if (resultsContainer.dataset?.livePage && updatedResults.dataset?.livePage) {
                    resultsContainer.dataset.livePage = updatedResults.dataset.livePage;
                }
                if (summaryTarget) {
                    summaryTarget.textContent = updatedSummary.textContent;
                }
                if (background) {
                    const yearChanged = updatedYear
                        && (targetUrl.searchParams.get('year') ?? 'all') !== appliedYear;
                    if (correctedAssetPage || yearChanged) {
                        const currentUrl = new URL(window.location.href);
                        if (correctedAssetPage) {
                            const page = updatedResults.dataset.livePage;
                            if (page === '1') {
                                currentUrl.searchParams.delete('page');
                            } else {
                                currentUrl.searchParams.set('page', page);
                            }
                        }
                        if (yearChanged) {
                            if (appliedYear === 'all') {
                                currentUrl.searchParams.delete('year');
                            } else {
                                currentUrl.searchParams.set('year', appliedYear);
                            }
                        }
                        window.history.replaceState(window.history.state, '', currentUrl);
                    }
                    return;
                }
                // Simpan tapisan yang benar-benar dipaparkan sebelum menerima perubahan seterusnya.
                if (sortField) {
                    const renderedSort = responseDocument.getElementById(form.id)?.querySelector?.('select[name="sort"]');
                    appliedSort = renderedSort?.value ?? targetUrl.searchParams.get('sort') ?? appliedSort;
                    sortField.value = appliedSort;
                }
                appliedPageSize = getPageSizeField()?.value;
                if (statusField) {
                    const renderedStatus = responseDocument.getElementById(form.id)?.querySelector?.('select[name="status"]');
                    appliedStatus = renderedStatus?.value ?? targetUrl.searchParams.get('status') ?? 'all';
                    statusField.value = appliedStatus;
                }
                if (isYearFilteredList && searchInput) {
                    const renderedSearch = responseDocument.getElementById(form.id)?.querySelector?.('[data-auto-submit-query]');
                    appliedSearch = renderedSearch?.value ?? targetUrl.searchParams.get('q') ?? '';
                }
                if (updatedYear && (targetUrl.searchParams.get('year') ?? 'all') !== appliedYear) {
                    if (appliedYear === 'all') {
                        targetUrl.searchParams.delete('year');
                    } else {
                        targetUrl.searchParams.set('year', appliedYear);
                    }
                }
                syncCategoryTabSearch(targetUrl.searchParams.get('q') || '');
                window.history.replaceState(window.history.state, '', targetUrl);
                if (searchStatus) {
                    searchStatus.textContent = '';
                }
            } catch (error) {
                if (activeSearch !== request || request.signal.aborted || error.name === 'AbortError') {
                    return;
                }

                // Gangguan kemas kini latar membiarkan senarai semasa tersedia.
                if (background) {
                    console.error('Senarai portal gagal dikemas kini:', error);
                    return;
                }

                // Kekalkan pilihan sepadan dengan hasil terakhir apabila permintaan semasa gagal.
                if (sortField) {
                    sortField.value = appliedSort;
                }
                if (statusField) {
                    statusField.value = appliedStatus;
                }
                if (yearField) {
                    yearField.value = appliedYear;
                    if (resultsContainer.id === 'assetResults') {
                        yearField.dispatchEvent(new Event('asset-year-sync'));
                    }
                }
                if (isYearFilteredList && searchInput
                    && searchInput.value === (targetUrl.searchParams.get('q') ?? '')) {
                    searchInput.value = appliedSearch;
                    syncCategoryTabSearch(appliedSearch);
                }
                const pageSize = getPageSizeField();
                if (pageSize && appliedPageSize !== undefined) {
                    pageSize.value = appliedPageSize;
                }

                if (searchStatus) {
                    searchStatus.textContent = '';
                }
                // Pulihkan teks sandaran hanya jika alert gagal dipaparkan.
                showSystemAlert({
                    icon: 'error',
                    title: 'Carian gagal',
                    text: 'Carian tidak dapat dikemas kini. Sila cuba lagi.',
                    confirmButtonText: 'OK',
                }).catch((alertError) => {
                    if (activeSearch === request && searchStatus) {
                        searchStatus.textContent = 'Carian tidak dapat dikemas kini. Sila cuba lagi.';
                    }
                    console.error('Alert carian gagal dipaparkan:', alertError);
                });
                console.error(error);
            } finally {
                if (activeSearch === request) {
                    if (showSearchLoadingSpinner && searchStatus) {
                        searchStatus.removeAttribute('aria-busy');
                    }
                    searchInFlight = false;
                    scheduleLiveRefresh();
                }
            }
        };

        if (resultsOnly || form.hasAttribute?.('data-live-search')) {
            // Tandakan senarai perlu disegarkan dan jadualkan kemas kini apabila sesuai.
            refreshLiveSearch = () => {
                liveRefreshPending = true;
                scheduleLiveRefresh();
            };

            // Cuba semula selepas interaksi tamat, termasuk dialog di luar senarai.
            document.addEventListener('visibilitychange', scheduleLiveRefresh);
            document.addEventListener('focusout', scheduleLiveRefresh);
            document.addEventListener('click', scheduleLiveRefresh);
            document.addEventListener('close', scheduleLiveRefresh, true);
            resultsContainer.addEventListener('toggle', scheduleLiveRefresh, true);
        }

        if (resultsOnly) {
            return;
        }

        asyncSearchLoaders.set(resultsContainer.id, loadResults);

        // Bina URL daripada borang dan mulakan carian atau penapisan dari halaman pertama.
        const submitSearch = () => {
            window.clearTimeout(searchTimer);
            searchTimer = undefined;
            const targetUrl = buildSearchUrl(form, window.location.origin);
            syncCategoryTabSearch(searchInput?.value || '');
            loadResults(targetUrl);
        };

        form.addEventListener('submit', (event) => {
            event.preventDefault();
            submitSearch();
        });

        if (searchInput) {
            searchInput.addEventListener('input', () => {
                syncCategoryTabSearch(searchInput.value);
                window.clearTimeout(searchTimer);
                searchTimer = window.setTimeout(submitSearch, 350);
            });

            searchInput.addEventListener('keydown', (event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    submitSearch();
                }
            });
        }

        filters.forEach((filter) => {
            filter.addEventListener('change', submitSearch);
        });
    });

    // Tutup pemilih halaman dan hentikan navigasi yang masih menunggu.
    const closePageJump = (form) => {
        window.clearTimeout(form.dataset.pageSearchTimer);
        form.hidden = true;
        const toggle = document.querySelector(`[aria-controls="${form.id}"]`);
        toggle?.setAttribute('aria-expanded', 'false');
        return toggle;
    };

    // Tukar halaman tanpa hilangkan carian yang sedang digunakan.
    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }

        const paginationToggle = event.target.closest('[data-pagination-toggle]');

        if (paginationToggle) {
            const jumpForm = document.getElementById(
                paginationToggle.getAttribute('aria-controls')
            );
            const shouldOpen = jumpForm?.hidden ?? false;

            document.querySelectorAll('[data-pagination-jump]').forEach(closePageJump);

            if (jumpForm && shouldOpen) {
                jumpForm.hidden = false;
                paginationToggle.setAttribute('aria-expanded', 'true');
                jumpForm.querySelector('input[name="page"]')?.focus();
            }

            return;
        }

        if (!event.target.closest('.record-pagination-jump')) {
            document.querySelectorAll('[data-pagination-jump]').forEach(closePageJump);
        }

        const paginationLink = event.target.closest('[data-async-results] .record-pagination-nav a');
        const resultsContainer = paginationLink?.closest('[data-async-results]');
        const loadResults = resultsContainer
            ? asyncSearchLoaders.get(resultsContainer.id)
            : null;

        // Biarkan pintasan pelayar membuka halaman dalam tab atau tetingkap lain.
        if (!paginationLink || !loadResults || event.defaultPrevented || event.button > 0
            || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }

        event.preventDefault();
        // Fungsi carian memerlukan objek URL untuk mengekalkan parameter carian.
        loadResults(new URL(paginationLink.href));
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && event.target instanceof Element) {
            const form = event.target.closest('[data-pagination-jump]');
            if (form && !form.hidden) {
                event.preventDefault();
                closePageJump(form)?.focus();
            }
        }
    });

    // Buka halaman yang dipilih sambil mengekalkan penapis semasa.
    const navigateToPage = (form, page) => {
        const targetUrl = new URL(form.dataset.pageUrl, window.location.origin);
        targetUrl.searchParams.set(form.dataset.pageName || 'page', String(page));

        const resultsContainer = form.closest('[data-async-results]');
        const loadResults = resultsContainer
            ? asyncSearchLoaders.get(resultsContainer.id)
            : null;

        if (loadResults) {
            loadResults(targetUrl);
            return;
        }

        // Biar Senarai Laporan bertukar halaman sambil mengekalkan posisi asal dan draf borang.
        if (form.id === 'report-page-jump-form' && !form.dispatchEvent(new CustomEvent('report:page-jump', {
            bubbles: true,
            cancelable: true,
            detail: { page },
        }))) {
            return;
        }

        window.location.assign(targetUrl);
    };

    document.addEventListener('input', (event) => {
        const pageInput = event.target;

        if (!(pageInput instanceof HTMLInputElement) || !pageInput.matches('[data-pagination-jump] input[name="page"]')) {
            return;
        }

        const form = pageInput.form;
        // Batalkan pertukaran halaman yang dijadualkan walaupun input baharu kosong atau tidak sah.
        window.clearTimeout(form.dataset.pageSearchTimer);

        const page = Number(pageInput.value);
        const minimumPage = Number(pageInput.min);
        const maximumPage = Number(pageInput.max);

        if (!Number.isInteger(page) || page < minimumPage || page > maximumPage) {
            return;
        }

        form.dataset.pageSearchTimer = window.setTimeout(() => {
            // Hasil carian boleh diganti sebelum pemasa ini tamat.
            if (form.isConnected && !form.hidden) {
                navigateToPage(form, page);
            }
        }, 350);
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement) || !form.matches('[data-pagination-jump]')) {
            return;
        }

        event.preventDefault();

        const pageInput = form.querySelector('input[name="page"]');
        if (!pageInput.reportValidity()) {
            return;
        }

        window.clearTimeout(form.dataset.pageSearchTimer);
        navigateToPage(form, Number(pageInput.value));
    });

    return refreshLiveSearch;
}
