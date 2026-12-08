<?php

declare(strict_types=1);

namespace Lipimala\Validation;

use InvalidArgumentException;

/**
 * Standardize against caller-supplied fixed reference statistics.
 */
function referenceZScore(mixed $value, mixed $mean, mixed $standardDeviation): array
{
    foreach ([$value, $mean, $standardDeviation] as $input) {
        if (! is_int($input) && ! is_float($input)) {
            throw new InvalidArgumentException('Inputs must be finite numbers');
        }
    }

    if (! is_finite($value) || ! is_finite($mean) || ! is_finite($standardDeviation)) {
        throw new InvalidArgumentException('Inputs must be finite numbers');
    }

    if ($standardDeviation < 0) {
        throw new InvalidArgumentException('Standard deviation must be nonnegative');
    }

    $result = [
        'kind' => 'unavailable', 'value' => null, 'reason' => null,
        'input' => (float) $value, 'referenceMean' => (float) $mean,
        'referenceStandardDeviation' => (float) $standardDeviation,
    ];
    if ($standardDeviation == 0.0) {
        $result['reason'] = 'Reference standard deviation is zero';

        return $result;
    }

    $delta = $value - $mean;
    $score = is_finite($delta) ? $delta / $standardDeviation : $value / $standardDeviation - $mean / $standardDeviation;
    if (! is_finite($score)) {
        $result['reason'] = 'Result is outside the finite numeric range';

        return $result;
    }

    $result['kind'] = 'observed';
    $result['value'] = $score;

    return $result;
}

function reference_z_score(mixed $value, mixed $mean, mixed $standard_deviation): array
{
    return referenceZScore($value, $mean, $standard_deviation);
}

/**
 * Scale to [0, 1] against a fixed reference range, clipping held-out values.
 */
function referenceMinMax(mixed $value, mixed $minimum, mixed $maximum): array
{
    foreach ([$value, $minimum, $maximum] as $input) {
        if ((! is_int($input) && ! is_float($input)) || ! is_finite($input)) {
            throw new InvalidArgumentException('Inputs must be finite numbers');
        }
    }

    $x = (float) $value;
    $lo = (float) $minimum;
    $hi = (float) $maximum;
    if ($hi < $lo) {
        throw new InvalidArgumentException('Reference maximum must be at least the minimum');
    }

    $clipped = max($lo, min($x, $hi));
    $scale = is_finite($hi - $lo) ? 1 : 2;
    $numerator = $clipped / $scale - $lo / $scale;
    $denominator = $hi / $scale - $lo / $scale;

    return [
        'kind' => $denominator > 0 ? 'observed' : 'unavailable',
        'value' => $denominator > 0 ? $numerator / $denominator : null,
        'reason' => $denominator > 0 ? null : 'Reference range is zero',
        'input' => $x,
        'referenceMinimum' => $lo,
        'referenceMaximum' => $hi,
        'clipped' => $denominator > 0 ? $clipped !== $x : null,
        'numerator' => $numerator,
        'denominator' => $denominator,
        'differenceScale' => $scale,
    ];
}

function reference_min_max(mixed $value, mixed $minimum, mixed $maximum): array
{
    return referenceMinMax($value, $minimum, $maximum);
}

/**
 * Scale against type-7 quantiles of a fixed training reference.
 */
