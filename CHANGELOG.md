# Changelog

All notable changes to this package will be documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions should follow semantic versioning.

## 1.0.11 — 2026-12-24

- Security: a package can no longer switch off `require-precompiled-checksum` for its own remote archives. Only the root project can, for all packages or for one package under `packages`. Installs that relied on a package's own `false` now stop with "Missing SHA-256 checksum" until the package adds a checksum or the project allows it.

## 1.0.10 — 2026-12-23

- Refuse ZIP entries that contain more data than they declare, also when they declare a size of 0. Such entries were not counted towards the total extraction limit.

## 1.0.9 — 2026-12-18

- Update affected Symfony components in the lock file to 8.1.15. Update the development lock to Composer 2.11.4.

## 1.0.8 — 2026-11-28

- Update the locked Symfony components to 8.1.12 for the November 25 security advisories.

## 1.0.7 — 2026-11-23

- Security: the `github-artifact` adapter only uses artifacts from workflow runs of the configured repository itself, never from forks, and, when the package has a Composer reference, only artifacts built for that exact commit. Without a match the compiler falls back to the local build.
- Fix build hashes ignoring nested `assets`, `build`, `dist`, `public`, `var` and `coverage` directories inside source paths (e.g. `resources/assets/**`). Output directories are now skipped only at the package root. Hashes of affected packages change once, so they rebuild on the next run.
- Enforce step `timeout` in the parallel process pool and report timed-out steps as failed tasks in both runners instead of aborting the run.
- Try precompiled assets before requiring npm, yarn or pnpm, so archives restore in PHP-only environments. The package-manager error is still raised when a local build is needed.
- Merge a `$mode` object directly inside `defaults` instead of replacing the whole `defaults` object.
- Probe package-manager and Node.js versions in the package directory, so Corepack/`yarnPath` Yarn versions select the right install flags.
- Skip the real lifecycle-hook toolchain test when Node.js or a package manager is unavailable instead of failing `composer qa` as risky.
- Document the supported 1.0.x release line in `SECURITY.md`; let Dependabot update GitHub Actions pins.

## 1.0.6 — 2026-11-16

- Keep `isolated-cache` package-manager caches and the Yarn classic `--mutex` file in a private per-user directory (`sympress-asset-compiler-<uid>`, mode `0700`) below the system temp directory instead of predictable shared `/tmp` paths. Symlinked or foreign-owned directories are refused.

## 1.0.5 — 2026-11-06

- Require Symfony Filesystem and Serializer 8.1.11 or later to include the November 4 security fixes.

## 1.0.4 — 2026-10-09

- Exclude Symfony Process versions affected by CVE-2026-24739 while retaining patched 5.4, 6.4, 7.3, 7.4 and 8.x compatibility. Unsupported 7.1 and 7.2 releases are no longer accepted.

## 1.0.3 — 2026-10-06

- Read ZIP streams by their original entry index while normalizing only output paths. Leading-dot and backslash entry names retain their contents.
- Abort unreadable entries before replacing the installed asset directory, preserving the previous usable assets.

## Earlier changes

### Added

- Composer 2 plugin for compiling Composer package workspace assets.
- `compile-assets` command with package filtering, dry-run support, lock ignoring, dependency control, mode resolution, and no-dev resolution.
- `assets-hash` command for debugging package build hashes.
- `assets-info` command for exporting discovered package metadata to external tooling.
- Root and package configuration through `extra.sympress.asset-compiler`.
- Migration-compatible support for `extra.composer-asset-compiler`.
- Auto-discovery for WordPress package types, SymPress asset packages, and kernel bundle metadata.
- npm, yarn, and pnpm command resolution.
- Package-local `.sympress_asset_compiler.lock` files.
- Bounded parallel process execution.
- Package-manager resolution explanations through `compile-assets --explain`.
- Root environment overrides for modes, discovery, package manager, process limits, cache isolation, cleanup, and timeout increments.
- Package-local `asset-compiler.json` and `assets-compiler.json` configuration files.
- Precompiled ZIP assets from local archives, HTTPS archives, GitHub release assets, and GitHub Actions artifacts.
- Optional isolated package-manager caches and generated `node_modules` cleanup.
- Grouped execution strategy and CLI overrides for process count, `node_modules` cleanup, and isolated cache cleanup.

### Security

- Reject unsafe precompiled asset targets before extraction.
- Reject HTTP precompiled asset sources and non-HTTPS redirects.
- Fail hard on checksum mismatches, unsafe ZIP entries, and missing production remote checksums.
- Extract precompiled ZIP archives into a staging directory before replacing existing assets.
- Ignore package-local asset compiler config files unless the root project explicitly allows them.

### Changed

- Simplified the default setup so root projects only need `auto-run` for the common case.
- Removed package-prefix based auto-discovery from the core configuration.
- Treat source hash paths as automatically discovered inputs unless a package explicitly overrides them.
- Treat the root `package-manager` as a project preference and keep npm as the final package-manager fallback.
- Keep staged dependency installation before parallel build scripts as the default execution strategy.
- Include detected Node.js and package-manager versions in build hashes.
