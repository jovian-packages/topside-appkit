---
type: Module
title: Input
description: AppKit's input driver for topside's Input component — one local event monitor for keys, modifiers and the mouse of AppKit's windows, text composed by a staged window's own view, and game controllers through GameController while AppKit is online.
resource: src/Input/AppkitInput.php
tags: [appkit, input, keyboard, mouse, gamepad, gamecontroller]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-15T00:00:00Z }
sources:
  - id: driver
    resource: src/Input/AppkitInput.php
    title: AppkitInput
  - id: api
    resource: src/Windowing/AppkitWindowingAPI.php
    title: AppkitWindowingAPI
  - id: test
    resource: tests/Feature/AppkitInputTest.php
    title: AppkitInputTest
---

# The driver

`AppkitInput` implements topside's `WatchesKeyboards`, `WatchesPointers` and `ReadsGamepads`. The provider adds it to `Surface\Input\InputManager` as `appkit`, made with the container's `AppkitWindowBridge`. It watches staged windows and windows holding widgets alike; the machine's keyboard is refused.[^driver]

# Keys and the mouse

While any window is watched, one local monitor (`NSEvent::addLocalMonitorForEventsMatchingMaskHandler`) sees each key, flags-changed, mouse and scroll event the application dispatches through `sendEvent:`, as the bridge's commit does, and hands it to the sink of the window its number names. Every event goes on to AppKit unchanged. The monitor is removed with the last window.[^driver]

- A key is `Key::fromDarwin($event->keyCode())`.
- AppKit reports a modifier key only as a change of the modifiers. The key is let go when it was held, and goes down when its modifier is now on; Caps Lock reports each change of the lock, so each is a press and a release. What a window held is forgotten when it loses focus, since a release made in another window is reported to that one.
- Positions go through the content view (`convertPointFromView`, its bounds, flipped or not) to points from the content's upper-left corner. A button carries its position. A press outside the content, on the title bar or a frame edge, is the window's own and is not the pointer's.
- A control that tracks the mouse after its press (a button, a scroller, the title bar) takes the release in a loop of its own, which the monitor does not see. So each event first lets go of the buttons the driver said went down and `NSEvent::pressedMouseButtons()` no longer holds.
- `buttonNumber()` is read only for a press or a release. A window is watched only once AppKit has numbered it, which it does as the window is ordered in.
- Scrolling is turned as SDL turns it on macOS: x negated, y as AppKit gives it. With `hasPreciseScrollingDeltas()` the deltas are points, otherwise lines.
- Every window is made with `setAcceptsMouseMovedEvents(true)`.

# Text

A staged window's content is an `ObjCFocusView` that takes the keyboard: its `keyDown:` takes each key, so AppKit does not beep, and `doCommandBySelector:` takes each command. With text entry on, `keyDown:` hands the key to `interpretKeyEvents()`, the view's input context composes dead keys and input methods, and the committed text reaches the sink through `insertText:replacementRange:`. A window holding widgets is not given text: its widgets take it.[^api]

A key event made with no characters, as `CGEventCreateKeyboardEvent()` makes one, composes nothing: AppKit sends it as `noop:`. A person's keys and System Events' keystrokes carry their characters.

# Game controllers

Read only while the bridge is online, since a controller's values update on the run loop the bridge turns. Each of `GCController::controllers()` with an extended or a micro gamepad profile is read; a stick's y is turned over, since GameController reads +1 pushed up. A controller is given an id, `appkit-<n>`, as it first appears, and keeps it while it is listed, so a controller made later at the address of one that went is a controller of its own. A micro gamepad (the Siri Remote's profile) reads its dpad as both the dpad buttons and the left stick. GameController hands a process controller values only while it is the active application, unless `shouldMonitorBackgroundEvents` is set; the driver leaves it at the default, as SDL's driver leaves SDL's.[^driver]

# Tested

`AppkitInputTest` opens one window and sends it `NSEvent`s through `NSApplication::sendEvent()`: Shift as a modifier change, a key with it, their release, text composed with entry on and none with it off, and a mouse press and release. A refusal and the controller path open none. 3 passed on the Mac, 2026-12-14. A press on the title bar cannot be sent this way: AppKit drags the window and waits for a release only real hardware sends. The demo checked it with real events. The demo ran on the Mac with Quartz keys and mouse, a scroll and System Events typing.[^test]

[^driver]: AppkitInput
[^api]: AppkitWindowingAPI
[^test]: AppkitInputTest
