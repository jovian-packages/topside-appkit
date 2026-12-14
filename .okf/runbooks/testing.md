---
type: Runbook
title: Testing
description: The unit suite against the real AppKit library, installed through a throwaway composer file beside local topside and framework copies.
tags: [testing, pest, appkit]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-10T22:30:00Z }
sources:
  - id: tests
    resource: tests/Unit/AppkitWindowBridgeTest.php
    title: bridge tests
  - id: api-tests
    resource: tests/Unit/AppkitWindowingAPITest.php
    title: API tests
  - id: composer
    resource: composer.json
    title: Package manifest
---

# Rule

No fake library: the suite calls AppKit through `ext-appkit`, in a session that can show windows. Each test takes the bridge offline afterwards: the application object is the process's.[^tests]

The bridge is built with a bare `Voyager\Core\RenderedInstance` holding a config `Repository` and a logger that keeps what it is given, so a test reads back the warning a failed call logged.

# Run

`composer.json` keeps no path repository. While topside's `Surface\Windowing` classes are unreleased:

* Write `composer.run.json`: `composer.json` with the `venusian*` and `ext-*` constraints set to `*`, plus path repositories `../../venusian/topside` and `../../venusian/framework`.
* `COMPOSER=composer.run.json composer install` through the PHP that has `ext-appkit`.
* `zhp vendor/bin/pest tests/Unit` (13 passed on Homebrew PHP 8.4 ZTS, macOS, 2026-12-09).
* `tests/Unit/AppkitWindowTest.php` and `tests/Unit/AppkitWindowOpenTest.php` each open one real window in the whole file: the first stages a bordered, resizable window, the second opens one for widgets with neither borders nor edges to drag; every other test in them is refused before a window is made. Run each alone, once; on the Mac only with Angel's go-ahead. Both passed on Homebrew PHP 8.4 ZTS, macOS, 2026-12-10.
* `tests/Feature/AppkitDrawingSurfaceTest.php` opens one real window in the whole file: one test stages a window and checks the layer, size and scale, then closes it; two refusals open none. Run it alone, once, on a Linux machine; on the Mac only with Angel's go-ahead (not run since the rewrite: AppKit is macOS-only, and no window is opened on the Mac without Angel's go-ahead. The earlier six-test version passed on Homebrew PHP 8.4 ZTS).
* After: delete `vendor/`, `composer.run.json` and its lock file.

# Related

* [overview](/overview.md) · [connecting](/connecting.md)

[^tests]: bridge tests
[^api-tests]: API tests
[^composer]: Package manifest
