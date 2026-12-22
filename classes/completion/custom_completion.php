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

namespace mod_classpoll\completion;

use core_completion\activity_custom_completion;
use mod_classpoll\local\participation;

/**
 * Completion by answering a number of questions.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class custom_completion extends activity_custom_completion {
    #[\Override]
    public function get_state(string $rule): int {
        $this->validate_rule($rule);
        $needed = (int) $this->cm->customdata['customcompletionrules'][$rule];
        $attended = participation::attended((int) $this->cm->instance, (int) $this->userid);
        return $attended >= $needed ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    #[\Override]
    public static function get_defined_custom_rules(): array {
        return ['completionanswers'];
    }

    #[\Override]
    public function get_custom_rule_descriptions(): array {
        $needed = (int) ($this->cm->customdata['customcompletionrules']['completionanswers'] ?? 0);
        return ['completionanswers' => get_string('completiondetail:answers', 'mod_classpoll', $needed)];
    }

    #[\Override]
    public function get_sort_order(): array {
        return ['completionview', 'completionanswers', 'completionusegrade', 'completionpassgrade'];
    }
}
