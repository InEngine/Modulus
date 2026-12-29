<?php

namespace InEngine\Modulus;

use Composer\InstalledVersions;
use Illuminate\Foundation\Application;
use InEngine\Modulus\Ai\ModuleTools;
use InEngine\Modulus\Capabilities\ModuleCapabilities;
use InEngine\Modulus\Contracts\ModuleLifecycle;
use InEngine\Modulus\Contracts\ModuleSeeder;
use Spatie\LaravelPackageTools\PackageServiceProvider;

/**
 * Base provider for Modulus-compatible feature modules (defense-in-depth handshake).
 *
 * @phpstan-import-type ModuleCapabilitiesShape from ModuleCapabilities
 *
 * Flow when Modulus is present:
 * 1. {@see register()} / Spatie config registration always runs (provider was loaded).
 * 2. {@see packageRegistered()} registers the Composer package with {@see ModuleRepository}
 *    (new packages default to disabled).
 * 3. {@see boot()} runs Spatie boot (routes, views, migrations publish hooks, etc.) **only**
 *    when Modulus reports the package enabled.
 *
 * When Modulus is absent, the module boots fully (standalone package use).
 *
 * Primary load gating remains PackageManifest filtering; this handshake covers stale
 * discovery cache or a manually registered provider.
 *
 * Lifecycle (Step 6): override the {@see ModuleLifecycle} methods for activate /
 * deactivate / uninstall / upgrade side effects. Keep deactivate/uninstall
 * non-destructive; put schema changes in migrations (run on enable/upgrade).
 * Config/assets publish is {@see ModuleRepository::publish()} for install
 * (modulus-composer), not enable — Install ≠ enable.
 * Data seeders run only via {@see ModuleRepository::seed()} with confirmation —
 * never on enable. Skeleton modules must override {@see modulusSeederClass()}.
 *
 * Dependencies (Step 7): Composer `require` is checked by Modulus. Required
 * Modulus modules must already be enabled; plain Composer packages need only
 * be installed and still use normal Laravel discovery/publish. Modules may
 * optionally reach down from `activating()` to also ensure config, UI dist,
 * or migrations for those deps.
 */
abstract class ModuleServiceProvider extends PackageServiceProvider implements ModuleLifecycle
{
    /**
     * Composer package name, e.g. "inengine/alert".
     */
    abstract protected function modulusPackageName(): string;

    /**
     * Composer version string passed to Modulus on register.
     *
     * Defaults to the installed Composer pretty version so enabled modules
     * auto-apply upgrades (migrate + hooks) on first boot after `composer update`
     * when {@see config('modulus.upgrades.auto_apply_installed')} is true.
     * Override to pin a different reported version if needed.
     */
    protected function modulusPackageVersion(): ?string
    {
        if (config('modulus.upgrades.auto_apply_installed', true) === false) {
            return null;
        }

        $package = $this->modulusPackageName();

        if (! class_exists(InstalledVersions::class) || ! InstalledVersions::isInstalled($package)) {
            return null;
        }

        $pretty = InstalledVersions::getPrettyVersion($package);

        if (is_string($pretty) && $pretty !== '') {
            return $pretty;
        }

        $version = InstalledVersions::getVersion($package);

        return is_string($version) && $version !== '' ? $version : null;
    }

    /**
     * Post-upgrade / operator checklist items for modulus-ui and `modulus:doctor`.
     *
     * Return human-readable steps that need manual attention after an upgrade
     * (config review, feature flags, data backfill, etc.). Empty by default.
     *
     * @return list<string>
     */
    public function modulusManualAttentionItems(): array
    {
        return [];
    }

    /**
     * FQCN of this module's {@see ModuleSeeder}.
     *
     * Skeleton modules return Database\Seeders\ModuleSeeder. Null means
     * {@see ModuleRepository::seed()} will fail with ModuleSeederMissingException.
     *
     * @return class-string<ModuleSeeder>|null
     */
    public function modulusSeederClass(): ?string
    {
        return null;
    }

    /**
     * Spatie hook: register with Modulus after package config is wired.
     */
    public function packageRegistered(): void
    {
        $this->registerWithModulus();
    }

    /**
     * {@inheritdoc}
     *
     * Skips all Spatie boot steps when Modulus says this module is disabled.
     */
    public function boot()
    {
        if (! $this->shouldBootModule()) {
            return $this;
        }
        $this->registerAiTools();

        return parent::boot();
    }

    /**
     * MCP tools for the assistant of a developer, added to Laravel Boost while this module is enabled.
     *
     * @return list<class-string> Classes that extend Laravel\Mcp\Server\Tool
     */
    public function modulusBoostTools(): array
    {
        return [];
    }

    /**
     * Read-only looks at the running site, for an assistant with a key of `inengine/ai-connector`.
     *
     * Every one is a choice of its own when a key is made. Answer with numbers rather than with names of people,
     * and never with secrets.
     *
     * @return array<string, array{class-string, string}> Name of the tool => its class, and words for the person who allows it
     */
    public function modulusAppTools(): array
    {
        return [];
    }

