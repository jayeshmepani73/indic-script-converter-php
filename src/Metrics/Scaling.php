<?php

declare(strict_types=1);

namespace Lipimala\Metrics;

use InvalidArgumentException;

use function Lipimala\inspectUnicodeScalars;

/**
 * @internal
 */
function scalingLecuyerNextInt(int &$s1, int &$s2): int
{
    $k1 = intdiv($s1, 53668);
    $s1 = 40014 * ($s1 - $k1 * 53668) - $k1 * 12211;
    if ($s1 < 0) {
        $s1 += 2147483563;
    }

    $k2 = intdiv($s2, 52774);
    $s2 = 40692 * ($s2 - $k2 * 52774) - $k2 * 3791;
    if ($s2 < 0) {
        $s2 += 2147483399;
    }

    $z = $s1 - $s2;
    if ($z < 1) {
        $z += 2147483562;
    }

    return $z - 1;
}

/**
 * @internal
 */
function scalingLecuyerNextBelow(int &$s1, int &$s2, int $bound): int
{
    $limit = 2147483562 - (2147483562 % $bound);
    while (true) {
        $value = scalingLecuyerNextInt($s1, $s2);
        if ($value < $limit) {
            return $value % $bound;
        }
    }
}

/**
 * @param list<float> $xs
 * @param list<float> $ys
 *
 * @return array<string, mixed>|null
 *
 * @internal
 */
function olsLogFit(array $xs, array $ys): ?array
{
    $n = count($xs);
    $meanX = (float) (array_sum($xs) / $n);
    $meanY = (float) (array_sum($ys) / $n);
    $sxx = 0.0;
    foreach ($xs as $x) {
        $d = $x - $meanX;
        $sxx += $d * $d;
    }

    if ($sxx === 0.0) {
        return null;
    }

    $sxy = 0.0;
    for ($i = 0; $i < $n; ++$i) {
        $sxy += ($xs[$i] - $meanX) * ($ys[$i] - $meanY);
    }

    $slope = $sxy / $sxx;
    $intercept = $meanY - $slope * $meanX;
    $residuals = [];
    $sse = 0.0;
    $sst = 0.0;
    for ($i = 0; $i < $n; ++$i) {
        $r = $ys[$i] - ($intercept + $slope * $xs[$i]);
        $residuals[] = $r;
        $sse += $r * $r;
        $dy = $ys[$i] - $meanY;
        $sst += $dy * $dy;
    }

    $rSquared = $sst === 0.0 ? null : max(0.0, min(1.0, 1.0 - $sse / $sst));

    return [
        'slope' => $slope,
        'intercept' => $intercept,
        'residuals' => $residuals,
        'rSquared' => $rSquared,
        'rmse' => sqrt($sse / $n),
    ];
}

/**
 * Zipf log-log rank-frequency OLS fit ln(f) = ln(C) - s * ln(r).
 *
 * @param list<int> $frequencies
 *
 * @return array<string, mixed>
 */
function zipfLawFit(array $frequencies): array
{
    if (! array_is_list($frequencies)) {
        throw new InvalidArgumentException('Expected a list of positive integer frequencies');
    }

    $limit = min(PHP_INT_MAX, 9007199254740991);
    foreach ($frequencies as $f) {
        if (! is_int($f) || $f < 1 || $f > $limit) {
            throw new InvalidArgumentException('Frequencies must be positive safe integers');
        }
    }

    $ordered = $frequencies;
    rsort($ordered, SORT_NUMERIC);
    $v = count($ordered);
    $tokenCount = array_sum($ordered);
    $base = [
        'typeCount' => $v,
        'tokenCount' => $tokenCount,
        'unit' => 'rank-frequency',
    ];
    if ($v < 2) {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'At least two distinct frequency ranks are required',
            'exponentS' => null,
            'constantC' => null,
            'slope' => null,
            'intercept' => null,
            'rSquared' => null,
            'rmse' => null,
            'residuals' => [],
        ];
    }

    $xs = [];
    $ys = [];
    for ($i = 0; $i < $v; ++$i) {
        $xs[] = log($i + 1);
        $ys[] = log($ordered[$i]);
    }

    $fit = olsLogFit($xs, $ys);
    if ($fit === null) {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'At least two distinct frequency ranks are required',
            'exponentS' => null,
            'constantC' => null,
            'slope' => null,
            'intercept' => null,
            'rSquared' => null,
            'rmse' => null,
            'residuals' => [],
        ];
    }

    $slope = (float) $fit['slope'];
    $intercept = (float) $fit['intercept'];
    $exponentS = -$slope;

    return $base + [
        'kind' => 'observed',
        'value' => $exponentS,
        'reason' => null,
        'exponentS' => $exponentS,
        'constantC' => exp($intercept),
        'slope' => $slope,
        'intercept' => $intercept,
        'rSquared' => $fit['rSquared'],
        'rmse' => $fit['rmse'],
        'residuals' => $fit['residuals'],
    ];
}

