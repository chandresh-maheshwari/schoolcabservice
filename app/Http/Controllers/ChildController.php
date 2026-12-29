<?php
namespace App\Http\Controllers;

use App\Helpers\ImageHelper;
use App\Models\Child;
use App\Models\Parents;
use App\Models\Route;
use App\Models\School;
use App\Models\StopPickup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Support\DateFormat;
use App\Support\AadhaarFormat;

class ChildController extends Controller
{
    private function applySchoolPanelScope($query, Request $request)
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

    private function getAccessibleRouteOptions(Request $request)
    {
        try {
            $query = Route::select('id', 'name', 'school_id', 'route_json')
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                });

            $this->applySchoolPanelScope($query, $request);

            return $query->orderBy('name')->get();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function getAccessibleStopPickupOptions(Request $request)
    {
        try {
            $routes = $this->getAccessibleRouteOptions($request);

            // Older records can contain every pickup name as one comma-separated value.
            // Individual route pickup records are now created, so omit that legacy aggregate.
            $legacyAggregatePickupsByRouteId = $routes
                ->mapWithKeys(function (Route $route) {
                    $pickupNames = collect((array) (data_get($route->route_json, 'pickup_points', [])))
                        ->map(fn ($point) => $this->normalizeRoutePoint($point, false)['name'] ?? null)
                        ->filter()
                        ->unique()
                        ->values();

                    return $pickupNames->count() > 1
                        ? [(int) $route->id => strtolower($pickupNames->implode(', '))]
                        : [];
                })
                ->all();

            $query = StopPickup::select('id', 'route_id', 'pickup_name', 'stop_name', 'latitude', 'longitude')
                ->where('status', 1)
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                });

            $this->applySchoolPanelScope($query, $request);

            $activeGroups = (clone $query)->whereIn('route_id', array_keys($legacyAggregatePickupsByRouteId))
                ->get()->filter(function (StopPickup $point) use ($legacyAggregatePickupsByRouteId) {
                    return strtolower(trim((string) $point->pickup_name)) === $legacyAggregatePickupsByRouteId[$point->route_id];
                })->keyBy('route_id');
            \App\Support\ActivityContext::syncPickupOptions(
                fn () => $this->syncRoutePickupSelections($request, $routes, $activeGroups)
            );

