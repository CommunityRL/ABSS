<?php

/*
 * Database backup settings (NFR-10, SDD 15.2).
 */
return [
    // Keep this on storage separate from the database host in production.
    'path' => env('BACKUP_PATH') ?: storage_path('app/backups'),

    // base64 of 32 random bytes: php -r "echo base64_encode(random_bytes(32));"
    // Store a copy outside the server: without it, backups cannot be decrypted.
    'key' => env('BACKUP_KEY'),

    // Provisional retention for daily backups (SDD 15.2).
    'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),

    'mysqldump' => env('MYSQLDUMP_BINARY', 'mysqldump'),
    'mysql' => env('MYSQL_BINARY', 'mysql'),
];
