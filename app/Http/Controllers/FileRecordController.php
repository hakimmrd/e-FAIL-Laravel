<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\AuditLog;
use App\Models\FileRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FileRecordController extends Controller
{
    // Security classification hierarchy (lowest to highest)
    private const CLEARANCE_LEVELS = [
        'Terbuka',
        'Terhad',
        'Sulit',
        'Rahsia',
        'Rahsia Besar',
    ];

    // Determine which classifications the authenticated user can access
    private function getAllowedClearanceLevels(): ?array
    {
        $user = Auth::user();

        if (!$user) {
            return null;
        }

        $userLevel = array_search(
            $user->clearance_level,
            self::CLEARANCE_LEVELS,
            true
        );

        // Reject missing or invalid clearance levels
        if ($userLevel === false) {
            return null;
        }

        return array_slice(
            self::CLEARANCE_LEVELS,
            0,
            $userLevel + 1
        );
    }

    // Retrieve files within the user's clearance level
    public function index(Request $request)
    {
        $allowedLevels = $this->getAllowedClearanceLevels();

        if ($allowedLevels === null) {
            return response()->json([
                'message' => 'Taraf keselamatan pengguna tidak sah.'
            ], 403);
        }

        $query = FileRecord::with([
            'parentFile' => function ($q) use ($allowedLevels) {
                $q->whereIn('peringkat_fail', $allowedLevels);
            }
        ]);

        // Enforce file clearance
        $query->whereIn('peringkat_fail', $allowedLevels);

        // Filter by file category
        if ($request->filled('kategori')) {
            $validatedCategory = $request->validate(['kategori' => 'in:umum,peribadi']);
            $query->where('kategori', $validatedCategory['kategori']);
        }

        foreach (['status_jilid', 'status_fail', 'status_pinjaman', 'bahagian', 'lokasi'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->input($filter));
            }
        }

        // Search by file title or file reference number
        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->where('tajuk', 'like', "%{$search}%")
                  ->orWhere('no_fail', 'like', "%{$search}%");
            });
        }

        $files = $query
            ->orderBy('parent_file_id')
            ->orderBy('jilid_no')
            ->get();

        return response()->json([
            'data' => $files
        ]);
    }

    // Retrieve details of a specific file or jilid
    public function show($id)
    {
        $allowedLevels = $this->getAllowedClearanceLevels();

        if ($allowedLevels === null) {
            return response()->json([
                'message' => 'Taraf keselamatan pengguna tidak sah.'
            ], 403);
        }

        $fail = FileRecord::with([
            'parentFile' => function ($q) use ($allowedLevels) {
                $q->whereIn('peringkat_fail', $allowedLevels);
            },
            'jilidFiles' => function ($q) use ($allowedLevels) {
                $q->whereIn('peringkat_fail', $allowedLevels);
            }
        ])
        ->whereIn('peringkat_fail', $allowedLevels)
        ->find($id);

        if (!$fail) {
            return response()->json([
                'message' => 'Rekod fail tidak dijumpai atau anda tidak mempunyai taraf keselamatan yang mencukupi.'
            ], 404);
        }

        return response()->json([
            'data' => $fail
        ]);
    }
    // Audit trail: every application that touched this file or any of its jilid
    public function auditTrail($id)
    {
        $allowedLevels = $this->getAllowedClearanceLevels();

        if ($allowedLevels === null) {
            return response()->json([
                'message' => 'Taraf keselamatan pengguna tidak sah.'
            ], 403);
        }

        $fail = FileRecord::whereIn('peringkat_fail', $allowedLevels)->find($id);

        if (!$fail) {
            return response()->json([
                'message' => 'Rekod fail tidak dijumpai atau anda tidak mempunyai taraf keselamatan yang mencukupi.'
            ], 404);
        }

        $parentId = $fail->parent_file_id ?? $fail->id;

        $ids = FileRecord::whereIn('peringkat_fail', $allowedLevels)
            ->where(function ($query) use ($parentId) {
                $query->where('id', $parentId)->orWhere('parent_file_id', $parentId);
            })
            ->pluck('id');

        $applications = Application::with([
                'pemohon:id,name',
                'pelulus:id,name',
                'file' => function ($query) use ($allowedLevels) {
                    $query->select('id', 'jilid_no', 'peringkat_fail')
                        ->whereIn('peringkat_fail', $allowedLevels);
                },
            ])
            ->whereIn('file_id', $ids)
            ->orderBy('submitted_at')
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'no_permohonan' => $a->no_permohonan,
                'jenis_permohonan' => $a->jenis_permohonan,
                'status' => $a->status,
                'file_id' => $a->file_id,
                'jilid_no' => optional($a->file)->jilid_no,
                'pemohon' => optional($a->pemohon)->name,
                'pelulus' => optional($a->pelulus)->name,
                'submitted_at' => $a->submitted_at,
                'decided_at' => $a->decided_at,
                'returned_at' => $a->returned_at,
            ]);

        $auditLogs = AuditLog::with('user:id,name')
            ->where('entity_type', 'file')
            ->whereIn('entity_id', $ids)
            ->latest()
            ->get()
            ->map(fn ($log) => [
                'id' => $log->id,
                'action' => $log->action,
                'description' => $log->description,
                'user' => optional($log->user)->name,
                'created_at' => $log->created_at,
            ]);

        return response()->json([
            'data' => $applications,
            'audit_logs' => $auditLogs,
        ]);
    }
}
