<?php

declare(strict_types=1);

namespace Lipimala;

use InvalidArgumentException;

require_once __DIR__ . '/Unicode.php';
require_once __DIR__ . '/IndicData.php';
require_once __DIR__ . '/TextInspection.php';

/**
 * @return array{version: string, isc: list<array{int, int, string}>, scripts: list<array{int, int, string}>}
 */
function loadIndicProperties(): array
{
    static $properties = null;
    $properties ??= json_decode(INDIC_DATA, true, 512, JSON_THROW_ON_ERROR);

    return $properties;
}

/**
 * @param list<array{int, int, string}> $ranges
 */
function indicLookupRange(int $value, array $ranges): ?string
{
    $low = 0;
    $high = count($ranges);
    while ($low < $high) {
        $middle = intdiv($low + $high, 2);
        if ($ranges[$middle][0] <= $value) {
            $low = $middle + 1;
        } else {
            $high = $middle;
        }
    }

    return $low > 0 && $value <= $ranges[$low - 1][1] ? $ranges[$low - 1][2] : null;
}

function isIndicVariationOrCgj(int $cp): bool
{
    return $cp === 0x034F || ($cp >= 0xFE00 && $cp <= 0xFE0F) || ($cp >= 0xE0100 && $cp <= 0xE01EF);
}

function isIndicBlockScalar(int $cp): bool
{
    return ($cp >= 0x0900 && $cp <= 0x097F)
        || ($cp >= 0x0A80 && $cp <= 0x0AFF)
        || ($cp >= 0x1CD0 && $cp <= 0x1CFF)
        || ($cp >= 0xA830 && $cp <= 0xA839)
        || ($cp >= 0xA8E0 && $cp <= 0xA8FF)
        || ($cp >= 0x11B00 && $cp <= 0x11B5F);
}

function isIndicTailModifier(int $cp, ?string $iscCat, string $rawScript): bool
{
    return in_array($iscCat, ['Nukta', 'Bindu', 'Visarga', 'Cantillation_Mark', 'Gemination_Mark'], true)
        || $rawScript === 'Inherited'
        || isIndicVariationOrCgj($cp);
}

/**
 * @param list<string> $unitScripts
 */
function indicUnitScript(array $unitScripts): string
{
    foreach ($unitScripts as $sc) {
        if ($sc !== 'Inherited' && $sc !== 'Common') {
            return $sc;
        }
    }

    if ($unitScripts !== []) {
        foreach ($unitScripts as $sc) {
            if ($sc !== 'Inherited') {
                return 'Common';
            }
        }

        return 'Inherited';
    }

    return 'Common';
}

/**
 * @return array{kind: string, value: float|null, numerator: int, denominator: int, unit: string, reason: string|null}
 */
function indicRatioObj(int $numerator, int $denominator, string $unit, string $reason): array
{
    return [
        'kind' => $denominator > 0 ? 'observed' : 'unavailable',
        'value' => $denominator > 0 ? (float) $numerator / $denominator : null,
        'numerator' => $numerator,
        'denominator' => $denominator,
        'unit' => $unit,
        'reason' => $denominator > 0 ? null : $reason,
    ];
}

/**
 * Segment text into Devanagari/Gujarati orthographic aksaras (Unicode 18.0.0).
 *
 * @return array<string, mixed>
 */
function inspectAksaras(string $text): array
{
    $scalarRes = inspectUnicodeScalars($text);
    $scalars = $scalarRes['scalars'];
    if ($scalars === null) {
        return [
            'original' => $text,
            'status' => 'unavailable',
            'policy' => 'unicode-18.0-orthographic-aksara',
            'unicodeVersion' => '18.0.0',
            'count' => null,
            'unitCount' => null,
            'boundaries' => null,
            'aksaras' => null,
            'units' => null,
        ];
    }

    $whitespaceScalars = [
        0x0009, 0x000A, 0x000B, 0x000C, 0x000D, 0x0020, 0x0085, 0x00A0, 0x1680,
        0x2000, 0x2001, 0x2002, 0x2003, 0x2004, 0x2005, 0x2006, 0x2007, 0x2008, 0x2009, 0x200A,
        0x2028, 0x2029, 0x202F, 0x205F, 0x3000,
    ];
    $indicPunct = [
        0x0964, 0x0965, 0x0970, 0x0971, 0x0AF0, 0x0AF1, 0x1CD3,
        0x1CE9, 0x1CEA, 0x1CEB, 0x1CEC, 0x1CEE, 0x1CEF, 0x1CF0, 0x1CF1,
        0xA8F4, 0xA8F5, 0xA8F6, 0xA8F7, 0xA8F8, 0xA8F9, 0xA8FA, 0xA8FB, 0xA8FC,
        0x11B00, 0x11B01, 0x11B02, 0x11B03, 0x11B04, 0x11B05, 0x11B06, 0x11B07, 0x11B08, 0x11B09,
    ];
    $omScalars = [0x0950, 0x0AD0, 0xA8FD];

    $props = loadIndicProperties();
    $iscRanges = $props['isc'];
    $scriptRanges = $props['scripts'];
    $n = count($scalars);
    $isc = [];
    $rawScripts = [];
    $chars = [];
    foreach ($scalars as $cp) {
        $isc[] = indicLookupRange($cp, $iscRanges);
        $rawScripts[] = indicLookupRange($cp, $scriptRanges) ?? 'Other';
        $chars[] = Unicode::chr($cp);
    }

    $gBounds = graphemeBoundaries($scalars);
    $graphemeEnd = array_fill(0, $n, 0);
    $gCount = count($gBounds) - 1;
    for ($k = 0; $k < $gCount; ++$k) {
        $s = $gBounds[$k];
        $e = $gBounds[$k + 1];
        for ($pos = $s; $pos < $e; ++$pos) {
            $graphemeEnd[$pos] = $e;
        }
    }

    $units = [];
    $boundaries = [0];
    $i = 0;
    while ($i < $n) {
        $cp = $scalars[$i];
        $cat = $isc[$i];
        if ($cat === 'Consonant' || $cat === 'Consonant_With_Stacker') {
            $start = $i;
            ++$i;
            $viramaBonds = 0;
            $stackerBonds = 0;
            $terminalVirama = false;
            $zwnjBroken = false;
            while (true) {
                while ($i < $n && ($isc[$i] === 'Nukta' || isIndicVariationOrCgj($scalars[$i]))) {
                    ++$i;
                }

                if ($i < $n && $isc[$i] === 'Virama') {
                    $j = $i + 1;
                    if ($j < $n && $scalars[$j] === 0x200C) {
                        $i = $j + 1;
                        if ($i < $n && ($isc[$i] === 'Consonant' || $isc[$i] === 'Consonant_With_Stacker')) {
                            $zwnjBroken = true;
                        }

                        $terminalVirama = true;
                        break;
                    }

                    if ($j < $n && $scalars[$j] === 0x200D) {
                        ++$j;
                    }

                    if ($j < $n && ($isc[$j] === 'Consonant' || $isc[$j] === 'Consonant_With_Stacker')) {
                        ++$viramaBonds;
                        $i = $j + 1;
                        continue;
                    }

                    ++$i;
                    if ($i < $n && $scalars[$i] === 0x200D) {
                        ++$i;
                    }

                    $terminalVirama = true;
                    break;
                }

                if ($isc[$i - 1] === 'Consonant_With_Stacker' && $i < $n && ($isc[$i] === 'Consonant' || $isc[$i] === 'Consonant_With_Stacker')) {
                    ++$stackerBonds;
                    ++$i;
                    continue;
                }

                break;
            }

            if (! $terminalVirama) {
                while ($i < $n && ($isc[$i] === 'Vowel_Dependent' || $isc[$i] === 'Nukta' || isIndicVariationOrCgj($scalars[$i]))) {
                    ++$i;
                }
            }

            while ($i < $n && isIndicTailModifier($scalars[$i], $isc[$i], $rawScripts[$i])) {
                ++$i;
            }

            $units[] = [
                'text' => implode('', array_slice($chars, $start, $i - $start)),
                'start' => $start,
                'end' => $i,
                'script' => indicUnitScript(array_slice($rawScripts, $start, $i - $start)),
                'category' => 'aksara',
                'isAksara' => true,
                'conjunctBonds' => $viramaBonds + $stackerBonds,
                'viramaBonds' => $viramaBonds,
                'hasTerminalVirama' => $terminalVirama,
                'zwnjBrokenVirama' => $zwnjBroken,
            ];
            $boundaries[] = $i;
            continue;
        }

        if ($cat === 'Vowel_Independent' || in_array($cp, $omScalars, true)) {
            $start = $i;
            $unitCat = in_array($cp, $omScalars, true) ? 'om' : 'aksara';
            ++$i;
            while ($i < $n && isIndicTailModifier($scalars[$i], $isc[$i], $rawScripts[$i])) {
                ++$i;
            }

            $units[] = [
                'text' => implode('', array_slice($chars, $start, $i - $start)),
                'start' => $start,
                'end' => $i,
                'script' => indicUnitScript(array_slice($rawScripts, $start, $i - $start)),
                'category' => $unitCat,
                'isAksara' => true,
                'conjunctBonds' => 0,
                'viramaBonds' => 0,
                'hasTerminalVirama' => false,
                'zwnjBrokenVirama' => false,
            ];
            $boundaries[] = $i;
            continue;
        }

        if (isIndicBlockScalar($cp)) {
            $start = $i;
            ++$i;
            while ($i < $n && ($rawScripts[$i] === 'Inherited' || isIndicVariationOrCgj($scalars[$i]))) {
                ++$i;
            }

            $unitCat = 'other';
            if ($cat === 'Consonant_Dead' || $cat === 'Consonant_Placeholder') {
                $unitCat = 'vedic-sign';
            } elseif ($cat === 'Avagraha') {
                $unitCat = 'avagraha';
            } elseif ($cat === 'Number' || ($cp >= 0xA830 && $cp <= 0xA839)) {
                $unitCat = 'number';
            } elseif (in_array($cp, $indicPunct, true)) {
                $unitCat = 'punctuation';
            }

            $units[] = [
                'text' => implode('', array_slice($chars, $start, $i - $start)),
                'start' => $start,
                'end' => $i,
                'script' => indicUnitScript(array_slice($rawScripts, $start, $i - $start)),
                'category' => $unitCat,
                'isAksara' => false,
                'conjunctBonds' => 0,
                'viramaBonds' => 0,
                'hasTerminalVirama' => false,
                'zwnjBrokenVirama' => false,
            ];
            $boundaries[] = $i;
            continue;
        }

        $start = $i;
        $i = $graphemeEnd[$start];
        $isWs = true;
        for ($pos = $start; $pos < $i; ++$pos) {
            if (! in_array($scalars[$pos], $whitespaceScalars, true)) {
                $isWs = false;
                break;
            }
        }

        $units[] = [
            'text' => implode('', array_slice($chars, $start, $i - $start)),
            'start' => $start,
            'end' => $i,
            'script' => indicUnitScript(array_slice($rawScripts, $start, $i - $start)),
            'category' => $isWs ? 'whitespace' : 'other',
            'isAksara' => false,
            'conjunctBonds' => 0,
            'viramaBonds' => 0,
            'hasTerminalVirama' => false,
            'zwnjBrokenVirama' => false,
        ];
        $boundaries[] = $i;
    }

    $aksaras = [];
    foreach ($units as $u) {
        if ($u['isAksara']) {
            $aksaras[] = $u['text'];
        }
    }

    return [
        'original' => $text,
        'status' => 'observed',
        'policy' => 'unicode-18.0-orthographic-aksara',
        'unicodeVersion' => '18.0.0',
        'count' => count($aksaras),
        'unitCount' => count($units),
        'boundaries' => $boundaries,
        'aksaras' => $aksaras,
        'units' => $units,
    ];
}

