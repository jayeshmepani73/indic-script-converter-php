<?php

declare(strict_types=1);

namespace Lipimala\Metrics;

use InvalidArgumentException;

use function Lipimala\inspectAksaras;
use function Lipimala\inspectConjuncts;
use function Lipimala\inspectMatras;
use function Lipimala\inspectNormalizationLayers;
use function Lipimala\inspectSyllables;
use function Lipimala\inspectTextCounts;
use function Lipimala\inspectUnicodeScalars;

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
        return array_merge([
            'original' => $text,
            'language' => $language,
            'kind' => 'observed',
            'mci' => $mci,
        ], hindiReadabilityFromCounts($visualUnits, $words, $polysyllabic, $conjunctBonds, $sentences));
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

/**
 * @internal
 */
function isHrsWs(int $cp): bool
{
    static $ws = [0x09, 0x0A, 0x0B, 0x0C, 0x0D, 0x20, 0x85, 0xA0, 0x1680, 0x2028, 0x2029, 0x202F, 0x205F, 0x3000];

    return in_array($cp, $ws, true) || ($cp >= 0x2000 && $cp <= 0x200A);
}

/**
 * @internal
 */
function isHrsIndVowel(int $cp): bool
{
    return $cp >= 0x0904 && $cp <= 0x0914;
}

/**
 * @internal
 */
function isHrsConsonant(int $cp): bool
{
    return ($cp >= 0x0915 && $cp <= 0x0939) || ($cp >= 0x0958 && $cp <= 0x095F);
}

/**
 * @internal
 */
function isHrsMatra(int $cp): bool
{
    return ($cp >= 0x093E && $cp <= 0x094C) || $cp === 0x094E || $cp === 0x094F || ($cp >= 0x0955 && $cp <= 0x0957);
}

/**
 * @internal
 */
function hrsRoundHalfUp(float $value, float $factor): float
{
    $rounded = floor($value * $factor + 0.5) / $factor;

    return $rounded === 0.0 ? 0.0 : $rounded;
}

/**
 * Compute reconciled Hindi Readability Score (HRS), HGL, and HCI from Devanagari counts.
 *
 * @return array<string, mixed>
 */
