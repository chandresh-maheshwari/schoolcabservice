<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Support\PanelJwt;
use Tymon\JWTAuth\Exceptions\TokenExpiredException;
use Tymon\JWTAuth\Exceptions\JWTException;
use Exception;

class AuthenticateWithJWT
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        try {
            if (!Auth::check()) {
                return response()->json(['error' => 'User not authenticated'], 401);
            }
            PanelJwt::verify($request);
        } catch (TokenExpiredException $e) {
            if ($request->routeIs('api.refreshToken')) {
                // The bound token is beyond its original refresh deadline.
                PanelJwt::revoke($request);
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return response()->json(['error' => 'Please log in again.', 'code' => 'refresh_expired'], 401);
            }
            return response()->json(['error' => 'Token has expired', 'code' => 'token_expired'], 401)
                ->header('X-Token-Expired', '1');
        } catch (JWTException $e) {
            return response()->json(['error' => 'Invalid or revoked token'], 401);
        } catch (Exception $e) {
            report($e);
            return response()->json(['error' => 'Authentication error'], 500);
        }

        return $next($request);
    }
}
