<?php

declare(strict_types=1);

namespace Lipimala\Metrics;

use InvalidArgumentException;

/**
 * Fraction of caller-supplied tested constraints that passed.
 *
 * @return array<string, mixed>
 */
function constraintSatisfaction(int $passed, int $tested): array
{
    if ($passed < 0 || $tested < 0 || $passed > $tested || $tested > 9007199254740991) {
        throw new InvalidArgumentException('Counts must be safe nonnegative integers with passed <= tested');
    }

    return ['kind' => $tested === 0 ? 'unavailable' : 'observed', 'value' => $tested === 0 ? null : (float) ($passed / $tested), 'reason' => $tested === 0 ? 'No constraints tested' : null, 'numerator' => $passed, 'denominator' => $tested, 'violations' => $tested - $passed, 'unit' => 'constraint'];
}

/**
 * @return array<string, mixed>
 */
function constraint_satisfaction(int $passed, int $tested): array
{
    return constraintSatisfaction($passed, $tested);
}

/**
 * Information in bits from caller-supplied equiprobable arrangement counts.
 */
function constraintInformation(mixed $valid, mixed $total): array
{
    if (!is_int($valid) || !is_int($total) || $valid < 0 || $total < 0 || $valid > $total || $total > min(PHP_INT_MAX,9007199254740991)) {
        throw new InvalidArgumentException('Counts must be safe nonnegative integers with valid <= total');
    }

    $value = null;
    if ($valid) {
        $x = ($total - $valid) / $valid; $result = 0.0;
        if ($x <= 0.001) { $term = $x; for ($k = 1;$k <= 12;++$k) { $result += $k % 2 ? $term / $k : -$term / $k; $term *= $x; } } else { $result = log(1 + $x); }

        $value = $result / log(2);
    }

    return ['kind' => $value === null ? 'unavailable' : 'observed', 'value' => $value, 'reason' => $valid ? null : ($total ? 'No valid arrangements' : 'No arrangements supplied'),
        'feasibility' => !$total ? 'unavailable' : (!$valid ? 'infeasible' : 'feasible'), 'validCount' => $valid, 'totalCount' => $total, 'unit' => 'bits'];
}

/**
 * @return array<string, mixed>
 */
function constraint_information(mixed $valid, mixed $total): array
{
    return constraintInformation($valid, $total);
}

/**
 * Enumerate/count valid boundary segmentations and compute constraint information.
 *
 * @param list<string> $units
 * @param list<int>|null $requiredBoundaries
 * @param list<int>|null $forbiddenBoundaries
 * @param list<list<string>>|null $allowedSegments
 *
 * @return array<string, mixed>
 */
