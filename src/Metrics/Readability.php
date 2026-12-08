<?php

declare(strict_types=1);

namespace Lipimala\Metrics;

use InvalidArgumentException;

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
