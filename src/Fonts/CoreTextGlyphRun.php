<?php

namespace Jovian\UIToolkits\Appkit\Fonts;

use Surface\Contracts\Fonts\SetLine;
use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * A line of text Core Text set. Core Text maps the characters to their glyphs and places them as it
 * makes a line, so the run is the text, its font and its size, which a Core Graphics painter sets
 * again as a line and draws; it holds no glyph ids or placements in memory. Only a Core Graphics
 * painter draws it.
 */
final readonly class CoreTextGlyphRun implements SetLine
{
    public function __construct(
        private string $text,
        private int $count,
        private FontSource $font,
        private float $size,
        private float $advance,
        private float $ascent,
        private float $descent,
    ) {}

    /**
     * How many glyphs Core Text set the text in.
     */
    public function count(): int
    {
        return $this->count;
    }

    /**
     * Core Text keeps no glyph ids here: it sets the text again as it draws.
     */
    public function glyphs(): int
    {
        return 0;
    }

    public function glyphStride(): int
    {
        return 0;
    }

    /**
     * Core Text keeps no placements here: the line places its glyphs as it draws.
     */
    public function positions(): int
    {
        return 0;
    }

    public function positionStride(): int
    {
        return 0;
    }

    public function placement(): int
    {
        return 0;
    }

    public function size(): float
    {
        return $this->size;
    }

    public function font(): FontSource
    {
        return $this->font;
    }

    public function library(): string
    {
        return 'coretext';
    }

    public function text(): string
    {
        return $this->text;
    }

    public function outline(): ?Path
    {
        return null;
    }

    /**
     * How far the line moves along its baseline, in points at its size.
     */
    public function advance(): float
    {
        return $this->advance;
    }

    /**
     * How far the font rises above the baseline, in points at its size.
     */
    public function ascent(): float
    {
        return $this->ascent;
    }

    /**
     * How far the font drops below the baseline, in points at its size.
     */
    public function descent(): float
    {
        return $this->descent;
    }
}
