<?php

declare(strict_types=1);

namespace Lipimala\Metrics;

use InvalidArgumentException;

use function Lipimala\inspectUnicodeScalars;

/**
 * Unsmoothed PMI in bits for a caller-declared common event sample.
 */
function pointwiseMutualInformation(int $joint, int $xCount, int $yCount, int $total): array
{
    foreach ([$joint, $xCount, $yCount, $total] as $n) {
        if ($n < 0 || $n > 9007199254740991) {
            throw new InvalidArgumentException('Counts must be safe nonnegative integers');
        }
    }

    if ($xCount > $total || $yCount > $total || $joint > min($xCount, $yCount) || $joint < $xCount - ($total - $yCount)) {
        throw new InvalidArgumentException('Counts do not describe a valid joint event table');
    }

    $value = $joint === 0 ? null : (log($joint / $xCount) - log($yCount / $total)) / log(2);

    return ['kind' => $joint === 0 ? 'unavailable' : 'observed', 'value' => $value,
        'reason' => $joint === 0 ? 'PMI is not finite without positive joint count' : null,
        'jointCount' => $joint, 'xCount' => $xCount, 'yCount' => $yCount, 'totalCount' => $total, 'unit' => 'bits', 'smoothing' => 'none'];
}

/**
 * Conditional entropy H(Y|X) for rectangular joint counts.
 */
function conditionalEntropy(array $counts): array
{
    if (!array_is_list($counts)) { throw new InvalidArgumentException('Counts must be a rectangular list of rows'); }

    foreach ($counts as $row) { if (!is_array($row) || !array_is_list($row)) { throw new InvalidArgumentException('Counts must be a rectangular list of rows'); } }

    $width = $counts !== [] ? count($counts[0]) : 0; $total = 0; $rowTotals = []; $limit = min(PHP_INT_MAX,9007199254740991);
    foreach ($counts as $row) {
        if (count($row) !== $width) { throw new InvalidArgumentException('Counts must be rectangular'); }

        $sum = 0;
        foreach ($row as $n) {
            if (!is_int($n) || $n < 0 || $n > $limit - $total) { throw new InvalidArgumentException('Counts must be nonnegative safe integers with a safe total'); }

            $total += $n; $sum += $n;
        }

        $rowTotals[] = $sum;
    }

    $value = null;
    if ($total) {
        $value = 0.0;
        foreach ($counts as $i => $row) { foreach ($row as $n) { if ($n) { $value -= ($n / $total) * log($n / $rowTotals[$i],2); } } }
    }

    return ['kind' => $total ? 'observed' : 'unavailable', 'value' => $value, 'reason' => $total ? null : 'Joint sample is empty', 'totalCount' => $total, 'rowTotals' => $rowTotals, 'unit' => 'bits', 'smoothing' => 'none'];
}

/**
 * Mutual information I(X;Y) = H(Y) - H(Y|X) for joint counts.
 */
function mutualInformation(array $counts): array
{
    $report = conditionalEntropy($counts);
    $total = $report['totalCount'];
    $columns = array_fill(0, $counts === [] ? 0 : count($counts[0]), 0);
    foreach ($counts as $row) { foreach ($row as $i => $n) { $columns[$i] += $n; } }

    $entropy = null;
    if ($total) { $entropy = 0.0; foreach ($columns as $n) { if ($n) { $entropy -= ($n / $total) * log($n / $total, 2); } } }

    $rawValue = $total ? $entropy - $report['value'] : null;
    $value = $rawValue === null ? null : ($rawValue <= 0.0 ? 0.0 : $rawValue);

    return ['kind' => $report['kind'], 'value' => $value, 'reason' => $report['reason'], 'totalCount' => $total, 'rowTotals' => $report['rowTotals'], 'columnTotals' => $columns, 'entropyY' => $entropy, 'conditionalEntropyYGivenX' => $report['value'], 'unit' => 'bits', 'smoothing' => 'none'];
}

/**
 * Jensen–Shannon divergence of two empirical distributions, in bits.
 */
