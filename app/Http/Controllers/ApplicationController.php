<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\AuditLog;
use App\Models\FileRecord;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ApplicationController extends Controller
{
    private const CLEARANCE_LEVELS = [
        'Terbuka',
        'Terhad',
        'Sulit',
        'Rahsia',
        'Rahsia Besar',
    ];

    // ==========================================
    // CLEARANCE HELPERS
    // ==========================================

    private function getAllowedClearanceLevels(User $user): array
    {
        $level = array_search(
            $user->clearance_level,
            self::CLEARANCE_LEVELS,
            true
        );

        if ($level === false) {
            return [];
        }

        return array_slice(
            self::CLEARANCE_LEVELS,
            0,
            $level + 1
        );
    }

    private function canAccessFile(User $user, FileRecord $fail): bool
    {
        return in_array(
            $fail->peringkat_fail,
            $this->getAllowedClearanceLevels($user),
            true
        );
    }

    private function canAccessClearance(User $user, string $level): bool
    {
        return in_array(
            $level,
            $this->getAllowedClearanceLevels($user),
            true
        );
    }

    private function parentFileId(FileRecord $file): int
    {
        return (int) ($file->parent_file_id ?? $file->id);
    }

    private function noFailUntukJilid(?string $noFailInduk, int $jilidNo): ?string
    {
        $noFailInduk = trim((string) $noFailInduk);
        if ($noFailInduk === '') {
            return null;
        }

        if ($jilidNo === 1) {
            return preg_match('/\/1$/', $noFailInduk) ? $noFailInduk : $noFailInduk . '/1';
        }

        if (preg_match('/\/1$/', $noFailInduk)) {
            return preg_replace('/\/1$/', '/' . $jilidNo, $noFailInduk);
        }

        return $noFailInduk . '/' . $jilidNo;
    }

    private function isLatestJilid(FileRecord $file): bool
    {
        $parentId = $this->parentFileId($file);
        $latestJilid = FileRecord::where(function ($query) use ($parentId) {
            $query->where('id', $parentId)->orWhere('parent_file_id', $parentId);
        })->max('jilid_no');

        return (int) $file->jilid_no === (int) $latestJilid;
    }

private function assertFileCanBeUsed(FileRecord $file): FileRecord
{
    $root = FileRecord::whereKey($this->parentFileId($file))
        ->lockForUpdate()
        ->firstOrFail();

    // Only reject files that are closed, transferred or disposed.
    // Historical jilid are still valid records for module operations.
    if (!in_array($root->status_fail, ['Aktif', 'Tidak Aktif'], true)) {
        abort(422, 'Fail telah ditutup, dipindahkan atau dilupuskan dan tidak boleh digunakan semula.');
    }

    return $root;
}

    private function isRecordedBorrower(FileRecord $file, User $user): bool
    {
        if ($file->peminjam_id !== null) {
            return (int) $file->peminjam_id === (int) $user->id;
        }

        // Legacy records are accepted only when the stored name maps to one user.
        if (!$file->peminjam) {
            return false;
        }

        $matchingIds = User::where('name', $file->peminjam)->pluck('id');
        return $matchingIds->count() === 1 && (int) $matchingIds->first() === (int) $user->id;
    }

    private function touchParentActivity(FileRecord $file, $timestamp): void
    {
        FileRecord::whereKey($this->parentFileId($file))->update([
            'last_activity_at' => $timestamp,
        ]);
    }

    private function setParentLifecycle(FileRecord $file, string $status, $timestamp = null): void
    {
        $parentId = $this->parentFileId($file);
        $updates = ['status_fail' => $status];
        if ($timestamp !== null) {
            $updates['last_activity_at'] = $timestamp;
        }

        FileRecord::where(function ($query) use ($parentId) {
            $query->where('id', $parentId)->orWhere('parent_file_id', $parentId);
        })->update($updates);
    }

    private function recordFileAudit(FileRecord $file, User $actor, Application $application, string $action): void
    {
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'entity_type' => 'file',
            'entity_id' => $file->id,
            'description' => 'Permohonan ' . $application->jenis_permohonan .
                ' (' . $application->no_permohonan . ') ' .
                ($action === 'permohonan_diluluskan' ? 'diluluskan.' : 'ditolak.'),
        ]);
    }

    /**
     * Check whether a user can review an application.
     * This checks both the current file classification and
     * any new classification requested by the applicant.
     */
    private function canReviewApplication(
        User $user,
        Application $application
    ): bool {
        $maklumat = $application->maklumat_permohonan ?? [];

        // New file-opening application.
        if ($application->jenis_permohonan === 'pembukaan-fail') {
            $requestedLevel = $maklumat['peringkat_fail'] ?? null;

            return is_string($requestedLevel)
                && $this->canAccessClearance($user, $requestedLevel);
        }

        // All other application types must refer to an existing file.
        $fail = FileRecord::find($application->file_id);

        if (!$fail || !$this->canAccessFile($user, $fail)) {
            return false;
        }

        // Check a requested classification change as well.
        if ($application->jenis_permohonan === 'pengemaskinian-fail') {
            $changes = $maklumat['perubahan_diminta'] ?? [];

            if (array_key_exists('peringkat_fail', $changes)) {
                $requestedLevel = $changes['peringkat_fail'];

                if (
                    !is_string($requestedLevel)
                    || !$this->canAccessClearance($user, $requestedLevel)
                ) {
                    return false;
                }
            }
        }

        // Check a requested classification for a new jilid, if supplied.
        if ($application->jenis_permohonan === 'pembukaan-jilid') {
            if (array_key_exists('peringkat_fail', $maklumat)) {
                $requestedLevel = $maklumat['peringkat_fail'];

                if (
                    !is_string($requestedLevel)
                    || !$this->canAccessClearance($user, $requestedLevel)
                ) {
                    return false;
                }
            }
        }

        return true;
    }

    private function assertCanAccessFile(User $user, FileRecord $fail): void
    {
        if (!$this->canAccessFile($user, $fail)) {
            abort(403, 'Anda tidak mempunyai taraf keselamatan yang mencukupi untuk mengakses fail ini.');
        }
    }

    private function assertCanReviewApplication(
        User $user,
        Application $application
    ): void {
        if (!$this->canReviewApplication($user, $application)) {
            abort(403, 'Anda tidak mempunyai taraf keselamatan yang mencukupi untuk memproses permohonan ini.');
        }
    }


    // ==========================================
    // SUBMIT NEW FILE-OPENING APPLICATION
    // ==========================================

    public function store(Request $request)
    {
        $validated = $request->validate([
            'kategori_fail' => 'required|in:umum,peribadi',
            'maklumat_permohonan' => 'required|array',

            'maklumat_permohonan.tajuk_fail' => 'required|string|max:255',
            'maklumat_permohonan.deskripsi_fail' => 'required|string',
            'maklumat_permohonan.bahagian' => 'required|string',
            'maklumat_permohonan.peringkat_fail' => 'required|in:Terbuka,Terhad,Sulit,Rahsia,Rahsia Besar',
            'maklumat_permohonan.tarikh_permohonan' => 'required|date',
            'maklumat_permohonan.lokasi_penyimpanan' => 'required|string',
            'maklumat_permohonan.keterangan_lokasi' => 'nullable|string',
            'maklumat_permohonan.catatan' => 'nullable|string',

            'maklumat_permohonan.no_ic' => 'required_if:kategori_fail,peribadi|string|max:20',
            'maklumat_permohonan.maklumat_fail' => 'required_if:kategori_fail,peribadi|string',
            'maklumat_permohonan.jawatan' => 'required_if:kategori_fail,peribadi|string',

            'catatan_pemohon' => 'nullable|string',
        ]);

        $pemohon = $request->user();

        if (!$pemohon) {
            return response()->json([
                'message' => 'Pengguna belum disahkan.'
            ], 401);
        }

        $peringkatDiminta = $validated['maklumat_permohonan']['peringkat_fail'];

        if (!$this->canAccessClearance($pemohon, $peringkatDiminta)) {
            return response()->json([
                'message' => 'Anda tidak mempunyai taraf keselamatan yang mencukupi untuk memohon pembukaan fail pada peringkat ini.'
            ], 403);
        }

        $permohonan = DB::transaction(function () use ($validated, $pemohon) {
            $noPermohonan = 'EF-PD-' . now()->format('YmdHis')
                . '-' . strtoupper(substr(uniqid(), -5));

            return Application::create([
                'no_permohonan' => $noPermohonan,
                'pemohon_id' => $pemohon->id,
                'jenis_permohonan' => 'pembukaan-fail',
                'kategori_fail' => $validated['kategori_fail'],
                'file_id' => null,
                'volume_id' => null,
                'maklumat_permohonan' => $validated['maklumat_permohonan'],
                'status' => 'Menunggu Pengesahan',
                'catatan_pemohon' => $validated['catatan_pemohon'] ?? null,
                'submitted_at' => now(),
            ]);
        });

        return response()->json([
            'message' => 'Permohonan berjaya dihantar.',
            'data' => $permohonan,
        ], 201);
    }


    // ==========================================
    // SUBMIT NEW JILID APPLICATION
    // ==========================================

    public function storeJilid(Request $request)
    {
        $validated = $request->validate([
            'file_id' => 'required|integer|exists:files,id',
            'maklumat_permohonan' => 'required|array',
            'catatan_pemohon' => 'nullable|string|max:1000',
        ]);

        $pemohon = $request->user();

        $permohonan = DB::transaction(function () use ($validated, $pemohon) {
            $fail = FileRecord::whereKey($validated['file_id'])->lockForUpdate()->firstOrFail();
            $this->assertCanAccessFile($pemohon, $fail);
            $root = $this->assertFileCanBeUsed($fail);


            $parentId = $this->parentFileId($fail);
            $siblingIds = FileRecord::where(function ($query) use ($parentId) {
                $query->where('id', $parentId)->orWhere('parent_file_id', $parentId);
            })->pluck('id');

            $pendingExists = Application::whereIn('file_id', $siblingIds)
                ->where('jenis_permohonan', 'pembukaan-jilid')
                ->where('status', 'Menunggu Pengesahan')
                ->exists();

            if ($pendingExists) {
                abort(422, 'Permohonan jilid baharu bagi fail ini masih menunggu pengesahan.');
            }

            $maklumat = $validated['maklumat_permohonan'];
            if (array_key_exists('peringkat_fail', $maklumat) &&
                (!is_string($maklumat['peringkat_fail']) || !$this->canAccessClearance($pemohon, $maklumat['peringkat_fail']))) {
                abort(403, 'Anda tidak mempunyai taraf keselamatan yang mencukupi untuk memohon jilid pada peringkat ini.');
            }

            return Application::create([
                'no_permohonan' => 'EF-JB-' . now()->format('YmdHis') . '-' . strtoupper(substr(uniqid(), -5)),
                'pemohon_id' => $pemohon->id,
                'jenis_permohonan' => 'pembukaan-jilid',
                'kategori_fail' => $fail->kategori,
                'file_id' => $fail->id,
                'volume_id' => null,
                'maklumat_permohonan' => $maklumat,
                'status' => 'Menunggu Pengesahan',
                'catatan_pemohon' => $validated['catatan_pemohon'] ?? null,
                'submitted_at' => now(),
            ]);
        });

        return response()->json([
            'message' => 'Permohonan pembukaan jilid berjaya dihantar.',
            'data' => $permohonan,
        ], 201);
    }

    // ==========================================
    // SUBMIT FILE BORROWING APPLICATION
    // ==========================================

    public function storeBorrowing(Request $request)
    {
        $validated = $request->validate([
            'file_id' => 'required|integer|exists:files,id',
            'catatan_pemohon' => 'nullable|string',
        ]);

        $pemohon = $request->user();

        if (!$pemohon) {
            return response()->json([
                'message' => 'Pengguna belum disahkan.'
            ], 401);
        }

        $permohonan = DB::transaction(function () use (
            $validated,
            $pemohon
        ) {
            $fail = FileRecord::where('id', $validated['file_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertCanAccessFile($pemohon, $fail);
            $root = $this->assertFileCanBeUsed($fail);

            if ($fail->status_pinjaman !== 'Tersedia') {
                abort(422, 'Jilid ini sedang dipinjam dan tidak tersedia.');
            }

            $permohonanSediaAda = Application::where('file_id', $fail->id)
                ->where('jenis_permohonan', 'pinjaman-fail')
                ->where('status', 'Menunggu Pengesahan')
                ->exists();

            if ($permohonanSediaAda) {
                abort(422, 'Permohonan pinjaman bagi jilid ini masih menunggu pengesahan.');
            }

            $noPermohonan = 'EF-PJ-' . now()->format('YmdHis')
                . '-' . strtoupper(substr(uniqid(), -5));

            return Application::create([
                'no_permohonan' => $noPermohonan,
                'pemohon_id' => $pemohon->id,
                'jenis_permohonan' => 'pinjaman-fail',
                'kategori_fail' => $fail->kategori,
                'file_id' => $fail->id,
                'volume_id' => null,

                'maklumat_permohonan' => [
                    'no_fail' => $fail->no_fail,
                    'jilid_no' => $fail->jilid_no,
                    'tajuk' => $fail->tajuk,
                    'status_jilid_semasa' => $fail->status_jilid,
                ],

                'status' => 'Menunggu Pengesahan',
                'catatan_pemohon' => $validated['catatan_pemohon'] ?? null,
                'submitted_at' => now(),
            ]);
        });

        return response()->json([
            'message' => 'Permohonan pinjaman berjaya dihantar.',
            'data' => $permohonan,
        ], 201);
    }


    // ==========================================
    // SUBMIT FILE CLOSURE APPLICATION
    // ==========================================

    public function storeClosure(Request $request)
    {
        $validated = $request->validate([
            'file_id' => 'required|integer|exists:files,id',
            'catatan_pemohon' => 'nullable|string|max:1000',
        ]);

        $pemohon = $request->user();

        if (!$pemohon) {
            return response()->json([
                'message' => 'Pengguna belum disahkan.'
            ], 401);
        }

        $permohonan = DB::transaction(function () use (
            $validated,
            $pemohon
        ) {
            $fail = FileRecord::where('id', $validated['file_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertCanAccessFile($pemohon, $fail);
            $root = $this->assertFileCanBeUsed($fail);

            if ($fail->status_pinjaman !== 'Tersedia') {
                abort(422, 'Jilid yang sedang dipinjam tidak boleh ditutup. Sila sahkan pemulangan terlebih dahulu.');
            }

            $siblingIds = FileRecord::where(function ($query) use ($root) {
                $query->where('id', $root->id)->orWhere('parent_file_id', $root->id);
            })->pluck('id');
            $permohonanSediaAda = Application::whereIn('file_id', $siblingIds)
                ->where('jenis_permohonan', 'penutupan-fail')
                ->where('status', 'Menunggu Pengesahan')
                ->exists();

            if ($permohonanSediaAda) {
                abort(422, 'Permohonan penutupan bagi jilid ini masih menunggu pengesahan.');
            }

            $noPermohonan = 'EF-PT-' . now()->format('YmdHis')
                . '-' . strtoupper(substr(uniqid(), -5));

            return Application::create([
                'no_permohonan' => $noPermohonan,
                'pemohon_id' => $pemohon->id,
                'jenis_permohonan' => 'penutupan-fail',
                'kategori_fail' => $fail->kategori,
                'file_id' => $fail->id,
                'volume_id' => null,

                'maklumat_permohonan' => [
                    'no_fail' => $fail->no_fail,
                    'jilid_no' => $fail->jilid_no,
                    'tajuk' => $fail->tajuk,
                    'status_jilid_semasa' => $fail->status_jilid,
                ],

                'status' => 'Menunggu Pengesahan',
                'catatan_pemohon' => $validated['catatan_pemohon'] ?? null,
                'submitted_at' => now(),
            ]);
        });

        return response()->json([
            'message' => 'Permohonan penutupan fail berjaya dihantar.',
            'data' => $permohonan,
        ], 201);
    }


    // ==========================================
    // SUBMIT FILE UPDATE APPLICATION
    // ==========================================

    public function storeUpdate(Request $request)
    {
        $validated = $request->validate([
            'file_id' => 'required|integer|exists:files,id',

            'tajuk' => 'sometimes|required|string|max:255',
            'deskripsi' => 'sometimes|nullable|string|max:2000',
            'peringkat_fail' => 'sometimes|required|in:Terbuka,Terhad,Sulit,Rahsia,Rahsia Besar',
            'lokasi' => 'sometimes|required|string|max:255',
            'keterangan_lokasi' => 'sometimes|nullable|string|max:1000',
            'catatan' => 'sometimes|nullable|string|max:1000',

            'catatan_pemohon' => 'nullable|string|max:1000',
        ]);

        $fieldsToUpdate = [
            'tajuk',
            'deskripsi',
            'peringkat_fail',
            'lokasi',
            'keterangan_lokasi',
            'catatan',
        ];

        $changes = array_intersect_key(
            $validated,
            array_flip($fieldsToUpdate)
        );

        if (empty($changes)) {
            return response()->json([
                'message' => 'Sila masukkan sekurang-kurangnya satu maklumat untuk dikemaskini.'
            ], 422);
        }

        $pemohon = $request->user();

        if (!$pemohon) {
            return response()->json([
                'message' => 'Pengguna belum disahkan.'
            ], 401);
        }

        if (
            isset($changes['peringkat_fail'])
            && !$this->canAccessClearance($pemohon, $changes['peringkat_fail'])
        ) {
            return response()->json([
                'message' => 'Anda tidak mempunyai taraf keselamatan yang mencukupi untuk memohon perubahan peringkat fail ini.'
            ], 403);
        }

        $permohonan = DB::transaction(function () use (
            $validated,
            $changes,
            $pemohon
        ) {
            $fail = FileRecord::where('id', $validated['file_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertCanAccessFile($pemohon, $fail);
            $root = $this->assertFileCanBeUsed($fail);

            $permohonanSediaAda = Application::where('file_id', $fail->id)
                ->where('jenis_permohonan', 'pengemaskinian-fail')
                ->where('status', 'Menunggu Pengesahan')
                ->exists();

            if ($permohonanSediaAda) {
                abort(422, 'Permohonan pengemaskinian bagi jilid ini masih menunggu pengesahan.');
            }

            $noPermohonan = 'EF-PK-' . now()->format('YmdHis')
                . '-' . strtoupper(substr(uniqid(), -5));

            return Application::create([
                'no_permohonan' => $noPermohonan,
                'pemohon_id' => $pemohon->id,
                'jenis_permohonan' => 'pengemaskinian-fail',
                'kategori_fail' => $fail->kategori,
                'file_id' => $fail->id,
                'volume_id' => null,

                'maklumat_permohonan' => [
                    'no_fail' => $fail->no_fail,
                    'jilid_no' => $fail->jilid_no,
                    'tajuk' => $fail->tajuk,
                    'nilai_semasa' => [
                        'tajuk' => $fail->tajuk,
                        'deskripsi' => $fail->deskripsi,
                        'peringkat_fail' => $fail->peringkat_fail,
                        'lokasi' => $fail->lokasi,
                        'keterangan_lokasi' => $fail->keterangan_lokasi,
                        'catatan' => $fail->catatan,
                    ],
                    'perubahan_diminta' => $changes,
                ],

                'status' => 'Menunggu Pengesahan',
                'catatan_pemohon' => $validated['catatan_pemohon'] ?? null,
                'submitted_at' => now(),
            ]);
        });

        return response()->json([
            'message' => 'Permohonan pengemaskinian fail berjaya dihantar.',
            'data' => $permohonan,
        ], 201);
    }


    // ==========================================
    // SUBMIT FILE RETURN APPLICATION
    // ==========================================

    public function storeReturn(Request $request)
    {
        $validated = $request->validate([
            'file_id' => 'required|integer|exists:files,id',
            'tarikh_pemulangan' => 'nullable|date',
            'catatan_pemohon' => 'nullable|string|max:1000',
        ]);

        $pemohon = $request->user();

        $permohonan = DB::transaction(function () use ($validated, $pemohon) {
            $fail = FileRecord::where('id', $validated['file_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertCanAccessFile($pemohon, $fail);

            if ($fail->status_pinjaman !== 'Dipinjam') {
                abort(422, 'Jilid ini tidak berstatus Dipinjam.');
            }

            // Only the user recorded as the current borrower may request its return.
            if (!$this->isRecordedBorrower($fail, $pemohon)) {
                abort(403, 'Hanya peminjam yang direkodkan boleh menghantar permohonan pemulangan ini.');
            }

            $sediaAda = Application::where('file_id', $fail->id)
                ->where('jenis_permohonan', 'pemulangan-fail')
                ->where('status', 'Menunggu Pengesahan')
                ->exists();

            if ($sediaAda) {
                abort(422, 'Permohonan pemulangan bagi jilid ini masih menunggu pengesahan.');
            }

            $noPermohonan = 'EF-PUL-' . now()->format('YmdHis')
                . '-' . strtoupper(substr(uniqid(), -5));

            return Application::create([
                'no_permohonan' => $noPermohonan,
                'pemohon_id' => $pemohon->id,
                'jenis_permohonan' => 'pemulangan-fail',
                'kategori_fail' => $fail->kategori,
                'file_id' => $fail->id,
                'volume_id' => null,
                'maklumat_permohonan' => [
                    'no_fail' => $fail->no_fail,
                    'jilid_no' => $fail->jilid_no,
                    'tajuk' => $fail->tajuk,
                    'peminjam' => $fail->peminjam,
                    'tarikh_pemulangan' => $validated['tarikh_pemulangan'] ?? null,
                ],
                'status' => 'Menunggu Pengesahan',
                'catatan_pemohon' => $validated['catatan_pemohon'] ?? null,
                'submitted_at' => now(),
            ]);
        });

        return response()->json([
            'message' => 'Permohonan pemulangan berjaya dihantar.',
            'data' => $permohonan,
        ], 201);
    }


    // ==========================================
    // SUBMIT FILE TRANSFER (PEMINDAHAN) APPLICATION
    // ==========================================

    public function storeTransfer(Request $request)
    {
        $validated = $request->validate([
            'file_id' => 'required|integer|exists:files,id',
            'lokasi_baharu' => 'required|string|max:255',
            'status_rekod' => 'nullable|string|max:50',
            'tarikh_tindakan_akhir' => 'nullable|date',
            'sebab_pemindahan' => 'required|string|max:255',
            'catatan' => 'nullable|string|max:1000',
            'catatan_pemohon' => 'nullable|string|max:1000',
        ]);

        $pemohon = $request->user();

        $permohonan = DB::transaction(function () use ($validated, $pemohon) {
            $fail = FileRecord::where('id', $validated['file_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertCanAccessFile($pemohon, $fail);
            $root = $this->assertFileCanBeUsed($fail);
           
            if ($fail->status_pinjaman !== 'Tersedia') {
                abort(422, 'Jilid yang sedang dipinjam tidak boleh dipindahkan.');
            }

            $siblingIds = FileRecord::where(function ($query) use ($root) {
                $query->where('id', $root->id)->orWhere('parent_file_id', $root->id);
            })->pluck('id');
            $sediaAda = Application::whereIn('file_id', $siblingIds)
                ->where('jenis_permohonan', 'pemindahan-fail')
                ->where('status', 'Menunggu Pengesahan')
                ->exists();

            if ($sediaAda) {
                abort(422, 'Permohonan pemindahan bagi jilid ini masih menunggu pengesahan.');
            }

            $noPermohonan = 'EF-PM-' . now()->format('YmdHis')
                . '-' . strtoupper(substr(uniqid(), -5));

            return Application::create([
                'no_permohonan' => $noPermohonan,
                'pemohon_id' => $pemohon->id,
                'jenis_permohonan' => 'pemindahan-fail',
                'kategori_fail' => $fail->kategori,
                'file_id' => $fail->id,
                'volume_id' => null,
                'maklumat_permohonan' => [
                    'no_fail' => $fail->no_fail,
                    'jilid_no' => $fail->jilid_no,
                    'tajuk' => $fail->tajuk,
                    'lokasi_asal' => $fail->lokasi,
                    'lokasi_baharu' => $validated['lokasi_baharu'],
                    'status_rekod' => $validated['status_rekod'] ?? null,
                    'tarikh_tindakan_akhir' => $validated['tarikh_tindakan_akhir'] ?? null,
                    'sebab_pemindahan' => $validated['sebab_pemindahan'],
                    'catatan' => $validated['catatan'] ?? null,
                ],
                'status' => 'Menunggu Pengesahan',
                'catatan_pemohon' => $validated['catatan_pemohon'] ?? null,
                'submitted_at' => now(),
            ]);
        });

        return response()->json([
            'message' => 'Permohonan pemindahan berjaya dihantar.',
            'data' => $permohonan,
        ], 201);
    }


    // ==========================================
    // ALL APPLICATIONS (PENTADBIR ONLY + CLEARANCE CHECK)
    // Used for the approval history and counters.
    // ==========================================

    public function allApplications(Request $request)
    {
        $admin = $request->user();

        if ($admin->role !== 'Pentadbir') {
            return response()->json([
                'message' => 'Anda tidak mempunyai kebenaran untuk mengakses permohonan ini.'
            ], 403);
        }

        $applications = Application::with(['pemohon', 'pelulus', 'file'])
            ->latest()
            ->get()
            ->filter(fn ($application) => $this->canReviewApplication($admin, $application))
            ->values();

        return response()->json(['data' => $applications]);
    }


    // ==========================================
    // RETRIEVE USER APPLICATIONS
    // ==========================================

    public function myApplications(Request $request)
    {
        $allowedLevels = $this->getAllowedClearanceLevels($request->user());
        $applications = Application::with([
                'pemohon',
                'pelulus',
                'file' => function ($query) use ($allowedLevels) {
                    $query->whereIn('peringkat_fail', $allowedLevels);
                },
            ])
            ->where('pemohon_id', $request->user()->id)
            ->where(function ($query) use ($allowedLevels) {
                $query->whereHas('file', function ($fileQuery) use ($allowedLevels) {
                    $fileQuery->whereIn('peringkat_fail', $allowedLevels);
                })->orWhere(function ($openingQuery) use ($allowedLevels) {
                    $openingQuery->whereNull('file_id')
                        ->where('jenis_permohonan', 'pembukaan-fail')
                        ->whereIn('maklumat_permohonan->peringkat_fail', $allowedLevels);
                });
            })
            ->latest()
            ->paginate(10);

        return response()->json($applications);
    }


    // ==========================================
    // RETRIEVE PENDING APPLICATIONS
    // PENTADBIR ONLY + CLEARANCE CHECK
    // ==========================================

    public function pendingApplications(Request $request)
    {
        $admin = $request->user();

        if ($admin->role !== 'Pentadbir') {
            return response()->json([
                'message' => 'Anda tidak mempunyai kebenaran untuk mengakses permohonan ini.'
            ], 403);
        }

        $allApplications = Application::with(['pemohon', 'pelulus', 'file'])
            ->where('status', 'Menunggu Pengesahan')
            ->latest()
            ->get()
            ->filter(function ($application) use ($admin) {
                return $this->canReviewApplication($admin, $application);
            })
            ->values();

        $perPage = 10;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();

        $currentItems = $allApplications
            ->forPage($currentPage, $perPage)
            ->values();

        $applications = new LengthAwarePaginator(
            $currentItems,
            $allApplications->count(),
            $perPage,
            $currentPage,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        return response()->json($applications);
    }



    // ==========================================
    // RETRIEVE APPROVAL HISTORY
    // PENTADBIR ONLY + CLEARANCE CHECK
    // ==========================================

    public function historyApplications(Request $request)
    {
        $admin = $request->user();

        if ($admin->role !== 'Pentadbir') {
            return response()->json([
                'message' => 'Anda tidak mempunyai kebenaran untuk mengakses sejarah pengesahan.'
            ], 403);
        }

        $allApplications = Application::with(['pemohon', 'pelulus', 'file'])
            ->whereIn('status', ['Diluluskan', 'Ditolak'])
            ->latest()
            ->get()
            ->filter(function ($application) use ($admin) {
                return $this->canReviewApplication($admin, $application);
            })
            ->values();

        $perPage = 10;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();

        $currentItems = $allApplications
            ->forPage($currentPage, $perPage)
            ->values();

        $applications = new LengthAwarePaginator(
            $currentItems,
            $allApplications->count(),
            $perPage,
            $currentPage,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        return response()->json($applications);
    }

    // ==========================================
    // APPROVE APPLICATION
    // PENTADBIR ONLY + CLEARANCE CHECK
    // ==========================================

    public function approve(Request $request, $id)
    {
        $admin = $request->user();

        if ($admin->role !== 'Pentadbir') {
            return response()->json([
                'message' => 'Anda tidak mempunyai kebenaran.'
            ], 403);
        }

        $permohonanSemasa = Application::findOrFail($id);

        $this->assertCanReviewApplication($admin, $permohonanSemasa);

        $validated = $request->validate([
            'no_fail' => $permohonanSemasa->jenis_permohonan === 'pembukaan-fail'
                ? 'required|string|max:100'
                : 'nullable|string|max:100',
        ]);

        $result = DB::transaction(function () use (
            $id,
            $request,
            $validated
        ) {
            $permohonan = Application::where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($permohonan->status !== 'Menunggu Pengesahan') {
                return null;
            }

            $this->assertCanReviewApplication(
                $request->user(),
                $permohonan
            );

            $maklumat = $permohonan->maklumat_permohonan;

            // CASE 1: PEMBUKAAN FAIL BAHARU

            if ($permohonan->jenis_permohonan === 'pembukaan-fail') {

                if (empty($maklumat['tajuk_fail'])) {
                    throw new \Exception('Tajuk fail tidak dijumpai.');
                }

                $noFail = $this->noFailUntukJilid($validated['no_fail'], 1);

                if (!$noFail) {
                    abort(422, 'No. Fail tidak boleh kosong.');
                }

                $noFailExists = FileRecord::where('kategori', $permohonan->kategori_fail)
                    ->where('no_fail', $noFail)
                    ->exists();
                if ($noFailExists) {
                    abort(422, 'No. Fail tersebut telah digunakan dalam kategori ini.');
                }

                $fail = FileRecord::create([
                    'parent_file_id' => null,
                    'kategori' => $permohonan->kategori_fail,
                    'no_fail' => $noFail,
                    'jilid_no' => 1,

                    'tajuk' => $maklumat['tajuk_fail'],
                    'deskripsi' => $maklumat['deskripsi_fail'] ?? null,
                    'peringkat_fail' => $maklumat['peringkat_fail'] ?? null,
                    'lokasi' => $maklumat['lokasi_penyimpanan'] ?? null,
                    'keterangan_lokasi' => $maklumat['keterangan_lokasi'] ?? null,
                    'catatan' => $maklumat['catatan'] ?? null,
                    'bahagian' => $maklumat['bahagian'] ?? null,

                    'no_ic' => $maklumat['no_ic'] ?? null,
                    'maklumat_fail' => $maklumat['maklumat_fail'] ?? null,
                    'jawatan' => $maklumat['jawatan'] ?? null,

                    'created_by' => $permohonan->pemohon_id,
                    'status_jilid' => 'Aktif',
                    'status_fail' => 'Aktif',
                    'status_pinjaman' => 'Tersedia',
                    'tarikh_kelulusan' => now(),
                    'last_activity_at' => now(),
                ]);

                $permohonan->update([
                    'file_id' => $fail->id,
                    'volume_id' => null,
                    'status' => 'Diluluskan',
                    'pelulus_id' => $request->user()->id,
                    'decided_at' => now(),
                ]);
                $this->recordFileAudit($fail, $request->user(), $permohonan, 'permohonan_diluluskan');

                return [
                    'jenis' => 'pembukaan-fail',
                    'permohonan' => $permohonan->fresh(),
                    'fail' => $fail,
                ];
            }


            // CASE 2: PEMBUKAAN JILID BAHARU

            if ($permohonan->jenis_permohonan === 'pembukaan-jilid') {

                $failDipilih = FileRecord::where('id', $permohonan->file_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->assertCanAccessFile($request->user(), $failDipilih);

                if ($failDipilih->status_jilid !== 'Aktif' || !$this->isLatestJilid($failDipilih)) {
                    abort(422, 'Permohonan jilid baharu mesti merujuk jilid terkini yang masih aktif.');
                }

                $parentId = $this->parentFileId($failDipilih);
                $root = FileRecord::whereKey($parentId)->lockForUpdate()->firstOrFail();
                if ($root->status_fail !== 'Aktif') {
                    abort(422, 'Fail tidak aktif atau telah ditutup dan tidak boleh menerima jilid baharu.');
                }

                $senaraiFail = FileRecord::where('id', $parentId)
                    ->orWhere('parent_file_id', $parentId)
                    ->orderBy('jilid_no')
                    ->lockForUpdate()
                    ->get();

                $jilidSeterusnya = $senaraiFail->max('jilid_no') + 1;

                $failAktif = $senaraiFail->firstWhere('status_jilid', 'Aktif');

                if (!$failAktif) {
                    throw new \Exception('Rekod jilid aktif tidak dijumpai.');
                }

                $this->assertCanAccessFile($request->user(), $failAktif);

                $masaAktiviti = now();

                FileRecord::where('id', $failAktif->id)
                    ->update([
                        'status_jilid' => 'Tidak Aktif',
                        'last_activity_at' => $masaAktiviti,
                    ]);
                $this->setParentLifecycle($failAktif, 'Aktif', $masaAktiviti);

                $jilid = FileRecord::create([
                    'parent_file_id' => $parentId,
                    'kategori' => $failAktif->kategori,
                    'no_fail' => $this->noFailUntukJilid($root->no_fail, $jilidSeterusnya),
                    'jilid_no' => $jilidSeterusnya,

                    'tajuk' => $failAktif->tajuk,
                    'deskripsi' => $failAktif->deskripsi,
                    'peringkat_fail' => $maklumat['peringkat_fail']
                        ?? $failAktif->peringkat_fail,
                    'lokasi' => $maklumat['lokasi']
                        ?? $maklumat['lokasi_penyimpanan']
                        ?? $failAktif->lokasi,
                    'keterangan_lokasi' => $maklumat['keterangan_lokasi']
                        ?? $failAktif->keterangan_lokasi,
                    'catatan' => $maklumat['catatan'] ?? null,
                    'bahagian' => $failAktif->bahagian,

                    'no_ic' => $failAktif->no_ic,
                    'maklumat_fail' => $failAktif->maklumat_fail,
                    'jawatan' => $failAktif->jawatan,

                    'created_by' => $request->user()->id,
                    'status_jilid' => 'Aktif',
                    'status_pinjaman' => 'Tersedia',
                    'tarikh_kelulusan' => now(),
                    'last_activity_at' => now(),
                ]);

                $permohonan->update([
                    'file_id' => $jilid->id,
                    'volume_id' => null,
                    'status' => 'Diluluskan',
                    'pelulus_id' => $request->user()->id,
                    'decided_at' => now(),
                ]);
                $this->recordFileAudit($jilid, $request->user(), $permohonan, 'permohonan_diluluskan');

                return [
                    'jenis' => 'pembukaan-jilid',
                    'permohonan' => $permohonan->fresh(),
                    'fail' => $failAktif->fresh(),
                    'jilid' => $jilid,
                ];
            }


            // CASE 3: PINJAMAN FAIL

            if ($permohonan->jenis_permohonan === 'pinjaman-fail') {

                $fail = FileRecord::where('id', $permohonan->file_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->assertCanAccessFile($request->user(), $fail);
                $root = $this->assertFileCanBeUsed($fail);

                if ($fail->status_pinjaman !== 'Tersedia') {
                    abort(422, 'Jilid ini sudah dipinjam atau tidak tersedia.');
                }


                $pemohon = User::findOrFail($permohonan->pemohon_id);
                $masaPinjam = now();

                $fail->update([
                    'status_jilid' => 'Aktif',
                    'status_pinjaman' => 'Dipinjam',
                    'peminjam' => $pemohon->name,
                    'peminjam_id' => $pemohon->id,
                    'tarikh_pinjam' => $masaPinjam,
                    'tarikh_pulang' => null,
                    'last_activity_at' => $masaPinjam,
                ]);
                $this->setParentLifecycle($fail, 'Aktif', $masaPinjam);

                $permohonan->update([
                    'status' => 'Diluluskan',
                    'pelulus_id' => $request->user()->id,
                    'decided_at' => now(),
                ]);
                $this->recordFileAudit($fail, $request->user(), $permohonan, 'permohonan_diluluskan');

                return [
                    'jenis' => 'pinjaman-fail',
                    'permohonan' => $permohonan->fresh(),
                    'fail' => $fail->fresh(),
                ];
            }


            // CASE 4: PENUTUPAN FAIL

            if ($permohonan->jenis_permohonan === 'penutupan-fail') {

                $fail = FileRecord::where('id', $permohonan->file_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->assertCanAccessFile($request->user(), $fail);
                $root = $this->assertFileCanBeUsed($fail);
                if (!$this->isLatestJilid($fail)) {
                    abort(422, 'Permohonan penutupan mesti merujuk jilid terkini.');
                }

                if ($fail->status_pinjaman !== 'Tersedia') {
                    abort(422, 'Jilid ini sedang dipinjam. Sila sahkan pemulangan sebelum menutup fail.');
                }

                $masaPenutupan = now();
                $parentId = $this->parentFileId($fail);

                FileRecord::where(function ($query) use ($parentId) {
                    $query->where('id', $parentId)->orWhere('parent_file_id', $parentId);
                })->update(['status_jilid' => 'Tidak Aktif']);

                $this->setParentLifecycle($fail, 'Ditutup', $masaPenutupan);
                $fail->refresh();

                $permohonan->update([
                    'status' => 'Diluluskan',
                    'pelulus_id' => $request->user()->id,
                    'decided_at' => $masaPenutupan,
                ]);
                $this->recordFileAudit($fail, $request->user(), $permohonan, 'permohonan_diluluskan');

                return [
                    'jenis' => 'penutupan-fail',
                    'permohonan' => $permohonan->fresh(),
                    'fail' => $fail->fresh(),
                ];
            }


            // CASE 5: PENGEMASKINIAN FAIL

            if ($permohonan->jenis_permohonan === 'pengemaskinian-fail') {

                $fail = FileRecord::where('id', $permohonan->file_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->assertCanAccessFile($request->user(), $fail);

                $perubahan = $maklumat['perubahan_diminta'] ?? [];

                if (empty($perubahan)) {
                    abort(422, 'Maklumat perubahan tidak dijumpai.');
                }

                $masaKemaskini = now();

                // Check whether Peringkat Fail actually changed.
                $peringkatBerubah =
                    array_key_exists('peringkat_fail', $perubahan)
                    && $perubahan['peringkat_fail'] !== $fail->peringkat_fail;

                // If Peringkat Fail changed, create a new jilid.
                if ($peringkatBerubah) {

                    if (!$this->canAccessClearance(
                        $request->user(),
                        $perubahan['peringkat_fail']
                    )) {
                        abort(403, 'Anda tidak mempunyai taraf keselamatan yang mencukupi untuk meluluskan perubahan peringkat fail ini.');
                    }

                    if ($fail->status_pinjaman !== 'Tersedia') {
                        abort(422, 'Jilid yang sedang dipinjam tidak boleh ditukar peringkat.');
                    }

                    $parentId = $this->parentFileId($fail);
                    $root = FileRecord::whereKey($parentId)->lockForUpdate()->firstOrFail();
                    if (!in_array($root->status_fail, ['Aktif', 'Tidak Aktif'], true)) {
                        abort(422, 'Fail telah ditutup, dipindahkan atau dilupuskan.');
                    }

                    $senaraiFail = FileRecord::where('id', $parentId)
                        ->orWhere('parent_file_id', $parentId)
                        ->orderBy('jilid_no')
                        ->lockForUpdate()
                        ->get();

                    $jilidSeterusnya = $senaraiFail->max('jilid_no') + 1;

                    // Deactivate the selected previous jilid.
                    $fail->update([
                        'status_jilid' => 'Tidak Aktif',
                        'last_activity_at' => $masaKemaskini,
                    ]);

                    // Copy existing information and apply requested changes.
                    $dataJilidBaharu = [
                        'parent_file_id' => $parentId,
                        'kategori' => $fail->kategori,
                        'no_fail' => $this->noFailUntukJilid($root->no_fail, $jilidSeterusnya),
                        'jilid_no' => $jilidSeterusnya,

                        'tajuk' => $perubahan['tajuk'] ?? $fail->tajuk,
                        'deskripsi' => array_key_exists('deskripsi', $perubahan)
                            ? $perubahan['deskripsi']
                            : $fail->deskripsi,
                        'peringkat_fail' => $perubahan['peringkat_fail'],
                        'lokasi' => $perubahan['lokasi'] ?? $fail->lokasi,
                        'keterangan_lokasi' => $perubahan['keterangan_lokasi']
                            ?? $fail->keterangan_lokasi,
                        'catatan' => array_key_exists('catatan', $perubahan)
                            ? $perubahan['catatan']
                            : $fail->catatan,

                        'bahagian' => $fail->bahagian,
                        'no_ic' => $fail->no_ic,
                        'maklumat_fail' => $fail->maklumat_fail,
                        'jawatan' => $fail->jawatan,

                        'created_by' => $request->user()->id,
                        'status_jilid' => 'Aktif',
                        'status_pinjaman' => 'Tersedia',
                        'tarikh_kelulusan' => $masaKemaskini,
                        'last_activity_at' => $masaKemaskini,
                    ];

                    $jilidBaharu = FileRecord::create($dataJilidBaharu);
                    $this->setParentLifecycle($fail, 'Aktif', $masaKemaskini);

                    // Update application to point to the new jilid.
                    $permohonan->update([
                        'file_id' => $jilidBaharu->id,
                        'status' => 'Diluluskan',
                        'pelulus_id' => $request->user()->id,
                        'decided_at' => $masaKemaskini,
                    ]);
                    $this->recordFileAudit($jilidBaharu, $request->user(), $permohonan, 'permohonan_diluluskan');

                    return [
                        'jenis' => 'pengemaskinian-fail',
                        'tindakan' => 'jilid-baharu',
                        'permohonan' => $permohonan->fresh(),
                        'jilid_lama' => $fail->fresh(),
                        'jilid_baharu' => $jilidBaharu,
                    ];
                }

                // If Peringkat Fail did not change, update the same jilid.
                $root = FileRecord::whereKey($this->parentFileId($fail))->lockForUpdate()->firstOrFail();
                if (!in_array($root->status_fail, ['Aktif', 'Tidak Aktif'], true)) {
                    abort(422, 'Fail telah ditutup, dipindahkan atau dilupuskan.');
                }
                $fail->update([
                    'tajuk' => $perubahan['tajuk'] ?? $fail->tajuk,
                    'deskripsi' => array_key_exists('deskripsi', $perubahan)
                        ? $perubahan['deskripsi']
                        : $fail->deskripsi,
                    'lokasi' => $perubahan['lokasi'] ?? $fail->lokasi,
                    'keterangan_lokasi' => array_key_exists('keterangan_lokasi', $perubahan)
                        ? $perubahan['keterangan_lokasi']
                        : $fail->keterangan_lokasi,
                    'catatan' => array_key_exists('catatan', $perubahan)
                        ? $perubahan['catatan']
                        : $fail->catatan,
                    'last_activity_at' => $masaKemaskini,
                ]);
                $this->setParentLifecycle($fail, 'Aktif', $masaKemaskini);

                $permohonan->update([
                    'status' => 'Diluluskan',
                    'pelulus_id' => $request->user()->id,
                    'decided_at' => $masaKemaskini,
                ]);
                $this->recordFileAudit($fail, $request->user(), $permohonan, 'permohonan_diluluskan');

                return [
                    'jenis' => 'pengemaskinian-fail',
                    'tindakan' => 'kemaskini-jilid-sedia-ada',
                    'permohonan' => $permohonan->fresh(),
                    'fail' => $fail->fresh(),
                ];
            }

            // CASE 6: PEMULANGAN FAIL

            if ($permohonan->jenis_permohonan === 'pemulangan-fail') {

                $fail = FileRecord::where('id', $permohonan->file_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->assertCanAccessFile($request->user(), $fail);

                if ($fail->status_pinjaman !== 'Dipinjam') {
                    abort(422, 'Status pinjaman fail ini bukan Dipinjam.');
                }

                // The return request must belong to the borrower currently recorded on the file.
                $pemohonPemulangan = User::findOrFail($permohonan->pemohon_id);

                if (!$this->isRecordedBorrower($fail, $pemohonPemulangan)) {
                    abort(422, 'Pemohon pemulangan bukan peminjam yang direkodkan bagi jilid ini.');
                }

                // Lock the corresponding active borrowing application as part of this transaction.
                $pinjaman = Application::where('file_id', $fail->id)
                    ->where('pemohon_id', $permohonan->pemohon_id)
                    ->where('jenis_permohonan', 'pinjaman-fail')
                    ->where('status', 'Diluluskan')
                    ->whereNull('returned_at')
                    ->latest('decided_at')
                    ->lockForUpdate()
                    ->first();

                if (!$pinjaman) {
                    abort(422, 'Rekod pinjaman aktif untuk pemohon ini tidak dijumpai.');
                }

                $masaPulang = now();

                $fail->update([
                    'status_pinjaman' => 'Tersedia',
                    'peminjam' => null,
                    'peminjam_id' => null,
                    'tarikh_pulang' => $masaPulang,
                    'last_activity_at' => $masaPulang,
                ]);

                $pinjaman->update(['returned_at' => $masaPulang]);
                $this->touchParentActivity($fail, $masaPulang);

                $permohonan->update([
                    'status' => 'Diluluskan',
                    'pelulus_id' => $request->user()->id,
                    'decided_at' => $masaPulang,
                ]);
                $this->recordFileAudit($fail, $request->user(), $permohonan, 'permohonan_diluluskan');

                return [
                    'jenis' => 'pemulangan-fail',
                    'permohonan' => $permohonan->fresh(),
                    'fail' => $fail->fresh(),
                ];
            }


            // CASE 7: PEMINDAHAN FAIL

            if ($permohonan->jenis_permohonan === 'pemindahan-fail') {

                $fail = FileRecord::where('id', $permohonan->file_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->assertCanAccessFile($request->user(), $fail);
                $root = $this->assertFileCanBeUsed($fail);
                if (!$this->isLatestJilid($fail)) {
                    abort(422, 'Permohonan pemindahan mesti merujuk jilid terkini.');
                }

                if ($fail->status_pinjaman !== 'Tersedia') {
                    abort(422, 'Jilid ini sedang dipinjam. Sila sahkan pemulangan sebelum pemindahan.');
                }

                $masaPindah = now();
                $parentId = $this->parentFileId($fail);

                FileRecord::where(function ($query) use ($parentId) {
                    $query->where('id', $parentId)->orWhere('parent_file_id', $parentId);
                })->update([
                    'status_jilid' => 'Tidak Aktif',
                    'lokasi' => $maklumat['lokasi_baharu'] ?? 'Pusat Rekod',
                ]);
                $this->setParentLifecycle($fail, 'Dipindahkan', $masaPindah);
                $fail->refresh();

                $permohonan->update([
                    'status' => 'Diluluskan',
                    'pelulus_id' => $request->user()->id,
                    'decided_at' => $masaPindah,
                ]);
                $this->recordFileAudit($fail, $request->user(), $permohonan, 'permohonan_diluluskan');

                return [
                    'jenis' => 'pemindahan-fail',
                    'permohonan' => $permohonan->fresh(),
                    'fail' => $fail->fresh(),
                ];
            }

            throw new \Exception('Jenis permohonan tidak disokong.');
        });

        if ($result === null) {
            return response()->json([
                'message' => 'Permohonan ini telah diproses atau tidak lagi menunggu pengesahan.'
            ], 422);
        }

        return response()->json([
            'message' => 'Permohonan berjaya diluluskan.',
            'data' => $result,
        ]);
    }


    // ==========================================
    // REJECT APPLICATION
    // PENTADBIR ONLY + CLEARANCE CHECK
    // ==========================================

    public function reject(Request $request, $id)
    {
        $admin = $request->user();

        if ($admin->role !== 'Pentadbir') {
            return response()->json([
                'message' => 'Anda tidak mempunyai kebenaran.'
            ], 403);
        }

        $permohonanSemasa = Application::findOrFail($id);

        $this->assertCanReviewApplication($admin, $permohonanSemasa);

        $validated = $request->validate([
            'catatan_pelulus' => 'required|string|max:1000',
        ]);

        $permohonan = DB::transaction(function () use (
            $id,
            $validated,
            $request
        ) {
            $permohonan = Application::where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($permohonan->status !== 'Menunggu Pengesahan') {
                return null;
            }

            $this->assertCanReviewApplication(
                $request->user(),
                $permohonan
            );

            $permohonan->update([
                'status' => 'Ditolak',
                'pelulus_id' => $request->user()->id,
                'catatan_pelulus' => $validated['catatan_pelulus'],
                'decided_at' => now(),
            ]);

            if ($permohonan->file_id) {
                $fail = FileRecord::find($permohonan->file_id);
                if ($fail) {
                    $this->recordFileAudit($fail, $request->user(), $permohonan, 'permohonan_ditolak');
                }
            }

            return $permohonan->fresh();
        });

        if ($permohonan === null) {
            return response()->json([
                'message' => 'Permohonan ini telah diproses atau tidak lagi menunggu pengesahan.'
            ], 422);
        }

        return response()->json([
            'message' => 'Permohonan berjaya ditolak.',
            'data' => $permohonan,
        ]);
    }


}
