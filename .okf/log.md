# jovian/topside-appkit Update Log

## 2026-12-10
* **Requirements**: `composer.json` requires what `src/` imports: `venusian-surface/contracts`, `drawing` and `windowing` from 0.11.6, `venusian-voyager/contracts` and `nuts-and-bolts` from 0.11.2. `jovian/venusian-avkit`, `ext-metal` and `ext-avkit` are dropped, nothing uses them. [overview](/overview.md)
* **Drawing surface**: the window hosts a `Surface\Contracts\Drawing\DrawingSurface` queued before `stage()` (design `designs/drawing-surface.md` in venusian/topside). A stage with a surface has one layer-backed `NSView` as the window's whole content; every surface is given that view's layer (`COCOA_LAYER`, `NSObject::pointer()`). AppKit lends no memory and has no creation switch for a named API, so a named one is refused before a window is made. Size: `convertRectToBacking` of the view's bounds, `backingScaleFactor`. `open()` refuses while a surface is queued. Requires `venusian-surface/drawing`. [testing](/runbooks/testing.md)

## 2026-12-09
* **Creation**: bundle seeded for the connection phase of 0.11 — [overview](/overview.md), [connecting](/connecting.md), [testing](/runbooks/testing.md). `AppkitWindowBridge` over `AppkitWindowingAPI`; 13 passed on Homebrew PHP 8.4 ZTS.