/**
 * @param list<int> $frequencies
 *
 * @return array<string, mixed>
 */
function zipf_law_fit(array $frequencies): array
{
    return zipfLawFit($frequencies);
}

/**
 * Heaps log-log vocabulary growth OLS fit ln(V) = ln(K) + beta * ln(N).
 *
 * @param list<int> $tokenCounts
 * @param list<int> $typeCounts
 *
 * @return array<string, mixed>
 */
function heapsLawFit(array $tokenCounts, array $typeCounts): array
{
    if (! array_is_list($tokenCounts) || ! array_is_list($typeCounts)) {
        throw new InvalidArgumentException('Expected two lists of positive safe integers');
    }

    if (count($tokenCounts) !== count($typeCounts)) {
        throw new InvalidArgumentException('Token and type count lists must have equal length');
    }

    $limit = min(PHP_INT_MAX, 9007199254740991);
    $m = count($tokenCounts);
    for ($i = 0; $i < $m; ++$i) {
        $nVal = $tokenCounts[$i];
        $vVal = $typeCounts[$i];
        if (! is_int($nVal) || ! is_int($vVal) || $nVal < 1 || $vVal < 1 || $vVal > $nVal || $nVal > $limit) {
            throw new InvalidArgumentException('Counts must be positive safe integers with V <= N');
        }
    }

    $base = ['pointCount' => $m, 'unit' => 'vocabulary-growth'];
    if ($m < 2) {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'At least two distinct corpus sizes are required',
            'beta' => null,
            'constantK' => null,
            'slope' => null,
            'intercept' => null,
            'rSquared' => null,
            'rmse' => null,
            'residuals' => [],
        ];
    }

    $xs = array_map(log(...), $tokenCounts);
    $ys = array_map(log(...), $typeCounts);
    $fit = olsLogFit($xs, $ys);
    if ($fit === null) {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'Token counts must contain at least two distinct values',
            'beta' => null,
            'constantK' => null,
            'slope' => null,
            'intercept' => null,
            'rSquared' => null,
            'rmse' => null,
            'residuals' => [],
        ];
    }

    $slope = (float) $fit['slope'];
    $intercept = (float) $fit['intercept'];

    return $base + [
        'kind' => 'observed',
        'value' => $slope,
        'reason' => null,
        'beta' => $slope,
        'constantK' => exp($intercept),
        'slope' => $slope,
        'intercept' => $intercept,
        'rSquared' => $fit['rSquared'],
        'rmse' => $fit['rmse'],
        'residuals' => $fit['residuals'],
    ];
}

/**
 * @param list<int> $token_counts
 * @param list<int> $type_counts
 *
 * @return array<string, mixed>
 */
function heaps_law_fit(array $token_counts, array $type_counts): array
{
    return heapsLawFit($token_counts, $type_counts);
}

/**
 * @param list<int> $sampleSizes
 * @param list<float> $meanTtrs
 *
 * @internal
 */
function vocdSse(float $logD, array $sampleSizes, array $meanTtrs): float
{
    $d = exp($logD);
    $total = 0.0;
    foreach ($sampleSizes as $i => $n) {
        $ttr = ($d / $n) * (sqrt(1.0 + (2.0 * $n) / $d) - 1.0);
        $diff = $ttr - $meanTtrs[$i];
        $total += $diff * $diff;
    }

    return $total;
}

/**
 * @param list<int> $sampleSizes
 * @param list<float> $meanTtrs
 *
 * @internal
 */
function vocdDeriv(float $logD, array $sampleSizes, array $meanTtrs): float
{
    $d = exp($logD);
    $total = 0.0;
    foreach ($sampleSizes as $i => $n) {
        $r = $n / $d;
        $s = sqrt(1.0 + 2.0 * $r);
        $dg = $r / ($s * (1.0 + $r + $s));
        $ttr = ($d / $n) * ($s - 1.0);
        $total += ($ttr - $meanTtrs[$i]) * $dg;
    }

    return $total;
}

/**
 * Deterministic subsampling voc-D estimator.
 *
 * @param list<string> $tokens
 * @param list<int>|null $sampleSizes
 *
 * @return array<string, mixed>
 */
