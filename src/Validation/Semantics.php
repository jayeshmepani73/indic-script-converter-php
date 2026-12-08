<?php

declare(strict_types=1);

namespace Lipimala\Validation;

use InvalidArgumentException;

/**
 * @return array{kind: string, value: mixed, reason: null}
 */
function observed(mixed $value): array
{
    if ($value === null) {
        throw new InvalidArgumentException('An observed value cannot be null');
    }

    return ['kind' => 'observed', 'value' => $value, 'reason' => null];
}

/**
 * @return array{kind: string, value: null, reason: string|null}
 */
function notApplicable(?string $reason = null): array
{
    return ['kind' => 'N/A', 'value' => null, 'reason' => $reason];
}

/**
 * @return array{kind: string, value: null, reason: string|null}
 */
function not_applicable(?string $reason = null): array
{
    return notApplicable($reason);
}

/**
 * @return array{kind: string, value: null, reason: string|null}
 */
function unavailable(?string $reason = null): array
{
    return ['kind' => 'unavailable', 'value' => null, 'reason' => $reason];
}

/**
 * @return array{kind: string, value: null, reason: string|null}
 */
function uncertain(?string $reason = null): array
{
    return ['kind' => 'uncertain', 'value' => null, 'reason' => $reason];
}

/**
 * Build an auditable four-way result envelope carrying quantitative evidence.
 *
 * @return array<string, mixed>
 */
function buildAnalysisEvidence(
    string $kind,
    mixed $value = null,
    ?string $reason = null,
    ?string $unit = null,
    float|int|null $numerator = null,
    float|int|null $denominator = null,
    float|int|null $coverage = null,
    ?string $profile = null,
    ?string $formulaVersion = null,
    ?string $provenance = null,
): array {
    if (! in_array($kind, ['observed', 'N/A', 'unavailable', 'uncertain'], true)) {
        throw new InvalidArgumentException('Unknown result state kind');
    }

    if ($kind === 'observed') {
        if ($value === null) {
            throw new InvalidArgumentException('An observed result cannot have a null value');
        }

        if ($reason !== null) {
            throw new InvalidArgumentException('An observed result cannot carry an unavailable/uncertain reason');
        }
    } elseif ($value !== null) {
        throw new InvalidArgumentException('Non-observed results must have a null value');
    }

    if ($numerator !== null && ! is_finite((float) $numerator)) {
        throw new InvalidArgumentException('numerator must be finite');
    }

    if ($denominator !== null && ! is_finite((float) $denominator)) {
        throw new InvalidArgumentException('denominator must be finite');
    }

    $covOut = null;
    if ($coverage !== null) {
        $covF = (float) $coverage;
        if (! is_finite($covF) || $covF < 0.0 || $covF > 1.0) {
            throw new InvalidArgumentException('coverage must be in [0, 1]');
        }

        $covOut = $covF;
    }

    return [
        'kind' => $kind,
        'value' => $value,
        'reason' => $reason,
        'unit' => $unit,
        'numerator' => $numerator,
        'denominator' => $denominator,
        'coverage' => $covOut,
        'profile' => $profile,
        'formulaVersion' => $formulaVersion,
        'provenance' => $provenance,
    ];
}

/**
 * @return array<string, mixed>
 */
function build_analysis_evidence(
    string $kind,
    mixed $value = null,
    ?string $reason = null,
    ?string $unit = null,
    float|int|null $numerator = null,
    float|int|null $denominator = null,
    float|int|null $coverage = null,
    ?string $profile = null,
    ?string $formulaVersion = null,
    ?string $provenance = null,
): array {
    return buildAnalysisEvidence($kind, $value, $reason, $unit, $numerator, $denominator, $coverage, $profile, $formulaVersion, $provenance);
}

/**
 * Adapt a legacy or structured measure result into a validated evidence envelope.
 *
 * @param array<string, mixed> $result
 *
 * @return array<string, mixed>
 */
