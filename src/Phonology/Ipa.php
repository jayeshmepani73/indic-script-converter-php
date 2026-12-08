<?php

declare(strict_types=1);

namespace Lipimala\Phonology;

use Lipimala\Unicode;

use function Lipimala\inspectUnicodeScalars;

require_once __DIR__ . '/../Unicode.php';
require_once __DIR__ . '/../TextInspection.php';

function isIpaCombiningMark(int $cp): bool
{
    return ($cp >= 0x0300 && $cp <= 0x036F)
        || ($cp >= 0x1AB0 && $cp <= 0x1AFF)
        || ($cp >= 0x1DC0 && $cp <= 0x1DFF);
}

function classifyIpaBase(string $ch): ?string
{
    $vowels = ['a', 'e', 'i', 'o', 'u', 'y', 'ø', 'œ', 'ɛ', 'ɔ', 'æ', 'ɑ', 'ɒ', 'ʌ', 'ə', 'ɘ', 'ɵ', 'ɤ', 'ɯ', 'ɪ', 'ʏ', 'ʊ', 'ɐ', 'ɜ', 'ɞ', 'ɨ', 'ʉ', 'ɚ', 'ɝ'];
    $plosives = ['p', 'b', 't', 'd', 'ʈ', 'ɖ', 'c', 'ɟ', 'k', 'ɡ', 'g', 'q', 'ɢ', 'ʔ', 'ɓ', 'ɗ', 'ʄ', 'ɠ', 'ʛ'];
    $affricates = ['ʧ', 'ʤ', 'ʦ', 'ʣ', 'ʨ', 'ʥ'];
    $sibilants = ['s', 'z', 'ʃ', 'ʒ', 'ʂ', 'ʐ', 'ɕ', 'ʑ'];
    $fricatives = ['ɸ', 'β', 'f', 'v', 'θ', 'ð', 's', 'z', 'ʃ', 'ʒ', 'ʂ', 'ʐ', 'ɕ', 'ʑ', 'ç', 'ʝ', 'x', 'ɣ', 'χ', 'ʁ', 'ħ', 'ʕ', 'h', 'ɦ', 'ɬ', 'ɮ'];
    $nasals = ['m', 'ɱ', 'n', 'ɳ', 'ɲ', 'ŋ', 'ɴ'];
    $liquids = ['r', 'ɾ', 'ɽ', 'ʀ', 'l', 'ɭ', 'ʎ', 'ʟ'];
    $glides = ['j', 'w', 'ʋ', 'ɰ', 'ɥ', 'ɹ', 'ɻ'];
    if (in_array($ch, $vowels, true)) {
        return 'vowel';
    }

    if (in_array($ch, $plosives, true)) {
        return 'plosive';
    }

    if (in_array($ch, $affricates, true)) {
        return 'affricate';
    }

    if (in_array($ch, $sibilants, true)) {
        return 'sibilant';
    }

    if (in_array($ch, $fricatives, true)) {
        return 'fricative';
    }

    if (in_array($ch, $nasals, true)) {
        return 'nasal';
    }

    if (in_array($ch, $liquids, true)) {
        return 'liquid';
    }

    if (in_array($ch, $glides, true)) {
        return 'glide';
    }

    return null;
}

/**
 * Tokenize IPA (/phonemic/ or [phonetic]) text and compute natural-class and entropy stats.
 *
 * @return array<string, mixed>
 */
