<div class="flex flex-col gap-4 border-b border-gray-800 pb-4 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <div class="flex items-center gap-2">
            <h2 class="text-xl font-bold text-white">SQLite Database Manager</h2>
            <span class="rounded-full border border-amber-500/30 bg-amber-500/10 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-amber-300">Developer Only</span>
        </div>
        <p class="mt-0.5 text-xs text-gray-400">Browse, edit, and query the SQLite database. Write operations automatically snapshot a backup first.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('dev.db-manager.index') }}" class="inline-flex items-center rounded-lg border px-3 py-2 text-xs font-semibold transition-colors {{ request()->routeIs('dev.db-manager.index') ? 'border-amber-500 bg-amber-500/10 text-amber-300' : 'border-gray-700 bg-gray-900 text-gray-300 hover:bg-gray-800 hover:text-white' }}">
            <i class="fas fa-database mr-1.5"></i>Overview
        </a>
        <a href="{{ route('dev.db-manager.sql') }}" class="inline-flex items-center rounded-lg border px-3 py-2 text-xs font-semibold transition-colors {{ request()->routeIs('dev.db-manager.sql*') ? 'border-amber-500 bg-amber-500/10 text-amber-300' : 'border-gray-700 bg-gray-900 text-gray-300 hover:bg-gray-800 hover:text-white' }}">
            <i class="fas fa-terminal mr-1.5"></i>SQL Console
        </a>
        <form method="POST" action="{{ route('dev.db-manager.backups.store') }}" class="inline">
            @csrf
            <button type="submit" class="inline-flex items-center rounded-lg bg-amber-500 px-3 py-2 text-xs font-bold text-gray-950 transition-colors hover:bg-amber-400">
                <i class="fas fa-save mr-1.5"></i>Backup Now
            </button>
        </form>
    </div>
</div>

@if (session('success'))
    <div role="status" class="rounded-lg border border-emerald-800 bg-emerald-950/40 px-4 py-3 text-sm text-emerald-300">{{ session('success') }}</div>
@endif
@if (session('error'))
    <div role="alert" class="rounded-lg border border-red-900 bg-red-950/40 px-4 py-3 text-sm text-red-300">{{ session('error') }}</div>
@endif

@push('scripts')
<script>
    (() => {
        if (window.__dbmConfirmBound) {
            return;
        }
        window.__dbmConfirmBound = true;
        document.addEventListener('submit', (event) => {
            const form = event.target;
            if (!(form instanceof HTMLFormElement)) {
                return;
            }
            const message = form.getAttribute('data-confirm');
            if (message && !window.confirm(message)) {
                event.preventDefault();
            }
        });
    })();
</script>
@endpush
