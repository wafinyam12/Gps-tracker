<div class="dashboard-pagination">
    <span>
        Menampilkan {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }}
        dari {{ number_format($paginator->total(), 0, ',', '.') }} {{ $label }}
    </span>
    @if ($paginator->hasPages())
        {{ $paginator->links('crm.pagination') }}
    @endif
</div>
