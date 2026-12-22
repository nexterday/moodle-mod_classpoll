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

use mod_classpoll\local\cleanup;
use mod_classpoll\local\confusion;
use mod_classpoll\local\room;

/**
 * Clears up poll rooms after class and ends questions that were forgotten.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class clean_up extends \core\task\scheduled_task {
    #[\Override]
    public function get_name() {
        return get_string('task:cleanup', 'mod_classpoll');
    }

    #[\Override]
    public function execute() {
        confusion::delete_old();
        foreach (cleanup::due() as $pollid) {
            // A problem in one room must not stop the others. The next run tries again.
            try {
                $done = (new cleanup(room::from_id($pollid)))->run();
                mtrace("Poll room $pollid: " . ($done ? 'done' : 'grades could not be saved, so nothing was deleted'));
            } catch (\Throwable $e) {
                mtrace_exception($e);
            }
        }
    }
}
