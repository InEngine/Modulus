<?php

namespace InEngine\Modulus\Ai;

use Illuminate\Support\Facades\Blade;
use InEngine\Modulus\Contracts\InstalledPackageLocator;
use InEngine\Modulus\ModuleRepository;
use Throwable;

/**
 * What a module does and how to work with it, for a developer's assistant.
 *
 * Laravel Boost only reads guidelines of packages the host requires itself. Modules that other modules bring
 * along, or that a merge file adds, are missing there. This reads them from the module.
 */
final class ModuleGuide
{
    public function __construct(
        private readonly ModuleRepository $modules,
        private readonly InstalledPackageLocator $packages,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        $list = [];
        foreach ($this->modules->all() as $package => $state) {
            $list[] = [
                'package' => $package,
                'enabled' => $this->modules->isEnabled($package),
                'version' => $this->packages->version($package),
                'about' => $state['capabilities']['description'] ?? null,
                'has_guideline' => $this->guideline($package) !== null,
                'skills' => array_keys($this->skills($package)),
            ];
        }

        return $list;
    }

    /**
     * @return array<string, mixed>|null Null for a package that is no module here
     */
    public function of(string $package): ?array
    {
        $state = $this->modules->all()[$package] ?? null;
        if ($state === null) {
            return null;
        }

        return [
            'package' => $package,
            'enabled' => $this->modules->isEnabled($package),
            'version' => $this->packages->version($package),
            'path' => $this->packages->installPath($package),
            'capabilities' => array_filter($state['capabilities'] ?? []),
            'needs' => $this->packages->composerRequires($package),
            'guideline' => $this->guideline($package),
            'skills' => $this->skills($package),
        ];
    }

    public function guideline(string $package): ?string
    {
        $folder = $this->packages->installPath($package).'/resources/boost/guidelines';
        foreach (['core.blade.php', 'core.md'] as $name) {
            if (is_file("$folder/$name")) {
                return $this->text("$folder/$name");
            }
        }

        return null;
    }

    /**
     * @return array<string, string> Name => text
     */
    public function skills(string $package): array
    {
        $skills = [];
        foreach (glob($this->packages->installPath($package).'/resources/boost/skills/*/SKILL.md') ?: [] as $file) {
            $skills[basename(dirname($file))] = $this->text($file);
        }

        return $skills;
    }

    private function text(string $file): string
    {
        $text = (string) file_get_contents($file);
        if (! str_ends_with($file, '.blade.php')) {
            return $text;
        }
        try {
            // Boost gives its templates $assist, which is not here. Such a file is given as it is written.
            return Blade::render($text);
        } catch (Throwable) {
            return $text;
        }
    }
}
