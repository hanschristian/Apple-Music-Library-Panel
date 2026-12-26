<?php
declare(strict_types=1);

namespace MusicLibrary\Panel;

use InvalidArgumentException;

/** QR code of a short text, as SVG. Up to version 10 with the low level of correction (ISO/IEC 18004). */
final class QrCode
{
    /** By version: bytes in total, bytes of correction of each block, number of blocks, centres of the small squares. */
    private const VERSIONS = [
        1 => [26, 7, 1, []], [44, 10, 1, [6, 18]], [70, 15, 1, [6, 22]], [100, 20, 1, [6, 26]], [134, 26, 1, [6, 30]],
        [172, 18, 2, [6, 34]], [196, 20, 2, [6, 22, 38]], [242, 24, 2, [6, 24, 42]], [292, 30, 2, [6, 26, 46]],
        [346, 18, 4, [6, 28, 50]],
    ];

    /** Level of correction and pattern of the mask, with their own correction. */
    private const FORMAT = 0b111011111000100;

    private int $version = 1;

    private int $size;

    /** @var array<int, array<int, int>> 1 is dark, by row and column */
    private array $modules = [];

    /** @var list<int> */
    private array $powers = [];

    /** @var array<int, int> */
    private array $logarithms = [];

    public static function svg(string $text): string
    {
        $code = new self($text);
        $side = $code->size + 8;
        $path = '';
        foreach ($code->modules as $y => $row) {
            foreach (array_keys($row, 1, true) as $x) {
                $path .= 'M' . $x + 4 . ' ' . $y + 4 . 'h1v1h-1z';
            }
        }
        return "<svg viewBox=\"0 0 $side $side\" width=\"200\" height=\"200\" aria-hidden=\"true\">"
            . "<path fill=\"#fff\" d=\"M0 0h{$side}v{$side}h-{$side}z\"/><path d=\"$path\"/></svg>";
    }

    private function __construct(string $text)
    {
        while (strlen($text) > $this->capacity()) {
            if (!isset(self::VERSIONS[++$this->version])) {
                throw new InvalidArgumentException('The text is too long for the QR code.');
            }
        }
        $this->size = 17 + 4 * $this->version;
        for ($i = 0, $value = 1; $i < 255; $i++) {
            $this->powers[$i] = $value;
            $this->logarithms[$value] = $i;
            $value = $value < 128 ? $value * 2 : ($value * 2) ^ 0x11D;
        }
        $this->fixedParts();
        $this->write($this->bytes($text));
    }

    private function dataBytes(): int
    {
        [$total, $correction, $blocks] = self::VERSIONS[$this->version];
        return $total - $correction * $blocks;
    }

    private function capacity(): int
    {
        return $this->dataBytes() - ($this->version < 10 ? 2 : 3);
    }

    private function fixedParts(): void
    {
        $last = $this->size - 1;
        foreach ([[3, 3], [3, $last - 3], [$last - 3, 3]] as [$row, $column]) {
            for ($y = -4; $y <= 4; $y++) {
                for ($x = -4; $x <= 4; $x++) {
                    if (min($row + $y, $column + $x) >= 0 && max($row + $y, $column + $x) <= $last) {
                        $this->modules[$row + $y][$column + $x] = (int) !in_array(max(abs($y), abs($x)), [2, 4], true);
                    }
                }
            }
        }
        foreach (self::VERSIONS[$this->version][3] as $row) {
            foreach (self::VERSIONS[$this->version][3] as $column) {
                for ($y = -2; $y <= 2 && !$this->isCorner($row, $column); $y++) {
                    for ($x = -2; $x <= 2; $x++) {
                        $this->modules[$row + $y][$column + $x] = (int) (max(abs($y), abs($x)) !== 1);
                    }
                }
            }
        }
        for ($i = 8; $i < $this->size - 8; $i++) {
            $this->modules[6][$i] = $this->modules[$i][6] = 1 - $i % 2;
        }
        for ($i = 0; $i < 15; $i++) {
            $bit = self::FORMAT >> $i & 1;
            $this->modules[$i < 6 ? $i : ($i < 8 ? $i + 1 : $last - 14 + $i)][8] = $bit;
            $this->modules[8][$i < 8 ? $last - $i : ($i === 8 ? 7 : 14 - $i)] = $bit;
        }
        $this->modules[$last - 7][8] = 1;
        if ($this->version >= 7) {
            $rest = $this->version << 12;
            for ($i = 17; $i >= 12; $i--) {
                $rest ^= $rest >> $i & 1 ? 0b1111100100101 << ($i - 12) : 0;
            }
            for ($i = 0; $i < 18; $i++) {
                $bit = ($this->version << 12 | $rest) >> $i & 1;
                $far = $last - 10 + $i % 3;
                $this->modules[intdiv($i, 3)][$far] = $this->modules[$far][intdiv($i, 3)] = $bit;
            }
        }
    }

