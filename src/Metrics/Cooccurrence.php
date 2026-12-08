<?php

declare(strict_types=1);

namespace Lipimala\Metrics;

use InvalidArgumentException;

use function Lipimala\inspectUnicodeScalars;

/**
 * Count unordered position pairs with 0 < j-i <= window.
 */
function cooccurrenceGraph(array $units, mixed $window): array
{
    if (! array_is_list($units)) { throw new InvalidArgumentException('Expected a list of strings'); }

    foreach ($units as $u) {
        if (! is_string($u)) { throw new InvalidArgumentException('Expected a list of strings'); }

        if (inspectUnicodeScalars($u)['scalarStatus'] !== 'observed') { throw new InvalidArgumentException('Tokens must contain valid Unicode scalars'); }
    }

    if (! is_int($window) || $window <= 0 || $window > 9007199254740991) { throw new InvalidArgumentException('Window must be a positive safe integer'); }

    $nodeIds = []; $nodes = []; $ids = [];
    foreach ($units as $token) {
        $key = ':'.base64_encode($token);
        if (! array_key_exists($key, $nodeIds)) { $nodeIds[$key] = count($nodes); $nodes[] = ['id' => count($nodes), 'unit' => $token, 'count' => 0]; }

        $index = $nodeIds[$key]; ++$nodes[$index]['count']; $ids[] = $index;
    }

    $edgeIds = []; $edges = []; $total = 0; $n = count($ids);
    for ($i = 0; $i < $n; ++$i) {
        for ($j = $i + 1; $j < min($n, $i + $window + 1); ++$j) {
            $low = min($ids[$i], $ids[$j]); $high = max($ids[$i], $ids[$j]); $key = $low.':'.$high;
            if ($total === min(PHP_INT_MAX, 9007199254740991)) { throw new InvalidArgumentException('Pair count exceeds the safe integer limit'); }

            if (! array_key_exists($key, $edgeIds)) { $edgeIds[$key] = count($edges); $edges[] = ['source' => $low, 'target' => $high, 'count' => 0]; }

            ++$edges[$edgeIds[$key]]['count']; ++$total;
        }
    }

    return ['kind' => 'observed', 'unit' => 'caller-supplied string', 'directed' => false,
        'window' => $window, 'tokenCount' => $n, 'totalPairs' => $total, 'nodes' => $nodes, 'edges' => $edges];
}

/**
 * Undirected degree and count-weighted degree; self-loops contribute twice.
 */
function cooccurrenceDegrees(array $units, mixed $window): array
{
    $graph = cooccurrenceGraph($units, $window);
    $nodes = array_map(static fn(array $node): array => ['id' => $node['id'], 'degree' => 0, 'weightedDegree' => 0], $graph['nodes']);
    $limit = min(PHP_INT_MAX, 9007199254740991);
    foreach ($graph['edges'] as $edge) {
        foreach ([$edge['source'], $edge['target']] as $index) {
            if ($nodes[$index]['degree'] === $limit || $nodes[$index]['weightedDegree'] > $limit - $edge['count']) {
                throw new InvalidArgumentException('Degree exceeds the safe integer limit');
            }

            ++$nodes[$index]['degree']; $nodes[$index]['weightedDegree'] += $edge['count'];
        }
    }

    return ['kind' => 'observed', 'graph' => $graph, 'nodes' => $nodes, 'selfLoopContribution' => 2];
}

/**
 * Unweighted local clustering over distinct neighbors, excluding self-loops.
 */
