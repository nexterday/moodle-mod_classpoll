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
 * Backup task of the class poll activity.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/classpoll/backup/moodle2/backup_classpoll_stepslib.php');

/**
 * Backs up one poll room.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_classpoll_activity_task extends backup_activity_task {
    /**
     * There are no settings of its own.
     */
    protected function define_my_settings() {
    }

    /**
     * One file holds everything.
     */
    protected function define_my_steps() {
        $this->add_step(new backup_classpoll_activity_structure_step('classpoll_structure', 'classpoll.xml'));
    }

    /**
     * Replace links to poll rooms, so they can be adapted when they are restored.
     *
     * @param string $content HTML.
     * @return string
     */
    public static function encode_content_links($content) {
        global $CFG;
        $base = preg_quote($CFG->wwwroot . '/mod/classpoll/', '~');
        $content = preg_replace('~' . $base . 'index\.php\?id=([0-9]+)~', '$@CLASSPOLLINDEX*$1@$', $content);
        return preg_replace('~' . $base . 'view\.php\?id=([0-9]+)~', '$@CLASSPOLLVIEWBYID*$1@$', $content);
    }
}