            return $query
                ->orderBy('pickup_name')
                ->orderBy('stop_name')
                ->orderBy('id')
                ->get()
                ->reject(function (StopPickup $stopPickup) use ($legacyAggregatePickupsByRouteId) {
                    $legacyAggregate = $legacyAggregatePickupsByRouteId[(int) $stopPickup->route_id] ?? null;

                    return $legacyAggregate !== null
                        && strtolower(trim((string) $stopPickup->pickup_name)) === $legacyAggregate;
                })
                // Historical syncs could create the same route point once for the
                // admin and once for the school user. Keep the oldest selectable
                // record in the form while preserving genuinely different points.
                ->unique(function (StopPickup $stopPickup) {
                    $normalizeLabel = static function ($value): string {
                        $label = preg_replace('/\s+/u', ' ', trim((string) $value));

                        return mb_strtolower($label ?? '');
                    };
                    $latitude = is_numeric($stopPickup->latitude)
                        ? number_format((float) $stopPickup->latitude, 6, '.', '')
                        : '';
                    $longitude = is_numeric($stopPickup->longitude)
                        ? number_format((float) $stopPickup->longitude, 6, '.', '')
                        : '';

                    return implode('|', [
                        (int) $stopPickup->route_id,
                        $normalizeLabel($stopPickup->pickup_name),
                        $latitude,
                        $longitude,
                    ]);
                })
                ->values();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function syncRoutePickupSelections(Request $request, $routes, $activeGroups): void
    {
        try {
            foreach ($routes as $route) {
                $routeJson = is_array($route->route_json ?? null) ? $route->route_json : [];
                $endPoint = $this->normalizeRoutePoint($routeJson['end_point'] ?? null, false);
                $pickupPoints = collect((array) ($routeJson['pickup_points'] ?? []))
                    ->map(fn ($point) => $this->normalizeRoutePoint($point, false))
                    ->filter()
                    ->values();

                if ($pickupPoints->isEmpty()) {
                    continue;
                }

                foreach ($pickupPoints as $index => $pickupPoint) {
                    // Match the precision of stops_pickup DECIMAL(10,7).
                    foreach (['latitude', 'longitude'] as $coordinate) {
                        if ($pickupPoint[$coordinate] !== null) {
                            $pickupPoint[$coordinate] = round($pickupPoint[$coordinate], 7);
                        }
                    }
                    $query = StopPickup::query()
                        ->where('route_id', $route->id)
                        ->where(function ($q) {
                            $q->where('deleted', 0)->orWhereNull('deleted');
                        });

                    if ($pickupPoint['latitude'] !== null && $pickupPoint['longitude'] !== null) {
                        $query->where('latitude', $pickupPoint['latitude'])
                            ->where('longitude', $pickupPoint['longitude']);
                    } else {
                        $query->where('pickup_name', $pickupPoint['name']);
                    }

                    $payload = [
                        'school_id'      => $route->school_id,
                        'route_id'       => $route->id,
                        'pickup_name'    => $pickupPoint['name'],
                        'stop_name'      => $endPoint['name'] ?? null,
                        'latitude'       => $pickupPoint['latitude'],
                        'longitude'      => $pickupPoint['longitude'],
                        'sequence_order' => $pickupPoint['sequence'] ?? ($index + 2),
                        'deleted'        => 0,
                    ];

                    $group = $activeGroups->get($route->id);
                    if ($group) {
                        $query->where('id', '!=', $group->id);
                    }
                    $existing = $query->orderBy('id')->first();
                    if ($existing) {
                        // Older syncs inserted inactive copies of an active group.
                        // Preserve points whose status has since been edited.
                        if ($group && !$existing->status && $existing->created_at && $existing->updated_at
                            && $existing->created_at->equalTo($existing->updated_at)
                            && $existing->pickup_name === $payload['pickup_name']
                            && (int) $existing->sequence_order === $payload['sequence_order']) {
                            $payload['status'] = 1;
                        }
                        $existing->update($payload);
                        continue;
                    }

                    StopPickup::create([
                        'status' => $group ? 1 : 0,
                        'user_id' => $this->resolveActorUserId($request),
                        ...$payload,
                    ]);
                }
            }
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function ensureAccessibleTransportSelections(Request $request, ?int $schoolId = null): void
    {
        try {
            $routeId = (int) $request->input('route_id');
            $routeQuery = Route::query()
                ->where('id', $routeId)
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                });
            $this->applySchoolPanelScope($routeQuery, $request);

            if ($schoolId !== null) {
                $routeQuery->where('school_id', $schoolId);
            }

            if (! $routeQuery->exists()) {
                throw ValidationException::withMessages([
                    'route_id' => ['Selected route is not accessible for this account.'],
                ]);
            }

            foreach (['pickup_name' => 'pickup', 'stop_name' => 'stop'] as $field => $label) {
                $stopPickupId = (int) $request->input($field);

                $stopPickupQuery = StopPickup::query()
                    ->where('id', $stopPickupId)
                    ->where('status', 1)
                    ->where(function ($q) {
                        $q->where('deleted', 0)->orWhereNull('deleted');
                    });
                $this->applySchoolPanelScope($stopPickupQuery, $request);

                $stopPickup = $stopPickupQuery->first();

                if (! $stopPickup) {
                    throw ValidationException::withMessages([
                        $field => ["Selected {$label} point is not accessible for this account."],
                    ]);
                }

                if ((int) $stopPickup->route_id !== $routeId) {
                    throw ValidationException::withMessages([
                        $field => ["Selected {$label} point does not belong to the chosen route."],
                    ]);
                }
            }
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function fillRouteTransportSelections(Request $request): void
    {
        try {
            if ($request->filled('pickup_name') && $request->filled('stop_name')) {
                return;
            }

            $routeId = (int) $request->input('route_id');
            if ($routeId <= 0) {
                return;
            }

            $routeQuery = Route::query()
                ->where('id', $routeId)
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                });
            $this->applySchoolPanelScope($routeQuery, $request);

            $route = $routeQuery->first();
            if (! $route) {
                return;
            }

            $stopPickupQuery = StopPickup::query()
                ->where('route_id', $routeId)
                ->where('status', 1)
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                });
            $this->applySchoolPanelScope($stopPickupQuery, $request);

