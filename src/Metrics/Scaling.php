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

/**
 * @param list<float> $sortedVals
 */
function scalingType7Quantile(array $sortedVals, float $p): float
{
    $h = (count($sortedVals) - 1) * $p;
    $lo = (int) floor($h);
    $hi = (int) ceil($h);
    $fraction = $h - $lo;
    if ($sortedVals[$lo] === $sortedVals[$hi]) {
        return $sortedVals[$lo];
    }
    if (max(abs($sortedVals[$lo]), abs($sortedVals[$hi])) < 2.2250738585072014e-308) {
        $scale = 4503599627370496.0;

        return (($sortedVals[$lo] * $scale) * (1.0 - $fraction) + ($sortedVals[$hi] * $scale) * $fraction) / $scale;
    }

    return $sortedVals[$lo] * (1.0 - $fraction) + $sortedVals[$hi] * $fraction;
}

/**
 * Compute reference-corpus lexical sophistication, coverage, OOV rate, rare share, and AoA.
 *
 * @param list<string> $tokens
 * @param array<string, float|int> $referenceFrequencies
 * @param array<string, float|int>|null $ageOfAcquisition
 *
 * @return array<string, mixed>
 */
function lexicalSophistication(
    array $tokens,
    array $referenceFrequencies,
    float|int|null $referenceTotal = null,
    ?float $thresholdPercentile = null,
    float|int|null $frequencyThreshold = null,
    ?array $ageOfAcquisition = null,
    ?string $provenance = null,
): array {
    if (! array_is_list($tokens)) {
        throw new InvalidArgumentException('Expected a list of string tokens');
    }
    foreach ($tokens as $t) {
        if (! is_string($t)) {
            throw new InvalidArgumentException('Expected a list of string tokens');
        }
    }
    if ($referenceFrequencies === [] || array_is_list($referenceFrequencies)) {
        throw new InvalidArgumentException('reference_frequencies must be a nonempty mapping of token to positive frequency');
    }

    $refFreqs = [];
    foreach ($referenceFrequencies as $key => $val) {
        $kStr = (string) $key;
        if ($kStr === '' || (! is_int($val) && ! is_float($val)) || ! is_finite((float) $val) || (float) $val <= 0.0) {
            throw new InvalidArgumentException('reference_frequencies values must be positive finite numbers');
        }
        $refFreqs[$kStr] = (float) $val;
    }

    $refTotalVal = null;
    if ($referenceTotal !== null) {
        if (! is_finite((float) $referenceTotal) || (float) $referenceTotal <= 0.0) {
            throw new InvalidArgumentException('reference_total must be a positive finite number');
        }
        $refTotalVal = (float) $referenceTotal;
    }

    if ($thresholdPercentile !== null && $frequencyThreshold !== null) {
        throw new InvalidArgumentException('Specify either threshold_percentile or frequency_threshold, not both');
    }
    $threshPct = null;
    if ($thresholdPercentile !== null) {
        if (! is_finite($thresholdPercentile) || $thresholdPercentile <= 0.0 || $thresholdPercentile >= 1.0) {
            throw new InvalidArgumentException('threshold_percentile must be in (0, 1)');
        }
        $threshPct = $thresholdPercentile;
    }
    $freqThresh = null;
    if ($frequencyThreshold !== null) {
        if (! is_finite((float) $frequencyThreshold) || (float) $frequencyThreshold <= 0.0) {
            throw new InvalidArgumentException('frequency_threshold must be a positive finite number');
        }
        $freqThresh = (float) $frequencyThreshold;
    }

    $aoaMap = null;
    if ($ageOfAcquisition !== null) {
        $aoaMap = [];
        foreach ($ageOfAcquisition as $key => $val) {
            $kStr = (string) $key;
            if ($kStr === '' || (! is_int($val) && ! is_float($val)) || ! is_finite((float) $val) || (float) $val < 0.0) {
                throw new InvalidArgumentException('age_of_acquisition values must be nonnegative finite numbers');
            }
            $aoaMap[$kStr] = (float) $val;
        }
    }

    $cleanProvenance = null;
    if ($provenance !== null) {
        $trimmed = trim($provenance);
        if ($trimmed === '') {
            throw new InvalidArgumentException('provenance must be a nonempty string when provided');
        }
        $cleanProvenance = $trimmed;
    }

    $nTokens = count($tokens);
    $uniqueMap = [];
    foreach ($tokens as $t) {
        $uniqueMap[$t] = true;
    }
    $nTypes = count($uniqueMap);

    $coveredFreqs = [];
    foreach ($tokens as $t) {
        if (array_key_exists($t, $refFreqs)) {
            $coveredFreqs[] = $refFreqs[$t];
        }
    }
    $coveredTokens = count($coveredFreqs);
    $oovTokens = $nTokens - $coveredTokens;
    $coveredTypes = 0;
    foreach (array_keys($uniqueMap) as $t) {
        if (array_key_exists((string) $t, $refFreqs)) {
            ++$coveredTypes;
        }
    }
    $oovTypes = $nTypes - $coveredTypes;

    $aoaVals = [];
    if ($aoaMap !== null) {
        foreach ($tokens as $t) {
            if (array_key_exists($t, $aoaMap)) {
                $aoaVals[] = $aoaMap[$t];
            }
        }
    }

    $aoaSub = static function (string $reasonEmpty) use ($aoaMap, $aoaVals, $nTokens): array {
        if ($aoaMap === null) {
            return [
                'kind' => 'N/A',
                'value' => null,
                'coveredTokenCount' => null,
                'tokenCoverage' => null,
                'reason' => 'ageOfAcquisition ratings not supplied',
            ];
        }
        if ($nTokens === 0) {
            return [
                'kind' => 'unavailable',
                'value' => null,
                'coveredTokenCount' => 0,
                'tokenCoverage' => null,
                'reason' => $reasonEmpty,
            ];
        }
        if ($aoaVals === []) {
            return [
                'kind' => 'unavailable',
                'value' => null,
                'coveredTokenCount' => 0,
                'tokenCoverage' => 0.0,
                'reason' => 'No tokens covered by age-of-acquisition ratings',
            ];
        }

        return [
            'kind' => 'observed',
            'value' => array_sum($aoaVals) / count($aoaVals),
            'coveredTokenCount' => count($aoaVals),
            'tokenCoverage' => (float) count($aoaVals) / $nTokens,
            'reason' => null,
        ];
    };

    $base = [
        'tokenCount' => $nTokens,
        'typeCount' => $nTypes,
        'coveredTokenCount' => $coveredTokens,
        'oovTokenCount' => $oovTokens,
        'coveredTypeCount' => $coveredTypes,
        'oovTypeCount' => $oovTypes,
        'numerator' => $coveredTokens,
        'denominator' => $nTokens,
        'unit' => 'mean log10 frequency',
        'requiresMatchedReferenceCorpus' => true,
        'provenance' => $cleanProvenance,
        'formulaVersion' => '1.0',
    ];

    if ($nTokens === 0) {
        $unavailReason = 'No tokens supplied';

        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => $unavailReason,
            'coverage' => null,
            'tokenCoverage' => null,
            'oovRate' => null,
            'typeCoverage' => null,
            'meanLog10Frequency' => null,
            'meanLnFrequency' => null,
            'meanZipfFrequency' => $refTotalVal === null
                ? ['kind' => 'N/A', 'value' => null, 'reason' => 'referenceTotal not supplied']
                : ['kind' => 'unavailable', 'value' => null, 'reason' => $unavailReason],
            'shareBelowThreshold' => ($threshPct === null && $freqThresh === null)
                ? ['kind' => 'N/A', 'value' => null, 'reason' => 'No reference threshold or percentile supplied']
                : ['kind' => 'unavailable', 'value' => null, 'reason' => $unavailReason],
            'meanAgeOfAcquisition' => $aoaSub($unavailReason),
        ];
    }

    $tokCov = (float) $coveredTokens / $nTokens;
    $oovRate = (float) $oovTokens / $nTokens;
    $typCov = (float) $coveredTypes / $nTypes;

    if ($coveredTokens === 0) {
        $unavailReason = 'No tokens covered by reference frequencies';

        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => $unavailReason,
            'coverage' => $tokCov,
            'tokenCoverage' => $tokCov,
            'oovRate' => $oovRate,
            'typeCoverage' => $typCov,
            'meanLog10Frequency' => null,
            'meanLnFrequency' => null,
            'meanZipfFrequency' => $refTotalVal === null
                ? ['kind' => 'N/A', 'value' => null, 'reason' => 'referenceTotal not supplied']
                : ['kind' => 'unavailable', 'value' => null, 'reason' => $unavailReason],
            'shareBelowThreshold' => ($threshPct === null && $freqThresh === null)
                ? ['kind' => 'N/A', 'value' => null, 'reason' => 'No reference threshold or percentile supplied']
                : ['kind' => 'unavailable', 'value' => null, 'reason' => $unavailReason],
            'meanAgeOfAcquisition' => $aoaSub($unavailReason),
        ];
    }

    $log10Sum = 0.0;
    $lnSum = 0.0;
    foreach ($coveredFreqs as $f) {
        $log10Sum += log10($f);
        $lnSum += log($f);
    }
    $meanLog10 = $log10Sum / $coveredTokens;
    $meanLn = $lnSum / $coveredTokens;

    if ($refTotalVal === null) {
        $zipfSub = ['kind' => 'N/A', 'value' => null, 'reason' => 'referenceTotal not supplied'];
    } else {
        $log10Total = log10($refTotalVal);
        $zipfSum = 0.0;
        foreach ($coveredFreqs as $f) {
            $zipfSum += log10($f) - $log10Total + 9.0;
        }
        $zipfSub = [
            'kind' => 'observed',
            'value' => $zipfSum / $coveredTokens,
            'unit' => 'Zipf scale (log10 per billion)',
            'referenceTotal' => $refTotalVal,
            'reason' => null,
        ];
    }

    if ($threshPct !== null) {
        $sortedRef = array_values($refFreqs);
        sort($sortedRef, SORT_NUMERIC);
        $cutoff = scalingType7Quantile($sortedRef, $threshPct);
        $below = 0;
        foreach ($coveredFreqs as $f) {
            if ($f < $cutoff) {
                ++$below;
            }
        }
        $threshSub = [
            'kind' => 'observed',
            'value' => (float) $below / $coveredTokens,
            'threshold' => $cutoff,
            'thresholdType' => 'reference-percentile',
            'thresholdPercentile' => $threshPct,
            'belowCount' => $below,
            'denominator' => $coveredTokens,
            'reason' => null,
        ];
    } elseif ($freqThresh !== null) {
        $below = 0;
        foreach ($coveredFreqs as $f) {
            if ($f < $freqThresh) {
                ++$below;
            }
        }
        $threshSub = [
            'kind' => 'observed',
            'value' => (float) $below / $coveredTokens,
            'threshold' => $freqThresh,
            'thresholdType' => 'frequency-threshold',
            'thresholdPercentile' => null,
            'belowCount' => $below,
            'denominator' => $coveredTokens,
            'reason' => null,
        ];
    } else {
        $threshSub = [
            'kind' => 'N/A',
            'value' => null,
            'reason' => 'No reference threshold or percentile supplied',
        ];
    }

    return $base + [
        'kind' => 'observed',
        'value' => $meanLog10,
        'reason' => null,
        'coverage' => $tokCov,
        'tokenCoverage' => $tokCov,
        'oovRate' => $oovRate,
        'typeCoverage' => $typCov,
        'meanLog10Frequency' => $meanLog10,
        'meanLnFrequency' => $meanLn,
        'meanZipfFrequency' => $zipfSub,
        'shareBelowThreshold' => $threshSub,
        'meanAgeOfAcquisition' => $aoaSub('No tokens supplied'),
    ];
}