/**
 * @return array<string, mixed>
 */
function inspect_aksaras(string $text): array
{
    return inspectAksaras($text);
}

/**
 * Report raw virama counts separately from conjunct bonds and clusters.
 *
 * @return array<string, mixed>
 */
function inspectConjuncts(string $text): array
{
    $aksaraRes = inspectAksaras($text);
    if ($aksaraRes['status'] !== 'observed') {
        return [
            'original' => $text,
            'status' => 'unavailable',
            'policy' => 'unicode-18.0-virama-conjunct-analysis',
            'formulaVersion' => '1.0',
            'wordBoundaryPolicy' => 'whitespace-delimited-aksara-tokens',
            'rawViramaCount' => null,
            'conjunctBondCount' => null,
            'conjunctClusterCount' => null,
            'terminalViramaCount' => null,
            'zwnjBrokenViramaCount' => null,
            'malformedViramaCount' => null,
            'zwjCount' => null,
            'zwnjCount' => null,
            'aksaraCount' => null,
            'wordCount' => null,
            'whitespaceTokenCount' => null,
            'conjunctBondsPerWord' => null,
            'conjunctBondsPer100Words' => null,
            'conjunctClustersPerAksara' => null,
            'rawViramasPerAksara' => null,
        ];
    }

    $scalars = inspectUnicodeScalars($text)['scalars'];
    $rawVirama = 0;
    $zwjCount = 0;
    $zwnjCount = 0;
    foreach ($scalars ?? [] as $cp) {
        if ($cp === 0x094D || $cp === 0x0ACD) {
            ++$rawVirama;
        } elseif ($cp === 0x200D) {
            ++$zwjCount;
        } elseif ($cp === 0x200C) {
            ++$zwnjCount;
        }
    }

    $units = $aksaraRes['units'];
    $viramaBonds = 0;
    $conjunctBonds = 0;
    $conjunctClusters = 0;
    $terminalViramas = 0;
    $zwnjBroken = 0;
    foreach ($units as $u) {
        $viramaBonds += $u['viramaBonds'];
        $conjunctBonds += $u['conjunctBonds'];
        if ($u['conjunctBonds'] > 0) {
            ++$conjunctClusters;
        }

        if ($u['hasTerminalVirama']) {
            ++$terminalViramas;
        }

        if ($u['zwnjBrokenVirama']) {
            ++$zwnjBroken;
        }
    }

    $malformedViramas = $rawVirama - $viramaBonds - $terminalViramas;

    $whitespaceTokens = 0;
    $indicWords = 0;
    $inToken = false;
    $tokenHasAksara = false;
    foreach ($units as $u) {
        if ($u['category'] === 'whitespace') {
            if ($inToken) {
                ++$whitespaceTokens;
                if ($tokenHasAksara) {
                    ++$indicWords;
                }

                $inToken = false;
                $tokenHasAksara = false;
            }
        } else {
            $inToken = true;
            if ($u['isAksara']) {
                $tokenHasAksara = true;
            }
        }
    }

    if ($inToken) {
        ++$whitespaceTokens;
        if ($tokenHasAksara) {
            ++$indicWords;
        }
    }

    $aksaraCount = $aksaraRes['count'];
    $per100 = indicRatioObj($conjunctBonds, $indicWords, 'conjunct-bonds-per-100-words', 'No Indic words supplied');
    if ($per100['kind'] === 'observed' && $per100['value'] !== null) {
        $per100['value'] *= 100.0;
    }

    return [
        'original' => $text,
        'status' => 'observed',
        'policy' => 'unicode-18.0-virama-conjunct-analysis',
        'formulaVersion' => '1.0',
        'wordBoundaryPolicy' => 'whitespace-delimited-aksara-tokens',
        'rawViramaCount' => $rawVirama,
        'conjunctBondCount' => $conjunctBonds,
        'conjunctClusterCount' => $conjunctClusters,
        'terminalViramaCount' => $terminalViramas,
        'zwnjBrokenViramaCount' => $zwnjBroken,
        'malformedViramaCount' => $malformedViramas,
        'zwjCount' => $zwjCount,
        'zwnjCount' => $zwnjCount,
        'aksaraCount' => $aksaraCount,
        'wordCount' => $indicWords,
        'whitespaceTokenCount' => $whitespaceTokens,
        'conjunctBondsPerWord' => indicRatioObj($conjunctBonds, $indicWords, 'conjunct-bonds-per-word', 'No Indic words supplied'),
        'conjunctBondsPer100Words' => $per100,
        'conjunctClustersPerAksara' => indicRatioObj($conjunctClusters, $aksaraCount, 'conjunct-clusters-per-aksara', 'No aksaras supplied'),
        'rawViramasPerAksara' => indicRatioObj($rawVirama, $aksaraCount, 'raw-viramas-per-aksara', 'No aksaras supplied'),
    ];
}

