<?php

namespace App\Http\Controllers;

use App\Services\StoreActivityHistoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StoreActivityController extends Controller
{
    public function __invoke(Request $request, StoreActivityHistoryService $history): View
    {
        $validator = Validator::make($request->query(), [
            'type' => ['nullable', Rule::in(['all', ...array_keys(StoreActivityHistoryService::TYPES)])],
            'person' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [
            'to.after_or_equal' => 'The To date must be the same as or after the From date.',
        ]);

        $filterErrors = $validator->errors();
        $filters = $validator->fails() ? [] : $validator->validated();
        $activeType = $filters['type'] ?? 'all';
        $baseQuery = array_filter(array_intersect_key($filters, array_flip(['person', 'from', 'to'])));

        return view('profile.activity', [
            'activities' => $history->page($filters),
            'people' => $history->people(),
            'filters' => $filters,
            'filterErrors' => $filterErrors,
            'activeType' => $activeType,
            'baseQuery' => $baseQuery,
        ]);
    }
}
