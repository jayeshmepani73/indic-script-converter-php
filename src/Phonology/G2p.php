<?php

declare(strict_types=1);

namespace Lipimala\Phonology;

use InvalidArgumentException;
use Lipimala\Unicode;

use function Lipimala\inspectAksaras;
use function Lipimala\inspectUnicodeScalars;

require_once __DIR__ . '/../Unicode.php';
require_once __DIR__ . '/../TextInspection.php';
require_once __DIR__ . '/../IndicInspection.php';

/**
 * @return array{0: string, 1: list<string>, 2: ?string}
 */
function g2pVowelIpa(?string $ch, string $language): array
{
    $shortA = in_array($language, ['sanskrit', 'prakrit', 'awadhi', 'braj'], true) ? 'a' : 'ə';
    if (in_array($ch, [null, 'अ', 'અ'], true)) {
        return [$shortA, [], null];
    }

    if (str_contains('आाઆા', $ch)) {
        return ['aː', [], null];
    }

    if (str_contains('इिઇિ', $ch)) {
        if ($language === 'gujarati') {
            return ['i', ['ɪ'], 'gujarati-vowel-length-neutralization'];
        }

        return [in_array($language, ['sanskrit', 'prakrit'], true) ? 'i' : 'ɪ', [], null];
    }

    if (str_contains('ईीઈી', $ch)) {
        if ($language === 'gujarati') {
            return ['i', ['iː'], 'gujarati-vowel-length-neutralization'];
        }

        return ['iː', [], null];
    }

    if (str_contains('उुઉુ', $ch)) {
        if ($language === 'gujarati') {
            return ['u', ['ʊ'], 'gujarati-vowel-length-neutralization'];
        }

        return [in_array($language, ['sanskrit', 'prakrit'], true) ? 'u' : 'ʊ', [], null];
    }

    if (str_contains('ऊूઊૂ', $ch)) {
        if ($language === 'gujarati') {
            return ['u', ['uː'], 'gujarati-vowel-length-neutralization'];
        }

        return ['uː', [], null];
    }

    if (str_contains('ऋृઋૃ', $ch)) {
        if ($language === 'sanskrit') {
            return ['r̩', [], null];
        }

        return ['ɾɪ', ['ɾʊ', 'r̩'], 'vocalic-r-modern-realization'];
    }

    if (str_contains('ॠॄૠૄ', $ch)) {
        return ['r̩ː', [], null];
    }

    if (str_contains('ऌॢઌૢ', $ch)) {
        return ['l̩', [], null];
    }

    if (str_contains('एेએે', $ch)) {
        return ['eː', [], null];
    }

    if (str_contains('ऐैઐૈ', $ch)) {
        if (in_array($language, ['sanskrit', 'prakrit'], true)) {
            return ['aːi', ['əi'], null];
        }

        return ['ɛː', ['əɪ'], 'diphthong-monophthong-variation'];
    }

    if (str_contains('ओोઓો', $ch)) {
        return ['oː', [], null];
    }

    if (str_contains('औौઔૌ', $ch)) {
        if (in_array($language, ['sanskrit', 'prakrit'], true)) {
            return ['aːu', ['əu'], null];
        }

        return ['ɔː', ['əʊ'], 'diphthong-monophthong-variation'];
    }

    if (str_contains('ऍॅॲઍ', $ch)) {
        return ['æ', ['ɛ'], 'candra-vowel-quality-depends-on-profile'];
    }

    if (str_contains('ऑॉઑ', $ch)) {
        return ['ɔ', ['ɒ'], 'candra-vowel-quality-depends-on-profile'];
    }

    if (str_contains('ऎॆऄ', $ch)) {
        return ['e', ['ɛ'], 'regional-short-e-profile-dependent'];
    }

    if (str_contains('ऒॊ', $ch)) {
        return ['o', ['ɔ'], 'regional-short-o-profile-dependent'];
    }

    return [$shortA, [], 'unmapped-extended-vowel'];
}

