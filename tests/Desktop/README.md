# Desktop tests

CI runs `tests/Unit` and `tests/Feature`, which check what this package's own code does with what it is given. `tests/Desktop` works a real desktop as a person would, so it depends on the keyboard focus, the window system and the video service of the machine it is on. Run it by hand when that is what you want to see; it does not decide a release.

One file at a time, on a machine nobody is working at:

```bash
php vendor/bin/pest tests/Desktop/<file>
```
