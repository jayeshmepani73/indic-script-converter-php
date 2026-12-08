<?php

declare(strict_types=1);

namespace Lipimala\Validation;

use InvalidArgumentException;

/**
 * @internal
 */
function inferenceLecuyerNextInt(int &$s1, int &$s2): int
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
function inferenceLecuyerNextBelow(int &$s1, int &$s2, int $bound): int
{
    $limit = 2147483562 - (2147483562 % $bound);
    while (true) {
        $value = inferenceLecuyerNextInt($s1, $s2);
        if ($value < $limit) {
            return $value % $bound;
        }
    }
}

/**
 * Deterministic Monte Carlo paired sign-flip permutation test.
 *
 * @param list<float|int> $differences
 *
 * @return array<string, mixed>
 */
function pairedPermutationTest(
    array $differences,
    int $iterations = 10000,
    int $seed = 1,
    string $alternative = 'two-sided',
): array {
    $labels = [
        'two-sided' => 'two-sided absolute sum',
        'greater' => 'greater signed sum',
        'less' => 'less signed sum',
    ];
    if (! array_key_exists($alternative, $labels)) {
        throw new InvalidArgumentException('Unknown alternative');
    }

    if (! array_is_list($differences)) {
        throw new InvalidArgumentException('Expected a list of finite numeric paired differences');
    }

    foreach ($differences as $d) {
        if ((! is_int($d) && ! is_float($d)) || ! is_finite((float) $d)) {
            throw new InvalidArgumentException('Differences must be finite numbers');
        }
    }

    if ($iterations < 1 || $iterations > 1000000) {
        throw new InvalidArgumentException('Iterations must be an integer in [1, 1000000]');
    }

    if ($seed < 1 || $seed > 2147483562) {
        throw new InvalidArgumentException('Seed must be an integer in [1, 2147483562]');
    }

    $n = count($differences);
    $base = [
        'pairCount' => $n,
        'iterations' => $iterations,
        'seed' => $seed,
        'alternative' => $labels[$alternative],
        'method' => 'monte carlo paired sign flips',
        'pValueFormula' => '(extremeCount + 1) / (iterations + 1)',
    ];
    if ($n === 0) {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'No paired differences',
            'observedSum' => null,
            'extremeCount' => 0,
        ];
    }

    $vals = array_map(static fn(float|int $d): float => $d == 0 ? 0.0 : (float) $d, $differences);
    $observed = 0.0;
    foreach ($vals as $d) {
        $observed += $d;
    }

    if ($observed === 0.0) {
        $observed = 0.0;
    }

    if (! is_finite($observed)) {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'Paired difference sum exceeds finite numeric range',
            'observedSum' => null,
            'extremeCount' => 0,
        ];
    }

    $s1 = $seed;
    $s2 = ($seed % 2147483398) + 1;
    $extreme = 0;
    for ($it = 0; $it < $iterations; ++$it) {
        $total = 0.0;
        for ($i = 0; $i < $n; ++$i) {
            $bit = inferenceLecuyerNextInt($s1, $s2) & 1;
            $total += $bit === 1 ? $vals[$i] : -$vals[$i];
        }

        if (! is_finite($total)) {
            return $base + [
                'kind' => 'unavailable',
                'value' => null,
                'reason' => 'Permuted sum exceeds finite numeric range',
                'observedSum' => $observed,
                'extremeCount' => 0,
            ];
        }

        if ($alternative === 'two-sided') {
            if (abs($total) >= abs($observed)) {
                ++$extreme;
            }
        } elseif ($alternative === 'greater') {
            if ($total >= $observed) {
                ++$extreme;
            }
        } elseif ($total <= $observed) {
            ++$extreme;
        }
    }

    return $base + [
        'kind' => 'observed',
        'value' => (float) (($extreme + 1) / ($iterations + 1)),
        'reason' => null,
        'observedSum' => $observed,
        'extremeCount' => $extreme,
    ];
}

/**
 * @param list<float|int> $differences
 *
 * @return array<string, mixed>
 */
function paired_permutation_test(
    array $differences,
    int $iterations = 10000,
    int $seed = 1,
    string $alternative = 'two-sided',
): array {
    return pairedPermutationTest($differences, $iterations, $seed, $alternative);
}

/**
 * @param list<float> $sortedValues
 *
 * @internal
 */
function inferenceQuantile(array $sortedValues, float $p): float
{
    $h = (count($sortedValues) - 1) * $p;
    $lo = (int) floor($h);
    $hi = (int) ceil($h);
    $frac = $h - $lo;
    $a = $sortedValues[$lo];
    $b = $sortedValues[$hi];
    if ($a === $b) {
        return $a;
    }

    return $a * (1.0 - $frac) + $b * $frac;
}

/**
 * Cluster-level percentile bootstrap confidence interval for the grand mean.
 *
 * @param list<list<float|int>> $clusters
 *
 * @return array<string, mixed>
 */
