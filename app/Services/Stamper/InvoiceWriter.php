<?php

namespace App\Services\Stamper;

use RuntimeException;

/** Writes the merchant name and reference number under the invoice table. */
class InvoiceWriter
{
    /** Where the baseline sits inside a line of text. */
    private const BASELINE = 0.788;

    /** Noto Sans Arabic, converted for TCPDF. It also covers Latin letters and digits. */
    private const FONT = 'notosansarabic';

    public function __construct(
        private readonly InvoiceReader $reader
    ) {}

    /** Returns the stamped PDF. The source file is not changed. */
    public function stamp(string $path, string $merchant, string $reference): string
    {
        $info = $this->reader->read($path);
        if ($info->tableBottom === null) {
            throw new RuntimeException($info->error);
        }

        $pdf   = new StampPdf();
        $pages = $pdf->setSourceFile($path);

        for ($n = 1; $n <= $pages; $n++) {
            $template = $pdf->importPage($n);
            $size     = $pdf->getTemplateSize($template);
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($template);

            if ($n === 1) {
                $this->write($pdf, $info->tableBottom + config('stamper.gap_below_table'), $merchant, $reference);
            }
        }

        return $pdf->Output('invoice.pdf', 'S');
    }

    private function write(StampPdf $pdf, float $top, string $merchant, string $reference): void
    {
        $width  = config('stamper.right_margin_x') - config('stamper.left_limit_x');
        $height = config('stamper.footer_top_y') - $top;

        $pdf->AddFont(self::FONT, '', resource_path('fonts/stamper/' . self::FONT . '.php'));
        $pdf->setTextColor(0);

        // Shrink the text until it fits between the table and the footer
        for ($percent = 100; $percent >= config('stamper.min_scale') * 100; $percent -= 5) {
            $size = config('stamper.font_size') * $percent / 100;
            $pdf->setFont(self::FONT, '', $size);

            $lines = array_merge(
                array_map(fn ($line) => [$line, 'R'], $this->wrap($pdf, $merchant, $width)),
                trim($reference) !== '' ? [[trim($reference), 'L']] : []
            );
            $lineHeight = $size * config('stamper.line_height');

            $fits = count($lines) * $lineHeight <= $height;
            foreach ($lines as [$line]) {
                $fits = $fits && $pdf->GetStringWidth($line) <= $width;
            }
            if (! $fits) {
                continue;
            }

            foreach ($lines as $i => [$line, $direction]) {
                $pdf->setTempRTL($direction);
                $pdf->setXY(config('stamper.left_limit_x'), $top + $lineHeight * ($i + self::BASELINE));
                $pdf->Cell($width, 0, $line, 0, 0, 'R', false, '', 0, true, 'L');
            }
            $pdf->setTempRTL(false);

            return;
        }

        throw new RuntimeException('النص أطول من المساحة المتاحة في الفاتورة');
    }

    /** @return string[] */
    private function wrap(StampPdf $pdf, string $text, float $width): array
    {
        $lines   = [];
        $current = '';
        foreach (preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $candidate = $current === '' ? $word : "$current $word";
            if ($current !== '' && $pdf->GetStringWidth($candidate) > $width) {
                $lines[] = $current;
                $current = $word;
            } else {
                $current = $candidate;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }
}
