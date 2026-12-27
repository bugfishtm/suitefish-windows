<?php
/**
 * Minimal QR code generator (byte mode, error correction M, versions 1-12), so
 * that 2FA secrets never leave this server for an external QR service.
 */
declare(strict_types=1);

function qr_svg(string $text): string
{
    $m = qr_matrix($text);
    $n = count($m);
    $path = '';
    foreach ($m as $y => $row) {
        foreach ($row as $x => $dark) {
            if ($dark) {
                $path .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h1v1h-1z';
            }
        }
    }
    $s = $n + 8;
    return '<svg xmlns="http://www.w3.org/2000/svg" class="qr" viewBox="0 0 ' . $s . ' ' . $s . '" shape-rendering="crispEdges" role="img" aria-label="QR code">'
        . '<path fill="#fff" d="M0 0h' . $s . 'v' . $s . 'H0z"/><path fill="#000" d="' . $path . '"/></svg>';
}

/** @return array<int, array<int, bool>> rows of modules, true = dark */
function qr_matrix(string $text): array
{
    // Error correction codewords per block and number of blocks, level M.
    $eccLen = [1 => 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22];
    $blocks = [1 => 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8];

    for ($ver = 1; ; $ver++) {
        if ($ver > 12) {
            throw new LengthException('Text too long for a QR code');
        }
        $raw = (16 * $ver + 128) * $ver + 64;
        if ($ver >= 2) {
            $align = intdiv($ver, 7) + 2;
            $raw -= (25 * $align - 10) * $align - 55;
            if ($ver >= 7) {
                $raw -= 36;
            }
        }
        $total = intdiv($raw, 8);
        $capacity = $total - $eccLen[$ver] * $blocks[$ver];
        $countBits = $ver < 10 ? 8 : 16;
        if (4 + $countBits + 8 * strlen($text) <= $capacity * 8) {
            break;
        }
    }

    // Data bits: mode, length, bytes, terminator, padding.
    $bits = '0100' . str_pad(decbin(strlen($text)), $countBits, '0', STR_PAD_LEFT);
    foreach (str_split($text) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $bits .= str_repeat('0', min(4, $capacity * 8 - strlen($bits)));
    $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
    $data = array_map('bindec', str_split($bits, 8));
    for ($pad = 0xEC; count($data) < $capacity; $pad ^= 0xEC ^ 0x11) {
        $data[] = $pad;
    }

    // Split into blocks, add Reed-Solomon codewords and interleave.
    $mul = function (int $a, int $b): int {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($b >> $i) & 1) * $a;
        }
        return $z;
    };
    $deg = $eccLen[$ver];
    $gen = array_fill(0, $deg, 0);
    $gen[$deg - 1] = 1;
    for ($i = 0, $root = 1; $i < $deg; $i++, $root = $mul($root, 2)) {
        for ($j = 0; $j < $deg; $j++) {
            $gen[$j] = $mul($gen[$j], $root) ^ ($gen[$j + 1] ?? 0);
        }
    }
    $nb = $blocks[$ver];
    $short = $nb - $total % $nb;
    $shortLen = intdiv($total, $nb) - $deg;
    $dataBlocks = $eccBlocks = [];
    for ($i = 0, $k = 0; $i < $nb; $i++) {
        $block = array_slice($data, $k, $shortLen + ($i < $short ? 0 : 1));
        $k += count($block);
        $rem = array_fill(0, $deg, 0);
        foreach ($block as $b) {
            $factor = $b ^ array_shift($rem);
            $rem[] = 0;
            foreach ($gen as $j => $g) {
                $rem[$j] ^= $mul($g, $factor);
            }
        }
        $dataBlocks[] = $block;
        $eccBlocks[] = $rem;
    }
    $stream = [];
    for ($i = 0; $i <= $shortLen; $i++) {
        foreach ($dataBlocks as $block) {
            if (isset($block[$i])) {
                $stream[] = $block[$i];
            }
        }
    }
    for ($i = 0; $i < $deg; $i++) {
        foreach ($eccBlocks as $block) {
            $stream[] = $block[$i];
        }
    }

    // Function patterns. $fixed marks modules that carry no data.
    $size = $ver * 4 + 17;
    $m = $fixed = array_fill(0, $size, array_fill(0, $size, false));
    $set = function (int $x, int $y, bool $dark) use (&$m, &$fixed, $size): void {
        if ($x >= 0 && $y >= 0 && $x < $size && $y < $size) {
            $m[$y][$x] = $dark;
            $fixed[$y][$x] = true;
        }
    };
    for ($i = 0; $i < $size; $i++) {
        $set(6, $i, $i % 2 === 0);
        $set($i, 6, $i % 2 === 0);
    }
    foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$cx, $cy]) {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $d = max(abs($dx), abs($dy));
                $set($cx + $dx, $cy + $dy, $d !== 2 && $d !== 4);
            }
        }
    }
    if ($ver >= 2) {
        $count = intdiv($ver, 7) + 2;
        $step = (int) ceil(($size - 13) / ($count * 2 - 2)) * 2;
        $pos = [6];
        for ($i = 0, $p = $size - 7; $i < $count - 1; $i++, $p -= $step) {
            array_splice($pos, 1, 0, [$p]);
        }
        foreach ($pos as $i => $cy) {
            foreach ($pos as $j => $cx) {
                if (($i === 0 && ($j === 0 || $j === $count - 1)) || ($i === $count - 1 && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $set($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
    }
    // Format information: level M (00), mask 0 (000).
    $rem = 0;
    for ($i = 0; $i < 10; $i++) {
        $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
    }
    $format = $rem ^ 0x5412;
    $bit = fn (int $v, int $i): bool => (($v >> $i) & 1) === 1;
    for ($i = 0; $i <= 5; $i++) {
        $set(8, $i, $bit($format, $i));
    }
    $set(8, 7, $bit($format, 6));
    $set(8, 8, $bit($format, 7));
    $set(7, 8, $bit($format, 8));
    for ($i = 9; $i < 15; $i++) {
        $set(14 - $i, 8, $bit($format, $i));
    }
    for ($i = 0; $i < 8; $i++) {
        $set($size - 1 - $i, 8, $bit($format, $i));
    }
    for ($i = 8; $i < 15; $i++) {
        $set(8, $size - 15 + $i, $bit($format, $i));
    }
    $set(8, $size - 8, true);
    if ($ver >= 7) {
        $rem = $ver;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        }
        $info = $ver << 12 | $rem;
        for ($i = 0; $i < 18; $i++) {
            $a = $size - 11 + $i % 3;
            $b = intdiv($i, 3);
            $set($a, $b, $bit($info, $i));
            $set($b, $a, $bit($info, $i));
        }
    }

    // Place the data in zigzag order and apply mask 0.
    $i = 0;
    for ($right = $size - 1; $right >= 1; $right -= 2) {
        if ($right === 6) {
            $right = 5;
        }
        for ($v = 0; $v < $size; $v++) {
            for ($j = 0; $j < 2; $j++) {
                $x = $right - $j;
                $y = (($right + 1) & 2) === 0 ? $size - 1 - $v : $v;
                if (!$fixed[$y][$x]) {
                    $dark = $i < count($stream) * 8 && $bit($stream[$i >> 3], 7 - ($i & 7));
                    $m[$y][$x] = $dark !== (($x + $y) % 2 === 0);
                    $i++;
                }
            }
        }
    }
    return $m;
}
