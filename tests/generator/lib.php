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

/**
 * Test data generator of the class poll activity.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_classpoll_generator extends testing_module_generator {
    #[\Override]
    public function create_instance($record = null, ?array $options = null) {
        global $DB;
        $record = (object) (array) $record;
        $record->anonymous ??= 0;
        $record->confusion ??= 1;
        $record->discussion ??= 120;
        $record->rotating ??= 0;
        $record->conference ??= 0;
        $record->recap ??= 2;
        $record->grade ??= 100;
        $record->grade_correctness ??= 0;
        $record->cleanup ??= 0;
        $record->cleanupdelay ??= 30 * DAYSECS;
        $record->completionanswers ??= 0;
        $joincode = $record->joincode ?? '';
        $instance = parent::create_instance($record, $options);
        // New rooms get a random PIN. Tests that type it need a known one.
        if ($joincode !== '') {
            $DB->set_field('classpoll', 'joincode', $joincode, ['id' => $instance->id]);
            $instance->joincode = $joincode;
        }
        return $instance;
    }
}
