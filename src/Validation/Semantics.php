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