function clusterBootstrap(
    array $clusters,
    int $iterations = 2000,
    int $seed = 1,
    float|int $confidenceLevel = 0.95,
): array {
    if (! array_is_list($clusters)) {
        throw new InvalidArgumentException('Clusters must be a list of observation lists');
    }

    $obsCount = 0;
    foreach ($clusters as $cluster) {
        if (! is_array($cluster) || ! array_is_list($cluster)) {
            throw new InvalidArgumentException('Each cluster must be a list of finite numbers');
        }

        if ($cluster === []) {
            throw new InvalidArgumentException('Clusters must be nonempty');
        }

        foreach ($cluster as $x) {
            if ((! is_int($x) && ! is_float($x)) || ! is_finite((float) $x)) {
                throw new InvalidArgumentException('Observations must be finite numbers');
            }
        }

        $obsCount += count($cluster);
    }

    if ($iterations < 1 || $iterations > 100000) {
        throw new InvalidArgumentException('Iterations must be an integer in [1, 100000]');
    }

    if ($seed < 1 || $seed > 2147483562) {
        throw new InvalidArgumentException('Seed must be an integer in [1, 2147483562]');
    }

    if (! is_finite((float) $confidenceLevel) || $confidenceLevel <= 0 || $confidenceLevel >= 1) {
        throw new InvalidArgumentException('Confidence level must be a finite number strictly in (0, 1)');
    }

    $cCount = count($clusters);
    $conf = (float) $confidenceLevel;
    $base = [
        'clusterCount' => $cCount,
        'observationCount' => $obsCount,
        'iterations' => $iterations,
        'seed' => $seed,
        'confidenceLevel' => $conf,
        'method' => 'cluster percentile bootstrap',
        'unit' => 'observation',
    ];
    if ($cCount < 2) {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'At least two clusters are required',
            'lower' => null,
            'upper' => null,
            'standardError' => null,
        ];
    }

    $origin = (float) $clusters[0][0];
    $clusterSums = [];
    $clusterLens = [];
    $totalShifted = 0.0;
    foreach ($clusters as $cluster) {
        $s = 0.0;
        foreach ($cluster as $x) {
            $s += (float) $x - $origin;
        }

        if (! is_finite($s)) {
            return $base + [
                'kind' => 'unavailable',
                'value' => null,
                'reason' => 'Observations exceed finite arithmetic range',
                'lower' => null,
                'upper' => null,
                'standardError' => null,
            ];
        }

        $clusterSums[] = $s;
        $clusterLens[] = count($cluster);
        $totalShifted += $s;
    }

    $pointEstimate = $origin + $totalShifted / $obsCount;
    if (! is_finite($pointEstimate)) {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'Mean exceeds finite numeric range',
            'lower' => null,
            'upper' => null,
            'standardError' => null,
        ];
    }

    $s1 = $seed;
    $s2 = ($seed % 2147483398) + 1;
    $replicates = [];
    for ($it = 0; $it < $iterations; ++$it) {
        $bootSum = 0.0;
        $bootN = 0;
        for ($c = 0; $c < $cCount; ++$c) {
            $idx = inferenceLecuyerNextBelow($s1, $s2, $cCount);
            $bootSum += $clusterSums[$idx];
            $bootN += $clusterLens[$idx];
        }

        $rep = $origin + $bootSum / $bootN;
        if (! is_finite($rep)) {
            return $base + [
                'kind' => 'unavailable',
                'value' => null,
                'reason' => 'Bootstrap replicate exceeds finite numeric range',
                'lower' => null,
                'upper' => null,
                'standardError' => null,
            ];
        }

        $replicates[] = $rep;
    }

    sort($replicates, SORT_NUMERIC);
    $alpha = 1.0 - $conf;
    $lower = inferenceQuantile($replicates, $alpha / 2.0);
    $upper = inferenceQuantile($replicates, 1.0 - $alpha / 2.0);
    $se = 0.0;
    if ($iterations > 1) {
        $repOrigin = $replicates[0];
        $shiftSum = 0.0;
        foreach ($replicates as $r) {
            $shiftSum += $r - $repOrigin;
        }

        $repMeanShift = $shiftSum / $iterations;
        $ss = 0.0;
        foreach ($replicates as $r) {
            $d = $r - $repOrigin - $repMeanShift;
            $ss += $d * $d;
        }

        $se = sqrt($ss / ($iterations - 1));
    }

    return $base + [
        'kind' => 'observed',
        'value' => $pointEstimate,
        'reason' => null,
        'lower' => $lower,
        'upper' => $upper,
        'standardError' => $se,
    ];
}

/**
 * @param list<list<float|int>> $clusters
 *
 * @return array<string, mixed>
 */
function cluster_bootstrap(
    array $clusters,
    int $iterations = 2000,
    int $seed = 1,
    float|int $confidence_level = 0.95,
): array {
    return clusterBootstrap($clusters, $iterations, $seed, $confidence_level);
}
