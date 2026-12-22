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

/**
 * A question was asked.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class session_started extends session_base {
    #[\Override]
    protected function init() {
        parent::init();
        $this->data['crud'] = 'c';
    }

    #[\Override]
    public static function get_name() {
        return get_string('event:sessionstarted', 'mod_classpoll');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '$this->userid' started the poll session with id '$this->objectid' in the activity with "
            . "course module id '$this->contextinstanceid'.";
    }
}
