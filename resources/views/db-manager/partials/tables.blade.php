<aside class="w-full shrink-0 rounded-xl border border-gray-800 bg-gray-900 p-3 lg:w-64">
    <div class="mb-2 flex items-center justify-between px-1">
        <span class="text-xs font-semibold uppercase tracking-wider text-gray-400">Tables</span>
        <span class="font-mono text-[10px] text-gray-500">{{ count($tables) }}</span>
    </div>

    <div class="mb-2">
        <input type="search" data-table-filter placeholder="Filter tables..."
            class="w-full rounded-lg border border-gray-700 bg-gray-950 px-2.5 py-1.5 text-xs text-gray-200 placeholder-gray-500 focus:border-amber-500 focus:outline-none">
    </div>

    <nav class="custom-scrollbar max-h-[60vh] space-y-1 overflow-y-auto pr-1" aria-label="Database tables">
        @forelse ($tables as $tableItem)
            <a href="{{ route('dev.db-manager.tables.browse', $tableItem['name']) }}"
               data-table-name="{{ strtolower($tableItem['name']) }}"
               class="flex items-center justify-between rounded-lg px-2.5 py-2 text-xs transition-colors {{ ($activeTable ?? null) === $tableItem['name'] ? 'bg-amber-500 font-semibold text-gray-950' : 'text-gray-300 hover:bg-gray-800 hover:text-white' }}">
                <span class="flex min-w-0 items-center gap-1.5">
                    <i class="fas fa-table shrink-0 text-[10px] {{ ($activeTable ?? null) === $tableItem['name'] ? 'text-gray-950/70' : 'text-gray-500' }}"></i>
                    <span class="truncate font-mono">{{ $tableItem['name'] }}</span>
                </span>
                <span class="ml-2 shrink-0 rounded px-1.5 py-0.5 font-mono text-[10px] {{ ($activeTable ?? null) === $tableItem['name'] ? 'bg-gray-950/15 text-gray-950' : 'bg-gray-800 text-gray-400' }}">
                    {{ number_format($tableItem['row_count']) }}
                </span>
            </a>
        @empty
            <p class="px-2 py-3 text-xs italic text-gray-500">No tables found.</p>
        @endforelse
    </nav>
</aside>

@push('scripts')
<script>
    (() => {
        const input = document.querySelector('[data-table-filter]');
        if (!input || input.dataset.bound) {
            return;
        }
        input.dataset.bound = '1';
        input.addEventListener('input', () => {
            const query = input.value.trim().toLowerCase();
            document.querySelectorAll('[data-table-name]').forEach((item) => {
                const name = item.getAttribute('data-table-name') || '';
                item.classList.toggle('hidden', query !== '' && !name.includes(query));
            });
        });
    })();
</script>
@endpush
