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

namespace mod_classpoll\form;

use mod_classpoll\local\question;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(question_form::class)]
/**
 * Tests for the form of a prepared question.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\form\question_form
 */
final class question_form_test extends \advanced_testcase {
    /**
     * Send the form.
     *
     * @param string $qtype Kind of question.
     * @param array $data Entered values.
     * @return question|null
     */
    private function send(string $qtype, array $data): ?question {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/');
        question_form::mock_submit($data + ['prompt' => 'Q', 'choicecount' => 4]);
        return (new question_form(null, ['qtype' => $qtype, 'question' => null]))->get_question();
    }

    /**
     * Empty lines are skipped and the marks stay with their choices.
     */
    public function test_choices(): void {
        $question = $this->send('choice', ['choice' => [
            ['label' => 'x', 'correct' => 0],
            ['label' => '', 'correct' => 1],
            ['label' => '0', 'correct' => 1],
            ['label' => ' ', 'correct' => 0],
        ]]);
        $this->assertSame(['x', '0'], array_column($question->choices, 'label'));
        $this->assertSame(['B'], $question->correct);
    }

    /**
     * One choice is not enough.
     */
    public function test_too_few_choices(): void {
        $this->assertNull($this->send('choice', ['choice' => array_fill(0, 4, ['label' => '', 'correct' => 0])]));
    }

    /**
     * Zero is a correct number, an empty field is none.
     */
    public function test_numbers(): void {
        $this->assertEquals(['value' => 0, 'tolerance' => 0.5], $this->send('numeric', [
            'value' => '0',
            'tolerance' => '0,5',
        ])->correct);
        $this->assertSame([], $this->send('numeric', ['value' => '', 'tolerance' => '0'])->correct);
        $this->assertNull($this->send('numeric', ['value' => 'x', 'tolerance' => '0']));
        $this->assertNull($this->send('numeric', ['value' => '1', 'tolerance' => '-1']));
    }

    /**
     * A question to edit fills the form.
     */
    public function test_edit(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/');
        $question = question::from_labels('Which?', ['a', 'b', 'c', 'd', 'e & f'], [4]);
        $html = (new question_form(null, ['qtype' => 'choice', 'question' => $question]))->render();
        $this->assertStringContainsString('Which?', $html);
        $this->assertStringContainsString('value="e &amp; f"', $html);
        $this->assertSame(1, substr_count($html, 'checked'));
        $question = new question('numeric', 'Q', [], ['value' => 1.5, 'tolerance' => 0]);
        $html = (new question_form(null, ['qtype' => 'numeric', 'question' => $question]))->render();
        $this->assertStringContainsString('value="1.5"', $html);
    }
}
