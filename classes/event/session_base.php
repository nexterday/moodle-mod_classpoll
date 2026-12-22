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

namespace mod_classpoll\event;

use mod_classpoll\local\room;

/**
 * Base of the events about a question asked in class.
 *
 * Votes are not logged: an entry per vote would fill the log and undo anonymous sessions.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class session_base extends \core\event\base {
    #[\Override]
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'classpoll_sessions';
    }

    /**
     * Create the event.
     *
     * @param room $room Room.
     * @param int $sessionid Session.
     * @return static
     */
    public static function from_session(room $room, int $sessionid): static {
        return static::create(['context' => $room->context, 'objectid' => $sessionid]);
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/mod/classpoll/view.php', ['id' => $this->contextinstanceid]);
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'classpoll_sessions', 'restore' => \core\event\base::NOT_MAPPED];
    }
}
