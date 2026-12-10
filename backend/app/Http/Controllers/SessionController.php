<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SessionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        abort_unless($request->hasSession(), 419, 'A first-party browser session is required.');

        $credentials = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'password' => ['bail', 'required', 'string', function (string $attribute, string $value, \Closure $fail): void {
                if (strlen($value) > 72 || str_contains($value, "\0")) {
                    $fail('The password contains invalid characters or exceeds 72 bytes.');
                }
            }],
        ]);
        $credentials['email'] = Str::lower($credentials['email']);

        $guard = Auth::guard('web');
        $denied = false;
        $authenticated = $guard->attemptWhen($credentials, function (User $user) use (&$denied): bool {
            $denied = ! $user->hasRole(Role::ADMIN);

            return ! $denied;
        });
        abort_if($denied, 403, 'Administrator access is required.');
        abort_unless($authenticated, 401, 'The email or password is incorrect.');

        /** @var User $user */
        $user = $guard->user();
        $request->session()->regenerate();
        $this->recordActivity($user, 'admin.login');

        return $this->profile($user);
    }

    public function show(Request $request): JsonResponse
    {
        return $this->profile($request->user());
    }

    public function destroy(Request $request): Response
    {
        $user = $request->user();
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $this->recordActivity($user, 'admin.logout');

        return response()->noContent();
    }

    private function profile(User $user): JsonResponse
    {
        return response()->json(['data' => [
            'id' => $user->public_id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => Role::ADMIN,
        ]]);
    }

    private function recordActivity(User $user, string $event): void
    {
        DB::table('activity_logs')->insert([
            'user_id' => $user->id,
            'event' => $event,
            'created_at' => now(),
        ]);
    }
}