function vocD(array $tokens, int $seed = 1, int $trials = 100, ?array $sampleSizes = null): array
{
    if (! array_is_list($tokens)) {
        throw new InvalidArgumentException('Expected a list of string tokens');
    }

    foreach ($tokens as $t) {
        if (! is_string($t)) {
            throw new InvalidArgumentException('Expected a list of string tokens');
        }
    }

    if ($seed < 1 || $seed > 2147483562) {
        throw new InvalidArgumentException('Seed must be an integer in [1, 2147483562]');
    }

    if ($trials < 1 || $trials > 1000) {
        throw new InvalidArgumentException('Trials must be an integer in [1, 1000]');
    }

    $sizes = $sampleSizes ?? range(35, 50);
    if (! array_is_list($sizes) || $sizes === []) {
        throw new InvalidArgumentException('Sample sizes must be a nonempty list of integers >= 2');
    }

    $limit = min(PHP_INT_MAX, 9007199254740991);
    foreach ($sizes as $s) {
        if (! is_int($s) || $s < 2 || $s > $limit) {
            throw new InvalidArgumentException('Sample sizes must be a nonempty list of integers >= 2');
        }
    }

    $nTokens = count($tokens);
    $tokenIds = [];
    $encoded = [];
    foreach ($tokens as $t) {
        $key = 't:'.base64_encode($t);
        if (! array_key_exists($key, $tokenIds)) {
            $tokenIds[$key] = count($tokenIds);
        }

        $encoded[] = $tokenIds[$key];
    }

    $nTypes = count($tokenIds);
    $base = [
        'tokenCount' => $nTokens,
        'typeCount' => $nTypes,
        'sampleSizes' => array_values($sizes),
        'trials' => $trials,
        'seed' => $seed,
        'protocol' => 'lecuyer-1988-subsampling',
        'unit' => 'D',
    ];
    $maxSize = max($sizes);
    if ($nTokens < $maxSize) {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'Token count is smaller than the largest sample size',
            'meanTtrs' => [],
            'sse' => null,
            'rmse' => null,
        ];
    }

    if ($nTypes < 2) {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'At least two distinct token types are required',
            'meanTtrs' => [],
            'sse' => null,
            'rmse' => null,
        ];
    }

    $s1 = $seed;
    $s2 = ($seed % 2147483398) + 1;
    $indices = range(0, $nTokens - 1);
    $meanTtrs = [];
    foreach ($sizes as $size) {
        $ttrSum = 0.0;
        for ($tr = 0; $tr < $trials; ++$tr) {
            $seen = [];
            for ($i = 0; $i < $size; ++$i) {
                $j = $i + scalingLecuyerNextBelow($s1, $s2, $nTokens - $i);
                $tmp = $indices[$i];
                $indices[$i] = $indices[$j];
                $indices[$j] = $tmp;
                $seen[$encoded[$indices[$i]]] = true;
            }

            $ttrSum += count($seen) / $size;
        }

        $meanTtrs[] = $ttrSum / $trials;
    }

    $allOne = true;
    foreach ($meanTtrs as $t) {
        if ($t < 1.0 - 1e-12) {
            $allOne = false;
            break;
        }
    }

    if ($allOne) {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'Sample TTR is identically 1.0; D is unbounded',
            'meanTtrs' => $meanTtrs,
            'sse' => null,
            'rmse' => null,
        ];
    }

    $loGrid = -14.0;
    $hiGrid = 16.0;
    $steps = 60;
    $grid = [];
    $vals = [];
    for ($i = 0; $i <= $steps; ++$i) {
        $x = $loGrid + (($hiGrid - $loGrid) * $i) / $steps;
        $grid[] = $x;
        $vals[] = vocdSse($x, $sizes, $meanTtrs);
    }

    $bestI = 0;
    for ($i = 1; $i <= $steps; ++$i) {
        if ($vals[$i] < $vals[$bestI]) {
            $bestI = $i;
        }
    }

    $a = $grid[max(0, $bestI - 1)];
    $b = $grid[min($steps, $bestI + 1)];
    if (vocdDeriv($a, $sizes, $meanTtrs) <= 0.0 && vocdDeriv($b, $sizes, $meanTtrs) >= 0.0) {
        for ($step = 0; $step < 80; ++$step) {
            $mid = ($a + $b) / 2.0;
            if (vocdDeriv($mid, $sizes, $meanTtrs) < 0.0) {
                $a = $mid;
            } else {
                $b = $mid;
            }
        }
    } else {
        $phi = (sqrt(5.0) - 1.0) / 2.0;
        $c = $b - $phi * ($b - $a);
        $dPt = $a + $phi * ($b - $a);
        $fc = vocdSse($c, $sizes, $meanTtrs);
        $fd = vocdSse($dPt, $sizes, $meanTtrs);
        for ($step = 0; $step < 80; ++$step) {
            if ($fc < $fd) {
                $b = $dPt;
                $dPt = $c;
                $fd = $fc;
                $c = $b - $phi * ($b - $a);
                $fc = vocdSse($c, $sizes, $meanTtrs);
            } else {
                $a = $c;
                $c = $dPt;
                $fc = $fd;
                $dPt = $a + $phi * ($b - $a);
                $fd = vocdSse($dPt, $sizes, $meanTtrs);
            }
        }
    }

    $bestLogD = ($a + $b) / 2.0;
    $dValue = exp($bestLogD);
    $sse = vocdSse($bestLogD, $sizes, $meanTtrs);

    return $base + [
        'kind' => 'observed',
        'value' => $dValue,
        'reason' => null,
        'meanTtrs' => $meanTtrs,
        'sse' => $sse,
        'rmse' => sqrt($sse / count($sizes)),
    ];
}

