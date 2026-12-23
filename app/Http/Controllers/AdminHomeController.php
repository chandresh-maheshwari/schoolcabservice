<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use App\Models\User;
use App\Models\Role;
use App\Models\Booking;
use App\Models\Child;
use App\Models\Driver;
use App\Models\Emergency;
use App\Models\EmergencyType;
use App\Models\Parents;
use App\Models\Rating;
use App\Models\Route;
use App\Models\School;
use App\Models\StopPickup;
use App\Models\SupportRequest;
use App\Models\LeaveRequest;
use App\Models\Vehicle;
use App\Models\VehicleType;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Hash;
use App\Support\DateFormat;

class AdminHomeController extends Controller
{
    private array $tableColumns = [];

    private function hasColumn(string $table, string $column): bool
    {
        $this->tableColumns[$table] ??= array_flip(Schema::getColumnListing($table));
        return isset($this->tableColumns[$table][$column]);
    }

    private function formatEmergency($incident): array
    {
        $isActive = (int) ($incident->status ?? 0) === 1;
        return [
            'id' => (int) $incident->id,
            'type' => (string) ($incident->emergency_type ?? '-'),
            'reportedBy' => (string) ($incident->reported_by ?? '-'),
            'driver' => (string) (optional($incident->driver)->driver_name ?? '-'),
            'vehicle' => (string) (optional($incident->vehicle)->vehicle_number ?? '-'),
            'createdAt' => DateFormat::formatDate($incident->created_at),
            'isActive' => $isActive,
            'statusLabel' => $isActive ? 'Open' : 'Resolved / Closed',
        ];
    }

