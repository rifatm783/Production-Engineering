@props(['value'])
@if ($value && isset(\App\Models\SparePart::CRITICALITY_LABELS[$value]))
    <span {{ $attributes->merge(['class' => 'badge-st crit-'.$value]) }}>{{ \App\Models\SparePart::CRITICALITY_LABELS[$value] }}</span>
@else
    <span class="text-muted" title="Tingkat kritis belum ditentukan">—</span>
@endif
