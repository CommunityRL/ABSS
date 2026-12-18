<?php

/*
 * One competing booking attempt, run as a separate OS process with its own MySQL
 * connection (TC-I06/TC-I07). Started by ConcurrentBookingTest; not a test itself.
 *
 * Usage: php book_worker.php <customerId> <employeeId> <serviceId> <startUtc "Y-m-d H:i:s"> <goAtUnixMicro>
 * Prints one JSON line: {"ok":true,"id":12} or {"ok":false,"error":"..."}.
 */

use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $customerId, $employeeId, $serviceId, $startUtc, $goAt] = $argv;

$customer = User::findOrFail($customerId);
$service = $app->make(BookingService::class);
$start = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $startUtc, 'UTC');

// Barrier: every worker has booted and connected; all fire at the same instant.
$wait = (float) $goAt - microtime(true);
if ($wait > 0) {
    usleep((int) ($wait * 1_000_000));
}

try {
    $booking = $service->create($customer, (int) $employeeId, (int) $serviceId, $start);
    echo json_encode(['ok' => true, 'id' => $booking->id]), PHP_EOL;
} catch (BusinessRuleException $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]), PHP_EOL;
}
