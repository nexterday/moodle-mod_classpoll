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
 * People who take part in an open room without being enrolled, with or without an account.
 *
 * All that is known about them is a random key per browser session and room. It keeps one answer per browser and is never
 * connected to an account. The key travels in a signed ticket, because their requests run without a login.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class visitor {
    /**
     * Constructor.
     *
     * @param string $key 32 hexadecimal digits.
     */
    private function __construct(
        /** @var string 32 hexadecimal digits. */
        public readonly string $key
    ) {
    }

    /**
     * Whether the site and the room let people in who are not enrolled.
     *
     * @param room $room Room.
     * @return bool False also if students could not open the room at the moment.
     */
    public static function are_welcome(room $room): bool {
        return $room->poll->conference
            && get_config('mod_classpoll', 'allowconference')
            && $room->cm->visible
            && $room->cm->get_course()->visible
            && $room->cm->available;
    }

    /**
     * Whether the current user belongs to the course of a room and is no visitor.
     *
     * @param room $room Room.
     * @return bool
     */
    public static function is_member(room $room): bool {
        return isloggedin() && !isguestuser() && (
            is_enrolled($room->context, null, '', true) || has_capability('mod/classpoll:control', $room->context)
        );
    }

    /**
     * The visitor behind the current browser session.
     *
     * @param room $room Room.
     * @return self
     */
    public static function from_session(room $room): self {
        global $SESSION;
        $SESSION->mod_classpoll_visitor[$room->id()] ??= bin2hex(random_bytes(16));
        return new self($SESSION->mod_classpoll_visitor[$room->id()]);
    }

    /**
     * The visitor who holds a ticket.
     *
     * @param string $ticket Ticket.
     * @param int $pollid Room.
     * @return self
     * @throws \moodle_exception If the ticket is not valid. A reload of the page gives a new one.
     */
    public static function from_ticket(string $ticket, int $pollid): self {
        [$key, $rest] = explode('-', $ticket, 2) + ['', ''];
        if (!preg_match('/^[0-9a-f]{32}$/', $key) || !ticket::is_valid($rest, $pollid, "visitor$key")) {
            throw new \moodle_exception('error:notadmitted', 'mod_classpoll');
        }
        return new self($key);
    }

    /**
     * Ticket for the requests of this visitor.
     *
     * @param int $pollid Room.
     * @return string
     */
    public function ticket(int $pollid): string {
        return $this->key . '-' . ticket::issue($pollid, "visitor$this->key");
    }

    /**
     * Check that the room is still open to visitors.
     *
     * @param room $room Room.
     * @throws \moodle_exception If it is not.
     */
    public static function require_welcome(room $room): void {
        if (!self::are_welcome($room)) {
            throw new \moodle_exception('error:notadmitted', 'mod_classpoll');
        }
    }
}
