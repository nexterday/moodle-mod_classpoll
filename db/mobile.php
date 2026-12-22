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
 * Screens for the Moodle App.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$addons = [
    'mod_classpoll' => [
        'handlers' => [
            'classpoll' => [
                'delegate' => 'CoreCourseModuleDelegate',
                'method' => 'room_view',
                'displaydata' => [
                    'icon' => $CFG->wwwroot . '/mod/classpoll/pix/monologo.svg',
                    'class' => '',
                ],
                // A live question makes no sense offline.
                'offlinefunctions' => [],
                'displayprefetch' => false,
                'displaysize' => false,
            ],
        ],
        'lang' => [
            ['anonymoustag', 'mod_classpoll'],
            ['answerlabel:numeric', 'mod_classpoll'],
            ['answerlabel:text', 'mod_classpoll'],
            ['answerlabel:wordcloud', 'mod_classpoll'],
            ['app:control', 'mod_classpoll'],
            ['app:open', 'mod_classpoll'],
            ['cannotvote', 'mod_classpoll'],
            ['discuss', 'mod_classpoll'],
            ['enterpin', 'mod_classpoll'],
            ['error:emptyanswer', 'mod_classpoll'],
            ['error:notanumber', 'mod_classpoll'],
            ['join', 'mod_classpoll'],
            ['lookatslide', 'mod_classpoll'],
            ['lost', 'mod_classpoll'],
            ['lost:failed', 'mod_classpoll'],
            ['lost:sent', 'mod_classpoll'],
            ['noanswer', 'mod_classpoll'],
            ['notsaved', 'mod_classpoll'],
            ['offline', 'mod_classpoll'],
            ['participation', 'mod_classpoll'],
            ['paused', 'mod_classpoll'],
            ['pausedwith', 'mod_classpoll'],
            ['pausedwith:picture', 'mod_classpoll'],
            ['picture:position', 'mod_classpoll'],
            ['picture:tap', 'mod_classpoll'],
            ['recap', 'mod_classpoll'],
            ['recap:anonymous', 'mod_classpoll'],
            ['recap:correct', 'mod_classpoll'],
            ['recap:empty', 'mod_classpoll'],
            ['recap:incorrect', 'mod_classpoll'],
            ['recap:newer', 'mod_classpoll'],
            ['recap:older', 'mod_classpoll'],
            ['recap:purged', 'mod_classpoll'],
            ['round', 'mod_classpoll'],
            ['saved', 'mod_classpoll'],
            ['saved:picture', 'mod_classpoll'],
            ['send', 'mod_classpoll'],
            ['waiting', 'mod_classpoll'],
            ['waiting_desc', 'mod_classpoll'],
        ],
    ],
];
