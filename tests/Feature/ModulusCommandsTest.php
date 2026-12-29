<?php

/**
 * Feature coverage for `modulus:*` Artisan commands (list, enable, disable, publish, upgrade, seed, doctor).
 *
 * Binds file-backed state and mocked collaborators via `rebindModulusForCommands()` so commands
 * exercise {@see ModuleRepository} without touching real Composer data.
 */

use InEngine\Modulus\Capabilities\CapabilityRegistry;
use InEngine\Modulus\Capabilities\ModuleCapabilities;
use InEngine\Modulus\Contracts\InstalledPackageLocator;
use InEngine\Modulus\Contracts\ModuleDependencyGuard;
use InEngine\Modulus\Contracts\ModuleLifecycleRunner;
use InEngine\Modulus\Contracts\ModuleMigrator;
use InEngine\Modulus\Contracts\ModulePublisher;
use InEngine\Modulus\Contracts\ModuleSeeder;
use InEngine\Modulus\Contracts\ModuleSeederRunner;
use InEngine\Modulus\Contracts\ModulusStateStore;
use InEngine\Modulus\Contracts\PackageDiscoverySyncer;
use InEngine\Modulus\Diagnostics\ModulusDoctor;
use InEngine\Modulus\ModuleRepository;
use InEngine\Modulus\State\FileModulusStateStore;
use Mockery\MockInterface;

/**
 * Rebind Modulus collaborators in the container with file-backed state and Mockery doubles.
 *
 * Uses `modulus.state_path` for a real {@see FileModulusStateStore}; the discovery syncer,
 * installed-package locator, migrator, publisher, seeder/lifecycle runners, and dependency guard
 * are mocked with permissive defaults. Forgets cached {@see ModuleRepository} and
 * {@see ModulusDoctor} instances so Artisan commands resolve the new bindings.
 *
 * @param  (callable(MockInterface&InstalledPackageLocator): void)|null  $configureLocator  Customize
 *                                                                                          the locator mock before it is bound.
 */
function rebindModulusForCommands(?callable $configureLocator = null): void
{
    $path = config('modulus.state_path');
    $store = new FileModulusStateStore($path, app('files'), false);
    app()->instance(ModulusStateStore::class, $store);

    $syncer = Mockery::mock(PackageDiscoverySyncer::class);
    $syncer->shouldReceive('sync')->byDefault();
    app()->instance(PackageDiscoverySyncer::class, $syncer);

    $locator = Mockery::mock(InstalledPackageLocator::class);
    $locator->shouldReceive('isInstalled')->andReturn(true)->byDefault();
    $locator->shouldReceive('installPath')->andReturn(null)->byDefault();
    $locator->shouldReceive('laravelProviderClasses')->andReturn([])->byDefault();
    $locator->shouldReceive('composerRequires')->andReturn([])->byDefault();
    $locator->shouldReceive('installedPackageNames')->andReturn([])->byDefault();
    $locator->shouldReceive('version')->andReturn('1.0.0')->byDefault();
    $locator->shouldReceive('rootConstraint')->andReturn('~1.0.0')->byDefault();
    if ($configureLocator) {
        $configureLocator($locator);
    }
    app()->instance(InstalledPackageLocator::class, $locator);

    $migrator = Mockery::mock(ModuleMigrator::class);
    $migrator->shouldReceive('migrate')->byDefault();
    app()->instance(ModuleMigrator::class, $migrator);

    $publisher = Mockery::mock(ModulePublisher::class);
    $publisher->shouldReceive('publish')->byDefault();
    app()->instance(ModulePublisher::class, $publisher);

    $seeders = Mockery::mock(ModuleSeederRunner::class);
    $seeders->shouldIgnoreMissing();
    app()->instance(ModuleSeederRunner::class, $seeders);

    $lifecycle = Mockery::mock(ModuleLifecycleRunner::class);
    $lifecycle->shouldIgnoreMissing();
    app()->instance(ModuleLifecycleRunner::class, $lifecycle);

    $dependencies = Mockery::mock(ModuleDependencyGuard::class);
    $dependencies->shouldReceive('assertCanEnable')->byDefault();
    $dependencies->shouldReceive('assertCanDisable')->byDefault();
    app()->instance(ModuleDependencyGuard::class, $dependencies);

    app()->forgetInstance(ModuleRepository::class);
    app()->forgetInstance(ModulusDoctor::class);
    app()->forgetInstance(CapabilityRegistry::class);
}

it('lists modules via modulus:list', function () {
    rebindModulusForCommands();
    app(ModuleRepository::class)->register('inengine/alert', '1.0.0');

    $this->artisan('modulus:list')
        ->expectsOutputToContain('inengine/alert')
        ->assertSuccessful();
});

