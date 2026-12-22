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
 * Room PINs.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class join_code {
    /** @var int Number of characters. */
    public const LENGTH = 4;

    /** @var int Longest text to type: both parts of a changing PIN and a space between them. */
    public const MAXTYPED = self::LENGTH + rotating_code::LENGTH + 1;

    /** @var string Characters in use. Pairs that look alike on a projector (0 and O, 1, I and L) are left out. */
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    /**
     * A PIN no other room has.
     *
     * @return string
     */
    public static function generate(): string {
        global $DB;
        do {
            $code = '';
            for ($i = 0; $i < self::LENGTH; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while ($DB->record_exists('classpoll', ['joincode' => $code]));
        return $code;
    }

    /**
     * A character that can be part of a PIN.
     *
     * @param int $number Any number that is not negative.
     * @return string
     */
    public static function character(int $number): string {
        return self::ALPHABET[$number % strlen(self::ALPHABET)];
    }

    /**
     * The part of a PIN that belongs to the room and never changes.
     *
     * @param string $code PIN as returned by {@see self::normalise()}.
     * @return string
     */
    public static function base(string $code): string {
        return strlen($code) === self::LENGTH + rotating_code::LENGTH ? substr($code, 0, self::LENGTH) : $code;
    }

    /**
     * The changing part of a PIN.
     *
     * @param string $code PIN as returned by {@see self::normalise()}.
     * @return string Empty if there is none.
     */
    public static function suffix(string $code): string {
        return substr($code, strlen(self::base($code)));
    }

    /**
     * Clean up a PIN typed by a person.
     *
     * @param string $code Typed text.
     * @return string Upper case letters and digits only.
     */
    public static function normalise(string $code): string {
        return \core_text::strtoupper(preg_replace('/[^a-z0-9]/i', '', $code));
    }
}
