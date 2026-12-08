<?php

declare(strict_types=1);

namespace Lipimala;

use InvalidArgumentException;

require_once __DIR__ . '/Unicode.php';
require_once __DIR__ . '/TextInspection.php';

/**
 * @return array<string, array<string, mixed>>
 */
function catalogProfilesMap(): array
{
    $profiles = [
        'sanskrit' => [
            'id' => 'sanskrit', 'kind' => 'language', 'status' => 'observed', 'curatedRules' => true,
            'script' => 'Devanagari', 'period' => 'classical', 'schwaPolicy' => 'none',
            'anusvaraAddsWeight' => true, 'vowelLengthContrast' => true,
            'primaryCitations' => ['Panini Astadhyayi', 'Unicode 18.0.0 Ch. 12'],
        ],
        'hindi' => [
            'id' => 'hindi', 'kind' => 'language', 'status' => 'observed', 'curatedRules' => true,
            'script' => 'Devanagari', 'period' => 'modern', 'schwaPolicy' => 'language',
            'anusvaraAddsWeight' => true, 'vowelLengthContrast' => true,
            'primaryCitations' => ['Ohala (1977)', 'Narasimhan, Sproat & Kiraz', 'Central Hindi Directorate'],
        ],
        'gujarati' => [
            'id' => 'gujarati', 'kind' => 'language', 'status' => 'observed', 'curatedRules' => true,
            'script' => 'Gujarati', 'period' => 'modern', 'schwaPolicy' => 'language',
            'anusvaraAddsWeight' => true, 'vowelLengthContrast' => false,
            'primaryCitations' => ['Cardona Gujarati Reference Grammar', 'Sarth Gujarati Jodanikosh'],
        ],
        'awadhi' => [
            'id' => 'awadhi', 'kind' => 'language', 'status' => 'observed', 'curatedRules' => true,
            'script' => 'Devanagari', 'period' => 'historical-classical', 'schwaPolicy' => 'none',
            'anusvaraAddsWeight' => true, 'vowelLengthContrast' => true,
            'primaryCitations' => ['Unicode 18.0.0 Ch. 12', 'Classical Awadhi Orthography'],
        ],
        'braj' => [
            'id' => 'braj', 'kind' => 'language', 'status' => 'observed', 'curatedRules' => true,
            'script' => 'Devanagari', 'period' => 'historical-classical', 'schwaPolicy' => 'none',
            'anusvaraAddsWeight' => true, 'vowelLengthContrast' => true,
            'primaryCitations' => ['Classical Braj Bhasha Orthography', 'Unicode 18.0.0 Ch. 12'],
        ],
        'prakrit' => [
            'id' => 'prakrit', 'kind' => 'language', 'status' => 'observed', 'curatedRules' => true,
            'script' => 'Devanagari', 'period' => 'historical-classical', 'schwaPolicy' => 'none',
            'anusvaraAddsWeight' => true, 'vowelLengthContrast' => true,
            'primaryCitations' => ['Classical Prakrit Orthography', 'IAST/ISO 15919'],
        ],
        'strictIast' => [
            'id' => 'strictIast', 'kind' => 'latin-scheme', 'status' => 'observed', 'curatedRules' => true,
            'script' => 'Latin', 'period' => 'scholarly-sanskrit', 'renderingIsInjective' => true,
            'primaryCitations' => ['IAST (Geneva 1894 / Athens 1912)', 'ALA-LC Sanskrit 2012'],
        ],
        'iso15919Core' => [
            'id' => 'iso15919Core', 'kind' => 'latin-scheme', 'status' => 'observed', 'curatedRules' => true,
            'script' => 'Latin', 'period' => 'modern-pan-indic', 'renderingIsInjective' => true,
            'primaryCitations' => ['ISO 15919:2001'],
        ],
        'extendedIndic' => [
            'id' => 'extendedIndic', 'kind' => 'latin-scheme', 'status' => 'observed', 'curatedRules' => true,
            'script' => 'Latin', 'period' => 'extended-indic-vedic-khoja', 'renderingIsInjective' => true,
            'primaryCitations' => ['ISO 15919:2001', 'Unicode 18.0.0', 'L2/15-103'],
        ],
        'harvardKyoto' => [
            'id' => 'harvardKyoto', 'kind' => 'latin-scheme', 'status' => 'observed', 'curatedRules' => true,
            'script' => 'Latin', 'period' => 'ascii-scholarly', 'renderingIsInjective' => false,
            'primaryCitations' => ['Harvard-Kyoto ASCII Convention'],
        ],
        'itrans' => [
            'id' => 'itrans', 'kind' => 'latin-scheme', 'status' => 'observed', 'curatedRules' => true,
            'script' => 'Latin', 'period' => 'ascii-transliteration', 'renderingIsInjective' => false,
            'primaryCitations' => ['ITRANS 5.30 Specification'],
        ],
        'hunterian' => [
            'id' => 'hunterian', 'kind' => 'latin-scheme', 'status' => 'observed', 'curatedRules' => true,
            'script' => 'Latin', 'period' => 'readable-colonial-standard', 'renderingIsInjective' => false,
            'primaryCitations' => ['Hunterian / Survey of India Transliteration'],
        ],
        'plainEnglish' => [
            'id' => 'plainEnglish', 'kind' => 'latin-scheme', 'status' => 'observed', 'curatedRules' => true,
            'script' => 'Latin', 'period' => 'readable-natural', 'renderingIsInjective' => false,
            'primaryCitations' => ['lipimala Natural Readable Profile'],
        ],
    ];
    $uncurated = [
        ['pali', 'Devanagari', 'historical-classical'],
        ['apabhramsha', 'Devanagari', 'historical-classical'],
        ['sadhukkari', 'Devanagari', 'historical-mixed'],
        ['rajasthani', 'Devanagari', 'regional-modern-historical'],
        ['bhojpuri', 'Devanagari', 'regional-modern'],
        ['maithili', 'Devanagari', 'regional-modern'],
        ['haryanvi', 'Devanagari', 'regional-modern'],
        ['bundeli', 'Devanagari', 'regional-modern'],
        ['magahi', 'Devanagari', 'regional-modern'],
        ['chhattisgarhi', 'Devanagari', 'regional-modern'],
        ['marathi', 'Devanagari', 'modern'],
        ['konkani', 'Devanagari', 'modern'],
        ['sindhi-devanagari', 'Devanagari', 'modern'],
        ['kashmiri-devanagari', 'Devanagari', 'modern'],
        ['nepali', 'Devanagari', 'modern'],
        ['gujarati-khoja', 'Gujarati', 'historical-islamic-liturgical'],
        ['gujarati-dialectal', 'Gujarati', 'regional-modern'],
    ];
    foreach ($uncurated as [$vid, $vscript, $vperiod]) {
        $profiles[$vid] = [
            'id' => $vid,
            'kind' => 'language-variety',
            'status' => 'uncertain',
            'curatedRules' => false,
            'reason' => 'Curated dialect/period phonology and schwa rules pending sourced validation',
            'script' => $vscript,
            'period' => $vperiod,
            'schwaPolicy' => null,
            'anusvaraAddsWeight' => null,
            'vowelLengthContrast' => null,
            'primaryCitations' => ['Unicode 18.0.0 Ch. 12'],
        ];
    }

    return $profiles;
}

