<?php

namespace Jovian\UIToolkits\Appkit\Fonts;

use NSURL;
use CGFont;
use CTFont;
use CTLine;
use CGPath;
use CTFrame;
use NSSize;
use CFRange;
use CTFramesetter;
use NSTextAlignment;
use NSMutableParagraphStyle;
use CGDataProvider;
use CTFontDescriptor;
use NSAttributedString;
use Surface\Fonts\FontsAPI;
use Surface\Contracts\Toolkits\UI\TextAlign;

/**
 * Holds every ext-appkit Core Text call this package's font work makes: reading a face from a font
 * file, and setting a line of text in it.
 */
class CoreTextFontsAPI extends FontsAPI
{
    public function available(): bool
    {
        return PHP_OS_FAMILY === 'Darwin' && extension_loaded('appkit');
    }

    /**
     * The face at $face_index in the file, as Core Text describes it; null when Core Text reads no
     * face there. Core Text numbers a collection's faces in the file's order, as FreeType does.
     *
     * Core Text describes a variable font once for each of its named instances, in the order the font
     * lists them, and does not describe its default face apart from them. So named instance $instance,
     * counted from 1, is the description before it in that list, and the first face of a file with more
     * than one description is taken from the file's graphics font, which is its first face as the file
     * holds it: a collection's first face, a variable font's default. A named instance of a face other
     * than a file's first is refused: Core Text gives one list for the whole file, with no mark of
     * where a face's instances start.
     */
    public function createDescriptor(string $file, int $face_index, int $instance = 0): ?CTFontDescriptor
    {
        $results = null;
        $url = NSURL::fileURLWithPath($file);
        $faces = CTFontManagerCreateFontDescriptorsFromURL($url) ?? [];

        if ($instance > 0) {
            $results = $face_index === 0 ? ($faces[$instance - 1] ?? null) : null;
        } elseif ($face_index === 0 && count($faces) > 1) {
            $results = $this->firstFace($url);
        } else {
            $results = $faces[$face_index] ?? null;
        }

        return $results;
    }

    /**
     * The file's first face as its graphics font holds it, described; null when Core Graphics reads
     * no font from the file.
     */
    protected function firstFace(NSURL $url): ?CTFontDescriptor
    {
        $provider = CGDataProvider::createWithURL($url);
        $graphics_font = is_null($provider) ? null : CGFont::createWithDataProvider($provider);

        // The size is the one Core Text gives a font made with none; a font made from the description
        // takes its own.
        return is_null($graphics_font) ? null : CTFont::createWithGraphicsFont($graphics_font, 0.0, null, null)?->copyFontDescriptor();
    }

    /**
     * The described face at $size, in points; null when Core Text refuses it.
     */
    public function createFont(CTFontDescriptor $descriptor, float $size): ?CTFont
    {
        return CTFont::createWithFontDescriptor($descriptor, $size, null);
    }

    /**
     * The UTF-8 $text set on one line in $font. Core Text maps the characters to the font's glyphs
     * and places them; the line draws in the context's fill colour.
     */
    public function createLine(CTFont $font, string $text): ?CTLine
    {
        return CTLine::createWithAttributedString(NSAttributedString::initWithStringAttributes($text, [
            NSFontAttributeName => $font,
            kCTForegroundColorFromContextAttributeName => true,
        ]));
    }

    /**
     * The UTF-8 $text in $font as the attributed string Core Text sets a paragraph from: drawn in the
     * context's fill colour, each line set across the frame as $align says.
     */
    public function createParagraphString(CTFont $font, string $text, TextAlign $align): NSAttributedString
    {
        $style = NSMutableParagraphStyle::init();
        $style->setAlignment(match ($align) {
            TextAlign::LEFT => NSTextAlignment::LEFT,
            TextAlign::CENTER => NSTextAlignment::CENTER,
            TextAlign::RIGHT => NSTextAlignment::RIGHT,
        });

        return NSAttributedString::initWithStringAttributes($text, [
            NSFontAttributeName => $font,
            kCTForegroundColorFromContextAttributeName => true,
            NSParagraphStyleAttributeName => $style,
        ]);
    }

    /**
     * $string set by Core Text into lines no wider than $width: the height its lines need, asked of
     * the framesetter, and the frame Core Text sets in a box $width wide and that tall, its first
     * line's baseline ascent below the box's top and its lines counted. Null when Core Text sets no
     * line.
     *
     * @return array{frame: CTFrame, height: float, lines: int, ascent: float}|null
     */
    public function setInFrame(NSAttributedString $string, float $width): ?array
    {
        $results = null;
        $framesetter = CTFramesetter::createWithAttributedString($string);
        $height = $framesetter?->suggestFrameSizeWithConstraints(new CFRange(0, 0), null, new NSSize($width, PHP_FLOAT_MAX), $fit)->height;
        $frame = is_null($height) ? null : $framesetter->createFrame(new CFRange(0, 0), $this->box($width, $height), null);
        $origins = [];
        $frame?->getLineOrigins(new CFRange(0, 0), $origins);

        if (!empty($origins)) {
            $results = ['frame' => $frame, 'height' => $height, 'lines' => count($origins), 'ascent' => $height - $origins[0]->y];
        }

        return $results;
    }

    /**
     * A rectangle $width wide and $height tall at the origin, y up, as Core Text sets a frame in.
     */
    public function box(float $width, float $height): CGPath
    {
        $box = CGPath::createMutable();
        $box->moveToPoint(null, 0.0, 0.0);
        $box->addLineToPoint(null, $width, 0.0);
        $box->addLineToPoint(null, $width, $height);
        $box->addLineToPoint(null, 0.0, $height);
        $box->closeSubpath();

        return $box;
    }

    /**
     * How far the line advances along its baseline, and how far its font rises above and drops below
     * it, in points.
     *
     * @return array{advance: float, ascent: float, descent: float, count: int}
     */
    public function measure(CTLine $line): array
    {
        $ascent = 0.0;
        $descent = 0.0;
        $leading = 0.0;
        $advance = $line->getTypographicBounds($ascent, $descent, $leading);

        return [
            'advance' => $advance,
            'ascent' => $ascent,
            'descent' => $descent,
            'count' => $line->getGlyphCount(),
        ];
    }
}
