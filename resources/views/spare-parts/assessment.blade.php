@extends('layouts.app')
@section('title', 'Criticality Assessment '.$part->unique_code)
@use('App\Models\CriticalityAssessment')
@use('App\Support\Format')

@section('content')
<div class="page-head">
    <div>
        <div class="crumb"><a href="{{ route('spare-parts.index') }}">Master Spare Part</a> / <a href="{{ route('spare-parts.show', $part) }}">{{ $part->unique_code }}</a> / Criticality Assessment</div>
        <h1>Criticality Assessment · {{ $part->unique_code }}</h1>
        <p class="page-sub">{{ $part->part_name }}. Beri skor 1–5 untuk setiap parameter (5 = paling kritis). Total skor menentukan Criticality Level.</p>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <form class="card" method="POST" action="{{ route('assessments.store', $part) }}" novalidate>
            @csrf
            <div class="card-header"><h2>Penilaian</h2><span class="text-muted" style="font-size:12.5px">Criticality saat ini: <x-crit-badge :value="$part->criticality" /></span></div>
            <div class="table-responsive">
                <table class="table assess-table">
                    <thead><tr><th>Parameter</th>@for ($s = 1; $s <= 5; $s++)<th class="text-center">{{ $s }}</th>@endfor</tr></thead>
                    <tbody>
                    @foreach (CriticalityAssessment::PARAMETERS as $key => [$label, $low, $high])
                        @php $val = (int) old($key, $latest?->{$key}); @endphp
                        <tr>
                            <td class="name-wrap"><b>{{ $label }}</b><div class="text-muted" style="font-size:12px">{{ $low }} · {{ $high }}</div>
                                @error($key)<div class="text-danger" style="font-size:12px">{{ $message }}</div>@enderror</td>
                            @for ($s = 1; $s <= 5; $s++)
                                <td class="text-center"><input class="form-check-input" type="radio" name="{{ $key }}" value="{{ $s }}" aria-label="{{ $label }} skor {{ $s }}" @checked($val === $s) required data-score></td>
                            @endfor
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-body border-top">
                <label class="form-label" for="notes">Catatan penilaian</label>
                <textarea class="form-control @error('notes') is-invalid @enderror" id="notes" name="notes" rows="2" maxlength="500" placeholder="Opsional, mis. dasar penilaian">{{ old('notes') }}</textarea>
                @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>Total skor: <b data-total>—</b> / 25 → Criticality <b data-class>—</b></div>
                <div class="d-flex gap-2">
                    <a class="btn btn-outline-secondary" href="{{ route('spare-parts.show', $part) }}">Batal</a>
                    <button class="btn btn-primary" type="submit">Simpan penilaian</button>
                </div>
            </div>
        </form>
    </div>
    <div class="col-lg-4">
        <aside class="card mb-3">
            <div class="card-header"><h2>Klasifikasi</h2></div>
            <div class="card-body" style="font-size:13px">
                <dl class="kv">
                    <dt><x-crit-badge value="A" /></dt><dd>Skor {{ CriticalityAssessment::THRESHOLD_A }}–25 · {{ \App\Models\SparePart::CRITICALITY_DESCRIPTIONS['A'] }}</dd>
                    <dt><x-crit-badge value="B" /></dt><dd>Skor {{ CriticalityAssessment::THRESHOLD_B }}–{{ CriticalityAssessment::THRESHOLD_A - 1 }} · {{ \App\Models\SparePart::CRITICALITY_DESCRIPTIONS['B'] }}</dd>
                    <dt><x-crit-badge value="C" /></dt><dd>Skor 5–{{ CriticalityAssessment::THRESHOLD_B - 1 }} · {{ \App\Models\SparePart::CRITICALITY_DESCRIPTIONS['C'] }}</dd>
                </dl>
            </div>
        </aside>
        <aside class="card">
            <div class="card-header"><h2>Riwayat penilaian</h2></div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Tanggal</th><th class="num">Skor</th><th>Kelas</th><th>Oleh</th></tr></thead>
                    <tbody>
                    @forelse ($history as $h)
                        <tr><td>{{ Format::date($h->created_at) }}</td><td class="num">{{ $h->total_score }}</td><td><x-crit-badge :value="$h->criticality" /></td><td>{{ $h->user?->name ?? '—' }}</td></tr>
                    @empty
                        <tr class="empty-row"><td colspan="4">Belum pernah dinilai.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </aside>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const inputs = document.querySelectorAll('[data-score]');
    const names = [...new Set([...inputs].map(i => i.name))];
    function update() {
        let total = 0, filled = 0;
        names.forEach(n => { const c = document.querySelector('input[name="' + n + '"]:checked'); if (c) { total += +c.value; filled++; } });
        document.querySelector('[data-total]').textContent = filled ? total + (filled < names.length ? ' (belum lengkap)' : '') : '—';
        document.querySelector('[data-class]').textContent = filled === names.length
            ? (total >= {{ CriticalityAssessment::THRESHOLD_A }} ? 'A' : total >= {{ CriticalityAssessment::THRESHOLD_B }} ? 'B' : 'C') : '—';
    }
    inputs.forEach(i => i.addEventListener('change', update));
    update();
})();
</script>
@endpush