function cooccurrenceClustering(array $units, mixed $window): array
{
    $graph = cooccurrenceGraph($units, $window);
    $neighbors = array_fill(0, count($graph['nodes']), []);
    foreach ($graph['edges'] as $edge) {
        $a = $edge['source']; $b = $edge['target'];
        if ($a !== $b) { $neighbors[$a][$b] = true; $neighbors[$b][$a] = true; }
    }

    $nodes = []; $limit = min(PHP_INT_MAX,9007199254740991);
    foreach ($neighbors as $id => $set) {
        $list = array_keys($set); $degree = count($list);
        $left = $degree % 2 === 0 ? intdiv($degree,2) : $degree;
        $right = $degree % 2 === 0 ? $degree - 1 : intdiv($degree - 1,2);
        if ($degree >= 2 && $left > intdiv($limit,$right)) { throw new InvalidArgumentException('Neighbor-pair count exceeds the safe integer limit'); }

        $possible = $degree >= 2 ? $left * $right : 0; $closed = 0;
        for ($i = 0;$i < $degree;++$i) { for ($j = $i + 1;$j < $degree;++$j) { if (isset($neighbors[$list[$i]][$list[$j]])) { ++$closed; } } }

        $nodes[] = ['id' => $id, 'kind' => $possible ? 'observed' : 'unavailable', 'value' => $possible ? $closed / $possible : null,
            'reason' => $possible ? null : 'Fewer than two distinct neighbors', 'neighborCount' => $degree, 'closedPairs' => $closed, 'possiblePairs' => $possible];
    }

    return ['kind' => 'observed', 'graph' => $graph, 'nodes' => $nodes, 'weighting' => 'unweighted', 'selfLoops' => 'excluded'];
}

/**
 * PMI over both orientations of each position pair; self-loops are doubled.
 */
function cooccurrencePmi(array $units, mixed $window): array
{
    $report = cooccurrenceDegrees($units,$window); $graph = $report['graph']; $pairs = $graph['totalPairs'];
    if ($pairs > intdiv(min(PHP_INT_MAX,9007199254740991),2)) { throw new InvalidArgumentException('Oriented pair count exceeds the safe integer limit'); }

    $total = 2 * $pairs; $edges = [];
    foreach ($graph['edges'] as $edge) {
        $a = $edge['source']; $b = $edge['target']; $count = $edge['count']; $joint = $count * ($a === $b ? 2 : 1);
        $pmi = pointwiseMutualInformation($joint,$report['nodes'][$a]['weightedDegree'],$report['nodes'][$b]['weightedDegree'],$total);
        $edges[] = ['source' => $a, 'target' => $b, 'pairCount' => $count, 'pmi' => $pmi];
    }

    return ['kind' => $total ? 'observed' : 'unavailable', 'reason' => $total ? null : 'No co-occurrence pairs',
        'graph' => $graph, 'sampleCount' => $total, 'orientation' => 'both directions', 'edges' => $edges];
}

function validateCoocResolution(mixed $resolution): float
{
    if ((! is_int($resolution) && ! is_float($resolution)) || ! is_finite((float) $resolution) || $resolution <= 0) {
        throw new InvalidArgumentException('resolution must be a positive finite number');
    }

    return (float) $resolution;
}

/**
 * @param list<array{source: int, target: int, count: int}> $edges
 * @param list<int> $degrees
 * @param list<int> $labels
 *
 * @return array{0: float|null, 1: list<array<string, mixed>>}
 */
function modularityFromGraph(array $edges, array $degrees, int $m, array $labels, float $resolution): array
{
    $groups = [];
    $indices = [];
    foreach ($labels as $i => $label) {
        $key = ':'.$label;
        if (! array_key_exists($key, $indices)) {
            $indices[$key] = count($groups);
            $groups[] = ['label' => $label, 'nodeCount' => 0, 'internalWeight' => 0, 'weightedDegree' => 0, 'contribution' => null];
        }

        $index = $indices[$key];
        ++$groups[$index]['nodeCount'];
        $groups[$index]['weightedDegree'] += $degrees[$i];
    }

    foreach ($edges as $edge) {
        if ($labels[$edge['source']] === $labels[$edge['target']]) {
            $index = $indices[':'.$labels[$edge['source']]];
            $groups[$index]['internalWeight'] += $edge['count'];
        }
    }

    $value = null;
    if ($m) {
        $value = 0.0;
        foreach ($groups as &$group) {
            $fraction = $group['weightedDegree'] / (2 * $m);
            $term = $group['internalWeight'] / $m - $resolution * $fraction * $fraction;
            $group['contribution'] = $term;
            $value += $term;
        }

        unset($group);
    }

    return [$value, $groups];
}