    /** Only class names: neither Boost nor laravel/mcp has to be installed. */
    protected function registerAiTools(): void
    {
        if (! $this->app->bound(ModuleTools::class)) {
            return;
        }
        $tools = $this->app->make(ModuleTools::class);
        $tools->addDevelopment($this->modulusBoostTools());
        $tools->addApp($this->modulusPackageName(), $this->modulusAppTools());
    }

    /**
     * Whether Modulus runtime is available in the container.
     */
    public function modulusIsPresent(): bool
    {
        return $this->app->bound(ModuleRepository::class);
    }

    /**
     * Module kind for Modulus / Capability Registry (`feature` or `library`).
     *
     * Library modules (ports/tokens) always boot when installed; they still register
     * with Modulus and appear in the registry. Override to return
     * {@see ModuleCapabilities::KIND_LIBRARY}.
     */
    protected function modulusModuleKind(): string
    {
        return ModuleCapabilities::KIND_FEATURE;
    }

    /**
     * Whether this module should run package boot logic.
     *
     * Standalone (no Modulus): always true.
     * Library modules: always true when installed (Composer-required ports).
     * Feature modules: only when Modulus reports enabled.
     */
    public function shouldBootModule(): bool
    {
        if (! $this->modulusIsPresent()) {
            return true;
        }

        if ($this->modulusModuleKind() === ModuleCapabilities::KIND_LIBRARY) {
            return true;
        }

        return $this->modulusRepository()->isEnabled(
            $this->modulusPackageName()
        );
    }

    /**
     * Whether Modulus currently reports this package as enabled.
     *
     * Returns false when Modulus is absent (callers should use {@see shouldBootModule()}
     * for boot decisions).
     */
    public function isEnabledInModulus(): bool
    {
        if (! $this->modulusIsPresent()) {
            return false;
        }

        return $this->modulusRepository()->isEnabled(
            $this->modulusPackageName()
        );
    }

    /**
     * Optional FQCN of this module's static capability descriptor.
     *
     * Null uses `{ProviderNamespace}\Capabilities\ModuleCapabilityDescriptor`.
     *
     * @return class-string|null
     */
    public function modulusCapabilityDescriptorClass(): ?string
    {
        return null;
    }

    /**
     * Capability payload persisted on register / discover (readable when disabled via locator).
     *
     * @return ModuleCapabilitiesShape
     */
    public function modulusCapabilities(): array
    {
        $class = $this->modulusCapabilityDescriptorClass()
            ?? $this->conventionalCapabilityDescriptorClass();

        if ($class === null || ! class_exists($class) || ! method_exists($class, 'toArray')) {
            return ModuleCapabilities::normalize([
                'kind' => $this->modulusModuleKind(),
            ]);
        }

        /** @var array<string, mixed> $payload */
        $payload = $class::toArray();
        $payload['kind'] = $payload['kind'] ?? $this->modulusModuleKind();

        return ModuleCapabilities::normalize($payload);
    }

    /**
     * @return class-string|null
     */
    protected function conventionalCapabilityDescriptorClass(): ?string
    {
        $namespace = (new \ReflectionClass($this))->getNamespaceName();

        if ($namespace === '') {
            return null;
        }

        return $namespace.'\\Capabilities\\ModuleCapabilityDescriptor';
    }

    /**
     * Register this package with Modulus when the runtime is present.
     */
    protected function registerWithModulus(): void
    {
        if (! $this->modulusIsPresent()) {
            return;
        }

        $register = function (): void {
            $this->modulusRepository()->register(
                $this->modulusPackageName(),
                $this->modulusPackageVersion(),
                $this->modulusCapabilities(),
            );
        };

        // A new version migrates, and that needs services which Laravel offers only once all providers are registered.
        if ($this->app instanceof Application && ! $this->app->isBooted()
            && $this->modulusRepository()->isUpgrade($this->modulusPackageName(), $this->modulusPackageVersion())) {
            $this->app->booted($register);

            return;
        }

        $register();
    }

    /** Resolve the {@see ModuleRepository} from the container. */
    protected function modulusRepository(): ModuleRepository
    {
        return $this->app->make(ModuleRepository::class);
    }

    /**
     * {@inheritdoc}
     *
     * Override for pre-enable work (defaults, cache warm). Migrations run separately.
     */
    public function activating(string $package): void
    {
        //
    }

    /**
     * {@inheritdoc}
     */
    public function activated(string $package): void
    {
        //
    }

    /**
     * {@inheritdoc}
     *
     * Temp cleanup only — do not drop tables or wipe module storage.
     */
    public function deactivating(string $package): void
    {
        //
    }

    /**
     * {@inheritdoc}
     */
    public function deactivated(string $package): void
    {
        //
    }

    /**
     * {@inheritdoc}
     *
     * Non-destructive: Composer remove is owned by modulus-composer, not this hook.
     */
    public function uninstalling(string $package): void
    {
        //
    }

    /**
     * {@inheritdoc}
     */
    public function uninstalled(string $package): void
    {
        //
    }

    /**
     * {@inheritdoc}
     *
     * Override for pre-upgrade work. Pending migrations run after this hook.
     */
    public function upgrading(string $package): void
    {
        //
    }

    /**
     * {@inheritdoc}
     */
    public function upgraded(string $package): void
    {
        //
    }
}
