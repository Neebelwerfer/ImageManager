{{-- Shared paging bar for every Livewire-paged page: "Previous  Page 2 of 5  Next", centered, hidden when there is one page. Use: ->links('pagination.pages') --}}
@if ($paginator->hasPages())
    @php($buttonClasses = 'h-8 px-3 text-sm border rounded whitespace-nowrap bg-gray-700 dark:bg-slate-700 hover:bg-gray-400 hover:dark:bg-gray-500')
    <nav role="navigation" aria-label="Pagination" class="flex items-center justify-center gap-3 py-2" data-testid="pagination">
        @if ($paginator->onFirstPage())
            <span class="{{ $buttonClasses }} inline-flex items-center opacity-40 cursor-default" aria-disabled="true">&lsaquo; Previous</span>
        @else
            <button type="button" class="{{ $buttonClasses }}" data-testid="pagination-previous" wire:click="previousPage('{{ $paginator->getPageName() }}')" wire:loading.attr="disabled">&lsaquo; Previous</button>
        @endif

        <span class="text-sm" data-testid="pagination-status">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>

        @if ($paginator->hasMorePages())
            <button type="button" class="{{ $buttonClasses }}" data-testid="pagination-next" wire:click="nextPage('{{ $paginator->getPageName() }}')" wire:loading.attr="disabled">Next &rsaquo;</button>
        @else
            <span class="{{ $buttonClasses }} inline-flex items-center opacity-40 cursor-default" aria-disabled="true">Next &rsaquo;</span>
        @endif
    </nav>
@endif
