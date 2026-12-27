---
type: Module
title: Input
description: AppKit's input driver for topside's Input component — one local event monitor for keys, modifiers and the mouse of AppKit's windows, text composed by a staged window's own view, a canvas's keyboard, pointer, cursors and tooltips, files dropped on a window, and game controllers through GameController while AppKit is online.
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
  - id: canvas
    resource: src/UI/AppkitCanvas.php
    title: AppkitCanvas
  - id: drops
    resource: src/Toolkits/FileDrops.php
    title: FileDrops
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

A key event made with no characters, as `CGEventCreateKeyboardEvent()` makes one, composes nothing: AppKit sends it as `noop:`. Given to `sendEvent:` untouched, it presses no button either, by Return or by any other key equivalent, in an application of plain AppKit as here. Put in the application's queue with `postEvent:atStart:`, or once its `characters` have been read, it does. A test that sends a key to a button uses the queue. A person's keys and System Events' keystrokes carry their characters.

# A canvas and the keyboard

`AppkitCanvas` is backed by an `ObjCFocusView`, which answers as a plain view until it is given handlers.

- **Focus.** While the canvas is focusable, `acceptsFirstResponder` answers whether it can take the focus now, and KVO on the window's `firstResponder` says when it has it. AppKit tells the canvases of a window in no promised order, so the one that gained the focus has the one before it say it lost it first. `makeFirstResponder:` answers true for a view that refused, so the window is asked afterwards who has it.
- **Tab.** A window made for widgets has `autorecalculatesKeyViewLoop` on before any view is in it: AppKit works the loop out as a view is added, so turning it on later leaves a window that is already filled with no loop. Tab goes by where the views are, between text fields as well.
- **Keys.** `keyDown:` posts the key and then hands it to `interpretKeyEvents()` when text or commands are listened for. A canvas that wants only keys has AppKit interpret Tab alone, so no input method starts composing. Every key is taken, so AppKit does not beep.
- **Commands.** `doCommandBySelector:` goes through `Input\EditingCommands`, which translates names, never keys. `insertTab:` and `insertBacktab:` move along the key view loop unless the canvas takes Tab; `selectNextKeyView:` (Control-Tab) always does. A name with no command is swallowed.
- **Releases.** AppKit does not send the view a key let go while Command is held, so a local key-up monitor hands those on while the canvas listens for keys.
- The driver and the canvas read modifiers and modifier keys through one trait, `Concerns\ReadsKeyEvents`.
- A view's input context is active from the run-loop pass after it took the focus. A key sent to it in the same pass gives nothing.

The handlers hold the canvas and the canvas holds the view, so removal takes them all off.[^canvas]

# A canvas and the pointer

The same view hands on the mouse, with a handler only for what the canvas listens for. What the canvas does not take goes to `NSView`'s own method, so up the responder chain: an unheard scroll still scrolls what the canvas is in.[^canvas]

- **Presses and drags.** `mouseDown:`, `mouseDragged:` and `mouseUp:`, and the `rightMouse` and `otherMouse` three, are handed on while a press, a release or a move is listened for. AppKit sends the drags and the release to the view that got the press, over other views and outside the window too. No tracking loop is run, so the application's loop turns during a drag.
- **Moves, entering and leaving** come through one `NSTrackingArea` kept to the visible part of the view, in the key window, during drags as well. It is there while one of the three is listened for. AppKit also sends moves over the whole window to its first responder, which a focusable canvas can be, so a move outside the bounds is not the canvas's.
- **Positions** go through `convertPointFromView()` and are counted down from the top of the view's bounds. The view is not flipped, because its layer is lent to whatever draws.
- **The click that brings a window forward** is not handed on: `acceptsFirstMouse:` is left as it is.
- The driver and the canvas read buttons and scrolling through one trait, `Concerns\ReadsPointerEvents`. An event's type names the left and the right button: a right-button event made with `mouseEventWithType…` has button number 0.

# Cursors and tooltips on a canvas

- **Cursors** are AppKit's cursor rectangles. A canvas with a `cursor` style or cursor areas answers `resetCursorRects`: its style's cursor over all that shows, then its areas, the larger first, each cut to `visibleRect()`. AppKit asks again on a resize or a scroll, and a change of areas asks through `invalidateCursorRectsForView()`.
- **Other widgets' cursor styles** are shown by a mouse-moved monitor on each window (`AppkitToolkitAPI::cursorOver()`). It leaves a canvas with a cursor of its own alone, ignores moves over other windows, and sets the arrow once as the pointer goes off a styled view. Until 2026-12-26 it set the arrow on every move, over text fields as well.
- `AppkitToolkitAPI::nativeCursor()` is the `NSCursor` of each `Cursor`.
- **Tooltips** are tool-tip rectangles whose owner is an `NSString`, which AppKit shows as it is. It does not retain the owner, so the canvas keeps each with its tag. The `tooltip` style is the view's `toolTip` while there is no area.