function jensenShannonDivergence(array $pCounts, array $qCounts): array
{
    $report = conditionalEntropy([$pCounts, $qCounts]);
    [$pTotal, $qTotal] = $report['rowTotals'];
    $hp = null;
    $hq = null;
    $hm = null;
    $value = null;
    if ($pTotal && $qTotal) {
        $p = array_map(static fn(int $n): float => $n / $pTotal, $pCounts);
        $q = array_map(static fn(int $n): float => $n / $qTotal, $qCounts);
        $entropy = static function (array $values): float { $sum = 0.0; foreach ($values as $x) { if ($x > 0) { $sum -= $x * log($x, 2); } }

            return $sum; };
        $hp = $entropy($p); $hq = $entropy($q);
        $mixture = []; foreach ($p as $i => $x) { $mixture[] = ($x + $q[$i]) / 2; }

        $hm = $entropy($mixture);
        $rawValue = $hm - ($hp + $hq) / 2;
        $value = $rawValue <= 0.0 ? 0.0 : $rawValue;
    }

    return ['kind' => $value === null ? 'unavailable' : 'observed', 'reason' => $value === null ? 'Both samples require positive evidence' : null, 'value' => $value, 'pCounts' => $pCounts, 'qCounts' => $qCounts, 'pTotal' => $pTotal, 'qTotal' => $qTotal, 'entropyP' => $hp, 'entropyQ' => $hq, 'entropyMixture' => $hm, 'unit' => 'bits', 'smoothing' => 'none'];
}

/**
 * Jensen-Shannon divergence of two pre-normalized probability vectors, in bits.
 *
 * @param list<float|int> $p
 * @param list<float|int> $q
 *
 * @return array<string, mixed>
 */
function jensenShannonDivergenceFromProbabilities(array $p, array $q, mixed $tolerance = 1e-9): array
{
    if (! array_is_list($p) || ! array_is_list($q)) {
        throw new InvalidArgumentException('p and q must be lists of probabilities');
    }

    if (count($p) !== count($q)) {
        throw new InvalidArgumentException('Probability vectors must have equal length');
    }

    foreach ([$p, $q] as $vec) {
        foreach ($vec as $x) {
            if ((! is_int($x) && ! is_float($x)) || ! is_finite((float) $x) || $x < 0 || $x > 1) {
                throw new InvalidArgumentException('Probabilities must be finite numbers in [0, 1]');
            }
        }
    }

    if ((! is_int($tolerance) && ! is_float($tolerance)) || ! is_finite((float) $tolerance) || $tolerance < 0 || $tolerance >= 1) {
        throw new InvalidArgumentException('tolerance must be a finite number in [0, 1)');
    }

    $tol = (float) $tolerance;
    if ($p === []) {
        return [
            'kind' => 'unavailable',
            'reason' => 'Both distributions must be nonempty',
            'value' => null,
            'p' => $p,
            'q' => $q,
            'pSum' => 0.0,
            'qSum' => 0.0,
            'entropyP' => null,
            'entropyQ' => null,
            'entropyMixture' => null,
            'tolerance' => $tol,
            'unit' => 'bits',
            'inputType' => 'probability-vector',
            'smoothing' => 'none',
        ];
    }

    /** @param list<float> $arr */
    $kahanSum = static function (array $arr): float {
        $sum = 0.0;
        $comp = 0.0;
        foreach ($arr as $x) {
            $t = $sum + $x;
            $comp += abs($sum) >= abs($x) ? $sum - $t + $x : $x - $t + $sum;
            $sum = $t;
        }

        return $sum + $comp;
    };
    $pVals = array_map(static fn(float|int $x): float => (float) $x, $p);
    $qVals = array_map(static fn(float|int $x): float => (float) $x, $q);
    $pSum = $kahanSum($pVals);
    $qSum = $kahanSum($qVals);
    if (abs($pSum - 1.0) > $tol || abs($qSum - 1.0) > $tol) {
        throw new InvalidArgumentException('Probability vectors must sum to 1 within tolerance');
    }

    $pNorm = array_map(static fn(float $x): float => $x / $pSum, $pVals);
    $qNorm = array_map(static fn(float $x): float => $x / $qSum, $qVals);
    /** @param list<float> $values */
    $entropy = static function (array $values): float {
        $sum = 0.0;
        foreach ($values as $x) {
            if ($x > 0.0) {
                $sum -= $x * log($x, 2);
            }
        }

        return $sum;
    };
    $hp = $entropy($pNorm);
    $hq = $entropy($qNorm);
    $mixture = [];
    foreach ($pNorm as $i => $a) {
        $mixture[] = ($a + $qNorm[$i]) / 2.0;
    }

    $hm = $entropy($mixture);
    $rawValue = $hm - ($hp + $hq) / 2.0;
    $value = $rawValue <= 0.0 ? 0.0 : $rawValue;

    return [
        'kind' => 'observed',
        'reason' => null,
        'value' => $value,
        'p' => $p,
        'q' => $q,
        'pSum' => $pSum,
        'qSum' => $qSum,
        'entropyP' => $hp,
        'entropyQ' => $hq,
        'entropyMixture' => $hm,
        'tolerance' => $tol,
        'unit' => 'bits',
        'inputType' => 'probability-vector',
        'smoothing' => 'none',
    ];
}

