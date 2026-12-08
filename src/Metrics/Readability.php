<?php

declare(strict_types=1);

namespace Lipimala\Metrics;

use InvalidArgumentException;

use function Lipimala\inspectAksaras;
use function Lipimala\inspectConjuncts;
use function Lipimala\inspectMatras;
use function Lipimala\inspectSyllables;
use function Lipimala\inspectTextCounts;

/**
 * @internal
 */
function validateReadabilityCounts(int ...$counts): void
{
    $limit = min(PHP_INT_MAX, 9007199254740991);
    foreach ($counts as $c) {
        if ($c < 0 || $c > $limit) {
            throw new InvalidArgumentException('Counts must be nonnegative safe integers');
        }
    }
}

/**
 * Flesch-Kincaid Grade Level (0.39 * W/S + 11.8 * Sy/W - 15.59).
 *
 * @return array<string, mixed>
 */
function fleschKincaidGrade(int $words, int $sentences, int $syllables): array
{
    validateReadabilityCounts($words, $sentences, $syllables);
    $base = [
        'formula' => 'FKGL',
        'formulaVersion' => '1.0',
        'language' => 'en',
        'words' => $words,
        'sentences' => $sentences,
        'syllables' => $syllables,
        'unit' => 'grade level',
    ];
    if ($words === 0 || $sentences === 0) {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'Words and sentences must be positive',
            'wordsPerSentence' => null,
            'syllablesPerWord' => null,
        ];
    }

    $wps = (float) ($words / $sentences);
    $spw = (float) ($syllables / $words);

    return $base + [
        'kind' => 'observed',
        'value' => 0.39 * $wps + 11.8 * $spw - 15.59,
        'reason' => null,
        'wordsPerSentence' => $wps,
        'syllablesPerWord' => $spw,
    ];
}

/**
 * @return array<string, mixed>
 */
function flesch_kincaid_grade(int $words, int $sentences, int $syllables): array
{
    return fleschKincaidGrade($words, $sentences, $syllables);
}

/**
 * Flesch Reading Ease (206.835 - 1.015 * W/S - 84.6 * Sy/W).
 *
 * @return array<string, mixed>
 */
function fleschReadingEase(int $words, int $sentences, int $syllables): array
{
    validateReadabilityCounts($words, $sentences, $syllables);
    $base = [
        'formula' => 'FRE',
        'formulaVersion' => '1.0',
        'language' => 'en',
        'words' => $words,
        'sentences' => $sentences,
        'syllables' => $syllables,
        'unit' => 'ease score',
    ];
    if ($words === 0 || $sentences === 0) {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'Words and sentences must be positive',
            'wordsPerSentence' => null,
            'syllablesPerWord' => null,
        ];
    }

    $wps = (float) ($words / $sentences);
    $spw = (float) ($syllables / $words);

    return $base + [
        'kind' => 'observed',
        'value' => 206.835 - 1.015 * $wps - 84.6 * $spw,
        'reason' => null,
        'wordsPerSentence' => $wps,
        'syllablesPerWord' => $spw,
    ];
}

/**
 * @return array<string, mixed>
 */
function flesch_reading_ease(int $words, int $sentences, int $syllables): array
{
    return fleschReadingEase($words, $sentences, $syllables);
}

/**
 * Gunning Fog Index (0.4 * (W/S + 100 * C/W)).
 *
 * @return array<string, mixed>
 */
function gunningFogIndex(int $words, int $sentences, int $complexWords): array
{
    validateReadabilityCounts($words, $sentences, $complexWords);
    if ($complexWords > $words) {
        throw new InvalidArgumentException('Complex word count cannot exceed word count');
    }

    $base = [
        'formula' => 'GFI',
        'formulaVersion' => '1.0',
        'language' => 'en',
        'words' => $words,
        'sentences' => $sentences,
        'complexWords' => $complexWords,
        'unit' => 'years of education',
    ];
    if ($words === 0 || $sentences === 0) {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'Words and sentences must be positive',
            'wordsPerSentence' => null,
            'complexWordPercentage' => null,
        ];
    }

    $wps = (float) ($words / $sentences);
    $cwp = 100.0 * $complexWords / $words;

    return $base + [
        'kind' => 'observed',
        'value' => 0.4 * ($wps + $cwp),
        'reason' => null,
        'wordsPerSentence' => $wps,
        'complexWordPercentage' => $cwp,
    ];
}

/**
 * @return array<string, mixed>
 */
