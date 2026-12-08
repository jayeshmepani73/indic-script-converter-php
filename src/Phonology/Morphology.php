<?php

declare(strict_types=1);

namespace Lipimala\Phonology;

use InvalidArgumentException;
use Lipimala\Unicode;

use function Lipimala\inspectAksaras;
use function Lipimala\inspectUnicodeScalars;
use function Lipimala\toCanonicalIastFromDevanagari;
use function Lipimala\toDevanagariFromIast;

require_once __DIR__ . '/../Unicode.php';
require_once __DIR__ . '/../TextInspection.php';
require_once __DIR__ . '/../IndicInspection.php';
require_once __DIR__ . '/../Transliteration.php';

function sandhiHasVowel(string $s): bool
{
    $vowels = ['a', 'ā', 'i', 'ī', 'u', 'ū', 'ṛ', 'ṝ', 'ḷ', 'e', 'o'];
    foreach (Unicode::codePoints($s) as $cp) {
        if (in_array(Unicode::chr($cp), $vowels, true)) {
            return true;
        }
    }

    return false;
}

function isValidSandhiSplit(string $left, string $right): bool
{
    return count(Unicode::codePoints($left)) >= 2
        && count(Unicode::codePoints($right)) >= 2
        && sandhiHasVowel($left)
        && sandhiHasVowel($right);
}

/**
 * Propose Paninian sandhi-reversal split hypotheses (requires lexical validation).
 *
 * @return array<string, mixed>
 */
