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

    public function handle(): int
    {
        return $this->option('check') ? $this->check() : $this->write();
    }

    private function write(): int
    {
        foreach ($this->templates() as $template) {
            $target = base_path($template->getRelativePathname());

            File::ensureDirectoryExists(dirname($target));
            File::copy($template->getPathname(), $target);

            $this->line("  {$template->getRelativePathname()}");
        }

        $this->info('Shared files written.');

        return self::SUCCESS;
    }

    private function check(): int
    {
        $drifted = collect($this->templates())
            ->reject(fn (SplFileInfo $template): bool => $this->matches($template))
            ->map(fn (SplFileInfo $template): string => $template->getRelativePathname());

        $unknownExclusions = $this->unknownExclusions();
        $compose = $this->composeWithoutRevalidation();

        if ($drifted->isEmpty() && $unknownExclusions === [] && $compose === null) {
            $this->info('The shared files match previon/laravel-base.');

            return self::SUCCESS;
        }

        if ($drifted->isNotEmpty()) {
            $this->error('These files differ from previon/laravel-base. Run php artisan previon:base, or change them in the package:');
            $drifted->each(fn (string $file) => $this->line("  {$file}"));
        }

        if ($unknownExclusions !== []) {
            $this->error('composer.json excludes files previon/laravel-base does not ship:');
            collect($unknownExclusions)->each(fn (string $file) => $this->line("  {$file}"));
        }

        if ($compose !== null) {
            $this->error($compose);
        }

        return self::FAILURE;
    }

    /**
     * opcache-overrides.ini keeps PHP's 2 seconds unless compose asks for 0, which only the local stack reads,
     * so an edited file shows on the next request locally and stays cached on Lagoon. The projects set it in the
     * x-environment block every service merges, and Symfony's YAML parser cannot read that anchor style, so the
     * line is matched as text.
     */
    private function composeWithoutRevalidation(): ?string
    {
        $compose = base_path('compose.yml');

        if (! is_file($compose) || preg_match('/^\s+PHP_OPCACHE_REVALIDATE_FREQ:\s*["\']?0["\']?\s*$/m', (string) file_get_contents($compose)) === 1) {
            return null;
        }

        return 'compose.yml: set PHP_OPCACHE_REVALIDATE_FREQ: 0 in the environment the cli and php services share.';
    }

    private function matches(SplFileInfo $template): bool
    {
        $target = base_path($template->getRelativePathname());

        return is_file($target) && file_get_contents($target) === $template->getContents();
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

        return array_values(array_filter(
            $this->allTemplates(),
            fn (SplFileInfo $template): bool => ! in_array($template->getRelativePathname(), $exclusions, true),
        ));
    }

    /**
     * @return list<SplFileInfo>
     */
    private function allTemplates(): array
    {
        return array_values(File::allFiles(dirname(__DIR__, 2).'/templates', hidden: true));
    }
}
