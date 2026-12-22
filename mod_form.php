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
 * Settings form of the class poll activity.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_classpoll\local\recap;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Settings form of a poll room.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_classpoll_mod_form extends moodleform_mod {
    /**
     * Form fields.
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('roomname', 'mod_classpoll'), ['size' => 64]);
        $mform->setType('name', PARAM_TEXT);
        $mform->setDefault('name', get_string('roomname_default', 'mod_classpoll'));
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->standard_intro_elements();

        $mform->addElement('advcheckbox', 'anonymous', get_string('anonymous', 'mod_classpoll'));
        $mform->addHelpButton('anonymous', 'anonymous', 'mod_classpoll');

        $mform->addElement('select', 'recap', get_string('recapsetting', 'mod_classpoll'), [
            recap::SOLUTIONS => get_string('recapsetting:solutions', 'mod_classpoll'),
            recap::ANSWERS => get_string('recapsetting:answers', 'mod_classpoll'),
            recap::OFF => get_string('recapsetting:off', 'mod_classpoll'),
        ]);
        $mform->setDefault('recap', recap::SOLUTIONS);
        $mform->addHelpButton('recap', 'recapsetting', 'mod_classpoll');

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }
}