function splitSanskritSandhi(string $word): array
{
    $provenance = 'Panini Astadhyayi (rules 6.1.77, 6.1.78, 6.1.87, 6.1.88, 6.1.101, 6.1.109, 6.1.113, 6.1.114, 8.2.39, 8.4.40, 8.4.60)';
    $scalarRes = inspectUnicodeScalars($word);
    $scalars = $scalarRes['scalars'];
    if ($scalars === null) {
        return [
            'original' => $word,
            'status' => 'unavailable',
            'reason' => 'Invalid Unicode scalar input',
            'inputScript' => null,
            'normalizedIast' => null,
            'requiresLexicalValidation' => true,
            'candidateCount' => null,
            'candidates' => null,
            'provenance' => $provenance,
        ];
    }

    $trimmed = (string) preg_replace('/^\s+|\s+$/u', '', $word);
    if ($trimmed === '' || preg_match('/\s/u', $trimmed) === 1) {
        return [
            'original' => $word,
            'status' => 'unavailable',
            'reason' => 'Expected a single non-empty Sanskrit word without whitespace',
            'inputScript' => null,
            'normalizedIast' => null,
            'requiresLexicalValidation' => true,
            'candidateCount' => null,
            'candidates' => null,
            'provenance' => $provenance,
        ];
    }

    $hasDeva = false;
    $hasGujr = false;
    $hasLatn = false;
    foreach ($scalars as $cp) {
        if ($cp >= 0x0900 && $cp <= 0x097F) {
            $hasDeva = true;
        }

        if ($cp >= 0x0A80 && $cp <= 0x0AFF) {
            $hasGujr = true;
        }

        if (($cp >= 0x0041 && $cp <= 0x007A) || ($cp >= 0x0100 && $cp <= 0x024F) || ($cp >= 0x1E00 && $cp <= 0x1EFF)) {
            $hasLatn = true;
        }
    }

    if ($hasDeva && $hasLatn) {
        return [
            'original' => $word,
            'status' => 'unavailable',
            'reason' => 'Mixed Devanagari and Latin characters inside a single token',
            'inputScript' => 'Mixed',
            'normalizedIast' => null,
            'requiresLexicalValidation' => true,
            'candidateCount' => null,
            'candidates' => null,
            'provenance' => $provenance,
        ];
    }

    if (! $hasDeva && ! $hasLatn) {
        return [
            'original' => $word,
            'status' => 'unavailable',
            'reason' => 'Expected Devanagari or IAST Latin Sanskrit input',
            'inputScript' => $hasGujr ? 'Gujarati' : 'Other',
            'normalizedIast' => null,
            'requiresLexicalValidation' => true,
            'candidateCount' => null,
            'candidates' => null,
            'provenance' => $provenance,
        ];
    }

    $inputScript = $hasDeva ? 'Devanagari' : 'Latin';
    $iast = Unicode::nfc($hasDeva ? toCanonicalIastFromDevanagari($trimmed) : Unicode::lower($trimmed));
    $chars = array_map(Unicode::chr(...), Unicode::codePoints($iast));
    $n = count($chars);
    $slice = static fn(int $a, int $b): string => implode('', array_slice($chars, $a, $b - $a));

    $vowelsSingle = ['a', 'ā', 'i', 'ī', 'u', 'ū', 'ṛ', 'ṝ', 'ḷ', 'e', 'o'];
    $stopVoice = ['g' => 'k', 'j' => 'c', 'ḍ' => 'ṭ', 'd' => 't', 'b' => 'p'];
    $voicedConsonants = ['g', 'h', 'j', 'ḍ', 'd', 'ṇ', 'n', 'b', 'm', 'y', 'r', 'l', 'v'];
    $longPairs = ['ā' => ['a', 'ā'], 'ī' => ['i', 'ī'], 'ū' => ['u', 'ū'], 'ṝ' => ['ṛ', 'ṝ']];

    $rawCands = [];
    $addCand = static function (string $left, string $right, string $ruleId, string $sutra, string $category) use (&$rawCands): void {
        if (isValidSandhiSplit($left, $right)) {
            $rawCands[] = [$left, $right, $ruleId, $sutra, $category];
        }
    };

    $i = 1;
    while ($i < $n - 1) {
        $ch = $chars[$i];
        $two = $slice($i, $i + 2);
        if ($two === 'ai') {
            $pref = $slice(0, $i);
            $suf = $slice($i + 2, $n);
            foreach (['a', 'ā'] as $lv) {
                foreach (['e', 'ai'] as $rv) {
                    $addCand($pref . $lv, $rv . $suf, 'vrddhi', '6.1.88', 'vowel-sandhi');
                }
            }

            $i += 2;
            continue;
        }

        if ($two === 'au') {
            $pref = $slice(0, $i);
            $suf = $slice($i + 2, $n);
            foreach (['a', 'ā'] as $lv) {
                foreach (['o', 'au'] as $rv) {
                    $addCand($pref . $lv, $rv . $suf, 'vrddhi', '6.1.88', 'vowel-sandhi');
                }
            }

            $i += 2;
            continue;
        }

        if ($two === "e'" || $two === "o'") {
            $pref = $slice(0, $i);
            $suf = $slice($i + 2, $n);
            $addCand($pref . $two[0], 'a' . $suf, 'purvarupa', '6.1.109', 'vowel-sandhi');
            if ($two === "o'") {
                $addCand($pref . 'aḥ', 'a' . $suf, 'visarga-utva', '6.1.113', 'visarga-sandhi');
            }
        }

        if (array_key_exists($ch, $longPairs)) {
            $pairs = $longPairs[$ch];
            $pref = $slice(0, $i);
            $suf = $slice($i + 1, $n);
            foreach ($pairs as $lv) {
                foreach ($pairs as $rv) {
                    $addCand($pref . $lv, $rv . $suf, 'savarnadirgha', '6.1.101', 'vowel-sandhi');
                }
            }
        }

        if ($ch === 'e' && $two !== "e'") {
            $pref = $slice(0, $i);
            $suf = $slice($i + 1, $n);
            foreach (['a', 'ā'] as $lv) {
                foreach (['i', 'ī'] as $rv) {
                    $addCand($pref . $lv, $rv . $suf, 'guna', '6.1.87', 'vowel-sandhi');
                }
            }
        }

        if ($ch === 'o' && $two !== "o'") {
            $pref = $slice(0, $i);
            $suf = $slice($i + 1, $n);
            foreach (['a', 'ā'] as $lv) {
                foreach (['u', 'ū'] as $rv) {
                    $addCand($pref . $lv, $rv . $suf, 'guna', '6.1.87', 'vowel-sandhi');
                }
            }

            if ($suf !== '' && in_array($chars[$i + 1], $voicedConsonants, true)) {
                $addCand($pref . 'aḥ', $suf, 'visarga-utva-voiced', '6.1.114', 'visarga-sandhi');
            }
        }

        if (($ch === 'y' || $ch === 'v') && ! in_array($chars[$i - 1], $vowelsSingle, true) && in_array($chars[$i + 1], $vowelsSingle, true)) {
            $pref = $slice(0, $i);
            $suf = $slice($i + 1, $n);
            $vowels = $ch === 'y' ? ['i', 'ī'] : ['u', 'ū'];
            foreach ($vowels as $lv) {
                $addCand($pref . $lv, $suf, 'yan', '6.1.77', 'vowel-sandhi');
            }
        }

        if (($two === 'ay' || $two === 'av') && $i + 2 < $n && in_array($chars[$i + 2], $vowelsSingle, true)) {
            $addCand($slice(0, $i) . ($two === 'ay' ? 'e' : 'o'), $slice($i + 2, $n), 'ayavayava', '6.1.78', 'vowel-sandhi');
        }

        if (($two === 'āy' || $two === 'āv') && $i + 2 < $n && in_array($chars[$i + 2], $vowelsSingle, true)) {
            $addCand($slice(0, $i) . ($two === 'āy' ? 'ai' : 'au'), $slice($i + 2, $n), 'ayavayava', '6.1.78', 'vowel-sandhi');
        }

        if (array_key_exists($ch, $stopVoice) && (in_array($chars[$i + 1], $vowelsSingle, true) || in_array($chars[$i + 1], $voicedConsonants, true)) && $chars[$i + 1] !== 'h') {
            $addCand($slice(0, $i) . $stopVoice[$ch], $slice($i + 1, $n), 'jashtva', '8.2.39', 'consonant-sandhi');
        }

        if (in_array($two, ['cc', 'jj', 'll'], true)) {
            $addCand($slice(0, $i) . 't', $slice($i + 1, $n), 'scutva-or-torli', '8.4.40/8.4.60', 'consonant-sandhi');
        }

        ++$i;
    }

    $seen = [];
    $candidates = [];
    foreach ($rawCands as [$left, $right, $ruleId, $sutra, $category]) {
        $key = "{$left}|{$right}|{$sutra}";
        if (array_key_exists($key, $seen)) {
            continue;
        }

        $seen[$key] = true;
        $candidates[] = [
            'left' => $hasDeva ? toDevanagariFromIast($left) : $left,
            'right' => $hasDeva ? toDevanagariFromIast($right) : $right,
            'leftIast' => $left,
            'rightIast' => $right,
            'ruleId' => $ruleId,
            'sutra' => "Panini {$sutra}",
            'category' => $category,
        ];
    }

    return [
        'original' => $word,
        'status' => $candidates !== [] ? 'uncertain' : 'observed',
        'reason' => $candidates !== [] ? 'Sandhi split candidates are unverified structural hypotheses without lexical lookup' : null,
        'inputScript' => $inputScript,
        'normalizedIast' => $iast,
        'requiresLexicalValidation' => true,
        'candidateCount' => count($candidates),
        'candidates' => $candidates,
        'provenance' => $provenance,
    ];
}