/**
 * Surprisal and perplexity from caller-supplied conditional probabilities.
 */
function surprisalPerplexity(array $probabilities): array
{
    if (!array_is_list($probabilities)) { throw new InvalidArgumentException('Probabilities must be a list'); }

    foreach ($probabilities as $p) {
        if ((!is_float($p) && !is_int($p)) || !is_finite((float) $p) || $p < 0 || $p > 1) { throw new InvalidArgumentException('Probabilities must be finite numbers in [0, 1]'); }
    }

    $values = []; $zeros = 0;
    foreach ($probabilities as $p) { if ($p == 0) { $values[] = null; ++$zeros; } else { $values[] = -log($p, 2); } }

    $count = count($probabilities); $value = null; $reason = $count ? null : 'No conditional probabilities supplied';
    if ($zeros) { $reason = 'Zero probability implies infinite perplexity'; } elseif ($count) {
        $sum = 0.0; foreach ($probabilities as $p) { $sum -= log($p) / $count; }

        $value = exp($sum);
        if (!is_finite($value)) { $value = null; $reason = 'Perplexity exceeds the finite numeric range'; }
    }

    return ['kind' => $value === null ? 'unavailable' : 'observed', 'value' => $value, 'reason' => $reason, 'surprisalBits' => $values, 'count' => $count, 'zeroProbabilityCount' => $zeros, 'probabilities' => $probabilities];
}

/**
 * First-order transition entropy from a square state-by-state count matrix.
 */
function transitionEntropy(array $counts): array
{
    $report = conditionalEntropy($counts);
    foreach ($counts as $row) { if (count($row) !== count($counts)) { throw new InvalidArgumentException('Transition-count matrix must be square'); } }

    $total = $report['totalCount']; $rows = $report['rowTotals']; $starts = []; $probabilities = [];
    foreach ($rows as $i => $rowTotal) {
        $starts[] = $total ? (float) ($rowTotal / $total) : null;
        $values = [];
        foreach ($counts[$i] as $n) { $values[] = $rowTotal ? (float) ($n / $rowTotal) : null; }

        $probabilities[] = $values;
    }

    return ['kind' => $report['kind'], 'value' => $report['value'], 'reason' => $total ? null : 'No transitions supplied',
        'totalCount' => $total, 'rowTotals' => $rows, 'counts' => $counts, 'startProportions' => $starts, 'transitionProbabilities' => $probabilities,
        'unit' => 'bits per transition', 'smoothing' => 'none'];
}

/**
 * Count directed adjacent transitions in a caller-supplied state sequence.
 */
function transitionEntropyFromStates(array $units): array
{
    if (!array_is_list($units)) { throw new InvalidArgumentException('Expected a list of strings'); }

    foreach ($units as $u) {
        if (!is_string($u)) { throw new InvalidArgumentException('Expected a list of strings'); }

        if (inspectUnicodeScalars($u)['scalarStatus'] !== 'observed') { throw new InvalidArgumentException('States must contain valid Unicode scalars'); }
    }

    $total = max(0,count($units) - 1);
    if ($total > min(PHP_INT_MAX,9007199254740991)) { throw new InvalidArgumentException('Transition count exceeds the safe integer limit'); }

    $ids = [];$states = [];$edges = [];$previous = null;
    foreach ($units as $unit) {
        $key = ':'.base64_encode($unit);
        if (!array_key_exists($key,$ids)) { $ids[$key] = count($states);$states[] = ['id' => count($states), 'unit' => $unit, 'outgoingCount' => 0]; }

        $current = $ids[$key];
        if ($previous !== null) {
            ++$states[$previous]['outgoingCount'];$edgeKey = $previous.':'.$current;
            $edges[$edgeKey] ??= ['source' => $previous, 'target' => $current, 'count' => 0];

            ++$edges[$edgeKey]['count'];
        }

        $previous = $current;
    }

    $value = $total ? 0.0 : null;$outputEdges = [];
    foreach ($edges as $edge) {
        $probability = (float) ($edge['count'] / $states[$edge['source']]['outgoingCount']);
        $outputEdges[] = $edge + ['probability' => $probability];
        $value -= ($edge['count'] / $total) * log($probability,2);
    }

    foreach ($states as &$state) { $state['startProportion'] = $total ? (float) ($state['outgoingCount'] / $total) : null; } unset($state);

    return ['kind' => $total ? 'observed' : 'unavailable', 'value' => $value, 'reason' => $total ? null : 'No transitions supplied',
        'unitCount' => count($units), 'totalCount' => $total, 'states' => $states, 'edges' => $outputEdges, 'unit' => 'bits per transition', 'smoothing' => 'none'];
}

