<?php

return [

    'enabled' => (bool) env('DEVELOPER_DB_MANAGER_ENABLED', true),

    'backup_directory' => storage_path('app/backups'),

    'max_backups' => max(1, (int) env('DEVELOPER_DB_MANAGER_MAX_BACKUPS', 10)),

    'default_per_page' => 25,

    'allowed_per_page' => [25, 50, 100],

    'redacted_columns' => [
        'password',
        'remember_token',
        'fcm_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ],

    'system_tables' => [
        'users',
        'sessions',
        'cache',
        'cache_locks',
        'jobs',
        'failed_jobs',
        'migrations',
        'password_reset_tokens',
    ],

    'log_channel' => 'db_manager',

];