function gunning_fog_index(int $words, int $sentences, int $complex_words): array
{
    return gunningFogIndex($words, $sentences, $complex_words);
}

/**
 * Coleman-Liau Index (0.0588 * L - 0.296 * S - 15.8).
 *
 * @return array<string, mixed>
 */
function colemanLiauIndex(int $words, int $sentences, int $letters): array
{
    validateReadabilityCounts($words, $sentences, $letters);
    $base = [
        'formula' => 'CLI',
        'formulaVersion' => '1.0',
        'language' => 'en',
        'words' => $words,
        'sentences' => $sentences,
        'letters' => $letters,
        'unit' => 'grade level',
    ];
    if ($words === 0) {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'Word count must be positive',
            'lettersPer100Words' => null,
            'sentencesPer100Words' => null,
        ];
    }

    $l100 = 100.0 * $letters / $words;
    $s100 = 100.0 * $sentences / $words;

    return $base + [
        'kind' => 'observed',
        'value' => 0.0588 * $l100 - 0.296 * $s100 - 15.8,
        'reason' => null,
        'lettersPer100Words' => $l100,
        'sentencesPer100Words' => $s100,
    ];
}

/**
 * @return array<string, mixed>
 */
function coleman_liau_index(int $words, int $sentences, int $letters): array
{
    return colemanLiauIndex($words, $sentences, $letters);
}

/**
 * Automated Readability Index (4.71 * Ch/W + 0.5 * W/S - 21.43).
 *
 * @return array<string, mixed>
 */
function automatedReadabilityIndex(int $words, int $sentences, int $characters): array
{
    validateReadabilityCounts($words, $sentences, $characters);
    $base = [
        'formula' => 'ARI',
        'formulaVersion' => '1.0',
        'language' => 'en',
        'words' => $words,
        'sentences' => $sentences,
        'characters' => $characters,
        'unit' => 'grade level',
    ];
    if ($words === 0 || $sentences === 0) {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'Words and sentences must be positive',
            'charactersPerWord' => null,
            'wordsPerSentence' => null,
        ];
    }

    $cpw = (float) ($characters / $words);
    $wps = (float) ($words / $sentences);

    return $base + [
        'kind' => 'observed',
        'value' => 4.71 * $cpw + 0.5 * $wps - 21.43,
        'reason' => null,
        'charactersPerWord' => $cpw,
        'wordsPerSentence' => $wps,
    ];
}

/**
 * @return array<string, mixed>
 */
function automated_readability_index(int $words, int $sentences, int $characters): array
{
    return automatedReadabilityIndex($words, $sentences, $characters);
}

/**
 * SMOG Index (1.0430 * sqrt(P * 30 / S) + 3.1291 or simplified 3 + sqrt(P)).
 *
 * @return array<string, mixed>
 */
function smogIndex(int $sentences, int $complexWords, bool $simplified = false): array
{
    validateReadabilityCounts($sentences, $complexWords);
    $base = [
        'formula' => 'SMOG',
        'formulaVersion' => '1.0',
        'language' => 'en',
        'sentences' => $sentences,
        'complexWords' => $complexWords,
        'simplified' => $simplified,
        'unit' => 'grade level',
    ];
    if (! $simplified && $sentences === 0) {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'Sentence count must be positive',
            'normalizedPolysyllables' => null,
        ];
    }

    if ($simplified) {
        return $base + [
            'kind' => 'observed',
            'value' => 3.0 + sqrt($complexWords),
            'reason' => null,
            'normalizedPolysyllables' => (float) $complexWords,
        ];
    }

    $norm = $complexWords * 30.0 / $sentences;

    return $base + [
        'kind' => 'observed',
        'value' => 1.043 * sqrt($norm) + 3.1291,
        'reason' => null,
        'normalizedPolysyllables' => $norm,
    ];
}

/**
 * @return array<string, mixed>
 */
function smog_index(int $sentences, int $complex_words, bool $simplified = false): array
{
    return smogIndex($sentences, $complex_words, $simplified);
}

/**
 * Compute Matra Complexity Index: 100 * heavy / classified (roadmap eq.).
 *
 * @return array<string, mixed>
 */
