@props(['status'])
@php $s = $status ?: \App\Models\InventoryParameter::REVIEW_INCOMPLETE; @endphp
<span {{ $attributes->merge(['class' => 'badge-st rv-'.$s]) }}>{{ \App\Models\InventoryParameter::REVIEW_LABELS[$s] ?? $s }}</span>
