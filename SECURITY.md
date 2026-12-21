# Security Policy

## Supported versions

Venusian is pre-1.0. No 0.x release receives security fixes or advisories. Fixes land in the next release line. Security support starts with 1.0.

| Version | Security fixes |
|---|---|
| < 1.0 | No |

## Reporting a vulnerability

Please keep security reports out of public issues. Use **Report a vulnerability** on this repository's **Security** tab. If the button is unavailable, email **info@projectsaturnstudios.com**.

Include the affected package and extension versions, your macOS and PHP versions, and the steps to reproduce the problem. Use a minimal example with private files, credentials and personal data removed. Reports are reviewed for the release line in development. Before 1.0 there is no response-time commitment.

## Security model

- **Links and web content.** Links pass through `NSWorkspace` to the system's handler for the URL scheme. The WebView passes URLs, HTML and base URLs to WebKit. Validate destinations before opening them and treat HTML from outside the application as untrusted.
- **Files and media.** AppKit and Core Text read the image and font files the application selects. Audio and video widgets pass local files and URLs to AVFoundation through `ext-avkit`. Restrict the paths, schemes and remote hosts an untrusted source can select. A save panel returns the selected path to the application, which decides what to write.
- **Input.** A local AppKit monitor observes keyboard and pointer events for watched windows. Text, key events and control values can contain private data. Omit them from logs and reproduction files.
- **Native memory.** A layer handle contains an address in the current process. Treat native addresses, pixel dimensions, pitch and buffer lifetimes as trusted application data. Keep the backing storage alive while a frame is read. Never accept pointer values from a document, a URL or a remote peer.
