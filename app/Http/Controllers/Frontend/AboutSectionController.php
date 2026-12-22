<?php
namespace App\Http\Controllers\Frontend;

use App\Helpers\ImageHelper;
use App\Http\Controllers\Controller;
use App\Models\AboutSection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AboutSectionController extends Controller
{
    /**
     * Display about section listing page.
     * created by ns
     */
    public function index()
    {
        try {
            return view('cms.about_section.index');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Display about section create form.
     * created by ns
     */
    public function create()
    {
        try {
            return view('cms.about_section.create');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Store about section data.
     * created by ns
     */
    public function store(Request $request)
{
    try {
        DB::beginTransaction();

        try {

            $request->validate(
                [
                    'title'       => 'nullable|string|max:255',
                    'name'        => 'nullable|string|max:255',
                    'description' => 'required|string',
                    'button_name' => 'nullable|string',
                    'button_link' => 'required|url|max:255',
                    'image'       => 'nullable|image|mimes:jpg,jpeg,png,webp|dimensions:min_width=500,min_height=333',
                ],
                [

                    'image.dimensions' => 'Image must be at least 500 × 333 pixels.',
                ]
            );

            $aboutSection = AboutSection::create([
                'title'       => $request->title,
                'name'        => $request->name,
                'description' => $request->description,
                'button_name' => $request->button_name,
                'button_link' => $request->button_link,
                'status'      => 0,
                'deleted'     => 0,
            ]);

            if ($request->hasFile('image')) {
                $aboutImage = ImageHelper::upload(
                    $request,
                    'image',
                    'aboutSection',
                    $aboutSection->id,
                    [500, 333],
                    null,
                    false
                );

                $aboutSection->image = $aboutImage;
                $aboutSection->save();
            }

            DB::commit();
            return response()->json([
                'success' => true,
                'message' => 'About Section added successfully',
            ], 200);

        } catch (ValidationException $e) {

            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->first()[0],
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
     * Display about section edit form.
     * created by ns
     */
    public function edit($id)
    {
        try {
            $aboutSection = AboutSection::findOrFail($id);
            return view('cms.about_section.edit', compact('aboutSection'));
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Update about section data.
     *  created by ns
     */
    public function update(Request $request, $id)
{
    try {
        DB::beginTransaction();

        try {

            $aboutSection = AboutSection::findOrFail($id);

            $request->validate(
                [
                    'title'       => 'nullable|string|max:255',
                    'name'        => 'nullable|string|max:255',
                    'description' => 'required|string',
                    'button_name' => 'nullable|string',
                    'button_link' => 'required|url|max:255',
                    'image'       => 'nullable|image|mimes:jpg,jpeg,png,webp|dimensions:min_width=500,min_height=333',
                ],
                [
                    'image.dimensions' => 'Image must be at least 500 × 333 pixels.',
                ]
            );

            $oldImage = $aboutSection->image;
            $aboutSection->update([
                'title'       => $request->title,
                'name'        => $request->name,
                'description' => $request->description,
                'button_name' => $request->button_name,
                'button_link' => $request->button_link,
            ]);

            if ($request->hasFile('image')) {

                $newAboutImage = ImageHelper::upload(
                    $request,
                    'image',
                    'aboutSection',
                    $aboutSection->id,
                    [500, 333],
                    null,
                    false
                );

                $aboutSection->image = $newAboutImage;
                $aboutSection->save();
            }

            DB::commit();

            if (isset($newAboutImage) && $oldImage && file_exists(public_path('storage/' . $oldImage))) {
                unlink(public_path('storage/' . $oldImage));
            }

            return response()->json([
                'success' => true,
                'message' => 'About Section updated successfully',
            ], 200);

        } catch (ValidationException $e) {

            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->first()[0],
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
     * Delete about section data.
     * created by ns
     */
     public function destroy($id)
    {
        try {
            $aboutSection = AboutSection::findOrFail($id);
            $aboutSection->deleted = 1;
            $aboutSection->save();

            return response()->json([
                'success' => true,
                'message' => 'About Section deleted Successfully.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Toggle about section active/inactive status.
     * created by ns
     */
    public function toggleStatus($id)
    {
        try {
            $aboutSection = AboutSection::findOrFail($id);
            $aboutSection->status = $aboutSection->status == 1 ? 0 : 1;
            $aboutSection->save();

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
     * Get active about section count.
     * created by ns
     */
    public function getActiveCount()
    {
        try {
            $activeCount = AboutSection::where('deleted', 0)
                ->where('status', true)
                ->count();

            return response()->json(['count' => $activeCount]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

/**
     * Delete about section image.
     * created by ns
     */
    public function aboutImage($id)
    {
        try {
            $aboutSection = AboutSection::findOrFail($id);
            if ($aboutSection->image) {
                $imagePath = public_path($aboutSection->image);
                if (file_exists($imagePath)) {
                    @unlink($imagePath);
                }
                $aboutSection->image = null;
                $aboutSection->save();
                return response()->json(['success' => true, 'message' => 'Image deleted successfully.']);
            }
            return response()->json(['success' => false, 'message' => 'No image to delete.'], 404);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }
    /**
     * Fetch about section list for DataTable.
     * created by ns
     */
    public function aboutSectionList(Request $request)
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
                'title',
                'name',
                'description',
                'button_name',
                'button_link',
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
            $aboutSections = AboutSection::getAboutSectionData(
                $searchValue,
                $columnName,
                $columnSortOrder,
                $row,
                $rowperpage
            );

            // Counts
            $totalRecords          = AboutSection::where('deleted', 0)->count();
            $totalRecordwithFilter = AboutSection::getAboutSectionDataTotal($searchValue);

            $data = [];

            foreach ($aboutSections as $about) {
                $data[] = [
                    'id'          => (string) $about->id,
                    'title'       => $about->title,
                    'name'        => $about->name,
                    'description' => $about->description,
                    'image'       => $about->image,
                    'button_name' => $about->button_name,
                    'button_link' => $about->button_link,
                    'status'      => $about->status,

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
     * Delete multiple about sections.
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

            AboutSection::whereIn('id', $ids)->update(['deleted' => 1]);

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