/**
 * List all registered language, variety, and Latin scheme profiles.
 *
 * @return array<string, mixed>
 */
function listProfiles(): array
{
    $profiles = array_values(catalogProfilesMap());
    $curated = 0;
    foreach ($profiles as $p) {
        if ($p['curatedRules']) {
            ++$curated;
        }
    }

    return [
        'status' => 'observed',
        'profileCount' => count($profiles),
        'curatedCount' => $curated,
        'uncuratedCount' => count($profiles) - $curated,
        'profiles' => $profiles,
    ];
}

/**
 * @return array<string, mixed>
 */
function list_profiles(): array
{
    return listProfiles();
}

/**
 * Look up a formal Class B/C profile entry by name.
 *
 * @return array<string, mixed>
 */
function getProfile(string $name): array
{
    $profiles = catalogProfilesMap();
    $key = trim($name);
    if (array_key_exists($key, $profiles)) {
        return $profiles[$key];
    }

    $lower = strtolower($key);
    foreach ($profiles as $pid => $entry) {
        if (strtolower($pid) === $lower) {
            return $entry;
        }
    }

    return [
        'id' => $name,
        'kind' => null,
        'status' => 'unavailable',
        'curatedRules' => false,
        'reason' => "Unknown profile: {$name}",
        'primaryCitations' => [],
    ];
}

/**
 * @return array<string, mixed>
 */
function get_profile(string $name): array
{
    return getProfile($name);
}

