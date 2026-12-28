<?php

namespace App\Services;

use App\Services\Stamper\InvoiceReader;
use App\Services\Stamper\InvoiceWriter;
use App\Services\Stamper\ReferenceSheet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Batches of invoices waiting to be stamped, and the Excel sheet they are matched against.
 *
 * Everything lives on disk under config('stamper.path'): the latest Excel sheet, shared by all
 * users, and one folder per batch that only its owner can open and that is deleted after a few hours.
 */
class InvoiceStamperService
{
    public function __construct(
        private readonly InvoiceReader $reader,
        private readonly InvoiceWriter $writer
    ) {}

    // ──────────────────────────────────────────────────────────────────────────
    //  Excel sheet
    // ──────────────────────────────────────────────────────────────────────────

    /** @return array{name: string, uploaded: string, count: int}|null */
    public function sheetInfo(): ?array
    {
        return File::exists($this->path('master.xlsx')) && File::exists($this->path('master.json'))
            ? File::json($this->path('master.json'))
            : null;
    }

    /** Replace the shared sheet. The old one stays if the new one cannot be read. */
    public function saveSheet(UploadedFile $file): void
    {
        $sheet = ReferenceSheet::open($file->getRealPath());

        File::ensureDirectoryExists($this->path());
        $temporary = 'upload_' . Str::random(20) . '.xlsx';
        $file->move($this->path(), $temporary);
        File::move($this->path($temporary), $this->path('master.xlsx'));
        File::put($this->path('master.json'), json_encode([
            'name'     => $file->getClientOriginalName(),
            'uploaded' => now()->format('Y-m-d H:i'),
            'count'    => $sheet->count(),
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  Batches
    // ──────────────────────────────────────────────────────────────────────────

    public function createJob(int $userId): string
    {
        $this->deleteOldJobs();

        if ($this->sheetInfo() === null) {
            throw new RuntimeException('ارفع ملف الإكسل أولاً');
        }

        $id = Str::lower(Str::random(32));
        File::makeDirectory($this->path("jobs/$id"), 0755, true);
        $this->saveJob($id, ['user_id' => $userId, 'items' => []]);

        return $id;
    }

    /** @return array{user_id: int, items: array<int, array<string, mixed>>}|null null when missing, expired or someone else's */
    public function findJob(string $id, int $userId): ?array
    {
        $file = $this->path("jobs/$id/job.json");
        if (! preg_match('/^[a-z0-9]{32}$/', $id) || ! File::exists($file)) {
            return null;
        }
        $job = File::json($file);

        return $job['user_id'] === $userId ? $job : null;
    }

    /**
     * Read uploaded invoices, match them against the sheet and add them to the batch.
     *
     * @param UploadedFile[] $files
     */
    public function addInvoices(string $id, array $job, array $files): void
    {
        $sheet = ReferenceSheet::open($this->path('master.xlsx'));

        foreach ($files as $file) {
            $index = count($job['items']);
            $file->move($this->path("jobs/$id"), "$index.pdf");

            $info    = $this->reader->read($this->path("jobs/$id/$index.pdf"));
            $matches = $info->error === '' ? $sheet->lookup($info->billOfLading) : [];

            $job['items'][] = [
                'original'        => $file->getClientOriginalName(),
                'invoice_no'      => $info->invoiceNo,
                'bl'              => $info->billOfLading,
                'error'           => $info->error,
                'already_stamped' => $info->alreadyStamped,
                'matches'         => $matches,
                'merchant'        => $matches[0][0] ?? '',
                'reference'       => $matches[0][1] ?? '',
                'status'          => match (true) {
                    $info->error !== ''  => 'error',
                    ! $matches           => 'missing',
                    count($matches) > 1  => 'multiple',
                    default              => 'ok',
                },
            ];
        }

        $this->saveJob($id, $job);
    }

    /**
     * The batch in working order: invoices with the same bill of lading follow each other,
     * sorted by invoice number. Groups keep the order they were uploaded in.
     *
     * Keys are the upload indexes (they name the stored files), so they are preserved.
     * Each item gets its "position" in its group and the "group_size".
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    public function arrange(array $items): array
    {
        $groups = [];
        foreach ($items as $index => $item) {
            $bl = ReferenceSheet::normalizeBl($item['bl']);
            $groups[$bl !== '' ? "bl:$bl" : "none:$index"][$index] = $item;
        }

        $arranged = [];
        foreach ($groups as $group) {
            uasort($group, fn ($a, $b) => strnatcasecmp(
                $a['invoice_no'] ?: $a['original'],
                $b['invoice_no'] ?: $b['original']
            ));
            $position = 0;
            foreach ($group as $index => $item) {
                $arranged[$index] = $item + ['position' => ++$position, 'group_size' => count($group)];
            }
        }

        return $arranged;
    }

    /**
     * Stamp the batch and return the path of a ZIP with the new PDFs and a report.
     *
     * @param array<int, array{merchant?: ?string, reference?: ?string, skip?: ?bool}> $input by invoice index
     */
    public function buildZip(string $id, array $job, array $input): string
    {
        @set_time_limit(300); // large batches take longer than the usual limit

        $path = $this->path("jobs/$id/" . Str::random(20) . '.zip');
        $zip  = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('تعذّر إنشاء الملف المضغوط');
        }

        $items = $this->arrange($job['items']);

        // Folders sort by file name, so when a bill of lading repeats, number the files
        // (as on the review page) to keep its invoices together after the ZIP is extracted
        $numbered = max([0, ...array_column($items, 'group_size')]) > 1;
        $digits   = max(2, strlen((string) count($items)));

        $report = [];
        $used   = [];
        $row    = 0;
        foreach ($items as $index => $item) {
            $row++;
            $merchant  = trim($input[$index]['merchant'] ?? '');
            $reference = trim($input[$index]['reference'] ?? '');

            if (! empty($input[$index]['skip']) || ($merchant === '' && $reference === '')) {
                $report[] = "{$item['original']}\tلم تُعدّل (فارغة أو مستثناة)";
                continue;
            }

            try {
                $pdf = $this->writer->stamp($this->path("jobs/$id/$index.pdf"), $merchant, $reference);
                $prefix = $numbered ? str_pad((string) $row, $digits, '0', STR_PAD_LEFT) . '_' : '';
                $zip->addFromString($prefix . $this->zipName($item['original'], $used), $pdf);
                $report[] = "{$item['original']}\t$merchant\t$reference";
            } catch (\Throwable $e) { // keep going with the rest of the batch
                if (! $e instanceof RuntimeException) {
                    report($e);
                }
                $report[] = "{$item['original']}\tخطأ: " . ($e instanceof RuntimeException ? $e->getMessage() : 'تعذّر ختم الفاتورة');
            }
        }
        $zip->addFromString('report.txt', "\u{FEFF}" . implode("\r\n", $report));
        $zip->close();

        return $path;
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  Helpers
    // ──────────────────────────────────────────────────────────────────────────

    /** A safe, unique ".pdf" name inside the ZIP. */
    private function zipName(string $original, array &$used): string
    {
        $base = trim(preg_replace('/[^\pL\pM\pN._-]+/u', '_', pathinfo($original, PATHINFO_FILENAME)) ?? '', '._');
        $base = $base !== '' ? $base : 'invoice_' . (count($used) + 1);

        $name = $base;
        for ($n = 2; isset($used[mb_strtolower($name)]); $n++) {
            $name = "{$base}_$n";
        }
        $used[mb_strtolower($name)] = true;

        return "$name.pdf";
    }

    private function deleteOldJobs(): void
    {
        $oldest = now()->subHours(config('stamper.job_max_age_hours'))->getTimestamp();

        foreach (File::isDirectory($this->path('jobs')) ? File::directories($this->path('jobs')) : [] as $folder) {
            $file = "$folder/job.json";
            if ((File::exists($file) ? File::lastModified($file) : File::lastModified($folder)) < $oldest) {
                File::deleteDirectory($folder);
            }
        }
    }

    private function saveJob(string $id, array $job): void
    {
        File::put(
            $this->path("jobs/$id/job.json"),
            json_encode($job, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            true
        );
    }

    private function path(string $path = ''): string
    {
        return rtrim(config('stamper.path') . '/' . $path, '/');
    }
}