/**
 * Count-weighted undirected modularity for an explicit node partition.
 */
function cooccurrenceModularity(array $units, mixed $window, array $labels, mixed $resolution = 1.0): array
{
    $res = validateCoocResolution($resolution);
    $report = cooccurrenceDegrees($units, $window);
    $graph = $report['graph'];
    if (! array_is_list($labels) || count($labels) !== count($graph['nodes'])) {
        throw new InvalidArgumentException('One community label is required for each node');
    }

    foreach ($labels as $label) {
        if (! is_int($label) || $label < 0 || $label > 9007199254740991) {
            throw new InvalidArgumentException('Community labels must be nonnegative safe integers');
        }
    }

    $m = $graph['totalPairs'];
    $limit = min(PHP_INT_MAX, 9007199254740991);
    if ($m > intdiv($limit, 2)) {
        throw new InvalidArgumentException('Twice the graph weight exceeds the safe integer limit');
    }

    $degrees = array_map(static fn(array $n): int => $n['weightedDegree'], $report['nodes']);
    [$value, $groups] = modularityFromGraph($graph['edges'], $degrees, $m, $labels, $res);

    return [
        'kind' => $m ? 'observed' : 'unavailable',
        'value' => $value,
        'reason' => $m ? null : 'Graph has no edge weight',
        'graph' => $graph,
        'totalEdgeWeight' => $m,
        'resolution' => $res,
        'communities' => $groups,
        'selfLoopDegreeContribution' => 2,
    ];
}

/**
 * Deterministic one-level positive modularity moves; aggregation is excluded.
 */
function weightedLocalMove(int $n, array $edges, int $m, int $maxPasses, float $resolution = 1.0): array
{
    $labels = $n ? range(0, $n - 1) : [];
    $degrees = array_fill(0, $n, 0);
    foreach ($edges as $edge) {
        $degrees[$edge['source']] += $edge['count'];
        $degrees[$edge['target']] += $edge['count'];
    }

    $volumes = $degrees;
    $adjacency = array_fill(0, $n, []);
    foreach ($edges as $edge) {
        $a = $edge['source'];
        $b = $edge['target'];
        $w = $edge['count'];
        if ($a !== $b) {
            $adjacency[$a][] = [$b, $w];
            $adjacency[$b][] = [$a, $w];
        }
    }

    $passes = 0;
    $moves = 0;
    $converged = $m === 0;
    $exactUnitRes = $resolution === 1.0;
    while ($m && $passes < $maxPasses) {
        $moved = false;
        for ($node = 0; $node < $n; ++$node) {
            $source = $labels[$node];
            $weights = [];
            foreach ($adjacency[$node] as [$neighbor, $weight]) {
                $target = $labels[$neighbor];
                $weights[$target] = ($weights[$target] ?? 0) + $weight;
            }

            $own = $weights[$source] ?? 0;
            $best = $source;
            $bestGain = $exactUnitRes ? 0 : 1e-12;
            $candidates = array_keys($weights);
            sort($candidates, SORT_NUMERIC);
            foreach ($candidates as $target) {
                if ($target === $source) {
                    continue;
                }

                $gain = $exactUnitRes
                    ? 2 * $m * ($weights[$target] - $own) - $degrees[$node] * ($volumes[$target] - $volumes[$source] + $degrees[$node])
                    : 2.0 * $m * ($weights[$target] - $own) - $resolution * $degrees[$node] * ($volumes[$target] - $volumes[$source] + $degrees[$node]);
                if ($gain > $bestGain) {
                    $best = $target;
                    $bestGain = $gain;
                }
            }

            if ($best !== $source) {
                if ($moves === min(PHP_INT_MAX, 9007199254740991)) {
                    throw new InvalidArgumentException('Move count exceeds the safe integer limit');
                }

                $labels[$node] = $best;
                $volumes[$source] -= $degrees[$node];
                $volumes[$best] += $degrees[$node];
                ++$moves;
                $moved = true;
            }
        }

        ++$passes;
        if (! $moved) {
            $converged = true;
            break;
        }
    }

    return [$labels, $passes, $moves, $converged];
}

