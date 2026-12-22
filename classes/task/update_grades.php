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

namespace mod_classpoll\task;

use mod_classpoll\local\gradebook;
use mod_classpoll\local\participation;
use mod_classpoll\local\room;
use mod_classpoll\local\session_manager;

/**
 * Updates grades and completion after a question, so the lecturer does not have to wait for it.
 *
 * Every question queues its own task. If another question has ended since, its task does the work for both.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class update_grades extends \core\task\adhoc_task {
    /**
     * Queue the task for a session that has just ended.
     *
     * @param int $pollid Room.
     * @param int $sessionid Session.
     */
    public static function queue(int $pollid, int $sessionid): void {
        $task = new self();
        $task->set_custom_data(['pollid' => $pollid, 'sessionid' => $sessionid]);
        \core\task\manager::queue_adhoc_task($task);
    }

    #[\Override]
    public function get_name() {
        return get_string('task:updategrades', 'mod_classpoll');
    }

    #[\Override]
    public function execute() {
        global $DB;
        ['pollid' => $pollid, 'sessionid' => $sessionid] = (array) $this->get_custom_data();
        if (!$DB->record_exists('classpoll', ['id' => $pollid])) {
            return;
        }
        $newer = 'pollid = ? AND id > ? AND status = ?';
        if ($DB->record_exists_select('classpoll_sessions', $newer, [$pollid, $sessionid, session_manager::CLOSED])) {
            return;
        }
        $room = room::from_id($pollid);
        if ($room->cm->deletioninprogress) {
            return;
        }
        participation::update_completion($room);
        if (!(new gradebook($room->poll))->update_grades()) {
            throw new \moodle_exception('error:gradebook', 'mod_classpoll');
        }
    }
}
