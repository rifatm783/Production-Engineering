<?php

namespace App\Http\Controllers;

use App\Models\DieMaster;
use App\Models\DieShotLog;
use App\Models\SparePart;
use App\Services\ActivityLogger;
use App\Support\Format;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Monitoring preventive die berbasis shot + status ketersediaan spare part per die.
 * Master die (tambah/ubah) khusus Admin/Supervisor; update shot dan preventive oleh semua pengguna.
 */
class DieController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->input('status');
        $q = trim((string) $request->input('q'));

        $all = DieMaster::query()
            ->when($request->input('aktif') !== 'semua', fn ($b) => $b->active())
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('die_number', 'like', "%{$q}%")
                ->orWhere('customer', 'like', "%{$q}%")->orWhere('product_name', 'like', "%{$q}%")
                ->orWhere('product_number', 'like', "%{$q}%")))
            ->get();
        $all = DieMaster::sortForAttention(DieMaster::attachSparePartSummary($all));

        $counts = ['all' => $all->count()];
        foreach (array_keys(DieMaster::STATUS_LABELS) as $s) {
            $counts[$s] = $all->filter(fn ($d) => $d->status() === $s)->count();
        }
        $filtered = isset(DieMaster::STATUS_LABELS[$status]) ? $all->filter(fn ($d) => $d->status() === $status)->values() : $all;

        $perPage = 20;
        $page = LengthAwarePaginator::resolveCurrentPage();
        $dies = new LengthAwarePaginator($filtered->forPage($page, $perPage)->values(), $filtered->count(), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()]);

        return view('dies.index', compact('dies', 'counts', 'status'));
    }

    public function show(DieMaster $die): View
    {
        DieMaster::attachSparePartSummary(new Collection([$die]));

        $parts = SparePart::query()->withStockStatus()->active()
            ->where('spare_parts.die_number', $die->die_number)
            ->orderByRaw('CASE WHEN spare_parts.current_stock < 1 THEN 0 ELSE 1 END')
            ->orderBy('spare_parts.unique_code')->get();

        return view('dies.show', [
            'die' => $die,
            'parts' => $parts,
            'logs' => $die->logs()->with('user')->latest('id')->limit(30)->get(),
        ]);
    }

    public function create(): View
    {
        return view('dies.form', ['die' => new DieMaster(['tolerance_percent' => 10, 'is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $die = DB::transaction(function () use ($data, $request) {
            $die = DieMaster::create($data + ['running_recorded_on' => now()->toDateString()]);
            $die->logs()->create([
                'type' => DieShotLog::T_CREATE, 'running_shot' => $die->running_shot, 'after_shot' => $die->after_shot,
                'recorded_on' => now()->toDateString(), 'user_id' => $request->user()->id,
            ]);

            return $die;
        });
        ActivityLogger::log('die.create', "Menambah die {$die->die_number} (Std Shot ".Format::num($die->std_shot).').', $die);

        return redirect()->route('dies.show', $die)->with('success', "Die {$die->die_number} tersimpan.");
    }

    public function edit(DieMaster $die): View
    {
        return view('dies.form', ['die' => $die]);
    }

    public function update(Request $request, DieMaster $die): RedirectResponse
    {
        $data = $this->validated($request, $die);
        $before = $die->only(array_keys($data));

        DB::transaction(function () use ($die, $data, $request, $before) {
            $die->update($data);
            if ($before['running_shot'] != $die->running_shot || $before['after_shot'] != $die->after_shot || $before['std_shot'] != $die->std_shot) {
                $die->logs()->create([
                    'type' => DieShotLog::T_EDIT, 'previous_running' => $before['running_shot'], 'running_shot' => $die->running_shot,
                    'after_shot' => $die->after_shot, 'recorded_on' => now()->toDateString(), 'user_id' => $request->user()->id,
                    'notes' => 'Koreksi melalui form master die.',
                ]);
            }
        });
        ActivityLogger::log('die.update', "Mengubah data die {$die->die_number}.", $die, ActivityLogger::diff($before, $die->only(array_keys($data))));

        return redirect()->route('dies.show', $die)->with('success', "Data die {$die->die_number} diperbarui.");
    }

    /** Update angka Running shot (angka counter hanya bertambah; koreksi turun lewat form edit Admin). */
    public function updateShot(Request $request, DieMaster $die): RedirectResponse
    {
        $data = $request->validate([
            'running_shot' => ['required', 'integer', 'min:'.$die->running_shot, 'max:4000000000'],
            'recorded_on' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'running_shot.min' => 'Running shot tidak boleh lebih kecil dari angka terakhir ('.Format::num($die->running_shot).'). Bila salah input, minta Admin mengoreksi lewat Edit die.',
        ], ['running_shot' => 'running shot', 'recorded_on' => 'tanggal']);

        $previous = $die->running_shot;
        $oldStatus = $die->statusLabel();
        DB::transaction(function () use ($die, $data, $previous, $request) {
            $die->update(['running_shot' => $data['running_shot'], 'running_recorded_on' => $data['recorded_on']]);
            $die->logs()->create([
                'type' => DieShotLog::T_SHOT, 'previous_running' => $previous, 'running_shot' => $data['running_shot'],
                'after_shot' => $die->after_shot, 'recorded_on' => $data['recorded_on'], 'notes' => $data['notes'] ?? null,
                'user_id' => $request->user()->id,
            ]);
        });
        ActivityLogger::log('die.shot', "Running shot die {$die->die_number}: ".Format::num($previous).' → '.Format::num($die->running_shot)." ({$oldStatus} → {$die->statusLabel()}).", $die);

        return back()->with('success', "Running shot die {$die->die_number} menjadi ".Format::num($die->running_shot)."; status: {$die->statusLabel()}.");
    }

    /** Die masuk maintenance (kolom D.Mtc Monitoring: Date In dan Target). */
    public function startMaintenance(Request $request, DieMaster $die): RedirectResponse
    {
        abort_if($die->maintenance_date_in !== null, 422, 'Die ini sudah tercatat sedang maintenance.');

        $data = $request->validate([
            'maintenance_date_in' => ['required', 'date', 'before_or_equal:today'],
            'maintenance_target_date' => ['nullable', 'date', 'after_or_equal:maintenance_date_in'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['maintenance_date_in' => 'tanggal masuk', 'maintenance_target_date' => 'target selesai']);

        DB::transaction(function () use ($die, $data, $request) {
            $die->update(['maintenance_date_in' => $data['maintenance_date_in'], 'maintenance_target_date' => $data['maintenance_target_date'] ?? null]);
            $die->logs()->create([
                'type' => DieShotLog::T_MAINTENANCE_IN, 'running_shot' => $die->running_shot, 'after_shot' => $die->after_shot,
                'recorded_on' => $data['maintenance_date_in'], 'notes' => $data['notes'] ?? null, 'user_id' => $request->user()->id,
            ]);
        });
        ActivityLogger::log('die.maintenance_in', "Die {$die->die_number} masuk maintenance ".Format::date($die->maintenance_date_in).'.', $die);

        return back()->with('success', "Die {$die->die_number} tercatat masuk maintenance.");
    }

    /** Preventive selesai: After = shot saat preventive, Target berikutnya = After + Std Shot. */
    public function completePreventive(Request $request, DieMaster $die): RedirectResponse
    {
        $data = $request->validate([
            'shot' => ['required', 'integer', 'min:'.($die->after_shot ?? 0), 'max:4000000000'],
            'completed_on' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'shot.min' => 'Shot saat preventive tidak boleh lebih kecil dari After sebelumnya ('.Format::num($die->after_shot).').',
        ], ['shot' => 'shot saat preventive', 'completed_on' => 'tanggal selesai']);

        if ($die->maintenance_date_in && $data['completed_on'] < $die->maintenance_date_in->toDateString()) {
            return back()->withErrors(['completed_on' => 'Tanggal selesai tidak boleh sebelum tanggal masuk maintenance.'])->withInput();
        }

        $previous = $die->running_shot;
        DB::transaction(function () use ($die, $data, $previous, $request) {
            $die->update([
                'after_shot' => $data['shot'],
                'running_shot' => max($previous, (int) $data['shot']),
                'running_recorded_on' => $data['completed_on'],
                'last_preventive_on' => $data['completed_on'],
                'maintenance_date_in' => null,
                'maintenance_target_date' => null,
            ]);
            $die->logs()->create([
                'type' => DieShotLog::T_PREVENTIVE, 'previous_running' => $previous, 'running_shot' => $die->running_shot,
                'after_shot' => $die->after_shot, 'recorded_on' => $data['completed_on'], 'notes' => $data['notes'] ?? null,
                'user_id' => $request->user()->id,
            ]);
        });
        ActivityLogger::log('die.preventive', "Preventive die {$die->die_number} selesai pada shot ".Format::num($die->after_shot).'; target berikutnya '.Format::num($die->target()).'.', $die);

        return back()->with('success', "Preventive die {$die->die_number} selesai. Target berikutnya: ".Format::num($die->target()).' shot.');
    }

    private function validated(Request $request, ?DieMaster $die = null): array
    {
        $data = $request->validate([
            'die_number' => ['required', 'string', 'max:50', Rule::unique('dies', 'die_number')->ignore($die?->id)],
            'customer' => ['nullable', 'string', 'max:100'],
            'product_name' => ['nullable', 'string', 'max:150'],
            'product_number' => ['nullable', 'string', 'max:100'],
            'std_shot' => ['required', 'integer', 'min:1', 'max:100000000'],
            'tolerance_percent' => ['required', 'integer', 'min:0', 'max:50'],
            'after_shot' => ['nullable', 'integer', 'min:0', 'max:4000000000'],
            'running_shot' => ['required', 'integer', 'min:0', 'max:4000000000'],
            'location' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'die_number.unique' => 'Die :input sudah terdaftar.',
        ], [
            'die_number' => 'die no.', 'std_shot' => 'Std Shot', 'tolerance_percent' => 'toleransi',
            'after_shot' => 'shot After', 'running_shot' => 'shot Running',
        ]);

        $data += ['customer' => null, 'product_name' => null, 'product_number' => null, 'after_shot' => null, 'location' => null, 'notes' => null];

        if ($data['after_shot'] !== null && $data['running_shot'] < $data['after_shot']) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'running_shot' => 'Shot Running tidak boleh lebih kecil dari shot After.',
            ]);
        }
        $data['die_number'] = trim($data['die_number']);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
