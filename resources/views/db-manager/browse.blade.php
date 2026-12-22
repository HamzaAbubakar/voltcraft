@extends('layouts.dashboard')

@section('content')
    <div class="space-y-6">
        @include('db-manager.partials.header')

        <div class="flex flex-col gap-6 lg:flex-row lg:items-start">
            @include('db-manager.partials.tables')

            <div class="min-w-0 flex-1 space-y-4">
                <div class="flex flex-col gap-3 rounded-xl border border-gray-800 bg-gray-900 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="truncate font-mono text-base font-bold text-white">{{ $activeTable }}</h3>
                            <span class="rounded bg-gray-800 px-2 py-0.5 font-mono text-[11px] text-gray-300">{{ number_format($paginator->total()) }} rows</span>
                            @if ($uses_rowid)
                                <span class="rounded border border-gray-700 bg-gray-800 px-2 py-0.5 text-[10px] text-gray-300">rowid key</span>
                            @endif
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('dev.db-manager.tables.browse', $activeTable) }}" class="rounded-lg border border-amber-500 bg-amber-500/10 px-3 py-1.5 text-xs font-semibold text-amber-300">
                            <i class="fas fa-table mr-1"></i>Browse
                        </a>
                        <a href="{{ route('dev.db-manager.tables.structure', $activeTable) }}" class="rounded-lg border border-gray-700 bg-gray-950 px-3 py-1.5 text-xs font-semibold text-gray-300 hover:bg-gray-800 hover:text-white">
                            <i class="fas fa-sitemap mr-1"></i>Structure
                        </a>
                        <a href="{{ route('dev.db-manager.rows.create', $activeTable) }}" class="rounded-lg bg-amber-500 px-3 py-1.5 text-xs font-bold text-gray-950 hover:bg-amber-400">
                            <i class="fas fa-plus mr-1"></i>Insert Row
                        </a>
                        <a href="{{ route('dev.db-manager.tables.export', $activeTable) }}" class="rounded-lg border border-gray-700 bg-gray-950 px-3 py-1.5 text-xs font-semibold text-gray-300 hover:bg-gray-800 hover:text-white">
                            <i class="fas fa-file-csv mr-1"></i>CSV
                        </a>
                    </div>
                </div>

                @if ($isSystemTable)
                    <div role="alert" class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-2.5 text-xs text-amber-200">
                        <i class="fas fa-exclamation-triangle mr-1.5"></i>
                        <strong>System table:</strong> Editing or deleting rows in <span class="font-mono">{{ $activeTable }}</span> can affect logins, sessions, cache, or migration tracking.
                    </div>
                @endif

                <form method="GET" action="{{ route('dev.db-manager.tables.browse', $activeTable) }}" class="grid grid-cols-1 gap-2 rounded-xl border border-gray-800 bg-gray-900 p-3 sm:grid-cols-12">
                    <div class="sm:col-span-3">
                        <label for="filter_column" class="sr-only">Column</label>
                        <select id="filter_column" name="filter_column" class="w-full rounded-lg border border-gray-700 bg-gray-950 px-2.5 py-2 text-xs text-gray-200 focus:border-amber-500 focus:outline-none">
                            <option value="">Filter column...</option>
                            @foreach ($columns as $column)
                                <option value="{{ $column['name'] }}" @selected($filter_column === $column['name'])>{{ $column['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="filter_operator" class="sr-only">Operator</label>
                        <select id="filter_operator" name="filter_operator" class="w-full rounded-lg border border-gray-700 bg-gray-950 px-2.5 py-2 text-xs text-gray-200 focus:border-amber-500 focus:outline-none">
                            @foreach ($operators as $operator)
                                <option value="{{ $operator }}" @selected($filter_operator === $operator)>{{ $operator }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-3">
                        <label for="filter_value" class="sr-only">Value</label>
                        <input id="filter_value" type="text" name="filter_value" value="{{ $filter_value }}" placeholder="Value..."
                            class="w-full rounded-lg border border-gray-700 bg-gray-950 px-2.5 py-2 text-xs text-gray-200 placeholder-gray-500 focus:border-amber-500 focus:outline-none">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="per_page" class="sr-only">Rows per page</label>
                        <select id="per_page" name="per_page" class="w-full rounded-lg border border-gray-700 bg-gray-950 px-2.5 py-2 text-xs text-gray-200 focus:border-amber-500 focus:outline-none">
                            @foreach ($allowedPerPage as $option)
                                <option value="{{ $option }}" @selected($paginator->perPage() === $option)>{{ $option }} / page</option>
                            @endforeach
                        </select>
                    </div>
                    <input type="hidden" name="sort" value="{{ $sort }}">
                    <input type="hidden" name="dir" value="{{ $dir }}">
                    <div class="flex gap-2 sm:col-span-2">
                        <button type="submit" class="flex-1 rounded-lg bg-amber-500 px-3 py-2 text-xs font-bold text-gray-950 hover:bg-amber-400">Apply</button>
                        <a href="{{ route('dev.db-manager.tables.browse', $activeTable) }}" class="rounded-lg border border-gray-700 bg-gray-950 px-2.5 py-2 text-xs text-gray-300 hover:bg-gray-800" title="Reset filters">
                            <i class="fas fa-times"></i>
                        </a>
                    </div>
                </form>

                <div class="overflow-hidden rounded-xl border border-gray-800 bg-gray-900">
                    <div class="custom-scrollbar overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-800 text-left text-xs">
                            <thead class="bg-gray-950/60 text-gray-400">
                                <tr>
                                    <th class="whitespace-nowrap px-3 py-2.5 font-semibold">Actions</th>
                                    @foreach ($columns as $column)
                                        @php
                                            $colName = $column['name'];
                                            $nextDir = ($sort === $colName && $dir === 'asc') ? 'desc' : 'asc';
                                            $sortQuery = array_merge(request()->query(), ['sort' => $colName, 'dir' => $nextDir, 'page' => 1]);
                                        @endphp
                                        <th class="whitespace-nowrap px-3 py-2.5 font-semibold">
                                            <a href="{{ route('dev.db-manager.tables.browse', array_merge(['table' => $activeTable], $sortQuery)) }}" class="inline-flex items-center gap-1 hover:text-white">
                                                <span class="font-mono">{{ $colName }}</span>
                                                @if ($column['pk'] > 0)
                                                    <i class="fas fa-key text-[9px] text-amber-400" title="Primary key"></i>
                                                @endif
                                                @if ($sort === $colName)
                                                    <i class="fas fa-sort-{{ $dir === 'asc' ? 'up' : 'down' }} text-amber-400"></i>
                                                @endif
                                            </a>
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-800/70 text-gray-200">
                                @forelse ($paginator as $row)
                                    @php
                                        $rowKey = $sqliteManager->extractRowKey($row, $pk_columns);
                                    @endphp
                                    <tr class="hover:bg-gray-800/40">
                                        <td class="whitespace-nowrap px-3 py-2">
                                            <div class="flex items-center gap-2">
                                                <a href="{{ route('dev.db-manager.rows.edit', ['table' => $activeTable, 'key' => $rowKey]) }}"
                                                   class="rounded border border-gray-700 bg-gray-800 px-2 py-1 text-[11px] font-semibold text-gray-200 hover:border-amber-500 hover:text-amber-300" title="Edit row">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <form method="POST" action="{{ route('dev.db-manager.rows.destroy', $activeTable) }}"
                                                      onsubmit="return confirm('Delete this row from {{ $activeTable }}? A backup snapshot will be created first.');" class="inline">
                                                    @csrf
                                                    @method('DELETE')
                                                    @foreach ($rowKey as $keyCol => $keyVal)
                                                        <input type="hidden" name="key[{{ $keyCol }}]" value="{{ $keyVal }}">
                                                    @endforeach
                                                    <button type="submit" class="rounded border border-red-900/60 bg-red-950/40 px-2 py-1 text-[11px] text-red-400 hover:bg-red-900/50 hover:text-red-200" title="Delete row">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                        @foreach ($columns as $column)
                                            @php
                                                $value = $row[$column['name']] ?? null;
                                            @endphp
                                            <td class="max-w-xs whitespace-nowrap px-3 py-2 font-mono text-[11px]">
                                                @if ($value === null)
                                                    <span class="rounded bg-gray-800 px-1.5 py-0.5 text-[10px] italic text-gray-400">NULL</span>
                                                @else
                                                    @php
                                                        $display = (string) $value;
                                                    @endphp
                                                    <span class="block truncate" title="{{ $display }}">{{ \Illuminate\Support\Str::limit($display, 80) }}</span>
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ count($columns) + 1 }}" class="px-4 py-8 text-center text-xs italic text-gray-500">
                                            No rows match the current view.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                @if ($paginator->hasPages())
                    <div class="rounded-xl border border-gray-800 bg-gray-900 px-4 py-3">
                        {{ $paginator->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
