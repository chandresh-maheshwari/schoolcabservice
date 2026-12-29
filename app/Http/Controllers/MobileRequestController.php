<?php

namespace App\Http\Controllers;

use App\Models\Child;
use App\Models\LeaveRequest;
use App\Models\Parents;
use App\Models\Route;
use App\Models\School;
use App\Models\StopPickup;
use App\Models\SupportRequest;
use App\Models\User;
use App\Services\PushNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Carbon;
use App\Support\DateFormat;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use App\Support\PermissionName;

class MobileRequestController extends Controller
{
    private readonly PushNotificationService $pushNotifications;

    public function __construct(PushNotificationService $pushNotifications)
    {
        try {
            $this->pushNotifications = $pushNotifications;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function listParentSupportRequests(Request $request)
    {
        try {
            $user = $this->resolveMobileUserByEmail($request->query('email'));
            if (! $user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not found.',
                ], 404);
            }

            $requests = SupportRequest::query()
                ->where('user_id', (int) $user->id)
                ->latest('id')
                ->get()
                ->map(fn (SupportRequest $supportRequest) => [
                    'id' => (int) $supportRequest->id,
                    'category' => (string) ($supportRequest->category ?? ''),
                    'subject' => (string) ($supportRequest->subject ?? ''),
                    'message' => (string) ($supportRequest->message ?? ''),
                    'status' => (string) ($supportRequest->status ?? ''),
                    'createdAt' => optional($supportRequest->createdAt)->toIso8601String(),
                    'updatedAt' => optional($supportRequest->updated_at)->toIso8601String(),
                ])
                ->values();

            return response()->json($requests);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function createParentSupportRequest(Request $request)
    {
        try {
            $validated = $request->validate([
                'email' => ['required', 'email'],
                'category' => ['required', 'string', 'max:255'],
                'subject' => ['required', 'string', 'max:255'],
                'message' => ['required', 'string', 'max:5000'],
            ]);

            $user = $this->resolveMobileUserByEmail($validated['email']);
            if (! $user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not found.',
                ], 404);
            }

            $parent = $this->resolveMobileParentProfile((int) $user->id, $validated['email']);
            $supportRequestId = $this->insertMobileRequestRecord('support_requests', [
                'user_id' => (int) $user->id,
                'parent_id' => $parent?->id,
                'email' => (string) $user->email,
                'category' => trim((string) $validated['category']),
                'subject' => trim((string) $validated['subject']),
                'message' => trim((string) $validated['message']),
                'status' => 'open',
            ]);
            $supportRequest = SupportRequest::query()->findOrFail($supportRequestId);

            return response()->json([
                'success' => true,
                'message' => 'Support request created successfully',
                'data' => [
                    'id' => (int) $supportRequest->id,
                    'category' => (string) $supportRequest->category,
                    'subject' => (string) $supportRequest->subject,
                    'message' => (string) $supportRequest->message,
                    'status' => (string) $supportRequest->status,
                    'createdAt' => optional($supportRequest->createdAt)->toIso8601String(),
                ],
            ], 201);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function listMobileSchools(Request $request): JsonResponse
    {
        try {
            $panel = $this->resolvePanelContext($request);

            $schools = $this->schoolOptions($panel)
                ->map(fn (School $school) => [
                    'id' => (int) $school->id,
                    'schoolName' => (string) ($school->school_name ?? ''),
                ])
                ->filter(fn (array $school) => trim($school['schoolName']) !== '')
                ->values();

            return response()->json($schools);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function listMobileRoutes(Request $request): JsonResponse
    {
        try {
            $routes = Route::query()
                ->with(['driver', 'vehicle'])
                ->where(function ($query) {
                    $query->where('deleted', 0)->orWhereNull('deleted');
                })
                ->orderBy('name')
                ->get()
                ->map(function (Route $route) {
                    $routeJson = is_array($route->route_json ?? null) ? $route->route_json : [];

                    return $this->mapMobileParentRouteResponse($route, $routeJson);
                })
                ->filter(fn ($route) => is_array($route) && (int) ($route['id'] ?? 0) > 0)
                ->values();

            return response()->json($routes);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function listParentLeaveRequests(Request $request)
    {
        try {
            $user = $this->resolveMobileUserByEmail($request->query('email'));
            if (! $user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not found.',
                ], 404);
            }

            $requests = LeaveRequest::query()
                ->where('user_id', (int) $user->id)
                ->latest('id')
                ->get()
                ->map(fn (LeaveRequest $leaveRequest) => [
                    'id' => (int) $leaveRequest->id,
                    'childId' => $leaveRequest->child_id ? (int) $leaveRequest->child_id : null,
                    'childName' => (string) ($leaveRequest->child_name ?? ''),
                    'fromDate' => $leaveRequest->from_date ? $leaveRequest->from_date->format('Y-m-d') : null,
                    'toDate' => $leaveRequest->to_date ? $leaveRequest->to_date->format('Y-m-d') : null,
                    'reason' => (string) ($leaveRequest->reason ?? ''),
                    'status' => (string) ($leaveRequest->status ?? ''),
                    'createdAt' => optional($leaveRequest->createdAt)->toIso8601String(),
                    'updatedAt' => optional($leaveRequest->updated_at)->toIso8601String(),
                ])
                ->values();

            return response()->json($requests);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function createParentLeaveRequest(Request $request)
    {
        try {
            $validated = $request->validate([
                'email' => ['required', 'email'],
                'childId' => ['nullable', 'integer'],
                'childName' => ['required', 'string', 'max:255'],
                'fromDate' => ['required', 'date'],
                'toDate' => ['required', 'date', 'after_or_equal:fromDate'],
                'reason' => ['required', 'string', 'max:5000'],
            ]);

            $user = $this->resolveMobileUserByEmail($validated['email']);
            if (! $user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not found.',
                ], 404);
            }

            $parent = $this->resolveMobileParentProfile((int) $user->id, $validated['email']);
            $child = null;
            if (! empty($validated['childId'])) {
                $child = $this->resolveMobileParentChild((int) $validated['childId'], (int) $user->id, $parent);
                if (! $child) {
                    return response()->json(['success' => false, 'message' => 'Please select a valid child.'], 422);
                }
            }

            $duplicateQuery = LeaveRequest::query()
                ->where('user_id', (int) $user->id)
                ->whereDate('from_date', $validated['fromDate'])
                ->whereDate('to_date', $validated['toDate']);
            if ($child) {
                $duplicateQuery->where('child_id', (int) $child->id);
            } else {
                $duplicateQuery->whereNull('child_id')
                    ->where('child_name', trim((string) $validated['childName']));
            }
            if ($duplicateQuery->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Leave already exists for this child for these dates. Delete the existing request before adding it again.',
                ], 409);
            }

            if (! $child) {
                return response()->json(['success' => false, 'message' => 'Please select a valid child.'], 422);
            }
            $route = $this->resolveRouteForMobileParentChild($child);
            if ($this->resolveMobileParentChildTripActive((int) ($route?->id ?? $child->route_id ?? 0))) {
                return response()->json([
                    'success' => false,
                    'code' => 'TRIP_IN_PROGRESS',
                    'message' => 'Leave cannot be added while your child\'s route trip is in progress. Please wait until the trip ends.',
                ], 409);
            }

            $routeId = (int) ($route?->id ?? $child->route_id ?? 0);
            if ($routeId > 0 && Schema::hasTable('trips')) {
                $routeColumn = Schema::hasColumn('trips', 'routeId') ? 'routeId' : 'route_id';
                $startedColumn = Schema::hasColumn('trips', 'createdAt') ? 'createdAt' : 'created_at';
                // Trip timestamps are stored in UTC; leave dates use local school dates.
                $from = \Carbon\Carbon::parse($validated['fromDate'], 'Asia/Kolkata')->startOfDay()->utc();
                $until = \Carbon\Carbon::parse($validated['toDate'], 'Asia/Kolkata')->addDay()->startOfDay()->utc();
                $tripDateIncluded = DB::table('trips')
                    ->where($routeColumn, $routeId)
                    ->whereIn('status', ['running', 'completed'])
                    ->where($startedColumn, '>=', $from)
                    ->where($startedColumn, '<', $until)
                    ->exists();
                if ($tripDateIncluded) {
                    return response()->json([
                        'success' => false,
                        'code' => 'TRIP_DATE_NOT_ALLOWED',
                        'message' => 'Leave cannot include a date on which your child\'s route trip has already started, even after the trip ends. Please select a later date.',
                    ], 409);
                }
            }

            $leaveRequestId = $this->insertMobileRequestRecord('leave_requests', [
                'user_id' => (int) $user->id,
                'parent_id' => $parent?->id,
                'email' => (string) $user->email,
                'child_id' => $child?->id,
                'child_name' => trim((string) ($child?->child_name ?? $validated['childName'])),
                'from_date' => $validated['fromDate'],
                'to_date' => $validated['toDate'],
                'reason' => trim((string) $validated['reason']),
                'status' => 'requested',
            ]);
            $leaveRequest = LeaveRequest::query()->findOrFail($leaveRequestId);

            try {
                $driver = $route?->driver;
                $driverUserId = (int) ($driver?->login_user_id ?? $driver?->user_id ?? 0);
                if ($driverUserId > 0 && ! $driver->deleted) {
                    $fromDate = $leaveRequest->from_date->format('Y-m-d');
                    $toDate = $leaveRequest->to_date->format('Y-m-d');
                    $this->pushNotifications->sendToUsers(
                        [$driverUserId],
                        'Child on leave',
                        sprintf('%s is on leave from %s to %s (inclusive) and will not join the trip during these dates.', $leaveRequest->child_name, $fromDate, $toDate),
                        'child_leave',
                        [
                            'leaveRequestId' => $leaveRequestId,
                            'childId' => (int) $child->id,
                            'childName' => (string) $leaveRequest->child_name,
                            'routeId' => $routeId,
                            'fromDate' => $fromDate,
                            'toDate' => $toDate,
                        ]
                    );
                }
            } catch (\Throwable $exception) {
                Log::warning('Leave request driver notification failed.', [
                    'leave_request_id' => $leaveRequestId,
                    'exception_class' => $exception::class,
                ]);
            }

            $this->notifyPanelUsersForMobileRequest(
                userId: (int) $user->id,
                parent: $parent,
                title: 'New leave request',
                message: sprintf(
                    '%s leave request submitted for %s to %s.',
                    (string) $leaveRequest->child_name,
                    (string) optional($leaveRequest->from_date)->format('Y-m-d'),
                    (string) optional($leaveRequest->to_date)->format('Y-m-d')
                ),
                type: 'leave_request',
                payload: [
                    'leaveRequestId' => (int) $leaveRequest->id,
                    'userId' => (int) $user->id,
                    'parentId' => $parent?->id,
                    'childId' => $child?->id,
                ]
            );

            return response()->json([
                'success' => true,
                'message' => 'Leave request created successfully',
                'data' => [
                    'id' => (int) $leaveRequest->id,
                    'childId' => $child?->id ? (int) $child->id : null,
                    'childName' => (string) $leaveRequest->child_name,
                    'fromDate' => optional($leaveRequest->from_date)->format('Y-m-d'),
                    'toDate' => optional($leaveRequest->to_date)->format('Y-m-d'),
                    'reason' => (string) $leaveRequest->reason,
                    'status' => (string) $leaveRequest->status,
                    'createdAt' => optional($leaveRequest->createdAt)->toIso8601String(),
                ],
            ], 201);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function getParentProfile(Request $request)
    {
        try {
            $user = $this->resolveMobileUserByEmail($request->query('email'));
            if (! $user) {
                return response()->json(['message' => 'User not found'], 404);
            }

            $parent = $this->resolveMobileParentProfile((int) $user->id, (string) $user->email);
            $profile = $this->loadMobileParentProfileRecord((int) $user->id);

            return response()->json([
                'success' => true,
                'data' => $this->mapMobileParentProfileResponse($request, $profile, $parent, $user),
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function getChildTripHistory(Request $request, int $child): JsonResponse
    {
        try {
            $user = $this->resolveMobileUserByEmail($request->query('email'));
            if (! $user) {
                return response()->json(['message' => 'User not found'], 404);
            }

            $parent = $this->resolveMobileParentProfile((int) $user->id, (string) $user->email);
            $childRecord = $this->resolveMobileParentChild($child, (int) $user->id, $parent);
            if (! $childRecord) {
                return response()->json(['message' => 'Child not found'], 404);
            }

            if (! Schema::hasTable('trips')) {
                return response()->json(['success' => true, 'data' => []]);
            }

            $routeId = (int) ($childRecord->route_id ?? 0);
            if ($routeId <= 0) {
                return response()->json(['success' => true, 'data' => []]);
            }

            $routeColumn = Schema::hasColumn('trips', 'routeId')
                ? 'routeId'
                : (Schema::hasColumn('trips', 'route_id') ? 'route_id' : null);
            $createdColumn = Schema::hasColumn('trips', 'createdAt')
                ? 'createdAt'
                : (Schema::hasColumn('trips', 'created_at') ? 'created_at' : 'id');

            $query = DB::table('trips');
            if ($routeColumn) {
                $query->where($routeColumn, $routeId);
            }

            $trips = $query
                ->orderByDesc($createdColumn)
                ->orderByDesc('id')
                ->limit(50)
                ->get();

            $route = $this->resolveRouteForMobileParentChild($childRecord);
            $pickupLabel = $this->firstNonEmptyString(
                $this->resolveMobileStopPickupLabel((string) ($childRecord->today_pickup_name ?? '')),
                $this->resolveMobileStopPickupLabel((string) ($childRecord->pickup_name ?? '')),
                (string) ($childRecord->pickup_name ?? '')
            );
            $dropLabel = $this->firstNonEmptyString(
                $this->resolveMobileStopPickupLabel((string) ($childRecord->stop_name ?? '')),
                (string) ($childRecord->school?->school_name ?? ''),
                'School'
            );
            $routeEndpointLabel = $this->resolveMobileRouteEndpointLabel($route);

            $items = $trips->map(function ($trip) use ($childRecord, $route, $pickupLabel, $dropLabel, $routeEndpointLabel) {
                $tripType = strtolower((string) ($trip->tripType ?? $trip->trip_type ?? 'morning'));
                $tripType = $tripType === 'afternoon' ? 'afternoon' : 'morning';
                $stops = $this->decodeMobileTripStops($trip->stops ?? null);
                $childStop = $this->findMobileTripChildStop($stops, (int) $childRecord->id, $tripType);
                $vehicleSegments = $this->getMobileTripVehicleSegments((int) ($trip->id ?? 0));
                $currentSegment = collect($vehicleSegments)->last();
                $childStopLabel = $this->firstNonEmptyString(
                    data_get($childStop, 'stopLabel'),
                    data_get($childStop, 'pickupName'),
                    data_get($childStop, 'name')
                );

                $fromLabel = $tripType === 'afternoon'
                    ? $this->firstNonEmptyString($routeEndpointLabel, $route?->name, 'School')
                    : $this->firstNonEmptyString($childStopLabel, $pickupLabel);
                $toLabel = $tripType === 'afternoon'
                    ? $this->firstNonEmptyString($childStopLabel, $pickupLabel)
                    : $this->firstNonEmptyString($routeEndpointLabel, $dropLabel, $route?->name, 'School');

                return [
                    'id' => (int) ($trip->id ?? 0),
                    'childId' => (int) $childRecord->id,
                    'childName' => (string) ($childRecord->child_name ?? 'Child'),
                    'tripType' => $tripType,
                    'status' => $this->firstNonEmptyString(data_get($childStop, 'status'), $trip->status ?? null, 'waiting'),
                    'routeName' => (string) ($route?->name ?? ''),
                    'driverName' => $this->firstNonEmptyString(
                        data_get($currentSegment, 'driverName'),
                        $route?->driver?->driver_name ?? null
                    ),
                    'pickupLabel' => $fromLabel,
                    'dropLabel' => $toLabel,
                    'stops' => $this->mapMobileTripTimelineStops($stops, (int) $childRecord->id, $tripType),
                    'vehicleSegments' => $vehicleSegments,
                    'startedAt' => $this->mobileIsoDate($trip->createdAt ?? $trip->created_at ?? null),
                    'updatedAt' => $this->mobileIsoDate($trip->updated_at ?? $trip->updatedAt ?? null),
                ];
            })->values()->all();

            return response()->json(['success' => true, 'data' => $items]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function saveTodayPickupStop(Request $request, int $child): JsonResponse
    {
        try {
            $user = $this->resolveMobileUserByEmail($request->input('email'));
            if (! $user) {
                return response()->json(['message' => 'User not found'], 404);
            }
            $parent = $this->resolveMobileParentProfile((int) $user->id, (string) $user->email);
            $record = $this->resolveMobileParentChild($child, (int) $user->id, $parent);
            if (! $record) {
                return response()->json(['message' => 'Child not found'], 404);
            }
            if (! Schema::hasColumn('children', 'today_pickup_name') || ! Schema::hasColumn('children', 'today_pickup_date')) {
                return response()->json(['message' => 'Today pickup columns are unavailable. Run the latest migrations.'], 409);
            }
            $pickupName = null;
            $pickupDate = null;
            if (! $request->isMethod('delete')) {
                $validated = $request->validate([
                    'pickupName' => ['required', 'string', 'max:255'],
                    'pickupDate' => ['nullable', 'date_format:Y-m-d'],
                ]);
                $selected = collect($this->buildMobileChildRouteStopOptions($record))->first(function ($stop) use ($validated) {
                    return (string) $stop['id'] === trim($validated['pickupName'])
                        || (string) $stop['pickupName'] === trim($validated['pickupName']);
                });
                if (! $selected) {
                    return response()->json(['message' => 'Select a pickup point from the assigned route.'], 422);
                }
                $route = $this->resolveRouteForMobileParentChild($record);
                $routeId = (int) ($route?->id ?? $record->route_id ?? 0);
                $pickupPoint = StopPickup::query()
                    ->where('route_id', $routeId)
                    ->where(function ($query) {
                        $query->where('deleted', 0)->orWhereNull('deleted');
                    })
                    ->where('id', $selected['id'])
                    ->first();
                if (! $pickupPoint) {
                    return response()->json(['message' => 'Pickup point is not saved in the admin panel. Please configure the route pickup points first.'], 422);
                }
                $pickupName = (string) $pickupPoint->id;
                $pickupDate = $validated['pickupDate'] ?? now('Asia/Kolkata')->toDateString();
                $record->pickup_name = $pickupName;
            }
            $record->today_pickup_name = $pickupName;
            $record->today_pickup_date = $pickupDate;
            $record->save();

            return response()->json([
                'success' => true,
                'message' => $pickupName === null ? 'Today pickup stop cleared successfully' : 'Today pickup stop saved successfully',
                'data' => $this->mapMobileParentChildResponse($record->fresh()),
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function getChildRouteStops(Request $request, int $child): JsonResponse
    {
        try {
            $user = $this->resolveMobileUserByEmail($request->query('email'));
            if (! $user) {
                return response()->json(['message' => 'User not found'], 404);
            }

            $parent = $this->resolveMobileParentProfile((int) $user->id, (string) $user->email);
            $childRecord = $this->resolveMobileParentChild($child, (int) $user->id, $parent);
            if (! $childRecord) {
                return response()->json(['message' => 'Child not found'], 404);
            }

            return response()->json([
                'success' => true,
                'data' => $this->buildMobileChildRouteStopOptions($childRecord),
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function saveParentProfile(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'email' => ['nullable', 'email'],
                'fullName' => ['nullable', 'string', 'max:255'],
                'motherName' => ['nullable', 'string', 'max:255'],
                'phoneNumber' => ['nullable', 'string', 'max:30'],
                'alternatePhone' => ['nullable', 'string', 'max:30'],
                'homeAddress' => ['nullable', 'string', 'max:5000'],
                'city' => ['nullable', 'string', 'max:255'],
                'state' => ['nullable', 'string', 'max:255'],
                'pincode' => ['nullable', 'string', 'digits:6'],
                'emergencyContact' => ['nullable', 'string', 'max:30'],
                'profileImageUrl' => ['nullable', 'string', 'max:5000'],
                'profileImageBase64' => ['nullable', 'string'],
                'profileImageName' => ['nullable', 'string', 'max:255'],
                'photo' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:5120'],
                'image' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:5120'],
                'profileImage' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:5120'],
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first() ?: 'Validation failed.',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $validated = $validator->validated();

            $resolvedEmail = trim((string) ($validated['email'] ?? $request->query('email') ?? ''));
            $user = $resolvedEmail !== ''
                ? $this->resolveMobileUserByEmail($resolvedEmail)
                : $this->resolveActor($request);
            if (! $user) {
                return response()->json(['message' => 'User not found'], 404);
            }

            $resolvedEmail = trim((string) ($resolvedEmail !== '' ? $resolvedEmail : ($user->email ?? '')));
            $parent = $this->resolveMobileParentProfile((int) $user->id, $resolvedEmail);

            $profileImageUrl = trim((string) ($validated['profileImageUrl'] ?? ''));
            $uploadedProfileImage = $request->file('profileImage')
                ?: $request->file('photo')
                ?: $request->file('image');

            if ($uploadedProfileImage) {
                $storedPhoto = $this->storeLoginUserPhotoFromUpload($uploadedProfileImage, (int) $user->id);
                if (! $storedPhoto) {
                    throw ValidationException::withMessages([
                        'profileImage' => ['Unable to store uploaded profile image.'],
                    ]);
                }

                $profileImageUrl = asset('storage/' . ltrim($storedPhoto, '/'));
            } elseif (trim((string) ($validated['profileImageBase64'] ?? '')) !== '') {
                $profileImageUrl = $this->storeMobileParentProfileImage(
                    $request,
                    (int) $user->id,
                    (string) $validated['profileImageBase64'],
                    $validated['profileImageName'] ?? null
                );
            }

            if (Schema::hasTable('parents') && $parent) {
                $parentUpdates = [];

                if (Schema::hasColumn('parents', 'father_name')) {
                    $parentUpdates['father_name'] = $validated['fullName'] ?? null;
                } elseif (Schema::hasColumn('parents', 'parent_name')) {
                    $parentUpdates['parent_name'] = $validated['fullName'] ?? null;
                } elseif (Schema::hasColumn('parents', 'name')) {
                    $parentUpdates['name'] = $validated['fullName'] ?? null;
                }

                if (Schema::hasColumn('parents', 'mother_name')) {
                    $parentUpdates['mother_name'] = $validated['motherName'] ?? null;
                }
                if (Schema::hasColumn('parents', 'contact_number')) {
                    $parentUpdates['contact_number'] = $validated['phoneNumber'] ?? null;
                } elseif (Schema::hasColumn('parents', 'parent_phone')) {
                    $parentUpdates['parent_phone'] = $validated['phoneNumber'] ?? null;
                } elseif (Schema::hasColumn('parents', 'mobile')) {
                    $parentUpdates['mobile'] = $validated['phoneNumber'] ?? null;
                }
                if (Schema::hasColumn('parents', 'alternative_contact_number')) {
                    $parentUpdates['alternative_contact_number'] = $validated['alternatePhone'] ?? null;
                }
                if (Schema::hasColumn('parents', 'address')) {
                    $parentUpdates['address'] = $validated['homeAddress'] ?? null;
                }
                if (Schema::hasColumn('parents', 'address_1')) {
                    $parentUpdates['address_1'] = $validated['homeAddress'] ?? null;
                }
                if (Schema::hasColumn('parents', 'city')) {
                    $parentUpdates['city'] = $validated['city'] ?? null;
                }
                if (Schema::hasColumn('parents', 'state')) {
                    $parentUpdates['state'] = $validated['state'] ?? null;
                }
                if (Schema::hasColumn('parents', 'pincode')) {
                    $parentUpdates['pincode'] = $validated['pincode'] ?? null;
                }
                if (Schema::hasColumn('parents', 'emergency_phone')) {
                    $parentUpdates['emergency_phone'] = $validated['emergencyContact'] ?? null;
                }

                if ($parentUpdates !== []) {
                    DB::table('parents')->where('id', (int) $parent->id)->update($parentUpdates);
                }
            }

            if (Schema::hasTable('parent_profiles')) {
                $columns = Schema::getColumnListing('parent_profiles');
                $record = [];

                if (in_array('user_id', $columns, true)) {
                    $record['user_id'] = (int) $user->id;
                }
                if (in_array('parent_id', $columns, true)) {
                    $record['parent_id'] = $parent?->id;
                }
                if (in_array('email', $columns, true)) {
                    $record['email'] = (string) $user->email;
                }
                if (in_array('full_name', $columns, true)) {
                    $record['full_name'] = $validated['fullName'] ?? null;
                }
                if (in_array('mother_name', $columns, true)) {
                    $record['mother_name'] = $validated['motherName'] ?? null;
                }
                if (in_array('phone_number', $columns, true)) {
                    $record['phone_number'] = $validated['phoneNumber'] ?? null;
                }
                if (in_array('alternate_phone', $columns, true)) {
                    $record['alternate_phone'] = $validated['alternatePhone'] ?? null;
                }
                if (in_array('alternate_mobile', $columns, true)) {
                    $record['alternate_mobile'] = $validated['alternatePhone'] ?? null;
                }
                if (in_array('home_address', $columns, true)) {
                    $record['home_address'] = $validated['homeAddress'] ?? null;
                }
                if (in_array('address', $columns, true)) {
                    $record['address'] = $validated['homeAddress'] ?? null;
                }
                if (in_array('city', $columns, true)) {
                    $record['city'] = $validated['city'] ?? null;
                }
                if (in_array('state', $columns, true)) {
                    $record['state'] = $validated['state'] ?? null;
                }
                if (in_array('pincode', $columns, true)) {
                    $record['pincode'] = $validated['pincode'] ?? null;
                }
                if (in_array('emergency_contact', $columns, true)) {
                    $record['emergency_contact'] = $validated['emergencyContact'] ?? null;
                }
                if (in_array('emergency_phone', $columns, true)) {
                    $record['emergency_phone'] = $validated['emergencyContact'] ?? null;
                }
                if (in_array('profile_image_url', $columns, true)) {
                    $record['profile_image_url'] = $profileImageUrl !== '' ? $profileImageUrl : null;
                }
                if (in_array('mobile', $columns, true)) {
                    $record['mobile'] = $validated['phoneNumber'] ?? null;
                }
                if (in_array('parent_name', $columns, true)) {
                    $record['parent_name'] = $validated['fullName'] ?? null;
                }
                if (in_array('updated_at', $columns, true)) {
                    $record['updated_at'] = now();
                } elseif (in_array('updatedAt', $columns, true)) {
                    $record['updatedAt'] = now();
                }

                $existing = DB::table('parent_profiles')->where('user_id', (int) $user->id)->first();
                if ($existing) {
                    $profileId = $existing->id;
                    DB::table('parent_profiles')->where('id', $existing->id)->update($record);
                } else {
                    if (in_array('createdAt', $columns, true)) {
                        $record['createdAt'] = now();
                    }
                    if (in_array('created_at', $columns, true)) {
                        $record['created_at'] = now();
                    }
                    $profileId = DB::table('parent_profiles')->insertGetId($record);
                }
                // Personal emergency numbers are edited here, separately from
                // school-managed phone numbers. Never copy numbers into logs.
                $previous = trim((string) ($existing->emergency_contact ?? $existing->emergency_phone ?? ''));
                $current = trim((string) ($record['emergency_contact'] ?? $record['emergency_phone'] ?? ''));
                if ($current !== $previous && $request->hasHeader('X-Activity-Session')) {
                    try {
                        $actor = \App\Support\ActivityContext::mobileActor($request);
                        if (($actor['actor_type'] ?? null) === 'parent' && (int) $actor['user_id'] === (int) $user->id) {
                            $action = $current === '' ? 'contact_removed' : ($previous === '' ? 'contact_added' : 'contact_updated');
                            DB::table('parent_profile_logs')->insert([
                                'parent_profile_id' => $profileId, 'action' => $action,
                                'message' => 'Emergency '.str_replace('_', ' ', $action),
                                'performed_by' => $user->id, 'performed_by_type' => 'parent',
                                'source' => 'Mobile App', 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
                            ]);
                        }
                    } catch (\Throwable $error) {
                        report($error);
                    }
                }
            }

            if ($profileImageUrl !== '' && Schema::hasTable('users') && Schema::hasColumn('users', 'photo')) {
                $relativePhoto = preg_replace('#^https?://[^/]+/#', '', $profileImageUrl);
                DB::table('users')->where('id', (int) $user->id)->update([
                    'photo' => $relativePhoto ?: $profileImageUrl,
                ]);
            }

            $refreshedParent = $this->resolveMobileParentProfile((int) $user->id, $resolvedEmail);
            $refreshedProfile = $this->loadMobileParentProfileRecord((int) $user->id);
            $refreshedUser = User::query()->find((int) $user->id) ?? $user;

            $responseData = $this->mapMobileParentProfileResponse($request, $refreshedProfile, $refreshedParent, $refreshedUser);
            if (trim((string) ($responseData['profileImageUrl'] ?? '')) === '' && $profileImageUrl !== '') {
                $responseData['profileImageUrl'] = $this->mobileAbsoluteUrl($request, $profileImageUrl);
            }

            return response()->json([
                'success' => true,
                'message' => 'Parent profile saved successfully',
                'data' => $responseData,
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function deleteParentChild(Request $request, Child $child): JsonResponse
    {
        try {
            $user = $this->resolveMobileUserByEmail($request->query('email'));
            if (! $user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not found.',
                ], 404);
            }

            $parent = $this->resolveMobileParentProfile((int) $user->id, (string) $user->email);
            $ownedChild = $this->resolveMobileParentChild((int) $child->id, (int) $user->id, $parent);

            if (! $ownedChild) {
                return response()->json([
                    'success' => false,
                    'message' => 'Child not found for this parent.',
                ], 404);
            }

            $ownedChild->deleted = 1;
            $ownedChild->save();

            return response()->json([
                'success' => true,
                'message' => 'Child deleted successfully.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function getEmergencyContacts(Request $request)
    {
        try {
            $user = $this->resolveMobileUserByEmail($request->query('email'));
            if (! $user) {
                return response()->json(['message' => 'User not found'], 404);
            }

            return response()->json([
                'success' => true,
                'data' => $this->resolveManagedEmergencyContactsForUser($user),
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function saveEmergencyContacts(Request $request)
    {
        try {
            $validated = $request->validate([
                'email' => ['required', 'email'],
                'schoolContact' => ['nullable', 'string', 'max:30'],
                'transportContact' => ['nullable', 'string', 'max:30'],
                'notes' => ['nullable', 'string', 'max:5000'],
            ]);

            $user = $this->resolveMobileUserByEmail($validated['email']);
            if (! $user) {
                return response()->json(['message' => 'User not found'], 404);
            }

            if (! $user->isAdmin()) {
                return response()->json([
                    'message' => 'Emergency contacts are managed by the school/admin and cannot be changed from the parent app.',
                ], 403);
            }

            if (
                ! Schema::hasTable('emergency_contacts') ||
                ! Schema::hasColumn('emergency_contacts', 'user_id') ||
                ! Schema::hasColumn('emergency_contacts', 'school_contact') ||
                ! Schema::hasColumn('emergency_contacts', 'transport_contact')
            ) {
                return response()->json([
                    'message' => 'Emergency contact storage is not available in this deployment.',
                ], 400);
            }

            $columns = Schema::getColumnListing('emergency_contacts');
            $record = [
                'user_id' => (int) $user->id,
                'school_contact' => $validated['schoolContact'] ?? null,
                'transport_contact' => $validated['transportContact'] ?? null,
            ];

            if (in_array('email', $columns, true)) {
                $record['email'] = (string) $user->email;
            }
            if (in_array('notes', $columns, true)) {
                $record['notes'] = $validated['notes'] ?? null;
            }
            if (in_array('updated_at', $columns, true)) {
                $record['updated_at'] = now();
            } elseif (in_array('updatedAt', $columns, true)) {
                $record['updatedAt'] = now();
            }

            $existing = DB::table('emergency_contacts')->where('user_id', (int) $user->id)->first();
            if ($existing) {
                DB::table('emergency_contacts')->where('id', $existing->id)->update($record);
            } else {
                if (in_array('createdAt', $columns, true)) {
                    $record['createdAt'] = now();
                }
                if (in_array('created_at', $columns, true)) {
                    $record['created_at'] = now();
                }
                DB::table('emergency_contacts')->insert($record);
            }

            try {
                $this->pushNotifications->sendToUsers(
                    [(int) $user->id],
                    'Emergency contacts updated',
                    'Emergency contact details were updated by the admin panel.',
                    'emergency',
                    ['managedBy' => 'admin']
                );
            } catch (\Throwable $exception) {
                Log::warning('Emergency contacts notification failed.', [
                    'user_id' => (int) $user->id,
                    'exception_class' => $exception::class,
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Emergency contacts saved successfully',
                'data' => $this->resolveManagedEmergencyContactsForUser($user),
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function leaveIndex(Request $request)
    {
        try {
            $panel = $this->resolvePanelContext($request);

            return view('mobile_requests.leave_index', [
                'panel' => $panel,
                'pageTitle' => 'Leave Requests',
                'pageDescription' => 'View leave requests submitted from the transport mobile application.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function leaveList(Request $request)
    {
        try {
            $panel = $this->resolvePanelContext($request);

            $draw = (int) $request->input('sEcho');
            $row = (int) $request->input('iDisplayStart', 0);
            $rowperpage = (int) $request->input('iDisplayLength', 25);
            $indexColumn = (int) $request->input('iSortCol_0', 0);
            $columnName = $request->input('mDataProp_' . $indexColumn, 'id');
            $columnSortOrder = in_array($request->input('sSortDir_0'), ['asc', 'desc'], true)
                ? $request->input('sSortDir_0')
                : 'desc';
            $searchValue = trim((string) $request->input('sSearch'));

            $sortableColumns = ['id', 'school_name', 'child_name', 'parent_name', 'reason', 'from_date', 'to_date', 'submitted_at'];
            if (! in_array($columnName, $sortableColumns, true)) {
                $columnName = 'id';
            }

            $leaveRequestsHasParentId = Schema::hasColumn('leave_requests', 'parent_id');
            $leaveRelations = ['user', 'child.parent', 'child.school'];
            if ($leaveRequestsHasParentId) {
                $leaveRelations[] = 'parent.children.school';
            }

            $query = LeaveRequest::query()->with($leaveRelations);
            $this->applyLeavePanelScope($query, $panel, $request);

            $totalRecords = (clone $query)->count();

            if ($searchValue !== '') {
                $query->where(function ($leaveQuery) use ($searchValue, $leaveRequestsHasParentId) {
                    $leaveQuery
                        ->where('reason', 'like', "%{$searchValue}%")
                        ->orWhere('email', 'like', "%{$searchValue}%")
                        ->orWhere('child_name', 'like', "%{$searchValue}%")
                        ->orWhereHas('user', function ($userQuery) use ($searchValue) {
                            $userQuery->where('first_name', 'like', "%{$searchValue}%")
                                ->orWhere('last_name', 'like', "%{$searchValue}%")
                                ->orWhere('email', 'like', "%{$searchValue}%")
                                ->orWhere('mobile', 'like', "%{$searchValue}%");
                        })
                        ->orWhereHas('child', function ($childQuery) use ($searchValue) {
                            $childQuery->where('child_name', 'like', "%{$searchValue}%")
                                ->orWhereHas('parent', function ($parentQuery) use ($searchValue) {
                                    $parentQuery->where('father_name', 'like', "%{$searchValue}%")
                                        ->orWhere('mother_name', 'like', "%{$searchValue}%")
                                        ->orWhere('contact_number', 'like', "%{$searchValue}%")
                                        ->orWhere('email', 'like', "%{$searchValue}%");
                                })
                                ->orWhereHas('school', function ($schoolQuery) use ($searchValue) {
                                    $schoolQuery->where('school_name', 'like', "%{$searchValue}%");
                                });
                        });

                    if ($leaveRequestsHasParentId) {
                        $leaveQuery->orWhereHas('parent', function ($parentQuery) use ($searchValue) {
                            $parentQuery->where('father_name', 'like', "%{$searchValue}%")
                                ->orWhere('mother_name', 'like', "%{$searchValue}%")
                                ->orWhere('contact_number', 'like', "%{$searchValue}%")
                                ->orWhere('email', 'like', "%{$searchValue}%")
                                ->orWhereHas('children.school', function ($schoolQuery) use ($searchValue) {
                                    $schoolQuery->where('school_name', 'like', "%{$searchValue}%");
                                });
                        });
                    }
                });
            }

            $totalRecordwithFilter = (clone $query)->count();

            $requests = $query->get()->map(function (LeaveRequest $leaveRequest) {
                $parent = $this->resolveRequestParent($leaveRequest, $leaveRequest->child);
                $child = $leaveRequest->child;
                $user = $leaveRequest->user;

                return [
                    'id' => $leaveRequest->id,
                    'child_name' => $child?->child_name ?: ($leaveRequest->child_name ?: '-'),
                    'parent_name' => $this->resolveRequesterName($parent, $user),
                    'school_name' => $this->resolveLeaveSchoolName($leaveRequest, $child, $parent),
                    'reason' => $leaveRequest->reason ?: '-',
                    'from_date' => DateFormat::formatDate($leaveRequest->from_date),
                    'to_date' => DateFormat::formatDate($leaveRequest->to_date),
                    'status' => (string) ($leaveRequest->status ?? 'requested'),
                    'submitted_at' => DateFormat::formatDateTime($leaveRequest->createdAt?->copy()->setTimezone('Asia/Kolkata')),
                ];
            });

            $requests = $this->sortLeaveRecords($requests, $columnName, $columnSortOrder)
                ->slice($row, $rowperpage)
                ->values();

            return response()->json([
                'draw' => $draw,
                'sEcho' => $draw,
                'recordsTotal' => $totalRecords,
                'recordsFiltered' => $totalRecordwithFilter,
                'iTotalRecords' => $totalRecords,
                'iTotalDisplayRecords' => $totalRecordwithFilter,
                'data' => $requests,
                'aaData' => $requests,
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function destroyLeave(Request $request, $schoolSlugOrId, $id = null)
    {
        try {
            $id = $this->normalizeRouteId($schoolSlugOrId, $id);
            $panel = $this->resolvePanelContext($request);

            $query = LeaveRequest::query();
            $this->applyLeavePanelScope($query, $panel, $request);

            $leaveRequest = $query->findOrFail($id);
            $leaveRequest->delete();

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => true,
                    'message' => 'Leave request deleted successfully.',
                ]);
            }

            return back()->with('success', 'Leave request deleted successfully.');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function multiDeleteLeave(Request $request)
    {
        try {
            $panel = $this->resolvePanelContext($request);
            $ids = collect($request->input('ids', []))
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->values();

            if ($ids->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No IDs provided',
                ]);
            }

            $query = LeaveRequest::query()->whereIn('id', $ids->all());
            $this->applyLeavePanelScope($query, $panel, $request);
            $deleted = $query->delete();

            return response()->json([
                'success' => $deleted > 0,
                'message' => $deleted > 0
                    ? 'Selected leave requests deleted successfully.'
                    : 'No leave requests matched the selected IDs.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function reviewLeave(Request $request, $schoolSlugOrId, $id = null): RedirectResponse|JsonResponse
    {
        try {
            $id = $this->normalizeRouteId($schoolSlugOrId, $id);
            $panel = $this->resolvePanelContext($request);

            $validated = $request->validate([
                'status' => ['required', Rule::in(['approved', 'rejected', 'requested'])],
                'admin_notes' => ['nullable', 'string', 'max:1000'],
            ]);

            $query = LeaveRequest::query();
            $this->applyLeavePanelScope($query, $panel, $request);

            $leaveRequest = $query->findOrFail($id);
            $this->fillReviewFields($leaveRequest, $validated['status'], $validated['admin_notes'] ?? null);
            $leaveRequest->save();

            try {
                $this->pushNotifications->sendToUsers(
                    [(int) $leaveRequest->user_id],
                    'Leave request updated',
                    'Your leave request status is now ' . strtoupper($validated['status']) . '.',
                    'leave_request',
                    [
                        'leaveRequestId' => (int) $leaveRequest->id,
                        'status' => $validated['status'],
                    ]
                );
            } catch (\Throwable $exception) {
                Log::warning('Leave request review notification failed.', [
                    'leave_request_id' => (int) $leaveRequest->id,
                    'exception_class' => $exception::class,
                ]);
            }

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => true,
                    'message' => 'Leave request updated successfully.',
                ]);
            }

            return back()->with('success', 'Leave request updated successfully.');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function supportIndex(Request $request)
    {
        try {
            $panel = $this->resolvePanelContext($request);
            $user = Auth::user();
            $query = SupportRequest::query()->with(['user', 'reviewer', 'parent.children.school']);
            $supportRequestsHasParentId = Schema::hasColumn('support_requests', 'parent_id');

            if ($panel['school_id']) {
                $this->applySupportSchoolScope($query, $panel['school_id']);
            } elseif ($request->filled('school_id')) {
                $this->applySupportSchoolScope($query, (int) $request->input('school_id'));
            }

            $status = trim((string) $request->input('status'));
            if ($status !== '') {
                $query->where('status', $status);
            }

            $search = trim((string) $request->input('search'));
            if ($search !== '') {
                $query->where(function ($supportQuery) use ($search, $supportRequestsHasParentId) {
                    $supportQuery
                        ->where('subject', 'like', "%{$search}%")
                        ->orWhere('message', 'like', "%{$search}%")
                        ->orWhere('category', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhereHas('user', function ($userQuery) use ($search) {
                            $userQuery->where('first_name', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%")
                                ->orWhere('mobile', 'like', "%{$search}%");
                        });

                    if ($supportRequestsHasParentId) {
                        $supportQuery->orWhereHas('parent', function ($parentQuery) use ($search) {
                            $parentQuery->where('father_name', 'like', "%{$search}%")
                                ->orWhere('mother_name', 'like', "%{$search}%")
                                ->orWhere('contact_number', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%")
                                ->orWhereHas('children.school', function ($schoolQuery) use ($search) {
                                    $schoolQuery->where('school_name', 'like', "%{$search}%");
                                });
                        });
                    }
                });
            }

            $direction = $request->input('sort_direction') === 'asc' ? 'asc' : 'desc';
            $requests = $query->orderBy('id', $direction)->paginate(12)->withQueryString();
            $requests = $this->hydrateSupportRequestContext($requests);

            return view('mobile_requests.support_index', [
                'panel' => $panel,
                'pageTitle' => 'Support Requests',
                'pageDescription' => 'Track parent-raised support tickets and close the loop from the panel.',
                'requests' => $requests,
                'canReviewSupportRequests' => $user?->canAccessAdminRoute(PermissionName::normalize(
                    $panel['is_school_panel'] ? 'school.supportRequests.review' : 'supportRequests.review'
                )) ?? false,
                'canDeleteSupportRequests' => $user?->canAccessAdminRoute(PermissionName::normalize(
                    $panel['is_school_panel'] ? 'school.supportRequests.destroy' : 'supportRequests.destroy'
                )) ?? false,
                'statusOptions' => [
                    'open' => 'Open',
                    'in_progress' => 'In Progress',
                    'closed' => 'Closed',
                ],
                'schoolOptions' => $this->schoolOptions($panel),
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function reviewSupport(Request $request, $schoolSlugOrId, $id = null): RedirectResponse
    {
        try {
            $id = $this->normalizeRouteId($schoolSlugOrId, $id);
            $panel = $this->resolvePanelContext($request);

            $validated = $request->validate([
                'status' => ['required', Rule::in(['open', 'in_progress', 'closed'])],
                'admin_notes' => ['nullable', 'string', 'max:1000'],
            ]);

            $query = SupportRequest::query();
            if ($panel['school_id']) {
                $this->applySupportSchoolScope($query, $panel['school_id']);
            }

            $supportRequest = $query->findOrFail($id);
            $this->fillReviewFields($supportRequest, $validated['status'], $validated['admin_notes'] ?? null);
            $supportRequest->save();

            try {
                $this->pushNotifications->sendToUsers(
                    [(int) $supportRequest->user_id],
                    'Support request updated',
                    'Your support request "' . ($supportRequest->subject ?: 'ticket') . '" is now ' . strtoupper($validated['status']) . '.',
                    'support_request',
                    [
                        'supportRequestId' => (int) $supportRequest->id,
                        'status' => $validated['status'],
                    ]
                );
            } catch (\Throwable $exception) {
                Log::warning('Support request review notification failed.', [
                    'support_request_id' => (int) $supportRequest->id,
                    'exception_class' => $exception::class,
                ]);
            }

            return back()->with('success', 'Support request updated successfully.');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function destroySupport(Request $request, $schoolSlugOrId, $id = null)
    {
        try {
            $id = $this->normalizeRouteId($schoolSlugOrId, $id);
            $panel = $this->resolvePanelContext($request);

            $query = SupportRequest::query();
            if ($panel['school_id']) {
                $this->applySupportSchoolScope($query, $panel['school_id']);
            }

            $supportRequest = $query->findOrFail($id);
            $supportRequest->delete();

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => true,
                    'message' => 'Support request deleted successfully.',
                ]);
            }

            return back()->with('success', 'Support request deleted successfully.');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function multiDeleteSupport(Request $request)
    {
        try {
            $panel = $this->resolvePanelContext($request);
            $ids = collect($request->input('ids', []))
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->values();

            if ($ids->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No IDs provided',
                ]);
            }

            $query = SupportRequest::query()->whereIn('id', $ids->all());
            if ($panel['school_id']) {
                $this->applySupportSchoolScope($query, $panel['school_id']);
            }

            $deleted = $query->delete();

            return response()->json([
                'success' => $deleted > 0,
                'message' => $deleted > 0
                    ? 'Selected support requests deleted successfully.'
                    : 'No support requests matched the selected IDs.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function resolvePanelContext(Request $request): array
    {
        try {
            $user = Auth::user();
            $isSchoolPanel = $user && method_exists($user, 'isSchool') && $user->isSchool();
            $schoolSlug = $isSchoolPanel ? trim((string) $request->route('schoolSlug')) : null;
            $schoolId = null;

            if ($isSchoolPanel && $user) {
                $schoolId = (int) School::query()
                    ->where(function ($query) {
                        $query->where('deleted', 0)->orWhereNull('deleted');
                    })
                    ->where('user_id', (int) $user->id)
                    ->when($schoolSlug, fn ($query) => $query->where('slug', $schoolSlug))
                    ->value('id');
                abort_unless($schoolId > 0, 403);
            }

            return [
                'is_school_panel' => $isSchoolPanel,
                'school_slug' => $schoolSlug,
                'school_id' => $schoolId > 0 ? $schoolId : null,
            ];
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function schoolOptions(array $panel): Collection
    {
        try {
            $query = School::query()
                ->where(function ($schoolQuery) {
                    $schoolQuery->where('deleted', 0)->orWhereNull('deleted');
                })
                ->orderBy('school_name');

            if ($panel['school_id']) {
                $query->where('id', $panel['school_id']);
            }

            return $query->get(['id', 'school_name']);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function applyLeavePanelScope($query, array $panel, Request $request): void
    {
        try {
            if ($panel['school_id']) {
                $this->applyLeaveSchoolScope($query, $panel['school_id']);
            } elseif ($request->filled('school_id')) {
                $schoolId = (int) $request->input('school_id');
                if ($schoolId > 0) {
                    $this->applyLeaveSchoolScope($query, $schoolId);
                }
            }
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function sortLeaveRecords(Collection $records, string $columnName, string $direction): Collection
    {
        try {
            $sorted = $records->sortBy(function (array $row) use ($columnName) {
                return match ($columnName) {
                    'school_name' => mb_strtolower((string) $row['school_name']),
                    'child_name' => mb_strtolower((string) $row['child_name']),
                    'parent_name' => mb_strtolower((string) $row['parent_name']),
                    'reason' => mb_strtolower((string) $row['reason']),
                    'from_date' => (string) $row['from_date'],
                    'to_date' => (string) $row['to_date'],
                    'submitted_at' => (string) $row['submitted_at'],
                    default => (int) $row['id'],
                };
            });

            return $direction === 'desc' ? $sorted->reverse()->values() : $sorted->values();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function fillReviewFields($model, string $status, ?string $notes): void
    {
        try {
            $model->status = $status;

            if (Schema::hasColumn($model->getTable(), 'admin_notes')) {
                $model->admin_notes = $notes;
            }

            if (Schema::hasColumn($model->getTable(), 'reviewed_by')) {
                $model->reviewed_by = Auth::id();
            }

            if (Schema::hasColumn($model->getTable(), 'reviewed_at')) {
                $model->reviewed_at = now();
            }
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function resolveRequestParent($requestModel, ?Child $child = null): ?Parents
    {
        try {
            if ($requestModel?->relationLoaded('parent') && $requestModel->parent) {
                return $requestModel->parent;
            }

            if ($requestModel?->parent) {
                return $requestModel->parent;
            }

            return $child?->parent;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function resolveLeaveSchoolName(LeaveRequest $leaveRequest, ?Child $child, ?Parents $parent): string
    {
        try {
            $schoolName = trim((string) ($child?->school?->school_name ?? ''));
            return $schoolName !== '' ? $schoolName : '-';
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function resolveRequesterName(?Parents $parent, $user): string
    {
        try {
            $legacyParentName = trim((string) collect([
                $parent->father_name ?? null,
                $parent->mother_name ?? null,
            ])->filter()->join(' / '));
            if ($legacyParentName !== '') {
                return $legacyParentName;
            }

            $userName = trim((string) collect([
                $user->first_name ?? null,
                $user->last_name ?? null,
            ])->filter()->join(' '));

            return $userName !== '' ? $userName : 'Parent User';
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function resolveRequesterContact(?Parents $parent, $user): string
    {
        try {
            $candidates = [
                $parent->contact_number ?? null,
                $parent->alternative_contact_number ?? null,
                $user->mobile ?? null,
            ];

            foreach ($candidates as $value) {
                $value = trim((string) $value);
                if ($value !== '') {
                    return $value;
                }
            }

            return '-';
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function applySupportSchoolScope($query, int $schoolId): void
    {
        try {
            $supportRequestsHasParentId = Schema::hasColumn('support_requests', 'parent_id');
            $parentsHasUserId = Schema::hasColumn('parents', 'user_id');
            $parentsHasEmail = Schema::hasColumn('parents', 'email');
            $supportRequestsHasEmail = Schema::hasColumn('support_requests', 'email');

            $query->whereExists(function ($parentQuery) use ($schoolId, $supportRequestsHasParentId, $parentsHasUserId, $parentsHasEmail, $supportRequestsHasEmail) {
                $parentQuery->select(DB::raw(1))
                    ->from('parents as p')
                    ->join('children as c', 'c.parent_id', '=', 'p.id')
                    ->where(function ($visibilityQuery) use ($supportRequestsHasParentId, $parentsHasUserId, $parentsHasEmail, $supportRequestsHasEmail) {
                        if ($supportRequestsHasParentId) {
                            $visibilityQuery->whereColumn('p.id', 'support_requests.parent_id')
                                ->orWhereColumn('p.login_user_id', 'support_requests.user_id');
                        } else {
                            $visibilityQuery->whereColumn('p.login_user_id', 'support_requests.user_id');
                        }

                        if ($parentsHasUserId) {
                            $visibilityQuery->orWhereColumn('p.user_id', 'support_requests.user_id');
                        }

                        if ($parentsHasEmail && $supportRequestsHasEmail) {
                            $visibilityQuery->orWhereRaw(
                                'LOWER(TRIM(p.email)) COLLATE utf8mb4_unicode_ci = LOWER(TRIM(support_requests.email)) COLLATE utf8mb4_unicode_ci'
                            );
                        }
                    })
                    ->where('c.school_id', $schoolId)
                    ->where(function ($deletedQuery) {
                        $deletedQuery->where('p.deleted', 0)->orWhereNull('p.deleted');
                    })
                    ->where(function ($deletedQuery) {
                        $deletedQuery->where('c.deleted', 0)->orWhereNull('c.deleted');
                    });
            });
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function hydrateSupportRequestContext(LengthAwarePaginator $paginator): LengthAwarePaginator
    {
        try {
            $items = $paginator->getCollection();
            $userIds = $items->pluck('user_id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
            $parentIds = $items->pluck('parent_id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
            $emails = $items->pluck('email')
                ->map(fn ($email) => mb_strtolower(trim((string) $email)))
                ->filter()
                ->unique()
                ->values();

            $parentsQuery = Parents::query()->where(function ($deletedQuery) {
                $deletedQuery->where('deleted', 0)->orWhereNull('deleted');
            });
            $parentsQuery->when($parentIds->isNotEmpty() || $userIds->isNotEmpty() || $emails->isNotEmpty(), function ($query) use ($userIds, $parentIds, $emails) {
                $query->where(function ($linkQuery) use ($userIds, $parentIds, $emails) {
                    if ($parentIds->isNotEmpty()) {
                        $linkQuery->whereIn('id', $parentIds);
                    }

                    if ($userIds->isNotEmpty()) {
                        $method = $parentIds->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                        $linkQuery->{$method}('login_user_id', $userIds);
                    }

                    if (Schema::hasColumn('parents', 'user_id') && $userIds->isNotEmpty()) {
                        $method = ($parentIds->isNotEmpty() || $userIds->isNotEmpty()) ? 'orWhereIn' : 'whereIn';
                        $linkQuery->{$method}('user_id', $userIds);
                    }

                    if (Schema::hasColumn('parents', 'email') && $emails->isNotEmpty()) {
                        $method = ($parentIds->isNotEmpty() || $userIds->isNotEmpty()) ? 'orWhereRaw' : 'whereRaw';
                        $placeholders = implode(',', array_fill(0, $emails->count(), '?'));
                        $linkQuery->{$method}('LOWER(email) IN (' . $placeholders . ')', $emails->all());
                    }
                });
            });

            $parents = $parentsQuery->get();
            $parentsById = $parents->keyBy('id');
            $parentsByUserId = [];
            $parentsByEmail = [];
            foreach ($parents as $parent) {
                foreach (['login_user_id', 'user_id'] as $column) {
                    $userId = (int) ($parent->{$column} ?? 0);
                    if ($userId > 0 && ! isset($parentsByUserId[$userId])) {
                        $parentsByUserId[$userId] = $parent;
                    }
                }

                $email = mb_strtolower(trim((string) ($parent->email ?? '')));
                if ($email !== '' && ! isset($parentsByEmail[$email])) {
                    $parentsByEmail[$email] = $parent;
                }
            }

            $children = Child::query()
                ->with('school')
                ->whereIn('parent_id', $parents->pluck('id')->all())
                ->where(function ($deletedQuery) {
                    $deletedQuery->where('deleted', 0)->orWhereNull('deleted');
                })
                ->get()
                ->groupBy('parent_id');

            $items->transform(function (SupportRequest $supportRequest) use ($parentsById, $parentsByUserId, $children) {
                $userId = (int) $supportRequest->user_id;
                $parentId = (int) ($supportRequest->parent_id ?? 0);
                $email = mb_strtolower(trim((string) ($supportRequest->email ?? '')));
                $parent = $parentsById[$parentId]
                    ?? ($parentsByUserId[$userId] ?? null)
                    ?? ($email !== '' ? ($parentsByEmail[$email] ?? null) : null);
                $childCollection = $parent ? ($children->get($parent->id) ?? collect()) : collect();
                $user = $supportRequest->user;

                $supportRequest->requester_name = $this->resolveRequesterName($parent, $user);
                $supportRequest->requester_contact = $this->resolveRequesterContact($parent, $user);
                $supportRequest->school_name = $childCollection
                    ->map(fn ($child) => $child->school?->school_name)
                    ->filter()
                    ->unique()
                    ->values()
                    ->join(', ') ?: '-';

                $childNames = $childCollection->pluck('child_name')->filter()->unique()->values();
                $supportRequest->child_summary = $childNames->take(3)->join(', ');
                if ($childNames->count() > 3) {
                    $supportRequest->child_summary .= ' +' . ($childNames->count() - 3) . ' more';
                }
                if ($supportRequest->child_summary === '') {
                    $supportRequest->child_summary = '-';
                }

                return $supportRequest;
            });

            $paginator->setCollection($items);
            return $paginator;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function applyLeaveSchoolScope($query, int $schoolId): void
    {
        try {
            $leaveRequestsHasParentId = Schema::hasColumn('leave_requests', 'parent_id');
            $parentsHasUserId = Schema::hasColumn('parents', 'user_id');
            $parentsHasEmail = Schema::hasColumn('parents', 'email');
            $leaveRequestsHasEmail = Schema::hasColumn('leave_requests', 'email');

            $query->where(function ($leaveQuery) use ($schoolId, $leaveRequestsHasParentId, $parentsHasUserId, $parentsHasEmail, $leaveRequestsHasEmail) {
                $leaveQuery->whereHas('child', function ($childQuery) use ($schoolId) {
                    $childQuery->where('school_id', $schoolId);
                });

                $leaveQuery->orWhere(function ($unresolvedLeaveQuery) use ($schoolId, $leaveRequestsHasParentId, $parentsHasUserId, $parentsHasEmail, $leaveRequestsHasEmail) {
                    $unresolvedLeaveQuery
                        ->where(function ($childIdQuery) {
                            $childIdQuery->whereNull('leave_requests.child_id')
                                ->orWhere('leave_requests.child_id', 0);
                        })
                        ->whereExists(function ($parentQuery) use ($schoolId, $leaveRequestsHasParentId, $parentsHasUserId, $parentsHasEmail, $leaveRequestsHasEmail) {
                            $parentQuery->select(DB::raw(1))
                                ->from('parents as p')
                                ->join('children as c', 'c.parent_id', '=', 'p.id')
                                ->where(function ($visibilityQuery) use ($leaveRequestsHasParentId, $parentsHasUserId, $parentsHasEmail, $leaveRequestsHasEmail) {
                                    if ($leaveRequestsHasParentId) {
                                        $visibilityQuery->whereColumn('p.id', 'leave_requests.parent_id')
                                            ->orWhereColumn('p.login_user_id', 'leave_requests.user_id');
                                    } else {
                                        $visibilityQuery->whereColumn('p.login_user_id', 'leave_requests.user_id');
                                    }

                                    if ($parentsHasUserId) {
                                        $visibilityQuery->orWhereColumn('p.user_id', 'leave_requests.user_id');
                                    }

                                    if ($parentsHasEmail && $leaveRequestsHasEmail) {
                                        $visibilityQuery->orWhereRaw(
                                            'LOWER(TRIM(p.email)) COLLATE utf8mb4_unicode_ci = LOWER(TRIM(leave_requests.email)) COLLATE utf8mb4_unicode_ci'
                                        );
                                    }
                                })
                                ->where('c.school_id', $schoolId)
                                ->whereRaw(
                                    'LOWER(TRIM(c.child_name)) COLLATE utf8mb4_unicode_ci = LOWER(TRIM(leave_requests.child_name)) COLLATE utf8mb4_unicode_ci'
                                )
                                ->where(function ($deletedQuery) {
                                    $deletedQuery->where('p.deleted', 0)->orWhereNull('p.deleted');
                                })
                                ->where(function ($deletedQuery) {
                                    $deletedQuery->where('c.deleted', 0)->orWhereNull('c.deleted');
                                });
                        });
                });
            });
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function resolveMobileUserByEmail(?string $email): ?User
    {
        try {
            if (request()->is('api/mobile/*')) return Auth::user();
            $email = trim((string) $email);
            if ($email === '') {
                return null;
            }

            $user = User::query()
                ->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
                ->where(function ($query) {
                    if (Schema::hasColumn('users', 'deleted')) {
                        $query->where('deleted', 0)->orWhereNull('deleted');
                        return;
                    }

                    $query->whereRaw('1 = 1');
                })
                ->first();

            if ($user) {
                return $user;
            }

            if (! Schema::hasTable('parents')) {
                return null;
            }

            $parent = Parents::query()
                ->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
                ->where(function ($query) {
                    if (Schema::hasColumn('parents', 'deleted')) {
                        $query->where('deleted', 0)->orWhereNull('deleted');
                        return;
                    }

                    $query->whereRaw('1 = 1');
                })
                ->latest('id')
                ->first();

            if (! $parent) {
                return null;
            }

            $linkedUserId = (int) ($parent->login_user_id ?? $parent->user_id ?? 0);
            if ($linkedUserId <= 0) {
                return null;
            }

            return User::query()
                ->where('id', $linkedUserId)
                ->where(function ($query) {
                    if (Schema::hasColumn('users', 'deleted')) {
                        $query->where('deleted', 0)->orWhereNull('deleted');
                        return;
                    }

                    $query->whereRaw('1 = 1');
                })
                ->first();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function resolveMobileParentProfile(int $userId, ?string $email = null): ?Parents
    {
        try {
            if (request()->is('api/mobile/*')) {
                return Parents::with('children.school')->withCount('children')
                    ->where('login_user_id', Auth::id())->where('deleted', 0)
                    ->orderByDesc('children_count')->latest('id')->first();
            }
            $email = trim((string) $email);
            $baseQuery = fn () => Parents::query()
                ->with(['children.school'])
                ->withCount('children')
                ->where(function ($deletedQuery) {
                    $deletedQuery->where('deleted', 0)->orWhereNull('deleted');
                });

            $loginQuery = $baseQuery()->where(function ($parentQuery) use ($userId) {
                $parentQuery->where('login_user_id', $userId);

                if (Schema::hasColumn('parents', 'user_id')) {
                    $parentQuery->orWhere('user_id', $userId);
                }
            });

            $parent = (clone $loginQuery)
                ->orderByDesc('children_count')
                ->latest('id')
                ->first();
            if ($parent) {
                return $parent;
            }

            if ($email === '') {
                return null;
            }

            return $baseQuery()
                ->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
                ->orderByDesc('children_count')
                ->latest('id')
                ->first();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function resolveMobileParentChild(int $childId, int $userId, ?Parents $parent): ?Child
    {
        try {
            if (request()->is('api/mobile/*')) {
                return Auth::user()->restrictChildren(Child::with(['school', 'route.driver', 'route.vehicle']))
                    ->find($childId);
            }
            $query = Child::query()
                ->with(['school', 'route.driver', 'route.vehicle'])
                ->where('id', $childId)
                ->where(function ($deletedQuery) {
                    $deletedQuery->where('deleted', 0)->orWhereNull('deleted');
                });

            if ($parent) {
                $query->where('parent_id', (int) $parent->id);
                return $query->first();
            }

            return $query->whereExists(function ($parentQuery) use ($userId) {
                $parentQuery->select(DB::raw(1))
                    ->from('parents')
                    ->whereColumn('parents.id', 'children.parent_id')
                    ->where(function ($ownershipQuery) use ($userId) {
                        $ownershipQuery->where('parents.login_user_id', $userId);

                        if (Schema::hasColumn('parents', 'user_id')) {
                            $ownershipQuery->orWhere('parents.user_id', $userId);
                        }
                    })
                    ->where(function ($deletedQuery) {
                        $deletedQuery->where('parents.deleted', 0)->orWhereNull('parents.deleted');
                    });
            });

            $resolvedChild = $query->first();
            if ($resolvedChild) {
                return $resolvedChild;
            }

            if (Schema::hasColumn('children', 'user_id')) {
                return Child::query()
                    ->with(['school', 'route.driver', 'route.vehicle'])
                    ->where('id', $childId)
                    ->where('user_id', $userId)
                    ->where(function ($deletedQuery) {
                        $deletedQuery->where('deleted', 0)->orWhereNull('deleted');
                    })
                    ->first();
            }

            return null;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function resolvePanelRecipientUserIdsForParent(?Parents $parent, int $userId): array
    {
        try {
            $recipientIds = User::query()
                ->get()
                ->filter(fn (User $candidate) => method_exists($candidate, 'isAdmin') && $candidate->isAdmin())
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if ($parent && ! $parent->relationLoaded('children')) {
                $parent->loadMissing('children.school');
            }

            $schoolUserIds = $parent
                ? $parent->children
                    ->map(fn ($child) => (int) ($child->school->user_id ?? 0))
                    ->filter(fn ($id) => $id > 0)
                    ->all()
                : [];

            $recipientIds[] = $userId;

            return array_values(array_unique(array_filter([
                ...$recipientIds,
                ...$schoolUserIds,
            ], fn ($id) => (int) $id > 0)));
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function notifyPanelUsersForMobileRequest(int $userId, ?Parents $parent, string $title, string $message, string $type, array $payload = []): void
    {
        try {
            $recipientIds = $this->resolvePanelRecipientUserIdsForParent($parent, $userId);
            if ($recipientIds === []) {
                return;
            }

            try {
                $this->pushNotifications->sendToUsers(
                    $recipientIds,
                    $title,
                    $message,
                    $type,
                    $payload
                );
            } catch (\Throwable $exception) {
                Log::warning('Mobile request notification failed.', [
                    'user_id' => $userId,
                    'type' => $type,
                    'exception_class' => $exception::class,
                ]);
            }
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function insertMobileRequestRecord(string $table, array $payload): int
    {
        try {
            $columns = Schema::getColumnListing($table);
            $record = [];

            foreach ($payload as $column => $value) {
                if (in_array($column, $columns, true)) {
                    $record[$column] = $value;
                }
            }

            if (in_array('createdAt', $columns, true) && ! array_key_exists('createdAt', $record)) {
                $record['createdAt'] = now();
            }
            if (in_array('created_at', $columns, true) && ! array_key_exists('created_at', $record)) {
                $record['created_at'] = now();
            }
            if (in_array('updated_at', $columns, true) && ! array_key_exists('updated_at', $record)) {
                $record['updated_at'] = now();
            } elseif (in_array('updatedAt', $columns, true) && ! array_key_exists('updatedAt', $record)) {
                $record['updatedAt'] = now();
            }

            return (int) DB::table($table)->insertGetId($record);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function loadMobileParentProfileRecord(int $userId): ?object
    {
        try {
            if (! Schema::hasTable('parent_profiles')) {
                return null;
            }

            return DB::table('parent_profiles')->where('user_id', $userId)->first();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function mapMobileParentProfileResponse(Request $request, ?object $profile, ?Parents $parent, User $user): array
    {
        try {
            $children = $parent?->relationLoaded('children')
                ? $parent->children
                : ($parent?->children()->with(['school', 'route.driver', 'route.vehicle'])->get() ?? collect());

            if ($children instanceof Collection && method_exists($children, 'loadMissing')) {
                $children = $children->loadMissing(['school', 'route.driver', 'route.vehicle']);
            } else {
                $children = collect($children);
            }

            if ($children->isEmpty() && Schema::hasColumn('children', 'user_id')) {
                $children = Child::query()
                    ->with(['school', 'route.driver', 'route.vehicle'])
                    ->where('user_id', (int) $user->id)
                    ->where(function ($deletedQuery) {
                        $deletedQuery->where('deleted', 0)->orWhereNull('deleted');
                    })
                    ->orderByDesc('id')
                    ->get();
            }

            $userFullName = trim((string) collect([
                $user->first_name ?? null,
                $user->last_name ?? null,
            ])->filter()->join(' '));

            $userPhoto = trim((string) ($user->photo ?? ''));
            $defaultUserPhoto = trim((string) $this->defaultUserPhotoPath());
            $preferredProfileImage = $this->firstNonEmptyString(
                data_get($profile, 'profile_image_url'),
                data_get($profile, 'profileImageUrl')
            );

            if ($preferredProfileImage === '' && $userPhoto !== '' && $userPhoto !== $defaultUserPhoto) {
                $preferredProfileImage = $userPhoto;
            }

            $response = [
                'email' => (string) ($user->email ?? data_get($profile, 'email') ?? data_get($parent, 'email') ?? ''),
                'fullName' => $this->firstNonEmptyString(
                    data_get($parent, 'parent_name'),
                    data_get($parent, 'father_name'),
                    data_get($parent, 'name'),
                    data_get($profile, 'full_name'),
                    data_get($profile, 'fullName'),
                    data_get($profile, 'parent_name'),
                    $userFullName
                ),
                'motherName' => $this->firstNonEmptyString(
                    data_get($parent, 'mother_name'),
                    data_get($profile, 'mother_name'),
                    data_get($profile, 'motherName')
                ),
                'phoneNumber' => $this->firstNonEmptyString(
                    data_get($parent, 'parent_phone'),
                    data_get($parent, 'contact_number'),
                    data_get($parent, 'mobile'),
                    data_get($profile, 'phone_number'),
                    data_get($profile, 'phoneNumber'),
                    data_get($profile, 'parent_phone'),
                    $user->mobile ?? null
                ),
                'alternatePhone' => $this->firstNonEmptyString(
                    data_get($parent, 'alternative_contact_number'),
                    data_get($profile, 'alternate_phone'),
                    data_get($profile, 'alternatePhone'),
                    data_get($profile, 'alternate_mobile')
                ),
                'homeAddress' => $this->firstNonEmptyString(
                    data_get($parent, 'address'),
                    collect([data_get($parent, 'address_1'), data_get($parent, 'address_2')])->filter()->join(', '),
                    data_get($profile, 'home_address'),
                    data_get($profile, 'homeAddress'),
                    data_get($profile, 'address')
                ),
                'city' => $this->firstNonEmptyString(data_get($parent, 'city'), data_get($profile, 'city')),
                'state' => $this->firstNonEmptyString(data_get($parent, 'state'), data_get($profile, 'state')),
                'pincode' => $this->firstNonEmptyString(data_get($parent, 'pincode'), data_get($profile, 'pincode')),
                'emergencyContact' => $this->firstNonEmptyString(
                    data_get($parent, 'emergency_phone'),
                    data_get($parent, 'alternative_contact_number'),
                    data_get($profile, 'emergency_contact'),
                    data_get($profile, 'emergencyContact'),
                    data_get($profile, 'emergency_phone')
                ),
                'profileImageUrl' => $this->mobileAbsoluteUrl(
                    $request,
                    $preferredProfileImage
                ),
            ];

            if ($children->isNotEmpty()) {
                $response['children'] = $children
                    ->map(fn (Child $child) => $this->mapMobileParentChildResponse($child))
                    ->values()
                    ->all();
            }

            return $response;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function resolveCancelledChildIdsForActiveTrips(array $childIds): array
    {
        try {
            $childIds = collect($childIds)
                ->map(fn ($id) => is_numeric($id) ? (int) $id : null)
                ->filter(fn ($id) => ! is_null($id) && $id > 0)
                ->unique()
                ->values()
                ->all();

            if (empty($childIds) || ! Schema::hasTable('trips') || ! Schema::hasColumn('trips', 'status')) {
                return [];
            }

            $tripRows = DB::table('trips')
                ->select('stops')
                ->where('status', 'running')
                ->orderByDesc('id')
                ->limit(10)
                ->get();

            $cancelledChildIds = [];

            foreach ($tripRows as $tripRow) {
                $stops = $tripRow->stops;
                if (is_string($stops)) {
                    $decoded = json_decode($stops, true);
                    $stops = is_array($decoded) ? $decoded : [];
                }

                if (! is_array($stops)) {
                    continue;
                }

                foreach ($stops as $stop) {
                    if (! is_array($stop)) {
                        continue;
                    }

                    $childId = (int) ($stop['childId'] ?? $stop['child_id'] ?? 0);
                    if ($childId <= 0 || ! in_array($childId, $childIds, true)) {
                        continue;
                    }

                    $skippedReason = strtolower(trim((string) ($stop['skippedReason'] ?? '')));
                    $isCancelled = ($stop['skipped'] ?? false) === true
                        && in_array($skippedReason, ['child_absent', 'pickup_cancelled'], true);

                    if ($isCancelled) {
                        $cancelledChildIds[] = $childId;
                    }
                }
            }

            return array_values(array_unique($cancelledChildIds));
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function mapMobileParentChildResponse(Child $child): array
    {
        try {
            $route = $this->resolveRouteForMobileParentChild($child);
            $routeJson = is_array($route?->route_json ?? null) ? $route->route_json : [];
            $effectiveRouteId = (int) ($route?->id ?? $child->route_id ?? 0);
            $tripActive = $this->resolveMobileParentChildTripActive($effectiveRouteId);
            $pickupPin = $tripActive ? $this->resolveMobileParentChildPickupPin($child) : '';
            $pickupPinActive = $tripActive && trim($pickupPin) !== '';
            $pickupName = (string) ($child->pickup_name ?? '');
            $todayPickupName = (string) ($child->today_pickup_name ?? '');
            $stopName = (string) ($child->stop_name ?? '');
            $pickupLabel = $this->resolveMobileStopPickupLabel($pickupName, false);
            $stopLabel = $this->resolveMobileStopPickupLabel($stopName, true);
            $todayPickupLabel = $this->resolveMobileStopPickupLabel($todayPickupName, false);

            return [
                'id' => (int) $child->id,
                'childName' => (string) ($child->child_name ?? ''),
                'className' => (string) ($child->class ?? ''),
                'class' => (string) ($child->class ?? ''),
                'schoolId' => (int) ($child->school_id ?? 0),
                'schoolName' => (string) ($child->school?->school_name ?? ''),
                'schoolAddress' => $this->firstNonEmptyString(
                    $child->school_address ?? null,
                    $child->school?->address ?? null
                ),
                'pickupName' => $pickupName,
                'pickupLabel' => $pickupLabel,
                'pickup_label' => $pickupLabel,
                'stopName' => $stopName,
                'stopLabel' => $stopLabel,
                'stop_label' => $stopLabel,
                'todayPickupName' => $todayPickupName,
                'today_pickup_name' => $todayPickupName,
                'todayPickupLabel' => $todayPickupLabel,
                'today_pickup_label' => $todayPickupLabel,
                'todayPickupDate' => (string) ($child->today_pickup_date ?? ''),
                'today_pickup_date' => (string) ($child->today_pickup_date ?? ''),
                'secretPin' => $pickupPin,
                'secret_pin' => $pickupPin,
                'pickupPinActive' => $pickupPinActive,
                'pickup_pin_active' => $pickupPinActive,
                'tripActive' => $tripActive,
                'trip_active' => $tripActive,
                'routeId' => $effectiveRouteId,
                'routeName' => (string) ($route?->name ?? ''),
                'route' => $this->mapMobileParentRouteResponse($route, $routeJson),
            ];
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function resolveMobileStopPickupLabel(?string $stopPickupId, bool $preferStopName = false): string
    {
        try {
            $normalizedId = trim((string) $stopPickupId);
            if ($normalizedId === '' || ! ctype_digit($normalizedId) || ! Schema::hasTable('stops_pickup')) {
                return '';
            }

            $stop = StopPickup::query()
                ->where('id', (int) $normalizedId)
                ->where(function ($query) {
                    $query->where('deleted', 0)->orWhereNull('deleted');
                })
                ->first(['pickup_name', 'stop_name']);

            return $preferStopName
                ? $this->firstNonEmptyString($stop?->stop_name ?? null, $stop?->pickup_name ?? null)
                : $this->firstNonEmptyString($stop?->pickup_name ?? null, $stop?->stop_name ?? null);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function buildMobileChildRouteStopOptions(Child $child): array
    {
        try {
            $route = $this->resolveRouteForMobileParentChild($child);
            $effectiveRouteId = (int) ($route?->id ?? $child->route_id ?? 0);
            $items = collect();

            $routeJson = $route?->route_json ?? [];
            if (is_string($routeJson)) {
                $routeJson = json_decode($routeJson, true) ?: [];
            }
            $routeJson = is_array($routeJson) ? $routeJson : [];
            $pickupPoints = collect($routeJson['pickup_points'] ?? [])
                ->filter(fn ($point) => is_array($point))
                ->values();
            $pointLabel = fn (array $point) => $this->firstNonEmptyString(
                $point['name'] ?? null, $point['pickup_name'] ?? null,
                $point['stop_name'] ?? null, $point['address'] ?? null
            );
            $labelKey = static fn ($label) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $label) ?? ''));

            if (Schema::hasTable('stops_pickup') && $effectiveRouteId > 0) {
                $items = StopPickup::query()
                    ->where('route_id', $effectiveRouteId)
                    ->where(function ($query) {
                        $query->where('deleted', 0)->orWhereNull('deleted');
                    })
                    ->orderBy('sequence_order')
                    ->orderBy('id')
                    ->get(['id', 'pickup_name', 'stop_name', 'sequence_order', 'latitude', 'longitude'])
                    ->map(function (StopPickup $stop) use ($pickupPoints, $pointLabel, $labelKey) {
                        // Route JSON is authoritative; legacy rows can contain endpoints or aggregate addresses.
                        $point = $pickupPoints->first(function (array $point) use ($stop, $pointLabel, $labelKey) {
                            $lat = $point['lat'] ?? $point['latitude'] ?? null;
                            $lng = $point['lng'] ?? $point['longitude'] ?? null;
                            $sameLocation = is_numeric($lat) && is_numeric($lng)
                                && is_numeric($stop->latitude) && is_numeric($stop->longitude)
                                && abs((float) $lat - (float) $stop->latitude) < 0.000001
                                && abs((float) $lng - (float) $stop->longitude) < 0.000001;
                            return $sameLocation || ($pointLabel($point) !== ''
                                && $labelKey($stop->pickup_name) === $labelKey($pointLabel($point)));
                        });
                        if (! $point) {
                            return null;
                        }
                        $stop->pickup_name = $pointLabel($point);
                        return $stop;
                    })
                    ->filter()
                    ->values()
                    ->map(function (StopPickup $stop, int $index) {
                        $pickupName = $this->firstNonEmptyString($stop->pickup_name, $stop->stop_name);
                        $stopName = $this->firstNonEmptyString($stop->stop_name, $stop->pickup_name);

                        return [
                            'id' => (int) $stop->id,
                            'sequenceOrder' => (int) ($stop->sequence_order ?? $index + 1),
                            'pickupName' => $pickupName,
                            'stopName' => $stopName,
                            'label' => $pickupName,
                            'latitude' => $stop->latitude,
                            'longitude' => $stop->longitude,
                        ];
                    })
                    ->filter(fn (array $stop) => $stop['pickupName'] !== '' || $stop['stopName'] !== '')
                    ->pipe(fn ($stops) => $this->dedupeMobileRouteStopOptions($stops));
            }

            if ($items->isNotEmpty()) {
                return $items->all();
            }

            $pickupPoints = is_array($routeJson['pickup_points'] ?? null) ? array_values($routeJson['pickup_points']) : [];
            $fallbackDropName = $this->firstNonEmptyString(
                data_get($routeJson, 'end_point.name'),
                data_get($routeJson, 'end_point.stop_name'),
                data_get($routeJson, 'end_point.pickup_name'),
                $child->school?->school_name ?? null,
                $route?->name ?? null
            );

            return collect($pickupPoints)
                ->filter(fn ($point) => is_array($point))
                ->map(function (array $point, int $index) use ($fallbackDropName) {
                    $pickupName = $this->firstNonEmptyString(
                        data_get($point, 'name'),
                        data_get($point, 'pickup_name'),
                        data_get($point, 'stop_name'),
                        data_get($point, 'address')
                    );
                    $stopName = $this->firstNonEmptyString(
                        data_get($point, 'stop_name'),
                        $fallbackDropName,
                        $pickupName
                    );

                    return [
                        'id' => (int) ($point['id'] ?? $index + 1),
                        'sequenceOrder' => (int) ($point['sequence_order'] ?? $point['sequenceOrder'] ?? $index + 1),
                        'pickupName' => $pickupName,
                        'stopName' => $stopName,
                        'label' => $pickupName,
                        'latitude' => data_get($point, 'lat', data_get($point, 'latitude')),
                        'longitude' => data_get($point, 'lng', data_get($point, 'longitude')),
                    ];
                })
                ->filter(fn (array $stop) => $stop['pickupName'] !== '' || $stop['stopName'] !== '')
                ->pipe(fn ($stops) => $this->dedupeMobileRouteStopOptions($stops))
                ->all();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function dedupeMobileRouteStopOptions($items): Collection
    {
        try {
            return collect($items)
                ->groupBy(function (array $stop) {
                    $pickupName = preg_replace(
                        '/[\s,\x{200B}-\x{200D}\x{FEFF}]+/u',
                        ' ',
                        trim((string) ($stop['pickupName'] ?? $stop['pickup_name'] ?? $stop['name'] ?? ''))
                    );
                    return mb_strtolower(trim($pickupName ?? ''));
                })
                ->map(function ($groupedStops) {
                    return collect($groupedStops)
                        ->sortBy([
                            ['sequenceOrder', 'asc'],
                            ['id', 'asc'],
                        ])
                        ->first();
                })
                ->values();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function resolveMobileRouteEndpointLabel($route): string
    {
        try {
            $routeJson = $route?->route_json ?? null;
            if (is_string($routeJson)) {
                $decoded = json_decode($routeJson, true);
                $routeJson = is_array($decoded) ? $decoded : [];
            }

            if (! is_array($routeJson)) {
                $routeJson = [];
            }

            $endPoint = is_array($routeJson['end_point'] ?? null) ? $routeJson['end_point'] : [];

            return $this->firstNonEmptyString(
                data_get($endPoint, 'name'),
                data_get($endPoint, 'stop_name'),
                data_get($endPoint, 'pickup_name'),
                data_get($endPoint, 'address'),
                $route?->name ?? null,
                'School'
            );
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function decodeMobileTripStops($value): array
    {
        try {
            if (is_array($value)) {
                return $value;
            }

            if (! is_string($value) || trim($value) === '') {
                return [];
            }

            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function findMobileTripChildStop(array $stops, int $childId, string $tripType): ?array
    {
        try {
            $preferredType = $tripType === 'afternoon' ? 'dropoff' : 'pickup';

            foreach ($stops as $stop) {
                if (! is_array($stop)) {
                    continue;
                }

                if ((int) ($stop['childId'] ?? $stop['child_id'] ?? 0) === $childId
                    && strtolower((string) ($stop['type'] ?? '')) === $preferredType) {
                    return $stop;
                }
            }

            foreach ($stops as $stop) {
                if (is_array($stop) && (int) ($stop['childId'] ?? $stop['child_id'] ?? 0) === $childId) {
                    return $stop;
                }
            }

            return null;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function getMobileTripVehicleSegments(int $tripId): array
    {
        try {
            if ($tripId <= 0 || ! Schema::hasTable('trip_vehicle_segments')) {
                return [];
            }

            $segments = DB::table('trip_vehicle_segments as segment')
                ->leftJoin('drivers as driver', 'driver.id', '=', 'segment.driver_id')
                ->leftJoin('vehicles as vehicle', 'vehicle.id', '=', 'segment.vehicle_id')
                ->where('segment.trip_id', $tripId)
                ->orderBy('segment.segment_order')
                ->orderBy('segment.id')
                ->get([
                    'segment.id',
                    'segment.segment_order',
                    'segment.vehicle_id',
                    'segment.driver_id',
                    'segment.driver_user_id',
                    'segment.handover_type',
                    'segment.handover_reason',
                    'segment.status',
                    'segment.start_lat',
                    'segment.start_lng',
                    'segment.end_lat',
                    'segment.end_lng',
                    'segment.started_at',
                    'segment.ended_at',
                    'driver.driver_name',
                    'vehicle.vehicle_number',
                ]);

            return $segments->values()->map(function ($segment, int $index) {
                $handoverType = strtolower(trim((string) ($segment->handover_type ?? '')));
                $status = strtolower(trim((string) ($segment->status ?? 'completed')));
                $order = (int) ($segment->segment_order ?? $index + 1);
                $label = ($index === 0 || $handoverType === 'initial')
                    ? 'Original Vehicle'
                    : ($handoverType === 'reassign' ? "Reassigned Vehicle {$order}" : "Replacement Vehicle {$order}");

                $startLat = $segment->start_lat !== null ? (float) $segment->start_lat : null;
                $startLng = $segment->start_lng !== null ? (float) $segment->start_lng : null;
                $endLat = $segment->end_lat !== null ? (float) $segment->end_lat : null;
                $endLng = $segment->end_lng !== null ? (float) $segment->end_lng : null;

                return [
                    'id' => (int) $segment->id,
                    'segmentOrder' => $order,
                    'segmentLabel' => $label,
                    'vehicleId' => $segment->vehicle_id ? (int) $segment->vehicle_id : null,
                    'vehicleNumber' => (string) ($segment->vehicle_number ?? ''),
                    'driverId' => $segment->driver_id ? (int) $segment->driver_id : null,
                    'driverUserId' => (int) ($segment->driver_user_id ?? 0),
                    'driverName' => (string) ($segment->driver_name ?? ''),
                    'handoverType' => $handoverType !== '' ? $handoverType : ($index === 0 ? 'initial' : 'replacement'),
                    'handoverReason' => (string) ($segment->handover_reason ?? ''),
                    'status' => $status,
                    'isCurrent' => in_array($status, ['active', 'assigned', 'arrived', 'paused_emergency'], true),
                    'startedAt' => $this->mobileIsoDate($segment->started_at ?? null),
                    'endedAt' => $this->mobileIsoDate($segment->ended_at ?? null),
                    'startLat' => $startLat,
                    'startLng' => $startLng,
                    'startAddress' => $this->reverseGeocodeMobileCoordinate($startLat, $startLng),
                    'endLat' => $endLat,
                    'endLng' => $endLng,
                    'endAddress' => $this->reverseGeocodeMobileCoordinate($endLat, $endLng),
                ];
            })->all();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function reverseGeocodeMobileCoordinate(?float $latitude, ?float $longitude): string
    {
        try {
            if ($latitude === null || $longitude === null) {
                return '';
            }

            $cacheKey = sprintf('mobile-trip-address:%0.5F:%0.5F', $latitude, $longitude);
            $cachedAddress = Cache::get($cacheKey);
            if (is_string($cachedAddress) && $cachedAddress !== '') {
                return $cachedAddress;
            }

            try {
                $response = Http::acceptJson()
                    ->withHeaders(['User-Agent' => 'SchoolCabService/1.0'])
                    ->timeout(3)
                    ->get('https://nominatim.openstreetmap.org/reverse', [
                        'format' => 'jsonv2',
                        'lat' => $latitude,
                        'lon' => $longitude,
                        'zoom' => 18,
                        'addressdetails' => 1,
                    ]);

                $address = trim((string) data_get($response->json(), 'display_name', ''));
                if ($response->successful() && $address !== '') {
                    Cache::put($cacheKey, $address, now()->addDays(30));
                    return $address;
                }
            } catch (\Throwable $exception) {
                Log::debug('Unable to reverse geocode mobile trip location.', [
                    'exception_class' => $exception::class,
                ]);
            }

            return '';
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function mapMobileTripTimelineStops(array $stops, int $childId, string $tripType): array
    {
        try {
            return collect($stops)
                ->filter(fn ($stop) => is_array($stop))
                ->filter(fn ($stop) => in_array((int) ($stop['childId'] ?? $stop['child_id'] ?? 0), [0, $childId], true))
                ->map(function (array $stop, int $index) use ($childId, $tripType) {
                    $type = strtolower((string) ($stop['type'] ?? 'stop'));
                    $stopChildId = (int) ($stop['childId'] ?? $stop['child_id'] ?? 0);
                    $label = $this->firstNonEmptyString(
                        data_get($stop, 'stopLabel'),
                        data_get($stop, 'pickupName'),
                        data_get($stop, 'stopName'),
                        data_get($stop, 'name'),
                        'Stop '.($index + 1)
                    );

                    return [
                        'label' => $label,
                        'type' => $type,
                        'status' => $this->firstNonEmptyString(data_get($stop, 'status'), 'pending'),
                        'completedAt' => $this->mobileIsoDate(data_get($stop, 'completedAt') ?? data_get($stop, 'completed_at')),
                        'sequenceOrder' => (int) ($stop['sequenceOrder'] ?? $stop['sequence_order'] ?? $index + 1),
                        'childName' => (string) ($stop['name'] ?? ''),
                        'isCurrentChild' => $stopChildId > 0 && $stopChildId === $childId,
                        'role' => $this->resolveMobileTimelineStopRole($type, $tripType, $stopChildId === $childId),
                    ];
                })
                ->sortBy('sequenceOrder')
                ->values()
                ->all();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function resolveMobileTimelineStopRole(string $type, string $tripType, bool $isCurrentChild): string
    {
        try {
            if ($type === 'pickup') {
                return $tripType === 'morning'
                    ? ($isCurrentChild ? 'Child pickup' : 'Pickup')
                    : 'School start';
            }

            if ($type === 'dropoff') {
                return $tripType === 'afternoon'
                    ? ($isCurrentChild ? 'Child drop' : 'Drop')
                    : 'School end';
            }

            return $tripType === 'afternoon' ? 'Route start' : 'Route stop';
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function mobileIsoDate($value): ?string
    {
        try {
            if (! $value) {
                return null;
            }

            try {
                return Carbon::parse($value)->toIso8601String();
            } catch (\Throwable $exception) {
                report($exception);
                return null;
            }
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }


    private function resolveMobileParentChildTripActive(int $routeId): bool
    {
        try {
            if ($routeId <= 0 || ! Schema::hasTable('trips') || ! Schema::hasColumn('trips', 'status')) {
                return false;
            }

            $routeColumn = null;
            if (Schema::hasColumn('trips', 'routeId')) {
                $routeColumn = 'routeId';
            } elseif (Schema::hasColumn('trips', 'route_id')) {
                $routeColumn = 'route_id';
            }

            if (! $routeColumn) {
                return false;
            }

            return DB::table('trips')
                ->where($routeColumn, $routeId)
                ->where('status', 'running')
                ->exists();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function resolveMobileParentChildPickupPin(Child $child): string
    {
        try {
            if (! $this->isMobileParentChildPickupPending($child)) {
                return '';
            }

            if (Schema::hasTable('child_trip_pins')) {
                $activePin = DB::table('child_trip_pins')
                    ->where('child_id', (int) $child->id)
                    ->where(function ($query) {
                        $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
                    })
                    ->orderByDesc('id')
                    ->value('pin');

                if ($activePin !== null && trim((string) $activePin) !== '') {
                    return (string) $activePin;
                }

                $trip = $this->findMobileRunningTripForChildPin($child);
                if ($trip) {
                    $pin = $this->generateMobileChildTripPin();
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
                }
            }

            return '';
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function generateMobileChildTripPin(): string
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
                if (! isset($usedPins[$pin])) {
                    return $pin;
                }
            }

            return str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function findMobileRunningTripForChildPin(Child $child): ?array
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

    private function isMobileParentChildPickupPending(Child $child): bool
    {
        try {
            if (! Schema::hasTable('trips')) {
                return true;
            }

            $rows = DB::table('trips')
                ->where('status', 'running')
                ->orderByDesc('id')
                ->limit(5)
                ->get(['stops']);

            foreach ($rows as $row) {
                $stops = $row->stops;
                if (is_string($stops)) {
                    $decoded = json_decode($stops, true);
                    $stops = is_array($decoded) ? $decoded : [];
                }

                if (! is_array($stops)) {
                    continue;
                }

                $childExistsInTrip = false;

                foreach ($stops as $stop) {
                    if (! is_array($stop)) {
                        continue;
                    }

                    if ((int) ($stop['childId'] ?? 0) !== (int) $child->id) {
                        continue;
                    }

                    $childExistsInTrip = true;
                    $type = strtolower(trim((string) ($stop['type'] ?? '')));
                    $status = strtolower(trim((string) ($stop['status'] ?? '')));
                    $skipped = ($stop['skipped'] ?? false) === true;

                    if ($type === 'pickup' && $status === 'pending' && ! $skipped) {
                        return true;
                    }
                }

                if ($childExistsInTrip) {
                    return false;
                }
            }

            return false;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function resolveRouteForMobileParentChild(Child $child): ?Route
    {
        try {
            $route = $child->relationLoaded('route')
                ? $child->route
                : $child->route()->with(['driver', 'vehicle'])->first();

            if ($route) {
                $route->loadMissing(['driver', 'vehicle']);
                return $route;
            }

            $candidateRouteIds = collect();
            foreach (['pickup_name', 'stop_name'] as $field) {
                $stopPickupId = $child->{$field} ?? null;
                if (! is_numeric($stopPickupId) || (int) $stopPickupId <= 0) {
                    continue;
                }

                $routeId = (int) StopPickup::query()
                    ->where('id', (int) $stopPickupId)
                    ->where(function ($query) {
                        $query->where('deleted', 0)->orWhereNull('deleted');
                    })
                    ->value('route_id');

                if ($routeId > 0) {
                    $candidateRouteIds->push($routeId);
                }
            }

            $candidateRouteIds = $candidateRouteIds
                ->map(fn ($routeId) => (int) $routeId)
                ->filter(fn ($routeId) => $routeId > 0)
                ->unique()
                ->values();

            if ($candidateRouteIds->count() !== 1) {
                return null;
            }

            return Route::query()
                ->with(['driver', 'vehicle'])
                ->where('id', (int) $candidateRouteIds->first())
                ->where(function ($query) {
                    $query->where('deleted', 0)->orWhereNull('deleted');
                })
                ->first();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function mapMobileParentRouteResponse($route, array $routeJson): ?array
    {
        try {
            if (! $route && $routeJson === []) {
                return null;
            }

            $startPoint = is_array($routeJson['start_point'] ?? null) ? $routeJson['start_point'] : null;
            $endPoint = is_array($routeJson['end_point'] ?? null) ? $routeJson['end_point'] : null;
            $pickupPoints = $this->buildMobileRoutePickupPoints($route, $routeJson);
            $stops = $this->dedupeMobileRoutePointList(
                is_array($routeJson['stops'] ?? null) ? array_values($routeJson['stops']) : []
            );
            $geojson = is_array($routeJson['geojson'] ?? null) ? $routeJson['geojson'] : null;

            return [
                'id' => (int) ($route?->id ?? 0),
                'name' => (string) ($route?->name ?? ''),
                'startPoint' => $startPoint,
                'pickupPoints' => $pickupPoints,
                'endPoint' => $endPoint,
                'stops' => $stops,
                'geojson' => $geojson,
                'driverId' => (int) ($route?->driver_id ?? 0),
                'driverName' => (string) ($route?->driver?->driver_name ?? ''),
                'vehicleId' => (int) ($route?->bus_id ?? 0),
                'vehicleNumber' => (string) ($route?->vehicle?->vehicle_number ?? ''),
            ];
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function buildMobileRoutePickupPoints($route, array $routeJson): array
    {
        try {
            $effectiveRouteId = (int) ($route?->id ?? 0);
            $originalPoints = $routeJson['pickup_points'] ?? null;
            if (! is_array($originalPoints) && is_array($routeJson['stops'] ?? null)) {
                $originalPoints = array_values(array_filter($routeJson['stops'], fn ($point) =>
                    is_array($point) && strtolower((string) ($point['type'] ?? '')) === 'pickup'
                ));
            }
            if (is_array($originalPoints)) {
                return $this->dedupeMobileRoutePointList($originalPoints);
            }

            if (Schema::hasTable('stops_pickup') && $effectiveRouteId > 0) {
                $pickupPoints = StopPickup::query()
                    ->where('route_id', $effectiveRouteId)
                    ->where(function ($query) {
                        $query->where('deleted', 0)->orWhereNull('deleted');
                    })
                    ->orderBy('sequence_order')
                    ->orderBy('id')
                    ->get(['id', 'pickup_name', 'stop_name', 'sequence_order', 'latitude', 'longitude'])
                    ->map(function (StopPickup $stop, int $index) {
                        $pickupName = $this->firstNonEmptyString($stop->pickup_name, $stop->stop_name);
                        $stopName = $this->firstNonEmptyString($stop->stop_name, $stop->pickup_name);

                        return [
                            'id' => (int) $stop->id,
                            'name' => $pickupName,
                            'pickupName' => $pickupName,
                            'pickup_name' => $pickupName,
                            'stopName' => $stopName,
                            'stop_name' => $stopName,
                            'label' => $pickupName,
                            'sequenceOrder' => (int) ($stop->sequence_order ?? $index + 1),
                            'sequence_order' => (int) ($stop->sequence_order ?? $index + 1),
                            'lat' => $stop->latitude,
                            'lng' => $stop->longitude,
                            'latitude' => $stop->latitude,
                            'longitude' => $stop->longitude,
                        ];
                    })
                    ->filter(fn (array $stop) => $stop['pickupName'] !== '' || $stop['stopName'] !== '')
                    ->pipe(fn ($stops) => $this->dedupeMobileRouteStopOptions($stops))
                    ->values()
                    ->all();

                if (! empty($pickupPoints)) {
                    return $pickupPoints;
                }
            }

            return $this->dedupeMobileRoutePointList(
                is_array($routeJson['pickup_points'] ?? null) ? array_values($routeJson['pickup_points']) : []
            );
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function dedupeMobileRoutePointList(array $points): array
    {
        try {
            return collect($points)
                ->filter(fn ($point) => is_array($point))
                ->groupBy(function (array $point) {
                    return strtolower(trim((string) (
                        data_get($point, 'name')
                        ?? data_get($point, 'address')
                        ?? data_get($point, 'pickup_name')
                        ?? data_get($point, 'stop_name')
                        ?? ''
                    )));
                })
                ->map(function ($groupedPoints) {
                    return collect($groupedPoints)
                        ->sortBy(function ($point) {
                            return (int) (data_get($point, 'sequence') ?? data_get($point, 'sequence_order') ?? data_get($point, 'sequenceOrder') ?? 0);
                        })
                        ->first();
                })
                ->values()
                ->all();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function resolveManagedEmergencyContactsForUser(User $user): array
    {
        try {
            $parent = $this->resolveMobileParentProfile((int) $user->id, (string) $user->email);
            $children = $parent?->relationLoaded('children')
                ? $parent->children
                : ($parent?->children()->with(['school', 'route.driver'])->get() ?? collect());

            if ($children instanceof Collection && method_exists($children, 'loadMissing')) {
                $children = $children->loadMissing(['school', 'route.driver']);
            }

            $primaryChild = collect($children)->first(function ($child) {
                return (int) ($child->school_id ?? 0) > 0 || (int) ($child->route_id ?? 0) > 0;
            }) ?: collect($children)->first();

            $legacy = null;
            if (
                Schema::hasTable('emergency_contacts') &&
                Schema::hasColumn('emergency_contacts', 'user_id') &&
                Schema::hasColumn('emergency_contacts', 'school_contact') &&
                Schema::hasColumn('emergency_contacts', 'transport_contact')
            ) {
                $legacy = DB::table('emergency_contacts')
                    ->select([
                        'school_contact as schoolContact',
                        'transport_contact as transportContact',
                        DB::raw(Schema::hasColumn('emergency_contacts', 'notes') ? 'notes' : 'NULL as notes'),
                    ])
                    ->where('user_id', (int) $user->id)
                    ->first();
            }

            $schoolPhone = trim((string) ($primaryChild?->school?->phone ?? ''));
            $transportPhone = trim((string) ($primaryChild?->route?->driver?->emergency_phone ?? $primaryChild?->route?->driver?->driver_phone ?? ''));

            return [
                'schoolContact' => $this->firstNonEmptyString(
                    $schoolPhone,
                    $legacy->schoolContact ?? null,
                    $transportPhone
                ),
                'transportContact' => $this->firstNonEmptyString(
                    $transportPhone,
                    $legacy->transportContact ?? null,
                    $schoolPhone
                ),
                'notes' => $this->firstNonEmptyString(
                    $legacy->notes ?? null,
                    'Emergency contacts are managed by your school or admin team.'
                ),
                'schoolName' => $this->firstNonEmptyString(
                    $primaryChild?->school?->school_name ?? null
                ),
                'transportName' => $this->firstNonEmptyString(
                    $primaryChild?->route?->driver?->driver_name ?? null,
                    'Transport Coordinator'
                ),
                'childName' => $this->firstNonEmptyString(
                    $primaryChild?->child_name ?? null,
                    $primaryChild?->name ?? null
                ),
                'editable' => false,
                'managedBy' => 'school_admin',
                'source' => ($schoolPhone !== '' || $transportPhone !== '')
                    ? 'shared_school_records'
                    : 'legacy_mobile_contacts',
            ];
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function storeMobileParentProfileImage(Request $request, int $userId, string $imagePayload, ?string $fileNameHint = null): string
    {
        try {
            $payload = trim($imagePayload);
            if ($payload === '') {
                return '';
            }

            if (! preg_match('/^data:(image\/[a-zA-Z0-9.+-]+);base64,(.+)$/', $payload, $matches)) {
                throw new \InvalidArgumentException('Invalid image payload');
            }

            $mimeType = strtolower((string) ($matches[1] ?? ''));
            $base64Data = (string) ($matches[2] ?? '');
            $extension = match ($mimeType) {
                'image/jpeg', 'image/jpg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
                default => throw new \InvalidArgumentException('Unsupported image type'),
            };

            $safeHint = preg_replace('/[^a-zA-Z0-9._-]+/', '_', trim((string) $fileNameHint)) ?: '';
            $safeHint = substr($safeHint, 0, 60);
            $fileName = 'parent_' . $userId . '_' . time() . ($safeHint !== '' ? '_' . $safeHint : '') . '.' . $extension;
            $directory = public_path('uploads/profile_pictures');

            if (! is_dir($directory)) {
                mkdir($directory, 0777, true);
            }

            $decoded = base64_decode($base64Data, true);
            if ($decoded === false) {
                throw new \InvalidArgumentException('Invalid image data');
            }

            $written = file_put_contents($directory . DIRECTORY_SEPARATOR . $fileName, $decoded);
            if ($written === false) {
                throw new \RuntimeException('Unable to store profile image');
            }

            return asset('uploads/profile_pictures/' . $fileName);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function firstNonEmptyString(...$values): string
    {
        try {
            foreach ($values as $value) {
                $normalized = trim((string) $value);
                if ($normalized !== '') {
                    return $normalized;
                }
            }

            return '';
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function mobileAbsoluteUrl(Request $request, ?string $value): string
    {
        try {
            $normalized = trim((string) $value);
            if ($normalized === '') {
                return '';
            }

            if (
                str_starts_with($normalized, 'http://') ||
                str_starts_with($normalized, 'https://') ||
                str_starts_with($normalized, 'data:')
            ) {
                return preg_replace('#/public/storage/#', '/storage/', $normalized) ?: $normalized;
            }

            $normalized = ltrim($normalized, '/');

            if (str_starts_with($normalized, 'public/storage/')) {
                $normalized = substr($normalized, strlen('public/'));
            }

            if (
                str_starts_with($normalized, 'profile_pictures/') ||
                str_starts_with($normalized, 'photos/')
            ) {
                $normalized = 'storage/' . $normalized;
            }

            return asset($normalized);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }
}
