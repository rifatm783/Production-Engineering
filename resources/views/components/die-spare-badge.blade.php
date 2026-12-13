@props(['die'])
@php $cls = ['ready' => 'safe', 'missing' => 'empty', 'none' => 'insufficient'][$die->spareStatus()]; @endphp
<span {{ $attributes->merge(['class' => 'badge-st st-'.$cls]) }}>{{ $die->spareLabel() }}</span>
