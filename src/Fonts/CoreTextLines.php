<?php

namespace Jovian\UIToolkits\Appkit\Fonts;

use CTLine;
use CTFrame;
use NSAttributedString;
use Surface\Fonts\FontLoading;
use Surface\Contracts\Toolkits\UI\TextAlign;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * Core Text lines and paragraphs over the faces Core Text's own font loading driver opens. Setting
 * text and drawing it both make the line or frame here, so a painter draws the same glyphs the text
 * was measured with.
 */
class CoreTextLines
{
    public function __construct(
        protected CoreTextFontsAPI $api = new CoreTextFontsAPI(),
    ) {}

    /**
     * The UTF-8 $text set on one line in the face $font names, at $size; null when the font does not
     * open in Core Text or Core Text refuses the size or the text.
     */
    public function line(string $text, FontSource $font, float $size): ?CTLine
    {
        $results = null;
        $loaded = FontLoading::driver('coretext')?->load($font);

        if (!is_null($loaded)) {
            $ct_font = $this->api->createFont($loaded->native(), $size);
            $results = is_null($ct_font) ? null : $this->api->createLine($ct_font, $text);
        }

        return $results;
    }

    /**
     * The UTF-8 $text set in the face $font names, at $size, into lines no wider than $width, each
     * aligned across it as $align says: the attributed string Core Text set it from, its frame, the
     * height its lines take, how many there are and how far the first baseline sits below the top.
     * Null when the font does not open in Core Text or Core Text refuses the size or the text.
     *
     * @return array{string: NSAttributedString, frame: CTFrame, height: float, lines: int, ascent: float}|null
     */
    public function paragraph(string $text, FontSource $font, float $size, float $width, TextAlign $align): ?array
    {
        $results = null;
        $loaded = FontLoading::driver('coretext')?->load($font);
        $ct_font = is_null($loaded) ? null : $this->api->createFont($loaded->native(), $size);

        if (!is_null($ct_font)) {
            $string = $this->api->createParagraphString($ct_font, $text, $align);
            $set = $this->api->setInFrame($string, $width);
            $results = is_null($set) ? null : ['string' => $string, ...$set];
        }

        return $results;
    }
}
