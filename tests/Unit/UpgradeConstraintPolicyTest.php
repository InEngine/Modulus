<?php

/**
 * Unit coverage for {@see UpgradeConstraintPolicy} constraint suggestions and acceptance per policy.
 */

use InEngine\Modulus\Upgrades\UpgradeConstraintPolicy;

it('suggests tilde constraints for the default patch policy', function () {
    $policy = new UpgradeConstraintPolicy(UpgradeConstraintPolicy::PATCH);

    expect($policy->suggestConstraint('1.2.3'))->toBe('~1.2.3')
        ->and($policy->constraintAllowsUnapprovedBumps('^1.2.3'))->toBeTrue()
        ->and($policy->constraintAllowsUnapprovedBumps('~1.2.3'))->toBeFalse()
        ->and($policy->constraintAllowsUnapprovedBumps('*'))->toBeTrue();
});

it('treats caret as acceptable under minor policy', function () {
    $policy = new UpgradeConstraintPolicy(UpgradeConstraintPolicy::MINOR);

    expect($policy->suggestConstraint('1.2.3'))->toBe('^1.2.3')
        ->and($policy->constraintAllowsUnapprovedBumps('^1.2.3'))->toBeFalse()
        ->and($policy->constraintAllowsUnapprovedBumps('*'))->toBeTrue();
});

it('keeps the version of a branch as it is', function (string $policy, string $version) {
    expect((new UpgradeConstraintPolicy($policy))->suggestConstraint($version))->toBe($version);
})->with([UpgradeConstraintPolicy::PATCH, UpgradeConstraintPolicy::MINOR])->with(['dev-main', 'dev-feature/x', '1.2.x-dev']);
