<?php

use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use App\Support\BackupArchive;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/*
 * TC-I21 / NFR-10: back up the (committed) test database with mysqldump, restore it into
 * an isolated database and compare. Uses the real mysqldump/mysql binaries.
 */

beforeEach(function () {
    $this->backupDir = storage_path('framework/testing/backups');
    File::deleteDirectory($this->backupDir);
    config(['backup.path' => $this->backupDir, 'backup.key' => base64_encode(random_bytes(32))]);
    $this->target = config('database.connections.mysql.database').'_restore';
});

afterEach(function () {
    DB::statement("DROP DATABASE IF EXISTS `{$this->target}`");
    File::deleteDirectory($this->backupDir);
});

test('TC-I21 an encrypted backup restores into an isolated database with identical data', function () {
    $service = Service::factory()->create(['name' => 'Restorable service']);
    $customer = User::factory()->create(['email' => 'restore-check@example.test']);
    $booking = Booking::factory()->create(['customer_id' => $customer->id, 'service_id' => $service->id]);

    $this->artisan('abss:backup')->assertSuccessful();
    $file = File::glob($this->backupDir.'/abss-*.sql.enc')[0];

    // Encrypted at rest: personal data must not be readable in the file.
    expect(file_get_contents($file))->not->toContain('restore-check@example.test');

    $this->artisan('abss:restore', ['file' => $file, '--database' => $this->target])
        ->expectsOutputToContain('verified')
        ->assertSuccessful();

    // Representative row comparison (SDD 15.2): the booking is byte-identical after restore.
    $original = (array) DB::table('bookings')->where('id', $booking->id)->first();
    $restored = (array) DB::connection()->table("{$this->target}.bookings")->where('id', $booking->id)->first();
    expect($restored)->toBe($original);
});

test('restore refuses to overwrite the live database without --force', function () {
    $this->artisan('abss:backup')->assertSuccessful();
    $file = File::glob($this->backupDir.'/abss-*.sql.enc')[0];

    $this->artisan('abss:restore', ['file' => $file, '--database' => config('database.connections.mysql.database')])
        ->expectsOutputToContain('Refusing')
        ->assertFailed();
});

test('a wrong key or a tampered file cannot be restored', function () {
    $sealed = BackupArchive::seal(['counts' => []], 'SELECT 1;', config('backup.key'));

    expect(fn () => BackupArchive::open($sealed, base64_encode(random_bytes(32))))->toThrow(RuntimeException::class, 'Decryption failed')
        ->and(fn () => BackupArchive::open(substr_replace($sealed, 'X', -5, 1), config('backup.key')))->toThrow(RuntimeException::class, 'Decryption failed');
});
