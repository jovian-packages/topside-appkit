---
type: Package
title: jovian/topside-appkit
description: AppKit connection for venusian/topside 0.12 — identity, requires, classes, container binding, logging.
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
| Composer | `jovian/topside-appkit` **0.12.1**, alias `dev-main` → `0.12.x-dev` |
| PHP | `~8.4.27\|\|^8.5.12` |
| Namespace | `Jovian\UIToolkits\Appkit\` → `src/` |
| Provider | `Providers\AppkitServiceProvider` (`extra.venusian.providers`) |
| Container | `AppkitWindowBridge` singleton (`window-bridge:appkit`), `AppkitToolkitBridge` singleton (`toolkit-bridge:appkit`) |

# Requires

Split components only.[^composer]

| Package | Why |
|---|---|
| `ext-appkit` ^0.12.5 | the AppKit bindings every call in `AppkitWindowingAPI` goes to |
| `venusian-surface/contracts` ^0.12.2 | a `venusian/topside` component: the windowing and drawing contracts, value objects and states |
| `venusian-surface/nuts-and-bolts` ^0.12.2 | a `venusian/topside` component: `Color`, which the toolkit's widgets are painted with |
| `venusian-surface/drawing` ^0.12.2 | a `venusian/topside` component: `PixelSurface`, `ShaderSurface` |
| `venusian-surface/toolkits` ^0.12.2 | a `venusian/topside` component: `ToolkitAPI`, `ToolkitLibraryConnectionBridge`, `Kit`, `ToolkitMailbox` |
| `venusian-surface/windowing` ^0.12.2 | a `venusian/topside` component: the base classes the bridge, its API, its windows and any sleeper extend |
| `venusian-voyager/contracts` ^0.12.0 | a `venusian/framework` component: `FrameworkCore`, `LoopResource` |
| `venusian-voyager/nuts-and-bolts` ^0.12.0 | a `venusian/framework` component: `ServiceProvider`, `device_os_family()` |

The `venusian-surface/*` floor is 0.12.3, the Topside release whose canvas input, scrolling, file drop, menus, dialogs, tabs, clipboard, appearance, icon position, window place and date pattern this package implements; the `venusian-voyager/*` floor is 0.12.0.

# Classes

| Class | Role |
|---|---|
| `Windowing\AppkitWindowBridge` | extends `Surface\Windowing\WindowingLibraryConnectionBridge`; `bringOnline()` / `takeOffline()` |
| `Windowing\AppkitWindowingAPI` | extends `Surface\Windowing\WindowingAPI`; the only class that calls AppKit |
| `Toolkits\AppkitToolkitBridge` | extends `Surface\Toolkits\ToolkitLibraryConnectionBridge`; alias `toolkit-bridge:appkit` |
| `Toolkits\AppkitToolkitAPI` | extends `Surface\Toolkits\ToolkitAPI`; native toolkit calls separate from windowing |
| `Toolkits\FileDrops` | files dragged over one window, handed to the innermost primitive that accepts them; see [input](/input.md) |
| `Toolkits\AppkitClipboard` | text on an `NSPasteboard`; see [below](#open-panel-and-clipboard) |
| `Toolkits\AppkitTrash` | the user's Trash through `NSFileManager`; see [below](#the-trash) |
| `Toolkits\AppkitDialog` | a sheet that holds a view; see [below](#dialogs-and-radio-groups) |
| `UI\AppkitButton` | `TKButton` over an `NSButton`. With the icon above the label, the button's font is the icon's, since AppKit draws a symbol at it whatever the image's size is set to, and the label is an attributed title with a font of its own. Such a label is given `labelColor` when the button has a color, since a title with none, or with `controlTextColor`, takes the tint |
| `UI\AppkitRadioGroup` | `TKRadioGroup` over `NSButton`s made as radio buttons, in a stack view of their own |
| `Menus\AppkitMenuBar` | the menu bar of a window, or of the application while none has the focus |
| `Menus\AppkitContextMenu` | one menu popped up at a point of a view; see [below](#context-menus) |
| `Concerns\BuildsMenus` | builds `NSMenu` items from topside's, for both |
| `Menus\KeyEquivalent` | a shortcut as `NSMenuItem` takes it; see [below](#menu-shortcuts) |
| `Menus\EditingAction` | the action a standard item of an Edit menu sends to what has the keyboard |
| `Providers\AppkitServiceProvider` | merges and publishes the config, binds the bridges |
| `Contracts\AppkitWindowing` | what `AppkitWindowingAPI` answers: `application()`, `activationPolicy()`, `finishLaunching()` |
| `Concerns\NSApplicationManagement` | `application()`: the shared `NSApplication`, fetched once per object |
| `Windowing\AppkitWindow` | a window; with a pixel surface it states `ARGB8888` and implements `OutputsPixels`, showing frames on its content view's layer through `LayerPixels` |
| `UI\AppkitCanvas` | a canvas; shows a pixel surface's frames on its view's layer through `LayerPixels`, and hands on its view's keys and pointer; see [input](/input.md) |
| `UI\AppkitScrollBar` | `TKScrollBar` over an `NSScroller` with no scroll view. It runs the way its first frame does, whatever size it is given later. Always the legacy style: AppKit shows and hides an overlay bar only for a scroll view. `hitPart()` tells a page from a jump or a drag |
| `UI\AppkitScrollView` | `TKScrollView` over an `NSScrollView` with a flipped clip view. From code it is scrolled with the clip view's `scrollToPoint()`, held to the content here since AppKit does not, after the window is laid out, and `reflectScrolledClipView()` moves its bars |
| `UI\AppkitTabView` | `TKTabView` over an `NSTabView`; one that manages its tabs has an `UI\AppkitTabBar` of `UI\AppkitTab`s above it; see [below](#tabs) |
| `UI\AppkitVideo`, `UI\AppkitAudio` | `TKVideo` and `TKAudio` over an `AVPlayer` in an `AVPlayerView`. A recording is AVKit's control bar alone, 31 points high: its 74-point player sits in a view that shows the bar's rectangle and clips away the gray field, the sign for sound and the hidden upper bar's holder, which took the buttons' clicks in a lower player. It is hidden without controls |
| `Concerns\PlaysWithAVPlayer` | what the two share: a timer on the main run loop, in the common modes, posts what the player does, since AVKit's controls play and pause it without asking the widget. The view has no size of its own, so it holds 320 wide at a priority of 750, which AppKit's own controls resist being squeezed with, so a crowded window grows to fit it, and lets go on an axis that fills. Without ext-avkit, which is suggested, the widget is an empty view and its sources fail |
| `Drawing\LayerPixels` | shows frames as a layer's contents: a ring of up to three `IOSurface`s, each written only when the window server is not reading it and brought up to date with the rectangles it missed. IOSurface chooses the length of a row: its header asks for an aligned one, and the window server shows nothing of a surface without |

The bridge, while online, answers `applicationShouldTerminate:` when the application has no delegate: Cmd+Q and the Dock's Quit become a close request on each window and the terminate is cancelled, as GLFW does. A staged window gives an application with no main menu of its own one whose only item quits it. Going offline gives both back.

# Menu shortcuts

A menu item's key equivalent is one character and a mask of modifiers.

- **Letters, digits and punctuation** are the key's own character, letters in lowercase. Shift is in the mask, never in the character.
- **Function keys, arrows, Home, End, Page Up and Page Down** are the code points `NSEvent.h` keeps for them. Their events also carry the Function flag, and an arrow's the keypad flag; the mask needs neither.
- **Backspace is `0x08` and Delete `0x7F`**, as Apple gives them for a menu item. The events of those keys carry other characters, and AppKit matches them all the same.
- **Enter is the Return key.** The keypad's Enter is another key and does not match.

`Unit/KeyEquivalentTest` has the character of every key. That AppKit performs the item a key matches is ext-appkit's to test, in its `MenuTest`.

# Context menus

`popUpMenuPositioningItem:atLocation:inView:` puts the corner of the menu's content at a point of the view, and returns once the menu has closed. The menu window's own edge lies a few points above that corner.

- **When it opens.** `showContextMenu()` hands the call to `AppkitWindowingAPI::hold()`, and the next `processEvents()` makes it after the events that wait. AppKit follows the menu in `NSEventTrackingRunLoopMode`, so the application's loop turns there as it does for a dragged slider: timers fire, a canvas repaints, a view hears its mail. Popped up from a mail handler instead, the menu would stop the loop until it closed.
- **What was chosen.** An item's action only records it. It is answered after the call has returned, when the thread is the application's again.
- **Closing it.** `cancelTracking()`, from a turn of the loop. A menu cancelled before its pass of events never opens. Another asked for meanwhile opens on the next pass.

`Desktop/AppkitContextMenuTest` opens one window and works its menus with key events from turns of the loop. 1 passed (31 assertions) on the Mac, 2026-12-26.

# Tabs

`NSTabView` has no close button and no reordering. A tab view that manages its tabs keeps one for its pages, with its tab position and then its border set to none, under a bar of ordinary views.

- **Pages stay in their items.** The order is the bar's alone, and an item is selected by its identifier, the page's name. A page not on show is out of the window, as in any `NSTabView`; a canvas keeps its surface there.
- **A plain view holds each page.** AppKit sizes the view of an item it selects at once, but a stack view placed by constraints only at the next layout. The page lets go of its content's size, so it does not pull in a tab view that fills.
- **Widths.** The bar is an `NSStackView` that fills equally, in an `NSScrollView` without a scroller. A tab wishes for 180 points and never goes under 96; past that the bar scrolls. Its wishes are weaker than the 250 a stack hugs its content with, so many tabs do not widen the window.
- **Dragging.** AppKit sends the drags to the view that got the press. `insertArrangedSubview:atIndex:` moves a view that is arranged already and leaves it in the hierarchy, so the drags go on. A change of the pages during a drag ends it.
- **Scrolling.** A wheel that turns only up and down moves the bar sideways. The selected tab is brought into sight as the window settles, after a layout.
- **The keyboard** never goes into the bar.
- **A screen reader** hears buttons and text, not tabs.

`Desktop/AppkitTabsTest` opens one window and works its bar with mouse events sent through the application. 1 passed (75 assertions) on the Mac, 2026-12-26.

# Appearance

`AppkitToolkitAPI::applyAppearance()` sets the `appearance` of the window's `NSWindow`: Aqua for `LIGHT`, dark Aqua for `DARK`, null for `SYSTEM`, with which the window follows the application, and that the system. `NSApplication`'s own is not touched, since it changes every window. Sheets, panels and alerts on the window have none of their own and take the window's, also when it changes while they are open. A window that is not open answers false.

`shownAppearance()` reads the window's `effectiveAppearance` and answers `DARK` when the name has *Dark* in it, as every dark variant's does, those of Increase Contrast and vibrancy too. `watchAppearance()` observes that property with an `ObjCObserver`, one for each window, until the window closes. AppKit changes it with the window's own appearance, with the application's and with the system's. A change of the system's comes from the run loop with no event, so the observer ends the wait for the next event with `AppkitWindow::endWait()`, and topside's mail goes out at once.

`bringForward()` takes the window out of the Dock if it is there, then sends `makeKeyAndOrderFront:`. The application is not activated: it is asked for from the application's own menu or window.

`Desktop/AppkitWindowAppearanceTest` opens one window and a sheet on it, reads `effectiveAppearance()` back from both, and has the application's appearance changed under a window that has none of its own, which reaches the window as a change of the system's does. 1 passed (23 assertions) on the Mac, ZTS, 2026-12-27.

# Dialogs and radio groups

A dialog that holds a view is an `NSWindow` begun as a sheet with `beginSheet:completionHandler:`, its content the dialog's column. The run loop enters no special mode, so the application's loop turns as ever. The calls that begin and end a sheet each take about 0.3 seconds, their animation.

- **Return and Escape** are the key equivalents of the buttons with those roles. An `NSButton` has one, so a `default-cancel` button has Return, and Escape comes to it from the sheet's `keyDown:` or from the text field's delegate (`AppkitToolkitAPI::pressDefaultCancel()`). From a text field AppKit passes Escape on, and Return only when the field has no action. `AppkitTextInput` has one, so after it has posted `TextSubmitted` it clicks the default button itself (`AppkitToolkitAPI::pressDefault()`), when Return or Enter sent the action. A combo box does not: Return there takes its text.
- **Size.** `fittingSize` of the content, asked while two constraints of priority 480 hold it small. A child that fills wishes for 100,000 points at 200, and would get them otherwise.
- **The keyboard afterwards.** AppKit leaves no key window as a sheet ends, so the window under it is made key (`Concerns\GivesBackTheKeyboard`). This is so of a dialog, an alert and the open and save panels. An alert's or a panel's sheet is still up as its completion handler runs, so it is ordered out there first, and the window has the keyboard before anyone is answered.
- **Panels and alerts** asked for while a dialog is open are sheets on its sheet. On the window, AppKit would keep them until the dialog is gone.
- **`windowFor()`** answers the window a widget is in. A text field and a canvas watch that window's first responder.
- **Files dropped on a dialog** are not taken, which is logged once.
- **A radio group** is an `NSStackView` of its own: AppKit has the radio buttons of one superview and one action clear each other.

`Desktop/AppkitDialogTest` opens one window and works its sheets with mouse and key events from the application's queue, made from key codes. 1 passed (73 assertions) on the Mac, 2026-12-26. It asks for the keyboard again when another application has taken it. While a system dialog holds the keyboard it cannot get it, and fails.

# The trash

`AppkitToolkitAPI::trash()` hands over one `AppkitTrash`, behind topside's `WindowKit::trash()`. `put($path)` is `-[NSFileManager trashItemAtURL:resultingItemURL:error:]`: a file, a link by itself, or a folder with what is in it goes to the user's Trash, from which the Finder can put it back. When the file manager refuses, its `NSError`'s description is the answer, as for an item that is not there or a disk that has no Trash. It needs ext-appkit with `NSFileManager`, which is in 0.12.4.

`Unit/AppkitTrashTest` moves a file, a folder and a link of its own from under the temporary folder, finds them in `~/.Trash` and takes them out again. 3 passed (9 assertions) on the Mac, 2026-12-27. No window is opened.

# Open panel and clipboard

**The open panel** is a sheet on the window. What can be chosen, and whether several can, come from topside's `OpenRequest`. The answer is the path of each of `URLs()`. The request's extensions become `allowedContentTypes`, which enable files and have no say over folders. With folders to choose and nothing selected, the panel's button answers with the folder it shows.

**The clipboard** is the general pasteboard: `clearContents`, `setString:forType:`, `stringForType:`.

- **It is read only when a view asks for the text.** From macOS 15.4 the system can ask the person before a program reads it. Apple says so of reading, says that the `detect` methods never do, and says nothing of asking for the types, so nothing here asks for them.
- **A pasteboard of its own.** `new AppkitToolkitAPI($pasteboard)` keeps text there instead, which is how a test leaves the person's clipboard alone.
- **Text that is not UTF-8** would empty the pasteboard and report success. Topside refuses it first.

`Desktop/AppkitFolderChooserAndClipboardTest` opens one window, reads what the panel was told for three requests, and ends its sheet from the program, and does the same with a save panel. 1 passed (31 assertions) on the Mac, 2026-12-26.

# Windowing calls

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
