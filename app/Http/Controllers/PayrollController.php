<?php

namespace App\Http\Controllers;

use App\Models\PayrollEmployee;
use App\Models\PayrollImport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\IOFactory;

class PayrollController extends Controller
{
    private const COL_MAP = [
        'nip' => 'NIP',
        'rekening' => 'No Rekening',
        'nama' => 'Nama',
        'jabatan' => 'Jabatan',
        'departemen' => 'Departemen',
        'golongan' => 'Gol+Y:YH:AH',
        'hadir' => 'Hadir',
        'cuti' => 'C',
        'sakit' => 'S',
        'izin' => 'I',
        'alfa' => 'A',
        'tidak_hadir' => 'Tdk Hadir',
        'terlambat_menit' => 'Terlambat',
        'gaji_pokok' => 'Gaji Pokok',
        'gaji_2025_2026' => 'Gaji 2025-2026',
        'tunjangan_jabatan' => 'Tj Jabatan',
        'tunjangan_profesi' => 'Tj Profesi',
        'tunjangan_kinerja' => 'Tj Kinerja',
        'premi_cuti' => 'Premi dan cuti',
        'luar_kota' => 'Upah Luar Kota',
        'tambahan' => 'Tambahan',
        'kesehatan' => 'Kesehatan',
        'tanpa_izin' => 'Tanpa Izin',
        'terlambat_potongan' => 'Terlambat Potongan',
        'simpanan_wajib' => 'Potongan Simpanan wajib',
        'koperasi' => 'Potongan Angsuran Koperasi',
        'koperasi_ke' => 'ANGS KE',
        'bpjs' => 'Potongan BPJS',
        'bon' => 'Bon',
        'jumlah_gaji' => 'Jmlh Gaji',
        'total_gaji' => 'Jumlah',
        'lembur_biasa' => 'LEMBUR BIASA',
        'uth_2_jam' => 'UTH 2 Jam',
        'uth_4_jam' => 'UTH 4 jam',
        'lembur_libur' => 'LEMBUR LIBUR',
        'jumlah_iuran' => 'JLM IURAN',
        'ksi' => 'KSI',
        'tk' => 'TK',
        'email' => 'Email',
        'masa_kerja' => 'Masa Kerja',
        'jasa_2026' => 'Jasa',
    ];

    private const STRING_FIELDS = ['nip', 'rekening', 'nama', 'jabatan', 'departemen', 'golongan', 'email', 'masa_kerja'];

    private const INTEGER_FIELDS = [
        'hadir',
        'cuti',
        'sakit',
        'izin',
        'alfa',
        'tidak_hadir',
        'terlambat_menit',
        'koperasi_ke',
        'uth_2_jam',
        'uth_4_jam',
    ];

    public function form(Request $request): Response
    {
        return Inertia::render('Payroll/Upload', [
            'type' => 'salary',
            'recentImports' => PayrollImport::where('type', 'salary')
                ->latest()
                ->withCount('employees')
                ->limit(5)
                ->get(),
        ]);
    }

    public function index(): Response
    {
        return Inertia::render('Payroll/Index', [
            'type' => 'salary',
            'imports' => PayrollImport::where('type', 'salary')->latest()->withCount('employees')->get(),
        ]);
    }

    public function jasaForm(): Response
    {
        return Inertia::render('Payroll/Upload', [
            'type' => 'jasa_2026',
            'recentImports' => PayrollImport::where('type', 'jasa_2026')
                ->latest()
                ->withCount('employees')
                ->limit(5)
                ->get(),
        ]);
    }