/**
 * @param list<string> $tokens
 * @param array<string, float|int> $reference_frequencies
 * @param array<string, float|int>|null $age_of_acquisition
 *
 * @return array<string, mixed>
 */
function lexical_sophistication(
    array $tokens,
    array $reference_frequencies,
    float|int|null $reference_total = null,
    ?float $threshold_percentile = null,
    float|int|null $frequency_threshold = null,
    ?array $age_of_acquisition = null,
    ?string $provenance = null,
): array {
    return lexicalSophistication(
        $tokens,
        $reference_frequencies,
        $reference_total,
        $threshold_percentile,
        $frequency_threshold,
        $age_of_acquisition,
        $provenance,
    );
}

/**
 * @param list<string|null> $labels
 *
 * @return array<string, mixed>
 */
function summarizeDictionDimension(array $labels): array
{
    $counts = [];
    $classified = 0;
    $ambiguous = 0;
    $unclassified = 0;
    foreach ($labels as $label) {
        if ($label === null) {
            ++$unclassified;
        } elseif ($label === 'ambiguous') {
            ++$ambiguous;
        } else {
            ++$classified;
            $counts[$label] = ($counts[$label] ?? 0) + 1;
        }
    }
    ksort($counts, SORT_STRING);
    $fractions = [];
    foreach ($counts as $k => $c) {
        $fractions[$k] = (float) $c / $classified;
    }

    return [
        'counts' => $counts,
        'fractions' => $fractions,
        'classifiedCount' => $classified,
        'ambiguousCount' => $ambiguous,
        'unclassifiedCount' => $unclassified,
    ];
}

