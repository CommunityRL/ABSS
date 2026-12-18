<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\ReportService;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** FR-20 status counts per period, and the audit trail (FR-19) for administrators. */
class ReportController extends Controller
{
    public function index(Request $request, ReportService $reports): View|StreamedResponse
    {
        $input = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'group' => ['nullable', 'in:employee,service'],
        ]);
        $timezone = config('booking.timezone');
        $from = $input['from'] ?? CarbonImmutable::now($timezone)->startOfMonth()->toDateString();
        $to = $input['to'] ?? Format::today();
        $group = $input['group'] ?? 'employee';

        $rows = $reports->statusCounts(CarbonImmutable::parse($from, $timezone), CarbonImmutable::parse($to, $timezone), $group);

        if ($request->query('format') === 'csv') {
            return response()->streamDownload(function () use ($rows, $group) {
                $out = fopen('php://output', 'w');
                fputcsv($out, [ucfirst($group), ...array_map(fn ($s) => $s->value, BookingStatus::cases()), 'total']);
                foreach ($rows as $row) {
                    // Leading =, +, - or @ would make a spreadsheet run the name as a formula (CSV injection).
                    $label = preg_match("/^[=+\-@\t\r]/", $row['label']) ? "'".$row['label'] : $row['label'];
                    fputcsv($out, [$label, ...array_values($row['counts']), $row['total']]);
                }
                fclose($out);
            }, "abss-report-$from-to-$to-by-$group.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('admin.reports', compact('rows', 'from', 'to', 'group'));
    }

    public function audit(): View
    {
        return view('admin.audit', ['logs' => AuditLog::with('actor')->orderByDesc('id')->paginate(50)]);
    }
}