/**
 * @param list<string> $tokens
 * @param list<int>|null $sample_sizes
 *
 * @return array<string, mixed>
 */
function voc_d(array $tokens, int $seed = 1, int $trials = 100, ?array $sample_sizes = null): array
{
    return vocD($tokens, $seed, $trials, $sample_sizes);
}

/**
 * Compute Ure's lexical density (proportion and percentage) from token counts.
 *
 * @return array<string, mixed>
 */
function lexicalDensity(int $lexicalCount, int $totalCount): array
{
    if ($lexicalCount < 0 || $totalCount < 0 || $lexicalCount > $totalCount || $totalCount > 9007199254740991) {
        throw new InvalidArgumentException('Counts must be nonnegative safe integers with lexicalCount <= totalCount');
    }

    $base = [
        'lexicalCount' => $lexicalCount,
        'totalCount' => $totalCount,
        'numerator' => $lexicalCount,
        'denominator' => $totalCount,
        'unit' => 'ratio',
        'formulaVersion' => '1.0',
    ];
    if ($totalCount === 0) {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'proportion' => null,
            'percentage' => null,
            'reason' => 'No tokens supplied',
        ];
    }

    $proportion = (float) $lexicalCount / $totalCount;

    return $base + [
        'kind' => 'observed',
        'value' => $proportion,
        'proportion' => $proportion,
        'percentage' => $proportion * 100.0,
        'reason' => null,
    ];
}

/**
 * @return array<string, mixed>
 */
function lexical_density(int $lexical_count, int $total_count): array
{
    return lexicalDensity($lexical_count, $total_count);
}

/**
 * Compute cross-port deterministic LZ77 UTF-8 byte compression ratio.
 *
 * @return array<string, mixed>
 */
function compressionRatio(string $text): array
{
    $scalarRes = inspectUnicodeScalars($text);
    if ($scalarRes['scalars'] === null) {
        return [
            'original' => $text,
            'kind' => 'unavailable',
            'value' => null,
            'inverseRatio' => null,
            'uncompressedBytes' => null,
            'compressedBytes' => null,
            'encoding' => 'utf-8',
            'algorithm' => 'deterministic-lz77-utf8-v1',
            'reason' => 'Invalid Unicode scalar input',
        ];
    }

    $n = strlen($text);
    if ($n === 0) {
        return [
            'original' => $text,
            'kind' => 'unavailable',
            'value' => null,
            'inverseRatio' => null,
            'uncompressedBytes' => 0,
            'compressedBytes' => 0,
            'encoding' => 'utf-8',
            'algorithm' => 'deterministic-lz77-utf8-v1',
            'reason' => 'Empty input has zero UTF-8 bytes',
        ];
    }

    $compressedBytes = 0;
    $pos = 0;
    while ($pos < $n) {
        $bestLen = 0;
        $windowStart = max(0, $pos - 255);
        $maxLen = min(255, $n - $pos);
        if ($maxLen >= 3) {
            for ($cand = $windowStart; $cand < $pos; ++$cand) {
                $length = 0;
                while ($length < $maxLen && $text[$cand + $length] === $text[$pos + $length]) {
                    ++$length;
                }

                if ($length > $bestLen) {
                    $bestLen = $length;
                }
            }
        }

        if ($bestLen >= 3) {
            $compressedBytes += 3;
            $pos += $bestLen;
        } else {
            $compressedBytes += 2;
            ++$pos;
        }
    }

    return [
        'original' => $text,
        'kind' => 'observed',
        'value' => (float) $n / $compressedBytes,
        'inverseRatio' => (float) $compressedBytes / $n,
        'uncompressedBytes' => $n,
        'compressedBytes' => $compressedBytes,
        'encoding' => 'utf-8',
        'algorithm' => 'deterministic-lz77-utf8-v1',
        'reason' => null,
    ];
}

/**
 * @return array<string, mixed>
 */
function compression_ratio(string $text): array
{
    return compressionRatio($text);
}
