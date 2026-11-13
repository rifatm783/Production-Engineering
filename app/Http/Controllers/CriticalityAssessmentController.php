<?php

namespace App\Http\Controllers;

use App\Models\CriticalityAssessment;
use App\Models\SparePart;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Criticality Assessment: 5 parameter × skor 1–5 → Criticality A/B/C. */
class CriticalityAssessmentController extends Controller
{
    public function create(SparePart $sparePart): View
    {
        return view('spare-parts.assessment', [
            'part' => $sparePart,
            'latest' => $sparePart->latestAssessment,
            'history' => $sparePart->criticalityAssessments()->with('user')->latest('id')->limit(10)->get(),
        ]);
    }

    public function store(Request $request, SparePart $sparePart): RedirectResponse
    {
        $rules = [];
        $names = [];
        foreach (CriticalityAssessment::PARAMETERS as $key => [$label]) {
            $rules[$key] = ['required', 'integer', 'min:'.CriticalityAssessment::SCORE_MIN, 'max:'.CriticalityAssessment::SCORE_MAX];
            $names[$key] = mb_strtolower($label);
        }
        $rules['notes'] = ['nullable', 'string', 'max:500'];
        $data = $request->validate($rules, [], $names + ['notes' => 'catatan']);

        $total = array_sum(array_map(fn ($k) => (int) $data[$k], array_keys(CriticalityAssessment::PARAMETERS)));
        $class = CriticalityAssessment::classify($total);
        $old = $sparePart->criticality;

        DB::transaction(function () use ($sparePart, $data, $total, $class, $old) {
            CriticalityAssessment::create($data + [
                'spare_part_id' => $sparePart->id, 'total_score' => $total, 'criticality' => $class, 'user_id' => auth()->id(),
            ]);
            $sparePart->update(['criticality' => $class]);
            ActivityLogger::log('spare_part.assessment', "Criticality Assessment {$sparePart->unique_code}: skor {$total} → Criticality {$class}.", $sparePart, [
                'before' => ['criticality' => $old], 'after' => ['criticality' => $class, 'skor' => $total],
            ]);
        });

        return redirect()->route('spare-parts.show', $sparePart)->with('success', "Penilaian tersimpan: skor {$total} dari 25 → Criticality {$class}.");
    }
}
