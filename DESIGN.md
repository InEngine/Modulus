# Modulus — Design

Package-local design notes for `inengine/modulus`. Canonical platform plan: [Plan and Design.md](../../Documentation/Plan%20and%20Design.md). Updated 2026-11-03.

## Purpose

Module runtime for InEngine: discover Composer Laravel packages that are modules, track enabled/disabled in a **file** (`ModulusStateStore`), sync enable/disable through Laravel **package discovery**, lifecycle hooks, Artisan (including **`modulus:doctor`**), and event bus + contracts/DTOs.

**Not in core:** Composer require/remove/hooks, marketplace browse, or operator UI — those are `inengine/modulus-*` extension packages.

**In core (Step 14):** **Capability Registry** — handshake/`discover` persist descriptor metadata on the state store; `CapabilityRegistry` answers providers/drivers/compat queries. Thin `modulus:capabilities` CLI may read it; optional later UI extras stay out of core.

## Collaborating parts (not a god object)

| Piece | Role |
|-------|------|
| `ModulusStateStore` | Atomic temp-write + swap of enabled/disabled state (swappable via `modulus.store`) |
| Repository / orchestrator | Enable, disable, uninstall, deps; list known enabled **and** disabled |
| `ModuleDependencyGuard` | Composer `require` graph: Modulus deps must be enabled; non-Modulus deps installed-only |
| `FilteringPackageManifest` | Read-time omit from discovery: disabled modules, and modules that were never switched on |
| `PackageManifestInstaller` | Early `beforeBootstrapping(RegisterProviders)` rebind (host must call) |
| Base `ModuleServiceProvider` | Register-with-Modulus; **do not boot unless enabled** (defense in depth) |
| Lifecycle hooks | `ModuleLifecycle` on base provider; `ResolvingModuleLifecycleRunner` instantiates provider from Composer extra without Laravel-registering it |
| `PathModulePublisher` | **Install/update** via `ModuleRepository::publish()` (modulus-composer): config + public assets by default; views/lang/inertia opt-in overrides |
| `PathModuleMigrator` | Pending `*.php` migrations from `{installPath}/database/migrations` on enable / version-bump upgrade only. A `.php.stub` is not run; `modulus:doctor` warns about it |
| `ModuleSeeder` / `seed()` | Explicit only: `Modulus::seed($pkg, confirmed: true)`; skeleton seeder always requires confirmation; never on enable |
| Lifecycle events + `ModuleStateData` | Laravel bus after enable/disable/forget/upgrade/publish/seed |
| Contracts + DTOs (convention) | Interfaces + readonly payloads; container bindings — see `INTEGRATION.md` |
| `CapabilityRegistry` | Soft capability tokens / drivers indexed from descriptors into state (Step 14); query without booting disabled providers |
| `ModuleCapabilityLocator` | Resolve static descriptor for an installed package (convention under provider namespace) |
| Artisan | list, discover, enable, disable, uninstall, status, **doctor**, **capabilities** (Step 14 read-only) |

## Module authoring (required template + guidelines)

Modulus-compatible feature modules should be created from **`InEngine/Skeleton`**: a customized Spatie Laravel package template that includes the base provider handshake, quality gates, and a **capability descriptor stub**. Hand-rolled packages are discouraged.

**Guidelines (also in Documentation plan + `.cursor/rules/modulus-module-guidelines.mdc`):**

1. Name: `inengine/{feature}` — never `inengine/modulus-*` (reserved for runtime extensions).  
2. Extend `ModuleServiceProvider`; boot only when enabled; standalone if Modulus absent.  
3. Discovery via `extra.laravel.providers` only.  
4. Install ≠ enable; Composer acquire/remove belongs in `modulus-composer` / marketplace, not the feature module.  
5. Ship a static `ModuleCapabilityDescriptor` (and optional Composer `provide`) so the Capability Registry can index the module when disabled.  
6. SemVer, Pint, Pest, PHPStan; non-destructive disable/uninstall.  
7. Multi-implementation peers use **named drivers + Manager**, not one interface rebound by each companion.