/**
 * Summarize lexical stratum (etymology) and register/era/concreteness diction annotations.
 *
 * @param list<array<string, mixed>> $tokens
 *
 * @return array<string, mixed>
 */
function dictionProfile(array $tokens, ?string $provenance = null): array
{
    if (! array_is_list($tokens)) {
        throw new InvalidArgumentException('Expected a list of token dictionaries');
    }
    $cleanProvenance = null;
    if ($provenance !== null) {
        $trimmed = trim($provenance);
        if ($trimmed === '') {
            throw new InvalidArgumentException('provenance must be a nonempty string when provided');
        }
        $cleanProvenance = $trimmed;
    }

    $stratumTokCounts = [];
    $classifiedTok = 0;
    $ambiguousTok = 0;
    $unclassifiedTok = 0;

    $typeStrata = [];
    $typeAmbiguous = [];
    $registers = [];
    $eras = [];
    $concretenessVals = [];

    foreach ($tokens as $item) {
        if (! is_array($item)) {
            throw new InvalidArgumentException('Each token entry must be a dictionary');
        }
        $tok = $item['token'] ?? null;
        if (! is_string($tok) || $tok === '') {
            throw new InvalidArgumentException('Each token entry requires a nonempty string token');
        }
        $ambiguous = array_key_exists('ambiguous', $item) ? $item['ambiguous'] : false;
        if (! is_bool($ambiguous)) {
            throw new InvalidArgumentException('Token ambiguous flag must be a boolean');
        }

        $optLabel = static function (string $field) use ($item): ?string {
            $val = $item[$field] ?? null;
            if ($val === null) {
                return null;
            }
            if (! is_string($val) || trim($val) === '') {
                throw new InvalidArgumentException("Token $field must be a nonempty string or null");
            }

            return trim($val);
        };

        $stratum = $optLabel('stratum');
        $registers[] = $optLabel('register');
        $eras[] = $optLabel('era');
        $concretenessVals[] = $optLabel('concreteness');

        if (! array_key_exists($tok, $typeStrata)) {
            $typeStrata[$tok] = [];
            $typeAmbiguous[$tok] = false;
        }

        if ($ambiguous || $stratum === 'ambiguous') {
            ++$ambiguousTok;
            $typeAmbiguous[$tok] = true;
        } elseif ($stratum !== null) {
            ++$classifiedTok;
            $stratumTokCounts[$stratum] = ($stratumTokCounts[$stratum] ?? 0) + 1;
            $typeStrata[$tok][$stratum] = $stratum;
        } else {
            ++$unclassifiedTok;
        }
    }

    $stratumTypCounts = [];
    $classifiedTyp = 0;
    $ambiguousTyp = 0;
    $unclassifiedTyp = 0;
    foreach ($typeStrata as $tok => $strata) {
        if ($typeAmbiguous[$tok] || count($strata) > 1) {
            ++$ambiguousTyp;
        } elseif (count($strata) === 1) {
            ++$classifiedTyp;
            $label = reset($strata);
            $stratumTypCounts[$label] = ($stratumTypCounts[$label] ?? 0) + 1;
        } else {
            ++$unclassifiedTyp;
        }
    }

    $nTokens = count($tokens);
    $nTypes = count($typeStrata);
    ksort($stratumTokCounts, SORT_STRING);
    ksort($stratumTypCounts, SORT_STRING);
    $tokFractions = [];
    foreach ($stratumTokCounts as $k => $c) {
        $tokFractions[$k] = (float) $c / $classifiedTok;
    }
    $typFractions = [];
    foreach ($stratumTypCounts as $k => $c) {
        $typFractions[$k] = (float) $c / $classifiedTyp;
    }
    $tokCov = $nTokens > 0 ? (float) $classifiedTok / $nTokens : null;
    $typCov = $nTypes > 0 ? (float) $classifiedTyp / $nTypes : null;

    if ($classifiedTok === 0) {
        $kind = 'unavailable';
        $value = null;
        $reason = $nTokens === 0 ? 'No tokens supplied' : 'No non-ambiguous stratum-classified tokens';
    } else {
        $kind = 'observed';
        $value = $tokFractions;
        $reason = null;
    }

    return [
        'kind' => $kind,
        'value' => $value,
        'reason' => $reason,
        'tokenCount' => $nTokens,
        'typeCount' => $nTypes,
        'classifiedTokenCount' => $classifiedTok,
        'ambiguousTokenCount' => $ambiguousTok,
        'unclassifiedTokenCount' => $unclassifiedTok,
        'classifiedTypeCount' => $classifiedTyp,
        'ambiguousTypeCount' => $ambiguousTyp,
        'unclassifiedTypeCount' => $unclassifiedTyp,
        'tokenCoverage' => $tokCov,
        'typeCoverage' => $typCov,
        'coverage' => $tokCov,
        'numerator' => $classifiedTok,
        'denominator' => $nTokens,
        'unit' => 'stratum-fraction',
        'stratumTokenCounts' => $stratumTokCounts,
        'stratumTokenFractions' => $tokFractions,
        'stratumTypeCounts' => $stratumTypCounts,
        'stratumTypeFractions' => $typFractions,
        'registerSummary' => summarizeDictionDimension($registers),
        'eraSummary' => summarizeDictionDimension($eras),
        'concretenessSummary' => summarizeDictionDimension($concretenessVals),
        'ambiguousPreservedSeparately' => true,
        'provenance' => $cleanProvenance,
        'formulaVersion' => '1.0',
    ];
}

/**
 * @param list<array<string, mixed>> $tokens
 *
 * @return array<string, mixed>
 */
function diction_profile(array $tokens, ?string $provenance = null): array
{
    return dictionProfile($tokens, $provenance);
}