/**
 * @return array<string, mixed>
 */
function inspect_conjuncts(string $text): array
{
    return inspectConjuncts($text);
}

/**
 * Segment text into Unicode 18.0.0 Script runs without inferring language.
 *
 * @return array<string, mixed>
 */
function inspectScriptSpans(string $text): array
{
    $scalarRes = inspectUnicodeScalars($text);
    $scalars = $scalarRes['scalars'];
    if ($scalars === null) {
        return [
            'original' => $text,
            'status' => 'unavailable',
            'unicodeVersion' => '18.0.0',
            'spans' => null,
            'spanCount' => null,
            'scriptedSpanCount' => null,
            'scriptTransitions' => null,
            'scriptTransitionRate' => null,
            'note' => 'Script spans identify Unicode Script properties only, not language or dialect',
        ];
    }

    $scriptRanges = loadIndicProperties()['scripts'];
    $resolved = [];
    $chars = [];
    $lastExplicit = null;
    foreach ($scalars as $cp) {
        $chars[] = Unicode::chr($cp);
        $sc = indicLookupRange($cp, $scriptRanges) ?? 'Other';
        if ($sc === 'Inherited') {
            $resolved[] = $lastExplicit ?? 'Inherited';
        } else {
            $resolved[] = $sc;
            if ($sc !== 'Common') {
                $lastExplicit = $sc;
            }
        }
    }

    $spans = [];
    $i = 0;
    $n = count($scalars);
    while ($i < $n) {
        $start = $i;
        $sc = $resolved[$i];
        ++$i;
        while ($i < $n && $resolved[$i] === $sc) {
            ++$i;
        }

        $spans[] = [
            'text' => implode('', array_slice($chars, $start, $i - $start)),
            'start' => $start,
            'end' => $i,
            'script' => $sc,
        ];
    }

    $scriptedNames = ['Devanagari', 'Gujarati', 'Latin', 'Other'];
    $scripted = [];
    foreach ($spans as $s) {
        if (in_array($s['script'], $scriptedNames, true)) {
            $scripted[] = $s;
        }
    }

    $transitions = 0;
    $scriptedCount = count($scripted);
    for ($idx = 1; $idx < $scriptedCount; ++$idx) {
        if ($scripted[$idx]['script'] !== $scripted[$idx - 1]['script']) {
            ++$transitions;
        }
    }

    $pairCount = max(0, $scriptedCount - 1);

    return [
        'original' => $text,
        'status' => 'observed',
        'unicodeVersion' => '18.0.0',
        'spans' => $spans,
        'spanCount' => count($spans),
        'scriptedSpanCount' => $scriptedCount,
        'scriptTransitions' => $transitions,
        'scriptTransitionRate' => indicRatioObj(
            $transitions,
            $pairCount,
            'transition-per-adjacent-scripted-span',
            'Fewer than two scripted spans',
        ),
        'note' => 'Script spans identify Unicode Script properties only, not language or dialect',
    ];
}

/**
 * @return array<string, mixed>
 */
function inspect_script_spans(string $text): array
{
    return inspectScriptSpans($text);
}

/**
 * Rule-based non-neural candidate identification over declared Latin transliteration schemes.
 *
 * @return array<string, mixed>
 */
function detectLatinSchemes(string $text): array
{
    $scalarRes = inspectUnicodeScalars($text);
    if ($scalarRes['scalars'] === null) {
        return [
            'original' => $text,
            'kind' => 'unavailable',
            'reason' => 'Invalid Unicode scalar input',
            'ambiguous' => null,
            'bestCandidate' => null,
            'compatibleSchemes' => [],
            'eliminatedSchemes' => [],
            'evidence' => [],
        ];
    }

    $commonNeutral = array_flip(Unicode::split(
        " \t\n\r0123456789.,;:!?\"'()[]{}-–—/\\@#&*+=<>|`“”‘’′।"
        . '॥॰०१२३४५६७८९૦૧૨૩૪૫૬૭૮૯',
    ));
    $strictIast = array_flip(Unicode::split(
        'abcdeghijklmnoprstuvyāīūṛṝḷḹṃḥṅñṭḍṇśṣ'
        . 'ABCDEGHIJKLMNOPRSTUVYĀĪŪṚṜḶḸṂḤṄÑṬḌṆŚṢ',
    ));
    $iso15919 = array_flip(Unicode::split(
        'abcdefghijklmnopqrstuvwxyzāīūēōêôṛṝḷḹḻṁṃḥṅñṭḍṇśṣẏġṙṉẖḫḵẓṯḏṟ'
        . 'ABCDEFGHIJKLMNOPQRSTUVWXYZĀĪŪĒŌÊÔṚṜḶḸḺṀṂḤṄÑṬḌṆŚṢẎĠṘṈḪḴẒṮḎṞ'
        . "\u{0304}\u{0325}\u{0331}",
    ));
    $extendedIndic = $iso15919 + array_flip(Unicode::split(
        'ĕŏæăǎžẑɗɓɠʄʔ'
        . 'ĔŎÆĂǍŽẐƊƁƓ' . "\u{0193}"
        . "\u{0300}\u{0301}\u{0302}\u{0307}\u{030f}\u{0310}\u{0323}\u{0324}",
    ));
    $asciiLetters = array_flip(str_split('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ'));
    $hkUpperTriggers = array_flip(str_split('AIURTDNSMHGJ'));

    $nfc = Unicode::nfc($text);
    $scriptSpans = inspectScriptSpans($nfc)['spans'] ?? [];
    $latinChars = [];
    $nonNeutralNonLatin = [];
    $spanCount = count($scriptSpans);
    for ($idx = 0; $idx < $spanCount; ++$idx) {
        $span = $scriptSpans[$idx];
        $sc = $span['script'];
        $spanChars = Unicode::split($span['text']);
        if ($sc === 'Latin') {
            foreach ($spanChars as $ch) {
                if (! isset($commonNeutral[$ch])) {
                    $latinChars[] = $ch;
                }
            }
        } elseif ($sc === 'Common') {
            $prevLat = $idx > 0 && $scriptSpans[$idx - 1]['script'] === 'Latin';
            $nextLat = $idx + 1 < $spanCount && $scriptSpans[$idx + 1]['script'] === 'Latin';
            foreach ($spanChars as $ch) {
                if (($ch === '~' || $ch === '^') && ($prevLat || $nextLat)) {
                    $latinChars[] = $ch;
                } elseif (! isset($commonNeutral[$ch])) {
                    $nonNeutralNonLatin[] = $ch;
                }
            }
        } else {
            foreach ($spanChars as $ch) {
                if (! isset($commonNeutral[$ch])) {
                    $nonNeutralNonLatin[] = $ch;
                }
            }
        }
    }

    if ($latinChars === []) {
        return [
            'original' => $text,
            'kind' => 'unavailable',
            'reason' => 'No Latin script characters supplied',
            'ambiguous' => null,
            'bestCandidate' => null,
            'compatibleSchemes' => [],
            'eliminatedSchemes' => [],
            'evidence' => [],
        ];
    }

    $eliminated = [];
    $evidence = [];
    $checkRepertoire = static function (string $scheme, array $allowed, bool $allowTildeCaret = false) use ($latinChars, &$eliminated): void {
        $bad = [];
        foreach ($latinChars as $ch) {
            if (isset($allowed[$ch])) {
                continue;
            }

            if ($allowTildeCaret && ($ch === '~' || $ch === '^')) {
                continue;
            }

            if (! in_array($ch, $bad, true)) {
                $bad[] = $ch;
            }
        }

        if ($bad !== []) {
            $eliminated[$scheme] = ['Unsupported character(s): ' . implode(' ', $bad)];
        }
    };

    $checkRepertoire('strictIast', $strictIast);
    $checkRepertoire('iso15919Core', $iso15919);
    $checkRepertoire('extendedIndic', $extendedIndic);
    $checkRepertoire('harvardKyoto', $asciiLetters);
    $checkRepertoire('itrans', $asciiLetters, true);
    $checkRepertoire('plainAscii', $asciiLetters);

    $chars = Unicode::split($nfc);
    $charCount = count($chars);
    for ($idx = 1; $idx < $charCount; ++$idx) {
        if ($chars[$idx - 1] >= 'a' && $chars[$idx - 1] <= 'z' && isset($hkUpperTriggers[$chars[$idx]])) {
            $evidence[] = 'mid-word uppercase ' . $chars[$idx - 1] . $chars[$idx];
            foreach (['strictIast', 'iso15919Core', 'extendedIndic', 'plainAscii'] as $nonHk) {
                $eliminated[$nonHk] ??= [];
                $eliminated[$nonHk][] = 'Mid-word Indic case marker: ' . $chars[$idx - 1] . $chars[$idx];
            }

            break;
        }
    }

    $hasNonAscii = false;
    $hasTildeCaret = false;
    foreach ($latinChars as $ch) {
        if (Unicode::ord($ch) > 127) {
            $hasNonAscii = true;
        }

        if ($ch === '~' || $ch === '^') {
            $hasTildeCaret = true;
        }
    }

    if ($hasNonAscii) {
        $evidence[] = 'non-ASCII Latin diacritics present';
    }

    if ($hasTildeCaret) {
        $evidence[] = 'ITRANS tilde/caret marker present';
    }

    if ($nonNeutralNonLatin !== []) {
        $evidence[] = 'mixed non-Latin characters skipped: ' . count($nonNeutralNonLatin);
    }

    $allSchemes = ['strictIast', 'iso15919Core', 'extendedIndic', 'harvardKyoto', 'itrans', 'plainAscii'];
    $compatible = [];
    foreach ($allSchemes as $s) {
        if (! isset($eliminated[$s])) {
            $compatible[] = $s;
        }
    }

    if ($compatible === []) {
        return [
            'original' => $text,
            'kind' => 'unavailable',
            'reason' => 'No declared Latin transliteration scheme matches all characters',
            'ambiguous' => false,
            'bestCandidate' => null,
            'compatibleSchemes' => [],
            'eliminatedSchemes' => $eliminated,
            'evidence' => $evidence,
        ];
    }

    if (count($compatible) === 1) {
        return [
            'original' => $text,
            'kind' => 'observed',
            'reason' => null,
            'ambiguous' => false,
            'bestCandidate' => $compatible[0],
            'compatibleSchemes' => $compatible,
            'eliminatedSchemes' => $eliminated,
            'evidence' => $evidence,
        ];
    }

    return [
        'original' => $text,
        'kind' => 'uncertain',
        'reason' => 'Multiple declared Latin schemes are compatible with the input characters',
        'ambiguous' => true,
        'bestCandidate' => null,
        'compatibleSchemes' => $compatible,
        'eliminatedSchemes' => $eliminated,
        'evidence' => $evidence,
    ];
}

