<?php

namespace App\Services\Stamper;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\ErrorCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Reader\XLSX\Reader;
use RuntimeException;

/** The Excel sheet that links a bill of lading to a merchant and a reference number. */
class ReferenceSheet
{
    /** @param array<string, array<int, array{0: string, 1: string}>> $rows bill of lading => [merchant, reference] pairs */
    private function __construct(
        private readonly array $rows
    ) {}

    public static function open(string $path): self
    {
        $columns = array_map(fn ($letter) => ord($letter) - ord('A'), config('stamper.columns'));
        $rows    = [];
        $reader  = new Reader();

        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $cells     = $row->getCells();
                    $bl        = self::normalizeBl(self::text($cells[$columns['bl']] ?? null));
                    $reference = self::text($cells[$columns['reference']] ?? null);
                    $merchant  = self::cleanMerchant(self::text($cells[$columns['merchant']] ?? null));

                    // A real row has a reference and a bill of lading with digits; skip headers and notes
                    if ($reference === '' || ! preg_match('/\d/', $bl)) {
                        continue;
                    }
                    if (! in_array([$merchant, $reference], $rows[$bl] ?? [], true)) {
                        $rows[$bl][] = [$merchant, $reference];
                    }
                }
            }
        } catch (\Throwable) {
            throw new RuntimeException('تعذّر فتح ملف الإكسل');
        } finally {
            $reader->close();
        }

        if (! $rows) {
            throw new RuntimeException('لم يتم العثور على بيانات في ملف الإكسل (البوليصة في العمود C، المرجع D، التاجر E)');
        }

        return new self($rows);
    }

    public function count(): int
    {
        return count($this->rows);
    }

    /** @return array<int, array{0: string, 1: string}> [merchant, reference] pairs */
    public function lookup(string $billOfLading): array
    {
        $bl = self::normalizeBl($billOfLading);
        if ($bl === '') {
            return [];
        }
        if (isset($this->rows[$bl])) {
            return $this->rows[$bl];
        }

        // The sheet may hold the number without its carrier prefix; accept only a single hit
        $hits = array_filter(
            array_map('strval', array_keys($this->rows)),
            fn ($key) => strlen($key) >= 8 && str_ends_with($bl, $key)
        );

        return count($hits) === 1 ? $this->rows[reset($hits)] : [];
    }

    /** "medu sf-687819" and "MEDUSF687819" are the same bill of lading. */
    public static function normalizeBl(string $value): string
    {
        return mb_strtoupper(preg_replace('/[\s\-_\/]/u', '', $value));
    }

    private static function cleanMerchant(string $value): string
    {
        return trim(preg_replace('/[\s\/\\\\]+/u', ' ', $value));
    }

    private static function text(?Cell $cell): string
    {
        $value = match (true) {
            $cell === null, $cell instanceof ErrorCell => null,
            $cell instanceof FormulaCell               => $cell->getComputedValue(),
            default                                    => $cell->getValue(),
        };
        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            $value = (int) $value; // 65498.0 -> 65498
        }

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
