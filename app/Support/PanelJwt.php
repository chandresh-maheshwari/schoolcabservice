<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
use Tymon\JWTAuth\Exceptions\JWTException;
use Tymon\JWTAuth\Exceptions\TokenExpiredException;
use Tymon\JWTAuth\Exceptions\TokenBlacklistedException;
use Tymon\JWTAuth\Manager;
use Tymon\JWTAuth\Token;

final class PanelJwt
{
    private const KEY = 'panel_access_token';
    private const DEVICE = 'panel_device_id';
    private const TIMEZONE = 'Asia/Kolkata';

    public static function pruneExpired(): int
    {
        return DB::table('jwt_tokens')->where('refresh_expires_at', '<=', now(self::TIMEZONE))->delete();
    }

    private static function fields(string $token): array
    {
        $payload = app(Manager::class)->setRefreshFlow(false)->decode(new Token($token));
        return [
            'user_id' => $payload['sub'],
            'token_hash' => hash('sha256', $token),
            'expires_at' => Carbon::createFromTimestamp($payload['exp'], self::TIMEZONE),
            'refresh_expires_at' => Carbon::createFromTimestamp($payload['iat'], self::TIMEZONE)
                ->addMinutes((int) config('jwt.refresh_ttl')),
            'updated_at' => now(self::TIMEZONE),
        ];
    }

    private static function entry(Request $request, string $token)
    {
        return DB::table('jwt_tokens')->where('device_id', $request->session()->get(self::DEVICE))
            ->where('token_hash', hash('sha256', $token));
    }

    public static function remember(Request $request, string $token): void
    {
        try {
            self::pruneExpired();
            $device = $request->session()->get(self::DEVICE) ?? (string) Str::uuid();
            $encrypted = Crypt::encryptString($token);
            DB::table('jwt_tokens')->updateOrInsert(['device_id' => $device],
                self::fields($token) + ['created_at' => now(self::TIMEZONE)]);
            $request->session()->put([self::DEVICE => $device, self::KEY => $encrypted]);
        } catch (\Throwable $e) {
            auth()->logout();
            $request->session()->invalidate();
            throw $e;
        }
    }

    public static function current(Request $request): ?string
    {
        $value = $request->session()->get(self::KEY);
        return $value ? Crypt::decryptString($value) : null;
    }

    public static function verify(Request $request): void
    {
        $stored = self::current($request);
        $bearer = $request->bearerToken();
        $refreshing = $request->routeIs('api.refreshToken');
        if (($refreshing || $request->routeIs('api.logout') || $request->hasHeader('Authorization')) && !$bearer) {
            throw new JWTException('Missing bearer token');
        }
        // Session-only pages and pre-existing web sessions stay independent.
        if (!$stored && !$bearer) return;
        if ($bearer && (!$stored || !hash_equals($stored, $bearer))) {
            throw new JWTException('Token does not belong to this session');
        }

        $manager = app(Manager::class);
        try {
            $payload = $manager->setRefreshFlow($refreshing)->decode(new Token($stored));
            if ((string) $payload['sub'] !== (string) $request->user()->getAuthIdentifier()) {
                throw new JWTException('Invalid session subject');
            }
            if (!self::entry($request, $stored)->where('user_id', $payload['sub'])
                ->where($refreshing ? 'refresh_expires_at' : 'expires_at', '>', now(self::TIMEZONE))->exists()) {
                throw new JWTException('Inactive session token');
            }
        } finally {
            $manager->setRefreshFlow(false);
        }
    }

    public static function rotate(Request $request): string
    {
        $manager = app(Manager::class);
        try {
            $fresh = DB::transaction(function () use ($manager, $request) {
                $old = $request->bearerToken();
                $entry = self::entry($request, $old)->where('user_id', $request->user()->getAuthIdentifier())
                    ->where('refresh_expires_at', '>', now(self::TIMEZONE));
                if (!$entry->lockForUpdate()->first()) {
                    throw new JWTException('Inactive session token');
                }
                $new = $manager->refresh(new Token($old), false, true)->get();
                $entry->update(self::fields($new));
                return $new;
            });
            $request->session()->put(self::KEY, Crypt::encryptString($fresh));
            return $fresh;
        } finally {
            $manager->setRefreshFlow(false);
        }
    }

    public static function revoke(Request $request): void
    {
        $stored = self::current($request);
        if (!$stored) return;
        self::entry($request, $stored)->delete();
        $manager = app(Manager::class);
        try {
            $token = new Token($stored);
            try {
                $manager->invalidate($token);
            } catch (TokenExpiredException $e) {
                // An expired access token may still be within its refresh window.
                $manager->setRefreshFlow(true)->invalidate($token);
            }
        } catch (TokenExpiredException | TokenBlacklistedException $e) {
            // No usable credential remains.
        } finally {
            $manager->setRefreshFlow(false);
            $request->session()->forget(self::KEY);
        }
    }
}