    private function isCorner(int $row, int $column): bool
    {
        $far = $this->size - 7;
        return in_array([$row, $column], [[6, 6], [6, $far], [$far, 6]], true);
    }

    /** @return list<int> the text and its correction, in the order in which they are drawn */
    private function bytes(string $text): array
    {
        $bits = '0100' . sprintf($this->version < 10 ? '%08b' : '%016b', strlen($text));
        foreach (str_split($text) as $letter) {
            $bits .= sprintf('%08b', ord($letter));
        }
        $data = array_map(bindec(...), str_split(str_pad("{$bits}0000", (int) ceil(strlen("{$bits}0000") / 8) * 8, '0'), 8));
        $data = array_slice($data, 0, $this->dataBytes());
        for ($i = 0; count($data) < $this->dataBytes(); $i++) {
            $data[] = $i % 2 ? 0x11 : 0xEC;
        }
        [, $correction, $count] = self::VERSIONS[$this->version];
        $short = intdiv(count($data), $count);
        $longer = count($data) % $count;
        $blocks = $corrections = [];
        for ($i = 0, $start = 0; $i < $count; $i++) {
            $length = $short + (int) ($i >= $count - $longer);
            $blocks[] = array_slice($data, $start, $length);
            $corrections[] = $this->correction($blocks[$i], $correction);
            $start += $length;
        }
        $bytes = [];
        foreach ([[$blocks, $short + 1], [$corrections, $correction]] as [$parts, $length]) {
            for ($i = 0; $i < $length; $i++) {
                foreach ($parts as $part) {
                    if (isset($part[$i])) {
                        $bytes[] = $part[$i];
                    }
                }
            }
        }
        return $bytes;
    }

    /**
     * Reed and Solomon.
     *
     * @param list<int> $block
     * @return list<int>
     */
    private function correction(array $block, int $length): array
    {
        $generator = [1];
        for ($i = 0; $i < $length; $i++) {
            $next = [...$generator, 0];
            foreach ($generator as $j => $value) {
                $next[$j + 1] ^= $this->multiply($value, $this->powers[$i]);
            }
            $generator = $next;
        }
        $rest = [...$block, ...array_fill(0, $length, 0)];
        foreach (array_keys($block) as $i) {
            $first = $rest[$i];
            foreach ($generator as $j => $value) {
                $rest[$i + $j] ^= $this->multiply($value, $first);
            }
        }
        return array_slice($rest, count($block));
    }

    private function multiply(int $a, int $b): int
    {
        return $a && $b ? $this->powers[($this->logarithms[$a] + $this->logarithms[$b]) % 255] : 0;
    }

    /** @param list<int> $bytes */
    private function write(array $bytes): void
    {
        $bit = 0;
        $up = true;
        for ($right = $this->size - 1; $right > 0; $right -= 2) {
            $right -= (int) ($right === 6);
            foreach ($up ? range($this->size - 1, 0) : range(0, $this->size - 1) as $row) {
                foreach ([$right, $right - 1] as $column) {
                    if (!isset($this->modules[$row][$column])) {
                        $value = ($bytes[intdiv($bit, 8)] ?? 0) >> (7 - $bit % 8) & 1;
                        $this->modules[$row][$column] = $value ^ (int) (($row + $column) % 2 === 0);
                        $bit++;
                    }
                }
            }
            $up = !$up;
        }
    }
}
