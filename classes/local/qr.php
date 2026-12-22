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
 * QR codes, drawn on the server without outside services.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class qr {
    /** @var int Empty modules around the code. Scanners need at least four. */
    private const MARGIN = 4;

    /**
     * Draw a QR code as SVG that scales to any size.
     *
     * The colours are fixed, because many scanners cannot read light codes on a dark background.
     *
     * @param string $text Text to encode.
     * @param string $label Description for screen readers.
     * @return string SVG markup.
     */
    public static function svg(string $text, string $label): string {
        $matrix = (new \core_qrcode($text))->getBarcodeArray();
        $path = '';
        foreach ($matrix['bcode'] as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $path .= 'M' . ($x + self::MARGIN) . ' ' . ($y + self::MARGIN) . 'h1v1h-1z';
                }
            }
        }
        $size = $matrix['num_cols'] + 2 * self::MARGIN;
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $size . ' ' . $size . '" role="img" aria-label="'
            . s($label) . '" shape-rendering="crispEdges"><path fill="#fff" d="M0 0h' . $size . 'v' . $size . 'H0z"/>'
            . '<path fill="#000" d="' . $path . '"/></svg>';
    }
}