function evaluateBoundaryArrangements(
    array $units,
    int $minSegmentLength = 1,
    ?int $maxSegmentLength = null,
    ?array $requiredBoundaries = null,
    ?array $forbiddenBoundaries = null,
    ?array $allowedSegments = null,
    bool $includeArrangements = false,
): array {
    if (! array_is_list($units)) {
        throw new InvalidArgumentException('units must be a list of strings');
    }

    foreach ($units as $u) {
        if (! is_string($u)) {
            throw new InvalidArgumentException('units must be a list of strings');
        }
    }

    if ($minSegmentLength < 1 || $minSegmentLength > 9007199254740991) {
        throw new InvalidArgumentException('minSegmentLength must be a positive safe integer');
    }

    if ($maxSegmentLength !== null && ($maxSegmentLength < $minSegmentLength || $maxSegmentLength > 9007199254740991)) {
        throw new InvalidArgumentException('maxSegmentLength must be >= minSegmentLength or null');
    }

    $n = count($units);
    if ($n === 0) {
        return [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'No units supplied',
            'feasibility' => 'unavailable',
            'validCount' => 0,
            'totalCount' => 0,
            'unit' => 'bits',
            'unitCount' => 0,
            'boundarySlotCount' => 0,
            'permittedBoundaries' => [],
            'validArrangements' => null,
        ];
    }

    $slots = $n - 1;
    if ($slots > 52) {
        throw new InvalidArgumentException('Boundary slot count exceeds safe integer arrangement limit (52)');
    }

    $reqSet = [];
    if ($requiredBoundaries !== null) {
        if (! array_is_list($requiredBoundaries)) {
            throw new InvalidArgumentException('requiredBoundaries must be a list of integers or null');
        }

        foreach ($requiredBoundaries as $b) {
            if (! is_int($b) || $b < 1 || $b > $slots) {
                throw new InvalidArgumentException('Boundary index out of range [1, count(units) - 1]');
            }

            $reqSet[$b] = true;
        }
    }

    $forbSet = [];
    if ($forbiddenBoundaries !== null) {
        if (! array_is_list($forbiddenBoundaries)) {
            throw new InvalidArgumentException('forbiddenBoundaries must be a list of integers or null');
        }

        foreach ($forbiddenBoundaries as $b) {
            if (! is_int($b) || $b < 1 || $b > $slots) {
                throw new InvalidArgumentException('Boundary index out of range [1, count(units) - 1]');
            }

            $forbSet[$b] = true;
        }
    }

    $allowedSet = null;
    if ($allowedSegments !== null) {
        if (! array_is_list($allowedSegments)) {
            throw new InvalidArgumentException('allowedSegments must be a list of string lists or null');
        }

        $allowedSet = [];
        foreach ($allowedSegments as $seg) {
            if (! is_array($seg) || ! array_is_list($seg) || $seg === []) {
                throw new InvalidArgumentException('Each allowed segment must be a nonempty list of strings');
            }

            foreach ($seg as $u) {
                if (! is_string($u)) {
                    throw new InvalidArgumentException('Each allowed segment must be a nonempty list of strings');
                }
            }

            $allowedSet[serialize($seg)] = true;
        }
    }

    $permitted = [];
    for ($b = 1; $b < $n; ++$b) {
        if (! isset($forbSet[$b])) {
            $permitted[] = $b;
        }
    }

    $totalCount = 1 << $slots;
    $dp = array_fill(0, $n + 1, 0);
    $dp[0] = 1;
    $conflict = false;
    foreach (array_keys($reqSet) as $b) {
        if (isset($forbSet[$b])) {
            $conflict = true;
            break;
        }
    }

    if (! $conflict) {
        for ($i = 1; $i <= $n; ++$i) {
            if ($i < $n && isset($forbSet[$i])) {
                continue;
            }

            for ($j = 0; $j < $i; ++$j) {
                if ($dp[$j] === 0) {
                    continue;
                }

                $segLen = $i - $j;
                if ($segLen < $minSegmentLength) {
                    continue;
                }

                if ($maxSegmentLength !== null && $segLen > $maxSegmentLength) {
                    continue;
                }

                $hasReqInside = false;
                foreach (array_keys($reqSet) as $b) {
                    if ($b > $j && $b < $i) {
                        $hasReqInside = true;
                        break;
                    }
                }

                if ($hasReqInside) {
                    continue;
                }

                if ($allowedSet !== null && ! isset($allowedSet[serialize(array_slice($units, $j, $segLen))])) {
                    continue;
                }

                $dp[$i] += $dp[$j];
            }
        }
    }

    $validCount = $dp[$n];
    $info = constraintInformation($validCount, $totalCount);
    $arrangements = null;
    if ($includeArrangements) {
        if ($slots > 16 || $validCount > 256) {
            throw new InvalidArgumentException('includeArrangements requires at most 16 boundary slots and 256 valid arrangements');
        }

        $arrangements = [];
        if ($validCount > 0) {
            $bt = static function (int $pos, array $current) use (&$bt, &$arrangements, $n, $minSegmentLength, $maxSegmentLength, $forbSet, $reqSet, $allowedSet, $units, $dp): void {
                if ($pos === $n) {
                    $arrangements[] = $current;

                    return;
                }

                for ($end = $pos + $minSegmentLength; $end <= $n; ++$end) {
                    if ($maxSegmentLength !== null && $end - $pos > $maxSegmentLength) {
                        break;
                    }

                    if ($end < $n && isset($forbSet[$end])) {
                        continue;
                    }

                    $hasReqInside = false;
                    foreach (array_keys($reqSet) as $b) {
                        if ($b > $pos && $b < $end) {
                            $hasReqInside = true;
                            break;
                        }
                    }

                    if ($hasReqInside) {
                        continue;
                    }

                    $seg = array_slice($units, $pos, $end - $pos);
                    if ($allowedSet !== null && ! isset($allowedSet[serialize($seg)])) {
                        continue;
                    }

                    if ($end === $n || $dp[$end] > 0) {
                        $next = $current;
                        $next[] = $seg;
                        $bt($end, $next);
                    }
                }
            };
            $bt(0, []);
        }
    }

    return $info + [
        'unitCount' => $n,
        'boundarySlotCount' => $slots,
        'permittedBoundaries' => $permitted,
        'validArrangements' => $arrangements,
    ];
}

