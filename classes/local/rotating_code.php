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
 * The part of a PIN that changes every few seconds, so a PIN sent to somebody outside the lecture hall is soon useless.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class rotating_code {
    /** @var int Number of characters. */
    public const LENGTH = 2;

    /** @var int Seconds a code is on the projector. */
    public const PERIOD = 15;

    /** @var int How many codes before the current one are still accepted, for people who type slowly. */
    private const GRACE = 2;

    /**
     * The code on the projector.
     *
     * @param int $pollid Room.
     * @return string
     */
    public static function current(int $pollid): string {
        return self::at($pollid, intdiv(self::now(), self::PERIOD));
    }

    /**
     * Seconds until the next code.
     *
     * @return int At least 1.
     */
    public static function seconds_left(): int {
        return self::PERIOD - self::now() % self::PERIOD;
    }

    /**
     * Whether a code was on the projector at a time, or shortly before it.
     *
     * @param int $pollid Room.
     * @param string $code Code.
     * @param int $time When somebody entered it.
     * @return bool
     */
    public static function is_valid(int $pollid, string $code, int $time): bool {
        $period = intdiv($time, self::PERIOD);
        for ($i = 0; $i <= self::GRACE; $i++) {
            if (hash_equals(self::at($pollid, $period - $i), $code)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Code of a period.
     *
     * @param int $pollid Room.
     * @param int $period Number of the period.
     * @return string
     */
    private static function at(int $pollid, int $period): string {
        $signature = site_key::sign("code:$pollid:$period");
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= join_code::character((int) hexdec(substr($signature, 8 * $i, 8)));
        }
        return $code;
    }

    /**
     * Current time.
     *
     * @return int
     */
    private static function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }
}