/**
 * @return array<string, mixed>
 */
function detect_latin_schemes(string $text): array
{
    return detectLatinSchemes($text);
}

/**
 * @param array<string, mixed> $unit
 *
 * @return array<string, mixed>
 */
function analyzeAksaraPhonology(array $unit): array
{
    $longIndependent = [
        0x0906, 0x0908, 0x090A, 0x0960, 0x0961, 0x090D, 0x090F, 0x0910, 0x0911, 0x0913, 0x0914,
        0x0972, 0x0973, 0x0974, 0x0975, 0x0976, 0x0977,
        0x0A86, 0x0A88, 0x0A8A, 0x0AE0, 0x0AE1, 0x0A8D, 0x0A8F, 0x0A90, 0x0A91, 0x0A93, 0x0A94,
    ];
    $shortDependent = [
        0x093A, 0x093F, 0x0941, 0x0943, 0x0946, 0x094A, 0x094F, 0x0956, 0x0962,
        0x0ABF, 0x0AC1, 0x0AC3, 0x0AE2,
    ];
    $longDependent = [
        0x093B, 0x093E, 0x0940, 0x0942, 0x0944, 0x0945, 0x0947, 0x0948, 0x0949, 0x094B, 0x094C,
        0x094E, 0x0955, 0x0957, 0x0963,
        0x0ABE, 0x0AC0, 0x0AC2, 0x0AC4, 0x0AC5, 0x0AC7, 0x0AC8, 0x0AC9, 0x0ACB, 0x0ACC, 0x0AE3,
        0xA8FE, 0xA8FF,
    ];
    $unverifiedVowels = [
        0x0904, 0x090D, 0x090E, 0x0911, 0x0912, 0x093A, 0x093B, 0x0945, 0x0946, 0x0949, 0x094A, 0x094E,
        0x094F, 0x0955, 0x0956, 0x0957, 0x0972, 0x0973, 0x0974, 0x0975, 0x0976, 0x0977, 0x0A8D, 0x0A91,
        0x0AC5, 0x0AC9, 0x0AFC, 0xA8FE, 0xA8FF,
    ];
    $cps = Unicode::codePoints($unit['text']);
    $hasAnusvara = false;
    $hasVisarga = false;
    $hasCandrabindu = false;
    $hasSukun = false;
    $unverifiedVowel = false;
    $hasLongDep = false;
    $hasShortDep = false;
    foreach ($cps as $cp) {
        if ($cp === 0x0902 || $cp === 0x0A82) {
            $hasAnusvara = true;
        } elseif ($cp === 0x0903 || $cp === 0x0A83) {
            $hasVisarga = true;
        } elseif (in_array($cp, [0x0900, 0x0901, 0x0A81], true)) {
            $hasCandrabindu = true;
        } elseif ($cp === 0x0AFA) {
            $hasSukun = true;
        }

        if (in_array($cp, $unverifiedVowels, true)) {
            $unverifiedVowel = true;
        }

        if (in_array($cp, $longDependent, true)) {
            $hasLongDep = true;
        } elseif (in_array($cp, $shortDependent, true)) {
            $hasShortDep = true;
        }
    }

    $iscRanges = loadIndicProperties()['isc'];
    $hasExplicitVowel = false;
    $baseWeight = 1;
    if ($unit['category'] === 'om') {
        $hasExplicitVowel = true;
        $baseWeight = 2;
    } elseif ($cps !== [] && in_array($cps[0], $longIndependent, true)) {
        $hasExplicitVowel = true;
        $baseWeight = 2;
    } elseif ($hasLongDep) {
        $hasExplicitVowel = true;
        $baseWeight = 2;
    } elseif ($hasShortDep || ($cps !== [] && indicLookupRange($cps[0], $iscRanges) === 'Vowel_Independent')) {
        $hasExplicitVowel = true;
        $baseWeight = 1;
    }

    $hasTerm = $unit['hasTerminalVirama'];
    $inherentVowel = ! $hasTerm && ! $hasSukun && ! $hasExplicitVowel && $unit['category'] === 'aksara';

    return [
        'hasAnusvara' => $hasAnusvara,
        'hasVisarga' => $hasVisarga,
        'hasCandrabindu' => $hasCandrabindu,
        'hasSukun' => $hasSukun,
        'hasExplicitVowel' => $hasExplicitVowel,
        'unverifiedVowel' => $unverifiedVowel,
        'inherentVowel' => $inherentVowel,
        'baseVowelWeight' => ($hasTerm || $hasSukun) ? 0 : $baseWeight,
    ];
}

/**
 * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>, 2: list<list<array<string, mixed>>>}
 */