/**
 * @return array{onsetIpa: string, vowelIpa: string, hasInherent: bool, hasExplicit: bool, hasNasal: bool, hasVisarga: bool, alts: list<string>, reasons: list<string>}
 */
function parseG2pAksaraIpa(string $unitText, string $language): array
{
    $consonantsIpa = [
        'क' => 'k', 'ख' => 'kʰ', 'ग' => 'ɡ', 'घ' => 'ɡʱ', 'ङ' => 'ŋ',
        'च' => 't͡ʃ', 'छ' => 't͡ʃʰ', 'ज' => 'd͡ʒ', 'झ' => 'd͡ʒʱ', 'ञ' => 'ɲ',
        'ट' => 'ʈ', 'ठ' => 'ʈʰ', 'ड' => 'ɖ', 'ढ' => 'ɖʱ', 'ण' => 'ɳ',
        'त' => 't̪', 'थ' => 't̪ʰ', 'द' => 'd̪', 'ध' => 'd̪ʱ', 'न' => 'n̪',
        'प' => 'p', 'फ' => 'pʰ', 'ब' => 'b', 'भ' => 'bʱ', 'म' => 'm',
        'य' => 'j', 'र' => 'ɾ', 'ल' => 'l', 'ळ' => 'ɭ', 'ऴ' => 'ɻ', 'व' => 'ʋ',
        'श' => 'ʃ', 'ष' => 'ʂ', 'स' => 's', 'ह' => 'ɦ',
        'ऩ' => 'n', 'ऱ' => 'r', 'ॹ' => 'ʒ', 'ॺ' => 'j', 'ॸ' => 'ɖ',
        'ॻ' => 'ɠ', 'ॼ' => 'ʄ', 'ॾ' => 'ᶑ', 'ॿ' => 'ɓ',
        'ક' => 'k', 'ખ' => 'kʰ', 'ગ' => 'ɡ', 'ઘ' => 'ɡʱ', 'ઙ' => 'ŋ',
        'ચ' => 't͡ʃ', 'છ' => 't͡ʃʰ', 'જ' => 'd͡ʒ', 'ઝ' => 'd͡ʒʱ', 'ઞ' => 'ɲ',
        'ટ' => 'ʈ', 'ઠ' => 'ʈʰ', 'ડ' => 'ɖ', 'ઢ' => 'ɖʱ', 'ણ' => 'ɳ',
        'ત' => 't̪', 'થ' => 't̪ʰ', 'દ' => 'd̪', 'ધ' => 'd̪ʱ', 'ન' => 'n̪',
        'પ' => 'p', 'ફ' => 'pʰ', 'બ' => 'b', 'ભ' => 'bʱ', 'મ' => 'm',
        'ય' => 'j', 'ર' => 'ɾ', 'લ' => 'l', 'ળ' => 'ɭ', 'વ' => 'ʋ',
        'શ' => 'ʃ', 'ષ' => 'ʂ', 'સ' => 's', 'હ' => 'ɦ', 'ૹ' => 'ʒ',
    ];
    $nuktaPairs = [
        "क\u{093C}" => 'q', "ख\u{093C}" => 'x', "ग\u{093C}" => 'ɣ', "ज\u{093C}" => 'z',
        "ड\u{093C}" => 'ɽ', "ढ\u{093C}" => 'ɽʱ', "फ\u{093C}" => 'f',
        "ક\u{0ABC}" => 'q', "ખ\u{0ABC}" => 'x', "ગ\u{0ABC}" => 'ɣ', "જ\u{0ABC}" => 'z',
        "ડ\u{0ABC}" => 'ɽ', "ઢ\u{0ABC}" => 'ɽʱ', "ફ\u{0ABC}" => 'f', "બ\u{0ABC}" => 'ɓ',
    ];
    $khojaMap = [
        'સ૾' => 'θ', 'ઝ૾' => 'ð', 'ઝ૿' => 'zˤ',
        'ક૽' => 'q', 'ખ૽' => 'x', 'ગ૽' => 'ɣ',
        'ત૽' => 'tˤ', 'સ૽' => 'sˤ', 'ઝ૽' => 'dˤ', 'હ૽' => 'ħ',
    ];
    $nfd = Unicode::nfd($unitText);
    $chars = array_map(Unicode::chr(...), Unicode::codePoints($nfd));
    foreach ($chars as $ch) {
        if (in_array($ch, ['ॐ', 'ૐ', 'ꣽ'], true)) {
            return [
                'onsetIpa' => '',
                'vowelIpa' => 'oːm',
                'hasInherent' => false,
                'hasExplicit' => true,
                'hasNasal' => false,
                'hasVisarga' => false,
                'alts' => [],
                'reasons' => [],
            ];
        }
    }

    if ($unitText === 'ऽ' || $unitText === 'ઽ') {
        return [
            'onsetIpa' => '',
            'vowelIpa' => '',
            'hasInherent' => false,
            'hasExplicit' => false,
            'hasNasal' => false,
            'hasVisarga' => false,
            'alts' => [],
            'reasons' => [],
        ];
    }

    $viramas = ['्', '્'];
    $nuktas = ['़', '઼'];
    $anusvaras = ['ं', 'ં'];
    $visargas = ['ः', 'ઃ'];
    $candrabindus = ['ँ', 'ઁ', 'ऀ'];
    $formatControls = ["\u{200C}", "\u{200D}", "\u{034F}"];
    $uncertainVowels = ['ऄ', 'ऎ', 'ऒ', 'ऍ', 'ऑ', 'ॲ', 'ॳ', 'ॴ', 'ॵ', 'ॶ', 'ॷ', 'ꣾ', 'ꣿ', 'ॅ', 'ॉ', 'ॆ', 'ॊ', 'ऺ', 'ऻ', 'ॏ', 'ॕ', 'ॖ', 'ॗ', 'ઍ', 'ૅ', 'ઑ', 'ૉ'];
    $vowelChars = [
        'अ', 'आ', 'इ', 'ई', 'उ', 'ऊ', 'ऋ', 'ॠ', 'ऌ', 'ए', 'ऐ', 'ओ', 'औ', 'ऍ', 'ऑ', 'ऎ', 'ऒ', 'ॲ', 'ऄ', 'ॳ', 'ॴ', 'ॵ', 'ॶ', 'ॷ', 'ꣾ',
        'અ', 'આ', 'ઇ', 'ઈ', 'ઉ', 'ઊ', 'ઋ', 'ૠ', 'ઌ', 'એ', 'ઐ', 'ઓ', 'ઔ', 'ઍ', 'ઑ',
        'ा', 'ि', 'ी', 'ु', 'ू', 'ृ', 'ॄ', 'ॢ', 'े', 'ै', 'ो', 'ौ', 'ॅ', 'ॉ', 'ॆ', 'ॊ', 'ऺ', 'ऻ', 'ॏ', 'ॕ', 'ॖ', 'ॗ', 'ꣿ',
        'ા', 'િ', 'ી', 'ુ', 'ૂ', 'ૃ', 'ૄ', 'ૢ', 'ે', 'ૈ', 'ો', 'ૌ', 'ૅ', 'ૉ',
    ];
    $isViramaEnd = static function (int $idx) use ($chars, $formatControls): bool {
        $len = count($chars);
        for ($j = $idx + 1; $j < $len; ++$j) {
            if (! in_array($chars[$j], $formatControls, true)) {
                return false;
            }
        }

        return true;
    };

    $onsetParts = [];
    $vowelChar = null;
    $hasViramaEnd = false;
    $hasSukun = in_array('ૺ', $chars, true);
    $hasAnusvara = false;
    $hasVisarga = false;
    $hasCandrabindu = false;
    foreach ($chars as $ch) {
        if (in_array($ch, $anusvaras, true)) {
            $hasAnusvara = true;
        }

        if (in_array($ch, $visargas, true)) {
            $hasVisarga = true;
        }

        if (in_array($ch, $candrabindus, true)) {
            $hasCandrabindu = true;
        }
    }

    $alts = [];
    $reasons = [];
    $i = 0;
    $n = count($chars);
    $lastConsonantChar = null;
    $lastConsonantIdx = -1;
    while ($i < $n) {
        $ch = $chars[$i];
        if (in_array($ch, $formatControls, true)) {
            ++$i;
            continue;
        }

        if (in_array($ch, $viramas, true) || in_array($ch, $nuktas, true) || in_array($ch, $anusvaras, true) || in_array($ch, $visargas, true) || in_array($ch, $candrabindus, true)) {
            if (in_array($ch, $viramas, true) && $isViramaEnd($i)) {
                $hasViramaEnd = true;
            }

            ++$i;
            continue;
        }

        if (in_array($ch, ['ૺ', 'ૻ', 'ૼ', '૽', '૾', '૿'], true)) {
            if ($ch === 'ૻ' && $onsetParts !== []) {
                $onsetParts[] = $onsetParts[count($onsetParts) - 1];
            } elseif ($ch === 'ૼ') {
                $reasons[] = 'khoja-maddah-length-profile-dependent';
            } elseif (in_array($ch, ['૽', '૾', '૿'], true)) {
                if ($lastConsonantChar !== null && array_key_exists($lastConsonantChar . $ch, $khojaMap)) {
                    $onsetParts[$lastConsonantIdx] = $khojaMap[$lastConsonantChar . $ch];
                    $lastConsonantChar = null;
                }

                $reasons[] = 'khoja-arabic-convention-dependent';
            }

            ++$i;
            continue;
        }

        if (array_key_exists($ch, $consonantsIpa)) {
            $cIpa = $consonantsIpa[$ch];
            $nextUnmodified = false;
            if ($i + 1 < $n && in_array($chars[$i + 1], $nuktas, true) && array_key_exists($ch . $chars[$i + 1], $nuktaPairs)) {
                $cIpa = $nuktaPairs[$ch . $chars[$i + 1]];
                $i += 2;
            } elseif ($i + 1 < $n && in_array($chars[$i + 1], ['૽', '૾', '૿'], true) && array_key_exists($ch . $chars[$i + 1], $khojaMap)) {
                $cIpa = $khojaMap[$ch . $chars[$i + 1]];
                $reasons[] = 'khoja-arabic-convention-dependent';
                $i += 2;
            } else {
                $nextUnmodified = true;
                ++$i;
            }

            if ($nextUnmodified) {
                $lastConsonantChar = $ch;
                $lastConsonantIdx = count($onsetParts);
            } else {
                $lastConsonantChar = null;
            }

            $onsetParts[] = $cIpa;
            if ($i < $n && in_array($chars[$i], $viramas, true)) {
                if ($isViramaEnd($i)) {
                    $hasViramaEnd = true;
                }

                ++$i;
            }

            continue;
        }

        if (in_array($ch, $uncertainVowels, true)) {
            $reasons[] = 'extended-vowel-profile-dependent';
        }

        if (in_array($ch, $vowelChars, true)) {
            $vowelChar = $ch;
        }

        ++$i;
    }

    if ((in_array('ज', $chars, true) && in_array('ञ', $chars, true) && in_array('्', $chars, true))
        || (in_array('જ', $chars, true) && in_array('ઞ', $chars, true) && in_array('્', $chars, true))) {
        $reasons[] = 'jnya-cluster-regional-variation';
        if ($language === 'sanskrit') {
            $alts[] = 'ɡj';
            $alts[] = 'd̪ɲ';
            $alts[] = 'ɡn';
        } elseif ($language === 'gujarati') {
            $onsetParts = ['ɡ', 'n'];
            $alts[] = 'ɟɲ';
            $alts[] = 'ɡj';
        } else {
            $onsetParts = ['ɡ', 'j'];
            $alts[] = 'ɟɲ';
            $alts[] = 'd̪ɲ';
        }
    }

    if (in_array('व', $chars, true) || in_array('વ', $chars, true)) {
        $reasons[] = 'labiodental-approximant-allophony';
        $alts[] = 'w';
    }

    $onsetIpa = implode('', $onsetParts);
    if ($hasViramaEnd || $hasSukun) {
        return [
            'onsetIpa' => $onsetIpa,
            'vowelIpa' => '',
            'hasInherent' => false,
            'hasExplicit' => false,
            'hasNasal' => $hasAnusvara,
            'hasVisarga' => $hasVisarga,
            'alts' => $alts,
            'reasons' => $reasons,
        ];
    }

    [$vIpa, $vAlts, $vReason] = g2pVowelIpa($vowelChar, $language);
    if ($vReason !== null) {
        $reasons[] = $vReason;
    }

    array_push($alts, ...$vAlts);
    if ($hasCandrabindu) {
        $vIpa .= "\u{0303}";
    }

    if ($hasAnusvara) {
        $reasons[] = 'anusvara-nasal-realization';
        $vIpa .= "\u{0303}";
        $alts[] = 'homorganic-nasal-stop';
    }

    if ($hasVisarga) {
        $vIpa .= 'h';
    }

    return [
        'onsetIpa' => $onsetIpa,
        'vowelIpa' => $vIpa,
        'hasInherent' => $vowelChar === null && $onsetParts !== [],
        'hasExplicit' => $vowelChar !== null,
        'hasNasal' => $hasAnusvara || $hasCandrabindu,
        'hasVisarga' => $hasVisarga,
        'alts' => $alts,
        'reasons' => $reasons,
    ];
}

