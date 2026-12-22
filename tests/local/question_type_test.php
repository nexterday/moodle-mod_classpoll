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
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(question::class)]
#[CoversClass(presets::class)]
#[CoversClass(question_type\base::class)]
#[CoversClass(question_type\choice::class)]
#[CoversClass(question_type\numeric::class)]
#[CoversClass(question_type\text::class)]
#[CoversClass(question_type\wordcloud::class)]
/**
 * Tests for the kinds of questions.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\question
 * @covers     \mod_classpoll\local\presets
 * @covers     \mod_classpoll\local\question_type\base
 * @covers     \mod_classpoll\local\question_type\choice
 * @covers     \mod_classpoll\local\question_type\numeric
 * @covers     \mod_classpoll\local\question_type\text
 * @covers     \mod_classpoll\local\question_type\wordcloud
 */
final class question_type_test extends room_testcase {
    /**
     * Typed answers and how they are stored.
     *
     * @return array[]
     */
    public static function typed_answers(): array {
        return [
            'comma' => ['numeric', ' 3,50 ', '3.5'],
            'negative' => ['numeric', '-2', '-2'],
            'no negative zero' => ['numeric', '-0.0000001', '0'],
            'zeros are kept' => ['numeric', '100', '100'],
            'too many decimals' => ['numeric', '0.12345678', '0.123457'],
            'text as number' => ['numeric', 'many', null],
            'empty number' => ['numeric', '', null],
            'huge number' => ['numeric', '1e300', null],
            'spaces and line breaks' => ['text', "  a\n\tb  ", 'a b'],
            'markup stays text' => ['text', '<b>2 < 3</b>', '<b>2 < 3</b>'],
            'direction override' => ['text', "abc\u{202E}def", 'abcdef'],
            'only spaces' => ['text', " \u{00A0} ", null],
            'long text' => ['text', str_repeat('ä', 300), str_repeat('ä', 200)],
            'long word' => ['wordcloud', str_repeat('x', 31), str_repeat('x', 30)],
        ];
    }

    /**
     * Whatever students type, only clean answers are stored.
     *
     * @dataProvider typed_answers
     * @param string $qtype Kind of question.
     * @param string $typed Typed text.
     * @param string|null $stored Stored answer, null if it is refused.
     */
    #[DataProvider('typed_answers')]
    public function test_clean_answer(string $qtype, string $typed, ?string $stored): void {
        if ($stored === null) {
            $this->expectException(\moodle_exception::class);
        }
        $this->assertSame($stored, (new question($qtype, 'Q'))->type()->clean_answer($typed));
    }

    /**
     * Spellings are counted together under the most common one.
     */
    public function test_word_cloud(): void {
        $type = (new question('wordcloud', 'Q'))->type();
        $counts = $type->merge_counts(['DNA' => 2, 'dna' => 1, 'cell' => 1, 'Äther' => 1, 'äther' => 3, '2026' => 1]);
        $this->assertSame(['äther' => 4, 'DNA' => 3, 'cell' => 1, 2026 => 1], $counts);
        $words = $type->display($counts, null, false)['words'];
        $this->assertSame([4, 3, 1, 1], array_values(array_column(
            array_reverse(\core_collator::asort_array_of_arrays_by_key($words, 'count') ? $words : []),
            'count'
        )));
        $sizes = array_column($words, 'size', 'text');
        $this->assertSame(5, $sizes['äther']);
        $this->assertSame(1, $sizes['cell']);
        $this->assertSame(1, $sizes['2026']);
        $this->assertSame([], $type->display([], null, false)['words']);
    }

    /**
     * Only the most frequent words fit on the projector.
     */
    public function test_word_cloud_limit(): void {
        $counts = ['often' => 2];
        for ($i = 0; $i < 100; $i++) {
            $counts["word$i"] = 1;
        }
        $words = (new question('wordcloud', 'Q'))->type()->display($counts, null, false)['words'];
        $this->assertCount(question_type\wordcloud::MAXWORDS, $words);
        $this->assertContains('often', array_column($words, 'text'));
    }

