<?php

namespace App\Http\Controllers;

use App\Helpers\ImageHelper;
use App\Models\Booking;
use App\Models\Child;
use App\Models\ChildSubscription;
use App\Models\Driver;
use App\Models\Role;
use App\Models\Route;
use App\Models\School;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Hash;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Validation\ValidationException;
use Tymon\JWTAuth\Facades\JWTAuth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Controller extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    /** Shared by web and API actions. Preserve any enclosing transaction. */
    public function callAction($method, $parameters)
    {
        try {
            $connection = DB::connection();
            $level = $connection->transactionLevel();

            try {
                return parent::callAction($method, $parameters);
            } catch (\Throwable $error) {
                // Keep Laravel's validation, authentication and HTTP exception responses.
                report($error);
                throw $error;
            } finally {
                // Also clean up on an early return inside a manual transaction.
                if ($connection->transactionLevel() > $level) {
                    $connection->rollBack($level);
                }
            }
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Many routes are defined under a `{schoolSlug}` prefix group and then a resource id,
     * e.g. `/{schoolSlug}/child/{child}/edit`. In those cases Laravel will pass the slug
     * as the first argument and the numeric id as the second.
     *
     * Admin/API routes often only pass the numeric id. This helper normalizes both forms.
     */
    protected function normalizeRouteId($maybeIdOrSlug, $maybeId = null): int
    {
        try {
            $id = $maybeId ?? $maybeIdOrSlug;
            if (is_numeric($id) && (int) $id > 0) {
                return (int) $id;
            }

            abort(404);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function resolveActorUserId(?Request $request = null): ?int
    {
        try {
            $request = $request ?: request();

            $currentUserId = Auth::id();

            if (! $currentUserId) {
                $sessionUserId = Session::get('userid');
                if (is_numeric($sessionUserId) && (int) $sessionUserId > 0) {
                    $currentUserId = (int) $sessionUserId;
                }
            }

            if (! $currentUserId) {
                $headerUserId = $request->header('X-Auth-User-Id');
                if (is_numeric($headerUserId) && (int) $headerUserId > 0) {
                    $currentUserId = (int) $headerUserId;
                }
            }

            if (! $currentUserId) {
                $inputUserId = $request->input('user_id');
                if (is_numeric($inputUserId) && (int) $inputUserId > 0) {
                    $currentUserId = (int) $inputUserId;
                }
            }

            if (! $currentUserId) {
                try {
                    if ($request->bearerToken()) {
                        $jwtUser = JWTAuth::parseToken()->authenticate();
                        if ($jwtUser) {
                            Auth::setUser($jwtUser);
                            $currentUserId = (int) $jwtUser->id;
                        }
                    }
                } catch (\Throwable $e) {
                    report($e);
                    $currentUserId = null;
                }
            }

            return $currentUserId ?: null;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function resolveActor(?Request $request = null): ?User
    {
        try {
            $request = $request ?: request();

            $authUser = Auth::user();
            if ($authUser instanceof User) {
                return $authUser;
            }

            $actorUserId = $this->resolveActorUserId($request);
            if (! $actorUserId) {
                return null;
            }

            return User::find($actorUserId);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function isPrivilegedActor(?Request $request = null): bool
    {
        try {
            $actor = $this->resolveActor($request);
            return $actor ? $actor->isAdmin() : false;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function isSchoolActor(?Request $request = null): bool
    {
        try {
            $actor = $this->resolveActor($request);
            return $actor ? $actor->isSchool() : false;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function shouldRestrictToActorData(?Request $request = null): bool
    {
        try {
            return ! $this->isPrivilegedActor($request);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function applyListingOrder($query, Request $request, array $columns, array $related = [])
    {
        try {
            $index = (int) $request->input('iSortCol_0', 0);
            $key = trim((string) $request->input('mDataProp_'.$index, 'id'));
            $direction = strtolower((string) $request->input('sSortDir_0', 'desc'));
            $direction = in_array($direction, ['asc', 'desc'], true) ? $direction : 'desc';
            $table = $query->getModel()->getTable();
            $expression = $related[$key] ?? (in_array($key, $columns, true) ? $table.'.'.$key : $table.'.id');
            $query->orderBy($expression, $direction);
            if ($expression !== $table.'.id') $query->orderBy($table.'.id', 'desc');
            return $query;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function listingRelatedValue(string $table, string $value, string $reference)
    {
        try {
            $query = DB::table($table)->select($value)->whereColumn($table.'.id', $reference);
            if ($table === 'schools') $query->where('schools.deleted', 0);
            return $query->limit(1);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function listingGroupedValue($query, string $column, string $orderColumn)
    {
        try {
            $aggregate = DB::connection()->getDriverName() === 'sqlite'
                ? "GROUP_CONCAT(DISTINCT {$column})"
                : "GROUP_CONCAT(DISTINCT {$column} ORDER BY {$orderColumn} SEPARATOR ', ')";
            return $query->selectRaw($aggregate);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function applyActorScope($query, ?Request $request = null, string $userColumn = 'user_id')
    {
        try {
            if (! $this->shouldRestrictToActorData($request)) {
                return $query;
            }

            $actorUserId = $this->resolveActorUserId($request ?: request());
            if (! $actorUserId) {
                return $query->whereRaw('1 = 0');
            }

            return $query->where($userColumn, $actorUserId);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function applySchoolAwareScope($query, ?Request $request = null, string $userColumn = 'user_id', ?string $schoolColumn = null)
    {
        try {
            $request = $request ?: request();

            if (! $this->shouldRestrictToActorData($request)) {
                return $query;
            }

            $actorUserId = $this->resolveActorUserId($request);
            if (! $actorUserId) {
                return $query->whereRaw('1 = 0');
            }

            $schoolId = $this->resolveSchoolIdFromContext($request);
            if ($schoolId && $schoolColumn) {
                return $query->where(function ($scopeQuery) use ($schoolColumn, $schoolId, $userColumn, $actorUserId) {
                    $scopeQuery->where($schoolColumn, $schoolId)
                        ->orWhere($userColumn, $actorUserId);
                });
            }

            return $query->where($userColumn, $actorUserId);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Vehicle types created by an admin without a school assignment are global
     * master data. School users may read/select them alongside their own types.
     */
    protected function applyVehicleTypeVisibilityScope($query, ?Request $request = null)
    {
        try {
            $request = $request ?: request();

            if (! $this->shouldRestrictToActorData($request)) {
                return $query;
            }

            $actorUserId = $this->resolveActorUserId($request);
            if (! $actorUserId) {
                return $query->whereRaw('1 = 0');
            }

            $schoolId = $this->resolveSchoolIdFromContext($request);

            return $query->where(function ($scopeQuery) use ($actorUserId, $schoolId) {
                $scopeQuery->whereNull('school_id')
                    ->orWhere('user_id', $actorUserId);

                if ($schoolId) {
                    $scopeQuery->orWhere('school_id', $schoolId);
                }
            });
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function applyEmergencyTypeVisibilityScope($query, ?Request $request = null)
    {
        try {
            $request = $request ?: request();

            if (! $this->shouldRestrictToActorData($request)) {
                return $query;
            }

            $actorUserId = $this->resolveActorUserId($request);
            if (! $actorUserId) {
                return $query->whereRaw('1 = 0');
            }

            $schoolId = $this->resolveSchoolIdFromContext($request);

            return $query->where(function ($scopeQuery) use ($actorUserId, $schoolId) {
                $scopeQuery->whereNull('school_id')
                    ->orWhere('user_id', $actorUserId);

                if ($schoolId) {
                    $scopeQuery->orWhere('school_id', $schoolId);
                }
            });
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Aadhaar numbers identify people globally, regardless of which module
     * owns the document. Each entry may ignore only its own persisted field.
     */
    protected function validateGlobalAadhaarUniqueness(array $entries): void
    {
        try {
            $locations = [
                ['table' => 'drivers', 'column' => 'adher_no', 'owner' => 'driver'],
                ['table' => 'children', 'column' => 'child_aadhaar_number', 'owner' => 'child'],
                ['table' => 'parents', 'column' => 'father_aadhaar_number', 'owner' => 'parent'],
                ['table' => 'parents', 'column' => 'mother_aadhaar_number', 'owner' => 'parent'],
            ];
            $seen = [];
            $errors = [];

            foreach ($entries as $entry) {
                $field = (string) ($entry['field'] ?? 'aadhaar_number');
                $number = preg_replace('/\D+/', '', (string) ($entry['number'] ?? ''));
                if (strlen($number) !== 12) continue;
                $label = match ($field) {
                    'father_aadhaar_number' => 'Father Aadhaar number',
                    'mother_aadhaar_number' => 'Mother Aadhaar number',
                    'child_aadhaar_number' => 'Child Aadhaar number',
                    'adher_no' => 'Driver Aadhaar number',
                    default => 'Aadhaar number',
                };

                if (isset($seen[$number]) && $seen[$number] !== $field) {
                    $errors[$field][] = "{$label} {$number} is already used for another person.";
                    continue;
                }
                $seen[$number] = $field;

                foreach ($locations as $location) {
                    if (! Schema::hasTable($location['table']) || ! Schema::hasColumn($location['table'], $location['column'])) {
                        continue;
                    }

                    $query = DB::table($location['table'])
                        ->whereRaw("REPLACE(REPLACE(REPLACE({$location['column']}, ' ', ''), '-', ''), '.', '') = ?", [$number]);
                    if (Schema::hasColumn($location['table'], 'deleted')) {
                        $query->where(function ($activeQuery) {
                            $activeQuery->where('deleted', 0)
                                ->orWhereNull('deleted');
                        });
                    }
                    $ignore = $entry['ignore'] ?? [];
                    if (($ignore['table'] ?? null) === $location['table']
                        && ($ignore['column'] ?? null) === $location['column']
                        && is_numeric($ignore['id'] ?? null)) {
                        $query->where('id', '!=', (int) $ignore['id']);
                    }

                    if ($query->exists()) {
                        $errors[$field][] = "{$label} {$number} is already used in another module.";
                        break;
                    }
                }
            }

            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function resolvePersistedUserId(Request $request): ?int
    {
        try {
            $actorUserId = $this->resolveActorUserId($request);
            if (! $actorUserId) {
                return null;
            }

            if ($this->isPrivilegedActor($request)) {
                $inputUserId = $request->input('user_id');
                if (is_numeric($inputUserId) && (int) $inputUserId > 0) {
                    return (int) $inputUserId;
                }
            }

            return (int) $actorUserId;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function resolveSchoolOwnerUserId(?Request $request = null): ?int
    {
        try {
            $request = $request ?: request();
            $currentSchool = $request->attributes->get('current_school');

            if (is_object($currentSchool) && isset($currentSchool->user_id) && is_numeric($currentSchool->user_id)) {
                return (int) $currentSchool->user_id;
            }

            if (is_array($currentSchool) && is_numeric($currentSchool['user_id'] ?? null)) {
                return (int) $currentSchool['user_id'];
            }

            $impersonatedSchoolId = Session::get('impersonated_school_id');
            if (is_numeric($impersonatedSchoolId) && (int) $impersonatedSchoolId > 0) {
                $schoolUserId = School::query()
                    ->where('deleted', 0)
                    ->where('id', (int) $impersonatedSchoolId)
                    ->value('user_id');

                if (is_numeric($schoolUserId) && (int) $schoolUserId > 0) {
                    return (int) $schoolUserId;
                }
            }

            $schoolSlug = trim((string) $request->route('schoolSlug'));
            if ($schoolSlug !== '') {
                $schoolUserId = School::query()
                    ->where('deleted', 0)
                    ->whereRaw('LOWER(slug) = ?', [strtolower($schoolSlug)])
                    ->value('user_id');

                if (is_numeric($schoolUserId) && (int) $schoolUserId > 0) {
                    return (int) $schoolUserId;
                }
            }

            $requestedSchoolSlug = trim((string) $request->input('school_slug'));
            if ($requestedSchoolSlug !== '') {
                $schoolUserId = School::query()
                    ->where('deleted', 0)
                    ->whereRaw('LOWER(slug) = ?', [strtolower($requestedSchoolSlug)])
                    ->value('user_id');

                if (is_numeric($schoolUserId) && (int) $schoolUserId > 0) {
                    return (int) $schoolUserId;
                }
            }

            return null;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function resolveSchoolIdFromContext(?Request $request = null, ?int $ownerUserId = null): ?int
    {
        try {
            $request = $request ?: request();
            $currentSchool = $request->attributes->get('current_school');

            if (is_object($currentSchool) && isset($currentSchool->id) && is_numeric($currentSchool->id)) {
                return (int) $currentSchool->id;
            }

            if (is_array($currentSchool) && is_numeric($currentSchool['id'] ?? null)) {
                return (int) $currentSchool['id'];
            }

            $impersonatedSchoolId = Session::get('impersonated_school_id');
            if (is_numeric($impersonatedSchoolId) && (int) $impersonatedSchoolId > 0) {
                return (int) $impersonatedSchoolId;
            }

            $schoolSlug = trim((string) $request->route('schoolSlug'));
            if ($schoolSlug !== '') {
                $schoolId = School::query()
                    ->where('deleted', 0)
                    ->whereRaw('LOWER(slug) = ?', [strtolower($schoolSlug)])
                    ->value('id');

                if (is_numeric($schoolId) && (int) $schoolId > 0) {
                    return (int) $schoolId;
                }
            }

            $requestedSchoolSlug = trim((string) $request->input('school_slug'));
            if ($requestedSchoolSlug !== '') {
                $schoolId = School::query()
                    ->where('deleted', 0)
                    ->whereRaw('LOWER(slug) = ?', [strtolower($requestedSchoolSlug)])
                    ->value('id');

                if (is_numeric($schoolId) && (int) $schoolId > 0) {
                    return (int) $schoolId;
                }
            }

            if ($this->isPrivilegedActor($request)) {
                $requestedSchoolId = $request->input('school_id');
                if (is_numeric($requestedSchoolId) && (int) $requestedSchoolId > 0) {
                    return (int) $requestedSchoolId;
                }
            }

            $ownerUserId = $ownerUserId ?: $this->resolveActorUserId($request);
            if ($ownerUserId) {
                $schoolId = School::query()
                    ->where('deleted', 0)
                    ->where('user_id', (int) $ownerUserId)
                    ->value('id');

                if (is_numeric($schoolId) && (int) $schoolId > 0) {
                    return (int) $schoolId;
                }
            }

            return null;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function resolveModuleSchoolId(?Request $request = null, ?int $fallbackSchoolId = null, array $candidateSchoolIds = [], ?int $ownerUserId = null): ?int
    {
        try {
            $request = $request ?: request();

            // Admin assignment must come from the submitted school, never the creator account.
            if ($this->isPrivilegedActor($request)) {
                if ($request->exists('school_id')) {
                    $schoolId = $request->input('school_id');
                    return is_numeric($schoolId) && (int) $schoolId > 0 ? (int) $schoolId : null;
                }

                return $fallbackSchoolId && $fallbackSchoolId > 0 ? $fallbackSchoolId : null;
            }

            // A school-role submission is explicitly scoped to its authenticated school.
            return $this->resolveSchoolIdFromContext($request);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function resolveModuleOwnerUserId(?Request $request = null, ?int $fallbackUserId = null, array $candidateUserIds = []): ?int
    {
        try {
            $request = $request ?: request();

            $schoolOwnerUserId = $this->resolveSchoolOwnerUserId($request);
            if ($schoolOwnerUserId) {
                return $schoolOwnerUserId;
            }

            if ($this->isPrivilegedActor($request)) {
                $requestedUserId = $request->input('user_id');
                if (is_numeric($requestedUserId) && (int) $requestedUserId > 0) {
                    return (int) $requestedUserId;
                }
            }

            foreach ($candidateUserIds as $candidateUserId) {
                if (is_numeric($candidateUserId) && (int) $candidateUserId > 0) {
                    return (int) $candidateUserId;
                }
            }

            if (is_numeric($fallbackUserId) && (int) $fallbackUserId > 0) {
                return (int) $fallbackUserId;
            }

            return $this->resolvePersistedUserId($request);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function resolveSchoolSearchIds(string $searchValue): array
    {
        try {
            $searchValue = trim($searchValue);
            if ($searchValue === '') {
                return [
                    'school_ids' => [],
                    'user_ids' => [],
                ];
            }

            $matchingSchools = School::query()
                ->where('deleted', 0)
                ->where('school_name', 'like', '%' . $searchValue . '%')
                ->get(['id', 'user_id']);

            return [
                'school_ids' => $matchingSchools->pluck('id')
                    ->filter(fn ($id) => is_numeric($id) && (int) $id > 0)
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all(),
                'user_ids' => $matchingSchools->pluck('user_id')
                    ->filter(fn ($id) => is_numeric($id) && (int) $id > 0)
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all(),
            ];
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function getSchoolNameMapForSchoolIds(array $schoolIds): array
    {
        try {
            $schoolIds = array_values(array_unique(array_filter(array_map(function ($value) {
                return is_numeric($value) ? (int) $value : null;
            }, $schoolIds), fn ($value) => $value && $value > 0)));

            if (empty($schoolIds)) {
                return [];
            }

            return DB::table('schools')
                ->where('deleted', 0)
                ->whereIn('id', $schoolIds)
                ->pluck('school_name', 'id')
                ->toArray();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function getAssignedSchoolNameMap(string $table, array $ids): array
    {
        try {
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($id) => $id > 0)));
            if ($ids === [] || ! Schema::hasColumn($table, 'school_id')) {
                return [];
            }

            return DB::table($table)
                ->join('schools', $table . '.school_id', '=', 'schools.id')
                ->where('schools.deleted', 0)
                ->whereIn($table . '.id', $ids)
                ->pluck('schools.school_name', $table . '.id')
                ->all();
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function getSchoolNameMapForRouteIds(array $routeIds): array
    {
        try {
            return $this->getAssignedSchoolNameMap('routes', $routeIds);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function getSchoolNameMapForVehicleIds(array $vehicleIds): array
    {
        try {
            return $this->getAssignedSchoolNameMap('vehicles', $vehicleIds);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function getSchoolNameMapForDriverIds(array $driverIds): array
    {
        try {
            return $this->getAssignedSchoolNameMap('drivers', $driverIds);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function getSchoolNameMapForVehicleTypeIds(array $vehicleTypeIds): array
    {
        try {
            return $this->getAssignedSchoolNameMap('vehicle_types', $vehicleTypeIds);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function resolveChildModuleEntityIds(?int $childId, ?Request $request = null): array
    {
        try {
            $request = $request ?: request();
            $normalizedChildId = is_numeric($childId) && (int) $childId > 0 ? (int) $childId : null;

            $entityIds = [
                'child' => $normalizedChildId,
                'parent' => null,
                'booking' => null,
                'subscription' => null,
            ];

            if (! $normalizedChildId) {
                return $entityIds;
            }

            $requestedBookingId = $request->query('booking_id');
            if (is_numeric($requestedBookingId) && (int) $requestedBookingId > 0) {
                $entityIds['booking'] = (int) $requestedBookingId;
            }

            $requestedSubscriptionId = $request->query('subscription_id');
            if (is_numeric($requestedSubscriptionId) && (int) $requestedSubscriptionId > 0) {
                $entityIds['subscription'] = (int) $requestedSubscriptionId;
            }

            $childQuery = Child::query()
                ->with('parent')
                ->where('id', $normalizedChildId)
                ->where(function ($q) {
                    $q->where('deleted', 0)->orWhereNull('deleted');
                });

            $currentSchool = $request->attributes->get('current_school');
            if (is_object($currentSchool) && isset($currentSchool->id) && is_numeric($currentSchool->id)) {
                $childQuery->where('school_id', (int) $currentSchool->id);
            } else {
                $this->applyActorScope($childQuery, $request);
            }

            $child = $childQuery->first();
            if (! $child) {
                return $entityIds;
            }

            $entityIds['child'] = (int) $child->id;
            $entityIds['parent'] = $child->parent_id ? (int) $child->parent_id : null;

            if (! $entityIds['booking'] && Schema::hasColumn('bookings', 'child_id')) {
                $directBookingQuery = Booking::query()
                    ->where(function ($q) {
                        $q->where('deleted', 0)->orWhereNull('deleted');
                    })
                    ->where('child_id', (int) $child->id);

                $this->applyActorScope($directBookingQuery, $request);

                $directBookingId = $directBookingQuery->orderByDesc('id')->value('id');
                $entityIds['booking'] = $directBookingId ? (int) $directBookingId : null;
            }

            $contactNumbers = array_values(array_unique(array_filter([
                trim((string) optional($child->parent)->contact_number),
                trim((string) optional($child->parent)->alternative_contact_number),
            ])));

            if (! $entityIds['booking'] && $child->school_id && $child->route_id && ! empty($contactNumbers)) {
                $bookingQuery = Booking::query()
                    ->where(function ($q) {
                        $q->where('deleted', 0)->orWhereNull('deleted');
                    })
                    ->where('school_id', (int) $child->school_id)
                    ->where('route_id', (int) $child->route_id)
                    ->whereIn('contact_number', $contactNumbers);

                $this->applyActorScope($bookingQuery, $request);

                $bookingId = $bookingQuery->orderByDesc('id')->value('id');
                $entityIds['booking'] = $bookingId ? (int) $bookingId : null;
            }

            if (! $entityIds['subscription']) {
                $subscriptionQuery = ChildSubscription::query()
                    ->where('child_id', (int) $child->id)
                    ->orderByDesc('is_current')
                    ->orderByDesc('id');

                $subscriptionId = $subscriptionQuery->value('id');
                $entityIds['subscription'] = $subscriptionId ? (int) $subscriptionId : null;
            }

            return $entityIds;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function defaultUserPhotoPath(): string
    {
        try {
            return 'profile_pictures/default-user.svg';
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function routeVehicleReplacementsTableExists(): bool
    {
        try {
            return Schema::hasTable('route_vehicle_replacements');
        } catch (\Throwable $e) {
            report($e);
            return false;
        }
    }

    protected function seedRouteVehicleReplacementHistory(int $routeId, ?int $vehicleId): void
    {
        try {
            $routeId = (int) $routeId;
            $vehicleId = (int) ($vehicleId ?? 0);

            if ($routeId <= 0 || $vehicleId <= 0 || ! $this->routeVehicleReplacementsTableExists()) {
                return;
            }

            $exists = DB::table('route_vehicle_replacements')
                ->where('route_id', $routeId)
                ->exists();

            if ($exists) {
                return;
            }

            $now = now();
            DB::table('route_vehicle_replacements')->insert([
                'route_id' => $routeId,
                'vehicle_id' => $vehicleId,
                'replacement_vehicle_id' => null,
                'is_suspended' => 0,
                'replaced_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function syncRouteVehicleReplacementHistory(int $routeId, ?int $fromVehicleId, ?int $toVehicleId): void
    {
        try {
            $routeId = (int) $routeId;
            $fromVehicleId = (int) ($fromVehicleId ?? 0);
            $toVehicleId = (int) ($toVehicleId ?? 0);

            if ($routeId <= 0 || ! $this->routeVehicleReplacementsTableExists()) {
                return;
            }

            if ($fromVehicleId > 0) {
                $this->seedRouteVehicleReplacementHistory($routeId, $fromVehicleId);
            }

            if ($toVehicleId <= 0 || $toVehicleId === $fromVehicleId) {
                return;
            }

            $activeRow = DB::table('route_vehicle_replacements')
                ->where('route_id', $routeId)
                ->where('is_suspended', 0)
                ->orderByDesc('id')
                ->first();

            if ($activeRow && (int) ($activeRow->vehicle_id ?? 0) === $toVehicleId) {
                return;
            }

            $sourceRow = $activeRow;
            if (! $sourceRow && $fromVehicleId > 0) {
                $sourceRow = DB::table('route_vehicle_replacements')
                    ->where('route_id', $routeId)
                    ->where('vehicle_id', $fromVehicleId)
                    ->orderByDesc('id')
                    ->first();
            }

            $now = now();

            if ($sourceRow) {
                DB::table('route_vehicle_replacements')
                    ->where('id', (int) $sourceRow->id)
                    ->update([
                        'replacement_vehicle_id' => $toVehicleId,
                        'is_suspended' => 1,
                        'replaced_at' => $now,
                        'updated_at' => $now,
                    ]);
            }

            DB::table('route_vehicle_replacements')->insert([
                'route_id' => $routeId,
                'vehicle_id' => $toVehicleId,
                'replacement_vehicle_id' => null,
                'is_suspended' => 0,
                'replaced_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function getRouteVehicleHistoryItems(int $routeId, ?int $fallbackVehicleId = null): array
    {
        try {
            $routeId = (int) $routeId;
            $fallbackVehicleId = (int) ($fallbackVehicleId ?? 0);

            if ($routeId <= 0) {
                return [];
            }

            $rows = collect();
            if ($this->routeVehicleReplacementsTableExists()) {
                $rows = DB::table('route_vehicle_replacements as rvr')
                    ->leftJoin('vehicles as v', 'v.id', '=', 'rvr.vehicle_id')
                    ->where('rvr.route_id', $routeId)
                    ->orderBy('rvr.created_at')
                    ->orderBy('rvr.id')
                    ->get([
                        'rvr.id',
                        'rvr.vehicle_id',
                        'rvr.replacement_vehicle_id',
                        'rvr.is_suspended',
                        'rvr.replaced_at',
                        'v.vehicle_number',
                    ]);
            }

            $history = [];
            $seenVehicleIds = [];

            foreach ($rows as $row) {
                $vehicleId = (int) ($row->vehicle_id ?? 0);
                if ($vehicleId <= 0) {
                    continue;
                }

                $history[] = [
                    'vehicle_id' => $vehicleId,
                    'vehicle_number' => trim((string) ($row->vehicle_number ?? '')) ?: ('Vehicle #' . $vehicleId),
                ];
            }

            if ($fallbackVehicleId > 0 && empty($history)) {
                $vehicleNumber = DB::table('vehicles')->where('id', $fallbackVehicleId)->value('vehicle_number');
                $history[] = [
                    'vehicle_id' => $fallbackVehicleId,
                    'vehicle_number' => trim((string) $vehicleNumber) ?: ('Vehicle #' . $fallbackVehicleId),
                ];
            } elseif ($fallbackVehicleId > 0 && ! empty($history)) {
                $lastVehicleId = (int) ($history[count($history) - 1]['vehicle_id'] ?? 0);
                if ($lastVehicleId !== $fallbackVehicleId) {
                    $vehicleNumber = DB::table('vehicles')->where('id', $fallbackVehicleId)->value('vehicle_number');
                    $history[] = [
                        'vehicle_id' => $fallbackVehicleId,
                        'vehicle_number' => trim((string) $vehicleNumber) ?: ('Vehicle #' . $fallbackVehicleId),
                    ];
                }
            }

            $total = count($history);
            foreach ($history as $index => $item) {
                $vehicleId = (int) $item['vehicle_id'];
                $isSeenBefore = in_array($vehicleId, $seenVehicleIds, true);
                $label = 'Replacement';
                $class = 'warning';

                if ($index === 0) {
                    $label = 'Original';
                    $class = 'original';
                } elseif ($index === $total - 1) {
                    $label = 'Current';
                    $class = 'current';
                } elseif ($isSeenBefore) {
                    $label = 'Reassign';
                    $class = 'reassign';
                }

                $history[$index]['label'] = $label;
                $history[$index]['class'] = $class;
                $seenVehicleIds[] = $vehicleId;
            }

            return $history;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function renderRouteVehicleHistoryHtml(int $routeId, ?int $fallbackVehicleId = null): string
    {
        try {
            $items = $this->getRouteVehicleHistoryItems($routeId, $fallbackVehicleId);
            if (empty($items)) {
                return '';
            }

            $badgeStyles = [
                'original' => 'background:#ffe4e6;color:#dc2626;border:1px solid #fbcfe8;',
                'warning' => 'background:#fef3c7;color:#d97706;border:1px solid #fcd34d;',
                'reassign' => 'background:#dbeafe;color:#2563eb;border:1px solid #bfdbfe;',
                'current' => 'background:#dcfce7;color:#15803d;border:1px solid #bbf7d0;',
            ];

            $chunks = [];
            foreach ($items as $index => $item) {
                $style = $badgeStyles[$item['class']] ?? $badgeStyles['warning'];
                $chunks[] = '<span style="display:inline-block;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;line-height:1.2;' . $style . '">' .
                    e($item['label'] . ' ' . $item['vehicle_number']) .
                    '</span>';

                if ($index < count($items) - 1) {
                    $chunks[] = '<span style="display:inline-block;margin:0 6px;color:#64748b;font-weight:700;">&rarr;</span>';
                }
            }

            return implode('', $chunks);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function getLatestRouteHistoryHtmlByVehicleIds(array $vehicleIds): array
    {
        try {
            $vehicleIds = array_values(array_unique(array_filter(array_map(function ($value) {
                return is_numeric($value) ? (int) $value : null;
            }, $vehicleIds), fn ($value) => $value && $value > 0)));

            if (empty($vehicleIds)) {
                return [];
            }

            $routeIdByVehicleId = [];

            if ($this->routeVehicleReplacementsTableExists()) {
                $historyRows = DB::table('route_vehicle_replacements')
                    ->where(function ($query) use ($vehicleIds) {
                        $query->whereIn('vehicle_id', $vehicleIds)
                            ->orWhereIn('replacement_vehicle_id', $vehicleIds);
                    })
                    ->orderByDesc('id')
                    ->get(['route_id', 'vehicle_id', 'replacement_vehicle_id']);

                foreach ($historyRows as $row) {
                    foreach ([(int) ($row->vehicle_id ?? 0), (int) ($row->replacement_vehicle_id ?? 0)] as $vehicleId) {
                        if ($vehicleId > 0 && in_array($vehicleId, $vehicleIds, true) && ! isset($routeIdByVehicleId[$vehicleId])) {
                            $routeIdByVehicleId[$vehicleId] = (int) ($row->route_id ?? 0);
                        }
                    }
                }
            }

            $activeRoutes = DB::table('routes')
                ->whereIn('bus_id', $vehicleIds)
                ->where(function ($query) {
                    $query->where('deleted', 0)->orWhereNull('deleted');
                })
                ->orderByDesc('id')
                ->get(['id', 'bus_id']);

            foreach ($activeRoutes as $route) {
                $vehicleId = (int) ($route->bus_id ?? 0);
                if ($vehicleId > 0 && ! isset($routeIdByVehicleId[$vehicleId])) {
                    $routeIdByVehicleId[$vehicleId] = (int) $route->id;
                }
            }

            $htmlByVehicleId = [];
            foreach ($routeIdByVehicleId as $vehicleId => $routeId) {
                if ($routeId <= 0) {
                    continue;
                }

                $htmlByVehicleId[$vehicleId] = $this->renderRouteVehicleHistoryHtml($routeId, $vehicleId);
            }

            return $htmlByVehicleId;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function refreshVehicleAssignmentFlag(?int $vehicleId): void
    {
        try {
            if (! $vehicleId) {
                return;
            }

            $isAssigned = Route::query()
                ->where(function ($query) {
                    $query->where('deleted', 0)->orWhereNull('deleted');
                })
                ->where('bus_id', (int) $vehicleId)
                ->exists();

            Vehicle::where('id', (int) $vehicleId)->update([
                'is_assigned' => $isAssigned ? 1 : 0,
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function refreshDriverAssignmentFlag(?int $driverId): void
    {
        try {
            if (! $driverId) {
                return;
            }

            $isAssigned = Route::query()
                ->where(function ($query) {
                    $query->where('deleted', 0)->orWhereNull('deleted');
                })
                ->where('driver_id', (int) $driverId)
                ->exists();

            Driver::where('id', (int) $driverId)->update([
                'is_assigned' => $isAssigned ? 1 : 0,
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function storeLoginUserPhotoFromUpload($image, int $userId): ?string
    {
        try {
            if (! $image || $userId <= 0) {
                return null;
            }

            $extension = strtolower((string) $image->getClientOriginalExtension());
            if ($extension === '') {
                $extension = 'jpg';
            }

            $imageName = 'user_' . $userId . '_' . date('YmdHis') . '_' . substr(md5(uniqid((string) $userId, true)), 0, 8) . '.' . $extension;
            $tmpPath = $image->getRealPath();
            $publicDestinationDirectory = public_path('storage/profile_pictures');
            $publicDestinationPath = $publicDestinationDirectory . DIRECTORY_SEPARATOR . $imageName;
            $storageMirrorDirectory = storage_path('app/public/profile_pictures');
            $storageMirrorPath = $storageMirrorDirectory . DIRECTORY_SEPARATOR . $imageName;

            if (! is_dir($publicDestinationDirectory) && ! @mkdir($publicDestinationDirectory, 0777, true) && ! is_dir($publicDestinationDirectory)) {
                return null;
            }

            // Preserve the uploaded photo better for mobile profile avatars.
            // If resizing fails (small image, unsupported GD codec, etc.), keep
            // the original upload instead of failing the entire profile update.
            $stored = ImageHelper::cropAndResize($tmpPath, $publicDestinationPath, 320, 320, false);
            if (! $stored && ! @copy($tmpPath, $publicDestinationPath)) {
                return null;
            }

            // Best-effort mirror for environments that still read from the
            // framework storage path directly. The public copy is the one the app
            // serves, so a mirror failure should not break profile saving.
            if (
                $storageMirrorDirectory !== $publicDestinationDirectory &&
                (
                    (is_dir($storageMirrorDirectory) || @mkdir($storageMirrorDirectory, 0777, true) || is_dir($storageMirrorDirectory))
                    && ! @copy($publicDestinationPath, $storageMirrorPath)
                )
            ) {
                // Ignore storage mirror failures. The public file already exists.
            }

            foreach ([$publicDestinationDirectory, $storageMirrorDirectory] as $cleanupDirectory) {
                if (! is_dir($cleanupDirectory)) {
                    continue;
                }

                $existingFiles = glob($cleanupDirectory . DIRECTORY_SEPARATOR . 'user_' . $userId . '_*.*') ?: [];
                foreach ($existingFiles as $existingFile) {
                    if ($existingFile === ($cleanupDirectory === $publicDestinationDirectory ? $publicDestinationPath : $storageMirrorPath)) {
                        continue;
                    }

                    if (is_file($existingFile)) {
                        @unlink($existingFile);
                    }
                }
            }

            return 'profile_pictures/' . $imageName;
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    protected function createOrRestoreLoginUser(array $payload): User
    {
        try {
            $email = trim((string) ($payload['email'] ?? ''));
            $username = trim((string) ($payload['username'] ?? ''));
            $plainPassword = (string) ($payload['password'] ?? '');
            $roleName = trim((string) ($payload['role_name'] ?? ''));
            $existingUserId = is_numeric($payload['existing_user_id'] ?? null)
                ? (int) $payload['existing_user_id']
                : null;

            if ($email === '' || $username === '' || $roleName === '') {
                throw ValidationException::withMessages([
                    'credentials' => ['Login email, username, and role are required.'],
                ]);
            }

            $currentUser = $existingUserId ? User::find($existingUserId) : null;
            if (! $currentUser && $existingUserId) {
                $currentUser = User::where('id', $existingUserId)->orderBy('id')->first();
            }

            if (! $currentUser && $plainPassword === '') {
                throw ValidationException::withMessages([
                    'password' => ['Password is required for a new login user.'],
                ]);
            }

            $existingByEmailQuery = User::where('email', $email)->orderBy('id');
            $existingByUsernameQuery = User::where('username', $username)->orderBy('id');

            if ($currentUser) {
                $existingByEmailQuery->where('id', '!=', $currentUser->id);
                $existingByUsernameQuery->where('id', '!=', $currentUser->id);
            }

            $existingByEmail = $existingByEmailQuery->first();
            $existingByUsername = $existingByUsernameQuery->first();

            if (
                $existingByEmail
                && $existingByUsername
                && (int) $existingByEmail->id !== (int) $existingByUsername->id
            ) {
                throw ValidationException::withMessages([
                    'login_email' => ['Email is already linked to another account.'],
                    'login_username' => ['Username is already linked to another account.'],
                ]);
            }

            $existingUser = $currentUser ?: $existingByEmail ?: $existingByUsername;
            $actor = Auth::user();
            if ($existingUser && $actor && !$actor->isAdmin()) {
                $profiles = $roleName === 'Parent' ? $actor->accessibleParents() : $actor->accessibleDrivers();
                if (!$existingUser->hasRole($roleName)
                    || !$profiles->where('login_user_id', $existingUser->id)->exists()) {
                    throw ValidationException::withMessages([
                        'login_email' => ['This login cannot be linked to this record.'],
                    ]);
                }
            }

            if ($existingUser && (int) ($existingUser->deleted ?? 0) === 0) {
                if (! $currentUser || (int) $existingUser->id !== (int) $currentUser->id) {
                    throw ValidationException::withMessages([
                        'login_email' => ['An active user already exists with this email or username.'],
                    ]);
                }
            }

            $role = Role::firstOrCreate(['name' => $roleName]);

            $userPayload = [
                'first_name' => (string) ($payload['first_name'] ?? ''),
                'last_name' => (string) ($payload['last_name'] ?? ''),
                'mobile' => $payload['mobile'] ?? null,
                'email' => $email,
                'username' => $username,
                'status' => 1,
                'deleted' => 0,
                'photo' => ! empty($payload['photo'])
                    ? ltrim((string) $payload['photo'], '/')
                    : ltrim((string) ($existingUser->photo ?? $this->defaultUserPhotoPath()), '/'),
                'role_id' => $role->id,
            ];

            if ($plainPassword !== '') {
                $userPayload['password'] = Hash::make($plainPassword);
            }

            if ($existingUser) {
                $existingUser->update($userPayload);
                DB::table('users')
                    ->where('id', $existingUser->id)
                    ->update([
                        'status' => 1,
                        'deleted' => 0,
                        'remember_token' => null,
                        'updated_at' => now(),
                    ]);

                return $existingUser->fresh();
            }

            return User::create($userPayload);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }
}
