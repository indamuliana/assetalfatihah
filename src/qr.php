<?php
declare(strict_types=1);

/**
 * Pure PHP ISO/IEC 18004 QR Code encoder (Byte mode, ECC Level M, Versions 1-6).
 * shortcut: supports up to 106 UTF-8 bytes (Version 6-M); extend version table if URLs exceed 106 bytes.
 */
class QrSvg
{
    private const SPECS = [
        1 => ['size' => 21, 'totalData' => 16, 'ecPerBlock' => 10, 'blocks' => [16], 'align' => [], 'rem' => 0],
        2 => ['size' => 25, 'totalData' => 28, 'ecPerBlock' => 16, 'blocks' => [28], 'align' => [6, 18], 'rem' => 7],
        3 => ['size' => 29, 'totalData' => 44, 'ecPerBlock' => 26, 'blocks' => [44], 'align' => [6, 22], 'rem' => 7],
        4 => ['size' => 33, 'totalData' => 64, 'ecPerBlock' => 18, 'blocks' => [32, 32], 'align' => [6, 26], 'rem' => 7],
        5 => ['size' => 37, 'totalData' => 86, 'ecPerBlock' => 24, 'blocks' => [43, 43], 'align' => [6, 30], 'rem' => 7],
        6 => ['size' => 41, 'totalData' => 108, 'ecPerBlock' => 16, 'blocks' => [27, 27, 27, 27], 'align' => [6, 34], 'rem' => 7],
    ];

    private static ?array $exp = null;
    private static ?array $log = null;

