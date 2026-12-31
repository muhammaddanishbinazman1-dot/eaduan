        <dialog id="noticeDialog" class="staff-dialog notice-dialog" aria-labelledby="noticeDialogTitle"
            @if (session('reopen_notice')) data-reopen @endif>
            <form method="POST" action="{{ route('staff.notice.send') }}" enctype="multipart/form-data"
                data-max-post-bytes="{{ $noticePostLimit }}">
                @csrf

                <h2 id="noticeDialogTitle">Hantar Notis</h2>
                {{-- Pelayar tidak boleh mengisi semula pilihan fail selepas ralat pelayan. --}}
                @if (session('reopen_notice'))
                    <p role="status">Jika anda melampirkan fail, pilih semula fail sebelum menghantar.</p>
                @endif

                <div class="notice-form-grid">
                    <div class="notice-form-message">
                        <label for="noticeTitle">Tajuk notis: <span class="asterisk-color" aria-hidden="true">*</span></label>
                        <input
                            id="noticeTitle"
                            name="Notice_name"
                            type="text"
                            maxlength="150"
                            value="{{ old('Notice_name') }}"
                            required
                        >

                        <label for="noticeDescription">Kandungan notis: <span class="asterisk-color" aria-hidden="true">*</span></label>
                        <textarea
                            id="noticeDescription"
                            name="Notice_Description"
                            maxlength="{{ $noticeDescriptionMaxLength }}"
                            aria-describedby="noticeDescriptionLimit"
                            required
                        >{{ old('Notice_Description') }}</textarea>
                        <p id="noticeDescriptionLimit">Maksimum {{ $noticeDescriptionMaxLength }} aksara.</p>
                    </div>

                    <div class="notice-form-attachments">
                        <label for="noticeImages">Lampiran gambar (pilihan):</label>
                        <input
                            id="noticeImages"
                            name="images[]"
                            type="file"
                            accept=".jpg,.jpeg,.png,image/jpeg,image/png"
                            aria-describedby="noticeImageLimits noticeImageCount noticeAttachmentError"
                            data-max-files="{{ $noticeMaxImages }}"
                            data-max-file-bytes="{{ $noticeFileLimit }}"
                            multiple
                        >
                        <p id="noticeImageLimits">Maksimum {{ $noticeMaxImages }} gambar JPG/PNG, {{ round($noticeFileLimit / 1048576, 2) }} MB setiap gambar.</p>
                        <p id="noticeImageCount" role="status" hidden></p>
                        <ul id="noticeImageList" class="notice-file-list" aria-label="Gambar yang dipilih" hidden></ul>

                        <label for="noticePdf">Lampiran fail PDF (pilihan):</label>
                        <input
                            id="noticePdf"
                            name="pdf"
                            type="file"
                            accept=".pdf,application/pdf"
                            aria-describedby="noticePdfLimits noticeAttachmentError{{ $noticePostLimit > 0 ? ' noticePostLimit' : '' }}"
                        >
                        <p id="noticePdfLimits">Satu fail PDF, maksimum {{ round($noticeFileLimit / 1048576, 2) }} MB.</p>
                        @if ($noticePostLimit > 0)
                            <p id="noticePostLimit">Jumlah saiz lampiran dan kandungan notis mesti di bawah {{ round($noticePostLimit / 1048576, 2) }} MB.</p>
                        @endif
                        <ul id="noticePdfList" class="notice-file-list" aria-label="PDF yang dipilih" hidden></ul>
                        <div id="noticeAttachmentError" class="notice-attachment-error" role="alert" hidden></div>
                    </div>

                    {{-- Label dan senarai penerima bergerak bersama ketika ruang menegak terhad. --}}
                    <div class="notice-form-recipients">
                        <label for="noticeAudience">Penerima:</label>
                        <select id="noticeAudience" name="audience" required data-desktop-picker>
                            <option value="all" @selected(old('audience', 'all') === 'all')>
                                Semua staf aktif
                            </option>
                            <option value="selected" @selected(old('audience') === 'selected')>
                                Pilih staf
                            </option>
                        </select>

                        <div id="noticeRecipients" hidden>
                            <label for="noticeStaffIds">Pilih staf penerima:</label>
                            <select id="noticeStaffIds" name="staff_ids[]" multiple size="6">
                                @foreach ($staffAktif as $staffOption)
                                    <option
                                        value="{{ $staffOption->Staff_ID }}"
                                        @selected(in_array(
                                            (string) $staffOption->Staff_ID,
                                            array_map('strval', (array) old('staff_ids', [])),
                                            true
                                        ))
                                    >
                                        {{ $staffOption->Staff_Name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                {{-- Ikon yang sama digunakan untuk membuang gambar dan PDF. --}}
                <template id="noticeAttachmentRemoveIcon">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 6h18M8 6V4h8v2"/>
                        <path d="M5 6l1 14a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-14"/>
                        <path d="M10 10v8M14 10v8"/>
                    </svg>
                </template>

                <div class="staff-dialog-actions">
                    <button
                        type="button"
                        class="urus-btn action-cancel"
                        onclick="document.getElementById('noticeDialog').close()"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        class="urus-btn"
                        data-notice-submit
                        data-submit-loading
                        data-loading-text="Sedang diproses..."
                    >Hantar</button>
                </div>
            </form>
        </dialog>
