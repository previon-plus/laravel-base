<?php

declare(strict_types=1);

namespace Previon\LaravelBase\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

/**
 * Writes the files the projects share into the project, or with --check reports every one that differs,
 * so a project that drifts from the package fails its pipeline instead of drifting unnoticed.
 */
class BaseCommand extends Command
{
    protected $signature = 'previon:base {--check : Report the shared files that differ, change nothing}';

    protected $description = 'Write the shared setup files into the project, or check them';

    /**
     * The worker files, each with the compose services that need it. A project without these services gets none of them.
     */
    private const WORKER_FILES = [
        'lagoon/horizon.dockerfile' => ['horizon'],
        'lagoon/scheduler.dockerfile' => ['scheduler'],
        'lagoon/worker-php.ini' => ['horizon', 'scheduler'],
        'lagoon/wait-for-valkey.sh' => ['horizon', 'scheduler'],
    ];

    public function handle(): int
    {
        return $this->option('check') ? $this->check() : $this->write();
    }

    private function write(): int
    {
        $written = $this->driftedTemplates();

        foreach ($written as $template) {
            $target = base_path($template->getRelativePathname());

            File::ensureDirectoryExists(dirname($target));
            File::put($target, $this->contents($template));

            // Composer may unpack the package without file modes, and the projects track their hooks as 755.
            if (str_starts_with($template->getRelativePathname(), '.husky/')) {
                chmod($target, 0755);
            }
        }

        if ($written === []) {
            $this->info('The shared files already match previon/laravel-base.');
        } else {
            $this->listFiles('Written:', $written);
        }

        return $this->reportSetupProblems('Still to do by hand:');
    }

    private function check(): int
    {
        $drifted = $this->driftedTemplates();

        if ($drifted !== []) {
            $this->listFiles('These files differ from previon/laravel-base. Run php artisan previon:base, or change them in the package:', $drifted, error: true);
        }

        $result = $this->reportSetupProblems('To do by hand:');

        if ($drifted === [] && $result === self::SUCCESS) {
            $this->info('The shared files match previon/laravel-base.');
        }

        return $drifted === [] ? $result : self::FAILURE;
    }

    /**
     * @param  list<SplFileInfo>  $templates
     */
    private function listFiles(string $heading, array $templates, bool $error = false): void
    {
        $error ? $this->error($heading) : $this->info($heading);

        foreach ($templates as $template) {
            $this->line("  {$template->getRelativePathname()}");
        }
    }

    private function reportSetupProblems(string $heading): int
    {
        $problems = $this->setupProblems();

        if ($problems === []) {
            return self::SUCCESS;
        }

        $this->error($heading);

        foreach ($problems as $problem) {
            $this->line("  {$problem}");
        }

        return self::FAILURE;
    }

    /**
     * @return list<SplFileInfo>
     */
    private function driftedTemplates(): array
    {
        return array_values(array_filter($this->templates(), fn (SplFileInfo $template): bool => ! $this->matches($template)));
    }

