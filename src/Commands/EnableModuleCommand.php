<?php

namespace InEngine\Modulus\Commands;

use Illuminate\Console\Command;
use InEngine\Modulus\Commands\Concerns\InteractsWithModulus;
use InEngine\Modulus\ModuleRepository;
use Throwable;

/**
 * Artisan `modulus:enable {package*}` — enable modules and the ones they need, in that order.
 *
 * Delegates to {@see ModuleRepository::enableAll()}.
 */
class EnableModuleCommand extends Command
{
    use InteractsWithModulus;

    protected $signature = 'modulus:enable {package* : Composer package names (e.g. inengine/alert)}';

    protected $description = 'Enable Modulus modules, each after the ones it needs (migrate, discovery sync)';

    /** Enable the packages; returns failure when one of them or of their needs is missing. */
    public function handle(): int
    {
        $packages = array_values((array) $this->argument('package'));

        try {
            $enabled = $this->modulus()->enableAll($packages);
        } catch (Throwable $e) {
            return $this->reportModulusException($e);
        }

        foreach (array_diff($enabled, $packages) as $package) {
            $this->info("Enabled [{$package}], because it is needed.");
        }
        foreach ($packages as $package) {
            $this->info("Enabled [{$package}].");
        }

        return self::SUCCESS;
    }
}