/**
 * Detect all cataloged character-level script traps and non-1:1 Unicode extensions.
 *
 * @return array<string, mixed>
 */
function inspectScriptTraps(string $text): array
{
    $scalarRes = inspectUnicodeScalars($text);
    $scalars = $scalarRes['scalars'];
    if ($scalars === null) {
        return [
            'original' => $text,
            'status' => 'unavailable',
            'reason' => 'Invalid Unicode scalar input',
            'trapCount' => null,
            'traps' => null,
            'provenance' => 'Unicode 18.0.0 / ISO 15919 / ALA-LC / L2-15-103',
        ];
    }

    $defs = [
        [[0x0979, 0x0AF9], 'avestan-zha-zhe', 'info', 'Avestan ZHA/ZHE (/ʒ/) paired across Devanagari and Gujarati; outside classical IAST.', 'Maps to zh in extended Latin and pairs U+0979 <-> U+0AF9.'],
        [[0x097A], 'heavy-ya-jjya', 'warning', 'Devanagari heavy YA (U+097A) has no universal Gujarati or IAST counterpart.', 'Pragmatic fallback to Gujarati ય़ / ય when exact recovery is not active.'],
        [[0x097D, 0x093D, 0x0ABD], 'glottal-stop-vs-avagraha', 'warning', 'U+097D is Limbu glottal stop /ʔ/, whereas U+093D/U+0ABD are Sanskrit avagraha elision signs.', 'Gujarati has no dedicated glottal stop and falls back pragmatically to ઽ.'],
        [[0x0978], 'marwari-dda', 'warning', 'Marwari DDA (U+0978, /ɖ/) contrasts with flapped ड (/ɽ/) in Marwari orthography.', 'Pragmatic Gujarati fallback is ડ, which collapses the Marwari contrast.'],
        [[0x097B, 0x097C, 0x097E, 0x097F, 0x11B0A], 'sindhi-implosives', 'warning', 'Sindhi implosives (U+097B..U+097F, U+11B0A) have no dedicated Gujarati atomic code points.', 'Pragmatic fallback uses Gujarati base + nukta (ગ઼, જ઼, ડ઼, બ઼).'],
        [[0x0904, 0x090D, 0x090E, 0x0911, 0x0912, 0x0945, 0x0946, 0x0949, 0x094A, 0x0972, 0x0A8D, 0x0A91, 0x0AC5, 0x0AC9], 'candra-vs-short-e-o', 'warning', 'Candra E/O (ऍ/ॅ/ઍ/ૅ = ê, ऑ/ॉ/ઑ/ૉ = ô) mark vowel quality, unlike Dravidian/Kashmiri short ऎ/ऒ (e/o) and Awadhi ऄ (short e).', 'Short ऎ/ऒ fall back pragmatically to એ/ઓ in Gujarati.'],
        [range(0xA8E0, 0xA8E9), 'samaveda-combining-digits', 'warning', 'U+A8E0..U+A8E9 are combining Samaveda cantillation marks, never cardinal numerals.', 'Preserved as Vedic annotations; never converted as digits.'],
        [array_merge(range(0x0966, 0x096F), range(0x0AE6, 0x0AEF)), 'script-numerals', 'info', 'Script-specific cardinal digits (०-९ / ૦-૯) follow explicit digit conversion policy.', 'Converted or preserved according to IndicScriptDigitPolicy.'],
        [range(0xA8F2, 0xA8F7), 'extended-nasalization-signs', 'warning', 'Devanagari Extended nasalization signs (U+A8F2..U+A8F7) encode recitational distinctions not 1:1 with ઁ/ં.', 'Pragmatic fallback to Gujarati ં / ઁ when converting directly.'],
        [array_merge([0x0951, 0x0952, 0x1CDA], range(0x1CD0, 0x1CE8)), 'shared-vedic-marks', 'info', 'U+0951/U+0952 and Vedic Extensions are shared across Devanagari and Gujarati; Samavedic melody is not recoverable from plain text alone.', 'Preserved across Devanagari and Gujarati; mapped to combining accents in IAST.'],
        [[0x0950, 0x0AD0, 0xA8FD], 'om-sign-vs-syllable', 'info', 'Dedicated Om signs (ॐ/ૐ/ꣽ) are distinct from ordinary oṃ sequences unless edition policy equates them.', 'Jain Om (ꣽ) falls back to ૐ/oṃ.'],
        [array_merge([0x0929, 0x0931, 0x0934], range(0x0958, 0x095F)), 'nuqta-canonical-exclusion', 'info', 'Precomposed Devanagari nukta code points decompose under UAX #15 NFC/NFD and never recompose in NFC.', 'Use exact-source metadata when precomposed vs decomposed code-point identity matters.'],
        [range(0x0AFA, 0x0AFF), 'gujarati-khoja-signs', 'warning', 'Khoja Arabic-transliteration signs (U+0AFA..U+0AFF) depend on declared Arabic convention; shadda (ૻ) does not delete inherent vowel.', 'Functional analogues only outside Gujarati Khoja texts.'],
        [[0x0900], 'inverted-candrabindu', 'info', 'Devanagari inverted candrabindu (U+0900) shares Latin nasalization token with U+0901.', 'Pragmatic Gujarati fallback to ઁ.'],
    ];

    $traps = [];
    foreach ($scalars as $idx => $cp) {
        $script = ($cp >= 0x0A80 && $cp <= 0x0AFF)
            ? 'Gujarati'
            : ((($cp >= 0x0900 && $cp <= 0x097F) || ($cp >= 0xA8E0 && $cp <= 0xA8FF) || ($cp >= 0x11B00 && $cp <= 0x11B5F)) ? 'Devanagari' : 'Inherited');
        foreach ($defs as [$cps, $trapId, $severity, $summary, $fallback]) {
            if (in_array($cp, $cps, true)) {
                $traps[] = [
                    'trapId' => $trapId,
                    'scalarOffset' => $idx,
                    'scalar' => Unicode::chr($cp),
                    'hex' => sprintf('U+%04X', $cp),
                    'script' => $script,
                    'severity' => $severity,
                    'summary' => $summary,
                    'pragmaticFallback' => $fallback,
                ];
            }
        }

        if (($cp === 0x093C || $cp === 0x0ABC) && $idx > 0) {
            $prev = $scalars[$idx - 1];
            $traps[] = [
                'trapId' => 'decomposed-nuqta',
                'scalarOffset' => $idx - 1,
                'scalar' => Unicode::chr($prev) . Unicode::chr($cp),
                'hex' => sprintf('U+%04X+U+%04X', $prev, $cp),
                'script' => $script,
                'severity' => 'info',
                'summary' => 'Decomposed base + nukta sequence; preserve sequence when bibliographic identity matters.',
                'pragmaticFallback' => 'Canonical UAX #15 form equals decomposed sequence for U+0958..U+095F.',
            ];
        }
    }

    return [
        'original' => $text,
        'status' => 'observed',
        'reason' => null,
        'trapCount' => count($traps),
        'traps' => $traps,
        'provenance' => 'Unicode 18.0.0 / ISO 15919 / ALA-LC / L2-15-103',
    ];
}

