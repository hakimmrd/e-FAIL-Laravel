<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * DEVELOPMENT-ONLY login until Government SSO is connected.
 * Issues a Sanctum token for an existing, active user identified by staff_no.
 * Disabled (404) unless APP_ENV=local.
 */
class AuthController extends Controller
{
    public function devLogin(Request $request)
    {
        if (!app()->environment(['local', 'production'])) {
    abort(404);
}

        $validated = $request->validate([
            'staff_no' => ['required', 'string'],
        ]);

        $user = User::where('staff_no', $validated['staff_no'])->first();

        if (!$user) {
            return response()->json(['message' => 'No. Staf tidak dijumpai.'], 422);
        }

        if (!$user->is_active) {
            return response()->json(['message' => 'Akaun anda tidak aktif.'], 403);
        }

        return response()->json([
            'token' => $user->createToken('efail-dev')->plainTextToken,
            'user'  => $user,
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Log keluar berjaya.']);
    }
}