function cooccurrenceLocalMove(array $units, mixed $window, mixed $maxPasses, mixed $resolution = 1.0): array
{
    $res = validateCoocResolution($resolution);
    if (! is_int($maxPasses) || $maxPasses <= 0 || $maxPasses > 9007199254740991) {
        throw new InvalidArgumentException('max_passes must be a positive safe integer');
    }

    $report = cooccurrenceDegrees($units, $window);
    $graph = $report['graph'];
    $m = $graph['totalPairs'];
    $limit = PHP_INT_SIZE >= 8 ? 33554431 : 16383;
    if ($m > $limit) {
        throw new InvalidArgumentException('Graph edge weight exceeds the exact-gain limit');
    }

    $n = count($graph['nodes']);
    $initial = $m ? cooccurrenceModularity($units, $window, range(0, $n - 1), $res)['value'] : null;
    [$labels, $passes, $moves, $converged] = weightedLocalMove($n, $graph['edges'], $m, $maxPasses, $res);

    $final = $m ? cooccurrenceModularity($units, $window, $labels, $res)['value'] : null;

    return [
        'kind' => $m ? 'observed' : 'unavailable',
        'reason' => $m ? null : 'Graph has no edge weight',
        'graph' => $graph,
        'partition' => $labels,
        'passes' => $passes,
        'moveCount' => $moves,
        'converged' => $converged,
        'maxPasses' => $maxPasses,
        'resolution' => $res,
        'initialModularity' => $initial,
        'finalModularity' => $final,
        'maxTotalEdgeWeight' => $limit,
        'phase' => 'local move only',
    ];
}

/**
 * Contract a supplied partition; edge weights and loops are retained.
 */
function cooccurrenceAggregate(array $units, mixed $window, array $labels): array
{
    $scored = cooccurrenceModularity($units, $window, $labels);
    $graph = $scored['graph'];
    $mapping = [];
    $nodes = [];
    $nodeToAggregate = [];
    foreach ($labels as $original => $label) {
        $key = ':'.$label;
        if (! array_key_exists($key, $mapping)) {
            $mapping[$key] = count($nodes);
            $nodes[] = ['id' => count($nodes), 'label' => $label, 'memberNodeIds' => [], 'tokenCount' => 0];
        }

        $index = $mapping[$key];
        $nodeToAggregate[] = $index;
        $nodes[$index]['memberNodeIds'][] = $original;
        $nodes[$index]['tokenCount'] += $graph['nodes'][$original]['count'];
    }

    $edgeIds = [];
    $edges = [];
    foreach ($graph['edges'] as $edge) {
        $a = $nodeToAggregate[$edge['source']];
        $b = $nodeToAggregate[$edge['target']];
        $low = min($a, $b);
        $high = max($a, $b);
        $key = $low.':'.$high;
        if (! array_key_exists($key, $edgeIds)) {
            $edgeIds[$key] = count($edges);
            $edges[] = ['source' => $low, 'target' => $high, 'count' => 0];
        }

        $edges[$edgeIds[$key]]['count'] += $edge['count'];
    }

    return [
        'kind' => 'observed',
        'graph' => $graph,
        'nodes' => $nodes,
        'edges' => $edges,
        'nodeToAggregate' => $nodeToAggregate,
        'totalPairs' => $graph['totalPairs'],
        'partitionModularity' => $scored['value'],
        'directed' => false,
    ];
}

