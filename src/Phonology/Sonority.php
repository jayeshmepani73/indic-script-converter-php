<?php

declare(strict_types=1);

namespace Lipimala\Phonology;

use InvalidArgumentException;
use Lipimala\Unicode;

require_once __DIR__ . '/../Unicode.php';

/**
 * Return ordinal sonority rank (0=stop/affricate .. 7=low vowel) or null if unknown.
 */
function sonorityRank(string $segment): ?int
{
    if ($segment === '') {
        return null;
    }

    if (str_contains($segment, '͡') || str_contains($segment, '͜')) {
        return 0;
    }

    $points = Unicode::codePoints($segment);
    $base = Unicode::chr($points[0]);
    $lowVowels = ['a', 'ɑ', 'ɒ', 'æ', 'ɐ'];
    $midVowels = ['e', 'o', 'ɛ', 'ɔ', 'ə', 'ɘ', 'ɵ', 'ɤ', 'ɜ', 'ɞ', 'ø', 'œ'];
    $highVowels = ['i', 'u', 'y', 'ɪ', 'ʏ', 'ʊ', 'ɨ', 'ʉ', 'ɯ'];
    $glides = ['j', 'w', 'ʋ', 'ɰ', 'ɥ', 'ɹ', 'ɻ'];
    $liquids = ['r', 'ɾ', 'ɽ', 'ʀ', 'l', 'ɭ', 'ʎ', 'ʟ'];
    $nasals = ['m', 'ɱ', 'n', 'ɳ', 'ɲ', 'ŋ', 'ɴ'];
    $fricatives = ['ɸ', 'β', 'f', 'v', 'θ', 'ð', 's', 'z', 'ʃ', 'ʒ', 'ʂ', 'ʐ', 'ɕ', 'ʑ', 'ç', 'ʝ', 'x', 'ɣ', 'χ', 'ʁ', 'ħ', 'ʕ', 'h', 'ɦ', 'ɬ', 'ɮ'];
    $stops = ['p', 'b', 't', 'd', 'ʈ', 'ɖ', 'c', 'ɟ', 'k', 'ɡ', 'g', 'q', 'ɢ', 'ʔ', 'ɓ', 'ɗ', 'ʄ', 'ɠ', 'ʛ', 'ʧ', 'ʤ', 'ʦ', 'ʣ', 'ʨ', 'ʥ'];

    if (in_array($base, $lowVowels, true)) {
        return 7;
    }

    if (in_array($base, $midVowels, true)) {
        return 6;
    }

    if (in_array($base, $highVowels, true)) {
        return 5;
    }

    if (in_array($base, $glides, true)) {
        return 4;
    }

    if (in_array($base, $liquids, true)) {
        return 3;
    }

    if (in_array($base, $nasals, true)) {
        return 2;
    }

    if (in_array($base, $fricatives, true)) {
        return 1;
    }

    if (in_array($base, $stops, true)) {
        return 0;
    }

    return null;
}

function sonority_rank(string $segment): ?int
{
    return sonorityRank($segment);
}

/**
 * Evaluate ordinal sonority rises, falls, and SSP violations over IPA syllables.
 *
 * @param list<list<string>> $syllables
 *
 * @return array<string, mixed>
 */
function inspectSonority(array $syllables): array
{
    if (! array_is_list($syllables)) {
        throw new InvalidArgumentException('Expected a list of syllables');
    }

    foreach ($syllables as $syl) {
        if (! is_array($syl) || ! array_is_list($syl) || $syl === []) {
            throw new InvalidArgumentException('Each syllable must be a non-empty list of IPA segment strings');
        }

        foreach ($syl as $seg) {
            if (! is_string($seg)) {
                throw new InvalidArgumentException('Each syllable must be a non-empty list of IPA segment strings');
            }
        }
    }

    if ($syllables === []) {
        return [
            'status' => 'unavailable',
            'reason' => 'No syllables supplied',
            'syllableCount' => 0,
            'totalRises' => null,
            'totalFalls' => null,
            'totalViolations' => null,
            'sspCompliantSyllableCount' => null,
            'syllables' => [],
            'provenance' => 'Clements (1990) / Parker (2002) Ordinal Sonority Hierarchy',
        ];
    }

    $analyzed = [];
    $totalRises = 0;
    $totalFalls = 0;
    $totalViolations = 0;
    $compliantCount = 0;
    $hasUncertain = false;
    foreach ($syllables as $syl) {
        $ranks = array_map(sonorityRank(...), $syl);
        $unknown = [];
        foreach ($ranks as $idx => $r) {
            if ($r === null) {
                $unknown[] = $syl[$idx];
            }
        }

        if ($unknown !== []) {
            $hasUncertain = true;
            $analyzed[] = [
                'segments' => $syl,
                'ranks' => $ranks,
                'status' => 'uncertain',
                'reason' => 'Contains unclassified IPA segment',
                'unclassifiedSegments' => $unknown,
                'peakIndex' => null,
                'rises' => null,
                'falls' => null,
                'onsetViolations' => null,
                'codaViolations' => null,
                'isSspCompliant' => null,
            ];
            continue;
        }

        /** @var list<int> $intRanks */
        $intRanks = $ranks;
        $peakVal = max($intRanks);
        $peakIdx = (int) array_search($peakVal, $intRanks, true);
        $rises = 0;
        $onsetViol = 0;
        for ($i = 0; $i < $peakIdx; ++$i) {
            if ($intRanks[$i] < $intRanks[$i + 1]) {
                ++$rises;
            } else {
                ++$onsetViol;
            }
        }

        $falls = 0;
        $codaViol = 0;
        $len = count($intRanks);
        for ($i = $peakIdx; $i < $len - 1; ++$i) {
            if ($intRanks[$i] > $intRanks[$i + 1]) {
                ++$falls;
            } else {
                ++$codaViol;
            }
        }

        $compliant = $onsetViol === 0 && $codaViol === 0;
        $totalRises += $rises;
        $totalFalls += $falls;
        $totalViolations += $onsetViol + $codaViol;
        if ($compliant) {
            ++$compliantCount;
        }

        $analyzed[] = [
            'segments' => $syl,
            'ranks' => $intRanks,
            'status' => 'observed',
            'reason' => null,
            'unclassifiedSegments' => [],
            'peakIndex' => $peakIdx,
            'rises' => $rises,
            'falls' => $falls,
            'onsetViolations' => $onsetViol,
            'codaViolations' => $codaViol,
            'isSspCompliant' => $compliant,
        ];
    }

    return [
        'status' => $hasUncertain ? 'uncertain' : 'observed',
        'reason' => $hasUncertain ? 'At least one syllable contains an unclassified IPA segment' : null,
        'syllableCount' => count($syllables),
        'totalRises' => $hasUncertain ? null : $totalRises,
        'totalFalls' => $hasUncertain ? null : $totalFalls,
        'totalViolations' => $hasUncertain ? null : $totalViolations,
        'sspCompliantSyllableCount' => $hasUncertain ? null : $compliantCount,
        'syllables' => $analyzed,
        'provenance' => 'Clements (1990) / Parker (2002) Ordinal Sonority Hierarchy',
    ];
}

/**
 * @param list<list<string>> $syllables
 *
 * @return array<string, mixed>
 */
function inspect_sonority(array $syllables): array
{
    return inspectSonority($syllables);
}
