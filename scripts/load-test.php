<?php

/*
 * NFR-02 load test: N concurrent virtual users against a running ABSS instance seeded
 * with PerformanceSeeder. Reports 50th/95th percentile and maximum response times for
 * catalog, availability, own-booking and admin-list requests (SDD 10.6).
 *
 *   php scripts/load-test.php [--url=http://127.0.0.1:8000] [--users=20] [--seconds=60] [--think=0]
 *
 * Each virtual user is a separate PHP process with its own session, so requests really
 * overlap. 2 of the users are administrators, the rest customers. --think adds a pause
 * (ms) between requests; 0 = back-to-back requests (worst case).
 *
 * --url may list several servers separated by commas; users are spread over them in turn.
 * On Windows `php artisan serve` handles one request at a time, so N servers on N ports
 * approximate a production pool of N PHP workers (PHP-FPM / Apache).
 * Results are printed and saved to storage/app/perf/<timestamp>.json.
 */

$options = getopt('', ['url::', 'users::', 'seconds::', 'think::', 'worker::', 'start::']) + [
    'url' => 'http://127.0.0.1:8000', 'users' => 20, 'seconds' => 60, 'think' => 0,
];

isset($options['worker']) ? worker($options) : master($options);

function master(array $o): void
{
    $users = (int) $o['users'];
    $startAt = microtime(true) + 5; // all users log in first, then start together

    $urls = explode(',', $o['url']);

    $procs = [];
    for ($i = 1; $i <= $users; $i++) {
        $url = $urls[($i - 1) % count($urls)];
        $cmd = [PHP_BINARY, __FILE__, "--worker=$i", "--url=$url", "--seconds={$o['seconds']}", "--think={$o['think']}", "--start=$startAt"];
        $procs[$i] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $outputs[$i] = $pipes;
    }

    $samples = [];
    $failedUsers = 0;
    foreach ($procs as $i => $proc) {
        $out = stream_get_contents($outputs[$i][1]);
        $err = stream_get_contents($outputs[$i][2]);
        proc_close($proc);
        $result = json_decode($out, true);
        if (! is_array($result)) {
            fwrite(STDERR, "User $i failed: $err $out\n");
            $failedUsers++;

            continue;
        }
        array_push($samples, ...$result);
    }

    $byType = ['ALL' => $samples];
    foreach ($samples as $s) {
        $byType[$s['type']][] = $s;
    }

    $report = [];
    printf("\n%-22s %7s %7s %9s %9s %9s %7s\n", 'Request', 'Count', 'Errors', 'p50 ms', 'p95 ms', 'max ms', 'Req/s');
    foreach ($byType as $type => $list) {
        $ms = array_column($list, 'ms');
        sort($ms);
        $row = [
            'count' => count($ms),
            'errors' => count(array_filter($list, fn ($s) => $s['status'] !== 200)),
            'p50_ms' => percentile($ms, 50),
            'p95_ms' => percentile($ms, 95),
            'max_ms' => $ms ? max($ms) : 0,
            'within_2s_pct' => $ms ? round(100 * count(array_filter($ms, fn ($v) => $v <= 2000)) / count($ms), 2) : 0,
        ];
        $report[$type] = $row;
        printf("%-22s %7d %7d %9.0f %9.0f %9.0f %7.1f\n", $type, $row['count'], $row['errors'], $row['p50_ms'], $row['p95_ms'], $row['max_ms'], $row['count'] / $o['seconds']);
    }

    $all = $report['ALL'];
    // A run where not every user took part did not apply the specified load: it proves nothing.
    $verdict = match (true) {
        $failedUsers > 0 => "INVALID ($failedUsers of $users users did not run)",
        $all['errors'] === 0 && $all['within_2s_pct'] >= 95 => 'PASS',
        default => 'FAIL',
    };
    printf("\nNFR-02 (>= 95%% of requests within 2.0 s, no errors, all %d users active): %s (%.2f%% within 2 s)\n", $users, $verdict, $all['within_2s_pct']);

    $dir = dirname(__DIR__).'/storage/app/perf';
    @mkdir($dir, 0777, true);
    $file = $dir.'/'.gmdate('Ymd-His').'.json';
    file_put_contents($file, json_encode([
        'executed_at_utc' => gmdate('c'), 'servers' => $urls, 'users' => $users, 'seconds' => (int) $o['seconds'],
        'think_ms' => (int) $o['think'], 'php' => PHP_VERSION, 'os' => php_uname(), 'verdict' => $verdict, 'results' => $report,
    ], JSON_PRETTY_PRINT));
    echo "Saved $file\n";
    exit($verdict === 'PASS' ? 0 : 1);
}

function worker(array $o): void
{
    $id = (int) $o['worker'];
    $isAdmin = $id <= 2;
    $email = $isAdmin ? 'admin@perf.test' : 'customer'.$id.'@perf.test';
    $jar = tempnam(sys_get_temp_dir(), 'abss-jar');

    // Log in through the real form (CSRF token included); not part of the measurement.
    $page = request($o['url'].'/login', $jar)['body'];
    preg_match('/name="_token" value="([^"]+)"/', $page, $m);
    $login = request($o['url'].'/login', $jar, ['_token' => $m[1] ?? '', 'email' => $email, 'password' => 'password']);
    if ($login['status'] !== 302) {
        fwrite(STDERR, "login failed for $email: HTTP {$login['status']}");
        exit(1);
    }

    $date = (new DateTimeImmutable('now', new DateTimeZone('Europe/Riga')))->modify('+'.(1 + $id % 14).' days')->format('Y-m-d');
    $employee = 2 + ($id % 20); // perf employee ids are 2..21
    $service = 1 + (($employee - 2) % 10); // always one the employee offers
    $plan = $isAdmin
        ? ['admin bookings' => '/admin/bookings', 'admin filtered' => "/admin/bookings?status=confirmed&employee=$employee", 'admin report' => '/admin/reports']
        : ['catalog' => '/', 'availability' => "/availability?service=$service&employee=$employee&date=$date", 'my bookings' => '/my/bookings'];

    $wait = (float) $o['start'] - microtime(true); // shared start time from the master
    if ($wait > 0) {
        usleep((int) ($wait * 1e6));
    }

    $samples = [];
    $end = microtime(true) + (int) $o['seconds'];
    while (microtime(true) < $end) {
        foreach ($plan as $type => $path) {
            $t = microtime(true);
            $status = request($o['url'].$path, $jar)['status'];
            $samples[] = ['type' => $type, 'ms' => round((microtime(true) - $t) * 1000, 1), 'status' => $status];
            if ($o['think'] > 0) {
                usleep((int) $o['think'] * 1000);
            }
        }
    }

    @unlink($jar);
    echo json_encode($samples);
}

/** @return array{status: int, body: string} */
function request(string $url, string $jar, ?array $post = null): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 30,
    ]);
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = (string) curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    return ['status' => $status, 'body' => $body];
}

function percentile(array $sorted, int $p): float
{
    if (! $sorted) {
        return 0;
    }

    return $sorted[(int) max(0, ceil($p / 100 * count($sorted)) - 1)];
}
