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

use mod_classpoll\local\cleanup;
use mod_classpoll\local\recap;
use mod_classpoll\local\session_manager;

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

        $this->add_classroom_elements();
        $this->add_cleanup_elements();
        $this->add_grade_elements();

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * Tools for the lecture.
     */
    private function add_classroom_elements(): void {
        $mform = $this->_form;
        $mform->addElement('header', 'classroomheader', get_string('classroom', 'mod_classpoll'));
        $mform->addElement('advcheckbox', 'confusion', get_string('confusion', 'mod_classpoll'));
        $mform->setDefault('confusion', 1);
        $mform->addHelpButton('confusion', 'confusion', 'mod_classpoll');

        $times = [0 => get_string('discussion:none', 'mod_classpoll')];
        foreach (session_manager::DISCUSSIONS as $seconds) {
            $times[$seconds] = format_time($seconds);
        }
        $mform->addElement('select', 'discussion', get_string('discussion', 'mod_classpoll'), $times);
        $mform->setDefault('discussion', session_manager::DEFAULTDISCUSSION);
        $mform->addHelpButton('discussion', 'discussion', 'mod_classpoll');

        $mform->addElement('advcheckbox', 'rotating', get_string('rotating', 'mod_classpoll'));
        $mform->addHelpButton('rotating', 'rotating', 'mod_classpoll');

        if (get_config('mod_classpoll', 'allowconference')) {
            $mform->addElement('advcheckbox', 'conference', get_string('conference', 'mod_classpoll'));
            $mform->addHelpButton('conference', 'conference', 'mod_classpoll');
        }
    }

    /**
     * What happens after class.
     */
    private function add_cleanup_elements(): void {
        $mform = $this->_form;
        $mform->addElement('header', 'cleanupheader', get_string('cleanup', 'mod_classpoll'));
        $mform->addElement('select', 'cleanup', get_string('cleanupmode', 'mod_classpoll'), [
            cleanup::KEEP => get_string('cleanupmode:keep', 'mod_classpoll'),
            cleanup::PURGE => get_string('cleanupmode:purge', 'mod_classpoll'),
            cleanup::HIDE => get_string('cleanupmode:hide', 'mod_classpoll'),
            cleanup::PURGE_AND_HIDE => get_string('cleanupmode:both', 'mod_classpoll'),
        ]);
        $mform->setDefault('cleanup', cleanup::KEEP);
        $mform->addHelpButton('cleanup', 'cleanupmode', 'mod_classpoll');

        $delays = [];
        foreach (cleanup::DELAYS as $delay) {
            $delays[$delay] = $delay ? format_time($delay) : get_string('cleanupdelay:none', 'mod_classpoll');
        }
        $mform->addElement('select', 'cleanupdelay', get_string('cleanupdelay', 'mod_classpoll'), $delays);
        $mform->setDefault('cleanupdelay', cleanup::DEFAULTDELAY);
        $mform->hideIf('cleanupdelay', 'cleanup', 'eq', cleanup::KEEP);
    }

    /**
     * Points, category and grade to pass of both grades. The standard elements know only one grade.
     */
    private function add_grade_elements(): void {
        global $CFG, $COURSE;
        $mform = $this->_form;
        $mform->addElement('header', 'modstandardgrade', get_string('gradenoun'));
        $categories = grade_get_categories_menu($COURSE->id, $this->_outcomesused);
        foreach (['' => $CFG->gradepointdefault, '_correctness' => 0] as $suffix => $default) {
            $grade = 'grade' . $suffix;
            $label = $suffix ? 'gradecorrectness' : 'gradeparticipation';
            $mform->addElement('text', $grade, get_string($label, 'mod_classpoll'), ['size' => 4]);
            $mform->setType($grade, PARAM_INT);
            $mform->setDefault($grade, $default);
            $mform->addHelpButton($grade, $label, 'mod_classpoll');

            $mform->addElement('select', 'gradecat' . $suffix, get_string('gradecategoryonmodform', 'grades'), $categories);
            $mform->addHelpButton('gradecat' . $suffix, 'gradecategoryonmodform', 'grades');
            $mform->hideIf('gradecat' . $suffix, $grade, 'eq', 0);

            $mform->addElement('float', 'gradepass' . $suffix, get_string('gradepass', 'grades'));
            $mform->addHelpButton('gradepass' . $suffix, 'gradepass', 'grades');
            $mform->setDefault('gradepass' . $suffix, '');
            $mform->hideIf('gradepass' . $suffix, $grade, 'eq', 0);
        }
    }

    #[\Override]
    public function add_completion_rules() {
        $mform = $this->_form;
        $suffix = $this->get_suffix();
        $label = get_string('completionanswers', 'mod_classpoll');
        $unit = get_string('questions', 'mod_classpoll');
        $group = [
            $mform->createElement('checkbox', 'completionanswersenabled' . $suffix, '', $label),
            $mform->createElement('text', 'completionanswers' . $suffix, $unit, ['size' => 3]),
            $mform->createElement('static', 'completionanswersunit' . $suffix, '', $unit),
        ];
        $mform->setType('completionanswers' . $suffix, PARAM_INT);
        $mform->addGroup($group, 'completionanswersgroup' . $suffix, '', ' ', false);
        $mform->hideIf('completionanswers' . $suffix, 'completionanswersenabled' . $suffix, 'notchecked');
        return ['completionanswersgroup' . $suffix];
    }

    #[\Override]
    public function completion_rule_enabled($data) {
        $suffix = $this->get_suffix();
        return !empty($data['completionanswersenabled' . $suffix]) && (int) $data['completionanswers' . $suffix] > 0;
    }

    #[\Override]
    public function data_preprocessing(&$defaultvalues) {
        parent::data_preprocessing($defaultvalues);
        $suffix = $this->get_suffix();
        $needed = (int) ($defaultvalues['completionanswers' . $suffix] ?? 0);
        $defaultvalues['completionanswersenabled' . $suffix] = $needed > 0 ? 1 : 0;
        $defaultvalues['completionanswers' . $suffix] = $needed ?: 1;
    }

    #[\Override]
    public function data_postprocessing($data) {
        parent::data_postprocessing($data);
        if (isset($data->gradepass_correctness)) {
            $data->gradepass_correctness = unformat_float($data->gradepass_correctness);
        }
        // Without the unlock button these fields are not part of the form data and must stay as they are.
        if (!empty($data->completionunlocked)) {
            $suffix = $this->get_suffix();
            $automatic = ($data->{'completion' . $suffix} ?? 0) == COMPLETION_TRACKING_AUTOMATIC;
            if (!$automatic || empty($data->{'completionanswersenabled' . $suffix})) {
                $data->{'completionanswers' . $suffix} = 0;
            }
        }
    }

    #[\Override]
    public function validation($data, $files) {
        global $CFG;
        $pointerrors = [];
        foreach (['grade', 'grade_correctness'] as $field) {
            if ($data[$field] < 0 || $data[$field] > $CFG->gradepointmax) {
                $pointerrors[$field] = get_string('error:points', 'mod_classpoll', $CFG->gradepointmax);
                // Moodle would look for a scale with the number of a negative grade.
                $data[$field] = 0;
            }
        }
        return $pointerrors + parent::validation($data, $files);
    }
}
