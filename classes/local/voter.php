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
 * Identifies voters within a session.
 *
 * Named sessions use the user ID. Anonymous sessions use a hash keyed with a random salt of the session. The salt is
 * needed while the session runs, so people can change their answer and get credit for taking part. It is erased when the
 * session closes, and from then on nobody can tell who gave an answer. Visitors have no user ID, a random key stands for them.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class voter {
    /**
     * Key of a user in a session that has not been closed.
     *
     * @param \stdClass $session Record of classpoll_sessions.
     * @param int $userid User, 0 for visitors.
     * @param visitor|null $visitor Visitor.
     * @return string
     */
    public static function key(\stdClass $session, int $userid, ?visitor $visitor = null): string {
        return $session->anonymous
            ? hash_hmac('sha256', $visitor->key ?? (string) $userid, $session->salt)
            : self::name($userid, $visitor);
    }

    /**
     * Name of a person that does not depend on a session.
     *
     * @param int $userid User, 0 for visitors.
     * @param visitor|null $visitor Visitor.
     * @return string
     */
    public static function name(int $userid, ?visitor $visitor = null): string {
        return $visitor ? 'v' . $visitor->key : 'u' . $userid;
    }
}
