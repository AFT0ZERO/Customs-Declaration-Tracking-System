<?php

namespace App\Services\Stamper;

use Smalot\PdfParser\Element\ElementArray;
use Smalot\PdfParser\Font;
use Smalot\PdfParser\Header;
use Smalot\PdfParser\Page;
use Smalot\PdfParser\PDFObject;

/**
 * Finds where text and horizontal lines are painted on a PDF page.
 *
 * The parser library gives us decoded objects and fonts, but its own text positions ignore
 * the transformation matrix and skip embedded forms. Forms matter here: every stamped
 * invoice holds the original page (or the stamp) in one.
 *
 * Coordinates are in points from the top left corner of the page.
 */
class PdfPageScanner
{
    private const MAX_FORM_DEPTH = 8;

    /** A TJ gap wider than this (thousandths of the font size) separates two words. */
    private const WORD_GAP = 200;

    /** @var array<int, array{text: string, x: float, y: float}> y is the baseline */
    public array $texts = [];

    /** @var array<int, float> y of every horizontal line */
    public array $rules = [];

    public float $width;
    public float $height;

    private float $left;
    private float $top;

    public function __construct(Page $page)
    {
        $box = $this->inherited($page, 'MediaBox');
        $box = $box instanceof ElementArray ? array_map('floatval', array_values($box->getDetails())) : [];
        [$x0, $y0, $x1, $y1] = count($box) === 4 ? $box : [0, 0, 595, 842];

        $this->left   = min($x0, $x1);
        $this->top    = max($y0, $y1);
        $this->width  = abs($x1 - $x0);
        $this->height = abs($y1 - $y0);

        $contents = $page->get('Contents');
        $streams  = $contents instanceof ElementArray ? $contents->getContent() : [$contents];
        $content  = implode("\n", array_map(
            fn ($stream) => $stream instanceof PDFObject ? (string) $stream->getContent() : '',
            is_array($streams) ? $streams : []
        ));

        $this->run($content, $this->inherited($page, 'Resources'), [1, 0, 0, 1, 0, 0], 0);
    }