/**
 * Additive smoothing of caller-supplied nonnegative cue weights.
 */
function smoothedDistribution(array $weights, mixed $alpha): array
{
    if (!array_is_list($weights)) { throw new InvalidArgumentException('Weights must be a list'); }

    foreach ([...$weights, $alpha] as $x) { if ((!is_int($x) && !is_float($x)) || !is_finite((float) $x) || $x < 0) { throw new InvalidArgumentException('Weights and alpha must be finite nonnegative numbers'); } }

    $evidenceScale = 0.0;foreach ($weights as $x){$evidenceScale = max($evidenceScale, (float) $x);}

    $evidenceSum = 0.0;if ($evidenceScale){foreach ($weights as $x){$evidenceSum += $x / $evidenceScale;}}

    $scale = max($evidenceScale,$alpha);$probabilities = array_fill(0,count($weights),null);$underflow = [];
    $denominator = null;$reason = $evidenceScale ? null : 'No cue evidence';
    if ($evidenceScale){$nums = [];foreach ($weights as $x){$adjusted = (float) $x + (float) $alpha;$nums[] = is_finite($adjusted) ? $adjusted / $scale : $x / $scale + $alpha / $scale;}$denominator = array_sum($nums);
        foreach ($nums as $i => $num){$p = $num / $denominator;if ($p == 0 && ($weights[$i] > 0 || $alpha > 0)){$underflow[] = $i;} else {$probabilities[$i] = (float) $p;}}

        if ($underflow !== []){$reason = 'Positive probabilities underflow binary64';}}

    return ['kind' => $reason === null ? 'observed' : 'unavailable', 'reason' => $reason, 'probabilities' => $probabilities, 'underflowIndices' => $underflow, 'weights' => $weights, 'alpha' => $alpha, 'classCount' => count($weights), 'evidenceScale' => $evidenceScale, 'scaledEvidenceTotal' => $evidenceSum, 'normalizationScale' => $scale, 'scaledDenominator' => $denominator, 'unit' => 'probability'];
}

function pointwise_mutual_information(int $jointCount, int $xCount, int $yCount, int $totalCount): array
{
    return pointwiseMutualInformation($jointCount, $xCount, $yCount, $totalCount);
}

/**
 * @param list<list<int>> $counts
 */
function conditional_entropy(array $counts): array
{
    return conditionalEntropy($counts);
}

/**
 * @param list<list<int>> $counts
 */
function mutual_information(array $counts): array
{
    return mutualInformation($counts);
}

/**
 * @param list<int> $p_counts
 * @param list<int> $q_counts
 */
function jensen_shannon_divergence(array $p_counts, array $q_counts): array
{
    return jensenShannonDivergence($p_counts, $q_counts);
}

/**
 * @param list<float|int> $p
 * @param list<float|int> $q
 *
 * @return array<string, mixed>
 */
function jensen_shannon_divergence_from_probabilities(array $p, array $q, mixed $tolerance = 1e-9): array
{
    return jensenShannonDivergenceFromProbabilities($p, $q, $tolerance);
}

/**
 * @param list<float|int> $probabilities
 */
function surprisal_perplexity(array $probabilities): array
{
    return surprisalPerplexity($probabilities);
}

/**
 * @param list<list<int>> $counts
 */
function transition_entropy(array $counts): array
{
    return transitionEntropy($counts);
}

/**
 * @param list<string> $units
 */
function transition_entropy_from_states(array $units): array
{
    return transitionEntropyFromStates($units);
}

/**
 * @param list<float|int> $weights
 */
function smoothed_distribution(array $weights, mixed $alpha): array
{
    return smoothedDistribution($weights, $alpha);
}
