<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SqliteManagerService
{
    public const ROWID_ALIAS = '__rowid__';

    /**
     * @var array<int, string>
     */
    private const ALLOWED_OPERATORS = ['=', '!=', 'LIKE', '>', '<', '>=', '<=', 'IS NULL', 'IS NOT NULL'];

    public function __construct(private readonly ?string $connectionName = null) {}

    /**
     * Ensure the active connection uses SQLite and return it.
     */
    public function connection(): Connection
    {
        $connection = DB::connection($this->connectionName);

        if ($connection->getDriverName() !== 'sqlite') {
            throw new RuntimeException('The SQLite Database Manager only supports SQLite connections.');
        }

        return $connection;
    }

    /**
     * @return array<int, string>
     */
    public function allowedOperators(): array
    {
        return self::ALLOWED_OPERATORS;
    }

    /**
     * Retrieve high-level metadata about the active SQLite database.
     *
     * @return array{
     *     path: string,
     *     exists_on_disk: bool,
     *     size_bytes: int,
     *     size_formatted: string,
     *     sqlite_version: string,
     *     journal_mode: string,
     *     table_count: int
     * }
     */
    public function getDatabaseInfo(): array
    {
        $connection = $this->connection();
        $databasePath = (string) $connection->getDatabaseName();
        $existsOnDisk = $databasePath !== ':memory:' && is_file($databasePath);
        $sizeBytes = $existsOnDisk ? (int) filesize($databasePath) : 0;

        $versionRow = $connection->selectOne('SELECT sqlite_version() AS version');
        $journalRow = $connection->selectOne('PRAGMA journal_mode');
        $journalMode = 'unknown';

        if (is_object($journalRow)) {
            $journalValues = array_values((array) $journalRow);
            $journalMode = isset($journalValues[0]) ? (string) $journalValues[0] : 'unknown';
        }

        return [
            'path' => $databasePath,
            'exists_on_disk' => $existsOnDisk,
            'size_bytes' => $sizeBytes,
            'size_formatted' => $this->formatBytes($sizeBytes),
            'sqlite_version' => (string) ($versionRow->version ?? 'unknown'),
            'journal_mode' => $journalMode,
            'table_count' => count($this->listTables()),
        ];
    }

    /**
     * List tables in the SQLite database with row counts.
     *
     * @return array<int, array{name: string, row_count: int, is_system: bool}>
     */
    public function listTables(bool $includeInternal = false): array
    {
        $connection = $this->connection();
        $query = "SELECT name FROM sqlite_master WHERE type = 'table'";

        if (! $includeInternal) {
            $query .= " AND name NOT LIKE 'sqlite_%'";
        }

        $query .= ' ORDER BY name ASC';

        $rows = $connection->select($query);
        $tables = [];

        foreach ($rows as $row) {
            $name = (string) $row->name;
            $countRow = $connection->selectOne('SELECT COUNT(*) AS aggregate FROM '.$this->quoteIdentifier($name));

            $tables[] = [
                'name' => $name,
                'row_count' => (int) ($countRow->aggregate ?? 0),
                'is_system' => $this->isSystemTable($name),
            ];
        }

        return $tables;
    }

    /**
     * Validate that a table exists in sqlite_master and return its canonical name.
     */
    public function resolveTable(string $table, bool $includeInternal = false): string
    {
        $query = "SELECT name FROM sqlite_master WHERE type = 'table' AND name = ?";

        if (! $includeInternal) {
            $query .= " AND name NOT LIKE 'sqlite_%'";
        }

        $found = $this->connection()->selectOne($query, [$table]);

        if (! is_object($found) || ! isset($found->name)) {
            throw new InvalidArgumentException("Table [{$table}] does not exist.");
        }

        return (string) $found->name;
    }

    /**
     * Return schema column definitions for the given table.
     *
     * @return array<int, array{
     *     cid: int,
     *     name: string,
     *     type: string,
     *     notnull: bool,
     *     dflt_value: ?string,
     *     pk: int,
     *     is_password_like: bool
     * }>
     */
    public function getTableColumns(string $table): array
    {
        $table = $this->resolveTable($table);
        $rows = $this->connection()->select('PRAGMA table_info('.$this->quoteIdentifier($table).')');
        $columns = [];

        foreach ($rows as $row) {
            $name = (string) $row->name;
            $columns[] = [
                'cid' => (int) $row->cid,
                'name' => $name,
                'type' => (string) ($row->type ?? ''),
                'notnull' => (bool) $row->notnull,
                'dflt_value' => $row->dflt_value !== null ? (string) $row->dflt_value : null,
                'pk' => (int) $row->pk,
                'is_password_like' => $this->isPasswordLikeColumn($name),
            ];
        }

        return $columns;
    }

    /**
     * Return primary key column names ordered by key position.
     *
     * @return array<int, string>
     */
    public function getPrimaryKeyColumns(string $table): array
    {
        $pkColumns = array_filter(
            $this->getTableColumns($table),
            fn (array $column): bool => $column['pk'] > 0,
        );

        usort($pkColumns, fn (array $a, array $b): int => $a['pk'] <=> $b['pk']);

        return array_values(array_map(fn (array $column): string => $column['name'], $pkColumns));
    }

    /**
     * Return index definitions for the given table.
     *
     * @return array<int, array{name: string, unique: bool, origin: string, partial: bool, columns: array<int, string>}>
     */
    public function getTableIndexes(string $table): array
    {
        $table = $this->resolveTable($table);
        $connection = $this->connection();
        $rows = $connection->select('PRAGMA index_list('.$this->quoteIdentifier($table).')');
        $indexes = [];

        foreach ($rows as $row) {
            $indexName = (string) $row->name;
            $infoRows = $connection->select('PRAGMA index_info('.$this->quoteIdentifier($indexName).')');
            $indexColumns = [];

            foreach ($infoRows as $info) {
                $indexColumns[] = $info->name !== null ? (string) $info->name : '(expression)';
            }

            $indexes[] = [
                'name' => $indexName,
                'unique' => (bool) $row->unique,
                'origin' => (string) ($row->origin ?? ''),
                'partial' => (bool) ($row->partial ?? false),
                'columns' => $indexColumns,
            ];
        }

        return $indexes;
    }

    /**
     * Return foreign key definitions for the given table.
     *
     * @return array<int, array{id: int, seq: int, table: string, from: string, to: string, on_update: string, on_delete: string}>
     */
    public function getTableForeignKeys(string $table): array
    {
        $table = $this->resolveTable($table);
        $rows = $this->connection()->select('PRAGMA foreign_key_list('.$this->quoteIdentifier($table).')');
        $foreignKeys = [];

        foreach ($rows as $row) {
            $foreignKeys[] = [
                'id' => (int) $row->id,
                'seq' => (int) $row->seq,
                'table' => (string) $row->table,
                'from' => (string) $row->from,
                'to' => (string) ($row->to ?? ''),
                'on_update' => (string) ($row->on_update ?? ''),
                'on_delete' => (string) ($row->on_delete ?? ''),
            ];
        }

        return $foreignKeys;
    }

    /**
     * Return the CREATE TABLE statement for a table.
     */
    public function getCreateTableSql(string $table): ?string
    {
        $table = $this->resolveTable($table);
        $row = $this->connection()->selectOne(
            "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?",
            [$table],
        );

        return is_object($row) && isset($row->sql) ? (string) $row->sql : null;
    }

    /**
     * Browse paginated rows with optional validated sorting and filtering.
     *
     * @param  array{
     *     per_page?: int,
     *     page?: int,
     *     sort?: ?string,
     *     dir?: ?string,
     *     filter_column?: ?string,
     *     filter_operator?: ?string,
     *     filter_value?: ?string
     * }  $options
     * @return array{
     *     columns: array<int, array<string, mixed>>,
     *     pk_columns: array<int, string>,
     *     uses_rowid: bool,
     *     paginator: LengthAwarePaginator,
     *     sort: ?string,
     *     dir: string,
     *     filter_column: ?string,
     *     filter_operator: string,
     *     filter_value: string
     * }
     */
    public function browseRows(string $table, array $options = [], string $path = '/'): array
    {
        $table = $this->resolveTable($table);
        $columns = $this->getTableColumns($table);
        $columnNames = array_column($columns, 'name');
        $pkColumns = $this->getPrimaryKeyColumns($table);
        $usesRowid = count($pkColumns) === 0;

        $allowedPerPage = (array) config('database_manager.allowed_per_page', [25, 50, 100]);
        $perPage = (int) ($options['per_page'] ?? config('database_manager.default_per_page', 25));

        if (! in_array($perPage, $allowedPerPage, true)) {
            $perPage = (int) config('database_manager.default_per_page', 25);
        }

        $page = max(1, (int) ($options['page'] ?? 1));
        $dir = strtolower((string) ($options['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $sort = $options['sort'] ?? null;

        if (is_string($sort) && $sort !== '' && in_array($sort, $columnNames, true)) {
            $orderBySql = ' ORDER BY '.$this->quoteIdentifier($sort).' '.strtoupper($dir);
        } elseif (! $usesRowid) {
            $sort = $pkColumns[0];
            $orderBySql = ' ORDER BY '.$this->quoteIdentifier($sort).' '.strtoupper($dir);
        } else {
            $sort = null;
            $orderBySql = ' ORDER BY rowid '.strtoupper($dir);
        }

        [$whereSql, $bindings, $filterColumn, $filterOperator, $filterValue] = $this->buildFilterClause(
            $columnNames,
            $options['filter_column'] ?? null,
            $options['filter_operator'] ?? '=',
            $options['filter_value'] ?? '',
        );

        $quotedTable = $this->quoteIdentifier($table);
        $connection = $this->connection();

        $totalRow = $connection->selectOne("SELECT COUNT(*) AS aggregate FROM {$quotedTable}{$whereSql}", $bindings);
        $total = (int) ($totalRow->aggregate ?? 0);
        $offset = ($page - 1) * $perPage;

        $selectClause = $usesRowid ? 'rowid AS '.$this->quoteIdentifier(self::ROWID_ALIAS).', *' : '*';
        $dataBindings = array_merge($bindings, [$perPage, $offset]);
        $rows = $connection->select(
            "SELECT {$selectClause} FROM {$quotedTable}{$whereSql}{$orderBySql} LIMIT ? OFFSET ?",
            $dataBindings,
        );

        $items = array_map(fn (object $row): array => (array) $row, $rows);

        $paginator = new LengthAwarePaginator(
            $items,
            $total,
            $perPage,
            $page,
            [
                'path' => $path,
                'query' => array_filter([
                    'per_page' => $perPage,
                    'sort' => $sort,
                    'dir' => $dir,
                    'filter_column' => $filterColumn,
                    'filter_operator' => $filterColumn !== null ? $filterOperator : null,
                    'filter_value' => $filterColumn !== null && ! in_array($filterOperator, ['IS NULL', 'IS NOT NULL'], true) ? $filterValue : null,
                ], fn (mixed $value): bool => $value !== null && $value !== ''),
            ],
        );

        return [
            'columns' => $columns,
            'pk_columns' => $pkColumns,
            'uses_rowid' => $usesRowid,
            'paginator' => $paginator,
            'sort' => $sort,
            'dir' => $dir,
            'filter_column' => $filterColumn,
            'filter_operator' => $filterOperator,
            'filter_value' => $filterValue,
        ];
    }

    /**
     * Extract the identifier key array from a row.
     *
     * @param  array<string, mixed>  $row
     * @param  array<int, string>  $pkColumns
     * @return array<string, mixed>
     */
    public function extractRowKey(array $row, array $pkColumns): array
    {
        if (count($pkColumns) === 0) {
            return [self::ROWID_ALIAS => $row[self::ROWID_ALIAS] ?? null];
        }

        $key = [];

        foreach ($pkColumns as $column) {
            $key[$column] = $row[$column] ?? null;
        }

        return $key;
    }

    /**
     * Find a single row by its primary key (or rowid alias).
     *
     * @param  array<string, mixed>  $key
     * @return array{row: array<string, mixed>, key: array<string, mixed>, pk_columns: array<int, string>, uses_rowid: bool}
     */
    public function findRow(string $table, array $key): array
    {
        $table = $this->resolveTable($table);
        $pkColumns = $this->getPrimaryKeyColumns($table);
        $usesRowid = count($pkColumns) === 0;

        [$whereSql, $bindings, $normalizedKey] = $this->buildKeyWhereClause($pkColumns, $key);

        $selectClause = $usesRowid ? 'rowid AS '.$this->quoteIdentifier(self::ROWID_ALIAS).', *' : '*';
        $row = $this->connection()->selectOne(
            "SELECT {$selectClause} FROM ".$this->quoteIdentifier($table)." WHERE {$whereSql} LIMIT 1",
            $bindings,
        );

        if (! is_object($row)) {
            throw new InvalidArgumentException('Row not found.');
        }

        return [
            'row' => (array) $row,
            'key' => $normalizedKey,
            'pk_columns' => $pkColumns,
            'uses_rowid' => $usesRowid,
        ];
    }

    /**
     * Insert a new row into a table after taking a pre-write backup.
     *
     * @param  array<string, mixed>  $values
     * @param  array<int, string>  $nullFields
     * @param  array<int, string>  $hashFields
     */
    public function insertRow(
        string $table,
        array $values,
        array $nullFields = [],
        array $hashFields = [],
        ?User $actor = null,
        ?string $ip = null,
    ): void {
        $table = $this->resolveTable($table);
        $columns = $this->getTableColumns($table);
        $insertData = [];

        foreach ($columns as $column) {
            $name = $column['name'];

            if (in_array($name, $nullFields, true)) {
                $insertData[$name] = null;

                continue;
            }

            if (! array_key_exists($name, $values)) {
                continue;
            }

            $value = $values[$name];

            if ($column['pk'] > 0 && strtoupper($column['type']) === 'INTEGER' && ($value === '' || $value === null)) {
                continue;
            }

            if ($value === '' && $column['dflt_value'] !== null && $column['notnull']) {
                continue;
            }

            if (in_array($name, $hashFields, true) && is_string($value) && $value !== '') {
                $value = Hash::make($value);
            }

            $insertData[$name] = $value;
        }

        if ($insertData === []) {
            throw new InvalidArgumentException('No column values were provided for insertion.');
        }

        $backup = $this->createBackup('pre_insert');

        $quotedColumns = array_map(fn (string $column): string => $this->quoteIdentifier($column), array_keys($insertData));
        $placeholders = implode(', ', array_fill(0, count($insertData), '?'));

        $sql = 'INSERT INTO '.$this->quoteIdentifier($table).' ('.implode(', ', $quotedColumns).") VALUES ({$placeholders})";
        $this->connection()->insert($sql, array_values($insertData));

        $this->logAudit('insert_row', [
            'table' => $table,
            'new' => $this->redactRow($insertData),
            'backup' => $backup,
        ], $actor, $ip);
    }

    /**
     * Update an existing row identified by primary key or rowid.
     *
     * @param  array<string, mixed>  $key
     * @param  array<string, mixed>  $values
     * @param  array<int, string>  $nullFields
     * @param  array<int, string>  $hashFields
     */
    public function updateRow(
        string $table,
        array $key,
        array $values,
        array $nullFields = [],
        array $hashFields = [],
        ?User $actor = null,
        ?string $ip = null,
    ): int {
        $table = $this->resolveTable($table);
        $found = $this->findRow($table, $key);
        $oldRow = $found['row'];
        $columns = $this->getTableColumns($table);
        $updateData = [];

        foreach ($columns as $column) {
            $name = $column['name'];

            if (in_array($name, $nullFields, true)) {
                $updateData[$name] = null;

                continue;
            }

            if (! array_key_exists($name, $values)) {
                continue;
            }

            $value = $values[$name];

            if (in_array($name, $hashFields, true) && is_string($value) && $value !== '') {
                $value = Hash::make($value);
            }

            $updateData[$name] = $value;
        }

        if ($updateData === []) {
            throw new InvalidArgumentException('No column values were provided for update.');
        }

        [$whereSql, $keyBindings, $normalizedKey] = $this->buildKeyWhereClause($found['pk_columns'], $found['key']);

        $backup = $this->createBackup('pre_update');

        $assignments = [];
        $bindings = [];

        foreach ($updateData as $column => $value) {
            $assignments[] = $this->quoteIdentifier($column).' = ?';
            $bindings[] = $value;
        }

        $sql = 'UPDATE '.$this->quoteIdentifier($table).' SET '.implode(', ', $assignments)." WHERE {$whereSql}";
        $affected = $this->connection()->update($sql, array_merge($bindings, $keyBindings));

        $oldChanged = [];
        $newChanged = [];

        foreach ($updateData as $column => $newValue) {
            $oldValue = $oldRow[$column] ?? null;

            if ($oldValue !== $newValue) {
                $oldChanged[$column] = $oldValue;
                $newChanged[$column] = $newValue;
            }
        }

        $this->logAudit('update_row', [
            'table' => $table,
            'key' => $normalizedKey,
            'affected' => $affected,
            'old' => $this->redactRow($oldChanged),
            'new' => $this->redactRow($newChanged),
            'backup' => $backup,
        ], $actor, $ip);

        return $affected;
    }

    /**
     * Delete a single row identified by primary key or rowid.
     *
     * @param  array<string, mixed>  $key
     */
    public function deleteRow(
        string $table,
        array $key,
        ?User $actor = null,
        ?string $ip = null,
    ): int {
        $table = $this->resolveTable($table);
        $found = $this->findRow($table, $key);
        [$whereSql, $bindings, $normalizedKey] = $this->buildKeyWhereClause($found['pk_columns'], $found['key']);

        $backup = $this->createBackup('pre_delete');

        $affected = $this->connection()->delete(
            'DELETE FROM '.$this->quoteIdentifier($table)." WHERE {$whereSql}",
            $bindings,
        );

        $this->logAudit('delete_row', [
            'table' => $table,
            'key' => $normalizedKey,
            'affected' => $affected,
            'old' => $this->redactRow($found['row']),
            'backup' => $backup,
        ], $actor, $ip);

        return $affected;
    }

    /**
     * Execute SQL from the developer console.
     *
     * @return array{
     *     is_read_only: bool,
     *     columns: array<int, string>,
     *     rows: array<int, array<string, mixed>>,
     *     affected_rows: ?int,
     *     duration_ms: float,
     *     backup: ?string
     * }
     */
    public function executeSql(
        string $sql,
        bool $allowWrite = false,
        ?User $actor = null,
        ?string $ip = null,
    ): array {
        $trimmed = trim($sql);

        if ($trimmed === '') {
            throw new InvalidArgumentException('Enter a SQL query to run.');
        }

        $isReadOnly = $this->isReadOnlyQuery($trimmed);

        if (! $isReadOnly && ! $allowWrite) {
            throw new InvalidArgumentException('Write queries are disabled. Check "Allow write queries" to execute this statement.');
        }

        $connection = $this->connection();
        $pdo = $connection->getPdo();
        $backup = null;
        $start = microtime(true);

        if ($isReadOnly) {
            $statement = $pdo->query($trimmed);

            if ($statement === false) {
                throw new RuntimeException('Failed to execute SQL query.');
            }

            $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
            $columns = $rows !== [] ? array_keys($rows[0]) : $this->extractStatementColumns($statement);

            return [
                'is_read_only' => true,
                'columns' => $columns,
                'rows' => $rows,
                'affected_rows' => null,
                'duration_ms' => round((microtime(true) - $start) * 1000, 2),
                'backup' => null,
            ];
        }

        $backup = $this->createBackup('pre_sql');
        $normalizedUpper = strtoupper($this->stripLeadingSqlComments($trimmed));
        $isVacuum = str_starts_with($normalizedUpper, 'VACUUM');

        if ($isVacuum) {
            $affected = $pdo->exec($trimmed);
        } else {
            $affected = $connection->transaction(function () use ($pdo, $trimmed): int {
                $result = $pdo->exec($trimmed);

                return $result === false ? 0 : $result;
            });
        }

        $durationMs = round((microtime(true) - $start) * 1000, 2);

        $this->logAudit('execute_write_sql', [
            'sql' => mb_substr($trimmed, 0, 2000),
            'affected_rows' => $affected,
            'duration_ms' => $durationMs,
            'backup' => $backup,
        ], $actor, $ip);

        return [
            'is_read_only' => false,
            'columns' => [],
            'rows' => [],
            'affected_rows' => $affected === false ? 0 : (int) $affected,
            'duration_ms' => $durationMs,
            'backup' => $backup,
        ];
    }

    /**
     * Determine whether a SQL string is a single read-only query.
     */
    public function isReadOnlyQuery(string $sql): bool
    {
        $stripped = trim($this->stripLeadingSqlComments($sql));

        if ($stripped === '') {
            return false;
        }

        $withoutTrailingSemicolon = rtrim($stripped, "; \t\n\r\0\x0B");

        if ($this->containsUnquotedSemicolon($withoutTrailingSemicolon)) {
            return false;
        }

        if (! preg_match('/^([A-Za-z]+)/', $withoutTrailingSemicolon, $matches)) {
            return false;
        }

        $keyword = strtoupper($matches[1]);

        if ($keyword === 'SELECT' || $keyword === 'EXPLAIN') {
            return true;
        }

        if ($keyword === 'PRAGMA') {
            return ! str_contains($withoutTrailingSemicolon, '=');
        }

        if ($keyword === 'WITH') {
            $withoutStrings = (string) preg_replace("/'(?:''|[^'])*'|\"(?:\"\"|[^\"])*\"/", '', $withoutTrailingSemicolon);

            return ! preg_match('/\b(INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP|CREATE|ATTACH|DETACH|VACUUM)\b/i', $withoutStrings);
        }

        return false;
    }

    /**
     * Create a SQLite snapshot in the backup directory and prune old DB-manager snapshots.
     */
    public function createBackup(string $reason = 'manual'): ?string
    {
        $connection = $this->connection();
        $sourcePath = (string) $connection->getDatabaseName();

        if ($sourcePath === ':memory:' || ! is_file($sourcePath)) {
            return null;
        }

        $backupDir = (string) config('database_manager.backup_directory', storage_path('app/backups'));
        File::ensureDirectoryExists($backupDir);

        $safeReason = preg_replace('/[^a-z0-9_-]/i', '_', $reason) ?: 'manual';
        $timestamp = now()->format('Ymd_His');
        $suffix = substr(str_replace('.', '', sprintf('%.4f', microtime(true))), -4);
        $filename = "voltcraft_dbm_{$timestamp}_{$suffix}_{$safeReason}.sqlite";
        $targetPath = $backupDir.DIRECTORY_SEPARATOR.$filename;

        try {
            $escapedTarget = str_replace("'", "''", $targetPath);
            $connection->getPdo()->exec("VACUUM INTO '{$escapedTarget}'");
        } catch (Throwable) {
            if (! copy($sourcePath, $targetPath)) {
                throw new RuntimeException('Failed to create SQLite backup snapshot.');
            }
        }

        $this->pruneBackups($backupDir);

        return $filename;
    }

    /**
     * List SQLite backups available for download (newest first).
     *
     * @return array<int, array{filename: string, size_bytes: int, size_formatted: string, modified_at: string}>
     */
    public function listBackups(): array
    {
        $backupDir = (string) config('database_manager.backup_directory', storage_path('app/backups'));

        if (! is_dir($backupDir)) {
            return [];
        }

        $files = glob($backupDir.DIRECTORY_SEPARATOR.'*.sqlite') ?: [];
        usort($files, fn (string $a, string $b): int => [(int) filemtime($b), basename($b)] <=> [(int) filemtime($a), basename($a)]);

        $backups = [];

        foreach ($files as $file) {
            $size = (int) filesize($file);
            $backups[] = [
                'filename' => basename($file),
                'size_bytes' => $size,
                'size_formatted' => $this->formatBytes($size),
                'modified_at' => date('Y-m-d H:i:s', (int) filemtime($file)),
            ];
        }

        return $backups;
    }

    /**
     * Resolve and validate a backup filename within the backup directory.
     */
    public function resolveBackupPath(string $filename): string
    {
        $cleanName = basename($filename);

        if ($cleanName !== $filename || ! preg_match('/^[A-Za-z0-9._-]+\.sqlite$/', $cleanName)) {
            throw new InvalidArgumentException('Invalid backup filename.');
        }

        $backupDir = realpath((string) config('database_manager.backup_directory', storage_path('app/backups')));

        if ($backupDir === false) {
            throw new InvalidArgumentException('Backup directory not found.');
        }

        $candidate = realpath($backupDir.DIRECTORY_SEPARATOR.$cleanName);

        if ($candidate === false || ! str_starts_with($candidate, $backupDir.DIRECTORY_SEPARATOR) || ! is_file($candidate)) {
            throw new InvalidArgumentException('Backup file not found.');
        }

        return $candidate;
    }

    /**
     * Stream an entire table as a CSV download.
     */
    public function streamTableCsv(string $table): StreamedResponse
    {
        $table = $this->resolveTable($table);
        $columns = array_column($this->getTableColumns($table), 'name');
        $pdo = $this->connection()->getPdo();
        $quotedTable = $this->quoteIdentifier($table);

        $filename = $table.'_'.now()->format('Ymd_His').'.csv';

        return response()->streamDownload(function () use ($pdo, $quotedTable, $columns): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, $columns);
            $statement = $pdo->query("SELECT * FROM {$quotedTable}");

            if ($statement !== false) {
                while ($row = $statement->fetch(PDO::FETCH_NUM)) {
                    fputcsv($handle, $row);
                }
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Stream a read-only SQL query result as CSV.
     */
    public function streamQueryCsv(string $sql): StreamedResponse
    {
        $result = $this->executeSql($sql, false);
        $filename = 'query_'.now()->format('Ymd_His').'.csv';

        return response()->streamDownload(function () use ($result): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            if ($result['columns'] !== []) {
                fputcsv($handle, $result['columns']);
            }

            foreach ($result['rows'] as $row) {
                fputcsv($handle, array_values($row));
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Redact sensitive column values before writing to audit logs.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function redactRow(array $row): array
    {
        $redactedColumns = array_map(
            'strtolower',
            (array) config('database_manager.redacted_columns', ['password', 'remember_token', 'fcm_token']),
        );

        $sanitized = [];

        foreach ($row as $column => $value) {
            if (in_array(strtolower((string) $column), $redactedColumns, true) && $value !== null) {
                $sanitized[$column] = '[REDACTED]';
            } else {
                $sanitized[$column] = $value;
            }
        }

        return $sanitized;
    }

    public function isSystemTable(string $table): bool
    {
        return in_array($table, (array) config('database_manager.system_tables', []), true);
    }

    public function quoteIdentifier(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }

    /**
     * @param  array<int, string>  $columnNames
     * @return array{0: string, 1: array<int, mixed>, 2: ?string, 3: string, 4: string}
     */
    private function buildFilterClause(
        array $columnNames,
        ?string $filterColumn,
        ?string $filterOperator,
        ?string $filterValue,
    ): array {
        $operator = strtoupper(trim((string) ($filterOperator ?? '=')));

        if (! in_array($operator, self::ALLOWED_OPERATORS, true)) {
            $operator = '=';
        }

        $value = (string) ($filterValue ?? '');

        if ($filterColumn === null || $filterColumn === '' || ! in_array($filterColumn, $columnNames, true)) {
            return ['', [], null, $operator, $value];
        }

        $quotedColumn = $this->quoteIdentifier($filterColumn);

        if ($operator === 'IS NULL' || $operator === 'IS NOT NULL') {
            return [" WHERE {$quotedColumn} {$operator}", [], $filterColumn, $operator, ''];
        }

        if ($value === '') {
            return ['', [], null, $operator, ''];
        }

        if ($operator === 'LIKE' && ! str_contains($value, '%') && ! str_contains($value, '_')) {
            $boundValue = "%{$value}%";
        } else {
            $boundValue = $value;
        }

        return [" WHERE {$quotedColumn} {$operator} ?", [$boundValue], $filterColumn, $operator, $value];
    }

    /**
     * @param  array<int, string>  $pkColumns
     * @param  array<string, mixed>  $key
     * @return array{0: string, 1: array<int, mixed>, 2: array<string, mixed>}
     */
    private function buildKeyWhereClause(array $pkColumns, array $key): array
    {
        if (count($pkColumns) === 0) {
            if (! array_key_exists(self::ROWID_ALIAS, $key) || $key[self::ROWID_ALIAS] === '' || $key[self::ROWID_ALIAS] === null) {
                throw new InvalidArgumentException('Missing rowid identifier.');
            }

            $rowid = $key[self::ROWID_ALIAS];

            return ['rowid = ?', [$rowid], [self::ROWID_ALIAS => $rowid]];
        }

        $conditions = [];
        $bindings = [];
        $normalizedKey = [];

        foreach ($pkColumns as $column) {
            if (! array_key_exists($column, $key) || $key[$column] === '' || $key[$column] === null) {
                throw new InvalidArgumentException("Missing primary key value for [{$column}].");
            }

            $conditions[] = $this->quoteIdentifier($column).' = ?';
            $bindings[] = $key[$column];
            $normalizedKey[$column] = $key[$column];
        }

        return [implode(' AND ', $conditions), $bindings, $normalizedKey];
    }

    private function pruneBackups(string $backupDir): void
    {
        $maxBackups = max(1, (int) config('database_manager.max_backups', 10));
        $files = glob($backupDir.DIRECTORY_SEPARATOR.'voltcraft_dbm_*.sqlite') ?: [];

        if (count($files) <= $maxBackups) {
            return;
        }

        usort($files, fn (string $a, string $b): int => [(int) filemtime($b), basename($b)] <=> [(int) filemtime($a), basename($a)]);

        foreach (array_slice($files, $maxBackups) as $oldFile) {
            @unlink($oldFile);
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function logAudit(string $action, array $context, ?User $actor = null, ?string $ip = null): void
    {
        $channel = (string) config('database_manager.log_channel', 'db_manager');

        Log::channel($channel)->info($action, array_merge([
            'actor_id' => $actor?->getKey(),
            'actor_email' => $actor?->email,
            'ip' => $ip,
        ], $context));
    }

    private function stripLeadingSqlComments(string $sql): string
    {
        $pattern = '/\A(?:\s+|--[^\r\n]*[\r\n]*|\/\*.*?\*\/)+/s';

        return (string) preg_replace($pattern, '', $sql);
    }

    private function containsUnquotedSemicolon(string $sql): bool
    {
        $length = strlen($sql);
        $inSingle = false;
        $inDouble = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            if ($inSingle) {
                if ($char === "'" && $next === "'") {
                    $i++;
                } elseif ($char === "'") {
                    $inSingle = false;
                }

                continue;
            }

            if ($inDouble) {
                if ($char === '"' && $next === '"') {
                    $i++;
                } elseif ($char === '"') {
                    $inDouble = false;
                }

                continue;
            }

            if ($char === "'") {
                $inSingle = true;
            } elseif ($char === '"') {
                $inDouble = true;
            } elseif ($char === ';') {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    private function extractStatementColumns(\PDOStatement $statement): array
    {
        $count = $statement->columnCount();
        $columns = [];

        for ($i = 0; $i < $count; $i++) {
            $meta = $statement->getColumnMeta($i);

            if (is_array($meta) && isset($meta['name'])) {
                $columns[] = (string) $meta['name'];
            }
        }

        return $columns;
    }

    private function isPasswordLikeColumn(string $name): bool
    {
        return str_contains(strtolower($name), 'password');
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB'];
        $power = min((int) floor(log($bytes, 1024)), count($units) - 1);

        return number_format($bytes / (1024 ** $power), 2).' '.$units[$power];
    }
}