function matraComplexityIndex(int $heavySyllables, int $classifiedSyllables, int $uncertainSyllables = 0): array
{
    validateReadabilityCounts($heavySyllables, $classifiedSyllables, $uncertainSyllables);
    if ($heavySyllables > $classifiedSyllables) {
        throw new InvalidArgumentException('heavySyllables cannot exceed classifiedSyllables');
    }

    $base = [
        'formula' => 'MCI',
        'formulaVersion' => '1.0',
        'heavySyllables' => $heavySyllables,
        'classifiedSyllables' => $classifiedSyllables,
        'uncertainSyllables' => $uncertainSyllables,
        'numerator' => $heavySyllables,
        'denominator' => $classifiedSyllables,
        'unit' => 'percentage',
    ];
    if ($classifiedSyllables === 0) {
        return $base + [
            'kind' => 'unavailable',
            'value' => null,
            'reason' => 'No classified syllables',
        ];
    }

    return $base + [
        'kind' => 'observed',
        'value' => 100.0 * $heavySyllables / $classifiedSyllables,
        'reason' => null,
    ];
}

/**
 * @return array<string, mixed>
 */
function matra_complexity_index(int $heavy_syllables, int $classified_syllables, int $uncertain_syllables = 0): array
{
    return matraComplexityIndex($heavy_syllables, $classified_syllables, $uncertain_syllables);
}

/**
 * Compute Sinha et al. (COLING 2012) Hindi readability RH1, RH2, AWL, PSW, JUK.
 *
 * @return array<string, mixed>
 */
function hindiReadabilityFromCounts(
    int $visualUnits,
    int $words,
    int $polysyllabicWords,
    int $conjunctBonds,
    int $sentences,
): array {
    validateReadabilityCounts($visualUnits, $words, $polysyllabicWords, $conjunctBonds, $sentences);
    if ($polysyllabicWords > $words) {
        throw new InvalidArgumentException('polysyllabicWords cannot exceed words');
    }

    $awl = $words > 0 ? (float) $visualUnits / $words : null;
    $juk = $sentences > 0 ? 50.0 * $conjunctBonds / $sentences : null;
    $rh1 = $awl !== null ? -2.34 + 2.14 * $awl + 0.01 * $polysyllabicWords : null;
    $rh2 = ($awl !== null && $juk !== null) ? 0.211 + 1.37 * $awl + 0.005 * $juk : null;

    return [
        'formula' => 'Sinha-2012-Hindi',
        'formulaVersion' => '1.0',
        'language' => 'hi',
        'calibratedWordRange' => [400, 1000],
        'rmse' => ['rh1' => 1.04, 'rh2' => 0.81],
        'shortTextWarning' => $words < 400 || $words > 1000,
        'visualUnits' => $visualUnits,
        'words' => $words,
        'polysyllabicWords' => $polysyllabicWords,
        'conjunctBonds' => $conjunctBonds,
        'sentences' => $sentences,
        'awl' => [
            'kind' => $awl !== null ? 'observed' : 'unavailable',
            'value' => $awl,
            'numerator' => $visualUnits,
            'denominator' => $words,
            'reason' => $awl !== null ? null : 'No words supplied',
        ],
        'psw' => ['kind' => 'observed', 'value' => $polysyllabicWords, 'unit' => 'words'],
        'juk' => [
            'kind' => $juk !== null ? 'observed' : 'unavailable',
            'value' => $juk,
            'numerator' => $conjunctBonds * 50,
            'denominator' => $sentences,
            'reason' => $juk !== null ? null : 'No sentences supplied',
        ],
        'rh1' => [
            'kind' => $rh1 !== null ? 'observed' : 'unavailable',
            'value' => $rh1,
            'reason' => $rh1 !== null ? null : 'No words supplied',
        ],
        'rh2' => [
            'kind' => $rh2 !== null ? 'observed' : 'unavailable',
            'value' => $rh2,
            'reason' => $rh2 !== null ? null : ($words > 0 ? 'No sentences supplied' : 'No words supplied'),
        ],
    ];
}

/**
 * @return array<string, mixed>
 */
function hindi_readability_from_counts(
    int $visual_units,
    int $words,
    int $polysyllabic_words,
    int $conjunct_bonds,
    int $sentences,
): array {
    return hindiReadabilityFromCounts($visual_units, $words, $polysyllabic_words, $conjunct_bonds, $sentences);
}

/**
 * @param list<array<string, mixed>> $aksUnits
 * @param list<array<string, mixed>> $sylList
 */