function computeSyllablesAndMatras(
    string $text,
    string $language = 'sanskrit',
    bool $anusvaraAddsWeight = true,
    string $schwaPolicy = 'language',
): array {
    $allowed = ['sanskrit', 'hindi', 'gujarati', 'awadhi', 'braj', 'prakrit'];
    if (! in_array($language, $allowed, true)) {
        throw new InvalidArgumentException("Unsupported syllable language profile: $language");
    }

    $pol = strtolower($schwaPolicy);
    if (! in_array($pol, ['language', 'final', 'none'], true)) {
        throw new InvalidArgumentException("Unsupported schwa policy: $schwaPolicy");
    }

    $aksRes = inspectAksaras($text);
    if ($aksRes['status'] !== 'observed') {
        return [$aksRes, [], []];
    }

    $words = [];
    $curWord = [];
    foreach ($aksRes['units'] as $u) {
        if ($u['isAksara']) {
            $curWord[] = $u;
        } elseif ($curWord !== []) {
            $words[] = $curWord;
            $curWord = [];
        }
    }

    if ($curWord !== []) {
        $words[] = $curWord;
    }

    $syllables = [];
    $wordSyllables = [];
    $delFinal = $pol === 'final' || ($pol === 'language' && in_array($language, ['hindi', 'gujarati'], true));
    $delMedial = $pol === 'language' && in_array($language, ['hindi', 'gujarati'], true);
    foreach ($words as $wUnits) {
        $meta = [];
        foreach ($wUnits as $u) {
            $meta[] = analyzeAksaraPhonology($u);
        }

        $m = count($wUnits);
        $deleted = array_fill(0, $m, false);
        if ($delFinal && $m >= 2) {
            $lastM = $meta[$m - 1];
            if ($lastM['inherentVowel'] && $wUnits[$m - 1]['conjunctBonds'] === 0 && ! $lastM['hasAnusvara'] && ! $lastM['hasVisarga'] && ! $lastM['hasCandrabindu']) {
                $deleted[$m - 1] = true;
            }
        }

        if ($delMedial && $m >= 3) {
            for ($idx = 1; $idx < $m - 1; ++$idx) {
                $curM = $meta[$idx];
                $prevM = $meta[$idx - 1];
                $nextM = $meta[$idx + 1];
                if ($curM['inherentVowel'] && $wUnits[$idx]['conjunctBonds'] === 0 && ! $curM['hasAnusvara'] && ! $curM['hasVisarga'] && ! $curM['hasCandrabindu'] && ! $deleted[$idx - 1] && $prevM['baseVowelWeight'] > 0 && $nextM['hasExplicitVowel'] && ! $deleted[$idx + 1]) {
                    $deleted[$idx] = true;
                }
            }
        }

        $wSyls = [];
        for ($idx = 0; $idx < $m; ++$idx) {
            $u = $wUnits[$idx];
            $curM = $meta[$idx];
            $isDead = $u['hasTerminalVirama'] || $curM['hasSukun'] || $deleted[$idx];
            if ($isDead) {
                $sylCount = count($wSyls);
                if ($sylCount > 0) {
                    $lastIdx = $sylCount - 1;
                    $wSyls[$lastIdx]['text'] .= $u['text'];
                    $wSyls[$lastIdx]['end'] = $u['end'];
                    $wSyls[$lastIdx]['closedByCoda'] = true;
                    if ($wSyls[$lastIdx]['classified']) {
                        $wSyls[$lastIdx]['closureWeight'] = 1;
                        $mat = min(2, $wSyls[$lastIdx]['vowelWeight'] + 1);
                        $wSyls[$lastIdx]['matra'] = $mat;
                        $wSyls[$lastIdx]['weight'] = $mat === 2 ? 'G' : 'L';
                    }
                } else {
                    $wSyls[] = [
                        'text' => $u['text'],
                        'start' => $u['start'],
                        'end' => $u['end'],
                        'script' => $u['script'],
                        'classified' => false,
                        'vowelWeight' => null,
                        'closureWeight' => null,
                        'matra' => null,
                        'weight' => null,
                        'closedByCoda' => true,
                    ];
                }

                continue;
            }

            $vW = $curM['baseVowelWeight'];
            $cW = 0;
            if ($curM['hasVisarga'] || ($anusvaraAddsWeight && $curM['hasAnusvara'])) {
                $cW = 1;
            } elseif ($idx + 1 < $m && $wUnits[$idx + 1]['conjunctBonds'] > 0) {
                $cW = 1;
            }

            if ($curM['unverifiedVowel']) {
                $wSyls[] = [
                    'text' => $u['text'],
                    'start' => $u['start'],
                    'end' => $u['end'],
                    'script' => $u['script'],
                    'classified' => false,
                    'vowelWeight' => null,
                    'closureWeight' => null,
                    'matra' => null,
                    'weight' => null,
                    'closedByCoda' => $cW > 0,
                ];

                continue;
            }

            $matra = min(2, $vW + $cW);
            $wSyls[] = [
                'text' => $u['text'],
                'start' => $u['start'],
                'end' => $u['end'],
                'script' => $u['script'],
                'classified' => true,
                'vowelWeight' => $vW,
                'closureWeight' => $cW,
                'matra' => $matra,
                'weight' => $matra === 2 ? 'G' : 'L',
                'closedByCoda' => $cW > 0,
            ];
        }

        $wordSyllables[] = $wSyls;
        foreach ($wSyls as $s) {
            $syllables[] = $s;
        }
    }

    return [$aksRes, $syllables, $wordSyllables];
}

/**
 * Segment Indic words into spoken/phonological syllables under a declared profile.
 *
 * @return array<string, mixed>
 */
function inspectSyllables(string $text, string $language = 'sanskrit', string $schwaPolicy = 'language'): array
{
    [$aksRes, $syllables, $wordSyllables] = computeSyllablesAndMatras($text, $language, true, $schwaPolicy);
    if ($aksRes['status'] !== 'observed') {
        return [
            'original' => $text,
            'status' => 'unavailable',
            'language' => $language,
            'policy' => "profile-syllabification-$language",
            'count' => null,
            'wordCount' => null,
            'polysyllabicWordCount' => null,
            'syllables' => null,
        ];
    }

    $poly = 0;
    foreach ($wordSyllables as $ws) {
        $cCount = 0;
        foreach ($ws as $s) {
            if ($s['classified']) {
                ++$cCount;
            }
        }

        if ($cCount > 2) {
            ++$poly;
        }
    }

    $outSyllables = [];
    foreach ($syllables as $s) {
        $outSyllables[] = [
            'text' => $s['text'],
            'start' => $s['start'],
            'end' => $s['end'],
            'script' => $s['script'],
            'classified' => $s['classified'],
        ];
    }

    return [
        'original' => $text,
        'status' => 'observed',
        'language' => $language,
        'policy' => "profile-syllabification-$language",
        'count' => count($syllables),
        'wordCount' => count($wordSyllables),
        'polysyllabicWordCount' => $poly,
        'syllables' => $outSyllables,
    ];
}

/**
 * @return array<string, mixed>
 */
function inspect_syllables(string $text, string $language = 'sanskrit', string $schwaPolicy = 'language'): array
{
    return inspectSyllables($text, $language, $schwaPolicy);
}

/**
 * Compute Laghu/Guru syllable weights and quantitative matra total M(w).
 *
 * @return array<string, mixed>
 */
