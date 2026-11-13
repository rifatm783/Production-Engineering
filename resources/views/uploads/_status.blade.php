@php $cls = ['preview' => 'pending', 'applied' => 'approved', 'rejected' => 'rejected', 'cancelled' => 'cancelled', 'archived' => 'in'][$f->status] ?? 'inactive'; @endphp
<span class="badge-st st-{{ $cls }}">{{ $f->statusLabel() }}</span>
