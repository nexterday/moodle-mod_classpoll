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
 * Who may answer in a room whose PIN changes all the time.
 *
 * Entering the current PIN admits the browser session for the length of a lecture. The time of the scan counts and not the
 * time of the login after it, because a login can take longer than a PIN lasts.
 *
 * The Moodle App has no browser session. There a signed pass for one user and room takes its place.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class admission {
    /** @var int Seconds an admission lasts. */
    public const LIFETIME = 4 * HOURSECS;

    /** @var int Seconds between the scan and the end of the login. */
    private const LOGINTIME = 10 * MINSECS;

    /** @var int Wrong PINs before somebody has to wait. */
    public const MAXFAILURES = 5;

    /** @var int Seconds to wait then. */
    public const WAIT = 15 * MINSECS;

    /**
     * Remember when a PIN was scanned or typed. Works before login.
     *
     * @param string $code PIN as returned by {@see join_code::normalise()}.
     */
    public static function arrive(string $code): void {
        global $SESSION;
        $SESSION->mod_classpoll_arrival = ['code' => $code, 'time' => self::now()];
    }

    /**
     * Whether the current session may answer.
     *
     * @param room $room Room.
     * @param string $pass Pass from {@see self::issue_pass()}, if there is one.
     * @return bool Always true if the PIN of the room does not change.
     */
    public static function is_admitted(room $room, string $pass = ''): bool {
        global $SESSION, $USER;
        if (!features::in_use($room->poll, 'rotating')) {
            return true;
        }
        if ($pass !== '' && ticket::is_valid($pass, $room->id(), 'pass' . $USER->id)) {
            return true;
        }
        $entry = $SESSION->mod_classpoll_admitted[$room->id()] ?? null;
        return $entry && $entry['userid'] === (int) $USER->id && $entry['until'] >= self::now();
    }

    /**
     * Stop everybody who has not entered the current PIN.
     *
     * @param room $room Room.
     * @param string $pass Pass, if there is one.
     * @throws \moodle_exception If the session is not admitted.
     */
    public static function require(room $room, string $pass = ''): void {
        if (!self::is_admitted($room, $pass)) {
            throw new \moodle_exception('error:notadmitted', 'mod_classpoll');
        }
    }

    /**
     * Create a pass for the current user, for clients without a browser session. Call only after the user was admitted.
     *
     * @param room $room Room.
     * @return string
     */
    public static function issue_pass(room $room): string {
        global $USER;
        return ticket::issue($room->id(), 'pass' . $USER->id, self::LIFETIME);
    }

    /**
     * Admit the current session if its PIN is right.
     *
     * @param room $room Room.
     * @param string $code PIN with the changing part, as returned by {@see join_code::normalise()}.
     * @return string Name of the language string that says what is wrong, empty if the session is admitted.
     */
    public static function admit(room $room, string $code): string {
        global $SESSION, $USER;
        $arrival = $SESSION->mod_classpoll_arrival ?? null;
        // A scan counts once. Otherwise the first PIN somebody entered would open the room forever.
        unset($SESSION->mod_classpoll_arrival);
        if (self::is_admitted($room)) {
            return '';
        }
        if (self::failures($room) >= self::MAXFAILURES) {
            return 'error:toomanytries';
        }
        $now = self::now();
        $scanned = $arrival && $arrival['code'] === $code && $arrival['time'] >= $now - self::LOGINTIME;
        $suffix = join_code::suffix($code);
        $known = join_code::base($code) === $room->poll->joincode;
        if (!$known || !rotating_code::is_valid($room->id(), $suffix, $scanned ? $arrival['time'] : $now)) {
            self::count_failure($room);
            return 'error:oldcode';
        }
        $SESSION->mod_classpoll_admitted[$room->id()] = ['userid' => (int) $USER->id, 'until' => $now + self::LIFETIME];
        return '';
    }

    /**
     * Wrong PINs of the current person in this room.
     *
     * @param room $room Room.
     * @return int
     */
    private static function failures(room $room): int {
        $entry = self::cache()->get(self::person($room));
        return $entry && $entry['time'] > self::now() - self::WAIT ? $entry['count'] : 0;
    }

    /**
     * Note a wrong PIN.
     *
     * @param room $room Room.
     */
    private static function count_failure(room $room): void {
        self::cache()->set(self::person($room), ['count' => self::failures($room) + 1, 'time' => self::now()]);
    }

    /**
     * Key of the current person. People without an account are told apart by their browser session, not by their address,
     * because a whole lecture hall can share one.
     *
     * @param room $room Room.
     * @return string
     */
    private static function person(room $room): string {
        global $USER;
        $person = isloggedin() && !isguestuser() ? 'u' . $USER->id : 'v' . visitor::from_session($room)->key;
        return sha1($room->id() . ':' . $person);
    }

    /**
     * Cache of failures.
     *
     * @return \cache
     */
    private static function cache(): \cache {
        return \cache::make('mod_classpoll', 'failures');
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
