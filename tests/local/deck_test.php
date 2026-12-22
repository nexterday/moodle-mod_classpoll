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

use mod_classpoll\event\deck_updated;
use mod_classpoll\room_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(deck::class)]
#[CoversClass(deck_updated::class)]
#[CoversClass(recap::class)]
/**
 * Tests for prepared questions and for looking them up after class.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\deck
 * @covers     \mod_classpoll\event\deck_updated
 * @covers     \mod_classpoll\local\recap
 */
final class deck_test extends room_testcase {
    /** @var deck Deck of the room. */
    private deck $deck;

    /**
     * Prepare three questions.
     *
     * @param array $settings Settings of the room.
     * @return int[] Their IDs.
     */
    private function create_deck(array $settings = []): array {
        $this->create_room($settings);
        $this->deck = new deck($this->room);
        $this->deck->add([
            question::from_labels('First', ['x', 'y'], [0]),
            new question('numeric', 'Second', [], ['value' => 0, 'tolerance' => 0]),
            new question('wordcloud', 'Third'),
        ]);
        return array_keys($this->deck->questions());
    }

    /**
     * Texts of the deck in their order.
     *
     * @return string[]
     */
    private function prompts(): array {
        return array_values(array_map(fn(question $question): string => $question->prompt, $this->deck->questions()));
    }

    /**
     * Questions are asked one after the other. Instant questions in between change nothing.
     */
    public function test_order(): void {
        [$first, $second, $third] = $this->create_deck();
        $this->assertSame($first, $this->deck->next());
        $this->manager->ask($first);
        $this->assertSame($second, $this->deck->next());
        $this->manager->start('abcd', 'Instant');
        $this->assertSame($second, $this->deck->next());
        $this->assertSame(['First', 'Second', 'Third'], $this->prompts());
        $this->manager->ask($third);
        $this->assertSame(0, $this->deck->next());
        $this->assertEqualsCanonicalizing([$first, $third], $this->deck->asked());
    }

    /**
     * Questions move by one place and stop at the ends.
     */
    public function test_move(): void {
        [$first, , $third] = $this->create_deck();
        $this->deck->move($third, true);
        $this->assertSame(['First', 'Third', 'Second'], $this->prompts());
        $this->deck->move($first, true);
        $this->assertSame(['First', 'Third', 'Second'], $this->prompts());
        $this->deck->move($first, false);
        $this->assertSame(['Third', 'First', 'Second'], $this->prompts());
    }

    /**
     * Changing or removing a question leaves the results of earlier lectures alone.
     */
    public function test_asked_questions_are_kept(): void {
        global $DB;
        [$first, $second, $third] = $this->create_deck();
        $session = $this->manager->ask($first);
        $this->vote(0, 'A');
        $this->manager->ask($second);

        $this->deck->replace($first, question::from_labels('First, better', ['p', 'q', 'r'], []));
        $this->deck->replace($third, new question('wordcloud', 'Third, better'));
        $this->assertSame(['First, better', 'Second', 'Third, better'], $this->prompts());
        $this->assertSame('First', question::find((int) $session->questionid)->prompt);
        $this->assertArrayHasKey($third, $this->deck->questions());

        $this->deck->remove($second);
        $this->deck->remove($third);
        $this->assertSame(['First, better'], $this->prompts());
        $this->assertTrue($DB->record_exists('classpoll_questions', ['id' => $second]));
        $this->assertFalse($DB->record_exists('classpoll_questions', ['id' => $third]));
    }

    /**
     * Questions of another room are out of reach.
     */
    public function test_other_room(): void {
        [$first] = $this->create_deck();
        $this->create_room();
        $this->expectExceptionMessage(get_string('error:notindeck', 'mod_classpoll'));
        $this->manager->ask($first);
    }

    /**
     * Changes are logged.
     */
    public function test_event(): void {
        [$first] = $this->create_deck();
        $sink = $this->redirectEvents();
        $this->deck->remove($first);
        $events = $sink->get_events();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(deck_updated::class, $events[0]);
        $this->assertSame($this->room->id(), (int) $events[0]->objectid);
        $this->assertStringContainsString("'remove'", $events[0]->get_description());
        $this->assertStringContainsString('/mod/classpoll/deck.php', $events[0]->get_url()->out());
        $this->assertNotEmpty($events[0]->get_name());
    }

    /**
     * Students find their last answer and the correct one.
     */
    public function test_recap(): void {
        [$first, $second] = $this->create_deck();
        $session = $this->manager->ask($first);
        $this->vote(0, 'A');
        $this->vote(1, 'A');
        $this->manager->act((int) $session->id, 'repoll');
        $this->vote(0, 'B');
        $this->manager->ask($second);
        $this->vote(0, '0');
        $this->manager->start('abcd', 'Nobody answers');
        $this->manager->act((int) session_manager::find_active($this->room->id())->id, 'finish');

        $recap = new recap($this->room);
        $this->assertSame(2, $recap->count());
        $mine = $recap->entries((int) $this->students[0]->id);
        $this->assertSame(['Second', 'First'], array_column($mine, 'prompt'));
        $this->assertSame(['0', 'y'], array_column($mine, 'answer'));
        $this->assertSame([true, false], array_column($mine, 'correct'));
        $this->assertSame(['0', 'x'], array_column($mine, 'solution'));
        $this->assertSame(['', 'x'], array_column($recap->entries((int) $this->students[1]->id), 'answer'));
        $this->assertSame([], $recap->entries((int) $this->students[0]->id, 1));

        // While another group answers the first question, nobody can look up its answer.
        $this->manager->ask($first);
        $mine = $recap->entries((int) $this->students[0]->id);
        $this->assertSame(['0', ''], array_column($mine, 'solution'));
        $this->assertSame([true, null], array_column($mine, 'correct'));
    }

    /**
     * The room decides how much the recap tells.
     */
    public function test_recap_settings(): void {
        [$first] = $this->create_deck(['recap' => recap::ANSWERS, 'anonymous' => 1]);
        $session = $this->manager->ask($first);
        $this->vote(0, 'A');
        $this->manager->act((int) $session->id, 'finish');
        $recap = new recap($this->room);
        $this->assertTrue($recap->is_available());
        [$entry] = $recap->entries((int) $this->students[0]->id);
        $this->assertTrue($entry['anonymous']);
        $this->assertSame(['', null, ''], [$entry['answer'], $entry['correct'], $entry['solution']]);

        $this->create_room(['recap' => recap::OFF]);
        $this->assertFalse((new recap($this->room))->is_available());
        $this->assertSame([], (new recap($this->room))->entries((int) $this->students[0]->id));
    }
}
