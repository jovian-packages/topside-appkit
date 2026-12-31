# jovian/topside-appkit

Build a native macOS interface with [Venusian Topside](https://github.com/VenusianPHP/topside). Use AppKit controls and menus, draw into a canvas alongside them, or give a drawing surface a whole window. All three share the application's `NSApplication` and Voyager event loop.

## Requirements

- macOS and a graphical session for windows. CI covers Sequoia on PHP 8.4, 8.5 and 8.6, both NTS and ZTS.
- PHP `~8.4.27 || ^8.5.12` and [ext-appkit](https://github.com/php-io-extensions/appkit) `^0.12.5`.
- For audio and video widgets, [ext-avkit](https://github.com/php-io-extensions/avkit) `^0.12.0`. The widgets use AVKit directly. No other Jovian package is required.

## Install

For Homebrew PHP 8.4 NTS on Apple silicon, install the native extension and require the package in your Topside application.

```bash
brew install php-io-extensions/tap/php8.4-appkit
composer require jovian/topside-appkit:^0.12.1
```

Match the [Homebrew formula](https://github.com/php-io-extensions/homebrew-tap) to the PHP running the application. For example, PHP 8.5 ZTS uses `php8.5-zts-appkit` and, for media, `php8.5-zts-avkit`. Run `php --ri appkit` with that interpreter to check the loaded version.

Venusian discovers [AppkitServiceProvider](src/Providers/AppkitServiceProvider.php) through Composer. For a toolkit application using `WindowedMVCApplication`, set this in the application's `.env` and start the app as usual.

```dotenv
UI_TOOLKITS_DEFAULT_LIBRARY=appkit
```

## Usage

The toolkit shell opens the main window and attaches its kit to Topside's navigator. If you build the content of an open toolkit window directly, use its `Surface\Toolkits\Kit` to mount a root column.

```php
$root = $kit->column('root', spacing: 8, padding: 12);
$root->label('title', 'Recording');
$root->button('play', 'Play');
```

The button is an `NSButton`. A click posts `ButtonClicked` with the path `root.play`. The application decides what to play. To add a video to that column with AVKit installed, give the widget a local file or a URL.

```php
$video = $root->video('preview', $moviePath);
$video->setControls(true)->setMuted(true)->play();
```

Pausing with the native controls also updates the widget's playing state and posts `VideoPaused`. Without AVKit, the widget still supplies an empty view. Setting a source posts `VideoFailed` or `AudioFailed`.

## Config

Choose the drivers your application uses. For a staged window, set `WINDOW_STAGES_DEFAULT_LIBRARY=appkit`. For CPU drawing with Core Graphics, set `DEFAULT_PAINTING_ENGINE=core-graphics`.

| Topside setting | Environment variable | Driver |
|---|---|---|
| `ui-toolkits.default` | `UI_TOOLKITS_DEFAULT_LIBRARY` | `appkit` |
| `window-stages.default` | `WINDOW_STAGES_DEFAULT_LIBRARY` | `appkit` |
| `windowing.default` | `DEFAULT_WINDOWING_ENGINE` | `appkit` |
| `painting.default` | `DEFAULT_PAINTING_ENGINE` | `core-graphics` |
| `images.default` | `DEFAULT_IMAGES_ENGINE` | `appkit` |
| `input.keyboard.default` | `INPUT_KEYBOARD` | `appkit` |
| `input.pointer.default` | `INPUT_POINTER` | `appkit` |
| `input.gamepads.default` | `INPUT_GAMEPADS` | `appkit` |

A stage falls back to the windowing default when its own setting is unset. Core Graphics sets text with Core Text. The font loader is registered as `coretext` and the text setter as `core-graphics`.

## Behaviour

- **Modes and displays.** A window can be windowed, borderless over a whole display, or in the system's full screen, changed while it is open; the bridge lists the displays with their size, scale and refresh rate.
- **Windows and canvases.** A staged window hosts a surface directly. A toolkit window can host one in a canvas. Neither lends pixel memory. A stage exposes a `COCOA_LAYER` handle. A canvas exposes a `COCOA_VIEW` handle, its own view: a painter takes the view's layer from it, or places a view of its own in it. Use `new ShaderSurface()` for a painter that shows its own frames. AppKit refuses a named creation API such as `new ShaderSurface('metal')`.
- **Input.** AppKit watches keyboard and pointer events in the application. On a stage, enable text entry for composed text. In a toolkit window the controls handle text entry themselves, and a focusable canvas takes the keyboard as they do: by a click, by Tab, or from code. It posts keys, committed text (dead keys and input methods included) and the editing commands macOS makes of keys by the person's own key bindings. Text still being composed is not shown.
- **Pointer on a canvas.** A canvas posts the presses, releases, moves and scrolls it listens for, with positions from its upper-left corner, and keeps a drag until the button is let go, outside the window too. What it does not listen for goes on to what is around it. Rectangles of a canvas can have a cursor or a tooltip, shown by AppKit.
- **Scrolling.** A scroll bar on its own is an `NSScroller` in the legacy style: always on show, with room of its own in the layout. A click in its track pages or jumps, as the person has set it for macOS. A scroll view keeps the bars and the style AppKit gives it, and can be scrolled from code.
- **Tabs.** A tab view with a list of titles is AppKit's own. One around `<Tab>` elements has a bar whose tabs can be closed, marked as changed and dragged into another order. Closing asks the view first. Tabs that do not fit get narrower, and then the bar scrolls sideways.
- **Context menus.** A view can open a menu at a point of any of its widgets, from the same items as the menu bar, and a chosen item posts the same mail. Timers, painting and mail go on while it is open.
- **Dialogs.** A view can present another view in a sheet on its window, sized by its content, and is answered once with what that view gives. Return presses the button with the role `default` and Escape the one with `cancel`, also from a text field. The sheet takes no dropped files.
- **Appearance.** A window can be light, dark or as the system is, from `ui-toolkits.window.appearance` or with `setAppearance()` while it is open. The sheets, panels and alerts on it go with it. The application's other windows and the menu bar do not. A canvas and a color given in a style stay as they are.
- **Button icons.** A button shows an SF Symbol or a picture file before its label, after it, or over it. Over the label it is larger than the text and alone takes the button's color.
- **Radio groups.** A group's options are AppKit's radio buttons with exactly one selected, in a column or a row.
- **Open panel.** A view can ask for files, folders or either, one or several, in a sheet on its window, and is answered with their paths.
- **Clipboard.** A view can put text on the general pasteboard and read the text on it. Read it only when the person pastes: from macOS 15.4 the system can ask them before it lets an application read what another one copied.
- **Dropped files.** Any widget told to accept files gets those dropped on it from the Finder or another application, as paths in the order the pasteboard has them, and hears the drag before the drop. The drop goes to the innermost widget that accepts, and the window's root column can take the rest. It is answered as a copy, so the files stay where they are. A text area or a web view keeps the drops it takes by itself until it accepts files too.
- **Lifetime.** Close windows before taking the window bridge offline. Release painting targets before disconnecting Core Graphics. Topside's application kernels manage shutdown for you.

## Testing

From a development checkout in a logged-in macOS session, load `ext-appkit`, `ext-avkit`, `ext-kqueue` and `ext-posi` from the 0.12 line. Load `ext-parallel` on ZTS for the painting thread tests. Some tests make a window.

```bash
composer install
php -d memory_limit=128M vendor/bin/pest --ci tests/Unit tests/Feature
```

CI runs `tests/Unit` and `tests/Feature`, which check what this package's own code does with what it is given. `tests/Desktop` works a real desktop as a person would, so it depends on the keyboard focus, the window system and the video service of the machine it is on. Run it by hand when that is what you want to see; it does not decide a release. See [SECURITY.md](SECURITY.md) for private reporting and [LICENSE](LICENSE) for the MIT license.
