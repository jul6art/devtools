<?php

declare(strict_types=1);

namespace Jul6Art\DevTools\Project;

use Symfony\Component\Process\Process;

/**
 * Installs and removes the DevTools blocks of a project's git hooks (ADR-0017).
 *
 * ⚠️ A hook that already exists is never overwritten: the block is appended between two markers and
 * removed at the byte on uninstall. Someone else's `pre-commit` is someone else's work.
 *
 * The DevTools they run is the project's (`vendor/bin/devtools`), else the one on the PATH.
 *
 * ⚠️ The hooks it writes never block a commit for a technical reason — DevTools missing, PHP missing,
 * project without `.devtools/`. A gate that stops the work because of itself is a gate that gets
 * uninstalled, and with it the one thing that kept the documentation honest.
 */
final readonly class GitHooks
{
    public const string BEGIN = '# >>> devtools >>>';

    public const string END = '# <<< devtools <<<';

    private const array HOOKS = ['pre-commit', 'post-merge', 'post-checkout'];

    public function __construct(private string $binary = 'vendor/bin/devtools')
    {
    }

    /**
     * @return list<string> the hooks it wrote, relative to the project
     */
    public function install(ProjectRoot $root, bool $strict = false): array
    {
        $directory = self::directory($root);

        if (null === $directory) {
            return [];
        }

        if (!is_dir($directory)) {
            mkdir($directory, 0o777, true);
        }

        $written = [];

        foreach (self::HOOKS as $hook) {
            $file = $directory.'/'.$hook;
            $existing = is_file($file) ? (string) file_get_contents($file) : '';
            $block = self::BEGIN."\n".$this->body($hook, $strict).self::END."\n";

            $content = match (true) {
                '' === trim($existing) => "#!/bin/sh\n".$block,
                // A callback, not a replacement string: the block's `$1`, `$2` and `$3` are the hook's
                // arguments, which a replacement string would read as groups of the expression and empty.
                str_contains($existing, self::BEGIN) => (string) preg_replace_callback('/'.preg_quote(self::BEGIN, '/').'.*?'.preg_quote(self::END, '/')."\n?/s", static fn (): string => $block, $existing),
                default => rtrim($existing, "\n")."\n\n".$block,
            };

            file_put_contents($file, $content);
            chmod($file, 0o755);
            $written[] = $hook;
        }

        return $written;
    }

    /**
     * @return list<string> the hooks it cleaned
     */
    public function uninstall(ProjectRoot $root): array
    {
        $directory = self::directory($root);

        if (null === $directory) {
            return [];
        }

        $cleaned = [];

        foreach (self::HOOKS as $hook) {
            $file = $directory.'/'.$hook;

            if (!is_file($file)) {
                continue;
            }

            $content = (string) file_get_contents($file);

            if (!str_contains($content, self::BEGIN)) {
                continue;
            }

            $without = (string) preg_replace('/\n*'.preg_quote(self::BEGIN, '/').'.*?'.preg_quote(self::END, '/')."\n?/s", '', $content);

            // A hook that held nothing but our block is one we created: it goes away with it.
            if ('' === trim(str_replace('#!/bin/sh', '', $without))) {
                unlink($file);
            } else {
                file_put_contents($file, rtrim($without, "\n")."\n");
            }

            $cleaned[] = $hook;
        }

        return $cleaned;
    }

    /**
     * `core.hooksPath` when the project configured one — a repository that moved its hooks elsewhere
     * would otherwise get them installed where git never looks.
     */
    private static function directory(ProjectRoot $root): ?string
    {
        $process = new Process(['git', 'rev-parse', '--git-path', 'hooks'], $root->path);

        try {
            $process->run();
        } catch (\Throwable) {
            return null;
        }

        if (!$process->isSuccessful()) {
            return null;
        }

        $path = trim($process->getOutput());

        return str_starts_with($path, '/') ? $path : $root->path.'/'.$path;
    }

    private function body(string $hook, bool $strict): string
    {
        // Without DevTools in the project (no Composer: a Rust, Swift or Python project), the one installed
        // globally, on the PATH; without either, the commit goes through.
        $guard = <<<SH
            DEVTOOLS="\${DEVTOOLS:-{$this->binary}}"
            if [ ! -x "\$DEVTOOLS" ] && ! command -v "\$DEVTOOLS" >/dev/null 2>&1; then
                DEVTOOLS=devtools
                command -v "\$DEVTOOLS" >/dev/null 2>&1 || exit 0
            fi
            if [ ! -d .devtools ]; then
                exit 0
            fi

            SH;

        return $guard.match ($hook) {
            // ⚠️ The check warns and lets the commit through unless --strict was asked for: a
            // documentation gate that blocks a commit is the first thing a team disables.
            'pre-commit' => $strict
                ? "\$DEVTOOLS workflows:check || exit 1\n"
                : "\$DEVTOOLS workflows:check || echo '/!\\ the workflow documentation has drifted: devtools workflows:diff' >&2\nexit 0\n",
            // The facts follow a branch that moves. A fresh clone or worktree (the previous HEAD is the null
            // commit) holds the facts its commit was given: inspecting there would only write what another
            // DevTools version thinks and leave the new checkout modified. A file checked out ($3 = 0), or a
            // branch created where HEAD is, moves nothing either.
            'post-checkout' => <<<'SH'
                case "$1" in *[!0]*) ;; *) exit 0 ;; esac
                if [ "$3" != 1 ] || [ "$1" = "$2" ]; then
                    exit 0
                fi
                $DEVTOOLS workflows:inspect --no-ai >/dev/null 2>&1 || true
                exit 0

                SH,
            default => "\$DEVTOOLS workflows:inspect --no-ai >/dev/null 2>&1 || true\nexit 0\n",
        };
    }
}
