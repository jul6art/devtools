<?php

declare(strict_types=1);

namespace Jul6Art\DevTools\Inspection\Model;

/**
 * A dependency the workflow relies on, referenced by package rather than by file (specs § 4.3 step 4):
 * a change of major version is a reason to rewrite, a change inside the package is not tracked.
 */
final readonly class PackageRef
{
    public string $name;

    public string $version;

    public function __construct(string $name, string $version)
    {
        $this->name = NonEmpty::string($name, 'package name');
        $this->version = NonEmpty::string($version, \sprintf('version of package "%s"', $this->name));
    }

    /**
     * The packages whose major version moved from one list to the other (ADR-0010 § 5) — the one rule the freshness
     * rewrites on and the gate reports (ADR-0046): a minor or a patch release changes nothing a page says, and a
     * package that comes or goes is no change of a page that never named it. Were the two to judge apart, a page kept
     * by the freshness would hold a fact the gate calls changed, and fail it until a `--force`.
     *
     * @param list<self> $before
     * @param list<self> $after
     *
     * @return list<array{self, self}> each package before, then after
     */
    public static function majorChanges(array $before, array $after): array
    {
        $previous = [];

        foreach ($before as $package) {
            $previous[$package->name] = $package;
        }

        $changes = [];

        foreach ($after as $package) {
            $was = $previous[$package->name] ?? null;

            if (null !== $was && self::major($was->version) !== self::major($package->version)) {
                $changes[] = [$was, $package];
            }
        }

        return $changes;
    }

    /**
     * Its first number; a version without one (`dev-main`) is compared as it is written.
     */
    private static function major(string $version): string
    {
        return 1 === preg_match('/(\d+)/', $version, $matches) ? $matches[1] : $version;
    }
}