/**
 * @param list<array{source: int, target: int, count: int}> $initialEdges
 *
 * @return array{0: list<int>, 1: list<array<string, mixed>>, 2: bool, 3: float|null, 4: float|null}
 */
function runLouvainCore(int $nodeCount, array $initialEdges, int $m, int $maxPasses, int $maxLevels, float $res): array
{
    $degrees = array_fill(0, $nodeCount, 0);
    foreach ($initialEdges as $edge) {
        $degrees[$edge['source']] += $edge['count'];
        $degrees[$edge['target']] += $edge['count'];
    }

    $n = $nodeCount;
    $partition = $nodeCount ? range(0, $nodeCount - 1) : [];
    $edges = $initialEdges;
    $initial = $m ? modularityFromGraph($initialEdges, $degrees, $m, $partition, $res)[0] : null;
    $levels = [];
    $converged = ! $m;
    for ($level = 0; $m && $level < $maxLevels; ++$level) {
        [$labels, $passes, $moves, $done] = weightedLocalMove($n, $edges, $m, $maxPasses, $res);
        $ids = [];
        $mapping = [];
        foreach ($labels as $label) {
            if (! array_key_exists($label, $ids)) {
                $ids[$label] = count($ids);
            }

            $mapping[] = $ids[$label];
        }

        $groups = count($ids);
        $levels[] = ['nodeCount' => $n, 'edgeCount' => count($edges), 'passes' => $passes, 'moveCount' => $moves, 'converged' => $done, 'communityCount' => $groups, 'nodeToCommunity' => $mapping];
        $partition = array_map(static fn(int $i): int => $mapping[$i], $partition);
        if (! $done) {
            break;
        }

        if ($groups === $n) {
            $converged = true;
            break;
        }

        $merged = [];
        foreach ($edges as $edge) {
            $a = min($mapping[$edge['source']], $mapping[$edge['target']]);
            $b = max($mapping[$edge['source']], $mapping[$edge['target']]);
            $key = $a.','.$b;
            $merged[$key] ??= ['source' => $a, 'target' => $b, 'count' => 0];

            $merged[$key]['count'] += $edge['count'];
        }

        $edges = array_values($merged);
        $n = $groups;
    }

    $final = $m ? modularityFromGraph($initialEdges, $degrees, $m, $partition, $res)[0] : null;

    return [$partition, $levels, $converged, $initial, $final];
}

function cooccurrenceLouvain(array $units, mixed $window, mixed $maxPasses, mixed $maxLevels, mixed $resolution = 1.0): array
{
    $res = validateCoocResolution($resolution);
    foreach ([$maxPasses, $maxLevels] as $limitValue) {
        if (! is_int($limitValue) || $limitValue <= 0 || $limitValue > 9007199254740991) {
            throw new InvalidArgumentException('Limits must be positive safe integers');
        }
    }

    $graph = cooccurrenceGraph($units, $window);
    $m = $graph['totalPairs'];
    $limit = PHP_INT_SIZE >= 8 ? 33554431 : 16383;
    if ($m > $limit) {
        throw new InvalidArgumentException('Graph edge weight exceeds the exact-gain limit');
    }

    $n = count($graph['nodes']);
    [$partition, $levels, $converged, $initial, $final] = runLouvainCore($n, $graph['edges'], $m, $maxPasses, $maxLevels, $res);

    return [
        'kind' => $m ? 'observed' : 'unavailable',
        'reason' => $m ? null : 'Graph has no edge weight',
        'graph' => $graph,
        'partition' => $partition,
        'levels' => $levels,
        'converged' => $converged,
        'maxPasses' => $maxPasses,
        'maxLevels' => $maxLevels,
        'resolution' => $res,
        'initialModularity' => $initial,
        'finalModularity' => $final,
        'maxTotalEdgeWeight' => $limit,
        'phase' => 'multilevel',
    ];
}