function hindiHrsFromCounts(
    int $words,
    int $sentences,
    int $orthographicSyllables,
    int $conjunctBonds,
    int $totalMatras,
    int $longMatras,
): array {
    validateReadabilityCounts(
        $words,
        $sentences,
        $orthographicSyllables,
        $conjunctBonds,
        $totalMatras,
        $longMatras,
    );
    if ($longMatras > $totalMatras) {
        throw new InvalidArgumentException('Long matra count cannot exceed total matra count');
    }

    $sources = 'Chaudhary et al. (2026) IJCRM 5(3):702-705 (Zenodo 20522230) and '
        .'hindi-readability v0.3.0 executable formulas.py/script.py';
    $warning = 'Validated by original authors on a 49-sentence corpus (Pearson r=0.81, MAE=1.67 grades); '
        .'not independent proof of broad generalization; matraComplexity is long-vowel sign ratio, '
        .'distinct from heavy-syllable MCI';

    $base = [
        'formula' => 'Hindi-Readability-Score-HRS',
        'formulaVersion' => 'hindi-readability-v0.3.0',
        'language' => 'hi',
        'reconciledSources' => $sources,
        'calibrationWarning' => $warning,
        'words' => $words,
        'sentences' => $sentences,
        'orthographicSyllables' => $orthographicSyllables,
        'conjunctBonds' => $conjunctBonds,
        'totalMatras' => $totalMatras,
        'longMatras' => $longMatras,
        'matraComplexityZeroFallback' => $totalMatras === 0,
    ];

    $unavailableReason = null;
    if ($words === 0) {
        $unavailableReason = 'No words supplied';
    } elseif ($sentences === 0) {
        $unavailableReason = 'No sentences supplied';
    } elseif ($orthographicSyllables === 0) {
        $unavailableReason = 'No Devanagari syllable nuclei supplied';
    }

    if ($unavailableReason !== null) {
        $naSub = ['kind' => 'unavailable', 'value' => null, 'reason' => $unavailableReason];

        return $base + [
            'kind' => 'unavailable',
            'reason' => $unavailableReason,
            'avgSyllablesPerWord' => null,
            'avgWordsPerSentence' => null,
            'conjunctsPerWord' => null,
            'conjunctsPer100Words' => null,
            'matraComplexity' => null,
            'rawHrs' => null,
            'clippedToBounds' => null,
            'hrs' => $naSub,
            'hgl' => $naSub,
            'hci' => $naSub,
        ];
    }

    $asw = (float) ($orthographicSyllables / $words);
    $aws = (float) ($words / $sentences);
    $cpw = (float) ($conjunctBonds / $words);
    $cp100 = $conjunctBonds * 100.0 / $words;
    $mc = $totalMatras > 0 ? (float) ($longMatras / $totalMatras) : 0.0;
    $rawHrs = 206.0 - 60.0 * $asw - 1.8 * $aws - 70.0 * $cpw - 8.0 * $mc;
    $clipped = max(0.0, min(100.0, $rawHrs));
    $hrsVal = hrsRoundHalfUp($clipped, 100.0);
    $rawHgl = 10.083 - 0.1088 * $hrsVal;
    $grade = max(1, min(13, (int) ($rawHgl >= 0.0 ? floor($rawHgl + 0.5) : 1)));
    $rawHci = 0.4 * (min($asw, 5.0) / 5.0)
        + 0.2 * (min($aws, 30.0) / 30.0)
        + 0.25 * min($cpw, 1.0)
        + 0.15 * $mc;
    $hciVal = hrsRoundHalfUp($rawHci, 10000.0);

    return $base + [
        'kind' => 'observed',
        'reason' => null,
        'avgSyllablesPerWord' => $asw,
        'avgWordsPerSentence' => $aws,
        'conjunctsPerWord' => $cpw,
        'conjunctsPer100Words' => $cp100,
        'matraComplexity' => $mc,
        'rawHrs' => $rawHrs,
        'clippedToBounds' => $rawHrs < 0.0 || $rawHrs > 100.0,
        'hrs' => [
            'kind' => 'observed',
            'value' => $hrsVal,
            'rawValue' => $rawHrs,
            'unit' => 'ease score (0-100)',
            'reason' => null,
        ],
        'hgl' => [
            'kind' => 'observed',
            'value' => $grade,
            'rawValue' => $rawHgl,
            'unit' => 'CBSE grade (1-13)',
            'reason' => null,
        ],
        'hci' => [
            'kind' => 'observed',
            'value' => $hciVal,
            'rawValue' => $rawHci,
            'unit' => 'complexity index (0-1)',
            'reason' => null,
        ],
    ];
}

/**
 * @return array<string, mixed>
 */
function hindi_hrs_from_counts(
    int $words,
    int $sentences,
    int $orthographic_syllables,
    int $conjunct_bonds,
    int $total_matras,
    int $long_matras,
): array {
    return hindiHrsFromCounts(
        $words,
        $sentences,
        $orthographic_syllables,
        $conjunct_bonds,
        $total_matras,
        $long_matras,
    );
}

/**
 * Compute opt-in reconciled Hindi-only HRS, HGL, and HCI from Devanagari text.
 *
 * @return array<string, mixed>
 */
