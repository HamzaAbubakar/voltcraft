@extends('layouts.dashboard')

@section('content')
    <div class="space-y-6">
        @include('db-manager.partials.header')

        <div class="flex flex-col gap-6 lg:flex-row lg:items-start">
            @include('db-manager.partials.tables')

            <div class="min-w-0 flex-1 space-y-6">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-xl border border-gray-800 bg-gray-900 p-4">
                        <div class="text-xs text-gray-400">Tables</div>
                        <div class="mt-1 font-mono text-2xl font-bold text-white">{{ $dbInfo['table_count'] }}</div>
                    </div>
                    <div class="rounded-xl border border-gray-800 bg-gray-900 p-4">
                        <div class="text-xs text-gray-400">Database Size</div>
                        <div class="mt-1 font-mono text-2xl font-bold text-white">{{ $dbInfo['size_formatted'] }}</div>
                    </div>
                    <div class="rounded-xl border border-gray-800 bg-gray-900 p-4">
                        <div class="text-xs text-gray-400">SQLite Version</div>
                        <div class="mt-1 font-mono text-2xl font-bold text-white">{{ $dbInfo['sqlite_version'] }}</div>
                    </div>
                    <div class="rounded-xl border border-gray-800 bg-gray-900 p-4">
                        <div class="text-xs text-gray-400">Journal Mode</div>
                        <div class="mt-1 font-mono text-2xl font-bold uppercase text-white">{{ $dbInfo['journal_mode'] }}</div>
                    </div>
                </div>

                <div class="rounded-xl border border-gray-800 bg-gray-900 p-4">
                    <div class="text-xs font-semibold text-gray-300">Active SQLite File</div>
                    <div class="mt-1 break-all font-mono text-xs text-gray-400">{{ $dbInfo['path'] }}</div>
                    <p class="mt-2 text-xs text-gray-500">
                        Write audit log: <span class="font-mono text-gray-400">storage/logs/db-manager.log</span>
                    </p>
                </div>

                <div class="rounded-xl border border-gray-800 bg-gray-900 p-4">
                    <div class="mb-3 flex items-center justify-between">
                        <div>
                            <h3 class="text-sm font-bold text-white">Saved Backups</h3>
                            <p class="text-xs text-gray-400">Automatic pre-write snapshots keep the latest {{ $maxBackups }} DB-manager backups. Download-only.</p>
                        </div>
                    </div>

                    @if (count($backups) > 0)
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-800 text-left text-xs">
                                <thead class="text-gray-400">
                                    <tr>
                                        <th class="py-2 pr-4 font-semibold">Filename</th>
                                        <th class="py-2 pr-4 font-semibold">Size</th>
                                        <th class="py-2 pr-4 font-semibold">Created</th>
                                        <th class="py-2 text-right font-semibold">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-800/70 text-gray-300">
                                    @foreach ($backups as $backup)
                                        <tr>
                                            <td class="py-2.5 pr-4 font-mono text-[11px] text-gray-200">{{ $backup['filename'] }}</td>
                                            <td class="py-2.5 pr-4 font-mono">{{ $backup['size_formatted'] }}</td>
                                            <td class="py-2.5 pr-4 font-mono text-gray-400">{{ $backup['modified_at'] }}</td>
                                            <td class="py-2.5 text-right">
                                                <a href="{{ route('dev.db-manager.backups.download', $backup['filename']) }}" class="inline-flex items-center rounded border border-gray-700 bg-gray-800 px-2.5 py-1 text-[11px] font-semibold text-gray-200 hover:bg-gray-700 hover:text-white">
                                                    <i class="fas fa-download mr-1"></i>Download
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="text-xs italic text-gray-500">No backup files found yet. Click "Backup Now" or perform a write operation to create one.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