function referencePercentileClip(mixed $value, array $reference, mixed $lowerQuantile, mixed $upperQuantile): array
{
    if (! array_is_list($reference) || count($reference) === 0) {
        throw new InvalidArgumentException('Reference must be a nonempty list of finite numbers');
    }

    foreach ([$value, $lowerQuantile, $upperQuantile, ...$reference] as $v) {
        if ((! is_int($v) && ! is_float($v)) || ! is_finite($v)) {
            throw new InvalidArgumentException('Inputs must be finite numbers');
        }
    }

    if (! (0 <= $lowerQuantile && $lowerQuantile < $upperQuantile && $upperQuantile <= 1)) {
        throw new InvalidArgumentException('Quantiles must satisfy 0 <= lower < upper <= 1');
    }

    $ordered = array_map(floatval(...), $reference);
    sort($ordered, SORT_NUMERIC);
    $quantile = static function (float $p) use ($ordered): float {
        $h = (count($ordered) - 1) * $p;
        $lo = (int) floor($h);
        $hi = (int) ceil($h);
        $fraction = $h - $lo;
        if ($ordered[$lo] === $ordered[$hi]) { return $ordered[$lo]; }

        if (max(abs($ordered[$lo]), abs($ordered[$hi])) < 2.2250738585072014e-308) {
            $scale = 4503599627370496.0;

            return (($ordered[$lo] * $scale) * (1 - $fraction) + ($ordered[$hi] * $scale) * $fraction) / $scale;
        }

        return $ordered[$lo] * (1 - $fraction) + $ordered[$hi] * $fraction;
    };

    return [...referenceMinMax($value, $quantile((float) $lowerQuantile), $quantile((float) $upperQuantile)),
        'referenceCount' => count($ordered), 'lowerQuantile' => (float) $lowerQuantile,
        'upperQuantile' => (float) $upperQuantile, 'quantileMethod' => 'type-7-linear'];
}

/**
 * @param list<float|int> $reference
 */
function reference_percentile_clip(mixed $value, array $reference, mixed $lower_quantile, mixed $upper_quantile): array
{
    return referencePercentileClip($value, $reference, $lower_quantile, $upper_quantile);
}

/**
 * Map an observation to [0, 1] via max(0, 1 - |x - target| / tolerance).
 *
 * @return array<string, mixed>
 */
function targetRangeUtility(mixed $value, mixed $target, mixed $tolerance, ?string $provenance = null): array
{
    foreach ([$value, $target, $tolerance] as $input) {
        if ((! is_int($input) && ! is_float($input)) || ! is_finite($input)) {
            throw new InvalidArgumentException('Inputs must be finite numbers');
        }
    }

    $x = (float) $value;
    $t = (float) $target;
    $d = (float) $tolerance;
    if ($d < 0.0) {
        throw new InvalidArgumentException('Tolerance half-width must be nonnegative');
    }

    $cleanProvenance = null;
    if ($provenance !== null) {
        $trimmed = trim($provenance);
        if ($trimmed === '') {
            throw new InvalidArgumentException('Provenance must be a non-empty string when provided');
        }
        $cleanProvenance = $trimmed;
    }

    if ($d === 0.0) {
        return [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'Tolerance half-width is zero',
            'input' => $x,
            'target' => $t,
            'tolerance' => $d,
            'distance' => null,
            'distanceScale' => 1,
            'clampedToZero' => null,
            'requiresIndependentCalibration' => true,
            'provenance' => $cleanProvenance,
            'formulaVersion' => '1.0',
        ];
    }

    $diff = $x - $t;
    $scale = is_finite($diff) ? 1 : 2;
    $scaledDistance = abs($x / $scale - $t / $scale);
    $scaledTol = $d / $scale;
    $ratio = $scaledDistance / $scaledTol;
    if (! is_finite($ratio)) {
        $clamped = true;
        $utility = 0.0;
    } else {
        $raw = 1.0 - $ratio;
        $clamped = $raw < 0.0;
        $utility = $raw <= 0.0 ? 0.0 : $raw;
    }

    return [
        'kind' => 'observed',
        'value' => $utility,
        'reason' => null,
        'input' => $x,
        'target' => $t,
        'tolerance' => $d,
        'distance' => is_finite($diff) ? abs($diff) : null,
        'distanceScale' => $scale,
        'clampedToZero' => $clamped,
        'requiresIndependentCalibration' => true,
        'provenance' => $cleanProvenance,
        'formulaVersion' => '1.0',
    ];
}

/**
 * @return array<string, mixed>
 */
function target_range_utility(mixed $value, mixed $target, mixed $tolerance, ?string $provenance = null): array
{
    return targetRangeUtility($value, $target, $tolerance, $provenance);
}