    /**
     * A few different numbers get a bar each, shared by both rounds.
     */
    public function test_numbers(): void {
        $question = new question('numeric', 'Q', [], ['value' => 3, 'tolerance' => 0.5]);
        $display = $question->type()->display(['3.5' => 1, '10' => 1, '3' => 2], ['1' => 4], true);
        $this->assertSame(['1', '3', '3.5', '10'], array_column($display['bars'], 'label'));
        $this->assertSame([0, 2, 1, 1], array_column($display['bars'], 'count'));
        $this->assertSame([0, 50, 25, 25], array_column($display['bars'], 'percent'));
        $this->assertSame([100, 0, 0, 0], array_column($display['bars'], 'previous'));
        $this->assertSame([false, true, true, false], array_column($display['bars'], 'correct'));
        $this->assertSame('Average 4.88, median 3.25', $display['note']);
        $this->assertSame('3 ± 0.5', $question->type()->solution());
        $this->assertTrue($question->type()->is_correct('2.5'));
        $this->assertFalse($question->type()->is_correct('2.4'));
        $this->assertSame(['bars' => [], 'note' => ''], $question->type()->display([], null, true));
    }

    /**
     * Many numbers are grouped, nobody is lost, and one absurd answer does not squeeze the others together.
     */
    public function test_number_ranges(): void {
        $counts = ['1000000' => 1];
        for ($i = 0; $i < 40; $i++) {
            $counts[(string) $i] = 1;
        }
        $question = new question('numeric', 'Q', [], ['value' => 12, 'tolerance' => 0]);
        $bars = $question->type()->display($counts, null, true)['bars'];
        $this->assertCount(8, $bars);
        $this->assertSame(41, array_sum(array_column($bars, 'count')));
        $this->assertGreaterThan(1, count(array_filter(array_column($bars, 'count'))));
        $this->assertStringStartsWith('≥', end($bars)['label']);
        $this->assertCount(1, array_filter(array_column($bars, 'correct')));
        $this->assertSame([-1], array_values(array_unique(array_column($bars, 'previous'))));
    }

    /**
     * If most answers are the same, the ranges cover everything.
     */
    public function test_number_ranges_without_spread(): void {
        $counts = ['5' => 100];
        for ($i = 10; $i < 22; $i++) {
            $counts[(string) $i] = 1;
        }
        $bars = (new question('numeric', 'Q'))->type()->display($counts, null, false)['bars'];
        $this->assertSame(112, array_sum(array_column($bars, 'count')));
    }

    /**
     * Open answers are shown while they exist, but never become part of the counts that are kept.
     */
    public function test_open_answers(): void {
        global $DB;
        $this->create_room();
        $id = (int) $this->manager->start('text', 'Why?')->id;
        $this->vote(0, 'Because I, Sam, say so');
        $this->vote(1, 'No idea');
        $session = $this->manager->act($id, 'finish');
        $results = results::for_session($session);
        $this->assertEqualsCanonicalizing(['Because I, Sam, say so', 'No idea'], $results['texts']);
        $this->assertSame(2, $results['total']);
        $this->assertStringNotContainsString('Sam', $DB->get_field('classpoll_sessions', 'tallies', ['id' => $id]));

        $DB->delete_records('classpoll_responses');
        $results = results::for_session($session);
        $this->assertSame([], $results['texts']);
        $this->assertSame(2, $results['total']);
    }

    /**
     * The correct answer is told only when the lecturer shows it, and hidden again for the next round.
     */
    public function test_solution(): void {
        $this->create_room();
        (new deck($this->room))->add([question::from_labels('Q', ['x', 'y'], [1])]);
        $id = (int) $this->manager->ask((new deck($this->room))->next())->id;
        $this->assertStringNotContainsString('correct', json_encode((new live_state())->get($this->room->id())));
        $results = results::for_session($this->manager->act($id, 'reveal'));
        $this->assertTrue($results['solvable']);
        $this->assertSame('', $results['solution']);
        $this->assertSame([false, false], array_column($results['bars'], 'correct'));
        $results = results::for_session($this->manager->act($id, 'solve'));
        $this->assertSame('y', $results['solution']);
        $this->assertSame([false, true], array_column($results['bars'], 'correct'));
        $this->assertSame('', results::for_session($this->manager->act($id, 'repoll'))['solution']);
        $this->assertSame('y', results::for_session($this->manager->act($id, 'finish'))['solution']);
    }

    /**
     * A kind of question that does not exist is a programming error.
     */
    public function test_unknown_kind(): void {
        $this->expectException(\coding_exception::class);
        (new question('base', 'Q'))->type();
    }
}
