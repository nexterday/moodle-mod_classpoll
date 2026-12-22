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
 * Tells people on course pages that a question is running.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_notice {
    /**
     * Whether a question is running in a room.
     *
     * @param int $pollid Room.
     * @return bool
     */
    public static function is_live(int $pollid): bool {
        return (new live_state())->get($pollid)['status'] !== 'waiting';
    }

    /**
     * Badge next to the name of a room on the course page.
     *
     * @param \cm_info $cm Course module.
     * @return string HTML.
     */
    public static function badge(\cm_info $cm): string {
        $live = self::is_live((int) $cm->instance);
        $class = $live ? 'badge rounded-pill text-bg-success' : 'badge rounded-pill border text-body-secondary';
        return \html_writer::span(get_string($live ? 'badge:live' : 'badge:standby', 'mod_classpoll'), $class);
    }

    /**
     * A room of a course where the current user can answer a question right now.
     *
     * @param \stdClass $course Course.
     * @return \cm_info|null Null if there is none.
     */
    public static function live_room(\stdClass $course): ?\cm_info {
        foreach (get_fast_modinfo($course)->get_instances_of('classpoll') as $cm) {
            if ($cm->uservisible && self::is_live((int) $cm->instance) && has_capability('mod/classpoll:vote', $cm->context)) {
                return $cm;
            }
        }
        return null;
    }

    /**
     * Whether a page may carry the link to a running question.
     *
     * Course pages and first pages of activities may. Pages where people work, such as a quiz attempt, must not.
     *
     * @param \moodle_page $page Page.
     * @return bool
     */
    public static function fits(\moodle_page $page): bool {
        if ((int) $page->course->id === (int) SITEID || !isloggedin() || isguestuser()) {
            return false;
        }
        return $page->pagelayout === 'course'
            || ($page->pagelayout === 'incourse' && preg_match('/^mod-(?!classpoll-)[a-z0-9_]+-view$/', $page->pagetype));
    }
}
