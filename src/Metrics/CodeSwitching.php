<?php

declare(strict_types=1);

namespace Lipimala\Metrics;

use InvalidArgumentException;

/**
 * Language code-switch rate and independent script-transition rate on tagged tokens.
 *
 * @param list<array<string, mixed>> $tokens
 *
 * @return array<string, mixed>
 */
function codeSwitchRate(array $tokens): array
{
    if (! array_is_list($tokens)) {
        throw new InvalidArgumentException('Expected a list of token objects');
    }

    $langs = [];
    $scripts = [];
    $ambiguousCount = 0;
    $classifiedLangCount = 0;
    foreach ($tokens as $token) {
        if (! is_array($token) || array_is_list($token) && $token !== []) {
            throw new InvalidArgumentException('Each token must be an associative array');
        }

        $lang = $token['language'] ?? null;
        $script = $token['script'] ?? null;
        $ambiguous = $token['ambiguous'] ?? false;
        if (! is_bool($ambiguous)) {
            throw new InvalidArgumentException('Token ambiguous flag must be a boolean');
        }

        if ($lang !== null && (! is_string($lang) || $lang === '')) {
            throw new InvalidArgumentException('Token language must be a nonempty string or null');
        }

        if ($script !== null && (! is_string($script) || $script === '')) {
            throw new InvalidArgumentException('Token script must be a nonempty string or null');
        }

        if ($ambiguous) {
            ++$ambiguousCount;
            $langs[] = null;
        } elseif ($lang !== null) {
            ++$classifiedLangCount;
            $langs[] = $lang;
        } else {
            $langs[] = null;
        }

        $scripts[] = $script;
    }

    $compLang = 0;
    $langSwitches = 0;
    $compScript = 0;
    $scriptTransitions = 0;
    $count = count($tokens);
    for ($i = 0; $i < $count - 1; ++$i) {
        if ($langs[$i] !== null && $langs[$i + 1] !== null) {
            ++$compLang;
            if ($langs[$i] !== $langs[$i + 1]) {
                ++$langSwitches;
            }
        }

        if ($scripts[$i] !== null && $scripts[$i + 1] !== null) {
            ++$compScript;
            if ($scripts[$i] !== $scripts[$i + 1]) {
                ++$scriptTransitions;
            }
        }
    }

    $rate = $compLang > 0 ? (float) ($langSwitches / $compLang) : null;
    $scriptRate = $compScript > 0 ? (float) ($scriptTransitions / $compScript) : null;

    return [
        'kind' => $compLang > 0 ? 'observed' : 'unavailable',
        'value' => $rate,
        'reason' => $compLang > 0 ? null : 'No comparable adjacent classified language pairs',
        'scriptTransitionRate' => $scriptRate,
        'tokenCount' => $count,
        'classifiedLanguageTokens' => $classifiedLangCount,
        'ambiguousTokens' => $ambiguousCount,
        'comparableLanguagePairs' => $compLang,
        'languageSwitches' => $langSwitches,
        'comparableScriptPairs' => $compScript,
        'scriptTransitions' => $scriptTransitions,
        'unit' => 'adjacent token pair',
    ];
}

/**
 * @param list<array<string, mixed>> $tokens
 *
 * @return array<string, mixed>
 */
function code_switch_rate(array $tokens): array
{
    return codeSwitchRate($tokens);
}
