<?php

// Urus akaun staf, hak akses pengurusan dan penghantaran notis.

namespace App\Http\Controllers;

use App\Events\StaffNotificationUpdated;
use App\Models\StaffRole;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class StaffController extends Controller
{
    private const NOTICE_SENT_COOKIE = 'staff_notice_sent';

    private const NOTICE_MAX_IMAGES = 4;

    // Kongsi had kandungan antara borang dan validasi pelayan.
    private const NOTICE_DESCRIPTION_MAX_LENGTH = 300;

    private const NOTICE_ATTACHMENT_MAX_KIB = 5120;

    private const STAFF_EDIT_FIELDS = [
        'Staff_ID', 'Staff_Name', 'Staff_Position', 'Staff_Role', 'Email', 'PhoneNo', 'Staff_Status',
    ];

    /* Jawatan kerja, lain daripada peranan akses sistem. */
    private const STAFF_POSITIONS = [
        'Ketua Unit Teknologi Maklumat',
        'Pegawai Teknologi Maklumat',
        'Penolong Pegawai Teknologi Maklumat',
        'Juruteknik Komputer',
    ];

    private const STAFF_STATUSES = ['Aktif', 'Tidak Aktif'];

    /** Senaraikan staf mengikut carian, susunan dan tindakan yang dibenarkan untuk peranan pengguna. */
    public function index(Request $request)
    {
        $staffId = session('Staff_ID');
        $searchQuery = $request->query('q');
        $carian = is_string($searchQuery) ? trim($searchQuery) : '';
        // Terima pilihan senarai yang disokong dan gunakan susunan asal sebagai lalai.
        $sortDirection = $request->query('sort') === 'desc' ? 'desc' : 'asc';
        $pageSizes = [10, 25, 50, 100];
        $requestedPageSize = filter_var($request->query('per_page'), FILTER_VALIDATE_INT);
        $pageSize = in_array($requestedPageSize, $pageSizes, true) ? $requestedPageSize : $pageSizes[0];
        // Papar mesej notis sekali sahaja selepas penghantaran berjaya.
        $noticeSentToStaff = $request->cookie(self::NOTICE_SENT_COOKIE);
        $noticeSuccess = ! $request->ajax()
            && $staffId !== null
            && is_string($noticeSentToStaff)
            && hash_equals((string) $staffId, $noticeSentToStaff);

        if (! $request->ajax() && $noticeSentToStaff !== null) {
            Cookie::queue(Cookie::forget(self::NOTICE_SENT_COOKIE));
        }

        $currentStaff = DB::table('staff')
            ->where('Staff_ID', $staffId)
            ->first();

        $staffName = $currentStaff->Staff_Name ?? session('Staff_Name');
        $bolehUrus = Gate::allows('manage-staff');
        $bolehPadamStaf = Gate::allows('delete-staff');
        $bolehHantarNotis = Gate::allows('send-notices');

        // Cari dan susun senarai staf untuk jadual.
        $staffQuery = DB::table('staff')->select(self::STAFF_EDIT_FIELDS);
        if ($bolehUrus) {
            $staffQuery->addSelect('Staff_Password');
        }

        if ($carian !== '') {
            $staffQuery->where(function ($query) use ($carian): void {
                $query->where('Staff_Name', 'like', "%{$carian}%")
                    ->orWhere('Staff_Position', 'like', "%{$carian}%")
                    ->orWhere('Staff_Role', 'like', "%{$carian}%")
                    ->orWhere('Email', 'like', "%{$carian}%")
                    ->orWhere('PhoneNo', 'like', "%{$carian}%")
                    ->orWhere('Staff_Status', 'like', "%{$carian}%")
                    ->orWhereRaw('CAST(Staff_ID AS CHAR) LIKE ?', ["%{$carian}%"]);
            });
        }

        $senaraiStaff = $staffQuery
            ->orderBy('Staff_ID', $sortDirection)
            ->paginate($pageSize)
            ->appends([
                'q' => $carian !== '' ? $carian : null,
                'sort' => $sortDirection !== 'asc' ? $sortDirection : null,
                'per_page' => $pageSize !== $pageSizes[0] ? $pageSize : null,
            ]);

        if ($bolehUrus) {
            foreach ($senaraiStaff as $staff) {
                $staff->edit_version = $this->staffEditVersion($staff);
                unset($staff->Staff_Password);
            }
        }

        // Staf aktif digunakan sebagai pilihan penerima notis.
        $staffAktif = DB::table('staff')
            ->select('Staff_ID', 'Staff_Name')
            ->where('Staff_Status', 'Aktif')
            ->orderBy('Staff_Name')
            ->get();
        // Tanpa carian, jumlah paginator sudah merangkumi semua staf.
        $jumlahStaff = $carian === '' ? $senaraiStaff->total() : DB::table('staff')->count();

        // Paparkan had proses PHP yang menerima permintaan tanpa menukar konfigurasi aplikasi lain.
        $phpUploadLimit = ini_parse_quantity((string) ini_get('upload_max_filesize'));
        $noticeFileLimit = self::NOTICE_ATTACHMENT_MAX_KIB * 1024;
        if ($phpUploadLimit > 0) {
            $noticeFileLimit = min($noticeFileLimit, $phpUploadLimit);
        }

        return view('staff.index', array_merge(
            NotificationController::forStaff($staffId),
            [
                'staffName' => $staffName,
                'staffRole' => $currentStaff->Staff_Role ?? '—',
                'bolehUrus' => $bolehUrus,
                'bolehPadamStaf' => $bolehPadamStaf,
                'jumlahStaff' => $jumlahStaff,
                'jawatanOptions' => self::STAFF_POSITIONS,
                'roleOptions' => $this->assignableRoles(),
                'statusOptions' => self::STAFF_STATUSES,
                'senaraiStaff' => $senaraiStaff,
                'sortDirection' => $sortDirection,
                'pageSizes' => $pageSizes,
                'staffAktif' => $staffAktif,
                'carian' => $carian,
                'bolehHantarNotis' => $bolehHantarNotis,
                'noticeSuccess' => $noticeSuccess,
                'noticeMaxImages' => self::NOTICE_MAX_IMAGES,
                'noticeDescriptionMaxLength' => self::NOTICE_DESCRIPTION_MAX_LENGTH,
                'noticeFileLimit' => $noticeFileLimit,
                'noticePostLimit' => ini_parse_quantity((string) ini_get('post_max_size')),
            ]
        ));
    }

    /** Sahkan maklumat dan peranan sebelum mendaftarkan akaun staf. */
    public function store(Request $request)
    {
        $this->authorizeStaffManagement();

        $data = $request->validate([
            'Staff_Name' => [
                'required', 'string', 'max:100',
                Rule::unique('staff', 'Staff_Name'),
            ],
            'Staff_Position' => ['required', Rule::in(self::STAFF_POSITIONS)],
            'Staff_Role' => ['sometimes', 'required', Rule::in($this->assignableRoles())],
            'Email' => [
                'required', 'email', 'max:80',
                Rule::unique('staff', 'Email'),
            ],
            'PhoneNo' => ['required', 'string', 'max:12'],
            'Staff_Status' => ['required', Rule::in(self::STAFF_STATUSES)],
            'Staff_Password' => ['required', 'string', 'min:8'],
        ], [
            'Staff_Password.min' => 'Kata laluan mesti sekurang-kurangnya 8 aksara.',
        ]);

        if ($this->phoneExists($data['PhoneNo'])) {
            return back()
                ->withErrors(['PhoneNo' => 'Nombor telefon ini sudah digunakan oleh staff lain.'])
                ->withInput($request->except('Staff_Password'));
        }
        try {
            DB::transaction(function () use ($data): void {
                $actorRole = $this->lockedStaffActorRole((int) session('Staff_ID'));
                $newRole = $data['Staff_Role'] ?? StaffRole::Staff->value;
                abort_unless($actorRole->canManage(), 403);
                abort_if($newRole === StaffRole::PrimaryAdministrator->value && $actorRole !== StaffRole::PrimaryAdministrator, 403);

                DB::table('staff')->insert([
                    'Staff_Name' => trim($data['Staff_Name']),
                    'Staff_Password' => Hash::make($data['Staff_Password']),
                    'Staff_Position' => $data['Staff_Position'],
                    'Staff_Role' => $newRole,
                    'Email' => trim($data['Email']),
                    'PhoneNo' => trim($data['PhoneNo']),
                    'Staff_Status' => $data['Staff_Status'],
                ]);
            });
        } catch (QueryException $exception) {
            if ($conflict = $this->staffContactConflict($request, $exception)) {
                return $conflict;
            }

            report($exception);

            return back()->withErrors([
                'staff' => 'Gagal, ralat berlaku semasa menambah staff.',
            ])->withInput($request->except('Staff_Password'));
        }

        return redirect()->route('staff.index')
            ->with('success', 'Akaun staf IT baru telah berjaya ditambah.')
            ->with('staff_created', true);
    }

    /** Kemas kini akaun selepas menyemak kebenaran, perubahan rekod dan pertindihan maklumat. */
    public function update(Request $request, int $staffId)
    {
        $this->authorizeStaffManagement();

        $staff = DB::table('staff')->where('Staff_ID', $staffId)->first();

        if (! $staff) {
            return back()->withErrors(['staff' => 'Staff tidak dijumpai.']);
        }

        abort_if($staff->Staff_Role === StaffRole::PrimaryAdministrator->value && Gate::denies('delete-staff'), 403);

        $data = $request->validate([
            'Staff_Name' => [
                'required', 'string', 'max:100',
                Rule::unique('staff', 'Staff_Name')->ignore($staffId, 'Staff_ID'),
            ],
            'Staff_Position' => ['nullable', Rule::in(self::STAFF_POSITIONS)],
            'Staff_Role' => ['sometimes', 'required', Rule::in($this->assignableRoles())],
            'Email' => [
                'required', 'email', 'max:80',
                Rule::unique('staff', 'Email')->ignore($staffId, 'Staff_ID'),
            ],
            'PhoneNo' => ['required', 'string', 'max:12'],
            'Staff_Status' => ['required', Rule::in(self::STAFF_STATUSES)],
            'Staff_Password' => ['nullable', 'string', 'min:8'],
            'staff_version' => ['required', 'string', 'size:64'],
        ], [
            'Staff_Password.min' => 'Kata laluan mesti sekurang-kurangnya 8 aksara.',
            'staff_version.*' => 'Maklumat borang staf tidak sah. Sila buka semula rekod staf.',
        ]);

        if ($staffId === (int) session('Staff_ID')
            && $data['Staff_Status'] !== 'Aktif') {
            return back()->withErrors([
                'Staff_Status' => 'Anda tidak boleh menyahaktifkan akaun sendiri.',
            ])->withInput($request->except('Staff_Password'));
        }

        if ($staffId === (int) session('Staff_ID') && isset($data['Staff_Role']) && $data['Staff_Role'] !== $staff->Staff_Role) {
            return back()->withErrors(['Staff_Role' => 'Anda tidak boleh menukar peranan akaun sendiri.'])->withInput($request->except('Staff_Password'));
        }

        if ($this->phoneExists($data['PhoneNo'], $staffId)) {
            return back()
                ->withErrors(['PhoneNo' => 'Nombor telefon ini sudah digunakan oleh staff lain.'])
                ->withInput($request->except('Staff_Password'));
        }

        $changes = [
            'Staff_Name' => trim($data['Staff_Name']),
            'Email' => trim($data['Email']),
            'PhoneNo' => trim($data['PhoneNo']),
            'Staff_Status' => $data['Staff_Status'],
        ];

        foreach (['Staff_Position', 'Staff_Role'] as $field) {
            if (array_key_exists($field, $data)) {
                $changes[$field] = $data[$field];
            }
        }

        if (! empty($data['Staff_Password'])) {
            $changes['Staff_Password'] = Hash::make($data['Staff_Password']);
        }

        try {
            DB::transaction(function () use ($staffId, $changes, $data): void {
                $actorRole = $this->lockedStaffActorRole($staffId);
                abort_unless($actorRole->canManage(), 403);
                $target = DB::table('staff')->where('Staff_ID', $staffId)->lockForUpdate()
                    ->first([...self::STAFF_EDIT_FIELDS, 'Staff_Password']);
                abort_if($target === null, 404);
                abort_if(
                    $actorRole !== StaffRole::PrimaryAdministrator && (
                        $target->Staff_Role === StaffRole::PrimaryAdministrator->value
                        || ($changes['Staff_Role'] ?? null) === StaffRole::PrimaryAdministrator->value
                    ),
                    403
                );

                // Semak versi selepas mengunci rekod supaya borang lama tidak menimpa simpanan terkini.
                if (! hash_equals($this->staffEditVersion($target), $data['staff_version'])) {
                    throw ValidationException::withMessages([
                        'staff_version' => 'Maklumat staf telah dikemas kini. Buka semula rekod dan semak maklumat terkini sebelum menyimpan.',
                    ]);
                }

                DB::table('staff')->where('Staff_ID', $staffId)->update($changes);
            });
        } catch (UniqueConstraintViolationException $exception) {
            return $this->staffContactConflict($request, $exception) ?? throw $exception;
        }

        return redirect()->route('staff.index')
            ->with('success', 'Kemaskini berjaya.');
    }

    /** Padam akaun yang layak selepas menyemak rekod berkaitan dan peranan staf. */
    public function destroy(int $staffId)
    {
        Gate::authorize('delete-staff');

        if ($staffId === (int) session('Staff_ID')) {
            return back()->withErrors([
                'staff' => 'Gagal, anda tidak boleh memadam akaun sendiri.',
            ]);
        }

        $staffExists = DB::table('staff')
            ->where('Staff_ID', $staffId)
            ->exists();

        if (! $staffExists) {
            return back()->withErrors(['staff' => 'Staff tidak dijumpai.']);
        }

        $hasMaintenanceHistory = DB::table('maintenance')
            ->where('Staff_ID', $staffId)
            ->exists();

        $hasAssetHistory = Schema::hasColumn('asset', 'Staff_ID')
            && DB::table('asset')->where('Staff_ID', $staffId)->exists();

        $hasNotificationHistory = DB::table('staff_notification')
            ->where('Staff_ID', $staffId)
            ->exists();

        $hasNoticeHistory = DB::table('staff_notice')
            ->where('Staff_ID', $staffId)
            ->exists();

        if (
            $hasMaintenanceHistory ||
            $hasAssetHistory ||
            $hasNotificationHistory ||
            $hasNoticeHistory
        ) {
            return back()->withErrors([
                'staff' => "Gagal, staf mempunyai rekod yang berkaitan dengan sistem. Sila tukar kepada status 'Tidak Aktif'.",
            ]);
        }

        try {
            $deleted = DB::transaction(function () use ($staffId): int {
                abort_unless($this->lockedStaffActorRole($staffId) === StaffRole::PrimaryAdministrator, 403);

                return DB::table('staff')->where('Staff_ID', $staffId)->delete();
            });
        } catch (QueryException $exception) {
            report($exception);

            return back()->withErrors([
                'staff' => "Staff mempunyai rekod berkaitan. Tukar status kepada 'Tidak Aktif'.",
            ]);
        }

        if (! $deleted) {
            return back()->withErrors(['staff' => 'Staff tidak dijumpai.']);
        }

        return redirect()->route('staff.index')
            ->with('success', 'Staf IT berjaya dipadam.')
            ->with('staff_deleted', true);
    }

    /** Simpan notis dan lampiran untuk semua staf aktif atau penerima yang dipilih. */
    public function sendNotice(Request $request): RedirectResponse
    {
        Gate::authorize('send-notices');

        try {
            $data = $request->validate([
                'Notice_name' => ['required', 'string', 'max:150'],
                'Notice_Description' => ['required', 'string', 'max:'.self::NOTICE_DESCRIPTION_MAX_LENGTH],
                'audience' => ['required', Rule::in(['all', 'selected'])],
                'staff_ids' => ['required_if:audience,selected', 'array', 'min:1'],
                'staff_ids.*' => ['required', 'integer', 'distinct', 'exists:staff,Staff_ID'],
                'images' => ['nullable', 'array', 'max:'.self::NOTICE_MAX_IMAGES],
                'images.*' => [
                    'image',
                    'mimes:jpg,jpeg,png',
                    'extensions:jpg,jpeg,png',
                    'max:'.self::NOTICE_ATTACHMENT_MAX_KIB,
                ],
                // Semak MIME daripada kandungan dan sambungan nama secara berasingan.
                'pdf' => ['nullable', 'bail', 'file', 'mimetypes:application/pdf', 'extensions:pdf', 'max:'.self::NOTICE_ATTACHMENT_MAX_KIB],
            ], [
                'Notice_Description.max' => 'Kandungan notis tidak boleh melebihi :max aksara.',
                'images.max' => 'Pilih maksimum '.self::NOTICE_MAX_IMAGES.' gambar untuk satu notis.',
                'images.*.uploaded' => 'Salah satu gambar gagal dimuat naik. Semak had saiz dan pilih gambar sekali lagi.',
                'pdf.file' => 'Pilih satu fail PDF sahaja.',
                'pdf.mimetypes' => 'Lampiran fail mestilah PDF yang sah.',
                'pdf.extensions' => 'Nama lampiran PDF mesti berakhir dengan .pdf.',
                'pdf.max' => 'Fail PDF melebihi had saiz yang dibenarkan.',
                'pdf.uploaded' => 'Fail PDF gagal dimuat naik. Semak had saiz dan pilih fail sekali lagi.',
            ]);
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            return $this->noticeFormError($request, $exception->errors());
        }

        if ($data['audience'] === 'all') {
            $staffIds = DB::table('staff')
                ->where('Staff_Status', 'Aktif')
                ->pluck('Staff_ID')
                ->all();
        } else {
            $staffIds = DB::table('staff')
                ->whereIn('Staff_ID', $data['staff_ids'])
                ->where('Staff_Status', 'Aktif')
                ->pluck('Staff_ID')
                ->all();

            if (count($staffIds) !== count($data['staff_ids'])) {
                return $this->noticeFormError($request, ['staff_ids' => 'Gagal, sila pilih staff yang hanya berstatus aktif sahaja.']);
            }
        }

        if (empty($staffIds)) {
            return $this->noticeFormError($request, ['audience' => 'Tiada staff aktif untuk menerima notis.']);
        }

        $noticeType = $data['audience'] === 'all' ? 'Semua staf' : 'Spesifik';
        // Gunakan storan peribadi dan pembersihan yang sama untuk semua lampiran.
        $uploads = $data['images'] ?? [];
        if (isset($data['pdf'])) {
            $uploads[] = $data['pdf'];
        }
        $storedAttachments = [];

        try {
            foreach ($uploads as $upload) {
                $path = $upload->store('notice-attachments', 'local');

                if ($path === false) {
                    throw new \RuntimeException('Gagal menyimpan lampiran notis.');
                }

                $storedAttachments[] = [
                    'path' => $path,
                    'original_name' => $upload->getClientOriginalName(),
                ];
            }

            DB::transaction(function () use (
                $data,
                $staffIds,
                $noticeType,
                $storedAttachments
            ): void {
                $noticeId = DB::table('notice')->insertGetId([
                    'Notice_name' => $data['Notice_name'],
                    'Notice_Description' => $data['Notice_Description'],
                    'Notice_type' => $noticeType,
                    'Notice_date' => now('Asia/Kuala_Lumpur')->toDateTimeString(),
                    'createdBy' => session('Staff_ID'),
                ]);

                $recipients = array_map(
                    static fn ($staffId): array => [
                        'Staff_ID' => $staffId,
                        'Notice_ID' => $noticeId,
                        'isRead' => 'Belum Dibaca',
                    ],
                    $staffIds
                );

                DB::table('staff_notice')->insert($recipients);

                if ($storedAttachments !== []) {
                    $attachments = array_map(
                        static fn (array $attachment): array => [
                            'Notice_ID' => $noticeId,
                            'path' => $attachment['path'],
                            'original_name' => $attachment['original_name'],
                            'created_at' => now(),
                            'updated_at' => now(),
                        ],
                        $storedAttachments
                    );

                    DB::table('notice_attachments')->insert($attachments);
                }
            });
        } catch (Throwable $exception) {
            report($exception);
            Storage::disk('local')->delete(
                array_column($storedAttachments, 'path')
            );

            return $this->noticeFormError($request, ['notice' => 'Notis atau lampiran gagal disimpan. Sila cuba lagi.']);
        }

        try {
            StaffNotificationUpdated::dispatch();
        } catch (Throwable $broadcastException) {
            logger()->warning('Kemas kini notis tidak dapat dihantar melalui Reverb.', [
                'exception' => $broadcastException,
            ]);
        }

        return redirect()->route('staff.index')
            ->withCookie(cookie(self::NOTICE_SENT_COOKIE, (string) session('Staff_ID'), 5));
    }

    /**
     * Buka semula borang notis dengan ralat dan input yang boleh dipulihkan.
     *
     * @param  array<string, string|list<string>>  $errors
     */
    private function noticeFormError(Request $request, array $errors): RedirectResponse
    {
        // Pemulihan borang menyimpan input yang boleh dipaparkan semula sahaja.
        $input = array_filter($request->only(['Notice_name', 'Notice_Description', 'audience']), 'is_string');
        $input['staff_ids'] = array_filter((array) $request->input('staff_ids'), 'is_scalar');

        return back()->withErrors($errors)->withInput($input)->with('reopen_notice', true);
    }

    /** Tolak tindakan pengurusan staf jika peranan semasa tiada kebenaran. */
    private function authorizeStaffManagement(): void
    {
        abort_unless(
            Gate::allows('manage-staff'),
            403,
            'Anda tidak dibenarkan mengurus maklumat staff.'
        );
    }

    /**
     * Senaraikan peranan yang boleh diberikan oleh pengguna semasa.
     *
     * @return list<string>
     */
    private function assignableRoles(): array
    {
        return Gate::allows('delete-staff')
            ? array_column(StaffRole::cases(), 'value')
            : [StaffRole::Administrator->value, StaffRole::Staff->value];
    }

    /** Kunci rekod staf terlibat sebelum menyemak semula peranan pengguna yang membuat perubahan. */
    private function lockedStaffActorRole(int $targetId): StaffRole
    {
        // Kunci pelaku dan sasaran mengikut ID supaya perubahan serentak tidak memintas semakan peranan.
        $actorId = (int) session('Staff_ID');
        $actor = DB::table('staff')->whereIn('Staff_ID', [$actorId, $targetId])
            ->orderBy('Staff_ID')->lockForUpdate()->get(['Staff_ID', 'Staff_Role', 'Staff_Status'])
            ->firstWhere('Staff_ID', $actorId);
        $role = StaffRole::tryFrom((string) ($actor->Staff_Role ?? ''));
        abort_unless($actor?->Staff_Status === 'Aktif' && $role !== null, 403);

        return $role;
    }

    /** Hasilkan penanda versi untuk mengesan borang staf yang sudah lapuk. */
    private function staffEditVersion(object $staff): string
    {
        $values = [];
        foreach ([...self::STAFF_EDIT_FIELDS, 'Staff_Password'] as $field) {
            $values[] = isset($staff->{$field}) ? (string) $staff->{$field} : null;
        }

        // Gunakan token bertandatangan supaya hash kata laluan kekal di pelayan.
        return hash_hmac('sha256', json_encode($values, JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    /** Tukar konflik e-mel atau telefon semasa simpan kepada ralat pada medan borang. */
    private function staffContactConflict(Request $request, QueryException $exception): ?RedirectResponse
    {
        if (! $exception instanceof UniqueConstraintViolationException) {
            return null;
        }

        // Petakan konflik selepas validasi awal kepada ralat medan yang sama pada borang.
        $errors = match (true) {
            $exception->index === 'staff_email_unique', $exception->columns === ['Email'] => [
                'Email' => __('validation.unique', ['attribute' => __('validation.attributes.Email')]),
            ],
            $exception->index === 'staff_phone_normalized_unique', $exception->columns === ['PhoneNoNormalized'] => [
                'PhoneNo' => 'Nombor telefon ini sudah digunakan oleh staff lain.',
            ],
            default => null,
        };

        return $errors === null
            ? null
            : back()->withErrors($errors)->withInput($request->except('Staff_Password'));
    }

    /** Semak nombor telefon tanpa mengira ruang atau sengkang, dengan pilihan mengecualikan akaun sendiri. */
    private function phoneExists(string $phone, ?int $ignoreStaffId = null): bool
    {
        $normalizedPhone = str_replace([' ', '-'], '', $phone);

        $query = DB::table('staff')
            ->whereRaw(
                "REPLACE(REPLACE(PhoneNo, ' ', ''), '-', '') = ?",
                [$normalizedPhone]
            );

        if ($ignoreStaffId !== null) {
            $query->where('Staff_ID', '<>', $ignoreStaffId);
        }

        return $query->exists();
    }
}