function toAnalysisEvidence(
    array $result,
    ?string $unit = null,
    ?string $profile = null,
    ?string $formulaVersion = null,
    ?string $provenance = null,
): array {
    $kind = $result['kind'] ?? $result['status'] ?? null;
    $primarySub = null;
    if ($kind === null) {
        foreach (['f1', 'accuracy', 'hrs', 'rh1', 'awl'] as $subKey) {
            $sub = $result[$subKey] ?? null;
            if (is_array($sub) && (($sub['kind'] ?? null) !== null || ($sub['status'] ?? null) !== null)) {
                $primarySub = $sub;
                $kind = $sub['kind'] ?? $sub['status'];
                break;
            }
        }
    }

    if (! is_string($kind)) {
        throw new InvalidArgumentException('result must declare a four-way kind or status');
    }

    $value = null;
    if ($kind === 'observed') {
        foreach ([
            'value',
            'count',
            'score',
            'distinctN',
            'ece',
            'estimate',
            'pValue',
            'finalModularity',
            'partitionModularity',
            'ttr',
            'movingAverageTtr',
            'mean',
            'meanDifference',
            'slope',
            'beta',
            'wordCount',
            'classifiedCount',
            'violationCount',
            'ipa',
        ] as $key) {
            if (($result[$key] ?? null) !== null) {
                $value = $result[$key];
                break;
            }
        }

        if ($value === null) {
            foreach (['hrs', 'f1', 'accuracy', 'rh1', 'awl'] as $subKey) {
                $sub = $result[$subKey] ?? null;
                if (is_array($sub) && ($sub['value'] ?? null) !== null) {
                    $primarySub ??= $sub;
                    $value = $sub['value'];
                    break;
                }
            }
        }

        if ($value === null) {
            throw new InvalidArgumentException('Observed result must carry a non-null value, count, or score');
        }
    }

    $reason = $kind === 'observed' ? null : ($result['reason'] ?? ($primarySub['reason'] ?? null));
    if ($reason !== null && ! is_string($reason)) {
        throw new InvalidArgumentException('A reason must be a string or null');
    }

    $resolvedUnit = $unit ?? ($result['unit'] ?? ($primarySub['unit'] ?? null));
    $num = $result['numerator'] ?? null;
    $den = $result['denominator'] ?? null;
    if ($num === null && $den === null && $primarySub !== null && isset($primarySub['numerator'], $primarySub['denominator'])) {
        $num = $primarySub['numerator'];
        $den = $primarySub['denominator'];
    }

    if ($num === null && $den === null) {
        if (isset($result['passed'], $result['tested'])) {
            $num = $result['passed'];
            $den = $result['tested'];
        } elseif (isset($result['matchedCount'], $result['evaluatedItems'])) {
            $num = $result['matchedCount'];
            $den = $result['evaluatedItems'];
        } elseif (isset($result['unique'], $result['total'])) {
            $num = $result['unique'];
            $den = $result['total'];
        } elseif (isset($result['uniqueCount'], $result['tokenCount'])) {
            $num = $result['uniqueCount'];
            $den = $result['tokenCount'];
        } elseif (isset($result['typeCount'], $result['tokenCount'])) {
            $num = $result['typeCount'];
            $den = $result['tokenCount'];
        }
    }

    $cov = $result['coverage'] ?? null;
    if ($cov === null && isset($result['evaluatedItems'], $result['totalItems']) && (is_int($result['totalItems']) || is_float($result['totalItems'])) && $result['totalItems'] > 0) {
        $cov = (float) ($result['evaluatedItems'] / $result['totalItems']);
    }

    $resolvedProfile = $profile ?? ($result['profile'] ?? ($result['language'] ?? null));
    $resolvedFormula = $formulaVersion ?? ($result['formulaVersion'] ?? null);
    $resolvedProvenance = $provenance ?? ($result['provenance'] ?? null);

    return buildAnalysisEvidence(
        $kind,
        $value,
        $reason,
        $resolvedUnit,
        $num,
        $den,
        $cov,
        $resolvedProfile,
        $resolvedFormula,
        $resolvedProvenance,
    );
}

/**
 * @param array<string, mixed> $result
 *
 * @return array<string, mixed>
 */
function to_analysis_evidence(
    array $result,
    ?string $unit = null,
    ?string $profile = null,
    ?string $formulaVersion = null,
    ?string $provenance = null,
): array {
    return toAnalysisEvidence($result, $unit, $profile, $formulaVersion, $provenance);
}