/**
 * Compare multilevel Louvain modularity against a deterministic matched null ensemble.
 *
 * @param list<string> $units
 *
 * @return array<string, mixed>
 */
function cooccurrenceLouvainNullComparison(
    array $units,
    mixed $window,
    mixed $maxPasses,
    mixed $maxLevels,
    mixed $resolution = 1.0,
    mixed $nullIterations = 99,
    mixed $seed = 1,
    string $nullModel = 'configuration-model',
): array {
    if (! is_int($nullIterations) || $nullIterations < 1 || $nullIterations > 10000) {
        throw new InvalidArgumentException('nullIterations must be an integer in [1, 10000]');
    }

    if (! is_int($seed) || $seed < 1 || $seed > 2147483562) {
        throw new InvalidArgumentException('seed must be an integer in [1, 2147483562]');
    }

    if ($nullModel !== 'configuration-model' && $nullModel !== 'sequence-permutation') {
        throw new InvalidArgumentException("nullModel must be 'configuration-model' or 'sequence-permutation'");
    }

    $observed = cooccurrenceLouvain($units, $window, $maxPasses, $maxLevels, $resolution);
    $res = (float) $observed['resolution'];
    $base = [
        'observed' => $observed,
        'resolution' => $res,
        'nullModel' => $nullModel,
        'nullIterations' => $nullIterations,
        'seed' => $seed,
        'pValueFormula' => '(extremeCount + 1) / (nullIterations + 1)',
    ];
    if ($observed['kind'] !== 'observed') {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => $observed['reason'],
            'observedModularity' => null,
            'nullMeanModularity' => null,
            'nullSdModularity' => null,
            'excessModularity' => null,
            'zScore' => null,
            'extremeCount' => 0,
            'empiricalPValue' => null,
            'nullModularities' => [],
        ];
    }

    $s1 = $seed;
    $s2 = ($seed % 2147483398) + 1;
    $nextInt = static function () use (&$s1, &$s2): int {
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
    };
    $nextBelow = static function (int $bound) use ($nextInt): int {
        $limit = 2147483562 - (2147483562 % $bound);
        while (true) {
            $value = $nextInt();
            if ($value < $limit) {
                return $value % $bound;
            }
        }
    };

    $nullQs = [];
    $graph = $observed['graph'];
    $m = $graph['totalPairs'];
    $n = count($graph['nodes']);

    if ($nullModel === 'configuration-model') {
        $degrees = array_fill(0, $n, 0);
        foreach ($graph['edges'] as $edge) {
            $degrees[$edge['source']] += $edge['count'];
            $degrees[$edge['target']] += $edge['count'];
        }

        $baseStubs = [];
        for ($nodeId = 0; $nodeId < $n; ++$nodeId) {
            for ($c = 0; $c < $degrees[$nodeId]; ++$c) {
                $baseStubs[] = $nodeId;
            }
        }

        for ($it = 0; $it < $nullIterations; ++$it) {
            $stubs = $baseStubs;
            for ($idx = count($stubs) - 1; $idx > 0; --$idx) {
                $j = $nextBelow($idx + 1);
                $tmp = $stubs[$idx];
                $stubs[$idx] = $stubs[$j];
                $stubs[$j] = $tmp;
            }

            $merged = [];
            for ($k = 0, $len = count($stubs); $k < $len; $k += 2) {
                $u = $stubs[$k];
                $v = $stubs[$k + 1];
                $a = min($u, $v);
                $b = max($u, $v);
                $key = $a.','.$b;
                $merged[$key] ??= ['source' => $a, 'target' => $b, 'count' => 0];
                ++$merged[$key]['count'];
            }

            [, , , , $qVal] = runLouvainCore($n, array_values($merged), $m, $maxPasses, $maxLevels, $res);
            $nullQs[] = (float) $qVal;
        }
    } else {
        for ($it = 0; $it < $nullIterations; ++$it) {
            $perm = $units;
            for ($idx = count($perm) - 1; $idx > 0; --$idx) {
                $j = $nextBelow($idx + 1);
                $tmp = $perm[$idx];
                $perm[$idx] = $perm[$j];
                $perm[$j] = $tmp;
            }

            $nullRes = cooccurrenceLouvain($perm, $window, $maxPasses, $maxLevels, $res);
            $nullQs[] = (float) $nullRes['finalModularity'];
        }
    }

    $obsQ = (float) $observed['finalModularity'];
    $nullMean = array_sum($nullQs) / $nullIterations;
    $excess = $obsQ - $nullMean;
    $nullSd = null;
    if ($nullIterations >= 2) {
        $origin = $nullQs[0];
        $shiftMean = array_sum(array_map(static fn(float $q): float => $q - $origin, $nullQs)) / $nullIterations;
        $ss = 0.0;
        foreach ($nullQs as $q) {
            $d = $q - $origin - $shiftMean;
            $ss += $d * $d;
        }

        $nullSd = sqrt($ss / ($nullIterations - 1));
    }

    $zScore = $nullSd !== null && $nullSd > 0.0 ? ($obsQ - $nullMean) / $nullSd : null;
    $extreme = 0;
    foreach ($nullQs as $q) {
        if ($q >= $obsQ - 1e-12) {
            ++$extreme;
        }
    }

    $pValue = ($extreme + 1) / ($nullIterations + 1);

    return $base + [
        'kind' => 'observed',
        'value' => $excess,
        'reason' => null,
        'observedModularity' => $obsQ,
        'nullMeanModularity' => $nullMean,
        'nullSdModularity' => $nullSd,
        'excessModularity' => $excess,
        'zScore' => $zScore,
        'extremeCount' => $extreme,
        'empiricalPValue' => $pValue,
        'nullModularities' => $nullQs,
    ];
}

