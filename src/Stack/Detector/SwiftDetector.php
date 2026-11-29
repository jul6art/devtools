<?php

declare(strict_types=1);

namespace Jul6Art\DevTools\Stack\Detector;

use Jul6Art\DevTools\Stack\StackProfile;

/**
 * Swift (ADR-0056): a SwiftPM package, an Xcode project, or an application assembled by a script — an
 * `Info.plist` beside a `Sources/` folder — left to the Claude path (ADR-0013).
 *
 * Only the directory examined is listed. The tools version of `Package.swift` is not kept: a stack's
 * version is its framework's, and Swift has none here.
 */
final readonly class SwiftDetector implements StackDetectorInterface
{
    /**
     * What Swift builds: SwiftPM's `.build/`, Xcode's `DerivedData/`.
     */
    private const array BUILT = ['.build', 'DerivedData'];

    #[\Override]
    public function detect(string $directory, string $root, array $excludes): ?StackProfile
    {
        $packageManager = $this->packageManagerIn($directory);

        if (null === $packageManager) {
            return null;
        }

        $sources = is_dir($directory.'/Sources') ? ['Sources'] : ['.'];
        $tests = is_dir($directory.'/Tests') ? ['Tests'] : [];

        return new StackProfile($root, 'swift', null, null, $packageManager, $sources, $tests, [...$excludes, ...self::BUILT], 'claude', 'swift');
    }

    #[\Override]
    public function projectName(string $directory): ?string
    {
        $file = $directory.'/Package.swift';

        return is_file($file) && 1 === preg_match('/Package\s*\(\s*name:\s*"([^"]+)"/', (string) file_get_contents($file), $matches) ? $matches[1] : null;
    }

    private function packageManagerIn(string $directory): ?string
    {
        return match (true) {
            is_file($directory.'/Package.swift') => 'swiftpm',
            $this->holdsAnXcodeProject($directory) => 'xcode',
            is_file($directory.'/Info.plist') && is_dir($directory.'/Sources') => 'none',
            default => null,
        };
    }

    private function holdsAnXcodeProject(string $directory): bool
    {
        return array_any(scandir($directory) ?: [], static fn (string $entry): bool => (str_ends_with($entry, '.xcodeproj') || str_ends_with($entry, '.xcworkspace')) && is_dir($directory.'/'.$entry));
    }
}