function inspectMatras(string $text, string $language = 'sanskrit', bool $anusvaraAddsWeight = true, string $schwaPolicy = 'language'): array
{
    [$aksRes, $syllables] = computeSyllablesAndMatras($text, $language, $anusvaraAddsWeight, $schwaPolicy);
    if ($aksRes['status'] !== 'observed') {
        return [
            'original' => $text,
            'status' => 'unavailable',
            'language' => $language,
            'anusvaraAddsWeight' => $anusvaraAddsWeight,
            'policy' => 'panini-pingala-matra-weight',
            'formulaVersion' => '1.0',
            'matraCount' => null,
            'classifiedSyllableCount' => null,
            'uncertainSyllableCount' => null,
            'laghuCount' => null,
            'guruCount' => null,
            'pattern' => null,
            'syllables' => null,
        ];
    }

    $classifiedCount = 0;
    $laghu = 0;
    $guru = 0;
    $matraTotal = 0;
    $pattern = '';
    foreach ($syllables as $s) {
        if ($s['classified']) {
            ++$classifiedCount;
            $matraTotal += $s['matra'];
            if ($s['weight'] === 'L') {
                ++$laghu;
            } else {
                ++$guru;
            }
        }

        $pattern .= $s['weight'] ?? '?';
    }

    $uncertainCount = count($syllables) - $classifiedCount;
    $status = 'observed';
    $reportedTotal = $matraTotal;
    if ($syllables === []) {
        $status = 'unavailable';
        $reportedTotal = null;
    } elseif ($uncertainCount > 0) {
        $status = 'uncertain';
        $reportedTotal = null;
    }

    return [
        'original' => $text,
        'status' => $status,
        'language' => $language,
        'anusvaraAddsWeight' => $anusvaraAddsWeight,
        'policy' => 'panini-pingala-matra-weight',
        'formulaVersion' => '1.0',
        'matraCount' => $reportedTotal,
        'classifiedSyllableCount' => $classifiedCount,
        'uncertainSyllableCount' => $uncertainCount,
        'laghuCount' => $laghu,
        'guruCount' => $guru,
        'pattern' => $pattern,
        'syllables' => $syllables,
    ];
}

/**
 * @return array<string, mixed>
 */
function inspect_matras(string $text, string $language = 'sanskrit', bool $anusvara_adds_weight = true, string $schwa_policy = 'language'): array
{
    return inspectMatras($text, $language, $anusvara_adds_weight, $schwa_policy);
}

/**
 * Identify which roadmap offset-divergence causes occur between source and target.
 *
 * @return array<string, mixed>
 */
function classifyOffsetDivergence(string $source, string $target): array
{
    $srcS = inspectUnicodeScalars($source)['scalars'];
    $tgtS = inspectUnicodeScalars($target)['scalars'];
    if ($srcS === null || $tgtS === null) {
        return [
            'source' => $source,
            'target' => $target,
            'status' => 'unavailable',
            'sourceScalarCount' => null,
            'targetScalarCount' => null,
            'causes' => [],
        ];
    }

    $causes = [];
    if (count($srcS) !== count($tgtS)) {
        $causes[] = 'scalar-length-divergence';
    }

    $hasVirama = false;
    foreach ($srcS as $cp) {
        if ($cp === 0x094D || $cp === 0x0ACD) {
            $hasVirama = true;
            break;
        }
    }

    if (! $hasVirama) {
        foreach ($tgtS as $cp) {
            if ($cp === 0x094D || $cp === 0x0ACD) {
                $hasVirama = true;
                break;
            }
        }
    }

    if ($hasVirama) {
        $causes[] = 'conjunct-expansion-contraction';
    }

    if (Unicode::nfc($source) !== $source || Unicode::nfc($target) !== $target) {
        $causes[] = 'unicode-normalization-difference';
    }

    $hasKhoja = false;
    foreach ($srcS as $cp) {
        if ($cp >= 0x0AFA && $cp <= 0x0AFF) {
            $hasKhoja = true;
            break;
        }
    }

    if (! $hasKhoja) {
        foreach ($tgtS as $cp) {
            if ($cp >= 0x0AFA && $cp <= 0x0AFF) {
                $hasKhoja = true;
                break;
            }
        }
    }

    if ($hasKhoja) {
        $causes[] = 'post-vowel-khoja-ordering';
    }

    $vedicAccents = [0x0951, 0x0952, 0x0953, 0x0954, 0x1CDA];
    $hasVedic = false;
    foreach ($srcS as $cp) {
        if (in_array($cp, $vedicAccents, true) || ($cp >= 0x1CD0 && $cp <= 0x1CE8 && $cp !== 0x1CD3)) {
            $hasVedic = true;
            break;
        }
    }

    if (! $hasVedic) {
        foreach ($tgtS as $cp) {
            if ($cp >= 0x0300 && $cp <= 0x030F) {
                $hasVedic = true;
                break;
            }
        }
    }

    if ($hasVedic) {
        $causes[] = 'vedic-accent-reattachment';
    }

    foreach ($tgtS as $cp) {
        if ($cp >= 0xE0001 && $cp <= 0xE007F) {
            $causes[] = 'embedded-exact-source-metadata';
            break;
        }
    }

    if (str_contains($source, '  ') || str_contains($target, '  ') || preg_match('/^\s|\s$/u', $source) === 1 || preg_match('/^\s|\s$/u', $target) === 1) {
        $causes[] = 'whitespace-or-override-change';
    }

    $srcAks = inspectAksaras($source)['count'] ?? 0;
    if ($srcAks > 0 && preg_match('/[a-zA-Z]/', $target) === 1) {
        $causes[] = 'schwa-or-vowel-length-rewriting';
    }

    return [
        'source' => $source,
        'target' => $target,
        'status' => 'observed',
        'sourceScalarCount' => count($srcS),
        'targetScalarCount' => count($tgtS),
        'causes' => $causes,
    ];
}

/**
 * @return array<string, mixed>
 */
function classify_offset_divergence(string $source, string $target): array
{
    return classifyOffsetDivergence($source, $target);
}

/**
 * Report declared conversion loss and exact-source recovery requirements.
 *
 * @return array<string, mixed>
 */
function inspectConversionLoss(string $source, string $rendered, string $profile, string $direction = 'brahmic_to_latin'): array
{
    $srcS = inspectUnicodeScalars($source)['scalars'];
    $tgtS = inspectUnicodeScalars($rendered)['scalars'];
    if ($srcS === null || $tgtS === null) {
        return [
            'source' => $source,
            'rendered' => $rendered,
            'profile' => $profile,
            'direction' => $direction,
            'kind' => 'unavailable',
            'renderingIsInjective' => null,
            'hasEmbeddedMetadata' => null,
            'requiresEnvelopeForExactRecovery' => null,
            'collapsedDistinctions' => [],
        ];
    }

    $hasMeta = false;
    foreach ($tgtS as $cp) {
        if ($cp >= 0xE0001 && $cp <= 0xE007F) {
            $hasMeta = true;
            break;
        }
    }

    $collapsed = [];
    $injective = in_array($profile, ['strictIast', 'iso15919Core', 'extendedIndic'], true);
    if (in_array($profile, ['hunterian', 'plainEnglish'], true)) {
        $injective = false;
        $collapsed[] = 'vowel-length-neutralization';
        $collapsed[] = 'diacritic-place-collapse';
        $collapsed[] = 'schwa-deletion';
    }

    if ($direction === 'deva_to_gujr') {
        $fallbacks = [
            [0x0900, 'inverted-candrabindu-fallback'],
            [0x0904, 'awadhi-short-a-fallback'],
            [0x094E, 'prishthamatra-e-fallback'],
            [0x0978, 'marwari-dda-fallback'],
            [0x097D, 'glottal-stop-to-avagraha-fallback'],
            [0xA8FD, 'jain-om-fallback'],
        ];
        foreach ($fallbacks as [$cp, $label]) {
            if (in_array($cp, $srcS, true)) {
                $injective = false;
                $collapsed[] = $label;
            }
        }
    } elseif ($direction === 'gujr_to_deva') {
        foreach ($srcS as $cp) {
            if ($cp >= 0x0AFB && $cp <= 0x0AFF) {
                $injective = false;
                $collapsed[] = 'khoja-mark-fallback';
                break;
            }
        }
    } elseif ($direction === 'brahmic_to_latin') {
        $shared = [0x0900, 0xA8FD, 0x094E, 0x0953, 0x0954, 0x097D, 0x0ABD];
        foreach ($srcS as $cp) {
            if (in_array($cp, $shared, true)) {
                $injective = false;
                $collapsed[] = 'shared-iast-token-overlap';
                break;
            }
        }

        if ($profile === 'extendedIndic') {
            foreach ($srcS as $cp) {
                if (in_array($cp, [0x090B, 0x090C, 0x0933], true)) {
                    $collapsed[] = 'vocalic-liquid-retroflex-overlap-unless-iso15919';
                    break;
                }
            }
        }
    }

    return [
        'source' => $source,
        'rendered' => $rendered,
        'profile' => $profile,
        'direction' => $direction,
        'kind' => 'observed',
        'renderingIsInjective' => $injective,
        'hasEmbeddedMetadata' => $hasMeta,
        'requiresEnvelopeForExactRecovery' => ! $injective && ! $hasMeta,
        'collapsedDistinctions' => $collapsed,
    ];
}

