<?php

use Jovian\UIToolkits\Appkit\Windowing\AppkitWindowingAPI;

afterEach(function () {
    NSApplication::sharedApplication()->setActivationPolicy(NSApplicationActivationPolicy::PROHIBITED);
});

it('returns an NSApplication when calling application()', function() {
    $api = new AppkitWindowingAPI();

    expect($api->application())->toBeInstanceOf(NSApplication::class)
        ->and($api->application())->toBe($api->application());
});

it('returns the same activation policy when calling activationPolicy() with no argument', function() {
    $api = new AppkitWindowingAPI();
    $policy = NSApplication::sharedApplication()->activationPolicy();

    expect($api->activationPolicy())->toBe($policy)
        ->and($api->activationPolicy())->toBe($policy)
        ->and(NSApplication::sharedApplication()->activationPolicy())->toBe($policy);
});

it('returns the activation policy requested when calling activationPolicy() with an NSApplicationActivationPolicy enum', function(NSApplicationActivationPolicy $policy) {
    $api = new AppkitWindowingAPI();

    expect($api->activationPolicy($policy))->toBe($policy)
        ->and(NSApplication::sharedApplication()->activationPolicy())->toBe($policy);
})->with([
    'regular' => NSApplicationActivationPolicy::REGULAR,
    'accessory' => NSApplicationActivationPolicy::ACCESSORY,
    'prohibited' => NSApplicationActivationPolicy::PROHIBITED,
]);

it('returns the activation policy requested when calling activationPolicy() a second time after calling activationPolicy() with an NSApplicationActivationPolicy enum', function() {
    $api = new AppkitWindowingAPI();
    $api->activationPolicy(NSApplicationActivationPolicy::ACCESSORY);

    expect($api->activationPolicy())->toBe(NSApplicationActivationPolicy::ACCESSORY);
});

it('throws when calling activationPolicy() with an argument that is NOT an NSApplicationActivationPolicy enum.', function() {
    $api = new AppkitWindowingAPI();

    expect(fn() => $api->activationPolicy('regular'))->toThrow(TypeError::class);
});