function inspectIpa(string $ipaText): array
{
    $scalarRes = inspectUnicodeScalars($ipaText);
    if ($scalarRes['scalars'] === null) {
        return [
            'original' => $ipaText,
            'status' => 'unavailable',
            'reason' => 'Invalid Unicode scalar input',
            'notation' => null,
            'body' => null,
            'segments' => null,
            'unclassifiedTokens' => null,
            'segmentCount' => null,
            'classifiedCount' => null,
            'vowelCount' => null,
            'consonantCount' => null,
            'syllabicConsonantCount' => null,
            'vowelToConsonantRatio' => null,
            'naturalClassCounts' => null,
            'naturalClassDensities' => null,
            'phonemeEntropyBits' => null,
            'primaryStressCount' => null,
            'secondaryStressCount' => null,
            'syllableBoundaryCount' => null,
            'lengthMarkCount' => null,
            'provenance' => 'International Phonetic Association (IPA) Chart',
        ];
    }

    $trimmed = (string) preg_replace('/^\s+|\s+$/u', '', $ipaText);
    $notation = 'unspecified';
    $body = $trimmed;
    $trimmedPoints = Unicode::codePoints($trimmed);
    $tLen = count($trimmedPoints);
    if ($tLen >= 2 && $trimmedPoints[0] === 0x2F && $trimmedPoints[$tLen - 1] === 0x2F) {
        $notation = 'phonemic';
        $body = Unicode::fromCodePoints(array_slice($trimmedPoints, 1, $tLen - 2));
    } elseif ($tLen >= 2 && $trimmedPoints[0] === 0x5B && $trimmedPoints[$tLen - 1] === 0x5D) {
        $notation = 'phonetic';
        $body = Unicode::fromCodePoints(array_slice($trimmedPoints, 1, $tLen - 2));
    }

    $points = Unicode::codePoints($body);
    $chars = array_map(Unicode::chr(...), $points);
    $n = count($chars);
    $modifiers = ['ʰ', 'ʱ', 'ʷ', 'ʲ', 'ˠ', 'ˤ', 'ː', 'ˑ', 'ʼ', 'ⁿ', 'ˡ'];
    $i = 0;
    $segments = [];
    $unclassified = [];
    $primaryStress = 0;
    $secondaryStress = 0;
    $syllableBreaks = 0;
    $lengthMarks = 0;
    $syllabicConsonants = 0;
    while ($i < $n) {
        $ch = $chars[$i];
        $cp = $points[$i];
        if (preg_match('/^\s$/u', $ch) === 1) {
            ++$i;
            continue;
        }

        if ($ch === 'ˈ') {
            ++$primaryStress;
            ++$i;
            continue;
        }

        if ($ch === 'ˌ') {
            ++$secondaryStress;
            ++$i;
            continue;
        }

        if ($ch === '.') {
            ++$syllableBreaks;
            ++$i;
            continue;
        }

        if (classifyIpaBase($ch) !== null) {
            $start = $i;
            ++$i;
            while ($i < $n && isIpaCombiningMark($points[$i])) {
                if ($points[$i] === 0x0361 || $points[$i] === 0x035C) {
                    ++$i;
                    if ($i < $n && classifyIpaBase($chars[$i]) !== null) {
                        ++$i;
                    }
                } else {
                    ++$i;
                }
            }

            while ($i < $n && (in_array($chars[$i], $modifiers, true) || isIpaCombiningMark($points[$i]))) {
                if ($chars[$i] === 'ː' || $chars[$i] === 'ˑ') {
                    ++$lengthMarks;
                }

                ++$i;
            }

            $seg = implode('', array_slice($chars, $start, $i - $start));
            $natClass = (str_contains($seg, '͡') || str_contains($seg, '͜'))
                ? 'affricate'
                : classifyIpaBase($chars[$start]);
            $isSyllabicCons = str_contains($seg, "\u{0329}") && $natClass !== 'vowel';
            if ($isSyllabicCons) {
                ++$syllabicConsonants;
            }

            $segments[] = [
                'segment' => $seg,
                'naturalClass' => $natClass,
                'isVowel' => $natClass === 'vowel',
                'isSyllabicConsonant' => $isSyllabicCons,
                'hasLengthMark' => str_contains($seg, 'ː') || str_contains($seg, 'ˑ'),
            ];
            continue;
        }

        $unclassified[] = $ch;
        ++$i;
    }

    if ($segments === [] && $unclassified === []) {
        return [
            'original' => $ipaText,
            'status' => 'unavailable',
            'reason' => 'No IPA segments present',
            'notation' => $notation,
            'body' => $body,
            'segments' => [],
            'unclassifiedTokens' => [],
            'segmentCount' => 0,
            'classifiedCount' => 0,
            'vowelCount' => 0,
            'consonantCount' => 0,
            'syllabicConsonantCount' => 0,
            'vowelToConsonantRatio' => null,
            'naturalClassCounts' => null,
            'naturalClassDensities' => null,
            'phonemeEntropyBits' => null,
            'primaryStressCount' => $primaryStress,
            'secondaryStressCount' => $secondaryStress,
            'syllableBoundaryCount' => $syllableBreaks,
            'lengthMarkCount' => $lengthMarks,
            'provenance' => 'International Phonetic Association (IPA) Chart',
        ];
    }

    $classCounts = [
        'vowel' => 0,
        'plosive' => 0,
        'affricate' => 0,
        'sibilant' => 0,
        'fricative' => 0,
        'nasal' => 0,
        'liquid' => 0,
        'glide' => 0,
    ];
    $freq = [];
    foreach ($segments as $item) {
        $nc = $item['naturalClass'];
        if ($nc !== null) {
            ++$classCounts[$nc];
            if ($nc === 'sibilant') {
                ++$classCounts['fricative'];
            }

            $seg = $item['segment'];
            $freq[$seg] = ($freq[$seg] ?? 0) + 1;
        }
    }

    $classified = count($segments);
    $vowels = $classCounts['vowel'];
    $consonants = $classified - $vowels;
    $vcRatio = $consonants > 0 ? (float) $vowels / $consonants : null;
    $densities = $classified > 0
        ? array_map(static fn(int $v): float => (float) $v / $classified, $classCounts)
        : null;
    $entropy = null;
    if ($classified > 0) {
        $entropy = 0.0;
        foreach ($freq as $count) {
            $p = $count / $classified;
            $entropy -= $p * log($p, 2.0);
        }

        if ($entropy === 0.0) {
            $entropy = 0.0;
        }
    }

    $status = $unclassified !== [] ? 'uncertain' : 'observed';
    $reason = $unclassified !== [] ? 'Contains unclassified IPA symbols' : null;

    return [
        'original' => $ipaText,
        'status' => $status,
        'reason' => $reason,
        'notation' => $notation,
        'body' => $body,
        'segments' => $segments,
        'unclassifiedTokens' => $unclassified,
        'segmentCount' => count($segments) + count($unclassified),
        'classifiedCount' => $classified,
        'vowelCount' => $vowels,
        'consonantCount' => $consonants,
        'syllabicConsonantCount' => $syllabicConsonants,
        'vowelToConsonantRatio' => $vcRatio,
        'naturalClassCounts' => $classCounts,
        'naturalClassDensities' => $densities,
        'phonemeEntropyBits' => $entropy,
        'primaryStressCount' => $primaryStress,
        'secondaryStressCount' => $secondaryStress,
        'syllableBoundaryCount' => $syllableBreaks,
        'lengthMarkCount' => $lengthMarks,
        'provenance' => 'International Phonetic Association (IPA) Chart',
    ];
}

/**
 * @return array<string, mixed>
 */
function inspect_ipa(string $ipaText): array
{
    return inspectIpa($ipaText);
}
