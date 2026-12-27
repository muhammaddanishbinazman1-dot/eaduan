                            <dialog
                                id="{{ $assetDetailsDialogId }}"
                                class="staff-dialog asset-detail-dialog"
                                aria-labelledby="{{ $assetDetailsDialogId }}-title"
                                data-asset-id="{{ $asset->asset_ID }}"
                                @if (request()->query('open_asset') === $asset->asset_ID) data-open-on-load @endif
                            >
                                <div class="asset-detail-heading">
                                    <div>
                                        <p class="asset-detail-eyebrow dashboard-desktop-label">Maklumat {{ $isLicenseAsset ? 'lesen perisian' : ($category === 'network' ? 'rangkaian' : ($category === 'server' ? 'pelayan' : 'lengkap aset')) }}</p>
                                        <h2 id="{{ $assetDetailsDialogId }}-title">{{ $asset->asset_name }}</h2>
                                    </div>
                                    <button
                                        type="button"
                                        class="asset-detail-close"
                                        aria-label="Tutup maklumat aset"
                                        data-close-dialog="{{ $assetDetailsDialogId }}"
                                    >×</button>
                                </div>

                                {{-- Dropdown menggunakan panel tab desktop dan ID unik bagi setiap dialog aset. --}}
                                <label class="asset-mobile-filter">
                                    Bahagian maklumat
                                    <select id="{{ $assetDetailsDialogId }}-mobile-detail" data-asset-mobile-detail>
                                        <option value="asset" @selected($selectedDetailPage === 'asset')>Maklumat Aset</option>
                                        @if ($isLicenseAsset)
                                            <option value="license-history">Sejarah pembaharuan dan kos</option>
                                        @else
                                            <option value="complaint" @selected($selectedDetailPage === 'complaint') @disabled(! $hasSelectedComplaint)>Maklumat Aduan</option>
                                            <option value="maintenance" @disabled(! $asset->has_complaints)>Maklumat Penyelenggaraan</option>
                                            <option value="disposal" @selected($showDisposalOnLoad) @disabled(! $canViewDisposal)>Maklumat Pelupusan</option>
                                        @endif
                                    </select>
                                </label>

                                {{-- Tab ini membahagikan butiran aset mengikut kategori. --}}
                                <nav
                                    class="asset-detail-tabs"
                                    role="tablist"
                                    aria-label="Halaman maklumat aset"
                                    data-asset-detail-tabs
                                    data-selected-page="{{ $selectedDetailPage }}"
                                >
                                    <button
                                        type="button"
                                        role="tab"
                                        id="{{ $assetDetailsDialogId }}-asset-tab"
                                        aria-controls="{{ $assetDetailsDialogId }}-asset-page"
                                        aria-selected="{{ $selectedDetailPage === 'asset' ? 'true' : 'false' }}"
                                        tabindex="{{ $selectedDetailPage === 'asset' ? '0' : '-1' }}"
                                        data-asset-detail-tab="asset"
                                    >Maklumat aset</button>
                                    @if ($isLicenseAsset)
                                        <button
                                            type="button"
                                            role="tab"
                                            id="{{ $assetDetailsDialogId }}-license-history-tab"
                                            aria-controls="{{ $assetDetailsDialogId }}-license-history-page"
                                            aria-selected="false"
                                            tabindex="-1"
                                            data-asset-detail-tab="license-history"
                                        >Sejarah pembaharuan &amp; kos</button>
                                    @else
                                        <button
                                            type="button"
                                            role="tab"
                                            id="{{ $assetDetailsDialogId }}-complaint-tab"
                                            aria-controls="{{ $assetDetailsDialogId }}-complaint-page"
                                            aria-selected="{{ $selectedDetailPage === 'complaint' ? 'true' : 'false' }}"
                                            tabindex="{{ $selectedDetailPage === 'complaint' ? '0' : '-1' }}"
                                            data-asset-detail-tab="complaint"
                                            @disabled(! $hasSelectedComplaint)
                                        >Maklumat aduan</button>
                                        <button
                                            type="button"
                                            role="tab"
                                            id="{{ $assetDetailsDialogId }}-maintenance-tab"
                                            aria-controls="{{ $assetDetailsDialogId }}-maintenance-page"
                                            aria-selected="false"
                                            tabindex="-1"
                                            data-asset-detail-tab="maintenance"
                                            @disabled(! $asset->has_complaints)
                                        >Maklumat penyelenggaraan</button>
                                        {{-- Kekalkan kedudukan tab apabila kod aduan dipilih. --}}
                                        <button
                                            type="button"
                                            role="tab"
                                            id="{{ $assetDetailsDialogId }}-disposal-tab"
                                            @if ($canViewDisposal) aria-controls="{{ $assetDetailsDialogId }}-disposal-page" @endif
                                            aria-selected="{{ $showDisposalOnLoad ? 'true' : 'false' }}"
                                            tabindex="{{ $showDisposalOnLoad ? '0' : '-1' }}"
                                            data-asset-detail-tab="disposal"
                                            @disabled(! $canViewDisposal)
                                        >Maklumat Pelupusan</button>
                                    @endif
                                </nav>

                                {{-- Gunakan borang GET yang sama untuk memuatkan butiran aduan dalam dialog. --}}
                                @unless ($isLicenseAsset)
                                <section class="asset-detail-section asset-detail-complaint-filter">
                                    <h3>Kod aduan</h3>
                                    <form method="GET" action="{{ route('asset.index') }}" data-asset-detail-complaint-filter>
                                        <input type="hidden" name="category" value="{{ $category }}">
                                        <input type="hidden" name="open_asset" value="{{ $asset->asset_ID }}">
                                        <input type="hidden" name="page" value="{{ $assets->currentPage() }}">
                                        @foreach ($listOptions as $name => $value)
                                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                                        @endforeach
                                        @if ($statusFilter !== 'all')
                                            <input type="hidden" name="status" value="{{ $statusFilter }}">
                                        @endif
                                        @if ($search !== '')
                                            <input type="hidden" name="q" value="{{ $search }}">
                                        @endif
                                        @foreach ($complaintSelections as $selectedAssetId => $selectedComplaintId)
                                            <input type="hidden" name="complaint_id[{{ $selectedAssetId }}]" value="{{ $selectedComplaintId }}">
                                        @endforeach
                                        @foreach ($detailComplaintSelections as $selectedAssetId => $selectedComplaintId)
                                            @if ($selectedAssetId !== $asset->asset_ID)
                                                <input type="hidden" name="detail_complaint_id[{{ $selectedAssetId }}]" value="{{ $selectedComplaintId }}">
                                            @endif
                                        @endforeach
                                        <select
                                            id="detail_complaint_id_{{ $asset->asset_ID }}"
                                            name="detail_complaint_id[{{ $asset->asset_ID }}]"
                                            aria-label="Kod aduan untuk {{ $asset->asset_name }}"
                                            class="{{ $hasSelectedComplaint && $asset->detail_selected_complaint_status !== 'Selesai' ? 'complaint-code-open' : '' }}"
                                            onchange="this.form.requestSubmit()"
                                        >
                                            <option value="all" @selected($asset->detail_complaint_filter === 'all')>Umum</option>
                                            @foreach ($complaintOptionsByAsset->get($asset->asset_ID, collect()) as $complaintOption)
                                                @php
                                                    $complaintCode = 'AD-'.str_pad((string) $complaintOption->c_ID, 4, '0', STR_PAD_LEFT);
                                                    $isOpenComplaint = ($complaintOption->m_status ?? 'Baru') !== 'Selesai';
                                                @endphp
                                                {{-- Label mobile kekal boleh dibaca walaupun menu asli mengabaikan warna pilihan. --}}
                                                <option
                                                    value="{{ $complaintOption->c_ID }}"
                                                    @class(['complaint-code-open' => $isOpenComplaint])
                                                    @selected($asset->detail_complaint_filter === (string) $complaintOption->c_ID)
                                                    @if ($isOpenComplaint)
                                                        data-mobile-complaint-label="{{ $complaintCode }} · Belum selesai — {{ $complaintOption->c_title }}"
                                                    @endif
                                                >
                                                    {{ $complaintCode }} — {{ $complaintOption->c_title }}
                                                </option>
                                            @endforeach
                                        </select>
                                        @if (isset($detailComplaintPages[$asset->asset_ID]))
                                            @php($complaintPage = $detailComplaintPages[$asset->asset_ID])
                                            <div class="record-pagination-bar">
                                                <p class="record-pagination-summary">
                                                    Aduan {{ $complaintPage->firstItem() }} hingga {{ $complaintPage->lastItem() }} daripada {{ $complaintPage->total() }}
                                                </p>
                                                <nav class="record-pagination-nav" aria-label="Halaman kod aduan">
                                                    <button class="record-pagination-control" type="submit" name="detail_page" value="{{ $complaintPage->currentPage() - 1 }}" @disabled($complaintPage->onFirstPage()) aria-label="Halaman aduan sebelumnya">‹</button>
                                                    <button class="record-pagination-control" type="submit" name="detail_page" value="{{ $complaintPage->currentPage() + 1 }}" @disabled(! $complaintPage->hasMorePages()) aria-label="Halaman aduan seterusnya">›</button>
                                                </nav>
                                            </div>
                                        @endif
                                    </form>
                                </section>
                                @endunless

                                {{-- Maklumat asas aset dipaparkan dahulu jika tiada aduan dipilih. --}}
                                <section
                                    id="{{ $assetDetailsDialogId }}-asset-page"
                                    class="asset-detail-page"
                                    role="tabpanel"
                                    aria-labelledby="{{ $assetDetailsDialogId }}-asset-tab"
                                    data-asset-detail-panel="asset"
                                    @if ($selectedDetailPage !== 'asset') hidden @endif
                                >
                                    @if ($isLicenseAsset)
                                        <dl class="asset-detail-grid">
                                            <div class="dashboard-desktop-label"><dt>Bil.</dt><dd>{{ $assetRowNumber }}</dd></div>
                                            <div><dt>ID aset</dt><dd>{{ $asset->asset_ID }}</dd></div>
                                            <div><dt>ID lesen</dt><dd>{{ $asset->license_id ?? '—' }}</dd></div>
                                            <div class="dashboard-desktop-label"><dt>Nama lesen</dt><dd>{{ $asset->asset_name }}</dd></div>
                                            <div><dt>Nama pemilik aset</dt><dd>{{ $asset->asset_owner ?: '—' }}</dd></div>
                                            <div><dt>Unit bahagian</dt><dd>{{ $asset->asset_sub_unit ?: '—' }}</dd></div>
                                            <div>
                                                <dt>Status lesen</dt>
                                                <dd>@include('asset.status-badge', ['labelStatus' => $asset->license_status ?? 'Tiada status'])</dd>
                                            </div>
                                            <div><dt>Kos lesen semasa</dt><dd>{{ $asset->license_price !== null ? 'RM '.number_format((float) $asset->license_price, 2) : '—' }}</dd></div>
                                            <div><dt>Jumlah terkumpul bayaran langganan</dt><dd>RM {{ number_format((float) ($asset->amount_paid_total ?? 0), 2) }}</dd></div>
                                            <div><dt>Tarikh mula dilanggan</dt><dd>{{ $asset->tarikh_pasang ? \Carbon\Carbon::parse($asset->tarikh_pasang)->format('d/m/Y') : '—' }}</dd></div>
                                            <div><dt>Tarikh luput lesen</dt><dd>{{ $asset->expiration_date ? \Carbon\Carbon::parse($asset->expiration_date)->format('d/m/Y') : '—' }}</dd></div>
                                            <div><dt>Dimasukkan oleh</dt><dd>{{ $asset->Staff_Name ?? 'Staf tidak dijumpai' }}</dd></div>
                                        </dl>
                                    @else
                                    <dl class="asset-detail-grid">
                                        @if (! in_array($category, ['network', 'server'], true))
                                            <div class="dashboard-desktop-label"><dt>Bil.</dt><dd>{{ $assetRowNumber }}</dd></div>
                                        @endif
                                        <div><dt>ID aset</dt><dd>{{ $asset->asset_ID }}</dd></div>
                                        <div class="dashboard-desktop-label"><dt>Nama aset</dt><dd>{{ $asset->asset_name }}</dd></div>
                                        <div><dt>Nama pemilik aset</dt><dd>{{ $asset->asset_owner ?: '—' }}</dd></div>
                                        <div><dt>Unit bahagian</dt><dd>{{ $asset->asset_sub_unit ?: '—' }}</dd></div>
                                        {{-- Jenis umum hanya membezakan aset dalam kategori Aset Utama. --}}
                                        @if ($category === 'main')
                                            <div><dt>Jenis</dt><dd>{{ $asset->asset_type ?: '—' }}</dd></div>
                                            <div><dt>Jenama</dt><dd>{{ $asset->brand ?: '—' }}</dd></div>
                                        @endif
                                        <div><dt>Kos asal</dt><dd>{{ $asset->asset_cost !== null ? 'RM '.number_format((float) $asset->asset_cost, 2) : '—' }}</dd></div>
                                        @if ($category === 'network')
                                            <div><dt>ID rangkaian</dt><dd>{{ $asset->network_ID ?? '—' }}</dd></div>
                                            <div><dt>Alamat IP</dt><dd>{{ $asset->ip_address ?: '—' }}</dd></div>
                                            <div><dt>Jenis perkakasan</dt><dd>{{ $asset->hardware_type ?: '—' }}</dd></div>
                                            <div><dt>Jenama perkakasan/rangkaian</dt><dd>{{ $asset->brand ?: '—' }}</dd></div>
                                            <div><dt>Status perkakasan</dt><dd>{{ $asset->display_status ?? '—' }}</dd></div>
                                            <div><dt>Kos rangkaian</dt><dd>{{ ($asset->hardware_price ?? $asset->asset_cost) !== null ? 'RM '.number_format((float) ($asset->hardware_price ?? $asset->asset_cost), 2) : '—' }}</dd></div>
                                        @elseif ($category === 'server')
                                            <div><dt>ID pelayan</dt><dd>{{ $asset->server_ID ?? '—' }}</dd></div>
                                            <div><dt>Nama pelayan</dt><dd>{{ $asset->server_name ?: '—' }}</dd></div>
                                            <div><dt>Status pelayan</dt><dd>{{ $asset->display_status ?? '—' }}</dd></div>
                                            <div><dt>Sistem operasi</dt><dd>{{ $asset->server_os ?: '—' }}</dd></div>
                                            <div><dt>Prestasi pelayan</dt><dd>{{ $asset->server_performance ?: '—' }}</dd></div>
                                            <div><dt>Kemaskini terakhir</dt><dd>{{ $asset->last_update ? \Carbon\Carbon::parse($asset->last_update)->format('d/m/Y H:i') : '—' }}</dd></div>
                                        @endif
                                        @if (! $hasSelectedComplaint && ! in_array($category, ['network', 'server'], true))
                                            <div><dt>Status aset</dt><dd>{{ $asset->detail_display_status ?? '—' }}</dd></div>
                                        @endif
                                        <div><dt>Tarikh perolehan aset</dt><dd>{{ $asset->date_received ? \Carbon\Carbon::parse($asset->date_received)->format('d/m/Y') : '—' }}</dd></div>
                                        <div><dt>Dimasukkan oleh</dt><dd>{{ $asset->Staff_Name ?? 'Staf tidak dijumpai' }}</dd></div>
                                    </dl>
                                    @endif
                                </section>

                                {{-- Halaman ini memaparkan aduan dan kawalan statusnya untuk pengurus aset. --}}
                                @unless ($isLicenseAsset)
                                <section
                                    id="{{ $assetDetailsDialogId }}-complaint-page"
                                    class="asset-detail-page"
                                    role="tabpanel"
                                    aria-labelledby="{{ $assetDetailsDialogId }}-complaint-tab"
                                    data-asset-detail-panel="complaint"
                                    @if ($selectedDetailPage !== 'complaint') hidden @endif
                                >
                                    @if ($hasSelectedComplaint)
                                        <dl class="asset-detail-grid">
                                            <div><dt>Kod aduan</dt><dd>AD-{{ str_pad((string) $asset->detail_complaint_filter, 4, '0', STR_PAD_LEFT) }}</dd></div>
                                            <div><dt>Status aduan</dt><dd>{{ $asset->detail_selected_complaint_status ?? '—' }}</dd></div>
                                            @if (($asset->detail_selected_complaint_status ?? null) === 'Akan dijadualkan')
                                                <div><dt>Tarikh dijadualkan</dt><dd>{{ $asset->detail_scheduled_date ? \Carbon\Carbon::parse($asset->detail_scheduled_date)->format('d/m/Y') : 'Belum ditetapkan' }}</dd></div>
                                            @endif
                                            <div><dt>Tajuk aduan</dt><dd>{{ $asset->detail_selected_complaint_title ?: '—' }}</dd></div>
                                            <div><dt>Tarikh aduan diterima</dt><dd>{{ $asset->detail_selected_complaint_date ? \Carbon\Carbon::parse($asset->detail_selected_complaint_date)->format('d/m/Y H:i') : '—' }}</dd></div>
                                            <div><dt>Nama pengadu</dt><dd>{{ $asset->detail_selected_complaint_reporter ?: '—' }}</dd></div>
                                            <div><dt>Jabatan pengadu</dt><dd>{{ $asset->detail_selected_complaint_department ?: '—' }}</dd></div>
                                            <div><dt>Jawatan pengadu</dt><dd>{{ $asset->detail_selected_complaint_position ?: 'Belum direkodkan' }}</dd></div>
                                            <div><dt>Tarikh kerosakan</dt><dd>{{ $asset->detail_selected_complaint_damage_date ? \Carbon\Carbon::parse($asset->detail_selected_complaint_damage_date)->format('d/m/Y') : 'Belum direkodkan' }}</dd></div>
                                            <div class="asset-detail-description"><dt>Perihal aduan</dt><dd>{{ $asset->detail_selected_complaint_description ?: '—' }}</dd></div>
                                        </dl>

                                    @else
                                        <p>Pilih kod aduan untuk melihat maklumat pengadu.</p>
                                    @endif
                                </section>
                                @endunless

                                {{-- Kos, ulasan dan sejarah dibahagikan supaya mudah dicari. --}}
                                <section
                                    id="{{ $assetDetailsDialogId }}-{{ $isLicenseAsset ? 'license-history' : 'maintenance' }}-page"
                                    class="asset-detail-page"
                                    role="tabpanel"
                                    aria-labelledby="{{ $assetDetailsDialogId }}-{{ $isLicenseAsset ? 'license-history' : 'maintenance' }}-tab"
                                    data-asset-detail-panel="{{ $isLicenseAsset ? 'license-history' : 'maintenance' }}"
                                    @if ($selectedDetailPage !== ($isLicenseAsset ? 'license-history' : 'maintenance')) hidden @endif
                                >
                                    @if ($isLicenseAsset)
                                        <section class="asset-detail-section">
                                            <h3>Jumlah terkumpul bayaran langganan</h3>
                                            <p class="asset-license-total">RM {{ number_format((float) ($asset->amount_paid_total ?? 0), 2) }}</p>
                                        </section>
                                        <section class="asset-detail-section">
                                            <h3>Rekod sejarah pembaharuan</h3>
                                            @if ($renewalHistoryForAsset->isNotEmpty())
                                                <ol class="asset-detail-history">
                                                    @foreach ($renewalHistoryForAsset as $renewal)
                                                        <li>
                                                            <div>Tarikh pembaharuan: {{ \Carbon\Carbon::parse($renewal->renew_at)->format('d/m/Y H:i') }}</div>
                                                            <div>Amaun dibayar: {{ $renewal->amount_paid !== null ? 'RM '.number_format((float) $renewal->amount_paid, 2) : '—' }}</div>
                                                            {{-- Rekod lama tiada tarikh ini, jadi hanya dipaparkan jika ada. --}}
                                                            @if ($renewal->license_expiration_date !== null)
                                                                <div>Tarikh luput: {{ \Carbon\Carbon::parse($renewal->license_expiration_date)->format('d/m/Y') }}</div>
                                                            @endif
                                                        </li>
                                                    @endforeach
                                                </ol>
                                            @else
                                                <p>Tiada rekod pembaharuan setakat ini.</p>
                                            @endif
                                        </section>
                                    @else
                                    <dl class="asset-detail-grid asset-maintenance-summary">
                                        <div><dt>Jumlah kos penyelenggaraan</dt><dd>{{ $asset->detail_maintenance_cost !== null ? 'RM '.number_format((float) $asset->detail_maintenance_cost, 2) : '—' }}</dd></div>
                                        @if ($hasSelectedComplaint)
                                            <div><dt>Jumlah kos penyelenggaraan terdahulu</dt><dd>{{ $asset->detail_selected_previous_m_total !== null ? 'RM '.number_format((float) $asset->detail_selected_previous_m_total, 2) : '—' }}</dd></div>
                                            <div><dt>Anggaran kos penyelenggaraan</dt><dd>{{ $asset->detail_selected_estimated_m_cost !== null ? 'RM '.number_format((float) $asset->detail_selected_estimated_m_cost, 2) : 'Belum direkodkan' }}</dd></div>
                                            <div><dt>Tarikh dijadualkan</dt><dd>{{ $asset->detail_scheduled_date ? \Carbon\Carbon::parse($asset->detail_scheduled_date)->format('d/m/Y') : '—' }}</dd></div>
                                            <div><dt>Tarikh penyelenggaraan</dt><dd>{{ $asset->detail_maintenance_date ? \Carbon\Carbon::parse($asset->detail_maintenance_date)->format('d/m/Y') : '—' }}</dd></div>
                                        @endif
                                    </dl>

                                    @if ($hasSelectedComplaint)
                                        <section class="asset-detail-section">
                                            <h3>Ulasan dan Syor Staf</h3>
                                            @forelse ($maintenanceReviewsForDetails as $maintenanceRecord)
                                                <div class="asset-detail-review-item">
                                                    <p class="asset-detail-review">{{ $maintenanceRecord->staff_review }}</p>
                                                    <p class="asset-detail-meta">
                                                        AD-{{ str_pad((string) $maintenanceRecord->c_ID, 4, '0', STR_PAD_LEFT) }}
                                                        dicatat oleh: {{ $maintenanceRecord->staff_review_author ?? 'Staf #'.$maintenanceRecord->staff_review_by }}
                                                    </p>
                                                </div>
                                            @empty
                                                <p>Tiada ulasan staf untuk aduan dipilih setakat ini.</p>
                                            @endforelse
                                        </section>

                                        <section class="asset-detail-section">
                                            <h3>Rekod perkembangan dan sejarah</h3>
                                            @if ($historyForAsset->isNotEmpty())
                                                <ol class="asset-detail-history">
                                                    @foreach ($historyForAsset as $auditEvent)
                                                        <li>
                                                            @if ($auditEvent->change_type === null || in_array($auditEvent->change_type, ['status', 'status_and_details'], true))
                                                                <div>Status: {{ $auditEvent->status_from ?? '—' }} &rarr; {{ $auditEvent->status_to }}</div>
                                                            @endif
                                                            @if (in_array($auditEvent->change_type, ['details', 'status_and_details'], true))
                                                                <div>
                                                                    Tarikh penyelenggaraan:
                                                                    {{ $auditEvent->m_date_from ? \Carbon\Carbon::parse($auditEvent->m_date_from)->format('d/m/Y') : '—' }}
                                                                    &rarr;
                                                                    {{ $auditEvent->m_date_to ? \Carbon\Carbon::parse($auditEvent->m_date_to)->format('d/m/Y') : '—' }}
                                                                </div>
                                                                <div>
                                                                    Kos:
                                                                    {{ $auditEvent->m_cost_from !== null ? 'RM '.number_format((float) $auditEvent->m_cost_from, 2) : '—' }}
                                                                    &rarr;
                                                                    {{ $auditEvent->m_cost_to !== null ? 'RM '.number_format((float) $auditEvent->m_cost_to, 2) : '—' }}
                                                                </div>
                                                            @endif
                                                            <div>
                                                                Diubah pada {{ \Carbon\Carbon::parse($auditEvent->changed_at)->format('d/m/Y H:i') }}
                                                                oleh {{ $auditEvent->Staff_Name ?? 'Staf #'.$auditEvent->Staff_ID }}
                                                            </div>
                                                        </li>
                                                    @endforeach
                                                </ol>
                                            @else
                                                <p>Tiada rekod sejarah untuk aduan dipilih setakat ini.</p>
                                            @endif
                                        </section>
                                    @else
                                        <p class="asset-detail-section">
                                            Pilih kod aduan untuk melihat ulasan staf dan rekod perkembangan.
                                        </p>
                                    @endif
                                    @endif
                                </section>

                                @if ($canViewDisposal)
                                    {{-- Aset lama mungkin mempunyai status pelupusan tanpa rekod sebab. --}}
                                    <section
                                        id="{{ $assetDetailsDialogId }}-disposal-page"
                                        class="asset-detail-page"
                                        role="tabpanel"
                                        aria-labelledby="{{ $assetDetailsDialogId }}-disposal-tab"
                                        data-asset-detail-panel="disposal"
                                        @if (! $showDisposalOnLoad) hidden @endif
                                    >
                                        @if ($disposal)
                                            <dl class="asset-detail-grid">
                                                <div class="asset-detail-description"><dt>Sebab pelupusan</dt><dd>{{ $disposal->reason }}</dd></div>
                                                <div><dt>Tarikh direkodkan</dt><dd>{{ \Carbon\Carbon::parse($disposal->disposed_at)->format('d/m/Y H:i') }}</dd></div>
                                                <div><dt>Direkodkan oleh</dt><dd>{{ $disposal->disposed_by_name }}</dd></div>
                                            </dl>
                                        @else
                                            <p>Sebab pelupusan belum direkodkan untuk aset ini.</p>
                                        @endif
                                    </section>
                                @endif

                                @if ($bolehUrus)
                                    <div class="asset-detail-actions">
                                        @if ($isLicenseAsset)
                                            <button
                                                type="button"
                                                class="urus-btn"
                                                data-asset-id="{{ $asset->asset_ID }}"
                                                data-renew-url="{{ route('asset.license.renew', ['assetId' => '__ASSET_ID__']) }}"
                                                data-renewal-version="{{ $asset->license_renewal_version }}"
                                                data-expiration-date="{{ $asset->expiration_date }}"
                                            >Pembaharuan Lesen</button>
                                        @endif
                                        <button
                                            type="button"
                                            class="urus-btn"
                                            data-asset-id="{{ $asset->asset_ID }}"
                                            data-update-url="{{ route('asset.update', ['assetId' => '__ASSET_ID__']) }}"
                                            data-asset-version="{{ $asset->edit_version }}"
                                            data-asset-name="{{ $asset->asset_name }}"
                                            data-asset-category="{{ $asset->category_key }}"
                                            data-asset-type="{{ $asset->asset_type }}"
                                            data-brand="{{ $asset->brand }}"
                                            data-asset-owner="{{ $asset->asset_owner }}"
                                            data-asset-sub-unit="{{ $asset->asset_sub_unit }}"
                                            data-asset-cost="{{ $isLicenseAsset ? $asset->license_price : $asset->asset_cost }}"
                                            data-asset-status="{{ $isLicenseAsset ? $asset->license_status : $asset->detail_display_status }}"
                                            data-hardware-type="{{ $asset->hardware_type }}"
                                            data-hardware-status="{{ $asset->detail_display_status }}"
                                            data-ip-address="{{ $asset->ip_address }}"
                                            data-server-os="{{ $asset->server_os }}"
                                            data-server-performance="{{ $asset->server_performance }}"
                                            data-has-license="{{ $asset->license_id !== null ? '1' : '0' }}"
                                            data-expiration-date="{{ $asset->expiration_date }}"
                                            data-tarikh-pasang="{{ $asset->tarikh_pasang }}"
                                            data-date-received="{{ $asset->date_received }}"
                                            data-maintenance-date="{{ $asset->detail_maintenance_date }}"
                                            data-maintenance-cost="{{ $asset->detail_maintenance_cost }}"
                                            data-complaint-filter="{{ $asset->detail_complaint_filter }}"
                                            data-has-complaints="{{ $asset->has_complaints ? '1' : '0' }}"
                                            data-maintenance-records="{{ json_encode($maintenanceRecordOptionsByAsset->get($asset->asset_ID, collect())) }}"
                                            @if (isset($detailComplaintPages[$asset->asset_ID]) && ! $hasSelectedComplaint && $asset->asset_ID !== $editAssetId)
                                                data-edit-records-url="{{ route('asset.index', array_merge(request()->except(['detail_page', 'detail_tab', 'open_disposal']), ['open_asset' => $asset->asset_ID])) }}"
                                            @endif
                                        >Kemaskini</button>
                                        {{-- Kekalkan kedudukan Padam di sebelah Kemaskini untuk semua aset. --}}
                                        <form
                                            method="POST"
                                            action="{{ route('asset.destroy') }}"
                                            data-preserve-asset-position
                                            @if (in_array($category, ['main', 'network', 'server', 'license'], true))
                                                data-sweet-alert-delete
                                            @else
                                                onsubmit="return confirm('Padam seluruh maklumat aset ini?');"
                                            @endif
                                        >
                                            @csrf
                                            <input type="hidden" name="aksi" value="padam_aset">
                                            <input type="hidden" name="asset_ID" value="{{ $asset->asset_ID }}">
                                            <input type="hidden" name="return_category" value="{{ $category }}">
                                            <input type="hidden" name="return_q" value="{{ $search }}">
                                            <input type="hidden" name="return_status" value="{{ $statusFilter }}">
                                            <input type="hidden" name="return_page" value="{{ $assets->currentPage() }}">
                                            <input type="hidden" name="return_page_count" value="{{ $assets->count() }}">
                                            @foreach ($listOptions as $name => $value)
                                                <input type="hidden" name="return_{{ $name }}" value="{{ $value }}">
                                            @endforeach
                                            @include('asset.submit-button', ['label' => 'Padam', 'extraClass' => 'staff-delete'])
                                        </form>
                                    </div>
                                @endif
                            </dialog>