    public static function render(string $text, int $pixelSize = 140, string $fg = '#064e3b'): string
    {
        $matrix = self::encodeMatrix($text);
        $n = count($matrix);
        $quiet = 4;
        $dim = $n + $quiet * 2;
        $path = '';
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if ($matrix[$r][$c] === 1) {
                    $x = $c + $quiet;
                    $y = $r + $quiet;
                    $path .= "M{$x},{$y}h1v1h-1z";
                }
            }
        }
        $safeFg = htmlspecialchars($fg, ENT_QUOTES, 'UTF-8');
        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d" shape-rendering="crispEdges" role="img" aria-label="QR Code Verifikasi"><rect width="%d" height="%d" fill="#ffffff"/><path d="%s" fill="%s"/></svg>',
            $pixelSize,
            $pixelSize,
            $dim,
            $dim,
            $dim,
            $dim,
            $path,
            $safeFg
        );
    }

    public static function encodeDataCodewords(string $text): array
    {
        $bytes = array_values(unpack('C*', $text));
        $len = count($bytes);
        $version = self::pickVersion($len);
        $spec = self::SPECS[$version];

        $bits = '0100' . str_pad(decbin($len), 8, '0', STR_PAD_LEFT);
        foreach ($bytes as $b) {
            $bits .= str_pad(decbin($b), 8, '0', STR_PAD_LEFT);
        }

        $totalBits = $spec['totalData'] * 8;
        $termLen = min(4, $totalBits - strlen($bits));
        $bits .= str_repeat('0', $termLen);

        $mod = strlen($bits) % 8;
        if ($mod !== 0) {
            $bits .= str_repeat('0', 8 - $mod);
        }

        $data = [];
        for ($i = 0, $n = strlen($bits); $i < $n; $i += 8) {
            $data[] = bindec(substr($bits, $i, 8));
        }

        $pads = [0xEC, 0x11];
        $pi = 0;
        while (count($data) < $spec['totalData']) {
            $data[] = $pads[$pi % 2];
            $pi++;
        }

        return ['version' => $version, 'data' => $data];
    }

    public static function rsComputeEc(array $data, int $ecCount): array
    {
        self::initGf();
        $gen = self::rsGenerator($ecCount);
        $msg = array_merge($data, array_fill(0, $ecCount, 0));
        $dataLen = count($data);
        for ($i = 0; $i < $dataLen; $i++) {
            $coef = $msg[$i];
            if ($coef === 0) {
                continue;
            }
            for ($j = 1; $j <= $ecCount; $j++) {
                $msg[$i + $j] ^= self::gfMul($gen[$j], $coef);
            }
        }
        return array_slice($msg, $dataLen, $ecCount);
    }

    public static function verifyRsBlock(array $codeword, int $ecCount): bool
    {
        self::initGf();
        $n = count($codeword);
        for ($i = 0; $i < $ecCount; $i++) {
            $eval = 0;
            $alpha = self::$exp[$i];
            for ($j = 0; $j < $n; $j++) {
                $eval = self::gfMul($eval, $alpha) ^ $codeword[$j];
            }
            if ($eval !== 0) {
                return false;
            }
        }
        return true;
    }

    public static function encodeMatrix(string $text): array
    {
        $encoded = self::encodeDataCodewords($text);
        $version = $encoded['version'];
        $spec = self::SPECS[$version];
        $data = $encoded['data'];

        // Split into RS blocks and compute EC bytes
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;
        foreach ($spec['blocks'] as $blkLen) {
            $blk = array_slice($data, $offset, $blkLen);
            $offset += $blkLen;
            $dataBlocks[] = $blk;
            $ecBlocks[] = self::rsComputeEc($blk, $spec['ecPerBlock']);
        }

        // Interleave data codewords, then EC codewords
        $stream = [];
        $maxDataLen = max(array_map('count', $dataBlocks));
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($dataBlocks as $blk) {
                if (isset($blk[$i])) {
                    $stream[] = $blk[$i];
                }
            }
        }
        for ($i = 0; $i < $spec['ecPerBlock']; $i++) {
            foreach ($ecBlocks as $ec) {
                $stream[] = $ec[$i];
            }
        }

        $bitStr = '';
        foreach ($stream as $byte) {
            $bitStr .= str_pad(decbin($byte), 8, '0', STR_PAD_LEFT);
        }
        $bitStr .= str_repeat('0', $spec['rem']);

        $size = $spec['size'];
        $grid = array_fill(0, $size, array_fill(0, $size, -1));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        // Finder patterns + separators
        self::placeFinder($grid, $reserved, 0, 0);
        self::placeFinder($grid, $reserved, 0, $size - 7);
        self::placeFinder($grid, $reserved, $size - 7, 0);

        // Alignment patterns
        $align = $spec['align'];
        foreach ($align as $ar) {
            foreach ($align as $ac) {
                if (($ar <= 8 && $ac <= 8) || ($ar <= 8 && $ac >= $size - 9) || ($ar >= $size - 9 && $ac <= 8)) {
                    continue;
                }
                self::placeAlignment($grid, $reserved, $ar, $ac);
            }
        }

        // Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            $bit = ($i % 2 === 0) ? 1 : 0;
            if (!$reserved[6][$i]) {
                $grid[6][$i] = $bit;
                $reserved[6][$i] = true;
            }
            if (!$reserved[$i][6]) {
                $grid[$i][6] = $bit;
                $reserved[$i][6] = true;
            }
        }

        // Dark module
        $grid[4 * $version + 9][8] = 1;
        $reserved[4 * $version + 9][8] = true;

        // Reserve format info cells
        self::reserveFormat($reserved, $size);

        // Place data bits in 2-column zigzag
        $bitIdx = 0;
        $bitLen = strlen($bitStr);
        $col = $size - 1;
        $upward = true;
        while ($col > 0) {
            if ($col === 6) {
                $col--;
            }
            for ($step = 0; $step < $size; $step++) {
                $row = $upward ? ($size - 1 - $step) : $step;
                for ($dc = 0; $dc < 2; $dc++) {
                    $c = $col - $dc;
                    if (!$reserved[$row][$c]) {
                        $grid[$row][$c] = $bitIdx < $bitLen ? (int) $bitStr[$bitIdx] : 0;
                        $bitIdx++;
                    }
                }
            }
            $upward = !$upward;
            $col -= 2;
        }

        // Pick best mask 0..7
        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;
        $bestGrid = $grid;
        for ($mask = 0; $mask < 8; $mask++) {
            $cand = $grid;
            for ($r = 0; $r < $size; $r++) {
                for ($c = 0; $c < $size; $c++) {
                    if (!$reserved[$r][$c] && self::maskCond($mask, $r, $c)) {
                        $cand[$r][$c] ^= 1;
                    }
                }
            }
            self::applyFormat($cand, $size, $mask);
            $penalty = self::scorePenalty($cand, $size);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMask = $mask;
                $bestGrid = $cand;
            }
        }
        unset($bestMask);
        return $bestGrid;
    }

    private static function pickVersion(int $byteLen): int
    {
        foreach (self::SPECS as $v => $spec) {
            // Byte mode header: 4 + 8 = 12 bits; ceil((12 + byteLen*8) / 8) = byteLen + 2
            if ($byteLen + 2 <= $spec['totalData']) {
                return $v;
            }
        }
        throw new \RuntimeException('URL verifikasi terlalu panjang untuk QR code (maks 106 byte).');
    }

    private static function placeFinder(array &$grid, array &$reserved, int $top, int $left): void
    {
        $size = count($grid);
        for ($r = -1; $r <= 7; $r++) {
            for ($c = -1; $c <= 7; $c++) {
                $rr = $top + $r;
                $cc = $left + $c;
                if ($rr < 0 || $rr >= $size || $cc < 0 || $cc >= $size) {
                    continue;
                }
                if ($r === -1 || $r === 7 || $c === -1 || $c === 7) {
                    $grid[$rr][$cc] = 0;
                } elseif ($r === 0 || $r === 6 || $c === 0 || $c === 6 || ($r >= 2 && $r <= 4 && $c >= 2 && $c <= 4)) {
                    $grid[$rr][$cc] = 1;
                } else {
                    $grid[$rr][$cc] = 0;
                }
                $reserved[$rr][$cc] = true;
            }
        }
    }

    private static function placeAlignment(array &$grid, array &$reserved, int $cr, int $cc): void
    {
        for ($r = -2; $r <= 2; $r++) {
            for ($c = -2; $c <= 2; $c++) {
                $dist = max(abs($r), abs($c));
                $grid[$cr + $r][$cc + $c] = ($dist === 1) ? 0 : 1;
                $reserved[$cr + $r][$cc + $c] = true;
            }
        }
    }

    private static function reserveFormat(array &$reserved, int $size): void
    {
        for ($i = 0; $i <= 8; $i++) {
            if ($i !== 6) {
                $reserved[8][$i] = true;
                $reserved[$i][8] = true;
            }
        }
        for ($i = 0; $i < 8; $i++) {
            $reserved[8][$size - 1 - $i] = true;
        }
        for ($i = 0; $i < 7; $i++) {
            $reserved[$size - 1 - $i][8] = true;
        }
    }

    private static function formatBits(int $mask): int
    {
        // ECC Level M = 00
        $data = ($mask & 7);
        $d = $data << 10;
        for ($i = 4; $i >= 0; $i--) {
            if (($d >> ($i + 10)) & 1) {
                $d ^= (0x537 << $i);
            }
        }
        return (($data << 10) | $d) ^ 0x5412;
    }

    private static function applyFormat(array &$grid, int $size, int $mask): void
    {
        $fmt = self::formatBits($mask);
        // Bit 0 is LSB placed at [size-1][8] / [8][size-1], bit 14 is MSB at [8][0]
        $coordsA = [
            [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
            [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8],
        ];
        $coordsB = [
            [$size - 1, 8], [$size - 2, 8], [$size - 3, 8], [$size - 4, 8],
            [$size - 5, 8], [$size - 6, 8], [$size - 7, 8],
            [8, $size - 8], [8, $size - 7], [8, $size - 6], [8, $size - 5],
            [8, $size - 4], [8, $size - 3], [8, $size - 2], [8, $size - 1],
        ];
        for ($i = 0; $i < 15; $i++) {
            $bit = ($fmt >> (14 - $i)) & 1;
            $grid[$coordsA[$i][0]][$coordsA[$i][1]] = $bit;
            $grid[$coordsB[$i][0]][$coordsB[$i][1]] = $bit;
        }
    }

    private static function maskCond(int $mask, int $r, int $c): bool
    {
        return match ($mask) {
            0 => ($r + $c) % 2 === 0,
            1 => $r % 2 === 0,
            2 => $c % 3 === 0,
            3 => ($r + $c) % 3 === 0,
            4 => (intdiv($r, 2) + intdiv($c, 3)) % 2 === 0,
            5 => (($r * $c) % 2 + ($r * $c) % 3) === 0,
            6 => (($r * $c) % 2 + ($r * $c) % 3) % 2 === 0,
            default => (($r + $c) % 2 + ($r * $c) % 3) % 2 === 0,
        };
    }

    private static function scorePenalty(array $g, int $n): int
    {
        $penalty = 0;
        // Rule 1: consecutive runs >= 5
        for ($r = 0; $r < $n; $r++) {
            $run = 1;
            for ($c = 1; $c < $n; $c++) {
                if ($g[$r][$c] === $g[$r][$c - 1]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $penalty += $run - 2;
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $penalty += $run - 2;
            }
        }
        for ($c = 0; $c < $n; $c++) {
            $run = 1;
            for ($r = 1; $r < $n; $r++) {
                if ($g[$r][$c] === $g[$r - 1][$c]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $penalty += $run - 2;
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $penalty += $run - 2;
            }
        }
        // Rule 2: 2x2 blocks
        for ($r = 0; $r < $n - 1; $r++) {
            for ($c = 0; $c < $n - 1; $c++) {
                $v = $g[$r][$c];
                if ($g[$r][$c + 1] === $v && $g[$r + 1][$c] === $v && $g[$r + 1][$c + 1] === $v) {
                    $penalty += 3;
                }
            }
        }
        // Rule 3: finder-like pattern
        $patA = [1, 0, 1, 1, 1, 0, 1, 0, 0, 0, 0];
        $patB = [0, 0, 0, 0, 1, 0, 1, 1, 1, 0, 1];
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c <= $n - 11; $c++) {
                $slice = array_slice($g[$r], $c, 11);
                if ($slice === $patA || $slice === $patB) {
                    $penalty += 40;
                }
            }
        }
        for ($c = 0; $c < $n; $c++) {
            for ($r = 0; $r <= $n - 11; $r++) {
                $colSlice = [];
                for ($k = 0; $k < 11; $k++) {
                    $colSlice[] = $g[$r + $k][$c];
                }
                if ($colSlice === $patA || $colSlice === $patB) {
                    $penalty += 40;
                }
            }
        }
        // Rule 4: dark ratio
        $dark = 0;
        for ($r = 0; $r < $n; $r++) {
            $dark += array_sum($g[$r]);
        }
        $pct = ($dark * 100) / ($n * $n);
        $prev = intdiv((int) floor($pct), 5) * 5;
        $next = $prev + 5;
        $penalty += min(abs($prev - 50) / 5, abs($next - 50) / 5) * 10;
        return (int) $penalty;
    }

    private static function initGf(): void
    {
        if (self::$exp !== null) {
            return;
        }
        self::$exp = array_fill(0, 512, 0);
        self::$log = array_fill(0, 256, 0);
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            self::$exp[$i] = $x;
            self::$log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            self::$exp[$i] = self::$exp[$i - 255];
        }
    }

    private static function gfMul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }
        return self::$exp[self::$log[$a] + self::$log[$b]];
    }

    private static function polyMul(array $p, array $q): array
    {
        $res = array_fill(0, count($p) + count($q) - 1, 0);
        foreach ($p as $i => $pv) {
            foreach ($q as $j => $qv) {
                $res[$i + $j] ^= self::gfMul($pv, $qv);
            }
        }
        return $res;
    }

    private static function rsGenerator(int $degree): array
    {
        $poly = [1];
        for ($i = 0; $i < $degree; $i++) {
            $poly = self::polyMul($poly, [1, self::$exp[$i]]);
        }
        return $poly;
    }
}