    /**
     * Text grouped into visual lines, each ordered left to right.
     *
     * @return array<int, array{y: float, items: array<int, array{text: string, x: float, y: float}>}>
     */
    public function lines(): array
    {
        $lines = [];
        foreach ($this->texts as $item) {
            foreach ($lines as &$line) {
                if (abs($line['y'] - $item['y']) < 3) {
                    $line['items'][] = $item;
                    continue 2;
                }
            }
            unset($line);
            $lines[] = ['y' => $item['y'], 'items' => [$item]];
        }
        unset($line);

        foreach ($lines as &$line) {
            usort($line['items'], fn ($a, $b) => $a['x'] <=> $b['x']);
        }

        return $lines;
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  Content stream interpreter
    // ──────────────────────────────────────────────────────────────────────────

    private function run(string $content, mixed $resources, array $ctm, int $depth): void
    {
        $fonts = $this->entries($resources, 'Font');
        $forms = $this->entries($resources, 'XObject');

        $stack   = [];
        $args    = [];
        $font    = null;
        $leading = 0.0;
        $tm = $tlm = [1, 0, 0, 1, 0, 0];
        $path    = [];
        $current = [0, 0];

        $moveLine = function (float $x, float $y) use (&$tm, &$tlm) {
            $tm = $tlm = $this->multiply([1, 0, 0, 1, $x, $y], $tlm);
        };
        $show = function (string $text) use (&$tm, &$ctm) {
            if (trim($text) === '') {
                return;
            }
            [$x, $y] = $this->toPage(0, 0, $this->multiply($tm, $ctm));
            $this->texts[] = ['text' => trim($text), 'x' => $x, 'y' => $y];
        };

        foreach ($this->tokens($content) as [$type, $value]) {
            if ($type !== 'op') {
                $args[] = $value;
                continue;
            }

            $n = array_map(fn ($v) => is_numeric($v) ? (float) $v : 0.0, $args);
            $n += array_fill(0, 6, 0.0);

            switch ($value) {
                case 'q':
                    $stack[] = [$ctm, $font, $leading];
                    break;
                case 'Q':
                    if ($stack) {
                        [$ctm, $font, $leading] = array_pop($stack);
                    }
                    break;
                case 'cm':
                    $ctm = $this->multiply(array_slice($n, 0, 6), $ctm);
                    break;

                    // Text
                case 'BT':
                    $tm = $tlm = [1, 0, 0, 1, 0, 0];
                    break;
                case 'Tf':
                    $font = $fonts[(string) ($args[0] ?? '')] ?? null;
                    break;
                case 'TL':
                    $leading = $n[0];
                    break;
                case 'Tm':
                    $tm = $tlm = array_slice($n, 0, 6);
                    break;
                case 'TD':
                    $leading = -$n[1];
                    $moveLine($n[0], $n[1]);
                    break;
                case 'Td':
                    $moveLine($n[0], $n[1]);
                    break;
                case 'T*':
                    $moveLine(0, -$leading);
                    break;
                case "'":
                case '"':
                    $moveLine(0, -$leading);
                    $show($this->decode($font, end($args)));
                    break;
                case 'Tj':
                    $show($this->decode($font, end($args)));
                    break;
                case 'TJ':
                    $text = '';
                    foreach (is_array($args[0] ?? null) ? $args[0] : [] as $part) {
                        if (is_string($part)) {
                            $text .= $this->decode($font, $part);
                        } elseif (is_float($part) && $part < -self::WORD_GAP) {
                            $text .= ' ';
                        }
                    }
                    $show($text);
                    break;

                    // Paths
                case 'm':
                    $current = $this->toPage($n[0], $n[1], $ctm);
                    break;
                case 'l':
                    $to     = $this->toPage($n[0], $n[1], $ctm);
                    $path[] = [$current, $to];
                    $current = $to;
                    break;
                case 're':
                    $path[] = [
                        $this->toPage($n[0], $n[1], $ctm),
                        $this->toPage($n[0] + $n[2], $n[1] + $n[3], $ctm),
                    ];
                    break;
                case 'S': case 's': case 'f': case 'F': case 'f*':
                case 'B': case 'B*': case 'b': case 'b*':
                    foreach ($path as [$a, $b]) {
                        if (abs($a[1] - $b[1]) < 1.5 && abs($a[0] - $b[0]) > 1.5) {
                            $this->rules[] = max($a[1], $b[1]);
                        }
                    }
                    $path = [];
                    break;
                case 'n':
                    $path = [];
                    break;

                case 'Do':
                    $form = $forms[(string) ($args[0] ?? '')] ?? null;
                    if ($form instanceof PDFObject && $depth < self::MAX_FORM_DEPTH
                        && $form->has('Subtype') && (string) $form->get('Subtype') === 'Form') {
                        $matrix = $form->has('Matrix') && $form->get('Matrix') instanceof ElementArray
                            ? array_map('floatval', array_values($form->get('Matrix')->getDetails()))
                            : [];
                        $this->run(
                            (string) $form->getContent(),
                            $form->has('Resources') ? $form->get('Resources') : $resources,
                            count($matrix) === 6 ? $this->multiply($matrix, $ctm) : $ctm,
                            $depth + 1
                        );
                    }
                    break;
            }
            $args = [];
        }
    }

    /**
     * Split a content stream into operands and operators.
     *
     * Strings are returned as raw bytes, numbers as floats, arrays as PHP arrays.
     *
     * @return \Generator<int, array{0: string, 1: mixed}>
     */
    private function tokens(string $s): \Generator
    {
        $pos   = 0;
        $end   = strlen($s);
        $array = null;

        while ($pos < $end) {
            $c = $s[$pos];

            if (strpos("\0\t\n\f\r ", $c) !== false) {
                $pos++;
                continue;
            }
            if ($c === '%') {
                $pos += strcspn($s, "\r\n", $pos);
                continue;
            }
            if ($c === '[') {
                $array = [];
                $pos++;
                continue;
            }
            if ($c === ']') {
                yield ['array', $array ?? []];
                $array = null;
                $pos++;
                continue;
            }

            $type = 'operand';
            if ($c === '(') {
                $value = $this->literalString($s, $pos);
            } elseif ($c === '<' && ($s[$pos + 1] ?? '') !== '<') {
                $close = strpos($s, '>', $pos);
                $close = $close === false ? $end : $close;
                $hex   = preg_replace('/[^0-9A-Fa-f]/', '', substr($s, $pos, $close - $pos));
                $value = (string) hex2bin(strlen($hex) % 2 ? $hex . '0' : $hex);
                $pos   = $close + 1;
            } elseif ($c === '<' || $c === '>') {
                $pos += 2; // dictionary brackets: only used by marked content, which we ignore
                continue;
            } elseif (strpos('{})', $c) !== false) {
                $pos++;
                continue;
            } elseif ($c === '/') {
                $len   = strcspn($s, "\0\t\n\f\r ()<>[]{}/%", $pos + 1);
                $value = substr($s, $pos + 1, $len);
                $pos  += $len + 1;
            } else {
                $len  = max(1, strcspn($s, "\0\t\n\f\r ()<>[]{}/%", $pos));
                $word = substr($s, $pos, $len);
                $pos += $len;
                if (is_numeric($word)) {
                    $value = (float) $word;
                } else {
                    if ($word === 'ID') {
                        // Inline image: jump over its binary data
                        $pos = preg_match('/\sEI(?=\s|$)/', $s, $m, PREG_OFFSET_CAPTURE, $pos)
                            ? $m[0][1] + 3
                            : $end;
                    }
                    $type  = 'op';
                    $value = $word;
                }
            }

            if ($array !== null) {
                $array[] = $value;
            } else {
                yield [$type, $value];
            }
        }
    }

    /** Read a "(...)" string starting at $pos, and move $pos past it. */
    private function literalString(string $s, int &$pos): string
    {
        static $escapes = ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f"];

        $out   = '';
        $level = 1;
        $end   = strlen($s);

        for ($pos++; $pos < $end; $pos++) {
            $c = $s[$pos];
            if ($c === '\\') {
                $next = $s[++$pos] ?? '';
                if (preg_match('/\G[0-7]{1,3}/', $s, $m, 0, $pos)) {
                    $out .= chr(octdec($m[0]) & 0xFF);
                    $pos += strlen($m[0]) - 1;
                } elseif ($next === "\r" || $next === "\n") {
                    if ($next === "\r" && ($s[$pos + 1] ?? '') === "\n") {
                        $pos++;
                    }
                } else {
                    $out .= $escapes[$next] ?? $next;
                }
                continue;
            }
            if ($c === '(') {
                $level++;
            } elseif ($c === ')' && --$level === 0) {
                $pos++;
                break;
            }
            $out .= $c;
        }

        return $out;
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  Helpers
    // ──────────────────────────────────────────────────────────────────────────

    private function decode(mixed $font, mixed $raw): string
    {
        if (! is_string($raw)) {
            return '';
        }
        $text = $font instanceof Font ? $font->decodeContent($raw) : $raw;

        return mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }

    /** Named objects of one kind ("Font", "XObject") in a resource dictionary. */
    private function entries(mixed $resources, string $kind): array
    {
        if (! ($resources instanceof Header || $resources instanceof PDFObject) || ! $resources->has($kind)) {
            return [];
        }
        $group  = $resources->get($kind);
        $header = $group instanceof PDFObject ? $group->getHeader() : $group;
        if (! $header instanceof Header) {
            return [];
        }

        $entries = [];
        foreach (array_keys($header->getElements()) as $name) {
            $entries[$name] = $header->get($name); // get() follows references
        }

        return $entries;
    }

    /** A page attribute, taken from the parent nodes when the page has none itself. */
    private function inherited(PDFObject $node, string $name): mixed
    {
        for ($i = 0; $i < 20; $i++) {
            if ($node->has($name)) {
                return $node->get($name);
            }
            $parent = $node->has('Parent') ? $node->get('Parent') : null;
            if (! $parent instanceof PDFObject) {
                break;
            }
            $node = $parent;
        }

        return null;
    }

    private function multiply(array $m, array $n): array
    {
        return [
            $m[0] * $n[0] + $m[1] * $n[2],
            $m[0] * $n[1] + $m[1] * $n[3],
            $m[2] * $n[0] + $m[3] * $n[2],
            $m[2] * $n[1] + $m[3] * $n[3],
            $m[4] * $n[0] + $m[5] * $n[2] + $n[4],
            $m[4] * $n[1] + $m[5] * $n[3] + $n[5],
        ];
    }

    /** @return array{0: float, 1: float} */
    private function toPage(float $x, float $y, array $m): array
    {
        return [
            $m[0] * $x + $m[2] * $y + $m[4] - $this->left,
            $this->top - ($m[1] * $x + $m[3] * $y + $m[5]),
        ];
    }
}
