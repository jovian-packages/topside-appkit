<?php

use Jovian\UIToolkits\Appkit\Toolkits\AppkitToolkitAPI;
use Jovian\UIToolkits\Appkit\Toolkits\AppkitTrash;

/**
 * A folder of the test's own under the temporary folder, with a name no other has, so that what goes to the
 * Trash can be found there and taken out again.
 */
function trashFixture(): string
{
    $folder = sys_get_temp_dir().'/topside-appkit-trash-'.bin2hex(random_bytes(8));
    mkdir($folder);

    return $folder;
}

/** Where the user's Trash keeps something of a name that nothing else there has. */
function inUserTrash(string $name): string
{
    return getenv('HOME').'/.Trash/'.$name;
}

it('is the toolkit\'s trash, one for every window', function () {
    $api = new AppkitToolkitAPI();

    expect($api->trash())->toBeInstanceOf(AppkitTrash::class)
        ->and($api->trash())->toBe($api->trash())
        ->and($api->trash()->available())->toBeTrue();
});

it('moves a file, a folder with what is in it, and a link by itself to the user\'s Trash', function () {
    $folder = trashFixture();
    $name = basename($folder);
    file_put_contents("{$folder}/kept.txt", 'kept');
    file_put_contents("{$folder}/{$name}.txt", 'a file');
    mkdir("{$folder}/{$name}.d/inner", recursive: true);
    file_put_contents("{$folder}/{$name}.d/inner/deep.txt", 'deep');
    symlink("{$folder}/kept.txt", "{$folder}/{$name}.link");
    $trash = new AppkitTrash();

    $answers = array_map(fn (string $item) => $trash->put("{$folder}/{$item}"), ["{$name}.txt", "{$name}.d", "{$name}.link"]);
    $found = [
        is_file(inUserTrash("{$name}.txt")) ? file_get_contents(inUserTrash("{$name}.txt")) : null,
        is_file(inUserTrash("{$name}.d/inner/deep.txt")) ? file_get_contents(inUserTrash("{$name}.d/inner/deep.txt")) : null,
        is_link(inUserTrash("{$name}.link")),
    ];
    $left = array_values(array_diff(scandir($folder), ['.', '..']));

    // Nothing of the test stays in the Trash or under the temporary folder.
    @unlink(inUserTrash("{$name}.txt"));
    @unlink(inUserTrash("{$name}.link"));
    @unlink(inUserTrash("{$name}.d/inner/deep.txt"));
    @rmdir(inUserTrash("{$name}.d/inner"));
    @rmdir(inUserTrash("{$name}.d"));
    unlink("{$folder}/kept.txt");
    rmdir($folder);

    expect($answers)->toBe([null, null, null])
        ->and($found)->toBe(['a file', 'deep', true])
        ->and($left)->toBe(['kept.txt']);
});

it('says why something could not be moved there, and leaves the rest alone', function () {
    $folder = trashFixture();
    file_put_contents("{$folder}/kept.txt", 'kept');
    $answer = new AppkitTrash()->put("{$folder}/not-there.txt");
    $left = array_values(array_diff(scandir($folder), ['.', '..']));
    unlink("{$folder}/kept.txt");
    rmdir($folder);

    expect($answer)->toBeString()->not->toBe('')
        ->and($left)->toBe(['kept.txt']);
});
