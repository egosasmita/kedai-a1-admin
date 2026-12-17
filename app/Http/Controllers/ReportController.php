<?php

namespace App\Http\Controllers;

use App\Services\OperationalReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Generator;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ReportController extends Controller
{
    public function index(Request $request, OperationalReportService $reports): View
    {
        $isAdmin = $request->user()->is_admin;
        $reportTypes = $isAdmin
            ? ['stock' => 'Stok', 'attendance' => 'Absensi', 'payroll' => 'Penggajian']
            : ['attendance' => 'Absensi', 'payroll' => 'Penggajian'];

        $selectedReport = $request->query('report');
        if ($selectedReport === null) {
            return view('reports.index', [
                'reportTypes' => $reportTypes,
                'selectedReport' => null,
            ]);
        }

        $input = $request->query();
        $input['period'] = $input['period'] ?? 'monthly';
        $rules = [
            'report' => ['required', Rule::in(array_keys($reportTypes))],
            'period' => ['required', Rule::in(['weekly', 'monthly', 'yearly'])],
        ];

        if ($input['period'] === 'weekly') {
            $input['start_date'] = $input['start_date'] ?? today()->startOfWeek(Carbon::MONDAY)->toDateString();
            $input['end_date'] = $input['end_date'] ?? today()->endOfWeek(Carbon::SUNDAY)->toDateString();
            $rules['start_date'] = ['required', 'date_format:Y-m-d', 'before_or_equal:end_date'];
            $rules['end_date'] = ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'];
        } elseif ($input['period'] === 'monthly') {
            $input['month'] = $input['month'] ?? now()->format('Y-m');
            $rules['month'] = ['required', 'date_format:Y-m'];
        } elseif ($input['period'] === 'yearly') {
            $input['year'] = $input['year'] ?? now()->year;
            $rules['year'] = ['required', 'integer', 'digits:4', 'min:2000', 'max:'.now()->year];
        }

        $validated = Validator::make($input, $rules)->validate();
        [$startsOn, $endsOn] = $this->dateRange($validated);
        [$previewHeaders, $previewRows, $summaryHeaders, $summaryRow] = $this->previewRows(
            $reports->rows(
                $validated['report'],
                $startsOn,
                $endsOn,
                $isAdmin,
                (int) $request->user()->id,
            ),
            $validated['report'],
        );

        return view('reports.index', [
            'reportTypes' => $reportTypes,
            'selectedReport' => $validated['report'],
            'selectedPeriod' => $validated['period'],
            'periodInputs' => $validated,
            'periodRange' => [$startsOn, $endsOn],
            'previewHeaders' => $previewHeaders,
            'previewRows' => $previewRows,
            'summaryHeaders' => $summaryHeaders,
            'summaryRow' => $summaryRow,
        ]);
    }

    public function download(Request $request, OperationalReportService $reports): BinaryFileResponse|StreamedResponse
    {
        $allowedReports = $request->user()->is_admin
            ? ['stock', 'attendance', 'payroll']
            : ['attendance', 'payroll'];

        $rules = [
            'report' => ['required', Rule::in($allowedReports)],
            'period' => ['required', Rule::in(['weekly', 'monthly', 'yearly'])],
            'format' => ['required', Rule::in(['csv', 'xlsx'])],
        ];

        if ($request->input('period') === 'weekly') {
            $rules['start_date'] = ['required', 'date_format:Y-m-d', 'before_or_equal:end_date'];
            $rules['end_date'] = ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'];
        } elseif ($request->input('period') === 'monthly') {
            $rules['month'] = ['required', 'date_format:Y-m'];
        } elseif ($request->input('period') === 'yearly') {
            $rules['year'] = ['required', 'integer', 'digits:4', 'min:2000', 'max:'.now()->year];
        }

        $validated = $request->validate($rules);
        [$startsOn, $endsOn] = $this->dateRange($validated);
        $periodName = $this->periodName($validated, $startsOn, $endsOn);
        $reportNames = ['stock' => 'stok', 'attendance' => 'absensi', 'payroll' => 'penggajian'];
        $filename = 'laporan-'.$reportNames[$validated['report']].'-'.$periodName.'.'.$validated['format'];
        $rows = $reports->rows(
            $validated['report'],
            $startsOn,
            $endsOn,
            $request->user()->is_admin,
            (int) $request->user()->id,
        );

        return $validated['format'] === 'csv'
            ? $this->csvDownload($rows, $filename)
            : $this->xlsxDownload($rows, $filename);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{string, string}
     */
    private function dateRange(array $validated): array
    {
        return match ($validated['period']) {
            'weekly' => [$validated['start_date'], $validated['end_date']],
            'monthly' => [
                Carbon::createFromFormat('!Y-m', $validated['month'])->startOfMonth()->toDateString(),
                Carbon::createFromFormat('!Y-m', $validated['month'])->endOfMonth()->toDateString(),
            ],
            'yearly' => [
                Carbon::createFromDate((int) $validated['year'], 1, 1)->startOfYear()->toDateString(),
                Carbon::createFromDate((int) $validated['year'], 1, 1)->endOfYear()->toDateString(),
            ],
        };
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function periodName(array $validated, string $startsOn, string $endsOn): string
    {
        return match ($validated['period']) {
            'weekly' => $startsOn.'-sampai-'.$endsOn,
            'monthly' => $validated['month'],
            'yearly' => (string) $validated['year'],
        };
    }

    /**
     * @return array{array<int, mixed>, list<array<int, mixed>>, array<int, mixed>|null, array<int, mixed>|null}
     */
    private function previewRows(Generator $rows, string $report): array
    {
        $rows->rewind();
        $summaryHeaders = null;
        $summaryRow = null;

        if ($report === 'payroll') {
            $summaryHeaders = $rows->current();
            $rows->next();
            $summaryRow = $rows->current();
            $rows->next();
            $rows->next();
        }

        $headers = $rows->current();
        $rows->next();
        $previewRows = [];

        while ($rows->valid() && count($previewRows) < 10) {
            $row = $rows->current();
            if ($row !== []) {
                $previewRows[] = $row;
            }
            $rows->next();
        }

        return [$headers, $previewRows, $summaryHeaders, $summaryRow];
    }

    /**
     * @param  iterable<array<int, mixed>>  $rows
     */
    private function csvDownload(iterable $rows, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                throw new \RuntimeException('Tidak dapat membuka stream untuk ekspor laporan.');
            }

            fwrite($output, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($output, array_map($this->escapeCsvCell(...), $row), ',', '"', '');
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  iterable<array<int, mixed>>  $rows
     */
    private function xlsxDownload(iterable $rows, string $filename): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'kedai-a1-report-');
        if ($path === false) {
            throw new \RuntimeException('Tidak dapat menyiapkan file sementara untuk laporan Excel.');
        }

        try {
            $writer = new Writer;
            $writer->openToFile($path);
            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues(array_map($this->safeSpreadsheetCell(...), $row)));
            }
            $writer->close();
        } catch (Throwable $exception) {
            if (is_file($path) && ! unlink($path)) {
                Log::warning('Gagal menghapus file laporan sementara setelah ekspor Excel gagal.', ['path' => $path]);
            }

            throw $exception;
        }

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function escapeCsvCell(mixed $value): string
    {
        $cell = (string) ($value ?? '');

        return preg_match('/^[\t\r ]*[=+\-@]/', $cell) === 1 ? "'".$cell : $cell;
    }

    private function safeSpreadsheetCell(mixed $value): null|bool|float|int|string
    {
        if (! is_string($value)) {
            return $value;
        }

        return preg_match('/^[\t\r ]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