    private function sortDashboardItemsByPreference(array $items, $authUser): array
    {
        try {
            $savedOrder = array_values(array_filter((array) ($authUser?->dashboard_card_order ?? []), 'is_string'));
            if ($savedOrder === []) {
                return $items;
            }

            $itemMap = [];
            foreach ($items as $item) {
                if (! isset($item['key']) || ! is_string($item['key'])) {
                    continue;
                }

                $itemMap[$item['key']] = $item;
            }

            $sortedItems = [];
            foreach ($savedOrder as $key) {
                if (isset($itemMap[$key])) {
                    $sortedItems[] = $itemMap[$key];
                    unset($itemMap[$key]);
                }
            }

            foreach ($itemMap as $item) {
                $sortedItems[] = $item;
            }

            return $sortedItems;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function dashboardCards(bool $isAdminUser, $authUser): array
    {
        try {
            $cards = [
                [
                    'key' => 'vehicles',
                    'label' => 'Vehicles',
                    'route' => $isAdminUser ? 'vehicle.index' : 'school.vehicle.index',
                    'icon' => 'fa fa-bus',
                    'bg' => 'bg-primary',
                ],
                [
                    'key' => 'drivers',
                    'label' => 'Drivers',
                    'route' => $isAdminUser ? 'driver.index' : 'school.driver.index',
                    'icon' => 'fa fa-id-card',
                    'bg' => 'bg-success',
                ],
                [
                    'key' => 'routes',
                    'label' => 'Routes',
                    'route' => $isAdminUser ? 'routes.index' : 'school.routes.index',
                    'icon' => 'fa fa-map',
                    'bg' => 'bg-info',
                ],
                [
                    'key' => 'stop_pickups',
                    'label' => 'Stop / Pickup',
                    'route' => $isAdminUser ? 'stopPickup.index' : 'school.stopPickup.index',
                    'icon' => 'fa fa-map-marker',
                    'bg' => 'bg-danger',
                ],
                [
                    'key' => 'emergencies',
                    'label' => 'Emergencies',
                    'route' => $isAdminUser ? 'emergency.index' : 'school.emergency.index',
                    'icon' => 'fa fa-exclamation-triangle',
                    'bg' => 'bg-dark',
                ],
                [
                    'key' => 'ratings',
                    'label' => 'Feedback / Ratings',
                    'route' => $isAdminUser ? 'rating.index' : 'school.rating.index',
                    'icon' => 'fa fa-star',
                    'bg' => 'bg-secondary',
                ],
                [
                    'key' => 'support_requests',
                    'label' => 'Support Requests',
                    'route' => $isAdminUser ? 'supportRequests.index' : 'school.supportRequests.index',
                    'icon' => 'fa fa-life-ring',
                    'bg' => 'bg-warning',
                ],
                [
                    'key' => 'leave_requests',
                    'label' => 'Leave Requests',
                    'route' => $isAdminUser ? 'leaveRequests.index' : 'school.leaveRequests.index',
                    'icon' => 'fa fa-calendar-times-o',
                    'bg' => 'bg-info',
                ],
                [
                    'key' => 'parents',
                    'label' => 'Parents',
                    'route' => $isAdminUser ? 'parent.index' : 'school.parent.index',
                    'icon' => 'fa fa-home',
                    'bg' => 'bg-primary',
                ],
                [
                    'key' => 'children',
                    'label' => 'Children',
                    'route' => $isAdminUser ? 'child.index' : 'school.child.index',
                    'icon' => 'fa fa-child',
                    'bg' => 'bg-success',
                ],
            ];

            array_unshift($cards, [
                'key' => 'schools',
                'label' => 'Schools',
                'route' => $isAdminUser ? 'school.index' : 'school.school.index',
                'icon' => 'fa fa-university',
                'bg' => 'bg-primary',
            ], [
                'key' => 'emergency_types',
                'label' => 'Emergency Types',
                'route' => $isAdminUser ? 'emergencyType.index' : 'school.emergencyType.index',
                'icon' => 'fa fa-exclamation',
                'bg' => 'bg-dark',
            ], [
                'key' => 'vehicle_types',
                'label' => 'Vehicle Types',
                'route' => $isAdminUser ? 'vehicleType.index' : 'school.vehicleType.index',
                'icon' => 'fa fa-car',
                'bg' => 'bg-info',
            ]);

            $cards = array_values(array_filter($cards, function ($card) use ($authUser) {
                if (! $authUser) {
                    return false;
                }

                return $authUser->canShowAdminLink($card['route']);
            }));

            return $this->sortDashboardItemsByPreference($cards, $authUser);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function dashboardWidgets($authUser): array
    {
        try {
            return $this->sortDashboardItemsByPreference([
                ['key' => 'recent_emergencies'],
                ['key' => 'recent_feedback'],
                ['key' => 'recent_support_requests'],
            ], $authUser);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        try {
            $payload = $this->buildDashboardPayload(request());

            return view('admin_layout.admin_home', [
                'stats' => $payload['stats'],
                'school' => $payload['school'],
                'isAdminUser' => $payload['isAdminUser'],
                'cards' => $payload['cards'],
                'recentBookings' => $payload['recentBookings'],
                'bookingSchoolNameMap' => $payload['bookingSchoolNameMap'],
                'bookingRouteNameMap' => $payload['bookingRouteNameMap'],
                'recentEmergencies' => $payload['recentEmergencies'],
                'recentRatings' => $payload['recentRatings'],
                'recentSupportRequests' => $payload['recentSupportRequests'],
                'recentLeaveRequests' => $payload['recentLeaveRequests'],
                'actionStats' => $payload['actionStats'],
                'liveSummaryUrl' => $payload['liveSummaryUrl'],
                'navbarAlertCounts' => $payload['navbarAlertCounts'],
                'initialNavbarSummary' => [
                    'navbarAlertCounts' => $payload['navbarAlertCounts'],
                    'recentEmergencies' => $payload['recentEmergencies']->take(1)
                        ->map(fn ($incident) => $this->formatEmergency($incident))->values(),
                ],
                'documentExpiryAlerts' => $payload['documentExpiryAlerts'],
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function liveSummary(Request $request)
    {
        try {
            $navbarOnly = $request->boolean('navbar');
            $payload = $this->buildDashboardPayload($request, $navbarOnly);
            if ($navbarOnly) {
                return response()->json([
                    'success' => true,
                    'data' => [
                        'navbarAlertCounts' => $payload['navbarAlertCounts'],
                        'recentEmergencies' => $payload['recentEmergencies']->map(fn ($incident) => $this->formatEmergency($incident))->values(),
                    ],
                ]);
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'stats' => $payload['stats'],
                    'actionStats' => $payload['actionStats'],
                    'recentBookings' => $payload['recentBookings']->map(function ($booking) use ($payload) {
                        return [
                            'id' => (int) $booking->id,
                            'school' => $payload['bookingSchoolNameMap'][$booking->school_id] ?? '-',
                            'route' => $payload['bookingRouteNameMap'][$booking->route_id] ?? ($booking->route_id ?? '-'),
                            'payment' => (string) ($booking->payment_status ?? '-'),
                            'createdAt' => DateFormat::formatDate($booking->created_at),
                        ];
                    })->values(),
                    'recentEmergencies' => $payload['recentEmergencies']->map(fn ($incident) => $this->formatEmergency($incident))->values(),
                    'recentRatings' => $payload['recentRatings']->map(function ($rating) {
                        return [
                            'rating' => (int) ($rating->rating ?? 0),
                            'driver' => (string) (optional($rating->driver)->driver_name ?? '-'),
                            'vehicle' => (string) (optional($rating->vehicle)->vehicle_number ?? '-'),
                            'comment' => (string) \Illuminate\Support\Str::limit((string) ($rating->comments ?? '-'), 60),
                            'isNew' => optional($rating->created_at)?->gte(now()->subDays(2)) ?? false,
                        ];
                    })->values(),
                    'recentSupportRequests' => $payload['recentSupportRequests']->map(function ($supportRequest) {
                        $status = strtolower((string) ($supportRequest->status ?? ''));
                        $needsReview = in_array($status, ['open', 'in_progress'], true) && empty($supportRequest->reviewed_at);
                        return [
                            'subject' => (string) \Illuminate\Support\Str::limit((string) ($supportRequest->subject ?? '-'), 40),
                            'category' => (string) ($supportRequest->category ?? '-'),
                            'status' => (string) ($supportRequest->status ?? '-'),
                            'requester' => (string) ($supportRequest->email ?? optional($supportRequest->user)->email ?? '-'),
                            'needsReview' => $needsReview,
                        ];
                    })->values(),
                    'recentLeaveRequests' => $payload['recentLeaveRequests']->map(function ($leaveRequest) {
                        $status = strtolower((string) ($leaveRequest->status ?? ''));
                        $needsReview = $status === 'requested' && empty($leaveRequest->reviewed_at);
                        return [
                            'child' => (string) ($leaveRequest->child_name ?? optional($leaveRequest->child)->child_name ?? '-'),
                            'dates' => DateFormat::formatDate($leaveRequest->from_date)
                                . ' - ' .
                                DateFormat::formatDate($leaveRequest->to_date),
                            'status' => (string) ($leaveRequest->status ?? '-'),
                            'reason' => (string) \Illuminate\Support\Str::limit((string) ($leaveRequest->reason ?? '-'), 70),
                            'requester' => (string) ($leaveRequest->email ?? optional($leaveRequest->user)->email ?? '-'),
                            'needsReview' => $needsReview,
                        ];
                    })->values(),
                    'navbarAlertCounts' => $payload['navbarAlertCounts'],
                ],
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function buildDashboardPayload(Request $request, bool $navbarOnly = false): array
    {
        try {
            $user = Auth::user();
            $userId = $user?->id;
            $isAdminUser = (bool) ($user && $user->isAdmin());

            $school = null;
            $schoolId = null;

            if (! $isAdminUser && $userId) {
                $school = School::query()
                    ->where('user_id', $userId)
                    ->where(function ($q) {
                        $q->where('deleted', 0)->orWhereNull('deleted');
                    })
                    ->first();
                $schoolId = $school?->id;
            }

            $actionStats = [
                'active_emergencies' => (clone $this->scopeEmergencyRecords(
                    Emergency::query(),
                    $isAdminUser,
                    $userId,
                    $schoolId
                ))
                    ->where('status', 1)
                    ->count(),
                'open_support_requests' => (clone $this->scopeSupportRequests(SupportRequest::query(), $isAdminUser, $schoolId))
                    ->whereIn('status', ['open', 'in_progress'])
                    ->count(),
                'pending_leave_requests' => (clone $this->scopeLeaveRequests(LeaveRequest::query(), $isAdminUser, $schoolId))
                    ->where('status', 'requested')
                    ->count(),
            ];
            $navbarAlertCounts = [
                'sos' => $actionStats['active_emergencies'],
                'support' => $actionStats['open_support_requests'],
                'leave' => $actionStats['pending_leave_requests'],
            ];
            $navbarAlertCounts['total'] = array_sum($navbarAlertCounts);

            $recentEmergencies = $this->scopeEmergencyRecords(
                Emergency::query()->with(['driver', 'vehicle']),
                $isAdminUser,
                $userId,
                $schoolId
            )
                ->orderByDesc('created_at')
                ->limit($navbarOnly ? 1 : 5)
                ->get();

            if ($navbarOnly) {
                return compact('navbarAlertCounts', 'recentEmergencies');
            }

            $scopeByUserId = function ($query) use ($isAdminUser, $userId) {
                if ($isAdminUser || ! $userId) {
                    return $query;
                }

                return $query->where('user_id', $userId);
            };

            $scopeByUserOrSchool = function ($query, ?string $schoolColumn = null) use ($isAdminUser, $userId, $schoolId) {
                if ($isAdminUser) {
                    return $query;
                }

                if (! $userId) {
                    return $query->whereRaw('1 = 0');
                }

                if ($schoolColumn && $schoolId) {
                    return $query->where(function ($scopedQuery) use ($userId, $schoolId, $schoolColumn) {
                        $scopedQuery->where('user_id', $userId)
                            ->orWhere($schoolColumn, $schoolId);
                    });
                }

                return $query->where('user_id', $userId);
            };

            $countNotDeleted = function ($query) {
                return $query->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                })->count();
            };

            $schoolScopedChildrenCount = Child::query()
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                })
                ->when($isAdminUser, fn ($q) => $q)
                ->when(! $isAdminUser && $schoolId, fn ($q) => $q->where('school_id', $schoolId))
                ->when(! $isAdminUser && ! $schoolId, fn ($q) => $q->whereRaw('1 = 0'))
                ->count();

            $schoolScopedParentsCount = Parents::query()
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                })
                ->when($isAdminUser, fn ($q) => $q)
                ->when(! $isAdminUser && $schoolId, function ($q) use ($schoolId) {
                    $q->whereExists(function ($childQuery) use ($schoolId) {
                        $childQuery->select(DB::raw(1))
                            ->from('children')
                            ->whereColumn('children.parent_id', 'parents.id')
                            ->where('children.school_id', $schoolId)
                            ->where(function ($deletedQuery) {
                                $deletedQuery->where('children.deleted', 0)->orWhereNull('children.deleted');
                            });
                    });
                })
                ->when(! $isAdminUser && ! $schoolId, fn ($q) => $q->whereRaw('1 = 0'))
                ->count();

            $stats = [
                'schools' => $this->applyActorScope(School::where('deleted', 0), $request)->count(),
                'emergency_types' => $this->applyEmergencyTypeVisibilityScope(
                    EmergencyType::where('deleted', 0),
                    $request
                )->count(),
                'vehicle_types' => $this->applyVehicleTypeVisibilityScope(
                    VehicleType::where('deleted', 0),
                    $request
                )->count(),
                'vehicles' => $countNotDeleted($scopeByUserOrSchool(
                    Vehicle::query(),
                    $this->hasColumn('vehicles', 'school_id') ? 'school_id' : null
                )),
                'drivers' => $countNotDeleted($scopeByUserOrSchool(
                    Driver::query(),
                    $this->hasColumn('drivers', 'school_id') ? 'school_id' : null
                )),
                'routes' => $countNotDeleted($scopeByUserOrSchool(
                    Route::query(),
                    $this->hasColumn('routes', 'school_id') ? 'school_id' : null
                )),
                'bookings' => Booking::query()
                    ->where(function ($q) {
                        $q->where('deleted', 0)->orWhereNull('deleted');
                    })
                    ->when($isAdminUser, fn ($q) => $q)
                    ->when(! $isAdminUser && $schoolId, fn ($q) => $q->where('school_id', $schoolId))
                    ->when(! $isAdminUser && ! $schoolId, fn ($q) => $q->whereRaw('1 = 0'))
                    ->count(),
                'emergencies' => (clone $this->scopeEmergencyRecords(
                    Emergency::query(),
                    $isAdminUser,
                    $userId,
                    $schoolId
                ))->count(),
                'ratings' => (clone $this->scopeRatingRecords(
                    Rating::query(),
                    $isAdminUser,
                    $userId,
                    $schoolId
                ))->count(),
                'support_requests' => $this->scopeSupportRequests(SupportRequest::query(), $isAdminUser, $schoolId)->count(),
                'leave_requests' => $this->scopeLeaveRequests(LeaveRequest::query(), $isAdminUser, $schoolId)->count(),
                'stop_pickups' => $this->scopeStopPickupRecords(
                    StopPickup::where('deleted', 0),
                    $isAdminUser,
                    $userId,
                    $schoolId
                )->get(['id', 'route_id'])
                    // Match the listing: one row per route, or per stop without a route.
                    ->groupBy(function (StopPickup $stopPickup) {
                        return (int) ($stopPickup->route_id ?? 0) > 0
                            ? 'route-' . (int) $stopPickup->route_id
                            : 'stop-' . (int) $stopPickup->id;
                    })->count(),
                'parents' => $schoolScopedParentsCount,
                'children' => $schoolScopedChildrenCount,
            ];

            $recentBookingsQuery = Booking::query()
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                });

            if (! $isAdminUser) {
                if ($schoolId) {
                    $recentBookingsQuery->where('school_id', $schoolId);
                } else {
                    $recentBookingsQuery->whereRaw('1 = 0');
                }
            }

            $recentBookings = $recentBookingsQuery
                ->orderByDesc('created_at')
                ->limit(5)
                ->get();

            $bookingSchoolNameMap = DB::table('schools')
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                })
                ->whereIn('id', $recentBookings->pluck('school_id')->filter()->all())
                ->pluck('school_name', 'id')
                ->toArray();

            $bookingRouteNameMap = DB::table('routes')
                ->whereIn('id', $recentBookings->pluck('route_id')->filter()->all())
                ->pluck('name', 'id')
                ->toArray();

            $recentRatings = $this->scopeRatingRecords(
                Rating::query()->with(['driver', 'vehicle']),
                $isAdminUser,
                $userId,
                $schoolId
            )
                ->orderByDesc('created_at')
                ->limit(5)
                ->get();

            $recentSupportRequests = $this->scopeSupportRequests(
                SupportRequest::query()->with(['user', 'parent.children.school']),
                $isAdminUser,
                $schoolId
            )->latest('id')->limit(5)->get();

            $recentLeaveRequests = $this->scopeLeaveRequests(
                LeaveRequest::query()->with(['user', 'child.parent', 'child.school', 'parent.children.school']),
                $isAdminUser,
                $schoolId
            )->orderByDesc('id')->limit(5)->get();

            $documentExpiryAlerts = $this->dashboardDocumentExpiryAlerts(
                $scopeByUserOrSchool,
                $isAdminUser,
                $schoolSlug = $request->route('schoolSlug')
            );

            $actionStats += [
                'recent_feedback' => (clone $this->scopeRatingRecords(
                    Rating::query(),
                    $isAdminUser,
                    $userId,
                    $schoolId
                ))
                    ->where('created_at', '>=', now()->subDays(7))
                    ->count(),
            ];

            $cards = $this->dashboardCards($isAdminUser, $user);
            $dashboardWidgetOrder = collect($this->dashboardWidgets($user))
                ->pluck('key')
                ->values()
                ->all();
            $liveSummaryUrl = $isAdminUser
                ? route('admin.dashboard.live-summary')
                : route('school.dashboard.live-summary', ['schoolSlug' => $schoolSlug]);

            return compact(
                'stats',
                'school',
                'isAdminUser',
                'cards',
                'recentBookings',
                'bookingSchoolNameMap',
                'bookingRouteNameMap',
                'recentEmergencies',
                'recentRatings',
                'recentSupportRequests',
                'recentLeaveRequests',
                'actionStats',
                'dashboardWidgetOrder',
                'liveSummaryUrl',
                'navbarAlertCounts',
                'documentExpiryAlerts',
            );
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function dashboardDocumentExpiryAlerts(callable $scopeByUserOrSchool, bool $isAdminUser, ?string $schoolSlug): array
    {
        try {
            $today = now()->startOfDay();
            $warningDate = $today->copy()->addDays(30)->toDateString();
            $alerts = [];

            if ($this->hasColumn('drivers', 'license_expiry_date')) {
                $drivers = $scopeByUserOrSchool(
                    Driver::query(),
                    $this->hasColumn('drivers', 'school_id') ? 'school_id' : null
                )
                    ->where(function ($q) {
                        $q->where('deleted', 0)->orWhereNull('deleted');
                    })
                    ->whereNotNull('license_expiry_date')
                    ->whereDate('license_expiry_date', '<=', $warningDate)
                    ->get(['id', 'driver_name', 'license_no', 'license_expiry_date']);

                foreach ($drivers as $driver) {
                    $alerts[] = $this->makeDocumentExpiryAlert(
                        'driver',
                        'Driver',
                        (string) ($driver->driver_name ?: ('Driver #' . $driver->id)),
                        'Licence',
                        (string) ($driver->license_no ?: '-'),
                        $driver->license_expiry_date,
                        $isAdminUser ? 'driver.index' : 'school.driver.index',
                        $isAdminUser ? [] : ['schoolSlug' => $schoolSlug]
                    );
                }
            }

            $vehicleColumns = [
                'id',
                'vehicle_number',
            ];

            if ($this->hasColumn('vehicles', 'rc_number')) {
                $vehicleColumns[] = 'rc_number';
            }
            if ($this->hasColumn('vehicles', 'rc_expiry_date')) {
                $vehicleColumns[] = 'rc_expiry_date';
            }
            if ($this->hasColumn('vehicles', 'insurance_number')) {
                $vehicleColumns[] = 'insurance_number';
            }
            if ($this->hasColumn('vehicles', 'insurance_expiry_date')) {
                $vehicleColumns[] = 'insurance_expiry_date';
            }

            if ($this->hasColumn('vehicles', 'rc_expiry_date') || $this->hasColumn('vehicles', 'insurance_expiry_date')) {
                $vehicles = $scopeByUserOrSchool(
                    Vehicle::query(),
                    $this->hasColumn('vehicles', 'school_id') ? 'school_id' : null
                )
                    ->where(function ($q) {
                        $q->where('deleted', 0)->orWhereNull('deleted');
                    })
                    ->where(function ($q) use ($warningDate) {
                        if ($this->hasColumn('vehicles', 'rc_expiry_date')) {
                            $q->orWhere(function ($dateQuery) use ($warningDate) {
                                $dateQuery->whereNotNull('rc_expiry_date')
                                    ->whereDate('rc_expiry_date', '<=', $warningDate);
                            });
                        }

                        if ($this->hasColumn('vehicles', 'insurance_expiry_date')) {
                            $q->orWhere(function ($dateQuery) use ($warningDate) {
                                $dateQuery->whereNotNull('insurance_expiry_date')
                                    ->whereDate('insurance_expiry_date', '<=', $warningDate);
                            });
                        }
                    })
                    ->get(array_values(array_unique($vehicleColumns)));

                foreach ($vehicles as $vehicle) {
                    $vehicleName = (string) ($vehicle->vehicle_number ?: ('Vehicle #' . $vehicle->id));
                    $routeName = $isAdminUser ? 'vehicle.index' : 'school.vehicle.index';
                    $routeParams = $isAdminUser ? [] : ['schoolSlug' => $schoolSlug];

                    if ($this->hasColumn('vehicles', 'rc_expiry_date') && $vehicle->rc_expiry_date) {
                        $alerts[] = $this->makeDocumentExpiryAlert(
                            'vehicle',
                            'Vehicle',
                            $vehicleName,
                            'RC Book',
                            (string) ($vehicle->rc_number ?: '-'),
                            $vehicle->rc_expiry_date,
                            $routeName,
                            $routeParams
                        );
                    }

                    if ($this->hasColumn('vehicles', 'insurance_expiry_date') && $vehicle->insurance_expiry_date) {
                        $alerts[] = $this->makeDocumentExpiryAlert(
                            'vehicle',
                            'Vehicle',
                            $vehicleName,
                            'Insurance',
                            (string) ($vehicle->insurance_number ?: '-'),
                            $vehicle->insurance_expiry_date,
                            $routeName,
                            $routeParams
                        );
                    }
                }
            }

            return collect($alerts)
                ->filter()
                ->sortBy([
                    ['sort_status', 'asc'],
                    ['expiry_sort', 'asc'],
                    ['entity_name', 'asc'],
                ])
                ->take(20)
                ->values()
                ->all();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function makeDocumentExpiryAlert(
        string $entityType,
        string $entityLabel,
        string $entityName,
        string $documentName,
        string $documentNumber,
        $expiryDate,
        string $routeName,
        array $routeParams = []
    ): ?array {
        try {
            if (! $expiryDate) {
                return null;
            }

            try {
                $expiry = \Illuminate\Support\Carbon::parse($expiryDate)->startOfDay();
            } catch (\Throwable $exception) {
                report($exception);
                return null;
            }

            $today = now()->startOfDay();
            if ($expiry->gt($today->copy()->addDays(30))) {
                return null;
            }

            $days = $today->diffInDays($expiry, false);
            $isExpired = $days < 0;

            return [
                'entity_type' => $entityType,
                'entity_label' => $entityLabel,
                'entity_name' => $entityName,
                'document_name' => $documentName,
                'document_number' => $documentNumber,
                'expiry_date' => DateFormat::formatDate($expiry),
                'expiry_sort' => $expiry->format('Y-m-d'),
                'days' => $days,
                'status' => $isExpired ? 'expired' : 'expiring',
                'sort_status' => $isExpired ? 0 : 1,
                'message' => $isExpired
                    ? "{$entityLabel} {$entityName} {$documentName} expired " . abs($days) . ' day' . (abs($days) === 1 ? '' : 's') . ' ago.'
                    : "{$entityLabel} {$entityName} {$documentName} will expire in {$days} day" . ($days === 1 ? '' : 's') . '.',
                'route_name' => $routeName,
                'route_params' => $routeParams,
            ];
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function scopeEmergencyRecords($query, bool $isAdminUser, ?int $userId, ?int $schoolId = null)
    {
        try {
            $query->where(function ($q) {
                $q->where('deleted', 0)->orWhereNull('deleted');
            });

            if (! $isAdminUser && $userId) {
                $query->where(function ($visibilityQuery) use ($userId, $schoolId) {
                    $visibilityQuery->where('user_id', $userId);

                    if ($schoolId && $this->hasColumn('drivers', 'school_id')) {
                        $visibilityQuery->orWhereExists(function ($driverQuery) use ($schoolId) {
                            $driverQuery->select(DB::raw(1))
                                ->from('drivers')
                                ->whereColumn('drivers.id', 'emergency_incidents.driver_id')
                                ->where('drivers.school_id', $schoolId)
                                ->where(function ($deletedQuery) {
                                    $deletedQuery->where('drivers.deleted', 0)->orWhereNull('drivers.deleted');
                                });
                        });
                    }

                    if ($schoolId && $this->hasColumn('vehicles', 'school_id')) {
                        $visibilityQuery->orWhereExists(function ($vehicleQuery) use ($schoolId) {
                            $vehicleQuery->select(DB::raw(1))
                                ->from('vehicles')
                                ->whereColumn('vehicles.id', 'emergency_incidents.vehicle_id')
                                ->where('vehicles.school_id', $schoolId)
                                ->where(function ($deletedQuery) {
                                    $deletedQuery->where('vehicles.deleted', 0)->orWhereNull('vehicles.deleted');
                                });
                        });
                    }
                });
            } elseif (! $isAdminUser) {
                $query->whereRaw('1 = 0');
            }

            return $query;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function scopeRatingRecords($query, bool $isAdminUser, ?int $userId, ?int $schoolId = null)
    {
        try {
            $query->where(function ($q) {
                $q->where('deleted', 0)->orWhereNull('deleted');
            });

            if (! $isAdminUser && $userId) {
                $query->where(function ($visibilityQuery) use ($userId, $schoolId) {
                    $visibilityQuery->where('user_id', $userId);

                    if ($schoolId && $this->hasColumn('drivers', 'school_id')) {
                        $visibilityQuery->orWhereExists(function ($driverQuery) use ($schoolId) {
                            $driverQuery->select(DB::raw(1))
                                ->from('drivers')
                                ->whereColumn('drivers.id', 'ratings.driver_id')
                                ->where('drivers.school_id', $schoolId)
                                ->where(function ($deletedQuery) {
                                    $deletedQuery->where('drivers.deleted', 0)->orWhereNull('drivers.deleted');
                                });
                        });
                    }

                    if ($schoolId && $this->hasColumn('vehicles', 'school_id')) {
                        $visibilityQuery->orWhereExists(function ($vehicleQuery) use ($schoolId) {
                            $vehicleQuery->select(DB::raw(1))
                                ->from('vehicles')
                                ->whereColumn('vehicles.id', 'ratings.vehicle_id')
                                ->where('vehicles.school_id', $schoolId)
                                ->where(function ($deletedQuery) {
                                    $deletedQuery->where('vehicles.deleted', 0)->orWhereNull('vehicles.deleted');
                                });
                        });
                    }
                });
            } elseif (! $isAdminUser) {
                $query->whereRaw('1 = 0');
            }

            return $query;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function scopeSupportRequests($query, bool $isAdminUser, ?int $schoolId)
    {
        try {
            if ($isAdminUser || ! $schoolId) {
                return $query;
            }

            $supportRequestsHasParentId = $this->hasColumn('support_requests', 'parent_id');
            $parentsHasUserId = $this->hasColumn('parents', 'user_id');

            return $query->whereExists(function ($parentQuery) use ($schoolId, $supportRequestsHasParentId, $parentsHasUserId) {
                $parentQuery->select(DB::raw(1))
                    ->from('parents as p')
                    ->join('children as c', 'c.parent_id', '=', 'p.id')
                    ->where(function ($visibilityQuery) use ($supportRequestsHasParentId, $parentsHasUserId) {
                        if ($supportRequestsHasParentId) {
                            $visibilityQuery->whereColumn('p.id', 'support_requests.parent_id')
                                ->orWhereColumn('p.login_user_id', 'support_requests.user_id');
                        } else {
                            $visibilityQuery->whereColumn('p.login_user_id', 'support_requests.user_id');
                        }

                        if ($parentsHasUserId) {
                            $visibilityQuery->orWhereColumn('p.user_id', 'support_requests.user_id');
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

    private function scopeLeaveRequests($query, bool $isAdminUser, ?int $schoolId)
    {
        try {
            if ($isAdminUser || ! $schoolId) {
                return $query;
            }

            $leaveRequestsHasParentId = $this->hasColumn('leave_requests', 'parent_id');

            return $query->where(function ($leaveQuery) use ($schoolId, $leaveRequestsHasParentId) {
                $leaveQuery->whereHas('child', function ($childQuery) use ($schoolId) {
                    $childQuery->where('school_id', $schoolId);
                });

                if ($leaveRequestsHasParentId) {
                    $leaveQuery->orWhereHas('parent.children', function ($childQuery) use ($schoolId) {
                        $childQuery->where('school_id', $schoolId)
                            ->where(function ($deletedQuery) {
                                $deletedQuery->where('deleted', 0)->orWhereNull('deleted');
                            });
                    });
                }
            });
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function scopeStopPickupRecords($query, bool $isAdminUser, ?int $userId, ?int $schoolId)
    {
        try {
            if ($isAdminUser) {
                return $query;
            }

            if (! $userId) {
                return $query->whereRaw('1 = 0');
            }

            return $query->where(function ($stopPickupQuery) use ($userId, $schoolId) {
                $stopPickupQuery->where('user_id', $userId);

                if ($schoolId && $this->hasColumn('stops_pickup', 'school_id')) {
                    $stopPickupQuery->orWhere('school_id', $schoolId);
                }

                $stopPickupQuery->orWhereExists(function ($routeQuery) use ($userId, $schoolId) {
                    $routeQuery->select(DB::raw(1))
                        ->from('routes')
                        ->whereColumn('routes.id', 'stops_pickup.route_id')
                        ->where(function ($visibleRouteQuery) use ($userId, $schoolId) {
                            $visibleRouteQuery->where('routes.user_id', $userId);

                            if ($schoolId && $this->hasColumn('routes', 'school_id')) {
                                $visibleRouteQuery->orWhere('routes.school_id', $schoolId);
                            }
                        })
                        ->where(function ($deletedQuery) {
                            $deletedQuery->where('routes.deleted', 0)->orWhereNull('routes.deleted');
                        });
                });
            });
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        try {
            //
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        try {
            //
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        try {
            //
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($schoolSlugOrId, $id = null)
    {
        try {
            $id = $this->normalizeRouteId($schoolSlugOrId, $id);
            abort_if($this->isSchoolActor() && (int) $id !== $this->resolveActorUserId(), 403);
            $user = User::findOrFail($id);
            $roles = Role::query()->notDeleted()->get();
            return view('admin_profile.edit', compact('user', 'roles'));
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $schoolSlugOrId, $id = null)
    {
        try {
            $id = $this->normalizeRouteId($schoolSlugOrId, $id);
            abort_if($this->isSchoolActor($request) && (int) $id !== $this->resolveActorUserId($request), 403);
            $user = User::findOrFail($id);

            $validator = \Validator::make($request->all(), [
                'password' => 'nullable|string|min:8',
                'photo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            if ($request->filled('password')) {
                $user->password = Hash::make($request->password);
            }

            if ($request->hasFile('photo')) {
                $photoPath = $this->storeLoginUserPhotoFromUpload($request->file('photo'), (int) $user->id);
                if (! $photoPath) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Failed to save the profile photo. Please try again.',
                    ], 422);
                }

                $user->photo = $photoPath;
            }

            $user->save();

            return response()->json(['success' => true, 'message' => 'User updated Successfully.']);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        try {
            //
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Display the user profile page.
     *
     * @return \Illuminate\Http\Response
     */
    public function profile(Request $request, ?string $schoolSlug = null)
    {
        try {
            return view('admin_profile.index');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Update the user's profile photo.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function updatePhoto(Request $request, $id)
    {
        try {
            $user = User::findOrFail($id);

            $validator = \Validator::make($request->all(), [
                'photo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048'
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            try {
                if ($request->hasFile('photo')) {
                    $photoPath = $this->storeLoginUserPhotoFromUpload($request->file('photo'), (int) $user->id);
                    if (! $photoPath) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Failed to save the profile photo. Please try again.',
                        ], 422);
                    }

                    $user->photo = $photoPath;
                    $user->save();

                    return response()->json([
                        'success' => true,
                        'message' => 'Profile photo updated Successfully.'
                    ]);
                }

                // If no new photo is uploaded, return success with existing photo
                return response()->json([
                    'success' => true,
                    'message' => 'Profile photo remains unchanged.'
                ]);
            } catch (\Exception $e) {
                report($e);
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to update profile photo. Please try again.'
                ], 500);
            }
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function updateDashboardCardOrder(Request $request)
    {
        try {
            $user = Auth::user();
            abort_if(! $user, 401);

            $section = (string) $request->input('section', 'cards');
            $allowedKeys = match ($section) {
                'widgets' => collect($this->dashboardWidgets($user))->pluck('key')->values()->all(),
                default => collect($this->dashboardCards($user->isAdmin(), $user))->pluck('key')->values()->all(),
            };

            $validated = $request->validate([
                'order' => ['required', 'array', 'min:1'],
                'order.*' => ['required', 'string', 'distinct'],
            ]);

            $requestedOrder = array_values(array_filter(
                $validated['order'],
                fn ($key) => in_array($key, $allowedKeys, true)
            ));

            if ($requestedOrder === []) {
                return response()->json([
                    'success' => false,
                    'message' => 'No valid dashboard cards were provided.',
                ], 422);
            }

            $existingOrder = array_values(array_filter((array) ($user->dashboard_card_order ?? []), 'is_string'));
            $preservedKeys = array_values(array_filter(
                $existingOrder,
                fn ($key) => ! in_array($key, $allowedKeys, true)
            ));
            $remainingKeys = array_values(array_diff($allowedKeys, $requestedOrder));
            $user->dashboard_card_order = array_values(array_merge($preservedKeys, $requestedOrder, $remainingKeys));
            $user->save();

            return response()->json([
                'success' => true,
                'message' => 'Dashboard order updated successfully.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }
}
