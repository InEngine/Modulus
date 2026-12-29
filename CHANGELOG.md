# Changelog

All notable changes to `Modulus` will be documented in this file.

## Unreleased

### Added

* Modules are enabled in the order they need each other. Composer `require` gives the order, so a host does not have to sort its list. `modulus:enable` takes several packages and enables what they need first; before, it stopped and named what was missing. In code: `enableAll()`, `enableOrder()`. `enable()` is as strict as before
* `modulus:sync` enables newly installed modules that the host lists in `modulus.enable`, for `post-autoload-dump` in its composer.json. What somebody disabled stays disabled
* `requirements()` tells what a module requires and whether each is enabled, disabled or missing; `missingPeers()` which optional modules are not installed; `dependents()` which enabled modules need another one. `Support\HostCaches` came here from Modulus UI, for hosts with a screen of their own
* An installed module that was never switched on no longer starts. Before, it ran until the first `modulus:discover`, and could stop the app when it missed a package. **Upgrade:** a module that only ran because of this has to be enabled with `modulus:enable`
* `modulus:outdated` and `modulus:doctor` no longer offer an older version as an update, or `[none matched]` for a branch
* `modulus:doctor` warns about modules whose migrations end in `.php.stub`: enabling does not run them, so such a module was on without its tables
* The suggested constraint for a branch such as `dev-main` is the branch itself, no longer the invalid `~dev-main`
- AI hooks for modules: `modulusBoostTools()` adds MCP tools to Laravel Boost, `modulusAppTools()` offers read-only looks at the running site through `inengine/ai-connector`. Neither needs `laravel/mcp`
- Boost tool `inengine-modules`: all modules with what they do, and the guideline and skills of each. Boost itself only reads packages that the host requires directly
- `ModuleExtensionGate` for companion macros / `resolveRelationUsing` (tokens, packages, configKeys + `whenReady()`)
- Library module kind (`kind: library`): default-enabled on register; dependency guard treats installed libraries as satisfied; `enable()` promotes Composer-required libraries; re-register heals stale disabled library state; cannot disable/forget; stay in package discovery like Modulus core (deny list)
- Step 14 Capability Registry (in-core): persist descriptor metadata on state; `CapabilityRegistry` query API; `modulus:capabilities` Artisan; `ModuleCapabilityLocator` for disabled modules

### Fixed

- Enabling a module that was not tracked yet records its version. Before, the next `modulus:discover` took it for an upgrade and ran its upgrade hooks
- After an update of enabled modules the first command or request stopped with "Class migrator does not exist", and the migrations of the new version were then never run. A new version is applied once the app has started, and counts as applied only when its migrations went through. **Check a host that was updated before:** `php artisan migrate --path=vendor/<package>/database/migrations` runs what is missing
- Enabling or discovering modules works on an empty database: the `migrations` table is created when it is missing (#15)

## 0.1.0-beta.2 - 2026-11-20

### Changed

- `extra.branch-alias` `dev-main` → `0.1.x-dev` so path `*@dev` resolves against `^0.1@beta` dependents
- Docs: Packagist beta + Step 13 Alert pilot notes

## 0.1.0-beta.1 - 2026-11-20

### Added

- First public beta on Packagist / GitHub Releases

### Changed

- Relicense as MIT
- Packagist-ready metadata (homepage, description)

### Step 9 — Artisan surface, doctor, upgrades + update notices

- Commands: `modulus:list|discover|enable|disable|uninstall|status|publish|seed|upgrade|outdated|update|doctor`
- `ModuleRepository::discover()`, `upgrade()`, `upgradeAll()`
- Auto-apply installed Composer version on enabled-module handshake (`modulusPackageVersion()` default)
- SemVer policy config `modulus.upgrades` (default `patch` → `~x.y.z`); doctor warns on looser host constraints
- Available-update notices: `ModuleUpdateChecker` / `ModuleUpdateAvailable` / `modulus:outdated` for CLI + modulus-ui
- Optional non-breaking auto-patch via `modulus.updates.auto_patch` + `ModuleUpdateApplier` (`modulus:update --auto`; Null until modulus-composer)
- `ModulusDoctor` + `DoctorReport`/`DoctorFinding` (incl. `update_available`) for CLI and modulus-ui
- `ModuleManualAttentionRequired` + `modulusManualAttentionItems()` for post-upgrade operator checklists
- `modulus:upgrade --approve=` messages constraint bump (Composer rewrite stays modulus-composer / UI)

### Step 8b — Laravel Boost agent guidelines

- `resources/boost/guidelines/core.blade.php` + `resources/boost/skills/modulus-modules` for consuming hosts
- Repo `AGENTS.md`, `.ai/guidelines/inengine-modulus.md`

### Step 8 — Event bus + contracts/DTOs

- Lifecycle events: `ModuleRegistered`, `ModuleEnabled`, `ModuleDisabled`, `ModuleForgotten`, `ModuleUpgraded`, `ModulePublished`, `ModuleSeeded`
- Shared DTO: `DataTransferObjects\ModuleStateData`
- `ModuleRepository` dispatches via Laravel `Dispatcher` after successful transitions
- Author guide: `INTEGRATION.md` (container contracts/DTOs + domain events; no second plugin API)

### Step 7 — Module dependencies

- `ModuleDependencyGuard` / `ComposerModuleDependencyGuard`: Composer `require` graph on enable / disable / forget
- Modulus modules among requires must be enabled; non-Modulus packages must only be installed (still use normal Laravel discovery / `vendor:publish`)
- `UnmetModuleDependencyException`, `ModuleHasDependentsException`
- `InstalledPackageLocator::composerRequires()` (skips platform php/ext/lib/composer-*)

### Step 6 — Lifecycle, publish, seed

- Lifecycle hooks on `ModuleServiceProvider` (`activating` / `activated` / `deactivating` / `deactivated` / `uninstalling` / `uninstalled` / `upgrading` / `upgraded`) via `ResolvingModuleLifecycleRunner`
- Enable runs pending migrations (`PathModuleMigrator`); version-bump while enabled runs upgrade + migrate
- Disable / `forget` / `uninstall` stay non-destructive (no schema wipe; Composer remove deferred to `modulus-composer`)
- `Modulus::publish()` for **install/update** (not enable): config + `resources/dist` → `public/vendor/{name}`; views/lang/inertia opt-in
- `Modulus::seed($package, confirmed: true)` only; skeleton seeders require confirmation; never seed on enable
- `InstalledPackageLocator` gains `installPath()` and `laravelProviderClasses()`
- Lazy Laravel `migrator` resolve so package:discover works before DB migrator is bound
- Config: `modulus.migrations`, `modulus.publish`
- Pest coverage expanded (95 tests)
