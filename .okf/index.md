---
okf_version: "0.2"
---

# jovian/topside-appkit

AppKit for `venusian/topside` 0.12: the UI toolkit and the window stager on macOS. This phase: the library is brought online and taken offline through one bridge; no window is opened yet.

Read this index first, open only concepts task needs. Every concept `status: draft` until human verifies.

# Concepts

* [Package](overview.md) - AppKit connection for venusian/topside 0.12 — identity, requires, classes, container binding, logging.
* [Connecting](connecting.md) - bringOnline() and takeOffline(): what online means for AppKit, the process-wide mark, the Dock icon on macOS, what is logged.

* [Input](input.md) - AppKit's input driver: one event monitor for keys and the mouse, text composed by the stage's view, a canvas's keyboard focus, keys, text and commands, its pointer, cursors and tooltips, files dropped on a window, GameController.

# Runbooks

* [Testing](runbooks/testing.md) - the unit suite against the real library, a throwaway composer file with path repositories, Pest on ZTS.

# Log

* [log.md](log.md)
