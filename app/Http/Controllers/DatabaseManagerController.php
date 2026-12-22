<?php

namespace App\Http\Controllers;

use App\Services\SqliteManagerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DatabaseManagerController extends Controller
{
    public function __construct(private readonly SqliteManagerService $sqliteManager) {}

    public function index(): View
    {
        return view('db-manager.index', [
            'tables' => $this->sqliteManager->listTables(),
            'dbInfo' => $this->sqliteManager->getDatabaseInfo(),
            'backups' => $this->sqliteManager->listBackups(),
            'activeTable' => null,
            'maxBackups' => (int) config('database_manager.max_backups', 10),
        ]);
    }

    public function browse(Request $request, string $table): View
    {
        $resolvedTable = $this->resolveTableOrFail($table);

        $perPageRaw = $request->query('per_page');
        $pageRaw = $request->query('page');

        $data = $this->sqliteManager->browseRows(
            $resolvedTable,
            [
                'per_page' => is_numeric($perPageRaw) ? (int) $perPageRaw : (int) config('database_manager.default_per_page', 25),
                'page' => is_numeric($pageRaw) ? (int) $pageRaw : 1,
                'sort' => $this->scalarQueryParam($request, 'sort'),
                'dir' => $this->scalarQueryParam($request, 'dir', 'asc'),
                'filter_column' => $this->scalarQueryParam($request, 'filter_column'),
                'filter_operator' => $this->scalarQueryParam($request, 'filter_operator', '='),
                'filter_value' => $this->scalarQueryParam($request, 'filter_value', ''),
            ],
            route('dev.db-manager.tables.browse', $resolvedTable),
        );

        return view('db-manager.browse', array_merge($data, [
            'tables' => $this->sqliteManager->listTables(),
            'activeTable' => $resolvedTable,
            'isSystemTable' => $this->sqliteManager->isSystemTable($resolvedTable),
            'operators' => $this->sqliteManager->allowedOperators(),
            'allowedPerPage' => (array) config('database_manager.allowed_per_page', [25, 50, 100]),
            'sqliteManager' => $this->sqliteManager,
        ]));
    }

    public function structure(string $table): View
    {
        $resolvedTable = $this->resolveTableOrFail($table);

        return view('db-manager.structure', [
            'tables' => $this->sqliteManager->listTables(),
            'activeTable' => $resolvedTable,
            'isSystemTable' => $this->sqliteManager->isSystemTable($resolvedTable),
            'columns' => $this->sqliteManager->getTableColumns($resolvedTable),
            'indexes' => $this->sqliteManager->getTableIndexes($resolvedTable),
            'foreignKeys' => $this->sqliteManager->getTableForeignKeys($resolvedTable),
            'createSql' => $this->sqliteManager->getCreateTableSql($resolvedTable),
        ]);
    }

    public function createRow(string $table): View
    {
        $resolvedTable = $this->resolveTableOrFail($table);

        return view('db-manager.create-row', [
            'tables' => $this->sqliteManager->listTables(),
            'activeTable' => $resolvedTable,
            'isSystemTable' => $this->sqliteManager->isSystemTable($resolvedTable),
            'columns' => $this->sqliteManager->getTableColumns($resolvedTable),
        ]);
    }

    public function storeRow(Request $request, string $table): RedirectResponse
    {
        $resolvedTable = $this->resolveTableOrFail($table);

        $values = $request->input('values', []);
        $nullFields = $request->input('null_fields', []);
        $hashFields = $request->input('hash_fields', []);

        if (! $this->isFlatScalarArray($values) || ! $this->isFlatScalarArray($nullFields) || ! $this->isFlatScalarArray($hashFields)) {
            return back()->withInput()->with('error', 'Invalid form payload.');
        }

        try {
            $this->sqliteManager->insertRow(
                $resolvedTable,
                $values,
                array_map('strval', $nullFields),
                array_map('strval', $hashFields),
                $request->user(),
                $request->ip(),
            );
        } catch (Throwable $exception) {
            return back()->withInput()->with('error', 'Insert failed: '.$exception->getMessage());
        }

        return redirect()
            ->route('dev.db-manager.tables.browse', $resolvedTable)
            ->with('success', "Row inserted into {$resolvedTable}.");
    }

    public function editRow(Request $request, string $table): View
    {
        $resolvedTable = $this->resolveTableOrFail($table);
        $key = $request->query('key', []);

        if (! $this->isFlatScalarArray($key) || $key === []) {
            abort(404);
        }

        try {
            $found = $this->sqliteManager->findRow($resolvedTable, $key);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        return view('db-manager.edit-row', [
            'tables' => $this->sqliteManager->listTables(),
            'activeTable' => $resolvedTable,
            'isSystemTable' => $this->sqliteManager->isSystemTable($resolvedTable),
            'columns' => $this->sqliteManager->getTableColumns($resolvedTable),
            'row' => $found['row'],
            'rowKey' => $found['key'],
            'pkColumns' => $found['pk_columns'],
            'usesRowid' => $found['uses_rowid'],
        ]);
    }

    public function updateRow(Request $request, string $table): RedirectResponse
    {
        $resolvedTable = $this->resolveTableOrFail($table);
        $key = $request->input('key', []);
        $values = $request->input('values', []);
        $nullFields = $request->input('null_fields', []);
        $hashFields = $request->input('hash_fields', []);

        if (
            ! $this->isFlatScalarArray($key)
            || ! $this->isFlatScalarArray($values)
            || ! $this->isFlatScalarArray($nullFields)
            || ! $this->isFlatScalarArray($hashFields)
        ) {
            return back()->withInput()->with('error', 'Invalid form payload.');
        }

        try {
            $this->sqliteManager->updateRow(
                $resolvedTable,
                $key,
                $values,
                array_map('strval', $nullFields),
                array_map('strval', $hashFields),
                $request->user(),
                $request->ip(),
            );
        } catch (Throwable $exception) {
            return back()->withInput()->with('error', 'Update failed: '.$exception->getMessage());
        }

        return redirect()
            ->route('dev.db-manager.tables.browse', $resolvedTable)
            ->with('success', "Row updated in {$resolvedTable}.");
    }

    public function destroyRow(Request $request, string $table): RedirectResponse
    {
        $resolvedTable = $this->resolveTableOrFail($table);
        $key = $request->input('key', []);

        if (! $this->isFlatScalarArray($key) || $key === []) {
            return back()->with('error', 'Missing row identifier.');
        }

        try {
            $this->sqliteManager->deleteRow(
                $resolvedTable,
                $key,
                $request->user(),
                $request->ip(),
            );
        } catch (Throwable $exception) {
            return back()->with('error', 'Delete failed: '.$exception->getMessage());
        }

        return redirect()
            ->route('dev.db-manager.tables.browse', $resolvedTable)
            ->with('success', "Row deleted from {$resolvedTable}.");
    }

    public function exportTable(string $table): StreamedResponse
    {
        $resolvedTable = $this->resolveTableOrFail($table);

        return $this->sqliteManager->streamTableCsv($resolvedTable);
    }

    public function sql(): View
    {
        return view('db-manager.sql', [
            'tables' => $this->sqliteManager->listTables(),
            'activeTable' => null,
            'query' => '',
            'allowWrite' => false,
            'result' => null,
            'sqlError' => null,
        ]);
    }

    public function runSql(Request $request): View
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'max:50000'],
            'allow_write' => ['sometimes', 'boolean'],
        ]);

        $query = (string) $validated['query'];
        $allowWrite = $request->boolean('allow_write');
        $result = null;
        $sqlError = null;

        try {
            $result = $this->sqliteManager->executeSql(
                $query,
                $allowWrite,
                $request->user(),
                $request->ip(),
            );
        } catch (Throwable $exception) {
            $sqlError = $exception->getMessage();
        }

        return view('db-manager.sql', [
            'tables' => $this->sqliteManager->listTables(),
            'activeTable' => null,
            'query' => $query,
            'allowWrite' => $allowWrite,
            'result' => $result,
            'sqlError' => $sqlError,
        ]);
    }

    public function exportSql(Request $request): StreamedResponse|RedirectResponse
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'max:50000'],
        ]);

        try {
            return $this->sqliteManager->streamQueryCsv((string) $validated['query']);
        } catch (Throwable $exception) {
            return back()->with('error', 'Export failed: '.$exception->getMessage());
        }
    }

    public function createBackup(): RedirectResponse
    {
        try {
            $filename = $this->sqliteManager->createBackup('manual');
        } catch (Throwable $exception) {
            return back()->with('error', 'Backup failed: '.$exception->getMessage());
        }

        if ($filename === null) {
            return back()->with('error', 'No file-based SQLite database found to back up.');
        }

        return back()->with('success', "Backup created: {$filename}");
    }

    public function downloadBackup(string $filename): BinaryFileResponse
    {
        try {
            $path = $this->sqliteManager->resolveBackupPath($filename);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        return response()->download($path, basename($path), [
            'Content-Type' => 'application/octet-stream',
        ]);
    }

    private function resolveTableOrFail(string $table): string
    {
        try {
            return $this->sqliteManager->resolveTable($table);
        } catch (InvalidArgumentException) {
            abort(404);
        }
    }

    private function scalarQueryParam(Request $request, string $key, ?string $default = null): ?string
    {
        $value = $request->query($key);

        if (is_scalar($value)) {
            return (string) $value;
        }

        return $default;
    }

    private function isFlatScalarArray(mixed $data): bool
    {
        if (! is_array($data)) {
            return false;
        }

        foreach ($data as $value) {
            if ($value !== null && ! is_scalar($value)) {
                return false;
            }
        }

        return true;
    }
}
