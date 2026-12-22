<?php

namespace App\Http\Controllers;

use App\Models\EmergencyType;
use App\Models\School;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EmergencyTypeController extends Controller
{
    public function index()
    {
        try {
            return view('emergency_type.index');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function create()
    {
        try {
            $schools = School::query()
                ->where('deleted', 0)
                ->orderBy('school_name')
                ->get(['id', 'user_id', 'school_name']);

            return view('emergency_type.create', compact('schools'));
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function store(Request $request)
    {
        try {
            $request->validate([
                'emergency_type' => ['required', 'string', 'max:255', 'regex:/^(?=.*[A-Za-z])[A-Za-z\s]+$/'],
                'user_id' => 'nullable|exists:users,id',
            ], [
                'emergency_type.regex' => 'Emergency Type must contain letters only. Digits are not allowed.',
            ]);

            $currentUserId = $this->resolvePersistedUserId($request);
            if (! $currentUserId) {
                return response()->json([
                    'success' => false,
                    'message' => 'User session not found. Please login again.',
                ], 401);
            }

            $ownerUserId = $this->resolveModuleOwnerUserId($request, $currentUserId);
            $schoolId = $this->resolveModuleSchoolId($request, null, [], $ownerUserId);
            $normalizedEmergencyType = trim((string) $request->emergency_type);
            if ($normalizedEmergencyType === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Emergency Type is required.',
                ], 422);
            }

            $existingEmergencyType = EmergencyType::query()
            ->where('deleted', 0)
                ->whereRaw('LOWER(TRIM(emergency_type)) = ?', [mb_strtolower($normalizedEmergencyType)])
                ->first();

            if ($existingEmergencyType) {


                return response()->json([
                    'success' => false,
                    'message' => 'Emergency Type already exists.',
                ], 422);
            }

            $emergencyType = new EmergencyType();
            $emergencyType->emergency_type = $normalizedEmergencyType;
            $emergencyType->status = 0;
            $emergencyType->deleted = 0;
            $emergencyType->deleted_at = null;
            $emergencyType->user_id = $ownerUserId;
            if (Schema::hasColumn('emergency_types', 'school_id')) {
                $emergencyType->school_id = $schoolId;
            }
            $emergencyType->save();

            return response()->json([
                'success' => true,
                'message' => 'Emergency Type created successfully.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function edit($schoolSlugOrId, $id = null)
    {
        try {
            $id = $this->normalizeRouteId($schoolSlugOrId, $id);
            $query = EmergencyType::query();
            $this->applyEmergencyTypeVisibilityScope($query, request());
            $emergencyType = $query->findOrFail($id);
            $schools = School::query()
                ->where('deleted', 0)
                ->orderBy('school_name')
                ->get(['id', 'user_id', 'school_name']);

            return view('emergency_type.edit', compact('emergencyType', 'schools'));
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function update(Request $request, $schoolSlugOrId, $id = null)
    {
        try {
            $request->validate([
                'emergency_type' => ['required', 'string', 'max:255', 'regex:/^(?=.*[A-Za-z])[A-Za-z\s]+$/'],
                'user_id' => 'nullable|exists:users,id',
            ], [
                'emergency_type.regex' => 'Emergency Type must contain letters only. Digits are not allowed.',
            ]);

            $id = $this->normalizeRouteId($schoolSlugOrId, $id);
            $query = EmergencyType::query();
            $this->applyEmergencyTypeVisibilityScope($query, $request);
            $emergencyType = $query->findOrFail($id);
            $isGlobalType = Schema::hasColumn('emergency_types', 'school_id') && ! $emergencyType->school_id;
            $ownerUserId = $isGlobalType && ! $this->isPrivilegedActor($request)
                ? (int) $emergencyType->user_id
                : $this->resolveModuleOwnerUserId($request, (int) $emergencyType->user_id);

            $updatePayload = [
                'emergency_type' => trim((string) $request->emergency_type),
                'user_id' => $ownerUserId,
            ];

            if (Schema::hasColumn('emergency_types', 'school_id')) {
                $updatePayload['school_id'] = $isGlobalType && ! $this->isPrivilegedActor($request)
                    ? null
                    : $this->resolveModuleSchoolId($request, (int) ($emergencyType->school_id ?? 0), [], $ownerUserId);
            }

            $emergencyType->update($updatePayload);

            return response()->json([
                'success' => true,
                'message' => 'Emergency Type updated successfully.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function destroy($schoolSlugOrId, $id = null)
    {
        try {
            $id = $this->normalizeRouteId($schoolSlugOrId, $id);
            $query = EmergencyType::query();
            $this->applyEmergencyTypeVisibilityScope($query, request());
            $emergencyType = $query->findOrFail($id);
            $emergencyType->deleted = 1;
            $emergencyType->deleted_at = now();
            $emergencyType->save();

            return response()->json([
                'success' => true,
                'message' => 'Emergency Type deleted successfully.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function toggleStatus($schoolSlugOrId, $id = null)
    {
        try {
            $id = $this->normalizeRouteId($schoolSlugOrId, $id);
            $query = EmergencyType::query();
            $this->applyEmergencyTypeVisibilityScope($query, request());
            $emergencyType = $query->findOrFail($id);
            $emergencyType->status = (int) $emergencyType->status === 1 ? 0 : 1;
            $emergencyType->save();

            return response()->json([
                'success' => true,
                'message' => 'Status updated successfully.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function getActiveCount()
    {
        try {
            $query = EmergencyType::where('deleted', 0)->where('status', 1);
            $this->applyEmergencyTypeVisibilityScope($query, request());

            return response()->json(['count' => $query->count()]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function multiDelete(Request $request)
    {
        try {
            $ids = $request->input('ids', []);

            if (! is_array($ids) || empty($ids)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No IDs provided.',
                ]);
            }

            $query = EmergencyType::whereIn('id', $ids);
            $this->applyEmergencyTypeVisibilityScope($query, $request);
            \App\Observers\ModuleActivity::bulkDelete($query, [
                'deleted_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Selected records deleted successfully.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function emergencyTypeList(Request $request)
    {
        try {
            $draw = $request->input('sEcho');
            $row = (int) $request->input('iDisplayStart', 0);
            $rowperpage = (int) $request->input('iDisplayLength', 10);
            $indexColumn = $request->input('iSortCol_0');
            $columnName = $request->input('mDataProp_' . $indexColumn);

            if (! in_array($columnName, ['id', 'emergency_type', 'status'], true)) {
                $columnName = 'id';
            }

            $columnSortOrder = $request->input('sSortDir_0');
            $searchValue = trim((string) $request->input('sSearch'));

            $query = EmergencyType::where('deleted', 0);
            $this->applyEmergencyTypeVisibilityScope($query, $request);
            $totalRecords = (clone $query)->count();

            if ($searchValue !== '') {
                $matchingSearchIds = $this->resolveSchoolSearchIds($searchValue);
                $query->where(function ($filterQuery) use ($searchValue, $matchingSearchIds) {
                    $filterQuery->where('emergency_type', 'like', '%' . $searchValue . '%');

                    if (! empty($matchingSearchIds['school_ids']) && Schema::hasColumn('emergency_types', 'school_id')) {
                        $filterQuery->orWhereIn('school_id', $matchingSearchIds['school_ids']);
                    }

                });
            }

            $totalRecordwithFilter = (clone $query)->count();
            $emergencyTypes = $query
                ->orderBy($columnName, in_array($columnSortOrder, ['asc', 'desc'], true) ? $columnSortOrder : 'desc')
                ->skip($row)
                ->take($rowperpage)
                ->get();

            $schoolNamesBySchoolId = Schema::hasColumn('emergency_types', 'school_id')
                ? $this->getSchoolNameMapForSchoolIds($emergencyTypes->pluck('school_id')->all())
                : [];

            $data = [];
            foreach ($emergencyTypes as $emergencyType) {
                $data[] = [
                    'id' => $emergencyType->id,
                    'school_name' => $schoolNamesBySchoolId[(int) ($emergencyType->school_id ?? 0)]
                        ?? '-',
                    'emergency_type' => $emergencyType->emergency_type ?? '-',
                    'status' => $emergencyType->status,
                    'can_manage' => true,
                ];
            }

            return response()->json([
                'draw' => (int) $draw,
                'recordsTotal' => $totalRecords,
                'recordsFiltered' => $totalRecordwithFilter,
                'data' => $data,
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

}
