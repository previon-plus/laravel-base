#!/usr/bin/env php
<?php

declare(strict_types=1);

// Diff-only, so pre-existing comments don't block unrelated changes.
const MAX_CONSECUTIVE_COMMENT_LINES = 3;

const BANNED_PHRASES = [
    'note that',
    'this function is responsible for',
    'this method is responsible for',
    'this class is responsible for',
    'it is worth noting',
    'in order to',
];

/** @return list<string> added lines, in file order */
function addedLines(string $file): array
{
    $diff = shell_exec('git diff --cached -U0 -- '.escapeshellarg($file));
    if (! is_string($diff) || $diff === '') {
        return [];
    }

    $added = [];
    foreach (explode("\n", $diff) as $line) {
        if (str_starts_with($line, '@@')) {
            // Break the run between hunks so scattered one-line docblocks in
            // unrelated parts of the file aren't merged into one fake block.
            $added[] = '';

            continue;
        }
        if (str_starts_with($line, '+++') || ! str_starts_with($line, '+')) {
            continue;
        }
        $added[] = substr($line, 1);
    }

    return $added;
}

/** @return list<string> every line of the file as currently staged */
function wholeFileLines(string $file): array
{
    $content = shell_exec('git show '.escapeshellarg(':'.$file));

    return is_string($content) ? explode("\n", $content) : [];
}

/** Structure never counts but never breaks a run, so the limit caps prose, not formatting. */
function commentLineKind(string $line): string
{
    $trimmed = trim($line);

    if ($trimmed === '' || $trimmed === '/**' || $trimmed === '/*' || $trimmed === '*/' || $trimmed === '*') {
        return $trimmed === '' ? 'code' : 'structural';
    }

    if (str_starts_with($trimmed, '#[')) {
        return 'code';
    }

    if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '#')) {
        return trim(ltrim($trimmed, '/#')) === '' ? 'structural' : 'prose';
    }

    if (str_starts_with($trimmed, '/*') || str_starts_with($trimmed, '*')) {
        $inner = trim((string) preg_replace('#^/?\*+|\*+/$#', '', $trimmed));

        return ($inner === '' || str_starts_with($inner, '@')) ? 'structural' : 'prose';
    }

    return 'code';
}

/** @param  list<string>  $lines */
function scanLines(array $lines, string $file): array
{
    $violations = [];
    $run = 0;

    foreach ($lines as $line) {
        $kind = commentLineKind($line);

        if ($kind === 'code') {
            $run = 0;

            continue;
        }

        $lower = mb_strtolower($line);
        foreach (BANNED_PHRASES as $phrase) {
            if (str_contains($lower, $phrase)) {
                $violations[] = sprintf('%s: comment uses banned phrase "%s": %s', $file, $phrase, trim($line));
            }
        }

        if ($kind !== 'prose') {
            continue;
        }

        $run++;
        if ($run === MAX_CONSECUTIVE_COMMENT_LINES + 1) {
            $violations[] = sprintf(
                '%s: comment block longer than %d prose lines - trim it to match this codebase\'s terse style (see CLAUDE.md Code Comments)',
                $file,
                MAX_CONSECUTIVE_COMMENT_LINES
            );
        }
    }

    return $violations;
}

$warnExisting = in_array('--warn-existing', $argv, true);
$files = array_values(array_filter(array_slice($argv, 1), fn ($arg) => $arg !== '--warn-existing'));

$allViolations = [];
foreach ($files as $file) {
    if (! is_file($file)) {
        continue;
    }
    $lines = $warnExisting ? wholeFileLines($file) : addedLines($file);
    $allViolations = array_merge($allViolations, scanLines($lines, $file));
}

if ($allViolations === []) {
    exit(0);
}

if ($warnExisting) {
    fwrite(STDOUT, "\n⚠️  Pre-existing comment smell in staged files (not blocking):\n\n");
    foreach ($allViolations as $violation) {
        fwrite(STDOUT, "  $violation\n");
    }
    fwrite(STDOUT, "\n");
    exit(0);
}

fwrite(STDERR, "\n❌ Comment smell check failed:\n\n");
foreach ($allViolations as $violation) {
    fwrite(STDERR, "  $violation\n");
}
fwrite(STDERR, "\nFix the flagged comments, then re-stage and commit.\n\n");
exit(1);
