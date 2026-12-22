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

namespace mod_classpoll;

use core\hook\output\before_footer_html_generation;
use mod_classpoll\local\course_notice;
use mod_classpoll\local\features;

/**
 * Callbacks for hooks of Moodle.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /**
     * Link to a running question on the pages of its course.
     *
     * @param before_footer_html_generation $hook Hook.
     */
    public static function before_footer_html_generation(before_footer_html_generation $hook): void {
        global $PAGE;
        if (during_initial_install() || !get_config('mod_classpoll', 'version')) {
            return;
        }
        if (!features::is_allowed(features::LINK) || !course_notice::fits($PAGE)) {
            return;
        }
        $cm = course_notice::live_room($PAGE->course);
        if ($cm) {
            $hook->add_html($hook->renderer->render_from_template('mod_classpoll/pill', [
                'url' => $cm->url->out(false),
                'name' => $cm->get_formatted_name(),
            ]));
        }
    }
}