function polysyllabicWhitespaceWords(array $aksUnits, array $sylList): int
{
    $wordRanges = [];
    $curStart = null;
    $curEnd = 0;
    $hasAksara = false;
    foreach ($aksUnits as $u) {
        if ($u['category'] === 'whitespace') {
            if ($curStart !== null && $hasAksara) {
                $wordRanges[] = [$curStart, $curEnd];
            }
            $curStart = null;
            $hasAksara = false;
        } else {
            $curStart ??= $u['start'];
            $curEnd = $u['end'];
            if ($u['isAksara'] === true) {
                $hasAksara = true;
            }
        }
    }
    if ($curStart !== null && $hasAksara) {
        $wordRanges[] = [$curStart, $curEnd];
    }

    $classified = array_values(array_filter($sylList, static fn(array $s): bool => $s['classified'] === true));
    $count = 0;
    $sIdx = 0;
    $sylCount = count($classified);
    foreach ($wordRanges as [$wStart, $wEnd]) {
        while ($sIdx < $sylCount && $classified[$sIdx]['start'] < $wStart) {
            ++$sIdx;
        }
        $sylInWord = 0;
        $j = $sIdx;
        while ($j < $sylCount && $classified[$j]['start'] < $wEnd) {
            ++$sylInWord;
            ++$j;
        }
        $sIdx = $j;
        if ($sylInWord > 2) {
            ++$count;
        }
    }

    return $count;
}

/**
 * Compute structural readability metrics from original Brahmic text.
 *
 * @return array<string, mixed>
 */
function indicReadability(string $text, string $language = 'hindi'): array
{
    if (! in_array($language, ['sanskrit', 'hindi', 'gujarati', 'awadhi', 'braj', 'prakrit'], true)) {
        throw new InvalidArgumentException("Unsupported syllable language profile: $language");
    }

    $aks = inspectAksaras($text);
    if ($aks['status'] !== 'observed') {
        return [
            'original' => $text,
            'language' => $language,
            'kind' => 'unavailable',
            'reason' => 'Invalid Unicode scalar input',
        ];
    }

    $conj = inspectConjuncts($text);
    $syl = inspectSyllables($text, $language);
    $mat = inspectMatras($text, $language);
    $counts = inspectTextCounts($text);
    $mci = matraComplexityIndex($mat['guruCount'], $mat['classifiedSyllableCount'], $mat['uncertainSyllableCount']);
    $visualUnits = $aks['count'];
    $words = $conj['wordCount'];
    $sentences = $counts['sentenceCount'];
    $polysyllabic = polysyllabicWhitespaceWords($aks['units'], $syl['syllables']);
    $conjunctBonds = $conj['conjunctBondCount'];
    if ($language === 'hindi') {
        return [
            'original' => $text,
            'language' => $language,
            'kind' => 'observed',
            'mci' => $mci,
        ] + hindiReadabilityFromCounts($visualUnits, $words, $polysyllabic, $conjunctBonds, $sentences);
    }

    $awl = $words > 0 ? (float) $visualUnits / $words : null;
    $juk = $sentences > 0 ? 50.0 * $conjunctBonds / $sentences : null;
    $naReason = "Hindi readability coefficients are not validated for $language";

    return [
        'original' => $text,
        'language' => $language,
        'kind' => 'observed',
        'formula' => 'Indic-Structural-Unvalidated-RH',
        'formulaVersion' => '1.0',
        'visualUnits' => $visualUnits,
        'words' => $words,
        'polysyllabicWords' => $polysyllabic,
        'conjunctBonds' => $conjunctBonds,
        'sentences' => $sentences,
        'mci' => $mci,
        'awl' => [
            'kind' => $awl !== null ? 'observed' : 'unavailable',
            'value' => $awl,
            'numerator' => $visualUnits,
            'denominator' => $words,
            'reason' => $awl !== null ? null : 'No words supplied',
        ],
        'psw' => ['kind' => 'observed', 'value' => $polysyllabic, 'unit' => 'words'],
        'juk' => [
            'kind' => $juk !== null ? 'observed' : 'unavailable',
            'value' => $juk,
            'numerator' => $conjunctBonds * 50,
            'denominator' => $sentences,
            'reason' => $juk !== null ? null : 'No sentences supplied',
        ],
        'rh1' => ['kind' => 'N/A', 'value' => null, 'reason' => $naReason],
        'rh2' => ['kind' => 'N/A', 'value' => null, 'reason' => $naReason],
    ];
}

/**
 * @return array<string, mixed>
 */
function indic_readability(string $text, string $language = 'hindi'): array
{
    return indicReadability($text, $language);
}
