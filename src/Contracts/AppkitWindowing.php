<?php

namespace Jovian\UIToolkits\Appkit\Contracts;

use NSWindow;
use CFFileDescriptor;
use NSApplication;
use NSApplicationActivationPolicy;
use Surface\Contracts\Drawing\NativeHandle;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Windowing\WindowOptions;

interface AppkitWindowing
{
    public function finishLaunching(): void;
    public function application(): NSApplication;
    public function activationPolicy(?NSApplicationActivationPolicy $policy = null): NSApplicationActivationPolicy;
    public function unsuited(?DrawingSurface $surface): ?string;
    public function createWindow(WindowOptions $options, ?DrawingSurface $surface = null): NSWindow;
    public function measure(NSWindow $window): SurfaceGeometry;
    public function nativeHandle(NSWindow $window): ?NativeHandle;
    public function showWindow(NSWindow $window): bool;
    public function closeWindow(NSWindow $window): bool;
    public function windowIsVisible(NSWindow $window): bool;
    public function processEvents(float $wait): void;
    public function watchDescriptor(int $descriptor): ?CFFileDescriptor;
    public function armDescriptorWatch(CFFileDescriptor $watch): void;
    public function unwatchDescriptor(CFFileDescriptor $watch): void;
}
