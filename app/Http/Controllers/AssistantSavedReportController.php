<?php

namespace App\Http\Controllers;

use App\Models\AssistantSavedReport;
use App\Services\Assistant\AssistantSavedReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Keep a report from a Maanyag chat to make again later, or remove it.
 */
class AssistantSavedReportController extends Controller
{
    public function store(Request $request, AssistantSavedReportService $savedReports): RedirectResponse|JsonResponse
    {
        $validated = $request->validate(['message' => ['required', 'integer', 'min:1']]);

        try {
            $report = $savedReports->save($request->user(), (int) $validated['message']);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['message' => $exception->getMessage()]);
        }

        abort_if($report === null, 404);

        if ($request->expectsJson()) {
            return response()->json(['saved_report' => [
                'id' => $report->id, 'name' => $report->name, 'question' => $report->question(),
                'url' => route('assistant.saved-reports.destroy', $report, false),
            ]]);
        }

        return back()->with('status', 'Report saved.');
    }

    public function destroy(Request $request, AssistantSavedReport $savedReport): RedirectResponse
    {
        abort_unless($savedReport->user_id === $request->user()->id, 404);
        $savedReport->delete();

        return redirect()->back(fallback: route('assistant.index'))->with('status', 'Saved report removed.');
    }
}
