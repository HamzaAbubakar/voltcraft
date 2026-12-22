@extends('layouts.dashboard')

@section('content')
    <div class="space-y-6">
        @include('db-manager.partials.header')

        <div class="flex flex-col gap-6 lg:flex-row lg:items-start">
            @include('db-manager.partials.tables')

            <div class="min-w-0 flex-1 space-y-4">
                <div class="flex flex-col gap-3 rounded-xl border border-gray-800 bg-gray-900 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <h3 class="truncate font-mono text-base font-bold text-white">{{ $activeTable }} <span class="text-xs font-normal text-gray-400">Structure</span></h3>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('dev.db-manager.tables.browse', $activeTable) }}" class="rounded-lg border border-gray-700 bg-gray-950 px-3 py-1.5 text-xs font-semibold text-gray-300 hover:bg-gray-800 hover:text-white">
                            <i class="fas fa-table mr-1"></i>Browse
                        </a>
                        <a href="{{ route('dev.db-manager.tables.structure', $activeTable) }}" class="rounded-lg border border-amber-500 bg-amber-500/10 px-3 py-1.5 text-xs font-semibold text-amber-300">
                            <i class="fas fa-sitemap mr-1"></i>Structure
                        </a>
                        <a href="{{ route('dev.db-manager.rows.create', $activeTable) }}" class="rounded-lg bg-amber-500 px-3 py-1.5 text-xs font-bold text-gray-950 hover:bg-amber-400">
                            <i class="fas fa-plus mr-1"></i>Insert Row
                        </a>
                    </div>
                </div>

                <div class="rounded-xl border border-gray-800 bg-gray-900 p-4">
                    <h4 class="mb-3 text-sm font-bold text-white">Columns</h4>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-800 text-left text-xs">
                            <thead class="text-gray-400">
                                <tr>
                                    <th class="py-2 pr-4 font-semibold">#</th>
                                    <th class="py-2 pr-4 font-semibold">Name</th>
                                    <th class="py-2 pr-4 font-semibold">Type</th>
                                    <th class="py-2 pr-4 font-semibold">Nullable</th>
                                    <th class="py-2 pr-4 font-semibold">Default</th>
                                    <th class="py-2 font-semibold">PK</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-800/70 font-mono text-[11px] text-gray-200">
                                @foreach ($columns as $column)
                                    <tr>
                                        <td class="py-2 pr-4 text-gray-500">{{ $column['cid'] }}</td>
                                        <td class="py-2 pr-4 font-semibold text-white">{{ $column['name'] }}</td>
                                        <td class="py-2 pr-4 text-amber-300">{{ $column['type'] !== '' ? $column['type'] : 'ANY' }}</td>
                                        <td class="py-2 pr-4">{{ $column['notnull'] ? 'NO' : 'YES' }}</td>
                                        <td class="py-2 pr-4 text-gray-400">{{ $column['dflt_value'] ?? '—' }}</td>
                                        <td class="py-2">{{ $column['pk'] > 0 ? $column['pk'] : '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="rounded-xl border border-gray-800 bg-gray-900 p-4">
                    <h4 class="mb-3 text-sm font-bold text-white">Indexes</h4>
                    @if (count($indexes) > 0)
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-800 text-left text-xs">
                                <thead class="text-gray-400">
                                    <tr>
                                        <th class="py-2 pr-4 font-semibold">Name</th>
                                        <th class="py-2 pr-4 font-semibold">Columns</th>
                                        <th class="py-2 pr-4 font-semibold">Unique</th>
                                        <th class="py-2 font-semibold">Origin</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-800/70 font-mono text-[11px] text-gray-200">
                                    @foreach ($indexes as $index)
                                        <tr>
                                            <td class="py-2 pr-4 text-white">{{ $index['name'] }}</td>
                                            <td class="py-2 pr-4 text-gray-300">{{ implode(', ', $index['columns']) }}</td>
                                            <td class="py-2 pr-4">{{ $index['unique'] ? 'YES' : 'NO' }}</td>
                                            <td class="py-2 text-gray-400">{{ $index['origin'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="text-xs italic text-gray-500">No indexes defined.</p>
                    @endif
                </div>

                <div class="rounded-xl border border-gray-800 bg-gray-900 p-4">
                    <h4 class="mb-3 text-sm font-bold text-white">Foreign Keys</h4>
                    @if (count($foreignKeys) > 0)
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-800 text-left text-xs">
                                <thead class="text-gray-400">
                                    <tr>
                                        <th class="py-2 pr-4 font-semibold">Column</th>
                                        <th class="py-2 pr-4 font-semibold">References</th>
                                        <th class="py-2 pr-4 font-semibold">On Update</th>
                                        <th class="py-2 font-semibold">On Delete</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-800/70 font-mono text-[11px] text-gray-200">
                                    @foreach ($foreignKeys as $fk)
                                        <tr>
                                            <td class="py-2 pr-4 text-white">{{ $fk['from'] }}</td>
                                            <td class="py-2 pr-4 text-amber-300">{{ $fk['table'] }}.{{ $fk['to'] }}</td>
                                            <td class="py-2 pr-4 text-gray-400">{{ $fk['on_update'] }}</td>
                                            <td class="py-2 text-gray-400">{{ $fk['on_delete'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="text-xs italic text-gray-500">No foreign keys defined.</p>
                    @endif
                </div>

                @if ($createSql)
                    <div class="rounded-xl border border-gray-800 bg-gray-900 p-4">
                        <h4 class="mb-2 text-sm font-bold text-white">CREATE TABLE SQL</h4>
                        <pre class="custom-scrollbar overflow-x-auto rounded-lg border border-gray-800 bg-gray-950 p-3 font-mono text-xs text-gray-300">{{ $createSql }}</pre>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
