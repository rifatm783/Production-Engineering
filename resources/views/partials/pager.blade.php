@if ($paginator->total() > 0)
    <div class="pager">
        <span>Menampilkan {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} dari {{ $paginator->total() }} {{ $label ?? 'data' }}</span>
        @if ($paginator->hasPages())
            {{ $paginator->onEachSide(1)->links('pagination::simple-bootstrap-5') }}
        @endif
    </div>
@endif
