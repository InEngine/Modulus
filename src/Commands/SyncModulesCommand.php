<?php

namespace InEngine\Modulus\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use InEngine\Modulus\Commands\Concerns\InteractsWithModulus;
use InEngine\Modulus\ModuleRepository;
use Throwable;

/**
 * Artisan `modulus:sync` — turn on newly installed modules the host lists in `modulus.enable`.
 *
 * Made for `post-autoload-dump` in the host's composer.json. Delegates to {@see ModuleRepository::enableNew()}.
 */
class SyncModulesCommand extends Command
{
    use InteractsWithModulus;

    protected $signature = 'modulus:sync';

    protected $description = 'Enable newly installed modules listed in modulus.enable, each after the ones it needs';

    /** Does nothing, successfully, while the host has no migrated database: Composer also runs on such machines. */
    public function handle(): int
    {
        /** @var list<string> $wanted */
        $wanted = array_values(array_filter((array) config('modulus.enable', []), 'is_string'));
        $new = $this->modulus()->untracked($wanted);

        if ($new === []) {
            $this->info('No new modules to enable.');

            return self::SUCCESS;
        }

        if (! $this->databaseIsReady()) {
            $this->warn('The database is not migrated yet. Run modulus:sync again after migrate, for: '.implode(', ', $new));

            return self::SUCCESS;
        }

        try {
            $result = $this->modulus()->enableNew($wanted);
        } catch (Throwable $e) {
            return $this->reportModulusException($e);
        }

        foreach ($result['enabled'] as $package) {
            $this->info("Enabled [{$package}].");
        }
        foreach ($result['waiting'] as $package => $disabled) {
            $this->warn("Left [{$package}] disabled: it needs [".implode(', ', $disabled).'], which was disabled here.');
        }

        return self::SUCCESS;
    }

    private function databaseIsReady(): bool
    {
        try {
            /** @var Migrator $migrator */
            $migrator = app('migrator');

            return $migrator->repositoryExists();
        } catch (Throwable) {
            return false;
        }
    }
}