/**
 * Rule-based non-neural G2P converting Devanagari/Gujarati text into phonemic IPA.
 *
 * @return array<string, mixed>
 */
function brahmicToIpa(string $text, string $language = 'sanskrit', string $schwaPolicy = 'language'): array
{
    $supported = ['sanskrit', 'hindi', 'gujarati', 'awadhi', 'braj', 'prakrit'];
    $policies = ['language', 'final', 'none'];
    $lang = strtolower($language);
    $pol = strtolower($schwaPolicy);
    if (! in_array($lang, $supported, true)) {
        throw new InvalidArgumentException("Unsupported G2P language: {$language}");
    }

    if (! in_array($pol, $policies, true)) {
        throw new InvalidArgumentException("Unsupported schwa policy: {$schwaPolicy}");
    }

    $scalarRes = inspectUnicodeScalars($text);
    if ($scalarRes['scalars'] === null) {
        return [
            'original' => $text,
            'status' => 'unavailable',
            'reason' => 'Invalid Unicode scalar input',
            'language' => $lang,
            'schwaPolicy' => $pol,
            'notation' => 'phonemic',
            'ipa' => null,
            'words' => null,
            'ambiguityCount' => null,
            'provenance' => 'Panini Astadhyayi / Ohala (1977) / Cardona Gujarati Grammar',
        ];
    }

    $aksRes = inspectAksaras($text);
    $rawWords = [];
    $cur = [];
    foreach ($aksRes['units'] as $u) {
        if ($u['script'] === 'Devanagari' || $u['script'] === 'Gujarati') {
            $cur[] = $u;
        } elseif ($cur !== []) {
            $rawWords[] = $cur;
            $cur = [];
        }
    }

    if ($cur !== []) {
        $rawWords[] = $cur;
    }

    if ($rawWords === []) {
        return [
            'original' => $text,
            'status' => 'unavailable',
            'reason' => 'No Devanagari or Gujarati words present',
            'language' => $lang,
            'schwaPolicy' => $pol,
            'notation' => 'phonemic',
            'ipa' => null,
            'words' => [],
            'ambiguityCount' => 0,
            'provenance' => 'Panini Astadhyayi / Ohala (1977) / Cardona Gujarati Grammar',
        ];
    }

    $isDeletingLang = in_array($lang, ['hindi', 'gujarati'], true);
    $delFinal = $pol === 'final' || ($pol === 'language' && $isDeletingLang);
    $delMedial = $pol === 'language' && $isDeletingLang;

    $wordEntries = [];
    $allIpaWords = [];
    $totalAmbiguities = 0;
    foreach ($rawWords as $wUnits) {
        $parsed = array_map(static fn(array $u): array => parseG2pAksaraIpa($u['text'], $lang), $wUnits);
        $m = count($wUnits);
        $deleted = array_fill(0, $m, false);
        if ($delFinal && $m >= 2) {
            $last = $parsed[$m - 1];
            if ($last['hasInherent'] && $wUnits[$m - 1]['conjunctBonds'] === 0 && ! $last['hasNasal'] && ! $last['hasVisarga'] && $last['onsetIpa'] !== '') {
                $deleted[$m - 1] = true;
            }
        }

        if ($delMedial && $m >= 3) {
            for ($idx = 1; $idx < $m - 1; ++$idx) {
                $c = $parsed[$idx];
                $p = $parsed[$idx - 1];
                $nx = $parsed[$idx + 1];
                if ($c['hasInherent'] && $wUnits[$idx]['conjunctBonds'] === 0 && ! $c['hasNasal'] && ! $c['hasVisarga'] && ! $deleted[$idx - 1] && ($p['hasInherent'] || $p['hasExplicit']) && $nx['hasExplicit'] && ! $deleted[$idx + 1]) {
                    $deleted[$idx] = true;
                }
            }
        }

        $sylIpa = [];
        $wordAlts = [];
        $wordReasons = [];
        for ($idx = 0; $idx < $m; ++$idx) {
            $item = $parsed[$idx];
            array_push($wordAlts, ...$item['alts']);
            array_push($wordReasons, ...$item['reasons']);
            if ($deleted[$idx] || ($item['vowelIpa'] === '' && $item['onsetIpa'] !== '')) {
                if ($sylIpa !== []) {
                    $sylIpa[count($sylIpa) - 1] .= $item['onsetIpa'];
                } else {
                    $sylIpa[] = $item['onsetIpa'];
                }
            } else {
                $sylIpa[] = $item['onsetIpa'] . $item['vowelIpa'];
            }
        }

        $joined = implode('.', $sylIpa);
        $uniqueReasons = array_values(array_unique($wordReasons));
        $uniqueAlts = array_values(array_unique($wordAlts));
        if ($uniqueReasons !== []) {
            ++$totalAmbiguities;
        }

        $wordText = implode('', array_map(static fn(array $u): string => $u['text'], $wUnits));
        $wordEntries[] = [
            'word' => $wordText,
            'ipa' => "/{$joined}/",
            'syllables' => $sylIpa,
            'alternatives' => $uniqueAlts,
            'ambiguousReasons' => $uniqueReasons,
        ];
        $allIpaWords[] = $joined;
    }

    $hasAmbig = $totalAmbiguities > 0;

    return [
        'original' => $text,
        'status' => $hasAmbig ? 'uncertain' : 'observed',
        'reason' => $hasAmbig ? 'One or more segments carry profile or lexical ambiguity' : null,
        'language' => $lang,
        'schwaPolicy' => $pol,
        'notation' => 'phonemic',
        'ipa' => '/' . implode(' ', $allIpaWords) . '/',
        'words' => $wordEntries,
        'ambiguityCount' => $totalAmbiguities,
        'provenance' => 'Panini Astadhyayi / Ohala (1977) / Cardona Gujarati Grammar',
    ];
}

/**
 * @return array<string, mixed>
 */
function brahmic_to_ipa(string $text, string $language = 'sanskrit', string $schwaPolicy = 'language'): array
{
    return brahmicToIpa($text, $language, $schwaPolicy);
}
