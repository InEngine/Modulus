<?php

/**
 * Unit coverage for the AI hooks of modules: {@see ModuleTools} and {@see ModuleGuide}.
 */

use InEngine\Modulus\Ai\ModuleGuide;
use InEngine\Modulus\Ai\ModuleTools;
use InEngine\Modulus\Contracts\InstalledPackageLocator;
use InEngine\Modulus\ModuleRepository;
use InEngine\Modulus\ModuleServiceProvider;
use Spatie\LaravelPackageTools\Package;

it('collects the tools of enabled modules only', function (bool $enabled) {
    $provider = new class(app(), $enabled) extends ModuleServiceProvider
    {
        public function __construct($app, private bool $enabled)
        {
            parent::__construct($app);
        }

        public function configurePackage(Package $package): void
        {
            $package->name('people');
        }

        protected function modulusPackageName(): string
        {
            return 'acme/people';
        }

        public function shouldBootModule(): bool
        {
            return $this->enabled;
        }

        public function modulusBoostTools(): array
        {
            return ['Acme\People\InspectTool'];
        }

        public function modulusAppTools(): array
        {
            return ['people' => ['Acme\People\NumbersTool', 'Numbers of people']];
        }
    };
    $provider->register();
    $provider->boot();

    $tools = app(ModuleTools::class);
    expect(in_array('Acme\People\InspectTool', $tools->development(), true))->toBe($enabled)
        ->and($tools->app()['people'] ?? null)->toBe($enabled ? ['class' => 'Acme\People\NumbersTool', 'about' => 'Numbers of people', 'package' => 'acme/people'] : null);
})->with([true, false]);

it('leaves a host without Boost alone', function () {
    expect(config('boost'))->toBeNull();
});

it('gives the guideline and skills of a module, and nothing for a package that is no module', function () {
    app()->instance(InstalledPackageLocator::class, $packages = Mockery::mock(InstalledPackageLocator::class));
    $packages->shouldReceive('installPath')->andReturn(dirname(__DIR__, 2));
    $guide = app(ModuleGuide::class);

    expect($guide->guideline('acme/any'))->toContain('### AI hooks')
        ->and($guide->skills('acme/any'))->toHaveKey('modulus-modules')
        ->and($guide->of('acme/unknown'))->toBeNull();
    app(ModuleRepository::class);
});
