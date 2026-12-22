<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\SqliteManagerService;
use Database\Seeders\DeveloperUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class DatabaseManagerTest extends TestCase
{
    use RefreshDatabase;

    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir().'/voltcraft_dbm_test_'.uniqid('', true);
        File::ensureDirectoryExists($this->tempDir);
        config(['database_manager.backup_directory' => $this->tempDir.'/backups']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tempDir);

        parent::tearDown();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('dev.db-manager.index'))->assertRedirect(route('login'));
        $this->get(route('dev.db-manager.sql'))->assertRedirect(route('login'));
    }

    public function test_non_admin_and_client_admin_get_404(): void
    {
        $nonAdmin = User::factory()->nonAdmin()->create();
        $clientAdmin = User::factory()->create(['is_admin' => true, 'is_developer' => false]);

        foreach ([$nonAdmin, $clientAdmin] as $user) {
            $this->actingAs($user)->get(route('dev.db-manager.index'))->assertNotFound();
            $this->actingAs($user)->get(route('dev.db-manager.sql'))->assertNotFound();
            $this->actingAs($user)->get(route('dev.db-manager.tables.browse', 'users'))->assertNotFound();
            $this->actingAs($user)->post(route('dev.db-manager.sql.run'), [
                'query' => 'SELECT 1',
            ])->assertNotFound();
        }
    }

    public function test_kill_switch_blocks_even_developer(): void
    {
        config(['database_manager.enabled' => false]);
        $developer = User::factory()->developer()->create();

        $this->actingAs($developer)->get(route('dev.db-manager.index'))->assertNotFound();
    }

    public function test_is_developer_is_protected_from_mass_assignment(): void
    {
        $user = User::factory()->nonAdmin()->create();
        $user->fill(['is_developer' => true])->save();

        $this->assertFalse($user->fresh()->is_developer);
    }

    public function test_developer_seeder_creates_configured_developer_user(): void
    {
        config([
            'app.seed_developer_name' => 'Voltcraft Dev',
            'app.seed_developer_email' => 'developer@voltcraft.local',
            'app.seed_developer_password' => 'strong-dev-pass-123',
        ]);

        Artisan::call('db:seed', ['--class' => DeveloperUserSeeder::class]);

        $developer = User::query()->where('email', 'developer@voltcraft.local')->sole();
        $this->assertSame('Voltcraft Dev', $developer->name);
        $this->assertTrue($developer->is_admin);
        $this->assertTrue($developer->is_developer);
        $this->assertTrue(Hash::check('strong-dev-pass-123', $developer->password));
    }

    public function test_developer_seeder_requires_password(): void
    {
        config(['app.seed_developer_password' => '']);

        $this->expectException(RuntimeException::class);

        (new DeveloperUserSeeder)->run();
    }

    public function test_sidebar_does_not_show_db_manager_link_even_for_developer(): void
    {
        $developer = User::factory()->developer()->create();

        $this->actingAs($developer)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('dev/db-manager')
            ->assertDontSee('Database Manager');
    }

    public function test_developer_can_view_overview_browse_filter_sort_and_structure(): void
    {
        $developer = User::factory()->developer()->create();
        SystemSetting::query()->create(['key' => 'alpha_key', 'value' => 'first']);
        SystemSetting::query()->create(['key' => 'beta_key', 'value' => 'second']);

        $this->actingAs($developer)
            ->get(route('dev.db-manager.index'))
            ->assertOk()
            ->assertSee('SQLite Database Manager')
            ->assertSee('system_settings')
            ->assertDontSee('Restore');

        $this->actingAs($developer)
            ->get(route('dev.db-manager.tables.browse', [
                'table' => 'system_settings',
                'filter_column' => 'key',
                'filter_operator' => 'LIKE',
                'filter_value' => 'alpha',
                'sort' => 'key',
                'dir' => 'desc',
            ]))
            ->assertOk()
            ->assertSee('alpha_key')
            ->assertDontSee('beta_key');

        $this->actingAs($developer)
            ->get(route('dev.db-manager.tables.structure', 'system_settings'))
            ->assertOk()
            ->assertSee('CREATE TABLE SQL')
            ->assertSee('system_settings');
    }

    public function test_developer_can_insert_edit_and_delete_rows_with_null_and_bcrypt(): void
    {
        $auditLogPath = $this->tempDir.'/db-manager.log';
        config(['logging.channels.db_manager.path' => $auditLogPath]);
        $developer = User::factory()->developer()->create();

        $this->actingAs($developer)->post(route('dev.db-manager.rows.store', 'users'), [
            'values' => [
                'name' => 'Temp User',
                'email' => 'temp@voltcraft.local',
                'password' => 'SecretPass123!',
                'is_admin' => '0',
                'is_developer' => '0',
            ],
            'null_fields' => ['email_verified_at', 'accessible_pages', 'remember_token'],
            'hash_fields' => ['password'],
        ])->assertRedirect(route('dev.db-manager.tables.browse', 'users'));

        $created = User::query()->where('email', 'temp@voltcraft.local')->sole();
        $this->assertTrue(Hash::check('SecretPass123!', $created->password));
        $this->assertNull($created->email_verified_at);

        $existingHash = $created->password;

        $this->actingAs($developer)->put(route('dev.db-manager.rows.update', 'users'), [
            'key' => ['id' => $created->id],
            'values' => [
                'name' => 'Updated Temp User',
                'password' => $existingHash,
            ],
            'null_fields' => ['accessible_pages'],
            'hash_fields' => [],
        ])->assertRedirect(route('dev.db-manager.tables.browse', 'users'));

        $created->refresh();
        $this->assertSame('Updated Temp User', $created->name);
        $this->assertSame($existingHash, $created->password);

        $this->actingAs($developer)->delete(route('dev.db-manager.rows.destroy', 'users'), [
            'key' => ['id' => $created->id],
        ])->assertRedirect(route('dev.db-manager.tables.browse', 'users'));

        $this->assertDatabaseMissing('users', ['id' => $created->id]);

        $service = app(SqliteManagerService::class);
        $redacted = $service->redactRow([
            'email' => 'temp@voltcraft.local',
            'password' => 'secret-hash',
            'remember_token' => 'tok-123',
            'fcm_token' => 'fcm-123',
        ]);

        $this->assertSame('temp@voltcraft.local', $redacted['email']);
        $this->assertSame('[REDACTED]', $redacted['password']);
        $this->assertSame('[REDACTED]', $redacted['remember_token']);
        $this->assertSame('[REDACTED]', $redacted['fcm_token']);

        $this->assertFileExists($auditLogPath);
        $logContents = (string) file_get_contents($auditLogPath);
        $this->assertStringContainsString('insert_row', $logContents);
        $this->assertStringContainsString('update_row', $logContents);
        $this->assertStringContainsString('delete_row', $logContents);
        $this->assertStringContainsString('[REDACTED]', $logContents);
        $this->assertStringNotContainsString('SecretPass123!', $logContents);
    }

    public function test_rowid_fallback_works_for_tables_without_primary_key(): void
    {
        $developer = User::factory()->developer()->create();

        Schema::create('kv_no_pk', function ($table) {
            $table->string('k');
            $table->string('v')->nullable();
        });

        DB::table('kv_no_pk')->insert(['k' => 'mode', 'v' => 'initial']);

        $this->actingAs($developer)
            ->get(route('dev.db-manager.tables.browse', 'kv_no_pk'))
            ->assertOk()
            ->assertSee('rowid key')
            ->assertSee('initial');

        $this->actingAs($developer)->put(route('dev.db-manager.rows.update', 'kv_no_pk'), [
            'key' => [SqliteManagerService::ROWID_ALIAS => 1],
            'values' => ['k' => 'mode', 'v' => 'changed'],
        ])->assertRedirect(route('dev.db-manager.tables.browse', 'kv_no_pk'));

        $this->assertSame('changed', DB::table('kv_no_pk')->value('v'));

        $this->actingAs($developer)->delete(route('dev.db-manager.rows.destroy', 'kv_no_pk'), [
            'key' => [SqliteManagerService::ROWID_ALIAS => 1],
        ])->assertRedirect(route('dev.db-manager.tables.browse', 'kv_no_pk'));

        $this->assertSame(0, DB::table('kv_no_pk')->count());
    }

    public function test_sql_console_read_only_and_write_guard(): void
    {
        $developer = User::factory()->developer()->create();
        SystemSetting::query()->create(['key' => 'console_key', 'value' => 'before']);

        $this->actingAs($developer)
            ->post(route('dev.db-manager.sql.run'), [
                'query' => "SELECT key, value FROM system_settings WHERE key = 'console_key'",
            ])
            ->assertOk()
            ->assertSee('console_key')
            ->assertSee('before');

        $this->actingAs($developer)
            ->post(route('dev.db-manager.sql.run'), [
                'query' => "UPDATE system_settings SET value = 'hacked' WHERE key = 'console_key'",
            ])
            ->assertOk()
            ->assertSee('Write queries are disabled');

        $this->assertSame('before', SystemSetting::get('console_key'));

        $this->actingAs($developer)
            ->post(route('dev.db-manager.sql.run'), [
                'query' => "SELECT 1; UPDATE system_settings SET value = 'hacked';",
            ])
            ->assertOk()
            ->assertSee('Write queries are disabled');

        $this->assertSame('before', SystemSetting::get('console_key'));

        $this->actingAs($developer)
            ->post(route('dev.db-manager.sql.run'), [
                'query' => "UPDATE system_settings SET value = 'after' WHERE key = 'console_key'",
                'allow_write' => '1',
            ])
            ->assertOk()
            ->assertSee('Write query executed successfully');

        $this->assertSame('after', SystemSetting::get('console_key'));
    }

    public function test_invalid_table_and_backup_path_traversal_return_404(): void
    {
        $developer = User::factory()->developer()->create();

        $this->actingAs($developer)
            ->get(route('dev.db-manager.tables.browse', 'users; DROP TABLE users;--'))
            ->assertNotFound();

        $this->actingAs($developer)
            ->get(route('dev.db-manager.backups.download', '../database.sqlite'))
            ->assertNotFound();
    }

    public function test_csv_exports_work_for_table_and_read_only_query(): void
    {
        $developer = User::factory()->developer()->create();
        SystemSetting::query()->create(['key' => 'csv_key', 'value' => 'csv_value']);

        $tableCsv = $this->actingAs($developer)
            ->get(route('dev.db-manager.tables.export', 'system_settings'))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('csv_key', $tableCsv);
        $this->assertStringContainsString('csv_value', $tableCsv);

        $queryCsv = $this->actingAs($developer)
            ->post(route('dev.db-manager.sql.export'), [
                'query' => "SELECT key, value FROM system_settings WHERE key = 'csv_key'",
            ])
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('csv_key', $queryCsv);
        $this->assertStringContainsString('csv_value', $queryCsv);
    }

    public function test_file_backup_creation_download_and_pruning(): void
    {
        $dbFile = $this->tempDir.'/test.sqlite';
        touch($dbFile);
        config([
            'database.connections.sqlite_backup_test' => [
                'driver' => 'sqlite',
                'database' => $dbFile,
                'prefix' => '',
            ],
            'database_manager.max_backups' => 2,
        ]);

        DB::connection('sqlite_backup_test')->statement('CREATE TABLE sample (id INTEGER PRIMARY KEY, name TEXT)');
        DB::connection('sqlite_backup_test')->table('sample')->insert(['name' => 'voltcraft']);

        $service = new SqliteManagerService('sqlite_backup_test');

        $first = $service->createBackup('first');
        usleep(10000);
        $second = $service->createBackup('second');
        usleep(10000);
        $third = $service->createBackup('third');

        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertNotNull($third);

        $backups = $service->listBackups();
        $this->assertCount(2, $backups);

        $developer = User::factory()->developer()->create();
        $this->actingAs($developer)
            ->get(route('dev.db-manager.backups.download', $third))
            ->assertOk()
            ->assertDownload($third);
    }

    public function test_pragma_write_parenthesis_bypass_is_blocked_in_read_only_mode(): void
    {
        $developer = User::factory()->developer()->create();
        $service = app(SqliteManagerService::class);

        $this->assertFalse($service->isReadOnlyQuery('PRAGMA writable_schema(1)'));
        $this->assertFalse($service->isReadOnlyQuery('PRAGMA journal_mode(OFF)'));
        $this->assertFalse($service->isReadOnlyQuery('PRAGMA foreign_keys(0)'));
        $this->assertFalse($service->isReadOnlyQuery('PRAGMA user_version = 9'));
        $this->assertFalse($service->isReadOnlyQuery('SELECT 1; DROP TABLE users'));
        $this->assertFalse($service->isReadOnlyQuery("SELECT 'unclosed; DROP TABLE users"));

        $this->assertTrue($service->isReadOnlyQuery("PRAGMA table_info('users')"));
        $this->assertTrue($service->isReadOnlyQuery('PRAGMA journal_mode'));
        $this->assertTrue($service->isReadOnlyQuery('PRAGMA database_list;'));
        $this->assertTrue($service->isReadOnlyQuery('SELECT 1 -- note; still read only'));
        $this->assertTrue($service->isReadOnlyQuery('SELECT /* a; b */ 1; -- trailing'));

        $this->actingAs($developer)
            ->post(route('dev.db-manager.sql.run'), [
                'query' => 'PRAGMA writable_schema(1)',
            ])
            ->assertOk()
            ->assertSee('Write queries are disabled');

        $this->actingAs($developer)
            ->post(route('dev.db-manager.sql.run'), [
                'query' => 'PRAGMA user_version = 7',
                'allow_write' => '1',
            ])
            ->assertOk()
            ->assertSee('Write query executed successfully');

        $version = DB::selectOne('PRAGMA user_version')->user_version;
        $this->assertSame(7, (int) $version);
    }

    public function test_empty_strings_defaults_and_password_whitespace_are_preserved(): void
    {
        $developer = User::factory()->developer()->create();

        Schema::create('defaults_check', function ($table) {
            $table->id();
            $table->string('status')->default('active');
            $table->string('note')->nullable();
            $table->string('password')->nullable();
        });

        $this->actingAs($developer)
            ->get(route('dev.db-manager.rows.create', 'defaults_check'))
            ->assertOk()
            ->assertSee('Insert Row into defaults_check');

        $this->actingAs($developer)->post(route('dev.db-manager.rows.store', 'defaults_check'), [
            'values' => [
                'id' => '',
                'status' => '',
                'note' => '',
                'password' => '  padded-secret  ',
            ],
            'null_fields' => [],
            'hash_fields' => ['password'],
        ])->assertRedirect(route('dev.db-manager.tables.browse', 'defaults_check'));

        $row = DB::table('defaults_check')->sole();
        $this->assertSame('active', $row->status);
        $this->assertSame('', $row->note);
        $this->assertTrue(Hash::check('  padded-secret  ', $row->password));
    }

    public function test_array_query_params_and_nested_payloads_do_not_crash(): void
    {
        $developer = User::factory()->developer()->create();

        $this->actingAs($developer)
            ->get('/dev/db-manager/tables/users?dir[]=asc&per_page[]=10&page[]=2')
            ->assertOk();

        $this->actingAs($developer)
            ->get('/dev/db-manager/tables/users?filter_column[]=id&filter_operator[]=LIKE&filter_value[]=a')
            ->assertOk();

        $this->actingAs($developer)
            ->get('/dev/db-manager/tables/users/rows/edit?key[id][]=1')
            ->assertNotFound();

        $this->actingAs($developer)
            ->from(route('dev.db-manager.rows.create', 'users'))
            ->post(route('dev.db-manager.rows.store', 'users'), [
                'values' => ['name' => ['nested']],
            ])
            ->assertRedirect(route('dev.db-manager.rows.create', 'users'))
            ->assertSessionHas('error', 'Invalid form payload.');
    }

    public function test_duplicate_column_names_and_export_write_guard(): void
    {
        $developer = User::factory()->developer()->create();

        $this->actingAs($developer)
            ->post(route('dev.db-manager.sql.run'), [
                'query' => "SELECT 'first_val' AS id, 'second_val' AS id",
            ])
            ->assertOk()
            ->assertSee('id (2)')
            ->assertSee('first_val')
            ->assertSee('second_val');

        $this->actingAs($developer)
            ->from(route('dev.db-manager.sql'))
            ->post(route('dev.db-manager.sql.export'), [
                'query' => "DELETE FROM system_settings WHERE key = 'nope'",
            ])
            ->assertRedirect(route('dev.db-manager.sql'))
            ->assertSessionHas('error');
    }

    public function test_composite_primary_key_edit_view_and_audit_diff_normalization(): void
    {
        $auditLogPath = $this->tempDir.'/db-manager-audit.log';
        config(['logging.channels.db_manager.path' => $auditLogPath]);
        $developer = User::factory()->developer()->create();

        Schema::create('composite_items', function ($table) {
            $table->string('tenant');
            $table->integer('code');
            $table->integer('flag')->default(1);
            $table->string('label');
            $table->primary(['tenant', 'code']);
        });

        DB::table('composite_items')->insert([
            'tenant' => 'volt',
            'code' => 10,
            'flag' => 1,
            'label' => 'orig',
        ]);

        $this->actingAs($developer)
            ->get(route('dev.db-manager.rows.edit', [
                'table' => 'composite_items',
                'key' => ['tenant' => 'volt', 'code' => 10],
            ]))
            ->assertOk()
            ->assertSee('data-confirm="Permanently delete this row from composite_items?"', false)
            ->assertDontSee('onsubmit="return confirm(', false);

        $this->actingAs($developer)->put(route('dev.db-manager.rows.update', 'composite_items'), [
            'key' => ['tenant' => 'volt', 'code' => '10'],
            'values' => [
                'tenant' => 'volt',
                'code' => '10',
                'flag' => '1',
                'label' => 'renamed',
            ],
        ])->assertRedirect(route('dev.db-manager.tables.browse', 'composite_items'));

        $this->assertSame('renamed', DB::table('composite_items')->value('label'));

        $logContents = (string) file_get_contents($auditLogPath);
        $this->assertStringContainsString('"label":"renamed"', $logContents);
        $this->assertStringNotContainsString('"flag":', $logContents);
    }

    public function test_table_name_with_single_quote_and_old_input_repopulation(): void
    {
        $developer = User::factory()->developer()->create();

        DB::statement('CREATE TABLE "client\'s_notes" (id INTEGER PRIMARY KEY, body TEXT NOT NULL)');
        DB::table("client's_notes")->insert(['body' => 'hello']);

        $this->actingAs($developer)
            ->get(route('dev.db-manager.tables.browse', "client's_notes"))
            ->assertOk()
            ->assertSee('data-confirm=', false)
            ->assertDontSee('onsubmit="return confirm(', false);

        $this->actingAs($developer)
            ->from(route('dev.db-manager.rows.create', "client's_notes"))
            ->post(route('dev.db-manager.rows.store', "client's_notes"), [
                'values' => ['body' => 'kept_value'],
                'null_fields' => ['body'],
            ])
            ->assertRedirect(route('dev.db-manager.rows.create', "client's_notes"))
            ->assertSessionHasInput('values.body', 'kept_value')
            ->assertSessionHas('error');
    }
}
