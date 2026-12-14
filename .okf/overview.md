---
type: Package
title: jovian/topside-appkit
description: AppKit connection for venusian/topside 0.11 — identity, requires, classes, container binding, logging.
resource: composer.json
tags: [appkit, macos, toolkit, window-stage, package]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-09T22:25:00Z }
sources:
  - id: composer
    resource: composer.json
    title: Package manifest
  - id: bridge
    resource: src/Windowing/AppkitWindowBridge.php
    title: AppkitWindowBridge
  - id: api
    resource: src/Windowing/AppkitWindowingAPI.php
    title: AppkitWindowingAPI
  - id: provider
    resource: src/Providers/AppkitServiceProvider.php
    title: AppkitServiceProvider
---

# Identity

| Field | Value |
|---|---|
| Composer | `jovian/topside-appkit` **0.11.6**, alias `dev-main` → `0.11.x-dev` |
| PHP | `~8.4.27\|\|^8.5.12` |
| Namespace | `Jovian\UIToolkits\Appkit\` → `src/` |
| Provider | `Providers\AppkitServiceProvider` (`extra.venusian.providers`) |
| Container | `AppkitWindowBridge` singleton (`window-bridge:appkit`), `AppkitToolkitBridge` singleton (`toolkit-bridge:appkit`) |

# Requires

Split components only.[^composer]

| Package | Why |
|---|---|
| `ext-appkit` ^0.11.3 | the AppKit bindings every call in `AppkitWindowingAPI` goes to |
| `venusian-surface/contracts` ^0.11.6 | a `venusian/topside` component: the windowing and drawing contracts, value objects and states |
| `venusian-surface/drawing` ^0.11.6 | a `venusian/topside` component: `PixelSurface`, `ShaderSurface` |
| `venusian-surface/toolkits` ^0.11.6 | a `venusian/topside` component: `ToolkitAPI`, `ToolkitLibraryConnectionBridge`, `Kit`, `ToolkitMailbox` |
| `venusian-surface/windowing` ^0.11.6 | a `venusian/topside` component: the base classes the bridge, its API, its windows and any sleeper extend |
| `venusian-voyager/contracts` ^0.11.2 | a `venusian/framework` component: `FrameworkCore`, `LoopResource` |
| `venusian-voyager/nuts-and-bolts` ^0.11.2 | a `venusian/framework` component: `ServiceProvider`, `device_os_family()` |

The `venusian-surface/*` floor is 0.11.6: the components published before it hold other classes under the same names.

# Classes

| Class | Role |
|---|---|
| `Windowing\AppkitWindowBridge` | extends `Surface\Windowing\WindowingLibraryConnectionBridge`; `bringOnline()` / `takeOffline()` |
| `Windowing\AppkitWindowingAPI` | extends `Surface\Windowing\WindowingAPI`; the only class that calls AppKit |
| `Toolkits\AppkitToolkitBridge` | extends `Surface\Toolkits\ToolkitLibraryConnectionBridge`; alias `toolkit-bridge:appkit` |
| `Toolkits\AppkitToolkitAPI` | extends `Surface\Toolkits\ToolkitAPI`; native toolkit calls separate from windowing |
| `Providers\AppkitServiceProvider` | merges and publishes the config, binds the bridges |
| `Contracts\AppkitWindowing` | what `AppkitWindowingAPI` answers: `application()`, `activationPolicy()`, `finishLaunching()` |
| `Concerns\NSApplicationManagement` | `application()`: the shared `NSApplication`, fetched once per object |
| `Windowing\AppkitWindow` | a window; with a pixel surface it states `ARGB8888` and implements `OutputsPixels`, showing frames on its content view's layer through `LayerPixels` |
| `UI\AppkitCanvas` | a canvas; shows a pixel surface's frames on its view's layer through `LayerPixels` |
| `Drawing\LayerPixels` | shows frames as a layer's contents: a ring of up to three `IOSurface`s, each written only when the window server is not reading it and brought up to date with the rectangles it missed |

The bridge, while online, answers `applicationShouldTerminate:` when the application has no delegate: Cmd+Q and the Dock's Quit become a close request on each window and the terminate is cancelled, as GLFW does. A staged window gives an application with no main menu of its own one whose only item quits it. Going offline gives both back.

`AppkitWindowingAPI`:[^api]

| Method | Does |
|---|---|
| `application()` | the shared `NSApplication` |
| `activationPolicy(?NSApplicationActivationPolicy $policy = null)` | sets the policy when one is given; always hands back the policy read from the application |
| `finishLaunching()` | `NSApplication::finishLaunching()` |

# Container

`AppkitServiceProvider::register()` → `registerSingleton(AppkitWindowBridge::class, ...)`, `alias(AppkitWindowBridge::class, 'window-bridge:appkit')`.[^provider] `app('window-bridge:appkit')` → the bridge, built with the application.

# Config

`config/appkit.php` is an empty array, merged under `windowing.libraries.appkit`, `ui-toolkits.libraries.appkit`, and `window-stages.libraries.appkit`: AppKit takes nothing to come online. Publish tag `surface-config`.

# Errors

The bridge throws nothing of its own: `bringOnline()` and `takeOffline()` answer `bool`.[^bridge] A `false` is logged as a warning through the application's `log` service; what each one carries: [connecting](/connecting.md).

# Related

* [connecting](/connecting.md) · [testing](/runbooks/testing.md)

[^composer]: Package manifest
[^bridge]: AppkitWindowBridge
[^api]: AppkitWindowingAPI
[^provider]: AppkitServiceProvider
