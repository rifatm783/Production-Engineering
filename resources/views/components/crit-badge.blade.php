@props(['value'])
@if ($value && isset(\App\Models\SparePart::CRITICALITY_LABELS[$value]))
    <span {{ $attributes->merge(['class' => 'badge-st crit-'.mb_strtolower($value), 'title' => 'Criticality '.$value.': '.\App\Models\SparePart::CRITICALITY_DESCRIPTIONS[$value]]) }}>{{ $value }}</span>
@else
    <span class="text-muted" title="Criticality belum ditentukan">—</span>
@endif