function cooccurrence_graph(array $units, mixed $window): array
{
    return cooccurrenceGraph($units, $window);
}

function cooccurrence_degrees(array $units, mixed $window): array
{
    return cooccurrenceDegrees($units, $window);
}

function cooccurrence_clustering(array $units, mixed $window): array
{
    return cooccurrenceClustering($units, $window);
}

function cooccurrence_pmi(array $units, mixed $window): array
{
    return cooccurrencePmi($units, $window);
}

function cooccurrence_modularity(array $units, mixed $window, array $labels, mixed $resolution = 1.0): array
{
    return cooccurrenceModularity($units, $window, $labels, $resolution);
}

function cooccurrence_local_move(array $units, mixed $window, mixed $max_passes, mixed $resolution = 1.0): array
{
    return cooccurrenceLocalMove($units, $window, $max_passes, $resolution);
}

function cooccurrence_aggregate(array $units, mixed $window, array $labels): array
{
    return cooccurrenceAggregate($units, $window, $labels);
}

function cooccurrence_louvain(array $units, mixed $window, mixed $max_passes, mixed $max_levels, mixed $resolution = 1.0): array
{
    return cooccurrenceLouvain($units, $window, $max_passes, $max_levels, $resolution);
}

/**
 * @param list<string> $units
 *
 * @return array<string, mixed>
 */
function cooccurrence_louvain_null_comparison(
    array $units,
    mixed $window,
    mixed $max_passes,
    mixed $max_levels,
    mixed $resolution = 1.0,
    mixed $null_iterations = 99,
    mixed $seed = 1,
    string $null_model = 'configuration-model',
): array {
    return cooccurrenceLouvainNullComparison($units, $window, $max_passes, $max_levels, $resolution, $null_iterations, $seed, $null_model);
}