/**
 * @return array<string, mixed>
 */
function inspect_script_traps(string $text): array
{
    return inspectScriptTraps($text);
}

/**
 * Resolve cross-scheme Latin sequence collisions (ṛ, ḷ, ḻ, e, o, k͟h, ġ, ẏ, ṃ, ṁ).
 *
 * @return array<string, mixed>
 */
function resolveLatinCollision(string $token, ?string $scheme = null): array
{
    $collisions = [
        'ṛ' => [
            'strictIast' => ['devanagari' => 'ऋ', 'gujarati' => 'ઋ', 'role' => 'vocalic-r'],
            'iso15919Core' => ['devanagari' => 'ड़', 'gujarati' => 'ડ઼', 'role' => 'retroflex-flap'],
            'alaLcSanskrit' => ['devanagari' => 'ऋ', 'gujarati' => 'ઋ', 'role' => 'vocalic-r'],
        ],
        'ḷ' => [
            'strictIast' => ['devanagari' => 'ऌ', 'gujarati' => 'ઌ', 'role' => 'vocalic-l'],
            'iso15919Core' => ['devanagari' => 'ळ', 'gujarati' => 'ળ', 'role' => 'retroflex-lateral'],
            'alaLcSanskrit' => ['devanagari' => 'ऌ', 'gujarati' => 'ઌ', 'role' => 'vocalic-l'],
        ],
        'ḻ' => [
            'strictIast' => null,
            'iso15919Core' => ['devanagari' => 'ऴ', 'gujarati' => 'ળ઼', 'role' => 'retroflex-approximant'],
            'alaLcSanskrit' => ['devanagari' => 'ळ', 'gujarati' => 'ળ', 'role' => 'retroflex-lateral'],
        ],
        'e' => [
            'strictIast' => ['devanagari' => 'ए', 'gujarati' => 'એ', 'role' => 'standard-long-e'],
            'iso15919Core' => ['devanagari' => 'ऎ', 'gujarati' => 'એ', 'role' => 'short-e'],
            'alaLcSanskrit' => ['devanagari' => 'ए', 'gujarati' => 'એ', 'role' => 'standard-long-e'],
        ],
        'o' => [
            'strictIast' => ['devanagari' => 'ओ', 'gujarati' => 'ઓ', 'role' => 'standard-long-o'],
            'iso15919Core' => ['devanagari' => 'ऒ', 'gujarati' => 'ઓ', 'role' => 'short-o'],
            'alaLcSanskrit' => ['devanagari' => 'ओ', 'gujarati' => 'ઓ', 'role' => 'standard-long-o'],
        ],
        'k͟h' => [
            'strictIast' => null,
            'iso15919Core' => ['devanagari' => 'ख़', 'gujarati' => 'ખ઼', 'role' => 'velar-fricative'],
            'alaLcSanskrit' => null,
        ],
        'ġ' => [
            'strictIast' => null,
            'iso15919Core' => ['devanagari' => 'ग़', 'gujarati' => 'ગ઼', 'role' => 'uvular-fricative'],
            'alaLcSanskrit' => null,
        ],
        'ẏ' => [
            'strictIast' => null,
            'iso15919Core' => ['devanagari' => 'य़', 'gujarati' => 'ય઼', 'role' => 'heavy-ya-yya'],
            'alaLcSanskrit' => null,
        ],
        'ṃ' => [
            'strictIast' => ['devanagari' => 'ं', 'gujarati' => 'ં', 'role' => 'anusvara'],
            'iso15919Core' => ['devanagari' => 'ं', 'gujarati' => 'ં', 'role' => 'anusvara'],
            'alaLcSanskrit' => ['devanagari' => 'ं', 'gujarati' => 'ં', 'role' => 'anusvara'],
        ],
        'ṁ' => [
            'strictIast' => null,
            'iso15919Core' => ['devanagari' => 'ं', 'gujarati' => 'ં', 'role' => 'anusvara-iso'],
            'alaLcSanskrit' => null,
        ],
    ];

    $normTok = Unicode::nfc(Unicode::lower(trim($token)));
    if (! array_key_exists($normTok, $collisions)) {
        return [
            'token' => $token,
            'scheme' => $scheme,
            'kind' => 'unavailable',
            'reason' => "Token not in cataloged collision set: {$token}",
            'resolved' => null,
            'candidates' => null,
        ];
    }

    $mapping = $collisions[$normTok];
    if ($scheme !== null) {
        if (! in_array($scheme, ['strictIast', 'iso15919Core', 'alaLcSanskrit'], true)) {
            throw new InvalidArgumentException("Unsupported scheme: {$scheme}");
        }

        $entry = $mapping[$scheme];
        if ($entry === null) {
            return [
                'token' => $token,
                'scheme' => $scheme,
                'kind' => 'N/A',
                'reason' => "Token {$normTok} is not native to {$scheme}",
                'resolved' => null,
                'candidates' => $mapping,
            ];
        }

        return [
            'token' => $token,
            'scheme' => $scheme,
            'kind' => 'observed',
            'reason' => null,
            'resolved' => $entry,
            'candidates' => $mapping,
        ];
    }

    $distinct = [];
    foreach ($mapping as $v) {
        if ($v !== null) {
            $distinct[$v['devanagari'] . '|' . $v['role']] = true;
        }
    }

    if (count($distinct) === 1) {
        $only = null;
        foreach ($mapping as $v) {
            if ($v !== null) {
                $only = $v;
                break;
            }
        }

        return [
            'token' => $token,
            'scheme' => null,
            'kind' => 'observed',
            'reason' => null,
            'resolved' => $only,
            'candidates' => $mapping,
        ];
    }

    return [
        'token' => $token,
        'scheme' => null,
        'kind' => 'uncertain',
        'reason' => 'Token maps to different Indic characters across declared schemes',
        'resolved' => null,
        'candidates' => $mapping,
    ];
}

/**
 * @return array<string, mixed>
 */
function resolve_latin_collision(string $token, ?string $scheme = null): array
{
    return resolveLatinCollision($token, $scheme);
}
