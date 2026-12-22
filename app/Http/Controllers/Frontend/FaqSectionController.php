<?php
namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\FaqSection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FaqSectionController extends Controller
{
    /**
     * Display a listing of the FAQ sections.
     */
    public function index()
    {
        try {
            return view('cms.faq_section.index');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Show the form for creating a new FAQ section.
     */
    public function create()
    {
        try {
            return view('cms.faq_section.create');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Store a newly created FAQ section in storage.
     */
    public function store(Request $request)
    {
        try {
            DB::beginTransaction();

            try {
                $validated = $request->validate([
                    'name'     => 'nullable|string|max:255',
                    'question' => 'required|string|max:255',
                    'answer'   => 'required|string',
                ]);

                FaqSection::create([
                        'name'     => $validated['name'] ?? null,
                    'question' => $validated['question'],
                    'answer'   => $validated['answer'],
                    'status'   => 0,
                    'deleted'  => 0,
                ]);

                DB::commit();

                return response()->json([
                    'success' => true,
                    'message' => 'FAQ added successfully',
                ]);
            } catch (ValidationException $e) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'type'    => 'validation',
                    'errors'  => $e->errors(),
                ], 422);
            } catch (\Throwable $e) {
                DB::rollBack();
                report($e);

                return response()->json([
                    'success' => false,
                    'message' => 'Something went wrong. Please try again later.',
                ], 500);
            }
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Display FAQ section edit form.
     * created by ns
     */
    public function edit($id)
    {
        try {
            $faqSection = FaqSection::where('deleted', 0)->findOrFail($id);

            return view('cms.faq_section.edit', compact('faqSection'));
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Update FAQ section data.
     *  created by ns
     */
    public function update(Request $request, $id)
    {
        try {
            DB::beginTransaction();

            try {
                $validated = $request->validate([
                    'name'     => 'nullable|string|max:255',
                    'question' => 'required|string|max:255',
                    'answer'   => 'required|string',
                ]);

                $faqSection = FaqSection::findOrFail($id);
                $faqSection->update([
                        'name'     => $validated['name'] ?? null,
                    'question' => $validated['question'],
                    'answer'   => $validated['answer'],
                ]);

                DB::commit();

                return response()->json([
                    'success' => true,
                    'message' => 'FAQ updated successfully',
                ]);
            } catch (ValidationException $e) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'type'    => 'validation',
                    'errors'  => $e->errors(),
                ], 422);
            } catch (\Throwable $e) {
                DB::rollBack();
                report($e);

                return response()->json([
                    'success' => false,
                    'message' => 'Something went wrong. Please try again later.',
                ], 500);
            }
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    /**
     * Get FAQ section list for datatable.
     * created by ns
     */
    public function faqList(Request $request)
    {
        try {
            $draw        = $request->input('sEcho');
            $row         = (int) $request->input('iDisplayStart', 0);
            $rowperpage  = (int) $request->input('iDisplayLength', 10);
            $indexColumn = $request->input('iSortCol_0', 0);
            $columnName  = $request->input('mDataProp_' . $indexColumn, 'id');

            $allowedColumns = [
                'id',
                'name',
                'question',
                'answer',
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
            $howItWorkData = FaqSection::getFaqData(
                $searchValue,
                $columnName,
                $columnSortOrder,
                $row,
                $rowperpage
            );

            // Counts
            $totalRecords          = FaqSection::where('deleted', 0)->count();
            $totalRecordwithFilter = FaqSection::getFaqDataTotal($searchValue);

            $data = [];

            foreach ($howItWorkData as $item) {
                $data[] = [
                    'id'       => (string) $item->id,
                        'name'     => $item->name,
                    'question' => $item->question,
                    'answer'   => $item->answer,
                    'status'   => $item->status,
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
     * Remove the specified FAQ section from storage.
     * created by ns
     */
    public function destroy($id)
    {
        try {
            $faqSection          = FaqSection::findOrFail($id);
            $faqSection->deleted = 1;
            $faqSection->save();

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
     * Toggle FAQ section active/inactive status.
     * created by ns
     */
    public function toggleStatus($id)
    {
        try {
            $faqSection         = FaqSection::findOrFail($id);
            $faqSection->status = $faqSection->status == 1 ? 0 : 1;
            $faqSection->save();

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
     * Get active benefit section count.
     * created by ns
     */
    public function getActiveCount()
    {
        try {
            $activeCount = FaqSection::where('deleted', 0)
                ->where('status', true)
                ->count();

            return response()->json(['count' => $activeCount]);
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

            FaqSection::whereIn('id', $ids)->update(['deleted' => 1]);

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
