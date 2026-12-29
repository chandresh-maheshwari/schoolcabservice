<?php

namespace App\Http\Middleware;

use App\Models\Child;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class AuthenticateMobileAccount
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->bearerToken();
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return response()->json(['message' => 'Please sign in again'], 401);
        }
        $reference = hash('sha256', $token);
        $session = DB::table('mobile_activity_sessions')->where('digest', hash('sha256', $reference))
            ->where('expires_at', '>', now('UTC'))->first();
        $user = $session ? User::whereKey($session->user_id)->where('deleted', 0)->first() : null;
        if (!$user || !$user->email) return response()->json(['message' => 'Please sign in again'], 401);
        $role = $user->isAdmin() ? 'admin' : ($user->hasRole('Parent') ? 'parent' : ($user->hasRole('Driver') ? 'driver' : null));
        $denied = fn () => response()->json(['message' => 'Access denied'], 403);
        if (!$role || $role !== $session->actor_type) return $denied();
        if (!$request->is('api/mobile/notifications', 'api/mobile/notifications/*')
            && $role !== ($request->is('api/mobile/driver/*') ? 'driver' : 'parent')) return $denied();

        foreach ([$request->query, $request->request, $request->json()] as $bag) {
            $email = $bag->all()['email'] ?? null;
            if ($email !== null && (!is_string($email) || strcasecmp(trim($email), $user->email) !== 0)) return $denied();
            foreach (['driver_id', 'user_id', 'vehicle_id', 'driverId', 'userId', 'vehicleId'] as $key) $bag->remove($key);
        }
        $request->query->set('email', $user->email);
        $request->merge(['email' => $user->email]);
        $request->headers->set('X-Activity-Session', $reference);
        $request->headers->remove('X-Auth-User-Id');
        Auth::setUser($user);
        if ($role === 'parent') {
            foreach ([$request->route('child'), $request->input('childId'), $request->input('child_id')] as $id) {
                if ($id === null || $id === '') continue;
                if (!is_scalar($id) || !ctype_digit((string) $id)
                    || !$user->restrictChildren(Child::query())->whereKey($id)->exists()) return $denied();
            }
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
