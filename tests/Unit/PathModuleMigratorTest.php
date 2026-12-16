<?php

/**
 * Unit coverage for {@see PathModuleMigrator} running migrations from a package install path.
 */

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use InEngine\Modulus\Contracts\InstalledPackageLocator;
use InEngine\Modulus\Migration\PathModuleMigrator;

it('runs the migrator when the package migrations directory exists', function () {
    $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'modulus-mig-'.uniqid('', true);
    $migrations = $root.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'migrations';
    (new Filesystem)->makeDirectory($migrations, 0755, true);

    $locator = Mockery::mock(InstalledPackageLocator::class);
    $locator->shouldReceive('installPath')->with('inengine/alert')->andReturn($root);

    $migrator = Mockery::mock(Migrator::class);
    $migrator->shouldReceive('repositoryExists')->andReturn(true);
    $migrator->shouldReceive('run')->once()->with([$migrations]);

    try {
        (new PathModuleMigrator($locator, $migrator))->migrate('inengine/alert');
    } finally {
        (new Filesystem)->deleteDirectory($root);
    }
});

it('no-ops when the package has no install path', function () {
    $locator = Mockery::mock(InstalledPackageLocator::class);
    $locator->shouldReceive('installPath')->with('inengine/alert')->andReturn(null);

    $migrator = Mockery::mock(Migrator::class);
    $migrator->shouldReceive('run')->never();

    (new PathModuleMigrator($locator, $migrator))->migrate('inengine/alert');
});

it('no-ops when the migrations directory is missing', function () {
    $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'modulus-mig-'.uniqid('', true);
    mkdir($root, 0755, true);

    $locator = Mockery::mock(InstalledPackageLocator::class);
    $locator->shouldReceive('installPath')->with('inengine/alert')->andReturn($root);

    $migrator = Mockery::mock(Migrator::class);
    $migrator->shouldReceive('run')->never();

    try {
        (new PathModuleMigrator($locator, $migrator))->migrate('inengine/alert');
    } finally {
        rmdir($root);
    }
});

it('honors a custom relative migrations path from config', function () {
    $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'modulus-mig-'.uniqid('', true);
    $custom = $root.DIRECTORY_SEPARATOR.'schema';
    mkdir($custom, 0755, true);

    $locator = Mockery::mock(InstalledPackageLocator::class);
    $locator->shouldReceive('installPath')->with('inengine/alert')->andReturn($root);

    $migrator = Mockery::mock(Migrator::class);
    $migrator->shouldReceive('repositoryExists')->andReturn(true);
    $migrator->shouldReceive('run')->once()->with([$custom]);
    app()->instance('migrator', $migrator);

    config()->set('modulus.migrations.path', 'schema');

    try {
        PathModuleMigrator::fromConfig($locator, app(), config())->migrate('inengine/alert');
    } finally {
        rmdir($custom);
        rmdir($root);
    }
});

it('creates the migrations table on an empty database', function () {
    $root = sys_get_temp_dir().'/modulus-migrator-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists($root.'/database/migrations');
    File::put($root.'/database/migrations/2026_01_01_000000_create_fresh_things_table.php', <<<'PHP'
        <?php
        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Database\Schema\Blueprint;
        use Illuminate\Support\Facades\Schema;
        return new class extends Migration {
            public function up(): void { Schema::create('fresh_things', fn (Blueprint $table) => $table->id()); }
        };
        PHP);
    config()->set('database.connections.fresh', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    config()->set('database.default', 'fresh');
    $packages = Mockery::mock(InstalledPackageLocator::class);
    $packages->shouldReceive('installPath')->andReturn($root);

    try {
        expect(Schema::hasTable('migrations'))->toBeFalse();
        $migrator = new PathModuleMigrator($packages, fn () => app('migrator'));
        $migrator->migrate('acme/fresh');
        $migrator->migrate('acme/fresh');

        expect(Schema::hasTable('fresh_things'))->toBeTrue()
            ->and(DB::table('migrations')->count())->toBe(1);
    } finally {
        File::deleteDirectory($root);
    }
});
