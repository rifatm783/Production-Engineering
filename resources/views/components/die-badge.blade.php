@props(['die'])
@php $st = $die->status(); @endphp
<span {{ $attributes->merge(['class' => 'badge-st st-'.\App\Models\DieMaster::STATUS_CLASS[$st]]) }}>{{ \App\Models\DieMaster::STATUS_LABELS[$st] }}</span>