    public function jasaIndex(): Response
    {
        return Inertia::render('Payroll/Index', [
            'type' => 'jasa_2026',
            'imports' => PayrollImport::where('type', 'jasa_2026')->latest()->withCount('employees')->get(),
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        ini_set('max_execution_time', 300);
        set_time_limit(300);

        $request->validate([
            'type' => 'nullable|string|in:salary,jasa_2026',
            'file' => [
                'required',
                'file',
                'max:51200',
                function ($attribute, $value, $fail) {
                    $ext = strtolower($value->getClientOriginalExtension());
                    if (! in_array($ext, ['xlsx', 'xlsm', 'xls'])) {
                        $fail('File harus berformat xlsx, xlsm, atau xls.');
                    }
                },
            ],
            'period' => 'required|string|max:50',
            'period_range' => 'required|string|max:100',
        ]);

        $filePath = $request->file('file')->getPathname();

        $reader = IOFactory::createReaderForFile($filePath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($filePath);

        $sheetName = trim((string) $request->input('sheet_name', ''));
        $sheet = $sheetName !== '' && $spreadsheet->sheetNameExists($sheetName)
            ? $spreadsheet->getSheetByName($sheetName)
            : $spreadsheet->getActiveSheet();
        $allRows = $sheet->toArray(
            null,
            true,
            true,
            true
        );

        if (empty($allRows)) {
            return back()->withErrors(['file' => 'File Excel kosong atau tidak terbaca.']);
        }

        $headerRow = $allRows[1] ?? [];
        $nameToLetters = [];
        foreach ($headerRow as $letter => $value) {
            $value = trim((string) ($value ?? ''));
            if ($value !== '') {
                $nameToLetters[strtolower($value)][] = $letter;
            }
        }

        $fieldToLetter = $this->resolveColumnLetters($nameToLetters);

        $type = $request->input('type', $request->route('type', 'salary'));
        $requiredColumns = $type === 'jasa_2026'
            ? ['nama', 'nip', 'departemen', 'masa_kerja', 'jasa_2026']
            : ['nama', 'email', 'nip'];

        foreach ($requiredColumns as $required) {
            if (! isset($fieldToLetter[$required])) {
                return back()->withErrors([
                    'file' => "Kolom '{$required}' tidak ditemukan di file Excel. Pastikan format file sudah benar.",
                ]);
            }
        }

        $dataRows = [];
        $namaLetter = $fieldToLetter['nama'];

        foreach ($allRows as $rowIndex => $row) {
            if ($rowIndex === 1) {
                continue;
            }

            $namaVal = trim((string) ($row[$namaLetter] ?? ''));
            if ($namaVal === '') {
                continue;
            }

            $dataRows[$rowIndex] = $row;
        }

        $totalRows = count($dataRows);

        if ($totalRows === 0) {
            return back()->withErrors(['file' => 'Tidak ada data karyawan yang ditemukan di file.']);
        }

        $import = PayrollImport::create([
            'file_name' => $request->file('file')->getClientOriginalName(),
            'type' => $type,
            'period' => strtoupper(trim($request->period)),
            'period_range' => trim($request->period_range),
            'sheet_name' => $sheet->getTitle(),
            'total_rows' => $totalRows,
            'status' => 'ready',
        ]);

        $batch = [];
        $rowNum = 0;

        foreach ($dataRows as $row) {
            $rowNum++;
            $record = [
                'payroll_import_id' => $import->id,
                'row_number' => $rowNum,
            ];

            foreach (self::COL_MAP as $field => $colName) {
                $letter = $fieldToLetter[$field] ?? null;
                $value = $letter ? ($row[$letter] ?? null) : null;

                if (in_array($field, self::STRING_FIELDS)) {
                    $record[$field] = trim((string) ($value ?? ''));
                } elseif (in_array($field, self::INTEGER_FIELDS)) {
                    $record[$field] = (int) $this->toFloat($value);
                } else {
                    $record[$field] = $this->toFloat($value);
                }
            }

            $batch[] = $record;

            if (count($batch) >= 100) {
                PayrollEmployee::insert($batch);
                $batch = [];
            }
        }

        if (! empty($batch)) {
            PayrollEmployee::insert($batch);
        }
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet, $allRows, $dataRows);

        return redirect()->route($type === 'jasa_2026' ? 'jasa-2026.detail' : 'payroll.detail', $import->id)
            ->with('success', $type === 'jasa_2026'
                ? "Berhasil import {$totalRows} karyawan untuk Jasa."
                : "Berhasil import {$totalRows} karyawan untuk payroll.");
    }

    /** @param array<string, list<string>> $nameToLetters
     * @return array<string, string>
     */
    private function resolveColumnLetters(array $nameToLetters): array
    {
        $usedCount = [];
        $result = [];

        foreach (self::COL_MAP as $field => $colName) {
            $idx = $usedCount[$colName] ?? 0;
            $usedCount[$colName] = $idx + 1;

            $letters = $nameToLetters[strtolower($colName)] ?? [];
            if ($field === 'jasa_2026' && $letters === []) {
                $letters = $nameToLetters['jasa 2026'] ?? [];
            }
            if (isset($letters[$idx])) {
                $result[$field] = $letters[$idx];
            }
        }

        return $result;
    }

    private function toFloat(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $str = trim((string) $value);
        if ($str === '') {
            return 0.0;
        }

        // Format Indonesia: titik ribuan + koma desimal → "1.500,75"
        if (str_contains($str, '.') && str_contains($str, ',')) {
            $str = str_replace('.', '', $str);  // hapus titik ribuan
            $str = str_replace(',', '.', $str); // ganti koma → titik desimal
        }
        // Hanya koma tanpa titik → "3,0" atau "500,00"
        elseif (str_contains($str, ',') && ! str_contains($str, '.')) {
            $str = str_replace(',', '.', $str);
        }
        // Hanya titik atau angka biasa → biarkan

        return is_numeric($str) ? (float) $str : 0.0;
    }

    public function detail(PayrollImport $import): Response
    {
        abort_unless($import->type === 'salary', 404);

        return $this->renderDetail($import);
    }

    public function jasaDetail(PayrollImport $import): Response
    {
        abort_unless($import->type === 'jasa_2026', 404);

        return $this->renderDetail($import);
    }

    private function renderDetail(PayrollImport $import): Response
    {
        return Inertia::render('Payroll/Detail', [
            'import' => $import,
            'employees' => $import->employees()->orderBy('row_number')->get(),
            'pendingJobsCount' => DB::table('jobs')->count(),
        ]);
    }

    private static function getPhpCliBinary(): string
    {
        if (defined('PHP_BINARY')) {
            $binary = PHP_BINARY;
            if (! preg_match('/(fpm|cgi)/i', basename($binary)) && file_exists($binary) && is_executable($binary)) {
                return $binary;
            }

            $cliCandidate = preg_replace('/php-(fpm|cgi)/i', 'php', $binary);
            $cliCandidate = str_replace(['sbin/php', 'sbin\\php'], ['bin/php', 'bin\\php'], $cliCandidate);
            if (file_exists($cliCandidate) && is_executable($cliCandidate)) {
                return $cliCandidate;
            }
        }

        if (defined('PHP_BINDIR')) {
            $cliBinary = PHP_BINDIR.(str_contains(PHP_OS, 'WIN') ? DIRECTORY_SEPARATOR.'php.exe' : DIRECTORY_SEPARATOR.'php');
            if (file_exists($cliBinary) && is_executable($cliBinary)) {
                return $cliBinary;
            }
        }

        $commonPaths = str_contains(PHP_OS, 'WIN')
            ? [
                'C:\\xampp\\php\\php.exe',
                'C:\\laragon\\bin\\php\\php-8.2.0-Win32-vs16-x64\\php.exe',
                'C:\\php\\php.exe',
            ]
            : [
                '/opt/homebrew/bin/php',
                '/usr/local/bin/php',
                '/usr/bin/php',
            ];

        foreach ($commonPaths as $path) {
            if (file_exists($path) && is_executable($path)) {
                return $path;
            }
        }

        return str_contains(PHP_OS, 'WIN') ? 'php.exe' : 'php';
    }

    public static function startBackgroundWorker(): void
    {
        $basePath = base_path();
        $artisanPath = $basePath.DIRECTORY_SEPARATOR.'artisan';
        $phpBinary = self::getPhpCliBinary();

        if (str_contains(PHP_OS, 'WIN')) {
            $cmd = sprintf('start /B "" %s %s queue:work --stop-when-empty --rest=1', escapeshellarg($phpBinary), escapeshellarg($artisanPath));
            $process = popen($cmd, 'r');
            if (is_resource($process)) {
                pclose($process);
            }
        } else {
            $cmd = sprintf('nohup %s %s queue:work --stop-when-empty --rest=1 > /dev/null 2>&1 &', escapeshellarg($phpBinary), escapeshellarg($artisanPath));
            exec($cmd);
        }
    }

    public function processQueue(): RedirectResponse
    {
        $pendingCount = DB::table('jobs')->count();

        if ($pendingCount === 0) {
            return back()->with('info', 'Tidak ada antrean email yang pending saat ini.');
        }

        try {
            self::startBackgroundWorker();
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal memicu worker antrean background: '.$e->getMessage());
        }

        return back()->with('success', "Worker antrean background berhasil dipemicu untuk {$pendingCount} email. Pengiriman berjalan di latar belakang secara otomatis sampai selesai.");
    }

    public function cancelQueue(): RedirectResponse
    {
        $pendingCount = DB::table('jobs')->count();

        if ($pendingCount === 0) {
            return back()->with('info', 'Tidak ada antrean email yang sedang berjalan untuk dibatalkan.');
        }

        try {
            DB::table('jobs')->truncate();
            PayrollImport::where('status', 'sending')->update(['status' => 'done']);
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal membatalkan antrean: '.$e->getMessage());
        }

        return back()->with('success', "Berhasil membatalkan dan membersihkan {$pendingCount} antrean email.");
    }

    public function exportPdf(PayrollEmployee $employee): \Illuminate\Http\Response
    {
        abort_unless($employee->import->type === 'salary', 404);

        return $this->downloadPdf($employee);
    }

    public function exportJasaPdf(PayrollEmployee $employee): \Illuminate\Http\Response
    {
        abort_unless($employee->import->type === 'jasa_2026', 404);

        return $this->downloadPdf($employee);
    }

    private function downloadPdf(PayrollEmployee $employee): \Illuminate\Http\Response
    {
        $pdf = Pdf::loadView('pdf.slip', [
            'employee' => $employee,
            'import' => $employee->import,
        ])->setPaper('a4', 'portrait');

        $nip = $employee->nip;
        $filename = $employee->import->type === 'jasa_2026'
            ? "SlipJasa_{$nip}_{$employee->import->period}.pdf"
            : "SlipGaji_{$nip}_{$employee->import->period}.pdf";

        return $pdf->download($filename);
    }

    public static function generateAndStorePayrollPdf(PayrollEmployee $employee): string
    {
        $pdf = Pdf::loadView('pdf.slip', [
            'employee' => $employee,
            'import' => $employee->import,
        ])->setPaper('a4', 'portrait');

        $nip = $employee->nip;
        $prefix = $employee->import->type === 'jasa_2026' ? 'jasa_2026' : 'payroll';
        $path = "{$prefix}/slip_{$employee->id}_{$nip}.pdf";
        Storage::put($path, $pdf->output());

        return $path;
    }

    public function destroy(PayrollImport $import): RedirectResponse
    {
        abort_unless($import->type === 'salary', 404);

        return $this->deleteImport($import);
    }

    public function destroyJasa(PayrollImport $import): RedirectResponse
    {
        abort_unless($import->type === 'jasa_2026', 404);

        return $this->deleteImport($import);
    }

    private function deleteImport(PayrollImport $import): RedirectResponse
    {
        foreach ($import->employees as $employee) {
            if ($employee->pdf_path && Storage::exists($employee->pdf_path)) {
                Storage::delete($employee->pdf_path);
            }
        }

        $import->delete();

        $label = $import->type === 'jasa_2026' ? 'Jasa' : 'payroll';

        return back()->with('success', "Data import {$label} berhasil dihapus.");
    }

    public function updateEmployee(Request $request, PayrollEmployee $employee): RedirectResponse
    {
        abort_unless($employee->import->type === 'salary', 404);

        $validated = $request->validate([
            'nip' => 'nullable|string|max:100',
            'rekening' => 'nullable|string|max:100',
            'nama' => 'required|string|max:255',
            'jabatan' => 'nullable|string|max:255',
            'departemen' => 'nullable|string|max:255',
            'golongan' => 'nullable|string|max:100',
            'email' => 'nullable|email|max:255',
            'masa_kerja' => 'nullable|string|max:100',
            'hadir' => 'nullable|integer|min:0',
            'cuti' => 'nullable|integer|min:0',
            'sakit' => 'nullable|integer|min:0',
            'izin' => 'nullable|integer|min:0',
            'alfa' => 'nullable|integer|min:0',
            'tidak_hadir' => 'nullable|integer|min:0',
            'terlambat_menit' => 'nullable|integer|min:0',
            'koperasi_ke' => 'nullable|integer|min:0',
            'uth_2_jam' => 'nullable|integer|min:0',
            'uth_4_jam' => 'nullable|integer|min:0',
            'gaji_pokok' => 'nullable|numeric|min:0',
            'gaji_2025_2026' => 'nullable|numeric|min:0',
            'tunjangan_jabatan' => 'nullable|numeric|min:0',
            'tunjangan_profesi' => 'nullable|numeric|min:0',
            'tunjangan_kinerja' => 'nullable|numeric|min:0',
            'premi_cuti' => 'nullable|numeric|min:0',
            'luar_kota' => 'nullable|numeric|min:0',
            'tambahan' => 'nullable|numeric|min:0',
            'kesehatan' => 'nullable|numeric|min:0',
            'tanpa_izin' => 'nullable|numeric|min:0',
            'terlambat_potongan' => 'nullable|numeric|min:0',
            'simpanan_wajib' => 'nullable|numeric|min:0',
            'koperasi' => 'nullable|numeric|min:0',
            'bpjs' => 'nullable|numeric|min:0',
            'bon' => 'nullable|numeric|min:0',
            'jumlah_gaji' => 'nullable|numeric|min:0',
            'total_gaji' => 'nullable|numeric|min:0',
            'jasa_2026' => 'nullable|numeric|min:0',
            'lembur_biasa' => 'nullable|numeric|min:0',
            'lembur_libur' => 'nullable|numeric|min:0',
            'jumlah_iuran' => 'nullable|numeric|min:0',
            'ksi' => 'nullable|numeric|min:0',
            'tk' => 'nullable|numeric|min:0',
        ]);

        $payload = $validated;

        if ($employee->pdf_path && Storage::exists($employee->pdf_path)) {
            Storage::delete($employee->pdf_path);
            $payload['pdf_path'] = null;
        }

        $employee->update($payload);

        return back()->with('success', "Data karyawan '{$employee->nama}' berhasil diperbarui.");
    }

    public function destroyEmployee(PayrollEmployee $employee): RedirectResponse
    {
        abort_unless($employee->import->type === 'salary', 404);

        return $this->deleteEmployee($employee);
    }

    public function destroyJasaEmployee(PayrollEmployee $employee): RedirectResponse
    {
        abort_unless($employee->import->type === 'jasa_2026', 404);

        return $this->deleteEmployee($employee);
    }

    private function deleteEmployee(PayrollEmployee $employee): RedirectResponse
    {
        if ($employee->pdf_path && Storage::exists($employee->pdf_path)) {
            Storage::delete($employee->pdf_path);
        }

        $import = $employee->import;
        $nama = $employee->nama;

        $employee->delete();

        if ($import) {
            $import->decrement('total_rows');
        }

        return back()->with('success', "Data karyawan '{$nama}' berhasil dihapus.");
    }
}
