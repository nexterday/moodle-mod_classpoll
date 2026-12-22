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

use mod_classpoll\local\participation;
use mod_classpoll\room_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(custom_completion::class)]
#[CoversClass(participation::class)]
/**
 * Tests for completion by answering questions.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\completion\custom_completion
 * @covers     \mod_classpoll\local\participation
 */
final class custom_completion_test extends room_testcase {
    /**
     * The activity is complete once enough questions were answered.
     */
    public function test_completion(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $CFG->enablecompletion = true;
        $this->create_room(
            ['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionanswers' => 2],
            ['enablecompletion' => 1]
        );
        $student = (int) $this->students[0]->id;

        $states = [];
        for ($i = 0; $i < 2; $i++) {
            $id = (int) $this->manager->start('abcd')->id;
            $this->vote(0, 'A');
            $this->manager->act($id, 'finish');
            participation::update_completion($this->room);
            $states[] = (new custom_completion($this->room->cm, $student))->get_state('completionanswers');
        }
        $this->assertSame([COMPLETION_INCOMPLETE, COMPLETION_COMPLETE], $states);
        $completion = new \completion_info($this->room->cm->get_course());
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_data($this->room->cm, false, $student)->completionstate);
        $other = (int) $this->students[1]->id;
        $this->assertEquals(COMPLETION_INCOMPLETE, $completion->get_data($this->room->cm, false, $other)->completionstate);
    }

    /**
     * The rule is described with its number.
     */
    public function test_description(): void {
        $this->create_room(['completion' => 2, 'completionanswers' => 7], ['enablecompletion' => 1]);
        $rule = new custom_completion($this->room->cm, (int) $this->students[0]->id);
        $this->assertSame(['completionanswers'], custom_completion::get_defined_custom_rules());
        $this->assertStringContainsString('7', $rule->get_custom_rule_descriptions()['completionanswers']);
        $this->assertContains('completionanswers', $rule->get_sort_order());
    }
}