    /**
     * What previon:base cannot write itself, because the file belongs to the project.
     *
     * @return list<string>
     */
    private function setupProblems(): array
    {
        $problems = array_map(
            fn (string $file): string => "composer.json excludes {$file}, which previon/laravel-base does not ship.",
            $this->unknownExclusions(),
        );

        foreach ($this->lagoonFilesInNoImage() as $file) {
            $problems[] = "{$file} is in no image: copy it in one of the lagoon/*.dockerfile files.";
        }

        if (is_file(base_path('docker-compose.yml'))) {
            $problems[] = 'Rename docker-compose.yml to compose.yml, the name Compose has used since v2.';
        }

        $missingCommitlint = $this->missingCommitlintPackages();

        if ($missingCommitlint !== []) {
            $problems[] = 'package.json: add '.implode(' and ', $missingCommitlint).' to devDependencies, which .husky/commit-msg runs.';
        }

        if ($this->composeLacksRevalidation()) {
            $problems[] = 'compose.yml: set PHP_OPCACHE_REVALIDATE_FREQ: 0 in the environment the cli and php services share.';
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function lagoonFilesInNoImage(): array
    {
        $dockerfiles = File::glob(base_path('lagoon/*.dockerfile'));

        if ($dockerfiles === []) {
            return [];
        }

        $copies = implode("\n", array_map(File::get(...), $dockerfiles));

        return collect($this->templatePaths())
            ->filter(fn (string $file): bool => str_starts_with($file, 'lagoon/'))
            // A dockerfile is no file to copy, and the wait script runs from the source the cli image copies to /app.
            ->reject(fn (string $file): bool => str_ends_with($file, '.dockerfile') || $file === 'lagoon/wait-for-valkey.sh')
            ->reject(fn (string $file): bool => preg_match('/^\s*COPY\s+(--\S+\s+)*'.preg_quote($file, '/').'\s/m', $copies) === 1)
            ->values()
            ->all();
    }

    /**
     * opcache-overrides.ini keeps PHP's 2 seconds unless compose asks for 0, which only the local stack reads,
     * so an edited file shows on the next request locally and stays cached on Lagoon. The projects set it in the
     * x-environment block every service merges, and Symfony's YAML parser cannot read that anchor style, so the
     * line is matched as text.
     */
    private function composeLacksRevalidation(): bool
    {
        $compose = base_path('compose.yml');

        return is_file($compose)
            && preg_match('/^\s+PHP_OPCACHE_REVALIDATE_FREQ:\s*["\']?0["\']?\s*$/m', (string) file_get_contents($compose)) !== 1;
    }

    /**
     * @return list<string>
     */
    private function missingCommitlintPackages(): array
    {
        $package = base_path('package.json');
        if (! in_array('.husky/commit-msg', $this->templatePaths(), true) || ! is_file($package)) {
            return [];
        }

        $devDependencies = json_decode((string) file_get_contents($package), true)['devDependencies'] ?? [];

        return array_values(array_filter(
            ['@commitlint/cli', '@commitlint/config-conventional'],
            fn (string $name): bool => ! is_array($devDependencies) || ! array_key_exists($name, $devDependencies),
        ));
    }

    private function matches(SplFileInfo $template): bool
    {
        $target = base_path($template->getRelativePathname());

        return is_file($target) && file_get_contents($target) === $this->contents($template);
    }

    /**
     * A project that still allows PHP below 8.4 gets the variants/below-php-8.4 version of a file where one exists:
     * Pint running on 8.4 or later would otherwise write `new Foo()->bar()`, a parse error on 8.3.
     */
    private function contents(SplFileInfo $template): string
    {
        $variant = dirname(__DIR__, 2).'/variants/below-php-8.4/'.$template->getRelativePathname();

        return is_file($variant) && $this->allowsPhpBelow84() ? (string) file_get_contents($variant) : $template->getContents();
    }

    /**
     * Every version the require.php constraint names without < or != is a lower bound. Without a constraint the
     * project counts as allowing PHP below 8.4, the side on which nothing breaks.
     */
    private function allowsPhpBelow84(): bool
    {
        $composer = base_path('composer.json');
        $constraint = is_file($composer) ? (json_decode((string) file_get_contents($composer), true)['require']['php'] ?? null) : null;

        if (! is_string($constraint)) {
            return true;
        }

        preg_match_all('/(<=?|!=)?\s*v?(\d+)(?:\.(\d+))?(?:\.[\d*x]+)*/', $constraint, $versions, PREG_SET_ORDER);

        $lowerBounds = array_map(
            fn (array $version): string => $version[2].'.'.($version[3] ?? '0'),
            array_filter($versions, fn (array $version): bool => $version[1] === ''),
        );

        return $lowerBounds === [] || array_filter($lowerBounds, fn (string $version): bool => version_compare($version, '8.4', '<')) !== [];
    }

    /**
     * A misspelled exclusion would otherwise leave the file it meant unexcluded, or exclude nothing without a word.
     *
     * @return list<string>
     */
    private function unknownExclusions(): array
    {
        $shipped = array_map(fn (SplFileInfo $template): string => $template->getRelativePathname(), $this->allTemplates());

        return array_values(array_diff($this->exclusions(), $shipped));
    }

    /**
     * @return list<string>
     */
    private function exclusions(): array
    {
        $composer = base_path('composer.json');

        if (! is_file($composer)) {
            return [];
        }

        $except = json_decode((string) file_get_contents($composer), true)['extra']['previon-base']['except'] ?? [];

        return is_array($except) ? array_values(array_filter($except, is_string(...))) : [];
    }

    /**
     * @return list<SplFileInfo>
     */
    private function templates(): array
    {
        $exclusions = $this->exclusions();
        $services = $this->composeServices();

        return array_values(array_filter(
            $this->allTemplates(),
            fn (SplFileInfo $template): bool => ! in_array($template->getRelativePathname(), $exclusions, true)
                && $this->isNeeded($template->getRelativePathname(), $services),
        ));
    }

    /**
     * @return list<string>
     */
    private function templatePaths(): array
    {
        return array_map(fn (SplFileInfo $template): string => $template->getRelativePathname(), $this->templates());
    }

    /**
     * @param  list<string>  $services
     */
    private function isNeeded(string $file, array $services): bool
    {
        return ! array_key_exists($file, self::WORKER_FILES) || array_intersect(self::WORKER_FILES[$file], $services) !== [];
    }

    /**
     * The service names, matched as text for the same reason as in composeLacksRevalidation(): a key on its own line,
     * indented one level below "services:".
     *
     * @return list<string>
     */
    private function composeServices(): array
    {
        $compose = collect(['compose.yml', 'docker-compose.yml'])->map(base_path(...))->first(fn (string $file): bool => is_file($file));

        if ($compose === null || preg_match('/^services:\s*\n((?:[ \t]+.*\n|[ \t]*\n)*)/m', file_get_contents($compose)."\n", $block) !== 1) {
            return [];
        }

        preg_match('/^([ \t]+)\S/', $block[1], $indent);
        preg_match_all('/^'.preg_quote($indent[1] ?? '', '/').'([\w.-]+):\s*$/m', $block[1], $names);

        return $names[1];
    }

    /**
     * @return list<SplFileInfo>
     */
    private function allTemplates(): array
    {
        return array_values(File::allFiles(dirname(__DIR__, 2).'/templates', hidden: true));
    }
}