/**
 * @return array<string, mixed>
 */
function inspect_conversion_loss(string $source, string $rendered, string $profile, string $direction = 'brahmic_to_latin'): array
{
    return inspectConversionLoss($source, $rendered, $profile, $direction);
}

/**
 * Group Indic aksaras with Vedic/Khoja modifiers into atomic scalar intervals.
 *
 * @return array<string, mixed>
 */
function inspectAtomicGroups(string $text): array
{
    $aksRes = inspectAksaras($text);
    if ($aksRes['status'] !== 'observed') {
        return [
            'original' => $text,
            'status' => 'unavailable',
            'reason' => 'Invalid Unicode scalar input',
            'groupCount' => null,
            'atomicGroupCount' => null,
            'vedicGroupCount' => null,
            'khojaGroupCount' => null,
            'groups' => null,
            'identityPartition' => null,
        ];
    }

    $vedicSet = [
        0x0951, 0x0952, 0x0953, 0x0954, 0x1CDA, 0x1CD0, 0x1CD1, 0x1CD2, 0x1CD4, 0x1CD5, 0x1CD6,
        0x1CD7, 0x1CD8, 0x1CD9, 0x1CDB, 0x1CDC, 0x1CDD, 0x1CDE, 0x1CDF, 0x1CE0, 0x1CE1, 0x1CE2,
        0x1CE3, 0x1CE4, 0x1CE5, 0x1CE6, 0x1CE7, 0x1CE8,
    ];
    $khojaSet = [0x0AFA, 0x0AFB, 0x0AFC, 0x0AFD, 0x0AFE, 0x0AFF];
    $groups = [];
    $identityPartition = [];
    $atomicCount = 0;
    $vedicCount = 0;
    $khojaCount = 0;
    foreach ($aksRes['units'] as $unit) {
        $scalars = Unicode::codePoints($unit['text']);
        $hasVedic = false;
        $hasKhoja = false;
        foreach ($scalars as $cp) {
            if (in_array($cp, $vedicSet, true)) {
                $hasVedic = true;
            }

            if (in_array($cp, $khojaSet, true)) {
                $hasKhoja = true;
            }
        }

        $requiresAtomic = ($unit['end'] - $unit['start'] > 1) || $hasVedic || $hasKhoja;
        if ($requiresAtomic) {
            ++$atomicCount;
        }

        if ($hasVedic) {
            ++$vedicCount;
        }

        if ($hasKhoja) {
            ++$khojaCount;
        }

        $reason = null;
        if ($hasVedic && $hasKhoja) {
            $reason = 'vedic-and-khoja-reordering';
        } elseif ($hasVedic) {
            $reason = 'vedic-accent-reattachment';
        } elseif ($hasKhoja) {
            $reason = 'post-vowel-khoja-ordering';
        } elseif ($unit['end'] - $unit['start'] > 1) {
            $reason = 'multi-scalar-aksara-or-grapheme';
        }

        $groups[] = [
            'text' => $unit['text'],
            'start' => $unit['start'],
            'end' => $unit['end'],
            'script' => $unit['script'],
            'hasVedicMark' => $hasVedic,
            'hasKhojaMark' => $hasKhoja,
            'requiresAtomicGrouping' => $requiresAtomic,
            'reason' => $reason,
        ];
        $identityPartition[] = [$unit['start'], $unit['end'], $unit['start'], $unit['end']];
    }

    return [
        'original' => $text,
        'status' => 'observed',
        'reason' => null,
        'groupCount' => count($groups),
        'atomicGroupCount' => $atomicCount,
        'vedicGroupCount' => $vedicCount,
        'khojaGroupCount' => $khojaCount,
        'groups' => $groups,
        'identityPartition' => $identityPartition,
    ];
}

/**
 * @return array<string, mixed>
 */
function inspect_atomic_groups(string $text): array
{
    return inspectAtomicGroups($text);
}

/**
 * Parse opt-in delimiter-marked protected spans with escaping and scalar alignment.
 *
 * @return array<string, mixed>
 */
function parseProtectedSpans(
    string $text,
    string $openDelimiter = '[[',
    string $closeDelimiter = ']]',
    string $escape = '\\',
): array {
    if ($openDelimiter === '' || $closeDelimiter === '' || $openDelimiter === $closeDelimiter) {
        throw new InvalidArgumentException('Open and close delimiters must be distinct non-empty strings');
    }

    if ($escape !== '' && ($escape === $openDelimiter || $escape === $closeDelimiter)) {
        throw new InvalidArgumentException('Escape token must differ from delimiters');
    }

    $srcRes = inspectUnicodeScalars($text);
    $openRes = inspectUnicodeScalars($openDelimiter);
    $closeRes = inspectUnicodeScalars($closeDelimiter);
    $escRes = inspectUnicodeScalars($escape);
    $openS = $openRes['scalars'];
    $closeS = $closeRes['scalars'];
    $escS = $escRes['scalars'];
    if ($openS === null || $closeS === null || $escS === null) {
        throw new InvalidArgumentException('Delimiters and escape must be valid Unicode scalar strings');
    }

    $scalars = $srcRes['scalars'];
    if ($scalars === null) {
        return [
            'original' => $text,
            'strippedText' => null,
            'status' => 'unavailable',
            'reason' => 'Invalid Unicode scalar input',
            'issueOffset' => null,
            'openDelimiter' => $openDelimiter,
            'closeDelimiter' => $closeDelimiter,
            'escape' => $escape,
            'spans' => null,
            'scalarPartition' => null,
        ];
    }

    $n = count($scalars);
    $oLen = count($openS);
    $cLen = count($closeS);
    $eLen = count($escS);
    $matches = static function (int $pos, array $seq) use ($scalars, $n): bool {
        $m = count($seq);
        if ($pos + $m > $n) {
            return false;
        }

        for ($k = 0; $k < $m; ++$k) {
            if ($scalars[$pos + $k] !== $seq[$k]) {
                return false;
            }
        }

        return true;
    };

    $spans = [];
    $partition = [];
    $strippedScalars = [];
    $inProtected = false;
    $segOrigStart = 0;
    $segOutStart = 0;
    $segScalars = [];
    $pos = 0;
    while ($pos < $n) {
        if ($eLen > 0 && $matches($pos, $escS)) {
            $after = $pos + $eLen;
            $tok = null;
            foreach ([$escS, $openS, $closeS] as $cand) {
                if ($matches($after, $cand)) {
                    $tok = $cand;
                    break;
                }
            }

            if ($tok !== null) {
                $outPos = count($strippedScalars);
                array_push($strippedScalars, ...$tok);
                array_push($segScalars, ...$tok);
                $tokLen = count($tok);
                $partition[] = [$pos, $after + $tokLen, $outPos, $outPos + $tokLen];
                $pos = $after + $tokLen;
                continue;
            }
        }

        if ($matches($pos, $openS)) {
            if ($inProtected) {
                return [
                    'original' => $text,
                    'strippedText' => null,
                    'status' => 'unavailable',
                    'reason' => 'Nested protected delimiter',
                    'issueOffset' => $pos,
                    'openDelimiter' => $openDelimiter,
                    'closeDelimiter' => $closeDelimiter,
                    'escape' => $escape,
                    'spans' => null,
                    'scalarPartition' => null,
                ];
            }

            if ($segScalars !== [] || $pos > $segOrigStart) {
                $spans[] = [
                    'kind' => 'convertible',
                    'text' => Unicode::fromCodePoints($segScalars),
                    'originalStart' => $segOrigStart,
                    'originalEnd' => $pos,
                    'strippedStart' => $segOutStart,
                    'strippedEnd' => count($strippedScalars),
                ];
            }

            $outPos = count($strippedScalars);
            $partition[] = [$pos, $pos + $oLen, $outPos, $outPos];
            $inProtected = true;
            $segOrigStart = $pos;
            $segOutStart = $outPos;
            $segScalars = [];
            $pos += $oLen;
            continue;
        }

        if ($matches($pos, $closeS)) {
            if (! $inProtected) {
                return [
                    'original' => $text,
                    'strippedText' => null,
                    'status' => 'unavailable',
                    'reason' => 'Unexpected closing protected delimiter',
                    'issueOffset' => $pos,
                    'openDelimiter' => $openDelimiter,
                    'closeDelimiter' => $closeDelimiter,
                    'escape' => $escape,
                    'spans' => null,
                    'scalarPartition' => null,
                ];
            }

            $outPos = count($strippedScalars);
            $spans[] = [
                'kind' => 'protected',
                'text' => Unicode::fromCodePoints($segScalars),
                'originalStart' => $segOrigStart,
                'originalEnd' => $pos + $cLen,
                'strippedStart' => $segOutStart,
                'strippedEnd' => $outPos,
            ];
            $partition[] = [$pos, $pos + $cLen, $outPos, $outPos];
            $inProtected = false;
            $segOrigStart = $pos + $cLen;
            $segOutStart = $outPos;
            $segScalars = [];
            $pos += $cLen;
            continue;
        }

        $cp = $scalars[$pos];
        $outPos = count($strippedScalars);
        $strippedScalars[] = $cp;
        $segScalars[] = $cp;
        $partition[] = [$pos, $pos + 1, $outPos, $outPos + 1];
        ++$pos;
    }

    if ($inProtected) {
        return [
            'original' => $text,
            'strippedText' => null,
            'status' => 'unavailable',
            'reason' => 'Unclosed protected delimiter',
            'issueOffset' => $segOrigStart,
            'openDelimiter' => $openDelimiter,
            'closeDelimiter' => $closeDelimiter,
            'escape' => $escape,
            'spans' => null,
            'scalarPartition' => null,
        ];
    }

    if ($segScalars !== [] || $pos > $segOrigStart) {
        $spans[] = [
            'kind' => 'convertible',
            'text' => Unicode::fromCodePoints($segScalars),
            'originalStart' => $segOrigStart,
            'originalEnd' => $pos,
            'strippedStart' => $segOutStart,
            'strippedEnd' => count($strippedScalars),
        ];
    }

    return [
        'original' => $text,
        'strippedText' => Unicode::fromCodePoints($strippedScalars),
        'status' => 'observed',
        'reason' => null,
        'issueOffset' => null,
        'openDelimiter' => $openDelimiter,
        'closeDelimiter' => $closeDelimiter,
        'escape' => $escape,
        'spans' => $spans,
        'scalarPartition' => $partition,
    ];
}