            $stopPickup = $stopPickupQuery
                ->orderBy('sequence_order')
                ->orderBy('id')
                ->first();

            if (! $stopPickup) {
                throw ValidationException::withMessages([
                    'stop_name' => ['Selected route must have an active stop and pickup point.'],
                ]);
            }

            $request->merge([
                'pickup_name' => (string) $stopPickup->id,
                'stop_name'   => (string) $stopPickup->id,
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function normalizeRoutePoint($point, bool $coordinatesRequired = true): ?array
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
                'name'      => $name,
                'latitude'  => is_numeric($latitude) ? (float) $latitude : null,
                'longitude' => is_numeric($longitude) ? (float) $longitude : null,
                'sequence'  => is_numeric($point['sequence'] ?? null) ? (int) $point['sequence'] : null,
            ];
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function getAggregatePickupNamesByRoute($routes): array
    {
        try {
            return collect($routes)->mapWithKeys(function ($route) {
                $routeJson = is_array($route->route_json ?? null) ? $route->route_json : [];
                $pickupNames = collect((array) ($routeJson['pickup_points'] ?? []))
                    ->map(function ($point) {
                        $pickupPoint = $this->normalizeRoutePoint($point, false);
                        return isset($pickupPoint['name']) ? trim((string) $pickupPoint['name']) : null;
                    })
                    ->filter()
                    ->values();

                if ($pickupNames->count() <= 1) {
                    return [(int) $route->id => null];
                }

                return [
                    (int) $route->id => $pickupNames->implode(', '),
                ];
            })->all();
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

            $schoolSlug = (string) $request->route('schoolSlug');
            $schoolSlug = trim($schoolSlug);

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

    public function index()
    {
        try {
            return view('child.index');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function create()
    {
        try {
            $parents = Auth::user()->accessibleParents()->select('id', 'father_name')
                ->where('deleted', 0)
                ->get();

            $isSchoolUser = Auth::user() && method_exists(Auth::user(), 'isSchool') && Auth::user()->isSchool();
            $defaultSchoolId = $this->resolveSchoolIdForSchoolUser(request());
            $schoolDataQuery = School::select('id', 'school_name')->where('deleted', 0)->where('status', 1);
            if ($isSchoolUser && $defaultSchoolId) {
                $schoolDataQuery->where('id', $defaultSchoolId);
            }
            $schoolData = $schoolDataQuery->get();
            $defaultSchoolName = $defaultSchoolId
                ? (string) School::where('id', $defaultSchoolId)->value('school_name')
                : null;

            $routeData = $this->getAccessibleRouteOptions(request());
            $stopPickData = $this->getAccessibleStopPickupOptions(request());
            return view('child.create', compact(
                'parents',
                'schoolData',
                'routeData',
                'stopPickData',
                'isSchoolUser',
                'defaultSchoolId',
                'defaultSchoolName'
            ));
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function store(Request $request)
    {
        try {
            DB::beginTransaction();

            try {
                if ($request->filled('date_of_birth')) {
                    $request->merge([
                        'date_of_birth' => DateFormat::toStorageDate($request->input('date_of_birth')),
                    ]);
                }
                $request->merge([
                    'child_aadhaar_number' => AadhaarFormat::normalize($request->input('child_aadhaar_number')),
                ]);

                $actor = Auth::user();
                $isSchoolUser = $actor && method_exists($actor, 'isSchool') && $actor->isSchool();

                $rules = [
                    'child_name'    => 'required|string|max:255',
                    'parent_id'     => 'nullable|integer|exists:parents,id',
                    'pickup_name'   => 'required',
                    'stop_name'     => 'required|string',
                    'route_id'      => 'required',
                    'gender'        => 'required|string',
                    'date_of_birth' => 'required|date|before_or_equal:today',
                    'class'         => 'required|string|max:255',
                    'section'       => 'nullable|string|max:20',
                    'home_address'  => 'nullable|string|max:1000',
                    'image'         => 'required|image|mimes:jpg,jpeg,png,webp',
                    'child_adhaar_card_image' => 'required|file|mimes:jpg,jpeg,png,webp,pdf',
                    'child_adhaar_card_back_image' => 'required|file|mimes:jpg,jpeg,png,webp,pdf',
                    'child_aadhaar_number' => 'required|string|size:12',
                ];

                if (! $isSchoolUser) {
                    $rules['school_id'] = 'required|integer|min:1';
                }

                $this->fillRouteTransportSelections($request);
                $request->validate($rules);
                $this->validateGlobalAadhaarUniqueness([[
                    'field' => 'child_aadhaar_number',
                    'number' => $request->input('child_aadhaar_number'),
                ]]);
                $schoolId = $isSchoolUser ? $this->resolveSchoolIdForSchoolUser($request) : $request->school_id;
                if ($isSchoolUser && ! $schoolId) {
                    throw new \Exception('School not resolved for this user.');
                }
                $this->ensureAccessibleTransportSelections($request, (int) $schoolId);

                $child = Child::create([
                    'user_id'       => $this->resolveActorUserId($request),
                    'child_name'    => $request->child_name,
                    'parent_id'     => $request->input('parent_id') ?: null,
                    'school_id'     => $schoolId,
                    'pickup_name'   => $request->pickup_name,
                    'stop_name'     => $request->stop_name,
                    'route_id'      => $request->route_id,
                    'secret_pin'    => null,
                    'gender'        => $request->gender,
                    'date_of_birth' => $request->date_of_birth,
                    'class'         => $request->class,
                    'section'       => $request->section,
                    'home_address'  => $request->home_address,
                    'child_aadhaar_number' => $request->child_aadhaar_number,
                    'status'        => 0,
                    'deleted'       => 0,
                ]);

                $image = null;
                if ($request->hasFile('image')) {
                    $image = ImageHelper::upload($request, 'image', 'child', $child->id, [636, 424], null, false);
                    if (! $image) {
                        throw new \Exception('Child image upload failed');
                    }
                }

                $childAdhaarImage = null;
                if ($request->hasFile('child_adhaar_card_image')) {
                    $childAdhaarImage = ImageHelper::upload(
                        $request,
                        'child_adhaar_card_image',
                        'child',
                        $child->id,
                        [800, 600], null,
                    false

                    );
                    if (! $childAdhaarImage) {
                        throw new \Exception('Child Aadhaar upload failed');
                    }
                }

                $childAdhaarBackImage = null;
                if ($request->hasFile('child_adhaar_card_back_image')) {
                    $childAdhaarBackImage = ImageHelper::upload(
                        $request,
                        'child_adhaar_card_back_image',
                        'child',
                        $child->id,
                        [800, 600],
                        null,
                        false
                    );
                    if (! $childAdhaarBackImage) {
                        throw new \Exception('Child Aadhaar back upload failed');
                    }
                }

                $child->update([
                    'image'                   => $image,
                    'child_adhaar_card_image' => $childAdhaarImage,
                    'child_adhaar_card_back_image' => $childAdhaarBackImage,
                ]);

                DB::commit();

                return response()->json([
                    'success' => true,
                    'message' => 'Child created successfully',
                    'id'      => $child->id,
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

    private function findEditableChild(Request $request, $id): Child
    {
        $query = Child::where('id', $id)
            ->where(function ($q) {
                $q->where('deleted', 0)->orWhereNull('deleted');
            });
        return Auth::user()->restrictChildren($query, true)->firstOrFail();
    }

    // Supports both admin/api routes: `/admin/child/{id}/edit` and school routes:
    // `/{schoolSlug}/child/{id}/edit`.
    public function edit($schoolSlugOrId, $id = null)
    {
        try {
            $id = $this->normalizeRouteId($schoolSlugOrId, $id);
            $request = request();
            $actor = $request->user();
            if ($actor->hasRole('Parent') || $actor->hasRole('Driver')) {
                $child = $actor->restrictChildren(Child::query())->findOrFail($id);
                return response()->json(['success' => true, 'child' => $child->only([
                    'id', 'child_name', 'school_id', 'route_id', 'class', 'section',
                ])]);
            }
            $child = $this->findEditableChild($request, $id);

            // Parents list
            $parents = $actor->accessibleParents()->select('id', 'father_name')
                ->where('deleted', 0)
                ->get();

            // School list
            $isSchoolUser = Auth::user() && method_exists(Auth::user(), 'isSchool') && Auth::user()->isSchool();
            $defaultSchoolId = $this->resolveSchoolIdForSchoolUser($request);
            $schoolDataQuery = School::select('id', 'school_name')->where('deleted', 0);
            if ($isSchoolUser && $defaultSchoolId) {
                $schoolDataQuery->where('id', $defaultSchoolId);
            }
            $schoolData = $schoolDataQuery->get();
            $defaultSchoolName = $defaultSchoolId
                ? (string) School::where('id', $defaultSchoolId)->value('school_name')
                : null;
            // Route list
            $routeData = $this->getAccessibleRouteOptions($request);

            // Pickup + Stop list
            $stopPickData = $this->getAccessibleStopPickupOptions($request);
            $moduleEntityIds = $this->resolveChildModuleEntityIds((int) $child->id, $request);

            return view('child.edit', compact(
                'child',
                'parents',
                'schoolData',
                'routeData',
                'stopPickData',
                'isSchoolUser',
                'defaultSchoolId',
                'defaultSchoolName',
                'moduleEntityIds'
            ));
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    // Supports both admin/api routes and school routes under `{schoolSlug}` prefix.
    public function update(Request $request, $schoolSlugOrId, $id = null)
    {
        try {
            $id = $this->normalizeRouteId($schoolSlugOrId, $id);
            $child = $this->findEditableChild($request, $id);
            DB::beginTransaction();

            try {
                if ($request->filled('date_of_birth')) {
                    $request->merge([
                        'date_of_birth' => DateFormat::toStorageDate($request->input('date_of_birth')),
                    ]);
                }
                $request->merge([
                    'child_aadhaar_number' => AadhaarFormat::normalize($request->input('child_aadhaar_number')),
                ]);

                $actor = Auth::user();
                $isSchoolUser = $actor && method_exists($actor, 'isSchool') && $actor->isSchool();

                $rules = [
                    'child_name'    => 'required|string|max:255',
                    'parent_id'     => 'nullable|integer|exists:parents,id',
                    'pickup_name'   => 'required',
                    'stop_name'     => 'required|string',
                    'route_id'      => 'required',
                    'gender'        => 'required|string',
                    'date_of_birth' => 'required|date|before_or_equal:today',
                    'class'         => 'required|string|max:255',
                    'section'       => 'nullable|string|max:20',
                    'home_address'  => 'nullable|string|max:1000',
                    'image'         => 'nullable|image|mimes:jpg,jpeg,png,webp',
                    'child_adhaar_card_image' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf',
                    'child_adhaar_card_back_image' => ($child->child_adhaar_card_back_image ? 'nullable' : 'required') . '|file|mimes:jpg,jpeg,png,webp,pdf',
                    'child_aadhaar_number' => ($request->hasFile('child_adhaar_card_image') || $request->hasFile('child_adhaar_card_back_image') || $child->child_aadhaar_number ? 'required' : 'nullable') . '|string|size:12',
                ];

                if (! $isSchoolUser) {
                    $rules['school_id'] = 'required|string|max:255';
                }

                $this->fillRouteTransportSelections($request);
                $request->validate($rules);
                if ($request->filled('child_aadhaar_number')) {
                    $this->validateGlobalAadhaarUniqueness([[
                        'field' => 'child_aadhaar_number',
                        'number' => $request->input('child_aadhaar_number'),
                        'ignore' => ['table' => 'children', 'column' => 'child_aadhaar_number', 'id' => $child->id],
                    ]]);
                }
                $this->ensureAccessibleTransportSelections($request);

                $oldImage  = $child->image;
                $oldAdhaar = $child->child_adhaar_card_image;
                $oldAdhaarBack = $child->child_adhaar_card_back_image;

                $schoolId = $isSchoolUser ? $this->resolveSchoolIdForSchoolUser($request) : $request->school_id;
                if ($isSchoolUser && ! $schoolId) {
                    throw new \Exception('School not resolved for this user.');
                }

                $payload = [
                    'child_name'    => $request->child_name,
                    'school_id'     => $schoolId,
                    'pickup_name'   => $request->pickup_name,
                    'stop_name'     => $request->stop_name,
                    'route_id'      => $request->route_id,
                    'gender'        => $request->gender,
                    'date_of_birth' => $request->date_of_birth,
                    'class'         => $request->class,
                    'section'       => $request->section,
                    'home_address'  => $request->home_address,
                    'child_aadhaar_number' => $request->filled('child_aadhaar_number') ? $request->child_aadhaar_number : $child->child_aadhaar_number,
                ];

                if ($request->filled('parent_id')) {
                    $payload['parent_id'] = (int) $request->input('parent_id');
                }

                // Persist field edits and replacement documents in one update.
                $child->fill($payload);

                if ($request->hasFile('image')) {

                    $newImage = ImageHelper::upload(
                        $request,
                        'image',
                        'child',
                        $child->id,
                        [636, 424],
                         null,
                    false

                    );

                    if (! $newImage) {
                        throw new \Exception('Child image upload failed');
                    }

                    $child->image = $newImage;
                }

                if ($request->hasFile('child_adhaar_card_image')) {

                    $newAdhaarImage = ImageHelper::upload(
                        $request,
                        'child_adhaar_card_image',
                        'child',
                        $child->id,
                        [800, 600],
                         null,
                    false

                    );

                    if (! $newAdhaarImage) {
                        throw new \Exception('Child Aadhaar image upload failed');
                    }

                    $child->child_adhaar_card_image = $newAdhaarImage;
                }

                if ($request->hasFile('child_adhaar_card_back_image')) {
                    $newAdhaarBackImage = ImageHelper::upload(
                        $request,
                        'child_adhaar_card_back_image',
                        'child',
                        $child->id,
                        [800, 600],
                        null,
                        false
                    );

                    if (! $newAdhaarBackImage) {
                        throw new \Exception('Child Aadhaar back image upload failed');
                    }

                    $child->child_adhaar_card_back_image = $newAdhaarBackImage;
                }

                $child->save();

                DB::commit();

                if (isset($newImage) && $oldImage && file_exists(public_path('storage/' . $oldImage))) {
                    unlink(public_path('storage/' . $oldImage));
                }

                if (isset($newAdhaarImage) && $oldAdhaar &&
                    file_exists(public_path('storage/' . $oldAdhaar))) {
                    unlink(public_path('storage/' . $oldAdhaar));
                }

                if (isset($newAdhaarBackImage) && $oldAdhaarBack &&
                    file_exists(public_path('storage/' . $oldAdhaarBack))) {
                    unlink(public_path('storage/' . $oldAdhaarBack));
                }

                return response()->json([
                    'success' => true,
                    'message' => 'Child updated successfully',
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
     * Soft delete Child record.
     * created by ns
     */

    // Supports both admin/api routes and school routes under `{schoolSlug}` prefix.
    public function destroy($schoolSlugOrId, $id = null)
    {
        try {
            $id = $this->normalizeRouteId($schoolSlugOrId, $id);
            $request = request();
            $query = Child::where('id', (int) $id);
            $this->applySchoolPanelScope($query, $request);
            $child = $query->firstOrFail();
            $child->deleted = 1;
            $child->save();

            return response()->json(['success' => true, 'message' => 'Child deleted Successfully.']);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Toggle Child active/inactive status.
     * created by ns
     */
    // Supports both admin/api routes and school routes under `{schoolSlug}` prefix.
    public function toggleStatus($schoolSlugOrId, $id = null)
    {
        try {
            $id = $this->normalizeRouteId($schoolSlugOrId, $id);
            $request = request();
            $query = Child::where('id', (int) $id);
            $this->applySchoolPanelScope($query, $request);
            $child = $query->firstOrFail();
            $child->status = $child->status == 1 ? 0 : 1;
            $child->save();

            return response()->json(['success' => true, 'message' => 'Status Updated Successfully.']);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Get active Child count.
     * created by ns
     */
    public function getActiveCount()
    {
        try {
            $activeCount = Auth::user()->restrictChildren(Child::where('deleted', 0))
                ->where('status', true)
                ->count();

            return response()->json(['count' => $activeCount]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Delete Child profile image.
     * created by ns
     */
    public function childImage($id)
    {
        try {
            $child = Child::findOrFail($id);
            if ($child->image) {
                $imagePath = public_path($child->image);
                if (file_exists($imagePath)) {
                    @unlink($imagePath);
                }
                $child->image = null;
                $child->save();
                return response()->json(['success' => true, 'message' => 'Image deleted successfully.']);
            }
            return response()->json(['success' => false, 'message' => 'No image to delete.'], 404);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Delete Adhaar Card image for child.
     * created by ns
     */
    public function childAdhaarImage($id)
    {
        try {
            $child = Child::findOrFail($id);
            if ($child->child_adhaar_card_image) {
                $imagePath = public_path($child->child_adhaar_card_image);
                if (file_exists($imagePath)) {
                    @unlink($imagePath);
                }
                $child->child_adhaar_card_image = null;
            $clearedFields = $child->clearDocumentFieldsFor('child_adhaar_card_image');
                $child->save();
                return response()->json(['success' => true, 'cleared_fields' => $clearedFields, 'message' => 'Image deleted successfully.']);
            }
            return response()->json(['success' => false, 'message' => 'No image to delete.'], 404);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function childAdhaarBackImage($id)
    {
        try {
            $child = Child::findOrFail($id);
            if ($child->child_adhaar_card_back_image) {
                $imagePath = public_path('storage/child/' . $child->child_adhaar_card_back_image);
                if (file_exists($imagePath)) {
                    @unlink($imagePath);
                }
                $child->child_adhaar_card_back_image = null;
            $clearedFields = $child->clearDocumentFieldsFor('child_adhaar_card_back_image');
                $child->save();
                return response()->json(['success' => true, 'cleared_fields' => $clearedFields, 'message' => 'Image deleted successfully.']);
            }
            return response()->json(['success' => false, 'message' => 'No image to delete.'], 404);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Fetch child list for DataTable.
     * created by ns
     */
    public function childList(Request $request)
    {
        try {
            $draw        = $request->input('sEcho');
            $row         = $request->input('iDisplayStart');
            $rowperpage  = $request->input('iDisplayLength');
            $indexColumn = $request->input('iSortCol_0');
            $columnName  = $request->input('mDataProp_' . $indexColumn);

            $allowedColumns = [
                'id',
                'child_name',
                'gender',
                'class',
                'section',
                'status',
                'date_of_birth',
            ];

            if (! in_array($columnName, $allowedColumns, true)) {
                $columnName = 'id';
            }

            $columnSortOrder = in_array($request->input('sSortDir_0'), ['asc', 'desc'], true)
                ? $request->input('sSortDir_0')
                : 'desc';

            $searchValue = $request->input('sSearch');

            $query = Child::with(['parent', 'school', 'route', 'pickupPoint', 'stopPoint'])
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                });

            Auth::user()->restrictChildren($query);
            $totalRecords = (clone $query)->count();

            if (! empty($searchValue)) {
                $query->where(function ($q) use ($searchValue) {
                    $q->where('child_name', 'like', "%$searchValue%")
                        ->orWhere('gender', 'like', "%$searchValue%")
                        ->orWhere('class', 'like', "%$searchValue%")
                        ->orWhere('section', 'like', "%$searchValue%")
                        ->orWhereHas('parent', function ($parentQuery) use ($searchValue) {
                            $parentQuery->where('father_name', 'like', "%$searchValue%")
                                ->orWhere('mother_name', 'like', "%$searchValue%")
                                ->orWhere('contact_number', 'like', "%$searchValue%");
                        })
                        ->orWhereHas('school', function ($schoolQuery) use ($searchValue) {
                            $schoolQuery->where('school_name', 'like', "%$searchValue%");
                        })
                        ->orWhereHas('route', function ($routeQuery) use ($searchValue) {
                            $routeQuery->where('name', 'like', "%$searchValue%");
                        });
                });
            }

            $totalRecordwithFilter = (clone $query)->count();

            $childDetails = $this->applyListingOrder($query, $request,
                ['id', 'child_name', 'gender', 'class', 'section', 'status', 'date_of_birth'],
                [
                    'school_name' => $this->listingRelatedValue('schools', 'school_name', 'children.school_id'),
                    'father_name' => $this->listingRelatedValue('parents', 'father_name', 'children.parent_id'),
                    'name' => $this->listingRelatedValue('routes', 'name', 'children.route_id')
                ]
            )
                ->skip((int) $row)
                ->take((int) $rowperpage)
                ->get();

            $data = [];
            foreach ($childDetails as $child) {
                $data[] = [
                    'id'            => $child->id,
                    'child_name'    => $child->child_name,
                    'father_name'   => optional($child->parent)->father_name,
                    'school_name'   => optional($child->school)->school_name,
                    'name'          => optional($child->route)->name ?? '-',
                    'pickup_label'  => $child->pickup_label,
                    'stop_label'    => $child->stop_label,
                    'gender'        => $child->gender,
                    'date_of_birth' => $child->date_of_birth
                        ? DateFormat::formatDate($child->date_of_birth, '')
                        : null,
                    'class'         => $child->class,
                    'section'       => $child->section,
                    'status'        => $child->status,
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
     * Soft delete multiple Child records.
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

            $query = Auth::user()->restrictChildren(Child::whereIn('id', $ids), true);
            \App\Observers\ModuleActivity::bulkDelete($query);

            return response()->json([
                'success' => true,
                'message' => 'Selected children deleted successfully',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Attach a parent to an existing child record.
     */
    public function setParent(Request $request, $id)
    {
        try {
            $request->validate([
                'parent_id' => 'required|integer|exists:parents,id',
            ]);

            $query = Child::where('id', (int) $id)->where(function ($q) {
                $q->where('deleted', 0)->orWhereNull('deleted');
            });
            Auth::user()->restrictChildren($query, true);

            $child = $query->firstOrFail();
            $child->parent_id = (int) $request->input('parent_id');
            $child->save();

            return response()->json([
                'success' => true,
                'message' => 'Parent linked successfully.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }
}
