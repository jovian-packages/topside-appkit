<?php

use Surface\Contracts\Toolkits\UI\Cursor;
use Jovian\UIToolkits\Appkit\Toolkits\AppkitToolkitAPI;

it('has a cursor of AppKit\'s own for each cursor kind', function () {
    // AppKit has no arrow and no I-beam to hand out before there is an application.
    NSApplication::sharedApplication();
    $api = new AppkitToolkitAPI();
    $native = [
        Cursor::DEFAULT->value => NSCursor::arrowCursor(),
        Cursor::POINTER->value => NSCursor::pointingHandCursor(),
        Cursor::TEXT->value => NSCursor::IBeamCursor(),
        Cursor::RESIZE_HORIZONTAL->value => NSCursor::resizeLeftRightCursor(),
        Cursor::RESIZE_VERTICAL->value => NSCursor::resizeUpDownCursor(),
        Cursor::NOT_ALLOWED->value => NSCursor::operationNotAllowedCursor(),
    ];

    foreach (Cursor::cases() as $cursor) {
        expect($api->nativeCursor($cursor)->isEqual($native[$cursor->value]))->toBeTrue($cursor->value);
    }
});
