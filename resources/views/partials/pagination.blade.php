@if ($paginator->hasPages())
    <nav class="pages" aria-label="Страницы журнала">
        <button type="button" class="link" wire:click="previousPage('{{ $paginator->getPageName() }}')" @disabled($paginator->onFirstPage())>Новее</button>
        <span>{{ $paginator->currentPage() }} из {{ $paginator->lastPage() }}</span>
        <button type="button" class="link" wire:click="nextPage('{{ $paginator->getPageName() }}')" @disabled(! $paginator->hasMorePages())>Старее</button>
    </nav>
@endif
