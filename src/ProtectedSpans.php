<?php

declare(strict_types=1);

namespace Lipimala;

use InvalidArgumentException;

require_once __DIR__ . '/Unicode.php';
require_once __DIR__ . '/TextInspection.php';
require_once __DIR__ . '/IndicInspection.php';
require_once __DIR__ . '/Transliteration.php';
require_once __DIR__ . '/DevaGujrConverter.php';

/**
 * Convert non-protected spans while preserving protected spans verbatim with scalar alignment.
 *
 * @param list<list<int>>|null $protectedRanges
 *
 * @return array<string, mixed>
 */
function convertWithProtectedSpans(
    string $text,
    string $target,
    ?array $protectedRanges = null,
    string $openDelimiter = '[[',
    string $closeDelimiter = ']]',
    string $escape = '\\',
): array {
    $targets = [
        'deva_to_latn_iast' => static fn(string $s): string => toCanonicalIastFromDevanagari($s),
        'gujr_to_latn_iast' => static fn(string $s): string => toCanonicalIastFromGujarati($s),
        'deva_to_gujr' => static fn(string $s): string => toCanonicalGujaratiFromDevanagari($s),
        'gujr_to_deva' => static fn(string $s): string => toCanonicalDevanagariFromGujarati($s),
        'latn_iast_to_deva' => static fn(string $s): string => toDevanagariFromIast($s),
        'latn_iast_to_gujr' => static fn(string $s): string => toGujaratiFromIast($s),
        'deva_to_plain_english' => static fn(string $s): string => toPlainEnglishFromDevanagari($s),
        'gujr_to_plain_english' => static fn(string $s): string => toPlainEnglishFromGujarati($s),
    ];
    if (! array_key_exists($target, $targets)) {
        throw new InvalidArgumentException("Unsupported conversion target: {$target}");
    }

    $srcRes = inspectUnicodeScalars($text);
    $scalars = $srcRes['scalars'];
    if ($scalars === null) {
        return [
            'original' => $text,
            'rendered' => null,
            'target' => $target,
            'status' => 'unavailable',
            'reason' => 'Invalid Unicode scalar input',
            'issueOffset' => null,
            'sourceScalarCount' => null,
            'renderedScalarCount' => null,
            'spans' => null,
            'scalarPartition' => null,
        ];
    }

    $n = count($scalars);
    $rawSegments = [];
    if ($protectedRanges !== null) {
        if (! array_is_list($protectedRanges)) {
            throw new InvalidArgumentException('protectedRanges must be a list of [start, end] pairs or null');
        }

        $prevEnd = 0;
        foreach ($protectedRanges as $item) {
            if (! is_array($item) || ! array_is_list($item) || count($item) !== 2) {
                throw new InvalidArgumentException('Each protected range must be a [start, end] pair');
            }

            [$start, $end] = $item;
            if (! is_int($start) || ! is_int($end) || $start < $prevEnd || $end < $start || $end > $n) {
                throw new InvalidArgumentException('Protected ranges must be sorted, non-overlapping scalar intervals');
            }

            if ($start > $prevEnd) {
                $rawSegments[] = [
                    'kind' => 'convertible',
                    'text' => Unicode::fromCodePoints(array_slice($scalars, $prevEnd, $start - $prevEnd)),
                    'originalStart' => $prevEnd,
                    'originalEnd' => $start,
                ];
            }

            if ($end > $start) {
                $rawSegments[] = [
                    'kind' => 'protected',
                    'text' => Unicode::fromCodePoints(array_slice($scalars, $start, $end - $start)),
                    'originalStart' => $start,
                    'originalEnd' => $end,
                ];
            }

            $prevEnd = $end;
        }

        if ($prevEnd < $n) {
            $rawSegments[] = [
                'kind' => 'convertible',
                'text' => Unicode::fromCodePoints(array_slice($scalars, $prevEnd, $n - $prevEnd)),
                'originalStart' => $prevEnd,
                'originalEnd' => $n,
            ];
        }
    } else {
        $parsed = parseProtectedSpans($text, $openDelimiter, $closeDelimiter, $escape);
        if ($parsed['status'] !== 'observed') {
            return [
                'original' => $text,
                'rendered' => null,
                'target' => $target,
                'status' => 'unavailable',
                'reason' => $parsed['reason'],
                'issueOffset' => $parsed['issueOffset'],
                'sourceScalarCount' => $n,
                'renderedScalarCount' => null,
                'spans' => null,
                'scalarPartition' => null,
            ];
        }

        $rawSegments = $parsed['spans'];
    }

    $converter = $targets[$target];
    $renderedParts = '';
    $spans = [];
    $partition = [];
    $outCursor = 0;
    foreach ($rawSegments as $seg) {
        $segText = $seg['text'];
        $outText = $seg['kind'] === 'protected' ? $segText : $converter($segText);
        $outLen = count(Unicode::codePoints($outText));
        $spans[] = [
            'kind' => $seg['kind'],
            'sourceText' => $segText,
            'renderedText' => $outText,
            'originalStart' => $seg['originalStart'],
            'originalEnd' => $seg['originalEnd'],
            'renderedStart' => $outCursor,
            'renderedEnd' => $outCursor + $outLen,
        ];
        if ($seg['originalEnd'] > $seg['originalStart'] || $outLen > 0) {
            $partition[] = [$seg['originalStart'], $seg['originalEnd'], $outCursor, $outCursor + $outLen];
        }

        $renderedParts .= $outText;
        $outCursor += $outLen;
    }

    return [
        'original' => $text,
        'rendered' => $renderedParts,
        'target' => $target,
        'status' => 'observed',
        'reason' => null,
        'issueOffset' => null,
        'sourceScalarCount' => $n,
        'renderedScalarCount' => $outCursor,
        'spans' => $spans,
        'scalarPartition' => $partition,
    ];
}

/**
 * @param list<list<int>>|null $protectedRanges
 *
 * @return array<string, mixed>
 */
function convert_with_protected_spans(
    string $text,
    string $target,
    ?array $protectedRanges = null,
    string $openDelimiter = '[[',
    string $closeDelimiter = ']]',
    string $escape = '\\',
): array {
    return convertWithProtectedSpans($text, $target, $protectedRanges, $openDelimiter, $closeDelimiter, $escape);
}
