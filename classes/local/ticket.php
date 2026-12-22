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
 * Signed proof that a user was allowed into a room a short while ago.
 *
 * The answer screen asks for the state of the room every two seconds. A ticket lets the heartbeat skip the enrolment and
 * capability checks, which cost several queries per request, until the ticket runs out. It only opens the state of the
 * room. Voting always runs the full checks.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ticket {
    /** @var int Seconds a ticket is valid. */
    public const LIFETIME = 1800;

    /**
     * Create a ticket. Call only after the full access checks.
     *
     * @param int $pollid Room.
     * @param int|string $holder User ID, or a name for other holders and purposes.
     * @param int $lifetime Seconds the ticket is valid.
     * @return string
     */
    public static function issue(int $pollid, int|string $holder, int $lifetime = self::LIFETIME): string {
        $expires = \core\di::get(\core\clock::class)->time() + $lifetime;
        return $expires . '-' . self::sign($pollid, $holder, $expires);
    }

    /**
     * Check a ticket.
     *
     * @param string $ticket Ticket.
     * @param int $pollid Room it is used for.
     * @param int|string $holder Who presents it, see {@see self::issue()}.
     * @return bool
     */
    public static function is_valid(string $ticket, int $pollid, int|string $holder): bool {
        if (!preg_match('/^(\d{1,12})-([0-9a-f]{64})$/', $ticket, $parts)) {
            return false;
        }
        $expires = (int) $parts[1];
        return $expires >= \core\di::get(\core\clock::class)->time()
            && hash_equals(self::sign($pollid, $holder, $expires), $parts[2]);
    }

    /**
     * Whether more than half of the time of a valid ticket has passed.
     *
     * @param string $ticket Ticket.
     * @return bool
     */
    public static function is_ageing(string $ticket): bool {
        return (int) $ticket < \core\di::get(\core\clock::class)->time() + self::LIFETIME / 2;
    }

    /**
     * Signature of a ticket.
     *
     * @param int $pollid Room.
     * @param int|string $holder Who the ticket belongs to.
     * @param int $expires Time the ticket runs out.
     * @return string
     */
    private static function sign(int $pollid, int|string $holder, int $expires): string {
        return site_key::sign("ticket:$pollid:$holder:$expires");
    }
}