## Discovery scope

- **`modules` (default):** only Modulus-aware modules are gated; other Laravel packages discover normally.  
- **`all` (opt-in):** also gate tracked non-module packages; never disable Modulus itself; denylist critical packages.

## Defense in depth (Step 4)

1. PackageManifest omits disabled providers (primary).  
2. Base `ModuleServiceProvider`: `packageRegistered()` → `ModuleRepository::register()`; `boot()` no-ops Spatie boot unless enabled; standalone full boot if Modulus absent.

## Extensions (`inengine/modulus-{role}`)

| Package | Role | Distribution |
|---------|------|----------------|
| `inengine/modulus-composer` (**Modulus Composer**) | Composer require/remove/update; Artisan hooks → discover/publish (install ≠ enable) | Public MIT (Packagist / GitHub) |
| `inengine/modulus-marketplace` | Browse/search known sources; uses composer client for install | Planned |
| `inengine/modulus-ui` | Operator UI over Modulus + extension APIs | **Private Pro** (commercial; not public Packagist) |
| `inengine/modulus-inspect` | Optional richer inspect/UI over Registry (not system of record) | Deferred; Registry is in core |

Feature modules remain `inengine/{feature}`, not `modulus-*`.

### UI display names vs package names

Operator UI must not force “backwards” naming (install UI, then Core, then Composer as separate products). Convention (see Documentation `Module naming and UI.md`):

- **`inengine/modulus-ui`** presents display label **`Modulus`** in the UI (toggle/install “Modulus”).  
- It **depends on** `inengine/modulus` (and typically composer) so enabling the UI surface pulls the runtime.  
- **CLI / state / Composer** keep package names (`inengine/modulus-ui`); optional shortcuts install recommended sub-modules by friendly alias.

## Licensing (platform)

| Work | License / visibility |
|------|----------------------|
| Core, Modulus, Modulus Composer, Skeleton | **MIT** (public) |
| `modulus-ui` | **Private Pro** |

## Quality

SemVer, Pint, Pest, PHPStan required (same bar as Core and feature modules).

## Dependencies (Step 7)

- Source: installed package `composer.json` `require` (not capability tokens).  
- Modulus module among requires → must be installed and enabled (deny-list always enabled).  
- Plain Composer package among requires → must be installed only; still uses **normal Laravel discovery / vendor:publish**. Modules may optionally reach down on enable for extra config / `public/vendor` dist / migrations.  
- Disable / forget blocked while any **enabled** module lists the package in its `require`.

## Integration (Step 8)

- Dispatch `InEngine\Modulus\Events\*` after successful repository transitions.  
- Owning module: `ModuleLifecycle` hooks. Peers/host: event listeners.  
- Domain events: normal Laravel. Contracts/DTOs: provide interface + bind when enabled; no second plugin API.  
- Author guide: `INTEGRATION.md` (skeleton mirrors under `resources/INTEGRATION.md`).

## Agent guidelines (Step 8b)

- Boost package guidelines/skills under `resources/boost/` (loaded by host `boost:update` when `inengine/modulus` is in `boost.json` packages).
- Repo-local: `AGENTS.md`, `.ai/guidelines/`.

## Artisan + upgrades (Step 9)

- Full `modulus:*` CLI; doctor findings structured for modulus-ui.
- Default constraint policy **patch** (`~x.y.z`); approve minor/major via UI/CLI + modulus-composer.
- Enabled modules auto-upgrade schema/hooks when installed version changes on boot.
- Update notices: `modulus:outdated` / `ModuleUpdateAvailable` / doctor `update_available`; optional `modulus:update --auto` for patch-within-constraint when `auto_patch` + real applier.

## Status

Steps **0–13 + 8b** complete (Alert pilot on Core). Packagist **beta** for Modulus + Modulus Composer. **Step 14 in progress** — Capability Registry in core (`docs/STEP-14.md`). **Not** UI (`modulus-ui` private Pro later).
