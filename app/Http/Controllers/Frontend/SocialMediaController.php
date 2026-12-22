<?php
namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\SocialMediaSection;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SocialMediaController extends Controller
{
    /**
     * Display Social Media Section listing page.
     * created by ns
     */
    public function index()
    {
        try {
            return view('cms.social_media_section.index');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Display Social Media Section create form.
     * created by ns
     */
    public function create()
    {
        try {
            return view('cms.social_media_section.create');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Store Social Media Section data.
     * created by ns
     */

    public function store(Request $request)
    {
        try {
            try {
                $request->validate([
                    'social_name' => 'required|string|max:255',
                    'social_link' => 'required|url|max:255',
                    'social_icon' => 'required|string|max:255',
                ]);
            } catch (ValidationException $e) {
                return response()->json([
                    'success' => false,
                    'errors'  => $e->errors(),
                ], 422);
            }

            SocialMediaSection::create(array_merge(
                $request->only(['social_name', 'social_link', 'social_icon']),
                ['status' => 0]
            ));

            return response()->json([
                'success' => true,
                'message' => 'Author Social created Successfully.',
            ], 200);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Edit Social Media Section data.
     * created by ns
     */
    public function edit($id)
    {
        try {
            $social = SocialMediaSection::findOrFail($id);
            return view('cms.social_media_section.edit', compact('social'));
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Update Social Media Section data.
     * created by ns
     */
    public function update(Request $request, $id)
    {
        try {
            try {
                $request->validate([
                    'social_name' => 'required|string|max:255',
                    'social_link' => 'required|url|max:255',
                    'social_icon' => 'required|string|max:255',
                ]);
            } catch (ValidationException $e) {
                return response()->json([
                    'success' => false,
                    'errors'  => $e->errors(),
                ], 422);
            }

            $socialMedia = SocialMediaSection::findOrFail($id);
            $socialMedia->update($request->all());

            return response()->json([
                'success' => true,
                'message' => 'Author Social updated Successfully.',
            ], 200);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Delete Social Media Section data.
     * created by ns
     */
    public function destroy($id)
    {
        try {
            $socialMedia          = SocialMediaSection::findOrFail($id);
            $socialMedia->deleted = 1;
            $socialMedia->save();

            return response()->json([
                'success' => true,
                'message' => 'FAQ Section deleted Successfully.',
            ]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Toggle Social Media Section status.
     * created by ns
     */
    public function toggleStatus($id)
    {
        try {
            $socialMedia         = SocialMediaSection::findOrFail($id);
            $socialMedia->status = $socialMedia->status == 1 ? 0 : 1;
            $socialMedia->save();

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
     * Get active Social Media Section count.
     * created by ns
     */
    public function getActiveCount()
    {
        try {
            $activeCount = SocialMediaSection::where('deleted', 0)
                ->where('status', true)
                ->count();

            return response()->json(['count' => $activeCount]);
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Get Social Media Section listing data.
     * created by ns
     */
    public function socialMediaList(Request $request)
    {
        try {
            $draw        = $request->input('sEcho');
            $row         = $request->input('iDisplayStart');
            $rowperpage  = $request->input('iDisplayLength');
            $indexColumn = $request->input('iSortCol_0');
            $columnName  = $request->input('mDataProp_' . $indexColumn);

            if (! in_array($columnName, ['id', 'social_name', 'social_link', 'social_icon', 'status'])) {
                $columnName = 'id';
            }

            $columnSortOrder = $request->input('sSortDir_0');
            $searchValue     = $request->input('sSearch');

            $socialMedias          = SocialMediaSection::getSocialMediaData($searchValue, $columnName, $columnSortOrder, $draw, $row, $rowperpage);
            $totalRecords          = SocialMediaSection::count();
            $totalRecordwithFilter = SocialMediaSection::getSocialMediaDataTotal($searchValue);

            $data = [];
            foreach ($socialMedias as $socialMedia) {
                $data[] = [
                    'id'          => $socialMedia->id,
                    'social_name' => $socialMedia->social_name,
                    'social_link' => $socialMedia->social_link,
                    'social_icon' => $socialMedia->social_icon,
                    'status'      => $socialMedia->status,
                ];
            }

            $output = [
                "draw"            => intval($draw),
                "recordsTotal"    => $totalRecords,
                "recordsFiltered" => $totalRecordwithFilter,
                "data"            => $data,
            ];

            return response()->json($output);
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

            SocialMediaSection::whereIn('id', $ids)->update(['deleted' => 1]);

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
