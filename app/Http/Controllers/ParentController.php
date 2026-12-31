<?php
namespace App\Http\Controllers;

use App\Helpers\ImageHelper;
use App\Mail\UserCredentialsMail;
use App\Models\Child;
use App\Models\ChildSubscription;
use App\Models\Parents;
use App\Models\Route;
use App\Models\School;
use App\Models\State;
use App\Models\StopPickup;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use App\Support\AadhaarFormat;

class ParentController extends Controller
{
    private const AADHAAR_ATTRIBUTES = [
        'father_aadhaar_number' => 'Father Aadhaar Card Number',
        'mother_aadhaar_number' => 'Mother Aadhaar Card Number',
        'father_adhaar_card_image' => 'Father Aadhaar Card Front Image',
        'father_adhaar_card_back_image' => 'Father Aadhaar Card Back Image',
        'mother_adhaar_card_image' => 'Mother Aadhaar Card Front Image',
        'mother_adhaar_card_back_image' => 'Mother Aadhaar Card Back Image',
    ];

    private function savedBackDocuments(Parents $parent): array
    {
        $documents = [];
        foreach (['father', 'mother'] as $role) {
            $key = $role . '_adhaar_card_back_image';
            $name = trim((string) $parent->{$key});
            if ($name !== '' && basename($name) === $name && is_file(public_path('storage/parent/' . $name))) {
                $documents[$key] = $name;
                $documents[$key . '_url'] = asset('storage/parent/' . rawurlencode($name));
            }
        }

        return $documents;
    }

