<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\Permission;
use App\Support\PermissionName;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class RoleController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        try {
            $roles = Role::all();
            return view('roles.index', compact('roles'));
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
            return view('roles.create');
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
            $request->validate([
                'name' => 'required|unique:roles|max:255',
            ]);

            Role::create($request->all());
            return redirect()->route('roles.index')->with('success', 'Role created Successfully.');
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
    public function show(Role $role)
    {
        try {
            return view('roles.show', compact('role'));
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
    public function edit($id)
    {
        try {
            $role = Role::find($id);

            if (!$role) {
                return redirect()->route('roles.index')->with('error', 'Role not found.');
            }

            $permissions = Permission::query()
                ->where('deleted', 0)
                ->where('name', 'not like', 'api.%')
                ->where('name', 'not like', 'sanctum.%')
                ->where('name', 'not like', 'ignition.%')
                ->where('name', 'not like', 'telescope.%')
                ->where('name', 'not like', '_debugbar.%')
                ->where('name', 'not like', 'booking.%')
                // Hide nested school panel route permissions (they are mapped to base permissions).
                ->where('name', 'not like', 'school.%.%')
                // Hide API helper endpoints (we map them to CRUD permissions in middleware).
                ->where('name', 'not like', '%.list')
                ->where('name', 'not like', '%.List')
                ->where('name', 'not like', '%.deleted-list')
                ->where('name', 'not like', '%.multi-delete')
                ->where('name', 'not like', '%.toggleStatus')
                ->where('name', 'not like', '%.toggle-status')
                ->whereNotIn('name', PermissionName::hiddenPermissionNames())
                ->orderBy('name')
                ->get();
            $rolePermissions = $role->permissions->pluck('id')->toArray();

            return view('roles.edit', compact('role', 'permissions', 'rolePermissions'));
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
    public function update(Request $request, $id)
    {
        try {
            $role = Role::find($id);

            if (!$role) {
                return response()->json(['success' => false, 'message' => 'Role not found.']);
            }

            $role->name = $request->input('name');
            $role->save();

            // Sync permissions
            $role->permissions()->sync($request->input('permissions', []));

            return response()->json(['success' => true, 'message' => 'Role updated Successfully.']);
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
            $role = Role::findOrFail($id);
            $role->deleted = 1;
            $role->save();

            return response()->json(['success' => 'Role deleted Successfully.']);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function rolelist(Request $request)
    {
        try {
            $draw = $request->input('sEcho');
            $row = $request->input('iDisplayStart');
            $rowperpage = $request->input('iDisplayLength');
            $indexColumn = $request->input('iSortCol_0');
            $columnName = $request->input('mDataProp_' . $indexColumn);

            if (!in_array($columnName, ['id', 'name'])) {
                $columnName = 'id';
            }

            $columnSortOrder = $request->input('sSortDir_0');
            $searchValue = $request->input('sSearch');

            $roles = Role::getRoleData($searchValue, $columnName, $columnSortOrder, $draw, $row, $rowperpage);
            $totalRecords = Role::count();
            $totalRecordwithFilter = Role::getRoleDataTotal($searchValue);

            $data = [];
            foreach ($roles as $role) {
                $data[] = [
                    'id' => $role->id,
                    'name' => $role->name ?? '-',
                ];
            }

            $output = [
                "draw" => intval($draw),
                "recordsTotal" => $totalRecords,
                "recordsFiltered" => $totalRecordwithFilter,
                "data" => $data
            ];

            return response()->json($output);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function apiStore(Request $request)
    {
        try {
            $request->validate([
                'name' => 'required|unique:roles|max:255',
            ]);

            $role = Role::create($request->all());

            return response()->json([
                'success' => true,
                'message' => 'Role created Successfully.',
                'data' => $role
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function apiUpdate(Request $request, $id)
    {
        try {
            $request->validate([
                'name' => 'required|max:255|unique:roles,name,' . $id,
            ]);

            $role = Role::findOrFail($id);
            $role->update($request->only('name'));

            // Sync permissions
            $role->permissions()->sync($request->input('permissions', []));

            return response()->json([
                'success' => true,
                'message' => 'Role updated Successfully.',
                'data' => $role
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    public function multiDelete(Request $request)
    {
        try {
            $ids = $request->input('ids', []);
            if (!is_array($ids) || empty($ids)) {
                return response()->json(['success' => false, 'message' => 'No IDs provided.']);
            }
            Role::whereIn('id', $ids)->update(['deleted' => 1]);
            return response()->json(['success' => true, 'message' => 'Selected roles deleted Successfully.']);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }
}
