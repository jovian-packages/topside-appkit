---
type: Guide
title: Bringing AppKit online
description: bringOnline() and takeOffline() on AppkitWindowBridge — what online means for AppKit, the process-wide mark, the Dock icon on macOS, what is logged.
tags: [appkit, online, offline, dock, logging]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-09T22:25:00Z }
sources:
  - id: bridge
    resource: src/Windowing/AppkitWindowBridge.php
    title: AppkitWindowBridge
  - id: api
    resource: src/Windowing/AppkitWindowingAPI.php
    title: AppkitWindowingAPI
  - id: tests
    resource: tests/Unit/AppkitWindowBridgeTest.php
    title: bridge tests
---

# Online

`bringOnline()`:[^bridge]

1. Already online in this process → `true`, nothing called.
2. `activationPolicy(REGULAR)` on the shared `NSApplication`.[^api]
3. `finishLaunching()`, the first time this bridge object goes online.
4. `true` when the policy reads back `REGULAR`; otherwise `false` and a warning.

# Offline

`takeOffline()`:[^bridge] `true` when the policy already reads `PROHIBITED`, or reads `PROHIBITED` after it is set. Otherwise `false` and a warning.

Online → offline → online works on one bridge object and across two.[^tests]

# One mark for the process

AppKit is started once for the whole process. Whether it is online is kept by `WindowingLibraryConnectionBridge`, once per bridge class: `occupied()` reads it, `occupy()` writes it. Two `AppkitWindowBridge` objects give the same answer, and the second one's `bringOnline()` calls nothing.[^tests]

# Dock icon on macOS

The activation policy is the Dock icon. `REGULAR` → Dock icon and menu bar; `PROHIBITED` → neither. A PHP binary outside an app bundle starts `PROHIBITED`.

Watched on macOS (Darwin 24.4) through `lsappinfo`: online → `Foreground`; offline → `BackgroundOnly`; online again → `Foreground`.

`finishLaunching()` adds no icon; without `REGULAR` the process stays out of the Dock.

# Logged

`logFailure()` on the base class: a `warning` through `app('log')`, when the application has one.[^bridge]

| Call | When it answers `false` | Context |
|---|---|---|
| `bringOnline()` | policy did not read back `REGULAR` | `activation_policy` |
| `takeOffline()` | policy did not read back `PROHIBITED` | — |

# Related

* [overview](/overview.md)

[^bridge]: AppkitWindowBridge
[^api]: AppkitWindowingAPI
[^tests]: bridge tests
