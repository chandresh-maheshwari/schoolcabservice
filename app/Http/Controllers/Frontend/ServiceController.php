<?php
namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Service;
use Illuminate\Http\Request;

class ServiceController extends Controller
{
    /**
     * Display service listing page.
     * created by ns
     */
    public function index()
    {
        try {
            return view('cms.service_section.index');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Display service create form.
     * created by ns
     */
    public function create()
    {
        try {
            return view('cms.service_section.create');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }
    /**
     * Store service data.
     * created by ns
     */
    public function store(Request $request)
    {
        try {
            $request->validate([
                'icon'        => 'required|string|max:255',
                'name'        => 'required|string|max:255',
                'description' => 'required|string',
            ]);

            Service::create([
                'icon'        => $request->icon,
                'name'        => $request->name,
                'description' => $request->description,
                'status'      => 0,
                'deleted'     => 0,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'About Section added successfully',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }
    /**
     * Edit service data.
     * created by ns
     */
    public function edit($id)
    {
        try {
            $service = Service::where('deleted', 0)->findOrFail($id);

            return view('cms.service_section.edit', compact('service'));
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }
    /**
     * Update service data.
     * created by ns
     */
    public function update(Request $request, $id)
    {
        try {
            $request->validate([
                'icon'        => 'required|string|max:255',
                'name'        => 'required|string|max:255',
                'description' => 'required|string',
            ]);

            $service = Service::where('deleted', 0)->findOrFail($id);

            $service->update([
                'icon'        => $request->icon,
                'name'        => $request->name,
                'description' => $request->description,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Service updated successfully',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Soft delete service data.
     * created by ns
     */
    public function destroy($id)
    {
        try {
            $serviceData          = Service::findOrFail($id);
            $serviceData->deleted = 1;
            $serviceData->save();

            return response()->json([
                'success' => true,
                'message' => 'Service deleted Successfully.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Toggle service active/inactive status.
     * created by ns
     */
    public function toggleStatus($id)
    {
        try {
            $service         = Service::findOrFail($id);
            $service->status = $service->status == 1 ? 0 : 1;
            $service->save();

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
     * Get active service count.
     * created by ns
     */
    public function getActiveCount()
    {
        try {
            $activeCount = Service::where('deleted', 0)
                ->where('status', true)
                ->count();

            return response()->json(['count' => $activeCount]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Service listing datatable data.
     * created by ns
     */

    public function serviceList(Request $request)
    {
        try {
            $draw        = $request->input('sEcho');
            $row         = (int) $request->input('iDisplayStart', 0);
            $rowperpage  = (int) $request->input('iDisplayLength', 10);
            $indexColumn = $request->input('iSortCol_0', 0);
            $columnName  = $request->input('mDataProp_' . $indexColumn, 'id');

            // Allowed columns (AboutSection fields)
            $allowedColumns = [
                'id',
                'icon',
                'name',
                'description',
                'status',
                'created_at',
                'updated_at',
            ];

            $columnName = in_array($columnName, $allowedColumns)
                ? $columnName
                : 'id';

            $columnSortOrder = in_array(
                $request->input('sSortDir_0'),
                ['asc', 'desc']
            ) ? $request->input('sSortDir_0') : 'desc';

            $searchValue = $request->input('sSearch');

            // Data
            $serviceData = Service::getServiceData(
                $searchValue,
                $columnName,
                $columnSortOrder,
                $row,
                $rowperpage
            );

            // Counts
            $totalRecords          = Service::where('deleted', 0)->count();
            $totalRecordwithFilter = Service::getServiceDataTotal($searchValue);

            $data = [];

            foreach ($serviceData as $service) {
                $data[] = [
                    'id'          => (string) $service->id,
                    'icon'        => $service->icon,
                    'name'        => $service->name,
                    'description' => $service->description,
                    'status'      => $service->status,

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
     * Delete multiple services.
     * created by ns
     */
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

            Service::whereIn('id', $ids)->update(['deleted' => 1]);

            return response()->json([
                'success' => true,
                'message' => 'Selected id deleted Successfully.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

}
