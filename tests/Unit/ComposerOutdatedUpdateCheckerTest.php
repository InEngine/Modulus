<?php

/**
 * Unit coverage for {@see ComposerOutdatedUpdateChecker}: what of `composer outdated` counts as an update.
 */

use Illuminate\Support\Facades\Process;
use InEngine\Modulus\Contracts\InstalledPackageLocator;
use InEngine\Modulus\Contracts\ModulusStateStore;
use InEngine\Modulus\Updates\ComposerOutdatedUpdateChecker;

it('offers only versions that are newer than the installed one', function (string $installed, string $latest, bool $offered) {
    Process::fake(['*' => Process::result((string) json_encode(['installed' => [['name' => 'inengine/alert', 'version' => $installed, 'latest' => $latest]]]))]);
    $store = Mockery::mock(ModulusStateStore::class);
    $store->shouldReceive('get')->andReturn(['enabled' => true, 'version' => $installed]);
    $locator = Mockery::mock(InstalledPackageLocator::class);
    $locator->shouldReceive('rootConstraint')->andReturn('~1.0.0');

    $updates = (new ComposerOutdatedUpdateChecker($store, $locator, workingDirectory: sys_get_temp_dir()))->availableUpdates();

    expect($updates)->toHaveCount($offered ? 1 : 0);
})->with([
    'newer' => ['1.0.3', '1.0.4', true],
    'newer than a beta' => ['v0.1.0-beta.3', 'v0.1.0', true],
    'a release for a branch' => ['dev-main 1a2b3c4', '1.0.0', true],
    'older than the local copy' => ['1.0.4', '1.0.3', false],
    'the same' => ['1.0.4', 'v1.0.4', false],
    'a branch without a release' => ['dev-dev 2f76362', '[none matched]', false],
]);
