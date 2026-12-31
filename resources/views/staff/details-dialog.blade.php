                            <dialog id="staff-detail-{{ $staff->Staff_ID }}" class="staff-dialog staff-detail-dialog" aria-labelledby="staff-detail-title-{{ $staff->Staff_ID }}">
                                <div class="staff-detail-heading">
                                    <div>
                                        <p>Maklumat staf</p>
                                        <h2 id="staff-detail-title-{{ $staff->Staff_ID }}">{{ $staff->Staff_Name }}</h2>
                                    </div>
                                    <button type="button" class="staff-detail-close" data-close-staff-detail aria-label="Tutup maklumat staf">×</button>
                                </div>
                                <dl class="staff-detail-grid">
                                    <div><dt>ID staf</dt><dd>{{ str_pad($staff->Staff_ID, 2, '0', STR_PAD_LEFT) }}</dd></div>
                                    <div><dt>Nama</dt><dd>{{ $staff->Staff_Name }}</dd></div>
                                    <div><dt>Jawatan</dt><dd>{{ $staff->Staff_Position ?: '—' }}</dd></div>
                                    <div><dt>Akses</dt><dd>{{ $staff->Staff_Role }}</dd></div>
                                    <div><dt>E-mel</dt><dd>{{ $staff->Email ?: '—' }}</dd></div>
                                    <div><dt>Telefon</dt><dd>{{ $staff->PhoneNo ?: '—' }}</dd></div>
                                    <div><dt>Status</dt><dd>{{ $staff->Staff_Status }}</dd></div>
                                </dl>
                                @if ($bolehUrus && ($bolehPadamStaf || $staff->Staff_Role !== \App\Models\StaffRole::PrimaryAdministrator->value))
                                    <div class="staff-detail-actions">
                                        <button type="button" class="urus-btn action-edit"
                                            data-id="{{ $staff->Staff_ID }}"
                                            data-name="{{ $staff->Staff_Name }}"
                                            data-position="{{ $staff->Staff_Position }}"
                                            data-role="{{ $staff->Staff_Role }}"
                                            data-own-account="{{ (int) $staff->Staff_ID === (int) session('Staff_ID') ? '1' : '0' }}"
                                            data-staff-version="{{ $staff->edit_version }}"
                                            data-email="{{ $staff->Email }}"
                                            data-phone="{{ $staff->PhoneNo }}"
                                            data-status="{{ $staff->Staff_Status }}"
                                            data-edit-staff>Kemaskini</button>
                                        @if ($bolehPadamStaf && (int) $staff->Staff_ID !== (int) session('Staff_ID'))
                                            {{-- Jika skrip alert gagal dimuat, pengesahan biasa masih melindungi tindakan padam. --}}
                                            <form method="POST" action="{{ route('staff.destroy', $staff->Staff_ID) }}" data-sweet-alert-staff-delete onsubmit="return window.staffDeleteConfirmationReady === true || confirm('Padam staf ini?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="urus-btn staff-delete action-delete">Padam</button>
                                            </form>
                                        @endif
                                    </div>
                                @endif
                            </dialog>
