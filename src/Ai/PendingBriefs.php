<?php

declare(strict_types=1);

namespace Jul6Art\DevTools\Ai;

use Jul6Art\DevTools\Tracking\DevToolsDirectory;

/**
 * The briefs waiting for Claude in `.devtools/pending/`, a folder git ignores (ADR-0004): the queue of the
 * machine it is on. It is said where it lives — by `workflows:apply` and at the start of a session — and never
 * in a file that is committed (ADR-0058).
 */
final readonly class PendingBriefs
{
    /**
     * @param array<string, int> $byKind the kind of brief (page, discovery, knowledge…) => how many, by kind
     */
    private function __construct(public array $byKind)
    {
    }

    public static function in(DevToolsDirectory $directory): self
    {
        $byKind = [];

        foreach (glob($directory->path('pending/*.brief.xml')) ?: [] as $brief) {
            $kind = explode('.', basename($brief), 2)[0];
            $byKind[$kind] = ($byKind[$kind] ?? 0) + 1;
        }

        ksort($byKind, \SORT_STRING);

        return new self($byKind);
    }

    public function count(): int
    {
        return array_sum($this->byKind);
    }

    /**
     * `41 page, 1 discovery`.
     */
    public function describe(): string
    {
        return implode(', ', array_map(static fn (string $kind, int $count): string => $count.' '.$kind, array_keys($this->byKind), $this->byKind));
    }
}
