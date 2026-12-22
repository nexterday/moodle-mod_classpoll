<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace mod_classpoll\local;

/**
 * Colour, logo and look the administrator has chosen.
 *
 * Any colour can be chosen. It is made lighter for dark surfaces and darker for light ones until text in it can be read.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class branding {
    /** @var string[] Looks of the projector. */
    public const LOOKS = ['calm', 'contrast', 'vivid'];

    /** @var string[] Whether the projector starts dark or light. */
    public const THEMES = ['dark', 'light'];

    /** @var string File area of the logo. */
    public const FILEAREA = 'logo';

    /** @var int[][] The surface of each theme on which text is hardest to read, as in styles.css. */
    private const SURFACES = ['dark' => [0x17, 0x23, 0x34], 'light' => [0xdf, 0xe7, 0xee]];

    /** @var float Contrast of text, WCAG 2.2 level AA. */
    private const CONTRAST = 4.5;

    /** @var int Steps from a colour to black or white. */
    private const STEPS = 50;

    /**
     * Look of the projector.
     *
     * @return string One of {@see self::LOOKS}.
     */
    public static function look(): string {
        $look = get_config('mod_classpoll', 'look');
        return in_array($look, self::LOOKS, true) ? $look : self::LOOKS[0];
    }

    /**
     * Theme the projector starts with. The browser remembers a change.
     *
     * @return string One of {@see self::THEMES}.
     */
    public static function theme(): string {
        $theme = get_config('mod_classpoll', 'projectortheme');
        return in_array($theme, self::THEMES, true) ? $theme : self::THEMES[0];
    }

    /**
     * Colours for the style attribute of a screen.
     *
     * @return string CSS declarations, empty if no colour was chosen.
     */
    public static function style(): string {
        $colour = self::parse((string) get_config('mod_classpoll', 'accent'));
        if (!$colour) {
            return '';
        }
        $css = '';
        foreach (self::SURFACES as $theme => $surface) {
            $readable = self::readable($colour, $surface, $theme === 'dark' ? [255, 255, 255] : [0, 0, 0]);
            $white = self::contrast($readable, [255, 255, 255]) >= self::contrast($readable, [0, 0, 0]);
            $css .= sprintf('--clp-brand-%s:#%02x%02x%02x;', $theme, ...$readable);
            $css .= "--clp-onbrand-$theme:" . ($white ? '#ffffff;' : '#000000;');
        }
        return $css;
    }

    /**
     * Address of the logo.
     *
     * @return string Empty if there is none.
     */
    public static function logo_url(): string {
        $path = (string) get_config('mod_classpoll', 'logo');
        if ($path === '') {
            return '';
        }
        // The revision changes the address with every new file, so browsers can keep the old one for long.
        $revision = (int) get_config('mod_classpoll', 'logorevision');
        $context = \context_system::instance();
        return \moodle_url::make_pluginfile_url($context->id, 'mod_classpoll', self::FILEAREA, $revision, '/', ltrim($path, '/'))
            ->out(false);
    }

    /**
     * Note that the logo has changed. Called by the site settings.
     */
    public static function logo_changed(): void {
        set_config('logorevision', (int) get_config('mod_classpoll', 'logorevision') + 1, 'mod_classpoll');
    }

    /**
     * The logo.
     *
     * @param string $filename File name.
     * @return \stored_file|null Null if there is no such file.
     */
    public static function logo_file(string $filename): ?\stored_file {
        $context = \context_system::instance();
        $file = get_file_storage()->get_file($context->id, 'mod_classpoll', self::FILEAREA, 0, '/', $filename);
        return $file && !$file->is_directory() ? $file : null;
    }

    /**
     * Contrast of two colours as defined by WCAG.
     *
     * @param int[] $first Red, green and blue.
     * @param int[] $second Red, green and blue.
     * @return float From 1 to 21.
     */
    public static function contrast(array $first, array $second): float {
        $light = [self::luminance($first), self::luminance($second)];
        return (max($light) + 0.05) / (min($light) + 0.05);
    }

    /**
     * Read a colour.
     *
     * @param string $colour Colour as #rgb or #rrggbb.
     * @return int[]|null Red, green and blue, null if it is not a colour of this kind.
     */
    public static function parse(string $colour): ?array {
        $hex = ltrim(trim($colour), '#');
        if (preg_match('/^[0-9a-f]{3}$/i', $hex)) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        return preg_match('/^[0-9a-f]{6}$/i', $hex) ? array_map('hexdec', str_split($hex, 2)) : null;
    }

    /**
     * Move a colour towards black or white until it can be read on a surface.
     *
     * @param int[] $colour Red, green and blue.
     * @param int[] $surface Colour of the surface.
     * @param int[] $end Black or white.
     * @return int[]
     */
    private static function readable(array $colour, array $surface, array $end): array {
        $mixed = $colour;
        for ($step = 1; $step <= self::STEPS && self::contrast($mixed, $surface) < self::CONTRAST; $step++) {
            $mix = fn(int $from, int $to): int => (int) round($from + ($to - $from) * $step / self::STEPS);
            $mixed = array_map($mix, $colour, $end);
        }
        return $mixed;
    }

    /**
     * Relative luminance as defined by WCAG.
     *
     * @param int[] $colour Red, green and blue.
     * @return float From 0 to 1.
     */
    private static function luminance(array $colour): float {
        [$red, $green, $blue] = array_map(function (int $value): float {
            $share = $value / 255;
            return $share <= 0.04045 ? $share / 12.92 : (($share + 0.055) / 1.055) ** 2.4;
        }, $colour);
        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }
}
