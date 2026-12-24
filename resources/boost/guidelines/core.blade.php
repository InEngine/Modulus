## inengine/modulus

Module runtime for InEngine hosts: file-backed enable/disable state, Laravel `PackageManifest` filtering, register-with-Modulus handshake, lifecycle hooks, Composer dependency guards, publish/seed APIs, and lifecycle events.

Prefer `InEngine\Modulus\Facades\Modulus` / `ModuleRepository` over touching the state store or discovery syncer directly.

### Install ≠ enable

1. Composer require (or path `@dev`) installs the package.
2. `Modulus::publish($package)` on install/update (config + `resources/dist` → `public/vendor/{name}`) — owned by `inengine/modulus-composer` later; call manually until then.
3. Packages default **disabled** until `Modulus::enable($package)` (or future `modulus:enable`).
4. Enable runs dependency checks → activating → migrate → state → discovery sync → activated. It does **not** publish assets or seed.
5. Seed only via `Modulus::seed($package, confirmed: true)`.

### Naming

- Runtime: `inengine/modulus`
- Extensions: `inengine/modulus-{role}` only (`composer`, `marketplace`, `ui`, `inspect`) — never fold Composer hooks or operator UI into this package
- Feature modules: `inengine/{feature}` from `InEngine/Skeleton` — never `modulus-*`

### Feature modules

- Extend `InEngine\Modulus\ModuleServiceProvider`; declare `modulusPackageName()`.
- Discovery only via `extra.laravel.providers`.
- Migrations on enable/upgrade; disable/forget/uninstall are non-destructive (no schema wipe).
- Migrations must guard `Schema::hasTable` for re-enable after non-destructive uninstall.

### Agnostic modules, integrator modules

- An InEngine module knows no system: no names, words, roles, brands or `App\` classes of one. It offers config, contracts, events and hooks (`addFigure()`, `callAfterResolving()`, …) instead.
- What one system needs from a module goes into an **integrator module** of that system (`{system}/{topic}`, such as `shop/shop-calendars`), never into the InEngine module and not into `app/`.
- An integrator module requires the InEngine module, registers with its hooks, and brings the views, menu items and words of the system. It is switched on like any other module.
- Its repository is private by default and belongs to the GitHub organization of the system, when there is one.
- Security rules that must always hold, such as who may sign in, stay in the system itself: a module can be switched off.
- Two InEngine modules meet through contracts and events. If a module needs a change for one system, add a general option and set it in that system.
- Every InEngine module has `tests/AgnosticTest.php`. Every system tests that the modules it uses do not name it.

### Dependencies (Step 7)

- Hard graph = package `composer.json` `require` (skip php/ext/composer-* platform keys).
- Required **Modulus modules** must be installed **and** enabled before enable.
- **Non-Modulus** Composer packages must be installed only; they keep normal Laravel discovery / `vendor:publish`.
- Modules may optionally reach down in `activating()` / `bootstrapNonModulusDependencies()` for config, UI dist → `public/vendor`, or migrations.
- Cannot disable/forget while enabled dependents still require the package.

### Integration (Step 8)

- Owning module side effects: `ModuleLifecycle` hooks on the provider.
- Peers/host: listen to `InEngine\Modulus\Events\*` (`ModuleEnabled`, `ModuleDisabled`, `ModuleForgotten`, `ModuleUpgraded`, `ModuleRegistered`, `ModulePublished`, `ModuleSeeded`). Payload often includes `ModuleStateData`.
- Cross-module APIs: PHP interfaces + readonly DTOs, bound in the Laravel container when the providing module is enabled. No custom plugin registry.
- Author detail: package `INTEGRATION.md`.

### Artisan (Step 9)

- `modulus:list`, `discover`, `enable`, `disable`, `uninstall`, `status`, `publish`, `seed`, `upgrade`, `outdated`, `update`, `doctor`
- `modulus:upgrade` applies the *installed* Composer version (migrate/hooks); `--publish` republishes assets; `--approve=` messages constraint bump (modulus-composer / UI rewrites `composer.json`)
- `modulus:outdated` / `modulus:update` check Packagist via Composer; dispatch `ModuleUpdateAvailable` for modulus-ui; `--auto` applies patch-within-constraint when `modulus.updates.auto_patch` and a real `ModuleUpdateApplier` are bound
- `modulus:doctor` exits non-zero when enabled packages are missing; findings (incl. `update_available`) feed modulus-ui

### Upgrades & SemVer policy

- Default host constraint style: **patch** → `~x.y.z` (same minor only) via `modulus.upgrades.default_constraint`
- Enabled modules auto-apply installed version on handshake when `auto_apply_installed` is true
- Available updates: listen to `ModuleUpdateAvailable` or poll doctor / `modulus:outdated` in CLI and UI
- Optional auto-patch: `modulus.updates.auto_patch=true` + modulus-composer applier; minor/major still need approval
- Minor/major bumps require operator approval (CLI/UI) — never silent Composer constraint widening
- Override `modulusManualAttentionItems()` for post-upgrade checklists; dispatches `ModuleManualAttentionRequired` for modulus-ui

### Host wiring (Core)

- Require `inengine/modulus` in the host `composer.json`.
- Call `PackageManifestInstaller` early so filtering is active before feature providers load.
- Publish Modulus config; keep `modulus.state_path` writable.
- Do not put product features or a default `User` model in Core.

### Tests & quality

- Pest + PHPStan + Pint; PHP `^8.5`, Laravel 12/13 contracts.
- Prefer PHPDoc over inline comments.
- Canonical plan: InEngine Documentation `Plan and Design.md`.

### AI hooks

- Ask the Boost tool `inengine-modules` (with `package`) for the guideline and skills of any module before you change code that uses it.
- `modulusBoostTools()` on a module's provider returns MCP tool classes for developers; they appear in Laravel Boost. Inject what a tool needs in its constructor: Boost calls `handle()` with the request only.
- `modulusAppTools()` returns read-only tools for the running site: `['people' => [PeopleTool::class, 'Numbers of people by role']]`. `inengine/ai-connector` offers them to assistants with a key. Give numbers, not names, and never secrets.
- Both hold class names only. Do not require `laravel/mcp` for them: the class is loaded only where it is used.
- Every module ships `resources/boost/guidelines/core.blade.php` and `resources/boost/skills/{module}/SKILL.md` about itself.