# Files dropped on a window

`Toolkits\FileDrops`, one per window that holds widgets, finds the primitive a drag is for.[^drops]

- **The window receives the drag**, through its delegate. An `NSWindow` registered for a type hands each dragging message to its delegate, so one `ObjCDelegate` answers for `NSWindowDelegate` and `NSDraggingDestination`, and no view has to. The window is registered for `NSPasteboardTypeFileURL` only while a primitive in it accepts files.
- **The target** is found with `hitTest:` on the content view and then up the superviews, to the first whose primitive takes files. The delegate reads three things from `NSDraggingInfo` while AppKit asks, and keeps none of it: the pasteboard, the location and the operations the source allows.
- **The answer** is copy, else link, else generic. Move and delete are never answered, since the source could then remove its files. A drag that allows only those has no target.
- **Paths** are read with `readObjectsForClasses:options:`, file URLs only, once as the drag comes in, for the count and the badge, and again at the drop. AppKit repeats `draggingUpdated:` while the pointer rests, which posts nothing new.
- **Views that take drops themselves.** AppKit gives a drag to the uppermost view registered for it. A text view, a web view and the editor laid over a text field being typed in register themselves; so does an image view, which is unregistered when it is built. The others keep their own drops until their primitive accepts files, and get them back when it stops. A text view is registered some time after it is in a window, so `FileDrops` looks in each settle turn while anything accepts files.
- **Waiting.** AppKit reports a drag inside the wait for the next event. When that leaves mail waiting, `AppkitWindowingAPI::endWait()` ends the wait, as a readable descriptor does.

# Game controllers

Read only while the bridge is online, since a controller's values update on the run loop the bridge turns. Each of `GCController::controllers()` with an extended or a micro gamepad profile is read; a stick's y is turned over, since GameController reads +1 pushed up. A controller is given an id, `appkit-<n>`, as it first appears, and keeps it while it is listed, so a controller made later at the address of one that went is a controller of its own. A micro gamepad (the Siri Remote's profile) reads its dpad as both the dpad buttons and the left stick. GameController hands a process controller values only while it is the active application, unless `shouldMonitorBackgroundEvents` is set; the driver leaves it at the default, as SDL's driver leaves SDL's.[^driver]

# Tested

`AppkitInputTest` opens one window and sends it `NSEvent`s through `NSApplication::sendEvent()`: Shift as a modifier change, a key with it, their release, text composed with entry on and none with it off, and a mouse press and release. A refusal and the controller path open none. 3 passed on the Mac, 2026-12-14. A press on the title bar cannot be sent this way: AppKit drags the window and waits for a release only real hardware sends. The demo checked it with real events. The demo ran on the Mac with Quartz keys and mouse, a scroll and System Events typing.[^test]

`AppkitCanvasKeysTest` opens one window with three canvases and sends it key events and clicks: the focus by a click, by Tab and Shift-Tab and from code, Tab taken, a modifier with a repeated arrow, a letter as text, a release under Command, and letting go. 1 passed (28 assertions) on the Mac, 2026-12-26. `EditingCommandsTest` needs no window.

`AppkitCanvasPointerTest` opens one window with two canvases. Presses, drags and releases go through `NSApplication::sendEvent()`: three clicks, a drag over the other canvas and out of the window, the right button. AppKit routes moves, entering, leaving and scrolls for a real pointer only, so the view is sent those messages itself. It reads the tooltip rectangles' tags and which cursor a point is left to. 1 passed (35 assertions) on the Mac, 2026-12-26. Which cursor or tooltip is on screen takes a person's pointer to see. `AppkitCursorTest` needs no window.

`AppkitFileDropTest` opens one window. No program can start a drag, so it hands the window's `FileDrops` a pasteboard of its own, a point and a mask: the innermost target and its points, the operations, three paths in order, a disabled target passed over, the types views register by themselves, and letting go. 1 passed (56 assertions) on the Mac, 2026-12-26. AppKit's own messages, the badge and the cursor take a person's drag to see.

[^driver]: AppkitInput
[^drops]: FileDrops
[^api]: AppkitWindowingAPI
[^test]: AppkitInputTest
[^canvas]: AppkitCanvas