/**
 * @param list<string> $units
 * @param list<int>|null $required_boundaries
 * @param list<int>|null $forbidden_boundaries
 * @param list<list<string>>|null $allowed_segments
 *
 * @return array<string, mixed>
 */
function evaluate_boundary_arrangements(
    array $units,
    int $min_segment_length = 1,
    ?int $max_segment_length = null,
    ?array $required_boundaries = null,
    ?array $forbidden_boundaries = null,
    ?array $allowed_segments = null,
    bool $include_arrangements = false,
): array {
    return evaluateBoundaryArrangements(
        $units,
        $min_segment_length,
        $max_segment_length,
        $required_boundaries,
        $forbidden_boundaries,
        $allowed_segments,
        $include_arrangements,
    );
}

/**
 * Compute constraint satisfaction and arrangement information from boolean checks.
 *
 * @param list<list<bool>> $checks
 *
 * @return array<string, mixed>
 */
function evaluateConstraintMatrix(array $checks): array
{
    if (! array_is_list($checks)) {
        throw new InvalidArgumentException('checks must be a list of boolean lists');
    }

    if ($checks === []) {
        return [
            'satisfaction' => constraintSatisfaction(0, 0),
            'information' => constraintInformation(0, 0),
            'arrangementCount' => 0,
            'validArrangementCount' => 0,
            'constraintCount' => 0,
        ];
    }

    $width = null;
    $passedChecks = 0;
    $testedChecks = 0;
    $validArrangements = 0;
    foreach ($checks as $row) {
        if (! is_array($row) || ! array_is_list($row)) {
            throw new InvalidArgumentException('Each arrangement check row must be a list of booleans');
        }

        foreach ($row as $x) {
            if (! is_bool($x)) {
                throw new InvalidArgumentException('Each arrangement check row must be a list of booleans');
            }
        }

        if ($width === null) {
            $width = count($row);
        } elseif (count($row) !== $width) {
            throw new InvalidArgumentException('Constraint matrix rows must have equal length');
        }

        if ($row === []) {
            throw new InvalidArgumentException('Each arrangement must evaluate at least one constraint');
        }

        $rowPassed = 0;
        foreach ($row as $x) {
            if ($x) {
                ++$rowPassed;
            }
        }

        $passedChecks += $rowPassed;
        $testedChecks += count($row);
        if ($rowPassed === count($row)) {
            ++$validArrangements;
        }

        if ($testedChecks > 9007199254740991) {
            throw new InvalidArgumentException('Checked count exceeds safe integer limit');
        }
    }

    return [
        'satisfaction' => constraintSatisfaction($passedChecks, $testedChecks),
        'information' => constraintInformation($validArrangements, count($checks)),
        'arrangementCount' => count($checks),
        'validArrangementCount' => $validArrangements,
        'constraintCount' => $width ?? 0,
    ];
}

/**
 * @param list<list<bool>> $checks
 *
 * @return array<string, mixed>
 */
function evaluate_constraint_matrix(array $checks): array
{
    return evaluateConstraintMatrix($checks);
}
