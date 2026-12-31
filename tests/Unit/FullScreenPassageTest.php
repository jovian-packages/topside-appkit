<?php

use Surface\Contracts\Windowing\WindowMode;
use Jovian\UIToolkits\Appkit\Windowing\FullScreenPassage;

/** The way into AppKit's full screen and out, told AppKit's notices one by one. No window is made. */
it('keeps a mode asked for while the window is moving until it is still, and hands it over once', function () {
    $passage = new FullScreenPassage();
    $passage->asked();
    $passage->want(WindowMode::WINDOWED, null);
    $meanwhile = $passage->due();
    $passage->entered();

    expect($meanwhile)->toBeNull()
        ->and($passage->isFull())->toBeTrue()
        ->and($passage->due())->toBe([WindowMode::WINDOWED, null])
        ->and($passage->due())->toBeNull();
});

it('takes the last mode asked for', function () {
    $passage = new FullScreenPassage();
    $passage->asked();
    $passage->want(WindowMode::WINDOWED, null);
    $passage->want(WindowMode::BORDERLESS, null);
    $passage->entered();

    expect($passage->due())->toBe([WindowMode::BORDERLESS, null]);
});

it('hands back the place the window had once it is out, and once', function () {
    $passage = new FullScreenPassage();
    $passage->entering($frame = new NSRect(10.0, 20.0, 400.0, 300.0));
    $entering = $passage->frameToRestore();
    $passage->entered();
    $over = $passage->frameToRestore();
    $passage->leaving();
    $leaving = $passage->frameToRestore();
    $passage->left();

    expect([$entering, $over, $leaving])->toBe([null, null, null])
        ->and($passage->frameToRestore())->toBe($frame)
        ->and($passage->frameToRestore())->toBeNull();
});

it('stands where it stood when AppKit gives up', function (string $gave, bool $full) {
    $passage = new FullScreenPassage();
    $passage->entering(new NSRect(10.0, 20.0, 400.0, 300.0));
    if ($full) {
        $passage->entered();
        $passage->leaving();
    }
    $passage->{$gave}();

    expect($passage->isMoving())->toBeFalse()
        ->and($passage->isFull())->toBe($full)
        ->and($passage->frameToRestore())->toBeNull();
})->with([['stayedOut', false], ['stayedIn', true]]);
