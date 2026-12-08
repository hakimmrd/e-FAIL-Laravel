<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    private const ROLES = [
        'Pengguna',
        'Penyelaras',
        'Pentadbir',
    ];

    private const CLEARANCE_LEVELS = [
        'Terbuka',
        'Terhad',
        'Sulit',
        'Rahsia',
        'Rahsia Besar',
    ];

    /**
     * Allow active Pentadbir only.
     */
    private function ensureAdmin(Request $request): User
    {
        $admin = $request->user();

        if (
            !$admin ||
            !$admin->is_active ||
            $admin->role !== 'Pentadbir'
        ) {
            abort(403, 'Akses tidak dibenarkan. Hanya Pentadbir boleh mengurus pengguna.');
        }

        return $admin;
    }

    /**
     * List users.
     */
    public function index(Request $request)
    {
        $this->ensureAdmin($request);

        $query = User::query()->select([
            'id',
            'name',
            'staff_no',
            'no_kp',
            'email',
            'telefon',
            'department',
            'position',
            'role',
            'clearance_level',
            'is_active',
            'created_at',
        ]);

        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('staff_no', 'like', "%{$search}%")
                    ->orWhere('no_kp', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->boolean('status'));
        }

        return response()->json([
            'data' => $query->orderBy('name')->paginate(
                min(max((int) $request->input('per_page', 20), 1), 200)
            ),
        ]);
    }

    /**
     * Register a user profile.
     * Authentication will eventually use Government SSO.
     */
    public function store(Request $request)
    {
        $this->ensureAdmin($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'staff_no' => ['required', 'string', 'max:255', 'unique:users,staff_no'],
            'no_kp' => ['nullable', 'string', 'max:255', 'unique:users,no_kp'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'telefon' => ['nullable', 'string', 'max:50'],
            'department' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
            'role' => ['required', Rule::in(self::ROLES)],
            'clearance_level' => ['sometimes', Rule::in(self::CLEARANCE_LEVELS)],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        // Every Pentadbir receives the highest clearance.
        if ($validated['role'] === 'Pentadbir') {
            $validated['clearance_level'] = 'Rahsia Besar';
        } else {
            $validated['clearance_level'] =
                $validated['clearance_level'] ?? 'Terbuka';
        }

        $validated['is_active'] = $validated['is_active'] ?? true;

        // No local password is required for SSO profiles.
        $validated['password'] = null;

        $user = User::create($validated);

        return response()->json([
            'message' => 'Pengguna berjaya didaftarkan.',
            'data' => $user,
        ], 201);
    }

    /**
     * View one user.
     */
    public function show(Request $request, $id)
    {
        $this->ensureAdmin($request);

        $user = User::findOrFail($id);

        return response()->json([
            'data' => $user,
        ]);
    }

    /**
     * Update user information.
     */
    public function update(Request $request, $id)
    {
        $this->ensureAdmin($request);

        $user = User::findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'staff_no' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('users', 'staff_no')->ignore($user->id),
            ],
            'no_kp' => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
                Rule::unique('users', 'no_kp')->ignore($user->id),
            ],
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'telefon' => ['sometimes', 'nullable', 'string', 'max:50'],
            'department' => ['sometimes', 'nullable', 'string', 'max:255'],
            'position' => ['sometimes', 'nullable', 'string', 'max:255'],
            'role' => ['sometimes', Rule::in(self::ROLES)],
            'clearance_level' => ['sometimes', Rule::in(self::CLEARANCE_LEVELS)],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $newRole = $validated['role'] ?? $user->role;

        // Pentadbir always receives the highest clearance.
        if ($newRole === 'Pentadbir') {
            $validated['clearance_level'] = 'Rahsia Besar';
        } elseif (
            $user->role === 'Pentadbir' &&
            isset($validated['role']) &&
            !isset($validated['clearance_level'])
        ) {
            $validated['clearance_level'] = 'Terbuka';
        }

        $user->update($validated);

        return response()->json([
            'message' => 'Maklumat pengguna berjaya dikemaskini.',
            'data' => $user->fresh(),
        ]);
    }

    /**
     * Deactivate a user instead of permanently deleting the record.
     */
    public function destroy(Request $request, $id)
    {
        $this->ensureAdmin($request);

        $user = User::findOrFail($id);

        $user->is_active = false;
        $user->save();

        return response()->json([
            'message' => 'Akaun pengguna berjaya dinyahaktifkan.',
        ]);
    }
}