/**
 * @return array<string, mixed>
 */
function parse_protected_spans(
    string $text,
    string $openDelimiter = '[[',
    string $closeDelimiter = ']]',
    string $escape = '\\',
): array {
    return parseProtectedSpans($text, $openDelimiter, $closeDelimiter, $escape);
}

/**
 * Build logical reading-order runs with script/BCP-47 metadata without bidi reordering.
 *
 * @return array<string, mixed>
 */
function inspectAccessibilityMetadata(string $text, string $language = 'auto'): array
{
    $langMap = [
        'auto' => null,
        'sanskrit' => ['sa', 'Devanagari'],
        'hindi' => ['hi', 'Devanagari'],
        'awadhi' => ['awa', 'Devanagari'],
        'braj' => ['bra', 'Devanagari'],
        'prakrit' => ['pra', 'Devanagari'],
        'gujarati' => ['gu', 'Gujarati'],
        'english' => ['en', 'Latin'],
    ];
    $langKey = strtolower($language);
    if (! array_key_exists($langKey, $langMap)) {
        throw new InvalidArgumentException("Unsupported accessibility language declaration: {$language}");
    }

    $scalarRes = inspectUnicodeScalars($text);
    if ($scalarRes['scalars'] === null) {
        return [
            'original' => $text,
            'status' => 'unavailable',
            'reason' => 'Invalid Unicode scalar input',
            'declaredLanguage' => $langKey,
            'bidiReorderingApplied' => false,
            'hasMixedDirectionality' => null,
            'paragraphCount' => null,
            'lineCount' => null,
            'runs' => null,
        ];
    }

    $isRtl = static fn(int $cp): bool => ($cp >= 0x0590 && $cp <= 0x05FF)
        || ($cp >= 0x0600 && $cp <= 0x06FF)
        || ($cp >= 0x0750 && $cp <= 0x077F)
        || ($cp >= 0x08A0 && $cp <= 0x08FF)
        || ($cp >= 0xFB50 && $cp <= 0xFDFF)
        || ($cp >= 0xFE70 && $cp <= 0xFEFF);

    $lines = explode("\n", $text);
    $runs = [];
    $paragraphIdx = 0;
    $inParagraph = false;
    $scalarCursor = 0;
    $readingIdx = 0;
    $hasLtr = false;
    $hasRtl = false;
    $langCfg = $langMap[$langKey];
    $lineCount = count($lines);
    foreach ($lines as $lineIdx => $line) {
        if (preg_match('/^\s*$/u', $line) === 1) {
            if ($inParagraph) {
                ++$paragraphIdx;
                $inParagraph = false;
            }
        } else {
            $inParagraph = true;
            $spanRes = inspectScriptSpans($line);
            foreach ($spanRes['spans'] as $span) {
                $runScalars = Unicode::codePoints($span['text']);
                $hasRtlRun = false;
                foreach ($runScalars as $cp) {
                    if ($isRtl($cp)) {
                        $hasRtlRun = true;
                        break;
                    }
                }

                $script = $span['script'];
                $hasLtrRun = in_array($script, ['Devanagari', 'Gujarati', 'Latin'], true);
                $directionality = 'neutral';
                if ($hasRtlRun && ! $hasLtrRun) {
                    $directionality = 'rtl';
                    $hasRtl = true;
                } elseif ($hasLtrRun && ! $hasRtlRun) {
                    $directionality = 'ltr';
                    $hasLtr = true;
                } elseif ($hasLtrRun && $hasRtlRun) {
                    $directionality = 'mixed';
                    $hasLtr = true;
                    $hasRtl = true;
                }

                $bcp47 = $langCfg !== null && $script === $langCfg[1] ? $langCfg[0] : 'und';
                $runs[] = [
                    'readingOrderIndex' => $readingIdx,
                    'paragraphIndex' => $paragraphIdx,
                    'lineIndex' => $lineIdx,
                    'text' => $span['text'],
                    'start' => $scalarCursor + $span['start'],
                    'end' => $scalarCursor + $span['end'],
                    'script' => $script,
                    'bcp47LanguageTag' => $bcp47,
                    'directionality' => $directionality,
                ];
                ++$readingIdx;
            }
        }

        $scalarCursor += count(Unicode::codePoints($line)) + ($lineIdx + 1 < $lineCount ? 1 : 0);
    }

    $paraCount = $paragraphIdx + ($inParagraph ? 1 : 0);

    return [
        'original' => $text,
        'status' => 'observed',
        'reason' => null,
        'declaredLanguage' => $langKey,
        'bidiReorderingApplied' => false,
        'hasMixedDirectionality' => $hasLtr && $hasRtl,
        'paragraphCount' => $paraCount,
        'lineCount' => $lineCount,
        'runs' => $runs,
    ];
}

/**
 * @return array<string, mixed>
 */
function inspect_accessibility_metadata(string $text, string $language = 'auto'): array
{
    return inspectAccessibilityMetadata($text, $language);
}
