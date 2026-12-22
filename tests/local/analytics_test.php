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

#[CoversClass(analytics::class)]
#[CoversClass(question_result::class)]
/**
 * Tests for the figures about questions.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\analytics
 * @covers     \mod_classpoll\local\question_result
 */
final class analytics_test extends room_testcase {
    /**
     * Rounds are compared by their share of correct answers.
     */
    public function test_rounds_and_gain(): void {
        $this->create_room();
        $deck = new deck($this->room);
        $deck->add([question::from_labels('Which?', ['One', 'Two'], [1])]);
        $id = (int) $this->manager->ask($deck->next())->id;
        $this->vote(0, 'A');
        $this->vote(1, 'A');
        $this->vote(2, 'B');
        $this->manager->act($id, 'repoll');
        $this->vote(0, 'A');
        $this->vote(1, 'B');
        $this->assertSame([], (new analytics($this->room))->questions());
        $this->manager->act($id, 'finish');

        $analytics = new analytics($this->room);
        $result = $analytics->questions()[0];
        $this->assertSame([
            ['round' => 1, 'answers' => 3, 'correct' => 1, 'percent' => 33],
            ['round' => 2, 'answers' => 2, 'correct' => 1, 'percent' => 50],
        ], $result->rounds());
        $this->assertSame(17, $result->gain());
        $this->assertSame(['points' => 17, 'questions' => 1], $analytics->gain());
        $this->assertSame('One: 2; Two: 1', $result->describe(1));
        $this->assertSame([50, 50], array_column($result->display()['bars'], 'percent'));
        $this->assertSame([false, true], array_column($result->display()['bars'], 'correct'));
    }

    /**
     * All kinds of questions have results, and the hardest ones can come first.
     */
    public function test_kinds(): void {
        $this->create_room();
        $this->manager->start('text');
        $this->vote(0, 'Nobody may read this later');
        $this->manager->start('wordcloud');
        $this->vote(0, '42');
        $this->vote(1, 'Cell');
        $deck = new deck($this->room);
        $deck->add([
            new question('numeric', 'Easy', [], ['value' => 8, 'tolerance' => 0]),
            new question('numeric', 'Hard', [], ['value' => 9, 'tolerance' => 0]),
        ]);
        $this->manager->ask($deck->next());
        $this->vote(0, '8');
        $this->manager->ask($deck->next());
        $this->vote(0, '8');
        // Nobody answers this one, so it is not listed.
        $id = (int) $this->manager->start('abcd', 'Ignored')->id;
        $this->manager->act($id, 'finish');

        $analytics = new analytics($this->room);
        $prompt = fn(question_result $result): string => $result->question->prompt;
        $prompts = fn(array $results): array => array_map($prompt, $results);
        $this->assertSame(['Hard', 'Easy', '', ''], $prompts($analytics->questions()));
        $this->assertSame(['Hard', 'Easy', '', ''], $prompts($analytics->hardest()));
        [$hard, $easy, $words, $text] = $analytics->questions();
        $this->assertSame([0, 100, null, null], [$hard->percent(), $easy->percent(), $words->percent(), $text->percent()]);
        $this->assertSame('8: 1', $easy->describe(1));
        $this->assertSame('42: 1; Cell: 1', $words->describe(1));
        $this->assertCount(2, $words->display()['words']);
        $this->assertSame('', $text->describe(1));
        $this->assertNull($hard->gain());
        $this->assertSame(['points' => 0, 'questions' => 0], $analytics->gain());
    }

    /**
     * The clean-up deletes answers, but the figures stay the same.
     */
    public function test_figures_survive_the_cleanup(): void {
        global $DB;
        $this->create_room(['cleanup' => cleanup::PURGE, 'cleanupdelay' => 0]);
        $id = (int) $this->manager->start('abcd')->id;
        $this->vote(0, 'A');
        $this->manager->act($id, 'finish');
        $before = (new analytics($this->room))->questions()[0]->rounds();
        $this->assertTrue((new cleanup($this->room))->run());
        $this->assertSame(0, $DB->count_records('classpoll_responses'));
        $this->assertSame($before, (new analytics($this->room))->questions()[0]->rounds());
        $this->assertSame(1, $before[0]['answers']);
    }
}
