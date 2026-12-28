<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Stamper\InvoiceReader;
use App\Services\Stamper\StampPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;
use ZipArchive;

class InvoiceStamperTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/stamper-test-' . uniqid();
        File::makeDirectory($this->folder);
        config(['stamper.path' => $this->folder . '/data']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  Fixtures
    // ──────────────────────────────────────────────────────────────────────────

    private function upload(string $name, string $content): UploadedFile
    {
        $path = $this->folder . '/' . uniqid() . '.tmp';
        File::put($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    /** A small PDF laid out like an ACT invoice. */
    private function invoice(string $bl, string $name = 'F2026000001.pdf', int $pages = 1): UploadedFile
    {
        $pdf = new StampPdf();
        for ($n = 1; $n <= $pages; $n++) {
            $pdf->AddPage();
            $pdf->setFont('helvetica', '', 10);
            $pdf->Text(442, 60, '#' . pathinfo($name, PATHINFO_FILENAME));
            $pdf->Text(38, 185, 'Bill of Lading');
            if ($bl !== '') {
                $pdf->Text(158, 185, $bl);
            }
            $pdf->Text(308, 185, 'Vessel Name');
            $pdf->Text(123, 416, 'Net Invoice Amount');
            $pdf->Line(36, 431, 557, 431);
            $pdf->Text(38, 780, 'Page :1');
        }

        return $this->upload($name, $pdf->Output('', 'S'));
    }

    private function sheet(array $rows): UploadedFile
    {
        $path   = $this->folder . '/' . uniqid() . '.xlsx';
        $writer = new Writer();
        $writer->openToFile($path);
        foreach ($rows as [$bl, $reference, $merchant]) {
            $writer->addRow(Row::fromValues(['', '', $bl, $reference, $merchant]));
        }
        $writer->close();

        return new UploadedFile($path, 'master.xlsx', null, null, true);
    }

    /** Start a batch and upload invoices; returns the batch id. */
    private function batch(User $user, array $rows, array $invoices): string
    {
        $urls = $this->actingAs($user)
            ->post('/stamper', ['excel' => $this->sheet($rows)], ['Accept' => 'application/json'])
            ->assertOk()->json();

        $this->post($urls['upload_url'], ['pdfs' => $invoices], ['Accept' => 'application/json'])->assertOk();

        return basename($urls['review_url']);
    }

    /** @return array<string, string> file name => content */
    private function download(string $job, array $items): array
    {
        $response = $this->postJson("/stamper/$job/download", ['items' => $items])->assertOk();

        $zip = new ZipArchive();
        $zip->open($response->baseResponse->getFile()->getPathname());
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();

        return $files;
    }

    private function items(string $job): array
    {
        return File::json("$this->folder/data/jobs/$job/job.json")['items'];
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  Access
    // ──────────────────────────────────────────────────────────────────────────

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/stamper')->assertRedirect('/');
        $this->post('/stamper')->assertRedirect('/');
    }

    public function test_any_user_can_open_the_page_from_the_sidebar(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]));

        $this->get('/analytics')->assertSee(route('stamper.index'));
        $this->get('/stamper')->assertOk()->assertSee('لم يُرفع أي ملف إكسل بعد');
    }

    public function test_batch_is_visible_only_to_its_owner(): void
    {
        $job = $this->batch(User::factory()->create(), [['MEDU1', '1', 'أ']], [$this->invoice('MEDU1')]);
        $this->get("/stamper/$job")->assertOk();

        $this->actingAs(User::factory()->create());
        $this->get("/stamper/$job")->assertNotFound();
        $this->postJson("/stamper/$job/download", ['items' => [['merchant' => 'أ']]])->assertNotFound();
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  Matching
    // ──────────────────────────────────────────────────────────────────────────

    public function test_invoices_are_matched_by_bill_of_lading(): void
    {
        $job = $this->batch(User::factory()->create(), [
            ['BL', 'المرجع', 'التاجر'],
            ['medu sf-687819', 65498, 'سنيورة/'],
            ['MSCU111222', '1', 'الأول'],
            ['MSCU111222', '2', 'الثاني'],
            ['12345678', '3', 'بدون بادئة'],
        ], [
            $this->invoice('MEDUSF687819', 'F1.pdf'),
            $this->invoice('MSCU111222', 'F2.pdf'),
            $this->invoice('COSU12345678', 'F3.pdf'),
            $this->invoice('NONE999', 'F4.pdf'),
            $this->invoice('', 'F5.pdf'),
            $this->upload('F6.pdf', 'not a pdf'),
        ]);

        $items = $this->items($job);
        $this->assertSame(['ok', 'multiple', 'ok', 'missing', 'error', 'error'], array_column($items, 'status'));
        $this->assertSame(['سنيورة', '65498'], [$items[0]['merchant'], $items[0]['reference']]);
        $this->assertSame('F1', $items[0]['invoice_no']);
        $this->assertCount(2, $items[1]['matches']);
        $this->assertSame('3', $items[2]['reference']);

        $this->get("/stamper/$job")->assertOk()->assertSee('سنيورة')->assertSee('أكثر من نتيجة: 1');
    }

    public function test_later_uploads_are_added_to_the_same_batch(): void
    {
        $job = $this->batch(User::factory()->create(), [['A1', '1', 'أ']], [$this->invoice('A1', 'F1.pdf')]);
        $this->post("/stamper/$job/invoices", ['pdfs' => [$this->invoice('A1', 'F2.pdf')]])->assertOk();

        $this->assertSame(['F1.pdf', 'F2.pdf'], array_column($this->items($job), 'original'));
    }

    public function test_excel_is_required_once_and_a_bad_file_keeps_the_old_one(): void
    {
        $this->actingAs(User::factory()->create());
        $this->postJson('/stamper')->assertStatus(422)->assertJson(['message' => 'ارفع ملف الإكسل أولاً']);

        $this->batch(User::factory()->create(), [['A1', '1', 'أ']], [$this->invoice('A1')]);
        $this->post('/stamper', ['excel' => $this->upload('bad.xlsx', 'junk')], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJson(['message' => 'تعذّر فتح ملف الإكسل']);
        $this->post('/stamper', ['excel' => $this->sheet([['x', 'y', 'z']])], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->postJson('/stamper')->assertOk();
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  Stamping
    // ──────────────────────────────────────────────────────────────────────────

    public function test_zip_holds_stamped_invoices_and_a_report(): void
    {
        $job = $this->batch(User::factory()->create(), [['A1', '1', 'أ']], [
            $this->invoice('A1', 'فاتورة 1.pdf', 2),
            $this->invoice('A1', 'فاتورة 1.pdf'),
            $this->invoice('A1', 'skipped.pdf'),
            $this->invoice('A1', 'empty.pdf'),
            $this->invoice('A1', 'long.pdf'),
        ]);

        $files = $this->download($job, [
            ['merchant' => 'سنيورة', 'reference' => '65498', 'skip' => false],
            ['merchant' => '', 'reference' => '7', 'skip' => false],
            ['merchant' => 'سنيورة', 'reference' => '65498', 'skip' => true],
            ['merchant' => '', 'reference' => '', 'skip' => false],
            ['merchant' => str_repeat('ش', 200), 'reference' => '1', 'skip' => false],
        ]);

        $this->assertSame(['04_فاتورة_1.pdf', '05_فاتورة_1_2.pdf', 'report.txt'], array_keys($files));
        $this->assertStringContainsString("سنيورة\t65498", $files['report.txt']);
        $this->assertStringContainsString('النص أطول من المساحة المتاحة', $files['report.txt']);

        // The result still reads as the same invoice, now marked as stamped, with all its pages
        $path = "$this->folder/out.pdf";
        File::put($path, $files['04_فاتورة_1.pdf']);
        $info = app(InvoiceReader::class)->read($path);
        $this->assertSame('', $info->error);
        $this->assertSame('A1', $info->billOfLading);
        $this->assertTrue($info->alreadyStamped);
        $this->assertSame(2, (new StampPdf())->setSourceFile($path));
    }

    public function test_an_already_stamped_invoice_is_excluded_by_default(): void
    {
        $user  = User::factory()->create();
        $job   = $this->batch($user, [['A1', '1', 'أ']], [$this->invoice('A1', 'F1.pdf')]);
        $this->assertFalse($this->items($job)[0]['already_stamped']);
        $files = $this->download($job, [['merchant' => 'أ', 'reference' => '1']]);

        $job = $this->batch($user, [['A1', '1', 'أ']], [$this->upload('F1.pdf', $files['F1.pdf'])]);
        $this->assertTrue($this->items($job)[0]['already_stamped']);
        $this->get("/stamper/$job")->assertSee('مختومة سابقاً (مستثناة): 1')->assertSee('checked', false);
    }

    public function test_invoices_with_the_same_bill_of_lading_are_kept_together_in_order(): void
    {
        $job = $this->batch(User::factory()->create(), [['A1', '1', 'أ'], ['B2', '2', 'ب']], [
            $this->invoice('A1', 'F10.pdf'),
            $this->invoice('B2', 'F5.pdf'),
            $this->invoice('', 'F7.pdf'),
            $this->invoice('a-1', 'F9.pdf'),
            $this->invoice('A1', 'F8.pdf'),
            $this->invoice('', 'F6.pdf'),
        ]);

        $this->get("/stamper/$job")->assertOk()
            ->assertSeeInOrder(['title="F8.pdf"', 'title="F9.pdf"', 'title="F10.pdf"', 'title="F5.pdf"', 'title="F7.pdf"', 'title="F6.pdf"'], false)
            ->assertSeeInOrder(['فاتورة 1 من 3', 'فاتورة 2 من 3', 'فاتورة 3 من 3'])
            ->assertViewHas('items', fn ($items) => $items->keys()->all() === [4, 3, 0, 1, 2, 5]);

        // Input is keyed by upload index: each invoice must get its own values
        $files = $this->download($job, [
            4 => ['merchant' => '', 'reference' => 'R8'],
            3 => ['merchant' => '', 'reference' => 'R9'],
            0 => ['merchant' => '', 'reference' => 'R10'],
            1 => ['merchant' => '', 'reference' => 'R5'],
        ]);
        $this->assertSame(['01_F8.pdf', '02_F9.pdf', '03_F10.pdf', '04_F5.pdf', 'report.txt'], array_keys($files));
        foreach (['F8.pdf' => 'R8', 'F9.pdf' => 'R9', 'F10.pdf' => 'R10', 'F5.pdf' => 'R5'] as $name => $reference) {
            $this->assertStringContainsString("$name\t\t$reference", $files['report.txt']);
        }
    }

    public function test_old_batches_are_deleted(): void
    {
        $user = User::factory()->create();
        $job  = $this->batch($user, [['A1', '1', 'أ']], [$this->invoice('A1')]);
        touch("$this->folder/data/jobs/$job/job.json", now()->subHours(7)->getTimestamp());

        $this->postJson('/stamper')->assertOk();
        $this->get("/stamper/$job")->assertNotFound();
        $this->assertDirectoryDoesNotExist("$this->folder/data/jobs/$job");
    }
}
