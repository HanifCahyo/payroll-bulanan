<?php

namespace Tests\Feature;

use App\Mail\PayrollSlipMail;
use App\Models\PayrollEmployee;
use App\Models\PayrollImport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class Jasa2026ImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_imports_jasa_2026_without_an_email_column(): void
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['nip', 'nama', 'departemen', 'masa kerja', 'jasa'],
            ['00123', 'Hanif', 'Produksi', '12 tahun', 1500000],
        ]);

        $path = tempnam(sys_get_temp_dir(), 'jasa-2026-');
        (new Xlsx($spreadsheet))->save($path);
        $content = file_get_contents($path);
        unlink($path);
        $spreadsheet->disconnectWorksheets();

        $response = $this->actingAs(User::factory()->create())->post(route('jasa-2026.upload'), [
            'type' => 'jasa_2026',
            'file' => UploadedFile::fake()->createWithContent('jasa-2026.xlsx', $content),
            'period' => '2026',
            'period_range' => '1 Januari - 10 Desember 2026',
        ]);

        $import = PayrollImport::query()->firstOrFail();

        $response->assertRedirect(route('jasa-2026.detail', $import));
        $this->assertSame(
            "/jasa-2026/{$import->id}",
            route('jasa-2026.detail', $import, false),
        );
        $this->assertSame(
            "/jasa-2026/{$import->id}/email",
            route('jasa-2026.email.bulk', $import, false),
        );
        $response = $this->get(route('jasa-2026.detail', $import));
        $response->assertOk();
        $this->get(route('payroll.detail', $import))->assertNotFound();
        $this->assertSame('jasa_2026', $import->type);
        $this->assertDatabaseHas('payroll_employees', [
            'nip' => '00123',
            'nama' => 'Hanif',
            'departemen' => 'Produksi',
            'masa_kerja' => '12 tahun',
            'jasa_2026' => 1500000,
            'email' => '',
        ]);
        $employee = $import->employees()->firstOrFail();
        $this->assertInstanceOf(PayrollEmployee::class, $employee);
        $this->get(route('jasa-2026.pdf', $employee))->assertOk();
        $this->get(route('payroll.pdf', $employee))->assertNotFound();

        $slip = view('pdf.slip', ['employee' => $employee])->render();

        $this->assertStringContainsString('SLIP JASA', $slip);
        $this->assertStringContainsString('1 Januari - 10 Desember 2026', $slip);
        $this->assertStringContainsString('Masa Kerja', $slip);
        $this->assertStringContainsString('>Jasa</td>', $slip);
        $this->assertStringNotContainsString('Gaji Pokok Kehadiran', $slip);

        $mail = new PayrollSlipMail($employee, 'jasa_2026/slip.pdf', PayrollSlipMail::TYPE_JASA_2026);

        $this->assertSame(
            'SLIP JASA 2026_Hanif_PT. Gading Gadjah Mada',
            $mail->envelope()->subject,
        );
        $this->assertSame('emails.jasa', $mail->content()->view);
        $this->assertStringContainsString('Slip Jasa', $mail->render());
        $this->assertStringContainsString('2026', $mail->render());
        $this->assertStringContainsString('ATAS BERKAT ROHMAT ALLOH YANG MAHA KUASA', $mail->render());
    }
}