/**
 * @return array<string, mixed>
 */
function split_sanskrit_sandhi(string $word): array
{
    return splitSanskritSandhi($word);
}

function isGujaratiEchoPair(string $left, string $right): bool
{
    if ($left === '' || $right === '' || $left === $right) {
        return false;
    }

    $lAks = inspectAksaras($left)['units'];
    $rAks = inspectAksaras($right)['units'];
    $m = count($lAks);
    if ($m < 1 || $m !== count($rAks)) {
        return false;
    }

    for ($k = 1; $k < $m; ++$k) {
        if ($lAks[$k]['text'] !== $rAks[$k]['text']) {
            return false;
        }
    }

    $rFirst = $rAks[0]['text'];
    $lFirst = $lAks[0]['text'];

    return (str_starts_with($rFirst, 'બ') || str_starts_with($rFirst, 'વ'))
        && (!str_starts_with($lFirst, 'બ') && !str_starts_with($lFirst, 'વ'));
}

/**
 * Detect surface orthographic morphological cues without full dictionary parsing.
 *
 * @return array<string, mixed>
 */
function inspectMorphologyMarkers(string $text, string $language = 'hindi'): array
{
    $lang = strtolower($language);
    if (! in_array($lang, ['hindi', 'gujarati', 'sanskrit'], true)) {
        throw new InvalidArgumentException("Unsupported morphology language: {$language}");
    }

    $scalarRes = inspectUnicodeScalars($text);
    if ($scalarRes['scalars'] === null) {
        return [
            'original' => $text,
            'status' => 'unavailable',
            'reason' => 'Invalid Unicode scalar input',
            'language' => $lang,
            'analysisScope' => 'surface-orthographic-cues-only',
            'requiresLexicalValidation' => true,
            'tokenCount' => null,
            'markers' => null,
        ];
    }

    $hindiKaraka = ['ने', 'को', 'से', 'का', 'की', 'के', 'में', 'पर'];
    $gujaratiPost = ['ને', 'થી', 'માં', 'પર', 'નો', 'ની', 'નું', 'ના'];
    $gujaratiPronouns = ['આપણે' => 'inclusive-we', 'અમે' => 'exclusive-we'];
    $nuqtaSet = [0x093C, 0x0929, 0x0931, 0x0934, 0x0958, 0x0959, 0x095A, 0x095B, 0x095C, 0x095D, 0x095E, 0x095F];

    $raw = trim($text);
    $tokens = $raw === '' ? [] : (preg_split('/\s+/u', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    $markers = [];
    foreach ($tokens as $idx => $rawTok) {
        $tok = preg_replace('/^[।॥.,;:!?"\'()\[\]]+|[।॥.,;:!?"\'()\[\]]+$/u', '', $rawTok) ?? $rawTok;
        if ($tok === '') {
            continue;
        }

        if (str_contains($tok, '-')) {
            $parts = array_values(array_filter(explode('-', $tok), static fn(string $p): bool => $p !== ''));
            if (count($parts) === 2) {
                if ($parts[0] === $parts[1]) {
                    $markers[] = ['tokenIndex' => $idx, 'token' => $tok, 'cue' => 'full-reduplication'];
                } elseif ($lang === 'gujarati' && isGujaratiEchoPair($parts[0], $parts[1])) {
                    $markers[] = ['tokenIndex' => $idx, 'token' => $tok, 'cue' => 'gujarati-echo-reduplication'];
                }
            }
        }

        if ($lang === 'hindi') {
            if (in_array($tok, $hindiKaraka, true)) {
                $markers[] = ['tokenIndex' => $idx, 'token' => $tok, 'cue' => 'karaka-postposition'];
            }

            foreach (Unicode::codePoints($tok) as $cp) {
                if (in_array($cp, $nuqtaSet, true)) {
                    $markers[] = ['tokenIndex' => $idx, 'token' => $tok, 'cue' => 'nuqta-loan-orthography'];
                    break;
                }
            }

            foreach (['क्ष', 'त्र', 'ज्ञ', 'श्र', 'ऋ', 'ृ', 'ः'] as $sub) {
                if (str_contains($tok, $sub)) {
                    $markers[] = ['tokenIndex' => $idx, 'token' => $tok, 'cue' => 'tatsama-orthography-cue'];
                    break;
                }
            }
        } elseif ($lang === 'gujarati') {
            if (in_array($tok, $gujaratiPost, true)) {
                $markers[] = ['tokenIndex' => $idx, 'token' => $tok, 'cue' => 'gujarati-postposition'];
            }

            if (array_key_exists($tok, $gujaratiPronouns)) {
                $markers[] = ['tokenIndex' => $idx, 'token' => $tok, 'cue' => 'gujarati-pronoun-' . $gujaratiPronouns[$tok]];
            }

            if (str_ends_with($tok, 'ે') && count(Unicode::codePoints($tok)) >= 2) {
                $markers[] = ['tokenIndex' => $idx, 'token' => $tok, 'cue' => 'candidate-ergative-or-locative-e'];
            }

            foreach (['ક્ષ', 'જ્ઞ', 'ઋ', 'ૃ', 'ઃ'] as $sub) {
                if (str_contains($tok, $sub)) {
                    $markers[] = ['tokenIndex' => $idx, 'token' => $tok, 'cue' => 'tatsama-orthography-cue'];
                    break;
                }
            }
        } else {
            if (str_contains($tok, 'ऽ')) {
                $markers[] = ['tokenIndex' => $idx, 'token' => $tok, 'cue' => 'avagraha-sandhi-elision'];
            }

            if (str_ends_with($tok, 'ः')) {
                $markers[] = ['tokenIndex' => $idx, 'token' => $tok, 'cue' => 'visarga-ending'];
            }

            if (str_ends_with($tok, 'ं')) {
                $markers[] = ['tokenIndex' => $idx, 'token' => $tok, 'cue' => 'anusvara-ending'];
            }

            if (str_ends_with($tok, '्')) {
                $markers[] = ['tokenIndex' => $idx, 'token' => $tok, 'cue' => 'terminal-halant'];
            }
        }
    }

    return [
        'original' => $text,
        'status' => 'observed',
        'reason' => null,
        'language' => $lang,
        'analysisScope' => 'surface-orthographic-cues-only',
        'requiresLexicalValidation' => true,
        'tokenCount' => count($tokens),
        'markers' => $markers,
    ];
}

/**
 * @return array<string, mixed>
 */
function inspect_morphology_markers(string $text, string $language = 'hindi'): array
{
    return inspectMorphologyMarkers($text, $language);
}