    private function aadhaarDocumentRules(string $presenceRule, int $minWidth, int $minHeight, string $label): array
    {
        try {
            return [
                $presenceRule,
                'file',
                'max:20480',
                function ($attribute, $value, $fail) use ($minWidth, $minHeight, $label) {
                    $extension = strtolower((string) $value->getClientOriginalExtension());
                    $mimeType = strtolower((string) $value->getMimeType());
                    $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'bmp', 'gif', 'pdf'];
                    $allowedPdfMimeTypes = [
                        'application/pdf',
                        'application/x-pdf',
                        'application/acrobat',
                        'applications/vnd.pdf',
                        'text/pdf',
                        'text/x-pdf',
                    ];

                    $isAllowedImage = in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp', 'image/bmp', 'image/x-ms-bmp', 'image/gif'], true)
                        && in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'bmp', 'gif'], true);
                    $isAllowedPdf = $extension === 'pdf' && in_array($mimeType, $allowedPdfMimeTypes, true);

                    if (! in_array($extension, $allowedExtensions, true) || (! $isAllowedPdf && ! $isAllowedImage)) {
                        $fail("{$label} must be a JPG, JPEG, PNG, WEBP, BMP, GIF image or PDF file.");
                        return;
                    }

                    if (! $value || ! ImageHelper::isImageFile($value)) {
                        return;
                    }

                    if (! ImageHelper::meetsMinimumDimensions($value, $minWidth, $minHeight)) {
                        $fail("{$label} must be at least {$minWidth} x {$minHeight} pixels when uploading an image.");
                    }
                },
            ];
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function cascadeDeleteParentDependencies(array $parentIds): void
    {
        try {
            $parentIds = array_values(array_filter(array_map('intval', $parentIds), fn ($id) => $id > 0));
            if (empty($parentIds)) {
                return;
            }

            $childIds = Child::query()
                ->whereIn('parent_id', $parentIds)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->values()
                ->all();

            Parents::query()->whereIn('id', $parentIds)->update(['deleted' => 1]);

            if (!empty($childIds)) {
                Child::query()->whereIn('id', $childIds)->update(['deleted' => 1]);

                $subscriptionIds = ChildSubscription::query()
                    ->whereIn('child_id', $childIds)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->filter(fn ($id) => $id > 0)
                    ->values()
                    ->all();

                if (!empty($subscriptionIds)) {
                    if (Schema::hasColumn('subscription_payments', 'deleted')) {
                        SubscriptionPayment::query()
                            ->whereIn('child_subscription_id', $subscriptionIds)
                            ->update(['deleted' => 1]);
                    } else {
                        SubscriptionPayment::query()
                            ->whereIn('child_subscription_id', $subscriptionIds)
                            ->delete();
                    }
                }

                if (Schema::hasColumn('child_subscriptions', 'deleted')) {
                    ChildSubscription::query()
                        ->whereIn('child_id', $childIds)
                        ->update(['deleted' => 1]);
                } else {
                    ChildSubscription::query()
                        ->whereIn('child_id', $childIds)
                        ->delete();
                }
            }
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }


    private function applySchoolPanelScopeForChildFlow($query, Request $request)
    {
        try {
            $currentSchool = $request->attributes->get('current_school');
            if (is_object($currentSchool) && isset($currentSchool->id) && is_numeric($currentSchool->id)) {
                return $query->where('school_id', (int) $currentSchool->id);
            }

            $resolvedSchoolId = $this->resolveSchoolIdForSchoolUser($request);
            if ($resolvedSchoolId) {
                return $query->where('school_id', $resolvedSchoolId);
            }

            return $this->applyActorScope($query, $request);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function resolveSchoolIdForSchoolUser(Request $request): ?int
    {
        try {
            $actor = Auth::user();
            if (! $actor || ! method_exists($actor, 'isSchool') || ! $actor->isSchool()) {
                return null;
            }

            $schoolSlug = trim((string) $request->route('schoolSlug'));
            $schoolQuery = School::query()->where('deleted', 0)->where('status', 1);

            if ($schoolSlug !== '') {
                $schoolQuery->where('slug', $schoolSlug);
            } else {
                $schoolQuery->where('user_id', (int) $actor->id);
            }

            $schoolId = $schoolQuery->orderByDesc('id')->value('id');
            return $schoolId ? (int) $schoolId : null;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function getAccessibleRouteOptionsForChildFlow(Request $request)
    {
        try {
            $query = Route::select('id', 'name', 'school_id', 'route_json')
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                });

            $this->applySchoolPanelScopeForChildFlow($query, $request);

            return $query->orderBy('name')->get();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function getAccessibleStopPickupOptionsForChildFlow(Request $request)
    {
        try {
            \App\Support\ActivityContext::syncPickupOptions(
                fn () => $this->syncRoutePickupSelectionsForChildFlow($request, $this->getAccessibleRouteOptionsForChildFlow($request))
            );

            $query = StopPickup::select('id', 'route_id', 'pickup_name', 'stop_name')
                ->where('status', 1)
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                });

            $this->applySchoolPanelScopeForChildFlow($query, $request);

            return $query
                ->orderBy('pickup_name')
                ->orderBy('stop_name')
                ->get();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function getAccessibleParentForChildPinFlow(int $parentId, Request $request): Parents
    {
        try {
            $parentQuery = Parents::query()
                ->where('id', $parentId)
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                });

            $actor = $this->resolveActor($request);
            $isSchoolUser = $actor && method_exists($actor, 'isSchool') && $actor->isSchool();
            $schoolId = $this->resolveSchoolIdForSchoolUser($request);

            if ($isSchoolUser && $schoolId) {
                $parentQuery->whereHas('children', function ($childQuery) use ($schoolId) {
                    $childQuery->where('school_id', $schoolId)
                        ->where(function ($q) {
                            $q->where('deleted', 0)->orWhereNull('deleted');
                        });
                });
            } else {
                $this->applyActorScope($parentQuery, $request);
            }

            return $parentQuery->firstOrFail();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function syncRoutePickupSelectionsForChildFlow(Request $request, $routes): void
    {
        try {
            foreach ($routes as $route) {
                $routeJson = is_array($route->route_json ?? null) ? $route->route_json : [];
                $endPoint = $this->normalizeRoutePointForChildFlow($routeJson['end_point'] ?? null, false);
                $pickupPoints = collect((array) ($routeJson['pickup_points'] ?? []))
                    ->map(fn ($point) => $this->normalizeRoutePointForChildFlow($point, false))
                    ->filter()
                    ->values();

                if ($pickupPoints->isEmpty()) {
                    continue;
                }

                foreach ($pickupPoints as $index => $pickupPoint) {
                    $query = StopPickup::query()
                        ->where('route_id', $route->id)
                        ->where('pickup_name', $pickupPoint['name'])
                        ->where(function ($q) {
                            $q->where('deleted', 0)->orWhereNull('deleted');
                        });
                    $this->applyActorScope($query, $request);

                    $payload = [
                        'user_id'        => $this->resolveActorUserId($request),
                        'route_id'       => $route->id,
                        'pickup_name'    => $pickupPoint['name'],
                        'stop_name'      => $endPoint['name'] ?? null,
                        'latitude'       => $pickupPoint['latitude'],
                        'longitude'      => $pickupPoint['longitude'],
                        'sequence_order' => $pickupPoint['sequence'] ?? ($index + 2),
                        'deleted'        => 0,
                    ];

                    $existing = $query->first();
                    if ($existing) {
                        $existing->update($payload);
                        continue;
                    }

                    StopPickup::create(['status' => 0, ...$payload]);
                }
            }
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function normalizeRoutePointForChildFlow($point, bool $coordinatesRequired = true): ?array
    {
        try {
            if (! is_array($point)) {
                return null;
            }

            $name = trim((string) ($point['name'] ?? $point['address'] ?? ''));
            $latitude = $point['lat'] ?? $point['latitude'] ?? null;
            $longitude = $point['lng'] ?? $point['lon'] ?? $point['longitude'] ?? null;

            if ($name === '') {
                return null;
            }

            if ($coordinatesRequired && (! is_numeric($latitude) || ! is_numeric($longitude))) {
                return null;
            }

            return [
                'name' => $name,
                'latitude' => is_numeric($latitude) ? (float) $latitude : null,
                'longitude' => is_numeric($longitude) ? (float) $longitude : null,
                'sequence' => is_numeric($point['sequence'] ?? null) ? (int) $point['sequence'] : null,
            ];
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Display Child And Parent listing page.
     * created by ns
     */

    public function index()
    {
        try {
            return view('parent.index');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Fetch cities based on selected state.
     * created by ns
     */
    public function getCities(Request $request)
    {
        try {
            $request->validate([
                'state' => 'required|string|max:255',
            ]);

            $state = trim((string) $request->state);

            $cacheKey = 'india_state_cities_' . md5(strtolower($state));
            $cities = Cache::remember($cacheKey, now()->addDays(7), function () use ($state) {
                return $this->fetchCitiesByState($state);
            });

            return response()->json([
                'success' => true,
                'cities'  => $cities,
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function fetchCitiesByState(string $state): array
    {
        try {
            $endpoint = 'https://countriesnow.space/api/v0.1/countries/state/cities';

            $requests = [
                Http::acceptJson()
                    ->connectTimeout(6)
                    ->timeout(15)
                    ->retry(2, 300)
                    ->post($endpoint, [
                        'country' => 'India',
                        'state'   => $state,
                    ]),
                Http::asForm()
                    ->acceptJson()
                    ->connectTimeout(6)
                    ->timeout(15)
                    ->retry(1, 300)
                    ->post($endpoint, [
                        'country' => 'India',
                        'state'   => $state,
                    ]),
            ];

            foreach ($requests as $response) {
                if (! $response->successful()) {
                    continue;
                }

                $payload = $response->json();
                $cities  = data_get($payload, 'data', []);

                if (is_array($cities)) {
                    $cities = array_values(array_unique(array_filter(array_map(function ($city) {
                        return trim((string) $city);
                    }, $cities))));
                    sort($cities);
                    return $cities;
                }
            }

            Log::warning('Parent getCities failed to load cities', ['state' => $state]);
            return [];
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Display Child And Parent create form.
     * created by ns
     */
    public function create()
    {
        try {
            $states = State::orderBy('name')->get();
            $existingParents = Auth::user()->accessibleParents()
                ->select([
                    'id',
                    'father_name',
                    'mother_name',
                    'contact_number',
                    'alternative_contact_number',
                    'emergency_contact',
                    'email',
                    'login_user_id',
                    'address_1',
                    'address_2',
                    'state',
                    'city',
                    'pincode',
                    'father_aadhaar_number',
                    'mother_aadhaar_number',
                    'current_address',
                    'father_adhaar_card_image',
                    'father_adhaar_card_back_image',
                    'mother_adhaar_card_image',
                    'mother_adhaar_card_back_image',
                ])
                ->with(['loginUser:id,username,email'])
                ->where('deleted', 0)
                ->where('status', 1)
                ->orderBy('father_name')
                ->get()
                ->map(function ($parent) {
                    $fatherImagePath = $parent->father_adhaar_card_image
                        ? public_path('storage/parent/' . $parent->father_adhaar_card_image)
                        : null;
                    $motherImagePath = $parent->mother_adhaar_card_image
                        ? public_path('storage/parent/' . $parent->mother_adhaar_card_image)
                        : null;

                    return [
                        'id' => (int) $parent->id,
                        'father_name' => (string) ($parent->father_name ?? ''),
                        'mother_name' => (string) ($parent->mother_name ?? ''),
                        'contact_number' => (string) ($parent->contact_number ?? ''),
                        'alternative_contact_number' => (string) ($parent->alternative_contact_number ?? ''),
                        'emergency_contact' => (string) $parent->emergency_contact,
                        'email' => (string) ($parent->loginUser->email ?? $parent->email ?? ''),
                        'login_username' => (string) ($parent->loginUser->username ?? ''),
                        'address_1' => (string) ($parent->address_1 ?? ''),
                        'address_2' => (string) ($parent->address_2 ?? ''),
                        'state' => (string) ($parent->state ?? ''),
                        'city' => (string) ($parent->city ?? ''),
                        'pincode' => (string) ($parent->pincode ?? ''),
                        'father_aadhaar_number' => AadhaarFormat::format($parent->father_aadhaar_number, ''),
                        'mother_aadhaar_number' => AadhaarFormat::format($parent->mother_aadhaar_number, ''),
                        'current_address' => (string) ($parent->current_address ?? ''),
                        ...$this->savedBackDocuments($parent),
                        'father_adhaar_card_image' => (string) ($parent->father_adhaar_card_image ?? ''),
                        'father_adhaar_card_image_url' => $parent->father_adhaar_card_image
                            ? asset('storage/parent/' . ltrim((string) $parent->father_adhaar_card_image, '/'))
                            : null,
                        'mother_adhaar_card_image' => (string) ($parent->mother_adhaar_card_image ?? ''),
                        'mother_adhaar_card_image_url' => $parent->mother_adhaar_card_image
                            ? asset('storage/parent/' . ltrim((string) $parent->mother_adhaar_card_image, '/'))
                            : null,
                    ];
                })
                ->filter(function ($parent) {
                    return trim((string) ($parent['email'] ?? '')) !== '';
                })
                ->unique(function ($parent) {
                    return mb_strtolower(trim((string) ($parent['email'] ?? '')));
                })
                ->values();

            return view('parent.create', compact('states', 'existingParents'));
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }
    public function findExistingParent(Request $request)
    {
        try {
            $request->validate([
                'login_username' => 'required|string|max:255',
            ]);
            $lookupValue = trim((string) $request->input('login_username'));
            $loginUser = User::query()
                ->where(function ($query) use ($lookupValue) {
                    $query->where('username', $lookupValue)
                        ->orWhere('email', $lookupValue);
                })
                ->where(function ($query) {
                    $query->where('deleted', 0)->orWhereNull('deleted');
                })
                ->orderBy('id')
                ->first();
            if (! $loginUser) {
                return response()->json([
                    'success' => false,
                    'message' => 'Existing parent not found for this login username.',
                ], 404);
            }
            $parentQuery = Auth::user()->accessibleParents()
                ->where(function ($query) use ($loginUser) {
                    $query->where('login_user_id', $loginUser->id)
                        ->orWhere('email', $loginUser->email);
                })
                ->where(function ($query) {
                    $query->where('deleted', 0)->orWhereNull('deleted');
                })
                ->orderBy('id');
            $parent = $parentQuery->first();
            if (! $parent) {
                return response()->json([
                    'success' => false,
                    'message' => 'Parent record not found for this login username.',
                ], 404);
            }
            $fatherImagePath = $parent->father_adhaar_card_image
                ? public_path('storage/parent/' . $parent->father_adhaar_card_image)
                : null;
            $motherImagePath = $parent->mother_adhaar_card_image
                ? public_path('storage/parent/' . $parent->mother_adhaar_card_image)
                : null;
            $fatherImageUrl = $fatherImagePath && file_exists($fatherImagePath)
                ? asset('storage/parent/' . $parent->father_adhaar_card_image)
                : null;
            $motherImageUrl = $motherImagePath && file_exists($motherImagePath)
                ? asset('storage/parent/' . $parent->mother_adhaar_card_image)
                : null;

            return response()->json([
                'success' => true,
                'parent' => [
                    'id' => (int) $parent->id,
                    'father_name' => (string) ($parent->father_name ?? ''),
                    'mother_name' => (string) ($parent->mother_name ?? ''),
                    'contact_number' => (string) ($parent->contact_number ?? ''),
                    'alternative_contact_number' => (string) ($parent->alternative_contact_number ?? ''),
                    'emergency_contact' => (string) $parent->emergency_contact,
                    'email' => (string) ($loginUser->email ?? $parent->email ?? ''),
                    'login_username' => (string) ($loginUser->username ?? ''),
                    'address_1' => (string) ($parent->address_1 ?? ''),
                    'address_2' => (string) ($parent->address_2 ?? ''),
                    'state' => (string) ($parent->state ?? ''),
                    'city' => (string) ($parent->city ?? ''),
                    'pincode' => (string) ($parent->pincode ?? ''),
                    'father_aadhaar_number' => AadhaarFormat::format($parent->father_aadhaar_number, ''),
                    'mother_aadhaar_number' => AadhaarFormat::format($parent->mother_aadhaar_number, ''),
                    'current_address' => (string) ($parent->current_address ?? ''),
                    'father_adhaar_card_image' => (string) ($parent->father_adhaar_card_image ?? ''),
                    ...$this->savedBackDocuments($parent),
                    'father_adhaar_card_image_url' => $fatherImageUrl,
                    'mother_adhaar_card_image' => (string) ($parent->mother_adhaar_card_image ?? ''),
                    'mother_adhaar_card_image_url' => $motherImageUrl,
                ],
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Store Child And Parent data.
     * created by ns
     */
    public function store(Request $request)
{
    try {
        DB::beginTransaction();

        try {
            $request->merge([
                'father_aadhaar_number' => AadhaarFormat::normalize($request->input('father_aadhaar_number')),
                'mother_aadhaar_number' => AadhaarFormat::normalize($request->input('mother_aadhaar_number')),
            ]);

            $isExistingRegisteredParent = $request->input('existing_registered_parent', 'no') === 'yes';
            $backPresence = $isExistingRegisteredParent ? 'nullable' : 'required';
            $request->validate([
                'existing_registered_parent' => 'nullable|in:yes,no',
                'existing_parent_id'          => 'nullable|integer|exists:parents,id',
                'father_name'                => 'required|string|max:255',
                'mother_name'                => 'required|string|max:255',
                'contact_number'             => 'required|digits_between:10,11',
                'alternative_contact_number' => 'nullable|digits_between:10,11',
                'emergency_contact' => 'nullable|digits_between:10,11',
                'email'                      => 'required|email|max:255',
                'current_address'            => 'nullable|string|max:1000',
                'address_1'                  => 'required|string',
                'address_2'                  => 'nullable|string',
                'city'                       => 'required|string',
                'state'                      => 'required|string',
                'pincode'                    => 'required|string|digits:6',
                'father_aadhaar_number'      => 'required|string|size:12',
                'mother_aadhaar_number'      => 'required|string|size:12',
                'father_adhaar_card_image'   => $this->aadhaarDocumentRules('nullable', 800, 600, 'Father Aadhaar image'),
                'father_adhaar_card_back_image' => $this->aadhaarDocumentRules($backPresence, 800, 600, 'Father Aadhaar back image'),
                'mother_adhaar_card_image'   => $this->aadhaarDocumentRules('nullable', 800, 600, 'Mother Aadhaar image'),
                'mother_adhaar_card_back_image' => $this->aadhaarDocumentRules($backPresence, 800, 600, 'Mother Aadhaar back image'),
                'login_username'             => 'required|string|min:4|max:255',
                'password'                   => 'nullable|string|min:8|same:password_confirmation',
                'password_confirmation'      => 'nullable|string|min:8',
                'child_id'                   => 'nullable|integer|exists:children,id',
            ], [], self::AADHAAR_ATTRIBUTES);

            $existingParentId = $request->input('existing_registered_parent', 'no') === 'yes'
                ? (int) $request->input('existing_parent_id')
                : null;
            $this->validateGlobalAadhaarUniqueness([
                [
                    'field' => 'father_aadhaar_number',
                    'number' => $request->input('father_aadhaar_number'),
                    'ignore' => ['table' => 'parents', 'column' => 'father_aadhaar_number', 'id' => $existingParentId],
                ],
                [
                    'field' => 'mother_aadhaar_number',
                    'number' => $request->input('mother_aadhaar_number'),
                    'ignore' => ['table' => 'parents', 'column' => 'mother_aadhaar_number', 'id' => $existingParentId],
                ],
            ]);

            $plainPassword = trim((string) $request->input('password', ''));

            if (! $isExistingRegisteredParent && $plainPassword === '') {
                throw ValidationException::withMessages([
                    'password' => ['Password is required for a new parent login user.'],
                ]);
            }

            $loginUser = null;
            $parent = null;
            $oldFatherImage = null;
            $oldFatherBackImage = null;
            $oldMotherImage = null;
            $oldMotherBackImage = null;

            if ($isExistingRegisteredParent) {
                $existingParentId = (int) $request->input('existing_parent_id');
                if ($existingParentId <= 0) {
                    throw ValidationException::withMessages([
                        'existing_parent_id' => ['Please select a valid existing parent.'],
                    ]);
                }

                $parentQuery = Auth::user()->accessibleParents()
                    ->where('id', $existingParentId)
                    ->where(function ($query) {
                        $query->where('deleted', 0)->orWhereNull('deleted');
                    });
                $parent = $parentQuery->first();

                if (! $parent) {
                    throw ValidationException::withMessages([
                        'existing_parent_id' => ['Selected existing parent was not found.'],
                    ]);
                }

                // Reuse only documents belonging to the authorized, selected record.
                $saved = $this->savedBackDocuments($parent);
                $missing = [];
                foreach (['father', 'mother'] as $role) {
                    $back = $role . '_adhaar_card_back_image';
                    if (!$request->hasFile($back) &&
                        (!isset($saved[$back]) || $request->hasFile($role . '_adhaar_card_image'))) {
                        $missing[$back] = [ucfirst($role) . ' Aadhaar Card Back Image is required.'];
                    }
                }
                if ($missing) {
                    throw ValidationException::withMessages($missing);
                }

                $existingLoginUserId = (int) ($parent->login_user_id ?? 0);
                if ($existingLoginUserId <= 0) {
                    $fallbackLoginUser = User::query()
                        ->where(function ($query) use ($request) {
                            $query->where('username', $request->login_username)
                                ->orWhere('email', $request->email);
                        })
                        ->orderBy('id')
                        ->first();
                    $existingLoginUserId = $fallbackLoginUser ? (int) $fallbackLoginUser->id : 0;
                }

                $loginUser = $this->createOrRestoreLoginUser([
                    'existing_user_id' => $existingLoginUserId ?: null,
                    'email' => $request->email,
                    'username' => $request->login_username,
                    'password' => $plainPassword,
                    'role_name' => 'Parent',
                    'first_name' => $request->father_name,
                    'last_name' => $request->mother_name,
                    'mobile' => $request->contact_number,
                ]);

                $oldFatherImage = $parent->father_adhaar_card_image;
                $oldFatherBackImage = $parent->father_adhaar_card_back_image;
                $oldMotherImage = $parent->mother_adhaar_card_image;
                $oldMotherBackImage = $parent->mother_adhaar_card_back_image;

                $parentPayload = [
                    'father_name'                => $request->father_name,
                    'mother_name'                => $request->mother_name,
                    'contact_number'             => $request->contact_number,
                    'alternative_contact_number' => $request->alternative_contact_number,
                    'email'                      => $request->email,
                    'address_1'                  => $request->address_1,
                    'address_2'                  => $request->address_2,
                    'city'                       => $request->city,
                    'state'                      => $request->state,
                    'pincode'                    => $request->pincode,
                    'father_aadhaar_number'      => $request->father_aadhaar_number,
                    'mother_aadhaar_number'      => $request->mother_aadhaar_number,
                ];

                if (Schema::hasColumn('parents', 'login_user_id')) {
                    $parentPayload['login_user_id'] = $loginUser->id;
                }
                if (Schema::hasColumn('parents', 'current_address')) {
                    $parentPayload['current_address'] = $request->current_address;
                }

                $parent->update($parentPayload);
            } else {
                $loginUser = $this->createOrRestoreLoginUser([
                    'email' => $request->email,
                    'username' => $request->login_username,
                    'password' => $plainPassword,
                    'role_name' => 'Parent',
                    'first_name' => $request->father_name,
                    'last_name' => $request->mother_name,
                    'mobile' => $request->contact_number,
                ]);

                $parentPayload = [
                    'user_id'                    => $this->resolveActorUserId($request),
                    'father_name'                => $request->father_name,
                    'mother_name'                => $request->mother_name,
                    'contact_number'             => $request->contact_number,
                    'alternative_contact_number' => $request->alternative_contact_number,
                    'email'                      => $request->email,
                    'address_1'                  => $request->address_1,
                    'address_2'                  => $request->address_2,
                    'city'                       => $request->city,
                    'state'                      => $request->state,
                    'pincode'                    => $request->pincode,
                    'father_aadhaar_number'      => $request->father_aadhaar_number,
                    'mother_aadhaar_number'      => $request->mother_aadhaar_number,
                    'status'                     => 0,
                    'deleted'                    => 0,
                ];
                if (Schema::hasColumn('parents', 'login_user_id')) {
                    $parentPayload['login_user_id'] = $loginUser->id;
                }
                if (Schema::hasColumn('parents', 'current_address')) {
                    $parentPayload['current_address'] = $request->current_address;
                }

                $parent = Parents::create($parentPayload);
            }

            $fatherAdhaar = null;
            if ($request->hasFile('father_adhaar_card_image')) {
                $fatherAdhaar = ImageHelper::upload(
                    $request,
                    'father_adhaar_card_image',
                    'parent',
                    $parent->id,
                    [800, 600],
                    null,
                    false
                );

                if (! $fatherAdhaar) {
                    throw new \Exception('Father Aadhaar upload failed');
                }
            }

            $motherAdhaar = null;
            if ($request->hasFile('mother_adhaar_card_image')) {
                $motherAdhaar = ImageHelper::upload(
                    $request,
                    'mother_adhaar_card_image',
                    'parent',
                    $parent->id,
                    [800, 600],
                    null,
                    false
                );

                if (! $motherAdhaar) {
                    throw new \Exception('Mother Aadhaar upload failed');
                }
            }

            if ($request->hasFile('father_adhaar_card_image')) {
                $parent->father_adhaar_card_image = $fatherAdhaar;
            }

            if ($request->hasFile('father_adhaar_card_back_image')) {
                $fatherAdhaarBack = ImageHelper::upload(
                    $request,
                    'father_adhaar_card_back_image',
                    'parent',
                    $parent->id,
                    [800, 600],
                    null,
                    false
                );

                if (! $fatherAdhaarBack) {
                    throw new \Exception('Father Aadhaar back upload failed');
                }

                $parent->father_adhaar_card_back_image = $fatherAdhaarBack;
            }

            if ($request->hasFile('mother_adhaar_card_image')) {
                $parent->mother_adhaar_card_image = $motherAdhaar;
            }

            if ($request->hasFile('mother_adhaar_card_back_image')) {
                $motherAdhaarBack = ImageHelper::upload(
                    $request,
                    'mother_adhaar_card_back_image',
                    'parent',
                    $parent->id,
                    [800, 600],
                    null,
                    false
                );

                if (! $motherAdhaarBack) {
                    throw new \Exception('Mother Aadhaar back upload failed');
                }

                $parent->mother_adhaar_card_back_image = $motherAdhaarBack;
            }

            if ($request->has('emergency_contact')) {
                $parent->emergency_contact = $request->input('emergency_contact');
            }
            $parent->save();

            $childId = $request->filled('child_id') ? (int) $request->input('child_id') : null;
            if ($childId) {
                $childQuery = Child::query()
                    ->where('id', $childId)
                    ->where(function ($q) {
                        $q->where('deleted', 0)->orWhereNull('deleted');
                    });
                Auth::user()->restrictChildren($childQuery, true);

                $linkedChild = $childQuery->first();
                if (! $linkedChild) {
                    throw new \Exception('Selected child not found or not accessible for linking.');
                }

                $linkedChild->parent_id = (int) $parent->id;
                $linkedChild->save();
            }

            DB::commit();

            if ($request->hasFile('father_adhaar_card_image') && $oldFatherImage &&
                file_exists(public_path('storage/parent/' . $oldFatherImage))) {
                @unlink(public_path('storage/parent/' . $oldFatherImage));
            }

            if ($request->hasFile('father_adhaar_card_back_image') && $oldFatherBackImage &&
                file_exists(public_path('storage/parent/' . $oldFatherBackImage))) {
                @unlink(public_path('storage/parent/' . $oldFatherBackImage));
            }

            if ($request->hasFile('mother_adhaar_card_image') && $oldMotherImage &&
                file_exists(public_path('storage/parent/' . $oldMotherImage))) {
                @unlink(public_path('storage/parent/' . $oldMotherImage));
            }

            if ($request->hasFile('mother_adhaar_card_back_image') && $oldMotherBackImage &&
                file_exists(public_path('storage/parent/' . $oldMotherBackImage))) {
                @unlink(public_path('storage/parent/' . $oldMotherBackImage));
            }

            if ($plainPassword !== '') {
                $mailTo = (string) $loginUser->email;
                $parentName = trim((string) ($parent->father_name . ' ' . $parent->mother_name));
                $loginIdentifier = (string) ($loginUser->username ?: $loginUser->email);
                $parentId = (int) $parent->id;
                $loginUserId = (int) $loginUser->id;

                dispatch(function () use ($mailTo, $parentName, $loginIdentifier, $plainPassword, $parentId, $loginUserId) {
                    try {
                        Mail::to($mailTo)->send(
                            new UserCredentialsMail(
                                'Parent',
                                $parentName,
                                $loginIdentifier,
                                $plainPassword
                            )
                        );
                    } catch (\Throwable $e) {
                        Log::warning('Parent credentials email send failed', [
                            'parent_id' => $parentId,
                            'user_id' => $loginUserId,
                            'exception_class' => $e::class,
                        ]);
                    }
                })->afterResponse();
            }

            return response()->json([
                'success' => true,
                'message' => 'Parent added successfully',
                'id'      => $parent->id,
            ], 200);

        } catch (ValidationException $e) {

            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => implode('<br>', collect($e->errors())->flatten()->toArray()),
            ], 200);

        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Something went wrong. Please try again later.',
            ], 200);
        }
    } catch (\Throwable $controllerError) {
        report($controllerError);
        throw $controllerError;
    }
}

    /**
     * Display Child And Parent edit form.
     * created by ns
     */
    // Supports both admin routes and school routes under `{schoolSlug}` prefix.
    public function edit($schoolSlugOrId, $id = null)
    {
        try {
            $id = $this->normalizeRouteId($schoolSlugOrId, $id);
            $request = request();
            $child = Parents::where('id', $id)
                ->where('deleted', 0)
                ->firstOrFail();
            $loginUser = null;
            $actor = $this->resolveActor($request);
            $isSchoolUser = $actor && method_exists($actor, 'isSchool') && $actor->isSchool();
            $currentSchoolSlug = (string) $request->route('schoolSlug');

            if ((int) ($child->login_user_id ?? 0) > 0) {
                $loginUser = User::find((int) $child->login_user_id);
            }

            $linkedChildren = Child::where('parent_id', $child->id)
                ->when(!$actor->isAdmin(), fn ($q) => $actor->restrictChildren($q))
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                })
                ->orderByDesc('id')
                ->get(['id', 'child_name', 'secret_pin']);
            $this->attachDisplayPins($linkedChildren);
            $requestedChildId = $request->query('child_id');
            $linkedChildId = null;
            if (is_numeric($requestedChildId) && (int) $requestedChildId > 0) {
                $matchedLinkedChild = $linkedChildren->first(function ($linkedChild) use ($requestedChildId) {
                    return (int) $linkedChild->id === (int) $requestedChildId;
                });
                $linkedChildId = $matchedLinkedChild ? (int) $matchedLinkedChild->id : null;
            }
            if (! $linkedChildId) {
                $linkedChildId = optional($linkedChildren->first())->id;
            }
            $moduleEntityIds = $this->resolveChildModuleEntityIds($linkedChildId ? (int) $linkedChildId : null, $request);
            $moduleEntityIds['parent'] = (int) $child->id;
            $defaultSchoolId = $this->resolveSchoolIdForSchoolUser($request);
            $schoolDataQuery = School::select('id', 'school_name')->where('deleted', 0);
            if ($isSchoolUser && $defaultSchoolId) {
                $schoolDataQuery->where('id', $defaultSchoolId);
            }
            $schoolData = $schoolDataQuery->orderBy('school_name')->get();
            $defaultSchoolName = $defaultSchoolId
                ? (string) School::where('id', $defaultSchoolId)->value('school_name')
                : null;
            $routeData = $this->getAccessibleRouteOptionsForChildFlow($request);
            $stopPickData = $this->getAccessibleStopPickupOptionsForChildFlow($request);

            $states = State::orderBy('name')->get();
            return view('parent.edit', compact(
                'child',
                'states',
                'linkedChildId',
                'linkedChildren',
                'loginUser',
                'isSchoolUser',
                'currentSchoolSlug',
                'moduleEntityIds',
                'schoolData',
                'defaultSchoolId',
                'defaultSchoolName',
                'routeData',
                'stopPickData'
            ));
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Update Child And Parent data.
     * created by ns
     */
    // Supports both admin routes and school routes under `{schoolSlug}` prefix.
    public function update(Request $request, $schoolSlugOrId, $id = null)
 {
    try {
        $id = $this->normalizeRouteId($schoolSlugOrId, $id);
        DB::beginTransaction();
        $expectsJson = $request->expectsJson() || $request->ajax();
        $schoolSlug = is_string($request->route('schoolSlug')) ? $request->route('schoolSlug') : null;
        $isSchoolPanel = filled($schoolSlug);
        $parentIndexRoute = $isSchoolPanel
            ? route('school.parent.index', ['schoolSlug' => $schoolSlug])
            : route('parent.index');

        try {
            $request->merge([
                'father_aadhaar_number' => AadhaarFormat::normalize($request->input('father_aadhaar_number')),
                'mother_aadhaar_number' => AadhaarFormat::normalize($request->input('mother_aadhaar_number')),
            ]);

            $child = Parents::where('id', $id)
                ->where('deleted', 0)
                ->firstOrFail();

            $request->validate([
                'father_name'                => 'required|string|max:255',
                'mother_name'                => 'required|string|max:255',
                'contact_number'             => 'required|digits_between:10,11',
                'alternative_contact_number' => 'nullable|digits_between:10,11',
                'emergency_contact' => 'nullable|digits_between:10,11',
                'email'                      => 'required|email|max:255',
                'login_username'             => 'required|string|min:4|max:255',
                // 'password'                   => 'nullable|string|min:8|same:password_confirmation',
                // 'password_confirmation'      => 'nullable:password|string|min:8',
                'current_address'            => 'nullable|string|max:1000',
                'address_1'                  => 'nullable|string',
                'address_2'                  => 'nullable|string',
                'city'                       => 'required|string',
                'state'                      => 'required|string',
                'pincode'                    => 'required|string|digits:6',
                'father_aadhaar_number'      => 'required|string|size:12',
                'mother_aadhaar_number'      => 'required|string|size:12',
                'father_adhaar_card_image'   => $this->aadhaarDocumentRules('nullable', 800, 600, 'Father Aadhaar image'),
                'father_adhaar_card_back_image' => $this->aadhaarDocumentRules(
                    $child->father_adhaar_card_back_image ? 'nullable' : 'required',
                    800,
                    600,
                    'Father Aadhaar back image'
                ),
                'mother_adhaar_card_image'   => $this->aadhaarDocumentRules('nullable', 800, 600, 'Mother Aadhaar image'),
                'mother_adhaar_card_back_image' => $this->aadhaarDocumentRules(
                    $child->mother_adhaar_card_back_image ? 'nullable' : 'required',
                    800,
                    600,
                    'Mother Aadhaar back image'
                ),
            ], [], self::AADHAAR_ATTRIBUTES);

            $this->validateGlobalAadhaarUniqueness([
                [
                    'field' => 'father_aadhaar_number',
                    'number' => $request->input('father_aadhaar_number'),
                    'ignore' => ['table' => 'parents', 'column' => 'father_aadhaar_number', 'id' => $child->id],
                ],
                [
                    'field' => 'mother_aadhaar_number',
                    'number' => $request->input('mother_aadhaar_number'),
                    'ignore' => ['table' => 'parents', 'column' => 'mother_aadhaar_number', 'id' => $child->id],
                ],
            ]);

            $loginUser = null;
            $existingLoginUserId = (int) ($child->login_user_id ?? 0);
            $plainPassword = trim((string) $request->password);

            if ($existingLoginUserId > 0 || $plainPassword !== '') {
                $loginUser = $this->createOrRestoreLoginUser([
                    'existing_user_id' => $existingLoginUserId ?: null,
                    'email' => $request->email,
                    'username' => $request->login_username,
                    'password' => $plainPassword,
                    'role_name' => 'Parent',
                    'first_name' => $request->father_name,
                    'last_name' => $request->mother_name,
                    'mobile' => $request->contact_number,
                ]);
            } else {
                $matchedLoginUser = User::query()
                    ->where(function ($query) use ($request) {
                        $query->where('email', $request->email)
                            ->orWhere('username', $request->login_username);
                    })
                    ->orderBy('id')
                    ->first();

                if ($matchedLoginUser && (int) ($matchedLoginUser->deleted ?? 0) === 0) {
                    $loginUser = $this->createOrRestoreLoginUser([
                        'existing_user_id' => $matchedLoginUser->id,
                        'email' => $request->email,
                        'username' => $request->login_username,
                        'password' => '',
                        'role_name' => 'Parent',
                        'first_name' => $request->father_name,
                        'last_name' => $request->mother_name,
                        'mobile' => $request->contact_number,
                    ]);
                }
            }

            $oldFatherImage = $child->father_adhaar_card_image;
            $oldFatherBackImage = $child->father_adhaar_card_back_image;
            $oldMotherImage = $child->mother_adhaar_card_image;
            $oldMotherBackImage = $child->mother_adhaar_card_back_image;
            $oldLoginPhoto = $loginUser ? (string) ($loginUser->photo ?? '') : '';

            $child->update([
                'login_user_id'               => \Illuminate\Support\Facades\Schema::hasColumn('parents', 'login_user_id')
                    ? ($loginUser ? $loginUser->id : ($child->login_user_id ?? null))
                    : ($child->login_user_id ?? null),
                'father_name'                => $request->father_name,
                'mother_name'                => $request->mother_name,
                'contact_number'             => $request->contact_number,
                'alternative_contact_number' => $request->alternative_contact_number,
                'email'                      => $request->email,
                'address_1'                  => $request->address_1,
                'address_2'                  => $request->address_2,
                'city'                       => $request->city,
                'state'                      => $request->state,
                'pincode'                    => $request->pincode,
                'father_aadhaar_number'      => $request->father_aadhaar_number,
                'mother_aadhaar_number'      => $request->mother_aadhaar_number,
            ] + (Schema::hasColumn('parents', 'current_address') ? [
                'current_address' => $request->current_address,
            ] : []));

            if ($request->hasFile('father_adhaar_card_image')) {

                $newFatherImage = ImageHelper::upload(
                    $request,
                    'father_adhaar_card_image',
                    'parent',
                    $child->id,
                    [800, 600],
                    null,
                    false
                );

                if (!$newFatherImage) {
                    throw new \Exception('Father Aadhaar Card Image upload failed');
                }

                $child->father_adhaar_card_image = $newFatherImage;

            }

            if ($request->hasFile('mother_adhaar_card_image')) {

                $newMotherImage = ImageHelper::upload(
                    $request,
                    'mother_adhaar_card_image',
                    'parent',
                    $child->id,
                    [800, 600],
                    null,
                    false
                );

                if (!$newMotherImage) {
                    throw new \Exception('Mother Aadhaar Card Image upload failed');
                }

                $child->mother_adhaar_card_image = $newMotherImage;

            }

            if ($request->hasFile('father_adhaar_card_back_image')) {
                $newFatherBackImage = ImageHelper::upload(
                    $request,
                    'father_adhaar_card_back_image',
                    'parent',
                    $child->id,
                    [800, 600],
                    null,
                    false
                );

                if (!$newFatherBackImage) {
                    throw new \Exception('Father Aadhaar Card Back Image upload failed');
                }

                $child->father_adhaar_card_back_image = $newFatherBackImage;
            }

            if ($request->hasFile('mother_adhaar_card_back_image')) {
                $newMotherBackImage = ImageHelper::upload(
                    $request,
                    'mother_adhaar_card_back_image',
                    'parent',
                    $child->id,
                    [800, 600],
                    null,
                    false
                );

                if (!$newMotherBackImage) {
                    throw new \Exception('Mother Aadhaar Card Back Image upload failed');
                }

                $child->mother_adhaar_card_back_image = $newMotherBackImage;
            }

            if ($request->has('emergency_contact')) {
                $child->emergency_contact = $request->input('emergency_contact');
            }
            $child->save();

            DB::commit();

            if (isset($newFatherImage) && $oldFatherImage &&
                file_exists(public_path('storage/parent/' . $oldFatherImage))) {
                unlink(public_path('storage/parent/' . $oldFatherImage));
            }

            if (isset($newFatherBackImage) && $oldFatherBackImage &&
                file_exists(public_path('storage/parent/' . $oldFatherBackImage))) {
                unlink(public_path('storage/parent/' . $oldFatherBackImage));
            }

            if (isset($newMotherImage) && $oldMotherImage &&
                file_exists(public_path('storage/parent/' . $oldMotherImage))) {
                unlink(public_path('storage/parent/' . $oldMotherImage));
            }

            if (isset($newMotherBackImage) && $oldMotherBackImage &&
                file_exists(public_path('storage/parent/' . $oldMotherBackImage))) {
                unlink(public_path('storage/parent/' . $oldMotherBackImage));
            }

            if (isset($profilePhoto) && $oldLoginPhoto !== '' && $oldLoginPhoto !== $profilePhoto) {
                $oldLoginPhotoPath = public_path('storage/' . ltrim($oldLoginPhoto, '/'));
                if (file_exists($oldLoginPhotoPath) && ! str_ends_with(strtolower($oldLoginPhoto), 'default-user.svg')) {
                    @unlink($oldLoginPhotoPath);
                }
            }

            if ($expectsJson) {
                return response()->json([
                    'success' => true,
                    'message' => 'Parent updated successfully',
                    'redirect_url' => $parentIndexRoute,
                ], 200);
            }

            return redirect()
                ->to($parentIndexRoute)
                ->with('success', 'Parent updated successfully');

        } catch (ValidationException $e) {

            DB::rollBack();

            if ($expectsJson) {
                return response()->json([
                    'success' => false,
                    'message' => implode('<br>', collect($e->errors())->flatten()->toArray()),
                ], 200);
            }

            throw $e;

        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            if ($expectsJson) {
                return response()->json([
                    'success' => false,
                    'message' => 'Something went wrong. Please try again later.',
                ], 200);
            }

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Something went wrong. Please try again later.');
        }
    } catch (\Throwable $controllerError) {
        report($controllerError);
        throw $controllerError;
    }
}

    /**
     * Soft delete Child And Parent record.
     * created by ns
     */
    // Supports both admin routes and school routes under `{schoolSlug}` prefix.
    public function destroy($schoolSlugOrId, $id = null)
    {
        try {
            $id = $this->normalizeRouteId($schoolSlugOrId, $id);
            DB::transaction(function () use ($id) {
                Parents::findOrFail($id);
                $this->cascadeDeleteParentDependencies([$id]);
            });

            return response()->json([
                'success' => true,
                'message' => 'Parent deleted Successfully.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Toggle Child And Parent active/inactive status.
     * created by ns
     */
    // Supports both admin routes and school routes under `{schoolSlug}` prefix.
    public function toggleStatus($schoolSlugOrId, $id = null)
    {
        try {
            $id = $this->normalizeRouteId($schoolSlugOrId, $id);
            $Parent         = Parents::findOrFail($id);
            $Parent->status = $Parent->status == 1 ? 0 : 1;
            $Parent->save();

            return response()->json([
                'success' => true,
                'message' => 'Status Updated Successfully.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Regenerate a linked child's PIN from the Parent module.
     */
    public function regenerateChildPin($schoolSlugOrParentId, $parentIdOrChildId = null, $childId = null)
    {
        try {
            $parentId = $childId === null
                ? $this->normalizeRouteId($schoolSlugOrParentId)
                : $this->normalizeRouteId($parentIdOrChildId);
            $childId = $childId === null
                ? $this->normalizeRouteId($parentIdOrChildId)
                : $this->normalizeRouteId($childId);

            $request = request();

            $parent = $this->getAccessibleParentForChildPinFlow($parentId, $request);

            $child = Child::query()
                ->where('id', $childId)
                ->where('parent_id', $parent->id)
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                });
            $this->applySchoolPanelScopeForChildFlow($child, $request);
            $child = $child
                ->firstOrFail();

            $activePin = $this->ensureActiveTripPinForChild($child);
            if ($activePin === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'PIN can be regenerated only after the driver starts the trip.',
                ], 422);
            }

            $newPin = $this->generateChildPin($activePin);

            DB::transaction(function () use ($child, $newPin) {
                if (Schema::hasTable('child_trip_pins')) {
                    DB::table('child_trip_pins')
                        ->where('child_id', $child->id)
                        ->where('expires_at', '>', now())
                        ->update([
                            'pin' => $newPin,
                            'updated_at' => now(),
                        ]);
                }
            });

            return response()->json([
                'success' => true,
                'message' => 'PIN regenerated successfully.',
                'pin' => $newPin,
                'child_id' => (int) $child->id,
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Return the latest visible PINs for a parent's linked children.
     */
    public function currentChildPins($schoolSlugOrParentId, $parentId = null)
    {
        try {
            $parentId = $this->normalizeRouteId($schoolSlugOrParentId, $parentId);
            $request = request();

            $parent = $this->getAccessibleParentForChildPinFlow($parentId, $request);

            $children = Child::query()
                ->where('parent_id', $parent->id)
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                });
            $this->applySchoolPanelScopeForChildFlow($children, $request);
                $children = $children
                ->orderByDesc('id')
                ->get(['id', 'child_name', 'secret_pin']);

            $this->attachDisplayPins($children);

            return response()->json([
                'success' => true,
                'children' => $children->map(function ($child) {
                    return [
                        'id' => (int) $child->id,
                        'pin' => (string) ($child->display_pin ?? ''),
                        'pin_active' => (bool) ($child->pin_active ?? false),
                    ];
                })->values(),
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function generateChildPin(string $currentPin = ''): string
    {
        try {
            $activePins = [];
            if (Schema::hasTable('child_trip_pins')) {
                $activePins = DB::table('child_trip_pins')
                    ->where('expires_at', '>', now())
                    ->pluck('pin')
                    ->map(fn ($pin) => (string) $pin)
                    ->all();
            }

            $usedPins = array_flip($activePins);
            for ($attempt = 0; $attempt < 50; $attempt++) {
                $pin = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
                if ($pin !== $currentPin && ! isset($usedPins[$pin])) {
                    return $pin;
                }
            }

            do {
                $pin = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            } while ($pin === $currentPin);

            return $pin;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function attachDisplayPins($children): void
    {
        try {
            if (! $children || $children->isEmpty()) {
                return;
            }

            $activePins = collect();
            if (Schema::hasTable('child_trip_pins')) {
                $childIds = $children->pluck('id')->map(fn ($id) => (int) $id)->all();
                $activePins = DB::table('child_trip_pins')
                    ->select('child_id', 'pin')
                    ->whereIn('child_id', $childIds)
                    ->where('expires_at', '>', now())
                    ->orderByDesc('id')
                    ->get()
                    ->unique('child_id')
                    ->keyBy(fn ($row) => (int) $row->child_id);
            }

            foreach ($children as $child) {
                $activePin = optional($activePins->get((int) $child->id))->pin;
                if (! $activePin) {
                    $activePin = $this->ensureActiveTripPinForChild($child);
                }

                $child->display_pin = $activePin ?: '';
                $child->pin_active = $child->display_pin !== '';
            }
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function ensureActiveTripPinForChild(Child $child): string
    {
        try {
            if (! Schema::hasTable('child_trip_pins')) {
                return '';
            }

            $activePin = DB::table('child_trip_pins')
                ->where('child_id', (int) $child->id)
                ->where('expires_at', '>', now())
                ->orderByDesc('id')
                ->value('pin');

            if ($activePin !== null && trim((string) $activePin) !== '') {
                return (string) $activePin;
            }

            $trip = $this->findRunningTripForChildPin($child);
            if (! $trip) {
                return '';
            }

            $pin = $this->generateChildPin('');
            DB::table('child_trip_pins')->insert([
                'child_id' => (int) $child->id,
                'trip_id' => $trip['trip_id'],
                'route_id' => $trip['route_id'],
                'driver_user_id' => $trip['driver_user_id'],
                'trip_type' => $trip['trip_type'],
                'pin' => $pin,
                'expires_at' => now()->addHours(12),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $pin;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function findRunningTripForChildPin(Child $child): ?array
    {
        try {
            if (! Schema::hasTable('trips') || ! Schema::hasColumn('trips', 'status')) {
                return null;
            }

            $columns = ['id', 'stops'];
            foreach (['routeId', 'route_id', 'driverId', 'driver_id', 'driver_user_id', 'tripType', 'trip_type'] as $column) {
                if (Schema::hasColumn('trips', $column)) {
                    $columns[] = $column;
                }
            }

            $rows = DB::table('trips')
                ->where('status', 'running')
                ->orderByDesc('id')
                ->limit(10)
                ->get(array_values(array_unique($columns)));

            foreach ($rows as $row) {
                $stops = $row->stops;
                if (is_string($stops)) {
                    $decoded = json_decode($stops, true);
                    $stops = is_array($decoded) ? $decoded : [];
                }

                if (! is_array($stops)) {
                    continue;
                }

                foreach ($stops as $stop) {
                    if (! is_array($stop) || (int) ($stop['childId'] ?? $stop['child_id'] ?? 0) !== (int) $child->id) {
                        continue;
                    }

                    $type = strtolower(trim((string) ($stop['type'] ?? '')));
                    $status = strtolower(trim((string) ($stop['status'] ?? 'pending')));
                    $skipped = ($stop['skipped'] ?? false) === true;

                    if ($type === 'pickup' && $status === 'pending' && ! $skipped) {
                        return [
                            'trip_id' => (int) ($row->id ?? 0) ?: null,
                            'route_id' => (int) ($row->routeId ?? $row->route_id ?? $child->route_id ?? 0) ?: null,
                            'driver_user_id' => (int) ($row->driver_user_id ?? $row->driverId ?? $row->driver_id ?? 0) ?: null,
                            'trip_type' => (string) ($row->tripType ?? $row->trip_type ?? ''),
                        ];
                    }
                }
            }

            return null;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Get active Child And Parent count.
     * created by ns
     */
    public function getActiveCount()
    {
        try {
            $activeCount = Auth::user()->accessibleParents()->where('deleted', 0)
                ->where('status', true)
                ->count();

            return response()->json(['count' => $activeCount]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Delete father adhaar image.
     * created by ns
     */
    public function parentAdhaarImage($id)
    {
        try {
            $parent = Parents::findOrFail($id);
            if ($parent->father_adhaar_card_image) {
                $imagePath = public_path($parent->father_adhaar_card_image);
                if (file_exists($imagePath)) {
                    @unlink($imagePath);
                }
                $parent->father_adhaar_card_image = null;
            $clearedFields = $parent->clearDocumentFieldsFor('father_adhaar_card_image');
                $parent->save();
                return response()->json(['success' => true, 'cleared_fields' => $clearedFields, 'message' => 'Image deleted successfully.']);
            }
            return response()->json(['success' => false, 'message' => 'No image to delete.'], 404);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function parentAdhaarBackImage($id)
    {
        try {
            $parent = Parents::findOrFail($id);
            if ($parent->father_adhaar_card_back_image) {
                $imagePath = public_path('storage/parent/' . $parent->father_adhaar_card_back_image);
                if (file_exists($imagePath)) {
                    @unlink($imagePath);
                }
                $parent->father_adhaar_card_back_image = null;
            $clearedFields = $parent->clearDocumentFieldsFor('father_adhaar_card_back_image');
                $parent->save();
                return response()->json(['success' => true, 'cleared_fields' => $clearedFields, 'message' => 'Image deleted successfully.']);
            }
            return response()->json(['success' => false, 'message' => 'No image to delete.'], 404);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Delete mother adhaar image.
     * created by ns
     */
    public function motherAdhaarImage($id)
    {
        try {
            $parent = Parents::findOrFail($id);
            if ($parent->mother_adhaar_card_image) {
                $imagePath = public_path($parent->mother_adhaar_card_image);
                if (file_exists($imagePath)) {
                    @unlink($imagePath);
                }
                $parent->mother_adhaar_card_image = null;
            $clearedFields = $parent->clearDocumentFieldsFor('mother_adhaar_card_image');
                $parent->save();
                return response()->json(['success' => true, 'cleared_fields' => $clearedFields, 'message' => 'Image deleted successfully.']);
            }
            return response()->json(['success' => false, 'message' => 'No image to delete.'], 404);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function motherAdhaarBackImage($id)
    {
        try {
            $parent = Parents::findOrFail($id);
            if ($parent->mother_adhaar_card_back_image) {
                $imagePath = public_path('storage/parent/' . $parent->mother_adhaar_card_back_image);
                if (file_exists($imagePath)) {
                    @unlink($imagePath);
                }
                $parent->mother_adhaar_card_back_image = null;
            $clearedFields = $parent->clearDocumentFieldsFor('mother_adhaar_card_back_image');
                $parent->save();
                return response()->json(['success' => true, 'cleared_fields' => $clearedFields, 'message' => 'Image deleted successfully.']);
            }
            return response()->json(['success' => false, 'message' => 'No image to delete.'], 404);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Fetch Child And Parent list for DataTable.
     * created by ns
     */
    public function parentList(Request $request)
    {
        try {
            $draw        = $request->input('sEcho');
            $row         = $request->input('iDisplayStart');
            $rowperpage  = $request->input('iDisplayLength');
            $indexColumn = $request->input('iSortCol_0');
            $columnName  = $request->input('mDataProp_' . $indexColumn);

            // Allowed columns for sorting
            if (! in_array($columnName, [
                'id',
                'father_name',
                'mother_name',
                'email',
                'state',
                'city',
                'pincode',
                'father_adhaar_card_image',
                'mother_adhaar_card_image',
                'contact_number',
                'alternative_contact_number',
                'status',
            ])) {
                $columnName = 'id';
            }

            $columnSortOrder = $request->input('sSortDir_0');
            $searchValue     = trim((string) $request->input('sSearch', ''));
            $schoolId        = $this->resolveSchoolIdForSchoolUser($request);

            $query = Auth::user()->accessibleParents()->where(function ($q) {
                $q->where('deleted', 0)->orWhereNull('deleted');
            });
            $query->with(['children' => function ($childQuery) use ($request) {
                Auth::user()->restrictChildren($childQuery);
                $childQuery
                    ->select(['id', 'parent_id', 'child_name', 'school_id'])
                    ->where(function ($q) {
                        $q->where('deleted', 0)->orWhereNull('deleted');
                    });
            }]);

            if ($schoolId) {
                $query->whereHas('children', function ($childQuery) use ($schoolId) {
                    $childQuery
                        ->where('school_id', $schoolId)
                        ->where(function ($q) {
                            $q->where('deleted', 0)->orWhereNull('deleted');
                        });
                });
            }

            $totalRecords = (clone $query)->count();

            if ($searchValue !== '') {
                $matchingSchoolIds = $this->resolveSchoolSearchIds($searchValue)['school_ids'];

                $query->where(function ($q) use ($searchValue, $matchingSchoolIds) {
                    $q->where('father_name', 'like', "%$searchValue%")
                        ->orWhere('mother_name', 'like', "%$searchValue%")
                        ->orWhere('email', 'like', "%$searchValue%")
                        ->orWhere('city', 'like', "%$searchValue%")
                        ->orWhere('state', 'like', "%$searchValue%")
                        ->orWhere('pincode', 'like', "%$searchValue%")
                        ->orWhere('contact_number', 'like', "%$searchValue%")
                        ->orWhere('alternative_contact_number', 'like', "%$searchValue%")
                        ->orWhereHas('children', function ($childQuery) use ($searchValue) {
                            $childQuery->where('child_name', 'like', "%$searchValue%");
                        });

                    if (! empty($matchingSchoolIds)) {
                        $q->orWhereHas('children', function ($childQuery) use ($matchingSchoolIds) {
                            $childQuery->whereIn('school_id', $matchingSchoolIds);
                        });
                    }
                });
            }

            $totalRecordwithFilter = (clone $query)->count();
            $childNames = $this->listingGroupedValue(
                DB::table('children')->whereColumn('children.parent_id', 'parents.id')
                    ->where(fn ($q) => $q->where('children.deleted', 0)->orWhereNull('children.deleted')),
                'children.child_name', 'children.id'
            );
            $schoolNames = $this->listingGroupedValue(
                DB::table('children')->join('schools', 'schools.id', '=', 'children.school_id')
                    ->whereColumn('children.parent_id', 'parents.id')->where('schools.deleted', 0)
                    ->where(fn ($q) => $q->where('children.deleted', 0)->orWhereNull('children.deleted')),
                'schools.school_name', 'children.id'
            );
            $parentDetails = $this->applyListingOrder($query, $request,
                ['id', 'father_name', 'mother_name', 'contact_number', 'email', 'city', 'state', 'pincode', 'status'],
                ['school_name' => $schoolNames, 'children_names' => $childNames])
                ->skip((int) $row)
                ->take((int) $rowperpage)
                ->get();

            $data = [];
            $schoolNameMap = $this->getSchoolNameMapForSchoolIds(
                $parentDetails
                    ->flatMap(function ($parent) {
                        return $parent->children ? $parent->children->pluck('school_id')->all() : [];
                    })
                    ->all()
            );

            foreach ($parentDetails as $parent) {
                $childrenNames = $parent->children
                    ? $parent->children->pluck('child_name')->filter()->unique()->implode(', ')
                    : '';
                $schoolNames = $parent->children
                    ? $parent->children
                        ->pluck('school_id')
                        ->filter(fn ($schoolId) => is_numeric($schoolId) && isset($schoolNameMap[(int) $schoolId]))
                        ->map(fn ($schoolId) => $schoolNameMap[(int) $schoolId])
                        ->unique()
                        ->implode(', ')
                    : '';
                $data[] = [
                    'id'                         => $parent->id,
                    'school_name'                => $schoolNames !== '' ? $schoolNames : '-',
                    'father_name'                => $parent->father_name,
                    'mother_name'                => $parent->mother_name,
                    'children_names'             => $childrenNames !== '' ? $childrenNames : '-',
                    'email'                      => $parent->email,
                    'city'                       => $parent->city,
                    'state'                      => $parent->state,
                    'pincode'                    => $parent->pincode,
                    'contact_number'             => $parent->contact_number,
                    'alternative_contact_number' => $parent->alternative_contact_number,
                    'status'                     => $parent->status,
                ];
            }

            return response()->json([
                "draw"            => intval($draw),
                "recordsTotal"    => $totalRecords,
                "recordsFiltered" => $totalRecordwithFilter,
                "data"            => $data,
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Multi delete Child And Parent records.
     * created by ns
     */
    public function multiDelete(Request $request)
    {
        try {
            $ids = $request->input('ids', []);

            if (! is_array($ids) || empty($ids)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No IDs provided for deletion.',
                ]);
            }

            DB::transaction(function () use ($ids) {
                $this->cascadeDeleteParentDependencies($ids);
            });

            return response()->json([
                'success' => true,
                'message' => 'Selected parents deleted successfully',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }
}

