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

use mod_classpoll\room_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(bank::class)]
/**
 * Tests for copying questions from the question bank.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\bank
 */
final class bank_test extends room_testcase {
    /** @var \core_question_generator Creates questions. */
    private \core_question_generator $questions;

    /** @var int Category in a question bank of the course. */
    private int $category;

    /**
     * Create a room and a question category in its course.
     */
    private function create_bank(): void {
        $this->create_room();
        $this->questions = $this->getDataGenerator()->get_plugin_generator('core_question');
        $this->category = $this->create_category((int) $this->room->poll->course);
    }

    /**
     * Create a category in a quiz, which can hold questions in every version of Moodle.
     *
     * @param int $courseid Course.
     * @return int
     */
    private function create_category(int $courseid): int {
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $courseid]);
        $context = \context_module::instance($quiz->cmid);
        return (int) $this->questions->create_question_category(['contextid' => $context->id])->id;
    }

    /**
     * Create a question.
     *
     * @param string $qtype Type.
     * @param string|null $which Example of the question type.
     * @param array $data Changes to the example.
     * @return int
     */
    private function create_question(string $qtype, ?string $which = null, array $data = []): int {
        return (int) $this->questions->create_question($qtype, $which, ['category' => $this->category] + $data)->id;
    }

    /**
     * Questions become plain text with their correct answer.
     */
    public function test_copy(): void {
        $this->create_bank();
        $choice = $this->create_question('multichoice', 'one_of_four', [
            'name' => 'a',
            'questiontext' => ['text' => '<p>Is 2 &lt; 3?</p><p>Really&nbsp;now?</p>', 'format' => FORMAT_HTML],
        ]);
        $truefalse = $this->create_question('truefalse', 'true', ['name' => 'b']);
        $bank = new bank($this->room);
        $this->assertSame([$this->category], array_keys($bank->categories()));
        $this->assertSame([$choice, $truefalse], array_keys($bank->questions($this->category)));

        [$first, $second] = $bank->copy($this->category, [$truefalse, $choice]);
        $this->assertSame('Is 2 < 3? Really now?', $first->prompt);
        $this->assertSame(['One', 'Two', 'Three', 'Four'], array_column($first->choices, 'label'));
        $this->assertSame(['A'], $first->correct);
        $this->assertSame(['True', 'False'], array_column($second->choices, 'label'));
        $this->assertSame('True', $second->type()->solution());
        $this->assertSame([], $bank->copy($this->category, []));
    }

    /**
     * Questions that would lose their meaning are listed with a reason and not copied.
     */
    public function test_unsuitable_questions(): void {
        $this->create_bank();
        $several = $this->create_question('multichoice', 'two_of_four');
        $picture = $this->create_question('truefalse', 'true', [
            'questiontext' => ['text' => '<p>What is this? <img src="@@PLUGINFILE@@/x.png" alt=""></p>', 'format' => FORMAT_HTML],
        ]);
        $long = $this->create_question('truefalse', 'true', [
            'questiontext' => ['text' => str_repeat('long ', 200), 'format' => FORMAT_HTML],
        ]);
        $this->create_question('shortanswer');
        $bank = new bank($this->room);
        $problems = array_column($bank->questions($this->category), 'problem');
        $this->assertEqualsCanonicalizing([
            get_string('import:multiple', 'mod_classpoll'),
            get_string('import:media', 'mod_classpoll'),
            get_string('import:toolong', 'mod_classpoll'),
        ], $problems);
        $this->assertSame([], $bank->copy($this->category, [$several, $picture, $long]));
    }

    /**
     * Only the newest version of a question is offered.
     */
    public function test_versions(): void {
        $this->create_bank();
        $old = $this->create_question('truefalse', 'true');
        $new = $this->questions->update_question(\question_bank::load_question_data($old), null, ['name' => 'New']);
        $bank = new bank($this->room);
        $this->assertSame([(int) $new->id], array_keys($bank->questions($this->category)));
    }

    /**
     * Questions of other courses cannot be read by guessing the category.
     */
    public function test_other_course(): void {
        $this->create_bank();
        $this->category = $this->create_category((int) $this->getDataGenerator()->create_course()->id);
        $id = $this->create_question('truefalse', 'true');
        $bank = new bank($this->room);
        $this->assertSame([], $bank->categories());
        $this->expectException(\invalid_parameter_exception::class);
        $bank->copy($this->category, [$id]);
    }

    /**
     * People who may only use their own questions do not see others.
     */
    public function test_own_questions_only(): void {
        global $DB;
        $this->create_bank();
        $this->create_question('truefalse', 'true');
        $mine = $this->create_question('truefalse', 'true');
        $tutor = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        $course = \context_course::instance((int) $this->room->poll->course);
        assign_capability('moodle/question:usemine', CAP_ALLOW, $role, $course->id);
        role_assign($role, $tutor->id, $course->id);
        $DB->set_field('question', 'createdby', $tutor->id, ['id' => $mine]);
        $this->setUser($tutor);
        $this->assertSame([$mine], array_keys((new bank($this->room))->questions($this->category)));
        $this->setUser($this->students[0]);
        $this->assertSame([], (new bank($this->room))->categories());
    }
}
