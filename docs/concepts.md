# Concepts

## Install ≠ enable ≠ seed

1. **Install** — Composer puts the package on disk. Modulus does not treat that as enabled.
2. **Publish** — `Modulus::publish()` / `modulus:publish` copies config and public dist assets (install/update path). Owned by Modulus Composer when acquiring via that extension.
3. **Enable** — `modulus:enable` runs dependency checks, activate hooks, migrations, then syncs discovery. Does **not** publish or seed.
4. **Seed** — `Modulus::seed($package, confirmed: true)` only. Skeleton seeders always require confirmation.

## State store

`ModulusStateStore` (default: atomic JSON file) tracks which Composer packages are enabled or disabled. Swap implementations via `modulus.store`.

## Discovery gating

`FilteringPackageManifest` omits disabled **tracked** packages from Laravel auto-discovery. Primary gate. The base `ModuleServiceProvider` handshake is defense-in-depth if a provider still loads.

Default `modulus.discovery.scope` is `modules`. `inengine/modulus` itself is denylisted so it cannot be “disabled” out of the host.

## Modules that come with Composer

A host lists its modules in `modulus.enable`, in any order, and adds one line to its composer.json:

```json
"post-autoload-dump": [
    "Illuminate\\Foundation\\ComposerScripts::postAutoloadDump",
    "@php artisan package:discover --ansi",
    "@php artisan modulus:sync --ansi"
]
```

After every install or update, listed modules that are new are enabled, each after the ones it needs. What was disabled on this host stays disabled, and so does a new module that needs it. Without a migrated database the command does nothing and says so. Leave the line out where installing must not touch the database, and run `modulus:sync` as a step of the deployment.

## Data safety

| Operation | Data / schema |
|-----------|----------------|
| Disable | Non-destructive — stop loading providers; keep tables/files |
| Uninstall / forget | Non-destructive of DB by default; drops Modulus state; Composer remove is Modulus Composer’s job |
| Enable / upgrade | Run pending module migrations |

## Dependencies

Composer `require` is the hard graph. `modulus:enable` and `Modulus::enableAll()` enable required Modulus modules first, in the order of that graph; `Modulus::enable()` refuses while one is disabled. So a module that needs another one says so in its own composer.json, and nowhere else. Plain packages need only be **installed** (normal Laravel discovery). Disable/forget is blocked while enabled dependents still require the package.