function hindiHrs(string $text, string $language = 'hindi'): array
{
    if (! in_array($language, ['sanskrit', 'hindi', 'gujarati', 'awadhi', 'braj', 'prakrit'], true)) {
        throw new InvalidArgumentException("Unsupported syllable language profile: $language");
    }

    $sources = 'Chaudhary et al. (2026) IJCRM 5(3):702-705 (Zenodo 20522230) and '
        .'hindi-readability v0.3.0 executable formulas.py/script.py';
    $warning = 'Validated by original authors on a 49-sentence corpus (Pearson r=0.81, MAE=1.67 grades); '
        .'not independent proof of broad generalization; matraComplexity is long-vowel sign ratio, '
        .'distinct from heavy-syllable MCI';

    if ($language !== 'hindi') {
        $naReason = "HRS is calibrated for Hindi Devanagari only and does not apply to $language";
        $naSub = ['kind' => 'N/A', 'value' => null, 'reason' => $naReason];

        return [
            'original' => $text,
            'profile' => $language,
            'normalization' => 'NFC',
            'kind' => 'N/A',
            'reason' => $naReason,
            'formula' => 'Hindi-Readability-Score-HRS',
            'formulaVersion' => 'hindi-readability-v0.3.0',
            'language' => 'hi',
            'reconciledSources' => $sources,
            'calibrationWarning' => $warning,
            'hrs' => $naSub,
            'hgl' => $naSub,
            'hci' => $naSub,
        ];
    }

    $layer = inspectNormalizationLayers($text, 'NFC');
    if ($layer['status'] !== 'observed') {
        $unavailReason = 'Invalid Unicode scalar input';
        $naSub = ['kind' => 'unavailable', 'value' => null, 'reason' => $unavailReason];

        return [
            'original' => $text,
            'profile' => $language,
            'normalization' => 'NFC',
            'kind' => 'unavailable',
            'reason' => $unavailReason,
            'formula' => 'Hindi-Readability-Score-HRS',
            'formulaVersion' => 'hindi-readability-v0.3.0',
            'language' => 'hi',
            'reconciledSources' => $sources,
            'calibrationWarning' => $warning,
            'hrs' => $naSub,
            'hgl' => $naSub,
            'hci' => $naSub,
        ];
    }

    $cps = inspectUnicodeScalars((string) $layer['normalized'])['scalars'] ?? [];
    $n = count($cps);
    $longMatraSet = [0x093E, 0x0940, 0x0942, 0x0947, 0x0948, 0x094B, 0x094C];
    $terminators = [0x0964, 0x0965, 0x2E, 0x21, 0x3F];
    $words = 0;
    $inWord = false;
    $sentences = 0;
    $inSentence = false;
    $orthSyl = 0;
    $conjuncts = 0;
    $totalMatras = 0;
    $longMatras = 0;

    for ($i = 0; $i < $n; ++$i) {
        $cp = $cps[$i];
        $ws = isHrsWs($cp);
        if ($ws) {
            $inWord = false;
        } elseif (! $inWord) {
            ++$words;
            $inWord = true;
        }

        if (in_array($cp, $terminators, true)) {
            if ($inSentence) {
                ++$sentences;
                $inSentence = false;
            }
        } elseif (! $ws) {
            $inSentence = true;
        }

        if (isHrsIndVowel($cp)) {
            ++$orthSyl;
        } elseif (isHrsConsonant($cp)) {
            if ($i + 1 >= $n || $cps[$i + 1] !== 0x094D) {
                ++$orthSyl;
            }
        } elseif (isHrsMatra($cp)) {
            ++$totalMatras;
            if (in_array($cp, $longMatraSet, true)) {
                ++$longMatras;
            }
        } elseif ($cp === 0x094D && $i + 1 < $n && isHrsConsonant($cps[$i + 1])) {
            ++$conjuncts;
        }
    }

    if ($inSentence) {
        ++$sentences;
    }

    return [
        'original' => $text,
        'profile' => $language,
        'normalization' => 'NFC',
    ] + hindiHrsFromCounts($words, $sentences, $orthSyl, $conjuncts, $totalMatras, $longMatras);
}

/**
 * @return array<string, mixed>
 */
function hindi_hrs(string $text, string $language = 'hindi'): array
{
    return hindiHrs($text, $language);
}
