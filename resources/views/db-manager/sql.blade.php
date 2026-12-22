@extends('layouts.dashboard')

@section('content')
    <div class="space-y-6">
        @include('db-manager.partials.header')

        <div class="flex flex-col gap-6 lg:flex-row lg:items-start">
            @include('db-manager.partials.tables')

            <div class="min-w-0 flex-1 space-y-4">
                <form method="POST" action="{{ route('dev.db-manager.sql.run') }}" data-sql-form class="space-y-4 rounded-xl border border-gray-800 bg-gray-900 p-4">
                    @csrf

                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label for="sql_query" class="text-sm font-bold text-white">SQL Console</label>
                        <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                            <span class="text-gray-500">Quick:</span>
                            <button type="button" data-sql-preset="SELECT name, sql FROM sqlite_master WHERE type = 'table' ORDER BY name;" class="rounded border border-gray-700 bg-gray-950 px-2 py-0.5 font-mono text-gray-300 hover:border-amber-500 hover:text-amber-300">Tables</button>
                            <button type="button" data-sql-preset="SELECT id, name, email, is_admin, is_developer FROM users;" class="rounded border border-gray-700 bg-gray-950 px-2 py-0.5 font-mono text-gray-300 hover:border-amber-500 hover:text-amber-300">Users</button>
                            <button type="button" data-sql-preset="SELECT * FROM migrations ORDER BY id DESC LIMIT 20;" class="rounded border border-gray-700 bg-gray-950 px-2 py-0.5 font-mono text-gray-300 hover:border-amber-500 hover:text-amber-300">Migrations</button>
                            <button type="button" data-sql-preset="PRAGMA database_list;" class="rounded border border-gray-700 bg-gray-950 px-2 py-0.5 font-mono text-gray-300 hover:border-amber-500 hover:text-amber-300">DB List</button>
                        </div>
                    </div>

                    <textarea id="sql_query" name="query" rows="7" placeholder="SELECT * FROM users LIMIT 25;"
                        class="custom-scrollbar w-full rounded-lg border border-gray-700 bg-gray-950 p-3 font-mono text-xs leading-relaxed text-amber-100 placeholder-gray-600 focus:border-amber-500 focus:outline-none">{{ old('query', $query) }}</textarea>

                    @error('query')
                        <p class="text-xs text-red-400">{{ $message }}</p>
                    @enderror

                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <label class="inline-flex items-center gap-2 text-xs text-gray-300">
                            <input type="checkbox" name="allow_write" value="1" @checked(old('allow_write', $allowWrite))
                                class="rounded border-gray-600 bg-gray-950 text-amber-500 focus:ring-amber-500">
                            <span>Allow write queries (<span class="font-mono text-amber-300">INSERT / UPDATE / DELETE / DDL</span> — auto-backs up &amp; runs in a transaction)</span>
                        </label>

                        <div class="flex items-center gap-2">
                            <button type="submit" class="rounded-lg bg-amber-500 px-4 py-2 text-xs font-bold text-gray-950 hover:bg-amber-400">
                                <i class="fas fa-play mr-1.5"></i>Run SQL
                            </button>
                        </div>
                    </div>
                </form>

                @if ($sqlError)
                    <div role="alert" class="rounded-xl border border-red-900 bg-red-950/40 p-4 font-mono text-xs text-red-300">
                        <div class="mb-1 font-sans text-xs font-bold text-red-200">SQL Error</div>
                        {{ $sqlError }}
                    </div>
                @endif

                @if ($result !== null)
                    @if ($result['is_read_only'])
                        <div class="overflow-hidden rounded-xl border border-gray-800 bg-gray-900">
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-800 px-4 py-3">
                                <div class="text-xs text-gray-300">
                                    Returned <span class="font-mono font-bold text-white">{{ count($result['rows']) }}</span> row(s)
                                    in <span class="font-mono text-gray-400">{{ $result['duration_ms'] }} ms</span>
                                </div>
                                <form method="POST" action="{{ route('dev.db-manager.sql.export') }}">
                                    @csrf
                                    <input type="hidden" name="query" value="{{ $query }}">
                                    <button type="submit" class="rounded border border-gray-700 bg-gray-950 px-2.5 py-1 text-[11px] font-semibold text-gray-200 hover:bg-gray-800 hover:text-white">
                                        <i class="fas fa-file-csv mr-1"></i>Export CSV
                                    </button>
                                </form>
                            </div>

                            <div class="custom-scrollbar overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-800 text-left text-xs">
                                    <thead class="bg-gray-950/60 text-gray-400">
                                        <tr>
                                            @foreach ($result['columns'] as $column)
                                                <th class="whitespace-nowrap px-3 py-2 font-mono font-semibold">{{ $column }}</th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-800/70 font-mono text-[11px] text-gray-200">
                                        @forelse ($result['rows'] as $row)
                                            <tr class="hover:bg-gray-800/40">
                                                @foreach ($result['columns'] as $colIndex => $column)
                                                    @php $cell = $row[$colIndex] ?? null; @endphp
                                                    <td class="max-w-sm whitespace-nowrap px-3 py-2">
                                                        @if ($cell === null)
                                                            <span class="rounded bg-gray-800 px-1.5 py-0.5 text-[10px] italic text-gray-400">NULL</span>
                                                        @else
                                                            <span class="block truncate" title="{{ (string) $cell }}">{{ \Illuminate\Support\Str::limit((string) $cell, 120) }}</span>
                                                        @endif
                                                    </td>
                                                @endforeach
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="{{ max(1, count($result['columns'])) }}" class="px-4 py-6 text-center font-sans text-xs italic text-gray-500">
                                                    Query returned 0 rows.
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @else
                        <div role="status" class="rounded-xl border border-emerald-800 bg-emerald-950/40 p-4 text-xs text-emerald-200">
                            <div class="font-bold">Write query executed successfully.</div>
                            <div class="mt-1 font-mono text-[11px] text-emerald-300">
                                Affected rows: {{ $result['affected_rows'] }} · Duration: {{ $result['duration_ms'] }} ms
                                @if ($result['backup'])
                                    · Backup: {{ $result['backup'] }}
                                @endif
                            </div>
                        </div>
                    @endif
                @endif
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    (() => {
        const textarea = document.getElementById('sql_query');
        const form = document.querySelector('[data-sql-form]');
        const allowWrite = form?.querySelector('input[name="allow_write"]');
        if (!textarea || !form) {
            return;
        }
        document.querySelectorAll('[data-sql-preset]').forEach((button) => {
            button.addEventListener('click', () => {
                textarea.value = button.getAttribute('data-sql-preset') || '';
                textarea.focus();
            });
        });
        form.addEventListener('submit', (event) => {
            if (allowWrite instanceof HTMLInputElement && allowWrite.checked) {
                if (!window.confirm('Run this SQL with write queries enabled? A backup snapshot will be created before any write executes.')) {
                    event.preventDefault();
                }
            }
        });
        textarea.addEventListener('keydown', (event) => {
            if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') {
                event.preventDefault();
                form.requestSubmit();
            }
        });
    })();
</script>
@endpush
