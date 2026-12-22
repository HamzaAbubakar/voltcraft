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
}
