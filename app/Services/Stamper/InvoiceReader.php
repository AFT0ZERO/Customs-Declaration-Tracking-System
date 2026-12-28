<?php

namespace App\Services\Stamper;

use setasign\Fpdi\PdfParser\CrossReference\CrossReferenceException;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;

/** Reads the invoice number, bill of lading and table position from an ACT invoice. */
class InvoiceReader
{
    public function read(string $path): InvoiceInfo
    {
        $info = new InvoiceInfo();

        try {
            $config = new Config();
            $config->setRetainImageContent(false);
            $page = (new Parser([], $config))->parseFile($path)->getPages()[0];
            $scan = new PdfPageScanner($page);
        } catch (\Throwable) {
            $info->error = 'الملف ليس PDF صالحاً';

            return $info;
        }

        $lines = $scan->lines();

        $info->billOfLading = $this->billOfLading($lines, $scan->width / 2);
        $info->invoiceNo    = $this->invoiceNo($scan->texts);
        $info->tableBottom  = $this->tableBottom($lines, $scan->rules);

        if ($info->tableBottom !== null) {
            // Text between the table and the footer means the invoice was stamped before
            foreach ($scan->texts as $text) {
                if ($text['y'] > $info->tableBottom + 8 && $text['y'] < config('stamper.footer_top_y')) {
                    $info->alreadyStamped = true;
                    break;
                }
            }
        }

        if ($info->billOfLading === '') {
            $info->error = 'لم يتم العثور على رقم البوليصة في الفاتورة';
        } elseif ($info->tableBottom === null) {
            $info->error = 'لم يتم العثور على نهاية جدول الفاتورة';
        } else {
            $info->error = $this->stampingProblem($path);
        }

        return $info;
    }

    private function invoiceNo(array $texts): string
    {
        foreach ($texts as $text) {
            if (preg_match('/#\s*(F\d+)/', $text['text'], $m)) {
                return $m[1];
            }
        }

        return '';
    }

    /** The value printed to the right of "Bill of Lading" in the left info column. */
    private function billOfLading(array $lines, float $middle): string
    {
        foreach ($lines as $line) {
            $left = array_filter($line['items'], fn ($item) => $item['x'] < $middle);
            $text = implode(' ', array_column($left, 'text'));
            if (preg_match('/^Bill\s+of\s+Lading\s+(.+)$/u', $text, $m)) {
                return trim($m[1]);
            }
        }

        return '';
    }

    private function tableBottom(array $lines, array $rules): ?float
    {
        $baseline = null;
        foreach ($lines as $line) {
            if (preg_match('/Net\s+Invoice\s+Amount/u', implode(' ', array_column($line['items'], 'text')))) {
                $baseline = max($baseline ?? 0, $line['y']);
            }
        }
        if ($baseline === null) {
            return null;
        }

        // Snap to the rule drawn just under the "Net Invoice Amount" row
        $near = array_filter($rules, fn ($y) => $y >= $baseline + 1 && $y <= $baseline + 11);

        return $near ? max($near) : $baseline + 3;
    }

    /** Check now that the file can be stamped, so the problem shows on the review page. */
    private function stampingProblem(string $path): string
    {
        try {
            (new StampPdf())->setSourceFile($path);
        } catch (CrossReferenceException $e) {
            return match ($e->getCode()) {
                CrossReferenceException::ENCRYPTED       => 'الفاتورة محمية بكلمة مرور',
                CrossReferenceException::COMPRESSED_XREF => 'إصدار PDF غير مدعوم، احفظ الفاتورة بصيغة PDF 1.4',
                default                                  => 'تعذّرت قراءة الفاتورة',
            };
        } catch (\Throwable) {
            return 'تعذّرت قراءة الفاتورة';
        }

        return '';
    }
}
