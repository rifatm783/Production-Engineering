@props(['procurement' => null])
@if ($procurement)
    <span {{ $attributes->merge(['class' => 'badge-st pr-'.$procurement->status]) }}>{{ $procurement->statusLabel() }}</span>
@else
    <span {{ $attributes->merge(['class' => 'badge-st pr-none']) }}>{{ \App\Models\Procurement::NONE_LABEL }}</span>
@endif