it('enables and disables through artisan', function () {
    rebindModulusForCommands();

    $this->artisan('modulus:enable', ['package' => 'inengine/alert'])->assertSuccessful();
    expect(app(ModuleRepository::class)->isEnabled('inengine/alert'))->toBeTrue();

    $this->artisan('modulus:disable', ['package' => 'inengine/alert'])->assertSuccessful();
    expect(app(ModuleRepository::class)->isEnabled('inengine/alert'))->toBeFalse();
});

it('publishes and upgrades through artisan', function () {
    rebindModulusForCommands();
    app(ModuleRepository::class)->register('inengine/alert', '1.0.0');
    app(ModuleRepository::class)->enable('inengine/alert');

    $locator = app(InstalledPackageLocator::class);
    $locator->shouldReceive('version')->with('inengine/alert')->andReturn('1.0.1');

    $this->artisan('modulus:publish', ['package' => 'inengine/alert'])->assertSuccessful();
    $this->artisan('modulus:upgrade', ['package' => 'inengine/alert', '--publish' => true])->assertSuccessful();

    expect(app(ModuleRepository::class)->get('inengine/alert')['version'])->toBe('1.0.1');
});

it('seeds with --force', function () {
    rebindModulusForCommands();

    $seeder = Mockery::mock(ModuleSeeder::class);
    $seeder->shouldReceive('requiresConfirmation')->andReturn(true);
    $seeder->shouldReceive('run')->once();
    app(ModuleSeederRunner::class)->shouldReceive('resolve')->andReturn($seeder);

    $this->artisan('modulus:seed', ['package' => 'inengine/alert', '--force' => true])
        ->assertSuccessful();
});

it('doctor exits non-zero when an enabled module is missing', function () {
    rebindModulusForCommands(function ($locator) {
        $locator->shouldReceive('isInstalled')->with('inengine/alert')->andReturn(false);
    });

    app(ModuleRepository::class)->register('inengine/alert', '1.0.0');
    $store = app(ModulusStateStore::class);
    $store->setEnabled('inengine/alert', true);

    // Avoid boot-time validate throwing; doctor should still see enabled+missing.
    app()->forgetInstance(ModuleRepository::class);

    $this->artisan('modulus:doctor')->assertFailed();
});

it('lists capability tokens via modulus:capabilities', function () {
    rebindModulusForCommands();
    app(ModuleRepository::class)->register('inengine/alert', '1.0.0', [
        'provides' => ['alerts.dispatch'],
    ]);
    app(ModuleRepository::class)->enable('inengine/alert');

    $this->artisan('modulus:capabilities', ['--token' => 'alerts.dispatch'])
        ->expectsOutputToContain('inengine/alert')
        ->assertSuccessful();

    $this->artisan('modulus:capabilities', ['package' => 'inengine/alert', '--json' => true])
        ->expectsOutputToContain('alerts.dispatch')
        ->assertSuccessful();

    expect(app(CapabilityRegistry::class)->hasProvider('alerts.dispatch'))->toBeTrue()
        ->and(ModuleCapabilities::normalize(['provides' => ['alerts.dispatch']])['provides'])
        ->toBe(['alerts.dispatch']);
});

it('enables several modules at once, and says what else was needed', function () {
    rebindModulusForCommands(function (MockInterface $locator): void {
        $locator->shouldReceive('composerRequires')->with('acme/shop')->andReturn(['acme/user']);
    });
    app(ModuleRepository::class)->register('acme/user');

    $this->artisan('modulus:enable', ['package' => ['acme/shop', 'acme/other']])
        ->expectsOutput('Enabled [acme/user], because it is needed.')->expectsOutput('Enabled [acme/shop].')->expectsOutput('Enabled [acme/other].')->assertSuccessful();
});

it('enables new modules of the host after an install, and never again what was disabled', function () {
    rebindModulusForCommands();
    config(['modulus.enable' => ['acme/shop']]);
    app('migration.repository')->createRepository();

    $this->artisan('modulus:sync')->expectsOutput('Enabled [acme/shop].')->assertSuccessful();
    app(ModuleRepository::class)->disable('acme/shop');
    $this->artisan('modulus:sync')->expectsOutput('No new modules to enable.')->assertSuccessful();
    expect(app(ModuleRepository::class)->isEnabled('acme/shop'))->toBeFalse();
});

it('does not stop composer install on a machine without tables', function () {
    rebindModulusForCommands();
    config(['modulus.enable' => ['acme/shop']]);

    $this->artisan('modulus:sync')->expectsOutputToContain('not migrated yet')->assertSuccessful();
    expect(app(ModuleRepository::class)->get('acme/shop'))->toBeNull();
});
