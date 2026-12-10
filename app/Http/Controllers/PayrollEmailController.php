<?php

namespace App\Http\Controllers;

use App\Jobs\SendPayrollSlipJob;
use App\Mail\PayrollSlipMail;
use App\Models\MailConfiguration;
use App\Models\PayrollEmployee;
use App\Models\PayrollImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class PayrollEmailController extends Controller
{
    private const TYPE_PAYROLL = PayrollSlipMail::TYPE_PAYROLL;

    private const TYPE_JASA_2026 = PayrollSlipMail::TYPE_JASA_2026;

    public function sendOne(PayrollEmployee $employee): RedirectResponse
    {
        abort_unless($employee->import->type === 'salary', 404);

        return $this->sendSingleDocument($employee, $this->documentType($employee->import));
    }

    public function sendJasaOne(PayrollEmployee $employee): RedirectResponse
    {
        abort_unless($employee->import->type === 'jasa_2026', 404);

        return $this->sendSingleDocument($employee, self::TYPE_JASA_2026);
    }

    public function sendBulk(Request $request, PayrollImport $import): RedirectResponse
    {
        abort_unless($import->type === 'salary', 404);

        return $this->dispatchBulkDocument($request, $import, $this->documentType($import));
    }

    public function sendJasaBulk(Request $request, PayrollImport $import): RedirectResponse
    {
        abort_unless($import->type === 'jasa_2026', 404);

        return $this->dispatchBulkDocument($request, $import, self::TYPE_JASA_2026);
    }

    private function sendSingleDocument(PayrollEmployee $employee, string $documentType): RedirectResponse
    {
        if (empty($employee->email)) {
            return back()->with('error', 'Email karyawan kosong.');
        }

        $config = MailConfiguration::getActiveWithQuota();
        if (! $config) {
            return back()->with('error', 'Belum ada konfigurasi SMTP yang aktif atau kuota email hari ini sudah penuh. Silakan atur konfigurasi email di menu SMTP Config.');
        }

        MailConfiguration::applyToMailer($config);

        try {
            $pdfPath = PayrollController::generateAndStorePayrollPdf($employee);
            Mail::to($employee->email)->send(new PayrollSlipMail($employee, $pdfPath, $documentType));
        } catch (TransportExceptionInterface $e) {
            return back()->with('error', 'Autentikasi SMTP gagal. Untuk Gmail gunakan App Password 16 karakter, bukan password biasa, dan pastikan 2FA aktif.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal mengirim email: '.$e->getMessage());
        }

        $employee->update(['email_sent' => true, 'email_sent_at' => now()]);
        $config->incrementSentCount();

        return back()->with('success', $this->singleSuccessMessage($employee->email, $documentType, $config->name));
    }

    private function dispatchBulkDocument(Request $request, PayrollImport $import, string $documentType): RedirectResponse
    {
        $request->validate([
            'from' => 'required|integer|min:1',
            'to' => 'required|integer|gte:from',
        ]);

        $employees = $import->employees()
            ->whereBetween('row_number', [$request->from, $request->to])
            ->where('email_sent', false)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->orderBy('row_number')
            ->get();

        if ($employees->isEmpty()) {
            return back()->with('info', 'Tidak ada email yang perlu dikirim.');
        }

        $totalDispatched = 0;

        foreach ($employees as $employee) {
            $config = MailConfiguration::getActiveWithQuota();

            if (! $config) {
                break;
            }

            SendPayrollSlipJob::dispatch($employee, $config->id, $documentType);

            $config->incrementSentCount();
            $totalDispatched++;
        }

        $import->update(['status' => 'sending']);

        if ($totalDispatched > 0) {
            PayrollController::startBackgroundWorker();
        }

        $message = $this->bulkSuccessMessage($totalDispatched, $employees->count(), $documentType);

        return back()->with('success', $message);
    }

    private function singleSuccessMessage(string $email, string $documentType, string $configName): string
    {
        $documentLabel = $this->documentLabel($documentType);

        return "Email {$documentLabel} terkirim ke {$email} via {$configName}";
    }

    private function bulkSuccessMessage(int $totalDispatched, int $totalEmployees, string $documentType): string
    {
        $message = "Berhasil dispatch {$totalDispatched} job email {$this->documentLabel($documentType)}.";
        if ($totalDispatched < $totalEmployees) {
            $message .= ' ('.($totalEmployees - $totalDispatched).' tertunda karena quota penuh)';
        }

        return $message;
    }

    private function documentType(PayrollImport $import): string
    {
        return $import->type === 'jasa_2026' ? self::TYPE_JASA_2026 : self::TYPE_PAYROLL;
    }

    private function documentLabel(string $documentType): string
    {
        return $documentType === self::TYPE_JASA_2026 ? 'slip Jasa' : 'slip gaji';
    }
}
