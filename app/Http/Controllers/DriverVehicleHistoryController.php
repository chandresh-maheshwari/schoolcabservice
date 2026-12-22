<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\DriverVehicleHistory;
use Illuminate\Support\Facades\Schema;

class DriverVehicleHistoryController extends Controller
{
    public function index()
    {
        try {
            return view('driver_history.index');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Fetch driver vehicle history list for DataTable.
     * created by ns
     */
    public function driverHistoryList(Request $request)
    {
        try {
            $draw        = intval($request->input('sEcho'));
            $row         = intval($request->input('iDisplayStart'));
            $rowperpage  = intval($request->input('iDisplayLength'));
            $indexColumn = (int) $request->input('iSortCol_0', 0);
            $columnKey   = $request->input('mDataProp_' . $indexColumn, 'id');

            $sortableKeys = [
                'id',
                'school_name',
                'driver_name',
                'vehicle_number',
                'is_assigned',
            ];

            $columnKey = in_array($columnKey, $sortableKeys, true) ? $columnKey : 'id';

            $columnSortOrder = $request->input('sSortDir_0', 'desc');
            $searchValue     = $request->input('sSearch');

            $query = DriverVehicleHistory::query()
                ->with(['driver', 'vehicle'])
                ->where(function ($q) {
                    $q->where('driver_vehicle_histories.deleted', 0)
                        ->orWhereNull('driver_vehicle_histories.deleted');
                });

            $this->applyDriverHistoryOwnershipScope($query, $request);
            // Collapse legacy duplicates before counts, search and pagination.
            $visibleHistoryIds = (clone $query)
                ->selectRaw('COALESCE(MAX(CASE WHEN driver_vehicle_histories.is_assigned = 1 THEN driver_vehicle_histories.id END), MAX(driver_vehicle_histories.id))')
                ->groupBy('driver_vehicle_histories.school_id', 'driver_vehicle_histories.driver_id', 'driver_vehicle_histories.vehicle_id');
            $query->whereIn('driver_vehicle_histories.id', $visibleHistoryIds);

            if ($columnKey === 'driver_name') {
                $query->leftJoin('drivers', 'driver_vehicle_histories.driver_id', '=', 'drivers.id');
            } elseif ($columnKey === 'vehicle_number') {
                $query->leftJoin('vehicles', 'driver_vehicle_histories.vehicle_id', '=', 'vehicles.id');
            } elseif ($columnKey === 'school_name') {
                $query->leftJoin('schools', function ($join) {
                    $join->on('driver_vehicle_histories.school_id', '=', 'schools.id')
                        ->where('schools.deleted', 0);
                });
            }

            $query->select('driver_vehicle_histories.*');
            $this->applyDriverHistoryOwnershipScope($query, $request);
            $totalRecords = (clone $query)->count();

            if (! empty($searchValue)) {
                $matchingSchoolReferences = $this->resolveSchoolSearchIds($searchValue);

                $query->where(function ($q) use ($searchValue, $matchingSchoolReferences) {
                    $q->where('is_assigned', 'like', "%$searchValue%");

                    // Keep relation-search grouped to avoid bypassing actor scope via top-level ORs.
                    $q->orWhereHas('driver', function ($driverQuery) use ($searchValue) {
                        $driverQuery->where('driver_name', 'like', "%$searchValue%");
                    })->orWhereHas('vehicle', function ($vehicleQuery) use ($searchValue) {
                        $vehicleQuery->where('vehicle_number', 'like', "%$searchValue%");
                    });

                    if (! empty($matchingSchoolReferences['school_ids']) && Schema::hasColumn('driver_vehicle_histories', 'school_id')) {
                        $q->orWhereIn('driver_vehicle_histories.school_id', $matchingSchoolReferences['school_ids']);
                    }


                });
            }

            $totalRecordwithFilter = (clone $query)->count();

            $sortColumnMap = [
                'id' => 'driver_vehicle_histories.id',
                'is_assigned' => 'driver_vehicle_histories.is_assigned',
                'driver_name' => 'drivers.driver_name',
                'vehicle_number' => 'vehicles.vehicle_number',
                'school_name' => 'schools.school_name',
            ];

            $sortColumn = $sortColumnMap[$columnKey] ?? 'driver_vehicle_histories.id';

            $driverHistoryDetails = $query
                ->orderBy($sortColumn, in_array($columnSortOrder, ['asc', 'desc']) ? $columnSortOrder : 'desc')
                ->skip($row)
                ->take($rowperpage)
                ->get();

            $data = [];
            $schoolNamesBySchoolId = $this->getSchoolNameMapForSchoolIds($driverHistoryDetails->pluck('school_id')->all());

            foreach ($driverHistoryDetails as $driverHistory) {
                $resolvedSchoolId = (int) ($driverHistory->school_id ?? 0);

                $data[] = [
                    'id'           => $driverHistory->id,
                    'school_name'  => $schoolNamesBySchoolId[$resolvedSchoolId]
                        ?? '-',
                    'driver_name'    => optional($driverHistory->driver)->driver_name,
                   'vehicle_number' => optional($driverHistory->vehicle)->vehicle_number,
                    'is_assigned' => $driverHistory->is_assigned,
                ];
            }

            return response()->json([
                "draw"            => $draw,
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
     * Delete driver vehicle history record.
     */
     public function destroy($schoolSlugOrId, $id = null)
    {
        try {
            $id = $this->normalizeRouteId($schoolSlugOrId, $id);

            $query = DriverVehicleHistory::query();
            $this->applyDriverHistoryOwnershipScope($query, request());
            $driverHistory = $query->findOrFail($id);

            $this->deleteHistoryGroups([$driverHistory->id], request());

            return response()->json(['success' => true, 'message' => 'Driver History deleted Successfully.']);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Multi delete driver vehicle history records.
     */
    public function multiDelete(Request $request)
    {
        try {
            $ids = $request->input('ids', []);

            if (!is_array($ids) || empty($ids)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No IDs provided for deletion',
                ]);
            }

            $this->deleteHistoryGroups($ids, $request);

            return response()->json([
                'success' => true,
                'message' => 'Selected driver history deleted successfully',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function deleteHistoryGroups(array $ids, Request $request): void
    {
        try {
            $selected = DriverVehicleHistory::whereIn('id', $ids);
            $this->applyDriverHistoryOwnershipScope($selected, $request);
            $groups = $selected->get(['school_id', 'driver_id', 'vehicle_id']);
            if ($groups->isEmpty()) {
                return;
            }

            $query = DriverVehicleHistory::query();
            $this->applyDriverHistoryOwnershipScope($query, $request);
            $query->where(function ($query) use ($groups) {
                foreach ($groups as $group) {
                    $query->orWhere(function ($query) use ($group) {
                        $query->where('school_id', $group->school_id)
                            ->where('driver_id', $group->driver_id)
                            ->where('vehicle_id', $group->vehicle_id);
                    });
                }
            })->update(['deleted' => 1]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function applyDriverHistoryOwnershipScope($query, Request $request)
    {
        try {
            if (! $this->shouldRestrictToActorData($request)) {
                return $query;
            }

            $actorUserId = $this->resolveActorUserId($request);
            if (! $actorUserId) {
                return $query->whereRaw('1 = 0');
            }

            $schoolId = $this->resolveSchoolIdFromContext($request);

            return $query->where(function ($historyQuery) use ($actorUserId, $schoolId) {
                $historyQuery->where('driver_vehicle_histories.user_id', $actorUserId)
                    ->orWhereHas('driver', function ($driverQuery) use ($actorUserId, $schoolId) {
                        $driverQuery->where('user_id', $actorUserId);

                        if ($schoolId && Schema::hasColumn('drivers', 'school_id')) {
                            $driverQuery->orWhere('school_id', $schoolId);
                        }
                    })
                    ->orWhereHas('vehicle', function ($vehicleQuery) use ($actorUserId, $schoolId) {
                        $vehicleQuery->where('user_id', $actorUserId);

                        if ($schoolId && Schema::hasColumn('vehicles', 'school_id')) {
                            $vehicleQuery->orWhere('school_id', $schoolId);
                        }
                    });

                if ($schoolId && Schema::hasColumn('driver_vehicle_histories', 'school_id')) {
                    $historyQuery->orWhere('driver_vehicle_histories.school_id', $schoolId);
                }
            });
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

}
