@extends('layouts.dashboard')

@section('content')
    <div class="space-y-6">
        @include('db-manager.partials.header')

        <div class="flex flex-col gap-6 lg:flex-row lg:items-start">
            @include('db-manager.partials.tables')

            <div class="min-w-0 flex-1 space-y-4">
                <div class="flex flex-col gap-3 rounded-xl border border-gray-800 bg-gray-900 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h3 class="font-mono text-base font-bold text-white">Edit Row in {{ $activeTable }}</h3>
                        <p class="mt-0.5 font-mono text-xs text-gray-400">
                            Key:
                            @foreach ($rowKey as $keyCol => $keyVal)
                                <span class="text-amber-300">{{ $keyCol }}</span>={{ $keyVal }}@if (!$loop->last), @endif
                            @endforeach
                        </p>
                    </div>
                    <a href="{{ route('dev.db-manager.tables.browse', $activeTable) }}" class="rounded-lg border border-gray-700 bg-gray-950 px-3 py-1.5 text-xs font-semibold text-gray-300 hover:bg-gray-800 hover:text-white">
                        Back to Browse
                    </a>
                </div>

                @if ($isSystemTable)
                    <div role="alert" class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-2.5 text-xs text-amber-200">
                        <i class="fas fa-exclamation-triangle mr-1.5"></i>
                        <strong>System table:</strong> Double-check changes to <span class="font-mono">{{ $activeTable }}</span>. Password columns store bcrypt hashes — only check "Hash with bcrypt" if entering a new plaintext password.
                    </div>
                @endif

                <form method="POST" action="{{ route('dev.db-manager.rows.update', $activeTable) }}" class="space-y-4 rounded-xl border border-gray-800 bg-gray-900 p-4 sm:p-6">
                    @csrf
                    @method('PUT')

                    @foreach ($rowKey as $keyCol => $keyVal)
                        <input type="hidden" name="key[{{ $keyCol }}]" value="{{ $keyVal }}">
                    @endforeach

                    @foreach ($columns as $column)
                        @php
                            $colName = $column['name'];
                            $currentValue = $row[$colName] ?? null;
                            $isNullable = ! $column['notnull'];
                            $isLongValue = is_string($currentValue) && (strlen($currentValue) > 100 || str_contains($currentValue, "\n"));
                            $isTextArea = $isLongValue || str_contains(strtoupper($column['type']), 'TEXT') || str_contains(strtoupper($column['type']), 'JSON');
                            $oldVal = old("values.{$colName}", $currentValue === null ? '' : (string) $currentValue);
                            $oldNull = session()->hasOldInput()
                                ? in_array($colName, (array) old('null_fields', []), true)
                                : $currentValue === null;
                            $oldHash = in_array($colName, (array) old('hash_fields', []), true);
                        @endphp
                        <div class="rounded-lg border border-gray-800 bg-gray-950/60 p-3">
                            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                                <label for="col_{{ $colName }}" class="flex items-center gap-2 font-mono text-xs font-semibold text-white">
                                    <span>{{ $colName }}</span>
                                    <span class="rounded bg-gray-800 px-1.5 py-0.5 text-[10px] font-normal text-amber-300">{{ $column['type'] !== '' ? $column['type'] : 'ANY' }}</span>
                                    @if ($column['pk'] > 0)
                                        <span class="rounded bg-amber-500/20 px-1.5 py-0.5 text-[10px] text-amber-300">PK</span>
                                    @endif
                                    @if ($column['notnull'])
                                        <span class="text-[10px] font-normal text-red-400">NOT NULL</span>
                                    @endif
                                </label>
                                <div class="flex flex-wrap items-center gap-3 text-[11px] text-gray-300">
                                    @if ($column['is_password_like'])
                                        <label class="inline-flex items-center gap-1.5 text-amber-300">
                                            <input type="checkbox" name="hash_fields[]" value="{{ $colName }}" @checked($oldHash) class="rounded border-gray-600 bg-gray-900 text-amber-500 focus:ring-amber-500">
                                            <span>Hash with bcrypt</span>
                                        </label>
                                    @endif
                                    @if ($isNullable)
                                        <label class="inline-flex items-center gap-1.5 text-gray-400">
                                            <input type="checkbox" name="null_fields[]" value="{{ $colName }}" @checked($oldNull) class="rounded border-gray-600 bg-gray-900 text-amber-500 focus:ring-amber-500">
                                            <span>Set NULL</span>
                                        </label>
                                    @endif
                                </div>
                            </div>

                            @if ($isTextArea)
                                <textarea id="col_{{ $colName }}" name="values[{{ $colName }}]" rows="4"
                                    class="w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 font-mono text-xs text-gray-100 focus:border-amber-500 focus:outline-none">{{ $oldVal }}</textarea>
                            @else
                                <input id="col_{{ $colName }}" type="text" name="values[{{ $colName }}]" value="{{ $oldVal }}"
                                    class="w-full rounded-lg border border-gray-700 bg-gray-900 px-3 py-2 font-mono text-xs text-gray-100 focus:border-amber-500 focus:outline-none">
                            @endif
                        </div>
                    @endforeach

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <a href="{{ route('dev.db-manager.tables.browse', $activeTable) }}" class="rounded-lg border border-gray-700 bg-gray-950 px-4 py-2 text-xs font-semibold text-gray-300 hover:bg-gray-800">Cancel</a>
                        <button type="submit" class="rounded-lg bg-amber-500 px-4 py-2 text-xs font-bold text-gray-950 hover:bg-amber-400">
                            <i class="fas fa-save mr-1.5"></i>Save Changes
                        </button>
                    </div>
                </form>

                <div class="flex items-center justify-between rounded-xl border border-red-900/50 bg-red-950/20 px-4 py-3">
                    <div class="text-xs text-red-300">Delete this row permanently (a backup snapshot is taken first).</div>
                    <form method="POST" action="{{ route('dev.db-manager.rows.destroy', $activeTable) }}"
                          onsubmit="return confirm('Permanently delete this row from {{ $activeTable }}?');">
                        @csrf
                        @method('DELETE')
                        @foreach ($rowKey as $keyCol => $keyVal)
                            <input type="hidden" name="key[{{ $keyCol }}]" value="{{ $keyVal }}">
                        @endforeach
                        <button type="submit" class="rounded-lg border border-red-800 bg-red-900/50 px-3 py-1.5 text-xs font-semibold text-red-200 hover:bg-red-800">
                            <i class="fas fa-trash mr-1"></i>Delete Row
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
