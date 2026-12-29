<?php
namespace App\Http\Controllers;

use App\Helpers\IdEncoder;
use App\Helpers\ImageHelper;
use App\Mail\OtpMail;
use App\Models\Otp;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Support\PanelJwt;
use Throwable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Tymon\JWTAuth\Exceptions\JWTException;
use Tymon\JWTAuth\Facades\JWTAuth;

class UserAuthController extends Controller
{
    protected function hasActiveUserWithEmail(?string $email, ?int $ignoreUserId = null): bool
    {
        try {
            $email = trim((string) $email);
            if ($email === '') {
                return false;
            }

            $query = User::query()
                ->where('email', $email)
                ->where('deleted', 0)
                ->where('status', 1);

            if ($ignoreUserId) {
                $query->where('id', '!=', $ignoreUserId);
            }

            return $query->exists();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function getUserPhotoFromRequest(Request $request)
    {
        try {
            return $request->file('photo') ?: $request->file('image');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function storeUserPhoto($image, int $userId): ?string
    {
        try {
            if (! $image) {
                return null;
            }

            $extension = $image->getClientOriginalExtension();
            $imageName = 'user_' . $userId . '.' . $extension;
            $tmpPath   = $image->getRealPath();
            $destDir   = public_path('storage/profile_pictures');
            $destPath  = $destDir . '/' . $imageName;

            if (! file_exists($destDir)) {
                mkdir($destDir, 0777, true);
            }

            $size    = [92, 92];
            $success = ImageHelper::cropAndResize($tmpPath, $destPath, $size[0], $size[1]);
            if (! $success) {
                return null;
            }

            return 'profile_pictures/' . $imageName;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function showSchoolLogin(string $schoolSlug)
    {
        try {
            $schoolSlug = trim($schoolSlug);
            if ($schoolSlug === '' || in_array(strtolower($schoolSlug), ['admin', 'login', 'logout', 'homepage', 'dashboard', 'cms'], true)) {
                abort(404);
            }

            $school = School::where('slug', $schoolSlug)->where('deleted', 0)->first();
            if (! $school) {
                abort(404);
            }

            return view('auth.school-login', [
                'schoolSlug' => $schoolSlug,
                'schoolName' => $school->school_name,
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function loginSchool(Request $request, string $schoolSlug)
    {
        try {
            $request->merge([
                'source'      => 'admin',
                'school_slug' => $schoolSlug,
            ]);

            return $this->loginuser($request);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function loginuser(Request $request)
    {
        try {
            $loginValue = (string) $request->input('login', $request->input('email', ''));
            $password   = (string) $request->input('password', '');

            $userQuery = User::query()->where('deleted', 0);
            if (filter_var($loginValue, FILTER_VALIDATE_EMAIL)) {
                $userQuery->where('email', $loginValue);
            } else {
                $userQuery->where('username', $loginValue);
            }

            $user = $userQuery
                ->orderByDesc('status')
                ->orderByDesc('id')
                ->first();

            if (! $user) {
                return response()->json([
                    'errors' => [
                        'login' => ['Invalid username/email.'],
                    ],
                ], 422);
            }

            if ($user->deleted == 1) {
                return response()->json([
                    'errors' => [
                        'login' => ['Invalid username/email.'],
                    ],
                ], 422);
            }

            if (! Hash::check($password, $user->password)) {
                return response()->json([
                    'errors' => [
                        'password' => ['The password is incorrect.'],
                    ],
                ], 422);
            }

            $source = $request->input('source', 'front');
            if ($source === 'admin') {
                $roleName = strtolower((string) optional($user->role)->name);
                $isAllowedAdminLogin = $user->isAdmin() || $user->isSchool() || $roleName === 'super admin';

                if (! $isAllowedAdminLogin) {
                    return response()->json([
                        'errors' => [
                            'login' => ['Only admin or school users can login to this system.'],
                        ],
                    ], 422);
                }

                if ($roleName === 'school') {
                    $schoolSlug = trim((string) $request->input('school_slug', ''));
                    if ($schoolSlug === '') {
                        return response()->json([
                            'errors' => [
                                'school_slug' => ['School login URL is required.'],
                            ],
                        ], 422);
                    }

                    $school = School::where('slug', $schoolSlug)
                        ->where('deleted', 0)
                        ->where('user_id', $user->id)
                        ->first();

                    if (! $school) {
                        return response()->json([
                            'errors' => [
                                'login' => ['Invalid school URL for this user.'],
                            ],
                        ], 422);
                    }
                }
            }

            try {
                $token = JWTAuth::fromUser($user);
            } catch (JWTException $e) {
                report($e);
                return response()->json(['error' => 'Could not create token'], 500);
            }

            PanelJwt::revoke($request);
            Auth::login($user);
            PanelJwt::remember($request, $token);
            Session::flash('login_success', 'Login successful');

            $redirectUrl = '/admin/dashboard';
            if ($source === 'admin') {
                $roleName = strtolower((string) optional($user->role)->name);
                if ($roleName === 'school') {
                    $schoolSlug = trim((string) $request->input('school_slug', ''));
                    $redirectUrl = $schoolSlug !== '' ? '/' . $schoolSlug . '/dashboard' : '/admin/dashboard';
                }
            }

            return response()->json([
                'success' => true,
                'user' => ['id' => $user->getAuthIdentifier()],
                'message' => 'Login successful',
                'token'   => $token,
                'token_type' => 'bearer',
                'expires_in' => config('jwt.ttl') * 60,
                'redirect_url' => $redirectUrl,
            ])->header('Cache-Control', 'no-store');
        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'error' => 'An error occurred. Please try again later.',
            ], 500);
        }
    }

    protected function authenticated(Request $request, $user)
    {
        try {

            return redirect()->intended('/dashboard');
        } catch (Throwable $e) {
            report($e);
            return response('Something went wrong. Please try again later.', 500);
        }
    }

    public function logoutperform(Request $request)
    {
        try {
            PanelJwt::revoke($request);
            $impersonatorId = $request->session()->get('impersonator_id');
            if ($impersonatorId) {
                $impersonator = User::where('id', $impersonatorId)->where('deleted', 0)->first();
                if ($impersonator && method_exists($impersonator, 'isAdmin') && $impersonator->isAdmin()) {
                    Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();

                    Auth::login($impersonator);
                    PanelJwt::remember($request, JWTAuth::fromUser($impersonator));
                    $request->session()->put('panel_account_switched', true);

                    return redirect()->route('admin_layout.index')
                        ->with('success', 'Back to admin account.');
                }
            }

            $user = Auth::user();
            $schoolSlug = null;
            if ($user && method_exists($user, 'isSchool') && $user->isSchool()) {
                $schoolSlug = School::where('deleted', 0)->where('user_id', $user->id)->value('slug');
                $schoolSlug = trim((string) $schoolSlug);
                if ($schoolSlug === '') {
                    $schoolSlug = null;
                }
            }

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->flash('panel_signed_out', true);

            // If a school user logs out, take them back to their school login URL.
            if ($schoolSlug !== null) {
                return redirect()->route('school.slug.login.page', ['schoolSlug' => $schoolSlug]);
            }

            return redirect()->route('login');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function frontlogoutperform(Request $request)
    {
        try {
            PanelJwt::revoke($request);
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function deleteImage($id)
    {
        try {
            $user = User::findOrFail($id);
            if ($user->photo) {
                $imagePath = public_path($user->photo);
                if (file_exists($imagePath)) {
                    @unlink($imagePath);
                }
                $user->photo = null;
                $user->save();
                return response()->json(['success' => true, 'message' => 'Image deleted successfully.']);
            }
            return response()->json(['success' => false, 'message' => 'No image to delete.'], 404);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function register(Request $request)
    {
        try {
            if ($request->has('role_id') && !$request->user()?->isAdmin()) {
                return response()->json(['success' => false, 'message' => 'Role assignment requires an administrator.'], 403);
            }
            $image = $this->getUserPhotoFromRequest($request);

            $validator = Validator::make($request->all(), [
                'first_name' => 'required|string|max:255',
                'last_name'  => 'required|string|max:255',
                'mobile'     => 'nullable|digits_between:10,11',
                'email'      => 'required|string|email|max:255',
                'password'   => [
                    'required',
                    'string',
                    'min:8',
                    'max:15',
                    'regex:/^(?=.*[0-9])(?=.*[\W_]).+$/',
                ],
                'confirm_password' => 'required|same:password',
                'role_id'    => 'exists:roles,id',
            ], [
                'password.regex' => 'The password must contain at least one number and one special character.',
                'confirm_password.same' => 'Confirm password must match the password.',
            ]);

            if ($image) {
                $fileValidator = Validator::make(
                    ['photo' => $image],
                    ['photo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048']
                );

                if ($fileValidator->fails()) {
                    return response()->json(['errors' => $fileValidator->errors()], 422);
                }
            }

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            if ($this->hasActiveUserWithEmail($request->email)) {
                return response()->json([
                    'errors' => [
                        'email' => ['The email has already been taken.'],
                    ],
                ], 422);
            }

            $userData = [
                'first_name' => $request->first_name,
                'last_name'  => $request->last_name,
                'mobile'     => $request->mobile,
                'photo'      => $this->defaultUserPhotoPath(),
                'email'      => $request->email,
                'password'   => Hash::make($request->password),
                'role_id'    => $request->role_id,
            ];

            $user = User::create($userData);
            $user->status = 0;
            $user->deleted = 0;
            $user->save();

            if ($image) {
                $photoPath = $this->storeUserPhoto($image, $user->id);
                if (! $photoPath) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Image must be at least 92x92 pixels and a valid image type.',
                    ]);
                }

                $user->photo = $photoPath;
                $user->save();
            }

            return response()->json([
                'success' => true,
                'message' => 'User registered Successfully.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function getAuthenticatedUser(Request $request)
    {
        try {
            $user = Auth::user();

            if ($user) {
                return response()->json($user);
            } else {
                return response()->json(['error' => 'User not authenticated'], 401);
            }
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Could not retrieve user'], 500);
        }
    }

    public function edit($id)
    {
        try {
            $user = request()->user()->restrictPanelUsers(User::query())->findOrFail($id);

            return response()->json(['success' => true, 'data' => $user]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $user = $request->user()->restrictPanelUsers(User::query())->findOrFail($id);
            $image = $this->getUserPhotoFromRequest($request);

            $validator = Validator::make($request->all(), [
                'first_name' => 'sometimes|required|string|max:255',
                'last_name'  => 'sometimes|required|string|max:255',
                'mobile'     => 'nullable|digits_between:10,11',
                'email'      => 'sometimes|required|string|email|max:255',
                'password'   => 'nullable|string|min:8',
                'role_id'    => 'sometimes|exists:roles,id',
            ]);

            if ($image) {
                $fileValidator = Validator::make(
                    ['photo' => $image],
                    ['photo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048']
                );

                if ($fileValidator->fails()) {
                    return response()->json(['errors' => $fileValidator->errors()], 422);
                }
            }

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $nextEmail = $request->input('email', $user->email);
            if ($this->hasActiveUserWithEmail($nextEmail, $user->id)) {
                return response()->json([
                    'errors' => [
                        'email' => ['The email has already been taken by an active user.'],
                    ],
                ], 422);
            }

            $data = $validator->validated();
            unset($data['password']);
            if (!$request->user()->isAdmin()) {
                abort_if(isset($data['role_id']) && (int) $data['role_id'] !== (int) $user->role_id, 403);
                unset($data['role_id']);
            }

            if ($request->filled('password')) {
                $user->password = Hash::make($request->password);
            }

            if ($image) {
                $photoPath = $this->storeUserPhoto($image, $user->id);
                if (! $photoPath) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Image must be at least 92x92 pixels and a valid image type.',
                    ]);
                }

                $data['photo'] = $photoPath;
            }
            $user->update($data);
            return response()->json(['success' => true, 'message' => 'User updated Successfully.']);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function deleteUser(Request $request, $id)
    {
        try {
            $user = User::findOrFail($id);
            $this->softDeleteUserWithRelatedData($user);

            return response()->json(['success' => true, 'message' => 'User deleted Successfully.']);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function multiDelete(Request $request)
    {
        try {
            $ids = array_values(array_unique(array_filter((array) $request->input('ids', []), function ($id) {
                return is_numeric($id) && (int) $id > 0;
            })));

            if (empty($ids)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No IDs provided.',
                ]);
            }

            $users = User::whereIn('id', $ids)->get();
            foreach ($users as $user) {
                $this->softDeleteUserWithRelatedData($user);
            }

            return response()->json([
                'success' => true,
                'message' => 'Selected users deleted Successfully.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function permanentMultiDelete(Request $request)
    {
        try {
            $ids = array_values(array_unique(array_filter((array) $request->input('ids', []), function ($id) {
                return is_numeric($id) && (int) $id > 0;
            })));

            if (empty($ids)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No IDs provided.',
                ]);
            }

            $users = User::whereIn('id', $ids)->get();

            foreach ($users as $user) {
                $this->forceDeleteUserWithRelatedData($user);
            }

            return response()->json([
                'success' => true,
                'message' => 'Selected users permanently deleted Successfully.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function show($id)
    {
        try {
            $decodedId = IdEncoder::decode($id);
            $user      = User::findOrFail($decodedId);
            return view('my_account.show', compact('user'));
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function changePassword(Request $request, $id)
    {
        try {
            $validator = Validator::make($request->all(), [
                'old_password' => 'required',
                'new_password' => [
                    'required',
                    'string',
                    'min:8',
                    'max:15',
                    'regex:/^(?=.*[0-9])(?=.*[\W_]).+$/',
                    'confirmed',
                ],
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $user = User::findOrFail($id);

            if (! Hash::check($request->old_password, $user->password)) {
                return response()->json(['message' => 'Old password is incorrect.'], 422);
            }

            $user->password = Hash::make($request->new_password);
            $user->save();

            return response()->json(['success' => true, 'message' => 'Password changed Successfully.']);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function sendOtp(Request $request)
    {
        try {
            $request->validate(['email' => 'required|email']);

            $user = User::where('email', $request->email)->first();
            if (! $user) {
                return response()->json(['errors' => ['email' => ['This email is not registered.']]], 422);
            }

            $otp = rand(100000, 999999);

            Otp::updateOrCreate(
                ['user_id' => $user->id],
                ['otp' => $otp]
            );

            Mail::to($user->email)->send(new OtpMail($otp));
            return response()->json(['message' => 'OTP sent Successfully']);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function verifyOtp(Request $request)
    {
        try {
            $request->validate([
                'email' => 'required|email',
                'otp'   => 'required|numeric',
            ]);

            $user = User::where('email', $request->email)->first();

            if (! $user) {
                return response()->json(['errors' => ['email' => ['This email is not registered.']]], 422);
            }

            $otpRecord = Otp::where('user_id', $user->id)->where('otp', $request->otp)->first();

            if (! $otpRecord) {
                return response()->json(['errors' => ['otp' => ['Invalid OTP.']]], 422);
            }
            return response()->json(['message' => 'OTP verified Successfully']);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function resetnewPassword(Request $request)
    {
        try {

            $validator = Validator::make($request->all(), [
                'email'       => 'required|email',
                'newPassword' => 'required|string|min:8|confirmed',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $user = User::where('email', $request->email)->first();
            if (! $user) {
                return response()->json(['errors' => ['email' => ['This email is not registered.']]], 422);
            }

            $otpRecord = Otp::where('user_id', $user->id)->first();
            if (! $otpRecord) {
                return response()->json(['errors' => ['otp' => ['OTP verification required.']]], 422);
            }

            $user->password = Hash::make($request->newPassword);
            $user->save();
            $otpRecord->delete();
            return response()->json(['message' => 'Password reset successful']);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function getDashboardStats()
    {
        try {
            $websiteVisits = DB::table('website_visits')->count();

            $authorRoleId = Role::where('name', 'Author')->value('id');
            $writerRoleId = Role::where('name', 'Writer')->value('id');

            $authorCount = User::where('role_id', $authorRoleId)->where('deleted', 0)->count();
            $writerCount = User::where('role_id', $writerRoleId)->where('deleted', 0)->count();

            $blogCount = DB::table('blogs')->where('deleted', 0)->count();

            $quoteCount = DB::table('quotes')->where('deleted', 0)->count();

            $magazineCount = DB::table('magazines')->where('deleted', 0)->count();

            return response()->json([
                'success' => true,
                'data'    => [
                    'website_visits' => $websiteVisits,
                    'authors'        => $authorCount,
                    'writers'        => $writerCount,
                    'blogs'          => $blogCount,
                    'quotes'         => $quoteCount,
                    'magazines'      => $magazineCount,
                ],
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Error fetching dashboard statistics',
            ], 500);
        }
    }

    public function refreshToken(Request $request)
    {
        try {
            return response()->json([
                'success' => true,
                'token' => PanelJwt::rotate($request),
                'token_type' => 'bearer',
                'expires_in' => config('jwt.ttl') * 60,
                'message' => 'Token refreshed successfully',
            ])->header('Cache-Control', 'no-store');
        } catch (JWTException $e) {
            return response()->json(['success' => false, 'error' => 'Please log in again.'], 401);
        }
    }

    public function logout(Request $request)
    {
        PanelJwt::revoke($request);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['success' => true, 'message' => 'Successfully logged out']);
    }

    private function hashUserId($id)
    {
        try {
            $salt = bin2hex(random_bytes(4));
            $data = $id . '|' . $salt;
            return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function unhashUserId($hash)
    {
        try {
            $decoded = base64_decode(strtr($hash, '-_', '+/'));
            if (! $decoded) {
                return null;
            }

            list($id, $salt) = explode('|', $decoded);

            return $id;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function toggleUserStatus($id)
    {
        try {
            $user = User::find($id);

            if (! $user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not found',
                ], 404);
            }

            $targetStatus = request()->has('status')
                ? (int) request()->input('status')
                : ($user->status == 1 ? 0 : 1);

            if ($targetStatus === 1 && $this->hasActiveUserWithEmail($user->email, $user->id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'This email is already used by another active user.',
                ], 422);
            }

            $user->status = $targetStatus === 1 ? 1 : 0;
            $user->save();

            $statusText = $user->status == 1 ? 'activated' : 'deactivated';

            return response()->json([
                'success' => true,
                'message' => "User account has been {$statusText} Successfully",
                'status' => $user->status,
            ]);
        } catch (Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'An error occurred while updating user status',
            ], 500);
        }
    }

    public function getUserContentCounts($id)
    {
        try {
            $user = User::findOrFail($id);
            return response()->json([
                'success' => true,
                'data'    => [
                    'user_name' => $user->first_name . ' ' . $user->last_name,
                ],
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function deleteUserAndData($id)
    {
        try {
            $user = User::findOrFail($id);
            $this->forceDeleteUserWithRelatedData($user);

            return response()->json(['success' => true, 'message' => 'User permanently deleted Successfully.']);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function forceDeleteUserWithRelatedData(User $user): void
    {
        try {
            $userId = (int) ($user->id ?? 0);
            if ($userId <= 0) {
                return;
            }

            $photoPath = trim((string) ($user->photo ?? ''));
            $driver = DB::getDriverName();

            DB::transaction(function () use ($user, $userId, $photoPath, $driver) {
                if ($driver === 'mysql') {
                    DB::statement('SET FOREIGN_KEY_CHECKS=0');
                }

                try {
                    $schoolIds = $this->pluckIds('schools', 'id', 'user_id', $userId);
                    $parentIds = array_values(array_unique(array_merge(
                        $this->pluckIds('parents', 'id', 'user_id', $userId),
                        $this->pluckIds('parents', 'id', 'login_user_id', $userId)
                    )));
                    $driverIds = array_values(array_unique(array_merge(
                        $this->pluckIds('drivers', 'id', 'user_id', $userId),
                        $this->pluckIds('drivers', 'id', 'login_user_id', $userId)
                    )));
                    $vehicleIds = $this->pluckIds('vehicles', 'id', 'user_id', $userId);
                    $routeIds = $this->pluckIds('routes', 'id', 'user_id', $userId);

                    $childIds = $this->pluckIds('children', 'id', 'user_id', $userId);
                    if (!empty($parentIds)) {
                        $childIds = array_values(array_unique(array_merge(
                            $childIds,
                            $this->pluckIdsWhereIn('children', 'id', 'parent_id', $parentIds)
                        )));
                    }
                    if (!empty($schoolIds)) {
                        $childIds = array_values(array_unique(array_merge(
                            $childIds,
                            $this->pluckIdsWhereIn('children', 'id', 'school_id', $schoolIds)
                        )));
                    }

                    $this->deleteFromTableWhereIn('child_trip_pins', 'child_id', $childIds);
                    $this->deleteFromTableWhereIn('subscription_payments', 'child_subscription_id', $this->pluckIdsWhereIn('child_subscriptions', 'id', 'child_id', $childIds));
                    $this->deleteFromTableWhereIn('child_subscriptions', 'child_id', $childIds);
                    $this->deleteFromTableWhereIn('leave_requests', 'child_id', $childIds);
                    $this->deleteFromTableWhereIn('bookings', 'child_id', $childIds);
                    $this->deleteFromTableWhereIn('children', 'id', $childIds);

                    $this->deleteFromTableWhereIn('leave_requests', 'parent_id', $parentIds);
                    $this->deleteFromTableWhereIn('support_requests', 'parent_id', $parentIds);
                    $this->deleteFromTableWhereIn('emergency_contacts', 'parent_id', $parentIds);
                    $this->deleteFromTableWhereIn('parent_profiles', 'parent_id', $parentIds);
                    $this->deleteFromTableWhereIn('parents', 'id', $parentIds);

                    $this->deleteFromTableWhereIn('emergency_incidents', 'driver_id', $driverIds);
                    $this->deleteFromTableWhereIn('ratings', 'driver_id', $driverIds);
                    $this->deleteFromTableWhereIn('driver_vehicle_histories', 'driver_id', $driverIds);
                    if (!empty($driverIds) && Schema::hasTable('routes') && Schema::hasColumn('routes', 'driver_id')) {
                        DB::table('routes')->whereIn('driver_id', $driverIds)->update(['driver_id' => null]);
                    }
                    if (!empty($driverIds) && Schema::hasTable('vehicles') && Schema::hasColumn('vehicles', 'driver_id')) {
                        DB::table('vehicles')->whereIn('driver_id', $driverIds)->update(['driver_id' => null]);
                    }
                    $this->deleteFromTableWhereIn('drivers', 'id', $driverIds);

                    $this->deleteFromTableWhereIn('stops_pickup', 'route_id', $routeIds);
                    $this->deleteFromTableWhereIn('bookings', 'route_id', $routeIds);
                    $this->deleteFromTableWhereIn('routes', 'id', $routeIds);

                    $this->deleteFromTableWhereIn('driver_vehicle_histories', 'vehicle_id', $vehicleIds);
                    $this->deleteFromTableWhereIn('emergency_incidents', 'vehicle_id', $vehicleIds);
                    $this->deleteFromTableWhereIn('vehicles', 'id', $vehicleIds);

                    $this->deleteByColumn('emergency_types', 'user_id', $userId);
                    $this->deleteByColumn('vehicle_types', 'user_id', $userId);
                    $this->deleteByColumn('package_details', 'user_id', $userId);
                    $this->deleteByColumn('custom_route_locations', 'user_id', $userId);
                    $this->deleteByColumn('emergency_incidents', 'user_id', $userId);
                    $this->deleteByColumn('ratings', 'user_id', $userId);
                    $this->deleteByColumn('bookings', 'user_id', $userId);
                    $this->deleteByColumn('stops_pickup', 'user_id', $userId);
                    $this->deleteByColumn('driver_vehicle_histories', 'user_id', $userId);
                    $this->deleteByColumn('leave_requests', 'user_id', $userId);
                    $this->deleteByColumn('support_requests', 'user_id', $userId);
                    $this->deleteByColumn('emergency_contacts', 'user_id', $userId);
                    $this->deleteByColumn('parent_profiles', 'user_id', $userId);
                    $this->deleteByColumn('device_tokens', 'user_id', $userId);
                    $this->deleteByColumn('mobile_notifications', 'user_id', $userId);
                    $this->deleteByColumn('push_notification_settings', 'user_id', $userId);
                    $this->deleteByColumn('push_notification_event_logs', 'user_id', $userId);
                    $this->deleteByColumn('child_subscriptions', 'created_by_user_id', $userId);
                    $this->deleteByColumn('subscription_payments', 'collected_by_user_id', $userId);
                    $this->deleteByColumn('otps', 'user_id', $userId);
                    $this->deleteByColumn('email_details', 'user_id', $userId);

                    if (!empty($schoolIds)) {
                        $this->deleteFromTableWhereIn('schools', 'id', $schoolIds);
                    }

                    if ($photoPath !== '' && !str_contains($photoPath, 'default-user-avatar.svg')) {
                        Storage::disk('public')->delete($photoPath);
                    }

                    $user->delete();
                } finally {
                    if ($driver === 'mysql') {
                        DB::statement('SET FOREIGN_KEY_CHECKS=1');
                    }
                }
            });
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function softDeleteUserWithRelatedData(User $user): void
    {
        try {
            $userId = (int) ($user->id ?? 0);
            if ($userId <= 0) {
                return;
            }

            DB::transaction(function () use ($user, $userId) {
                $schoolIds = $this->pluckIds('schools', 'id', 'user_id', $userId);
                $parentIds = array_values(array_unique(array_merge(
                    $this->pluckIds('parents', 'id', 'user_id', $userId),
                    $this->pluckIds('parents', 'id', 'login_user_id', $userId)
                )));
                $driverIds = array_values(array_unique(array_merge(
                    $this->pluckIds('drivers', 'id', 'user_id', $userId),
                    $this->pluckIds('drivers', 'id', 'login_user_id', $userId)
                )));
                $routeIds = $this->pluckIds('routes', 'id', 'user_id', $userId);

                $childIds = $this->pluckIds('children', 'id', 'user_id', $userId);
                if (!empty($parentIds)) {
                    $childIds = array_values(array_unique(array_merge(
                        $childIds,
                        $this->pluckIdsWhereIn('children', 'id', 'parent_id', $parentIds)
                    )));
                }
                if (!empty($schoolIds)) {
                    $childIds = array_values(array_unique(array_merge(
                        $childIds,
                        $this->pluckIdsWhereIn('children', 'id', 'school_id', $schoolIds)
                    )));
                }

                $this->markTableDeletedByColumn('schools', 'user_id', $userId);
                $this->markTableDeletedByColumn('emergency_types', 'user_id', $userId);
                $this->markTableDeletedByColumn('vehicle_types', 'user_id', $userId);
                $this->markTableDeletedByColumn('vehicles', 'user_id', $userId);
                $this->markTableDeletedByColumn('drivers', 'user_id', $userId);
                $this->markTableDeletedByColumn('drivers', 'login_user_id', $userId);
                $this->markTableDeletedByColumn('routes', 'user_id', $userId);
                $this->markTableDeletedByColumn('package_details', 'user_id', $userId);
                $this->markTableDeletedByColumn('stops_pickup', 'user_id', $userId);
                $this->markTableDeletedByColumn('driver_vehicle_histories', 'user_id', $userId);
                $this->markTableDeletedByColumn('parents', 'user_id', $userId);
                $this->markTableDeletedByColumn('parents', 'login_user_id', $userId);
                $this->markTableDeletedByColumn('children', 'user_id', $userId);
                $this->markTableDeletedByColumn('ratings', 'user_id', $userId);
                $this->markTableDeletedByColumn('emergency_incidents', 'user_id', $userId);
                $this->markTableDeletedByColumn('bookings', 'user_id', $userId);
                $this->markTableDeletedByColumn('leave_requests', 'user_id', $userId);
                $this->markTableDeletedByColumn('support_requests', 'user_id', $userId);
                $this->markTableDeletedByColumn('emergency_contacts', 'user_id', $userId);
                $this->markTableDeletedByColumn('parent_profiles', 'user_id', $userId);

                $this->markTableDeletedWhereIn('parents', 'id', $parentIds);
                $this->markTableDeletedWhereIn('children', 'id', $childIds);
                $this->markTableDeletedWhereIn('children', 'parent_id', $parentIds);
                $this->markTableDeletedWhereIn('children', 'school_id', $schoolIds);
                $this->markTableDeletedWhereIn('bookings', 'school_id', $schoolIds);
                $this->markTableDeletedWhereIn('bookings', 'child_id', $childIds);
                $this->markTableDeletedWhereIn('leave_requests', 'parent_id', $parentIds);
                $this->markTableDeletedWhereIn('leave_requests', 'child_id', $childIds);
                $this->markTableDeletedWhereIn('support_requests', 'parent_id', $parentIds);
                $this->markTableDeletedWhereIn('emergency_contacts', 'parent_id', $parentIds);
                $this->markTableDeletedWhereIn('parent_profiles', 'parent_id', $parentIds);
                $this->markTableDeletedWhereIn('emergency_incidents', 'driver_id', $driverIds);
                $this->markTableDeletedWhereIn('ratings', 'driver_id', $driverIds);
                $this->markTableDeletedWhereIn('driver_vehicle_histories', 'driver_id', $driverIds);
                $this->markTableDeletedWhereIn('routes', 'driver_id', $driverIds);
                $this->markTableDeletedWhereIn('stops_pickup', 'route_id', $routeIds);

                $user->deleted = 1;
                $user->save();
            });
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function pluckIds(string $table, string $idColumn, string $filterColumn, int $value): array
    {
        try {
            if ($value <= 0 || !Schema::hasTable($table) || !Schema::hasColumn($table, $idColumn) || !Schema::hasColumn($table, $filterColumn)) {
                return [];
            }

            return DB::table($table)
                ->where($filterColumn, $value)
                ->pluck($idColumn)
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->values()
                ->all();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function pluckIdsWhereIn(string $table, string $idColumn, string $filterColumn, array $values): array
    {
        try {
            $values = array_values(array_unique(array_filter(array_map('intval', $values), fn ($id) => $id > 0)));
            if (empty($values) || !Schema::hasTable($table) || !Schema::hasColumn($table, $idColumn) || !Schema::hasColumn($table, $filterColumn)) {
                return [];
            }

            return DB::table($table)
                ->whereIn($filterColumn, $values)
                ->pluck($idColumn)
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->values()
                ->all();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function deleteByColumn(string $table, string $column, int $value): void
    {
        try {
            if ($value <= 0 || !Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
                return;
            }

            DB::table($table)->where($column, $value)->delete();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function deleteFromTableWhereIn(string $table, string $column, array $values): void
    {
        try {
            $values = array_values(array_unique(array_filter(array_map('intval', $values), fn ($id) => $id > 0)));
            if (empty($values) || !Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
                return;
            }

            DB::table($table)->whereIn($column, $values)->delete();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function markTableDeletedByColumn(string $table, string $column, int $value): void
    {
        try {
            if ($value <= 0 || !Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
                return;
            }

            $this->markTableDeletedQuery(DB::table($table)->where($column, $value), $table);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function markTableDeletedWhereIn(string $table, string $column, array $values): void
    {
        try {
            $values = array_values(array_unique(array_filter(array_map('intval', $values), fn ($id) => $id > 0)));
            if (empty($values) || !Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
                return;
            }

            $this->markTableDeletedQuery(DB::table($table)->whereIn($column, $values), $table);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function markTableDeletedQuery($query, string $table): void
    {
        try {
            $updates = [];

            if (Schema::hasColumn($table, 'deleted')) {
                $updates['deleted'] = 1;
            }

            if (Schema::hasColumn($table, 'deleted_at')) {
                $updates['deleted_at'] = now();
            }

            if (Schema::hasColumn($table, 'updated_at')) {
                $updates['updated_at'] = now();
            }

            if (!empty($updates)) {
                $query->update($updates);
            }
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }
}
