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

#[CoversClass(export::class)]
/**
 * Tests for exported tables.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\export
 */
final class export_test extends room_testcase {
    /**
     * Ask a question with two rounds and a word cloud.
     */
    private function lecture(): void {
        $this->mock_clock_with_frozen(1798000000);
        $this->create_room(['name' => 'Physics & more']);
        $deck = new deck($this->room);
        $deck->add([question::from_labels('Which?', ['One', 'Two'], [1])]);
        $id = (int) $this->manager->ask($deck->next())->id;
        $this->vote(0, 'A');
        $this->manager->act($id, 'repoll');
        $this->vote(0, 'B');
        $id = (int) $this->manager->start('wordcloud')->id;
        $this->vote(0, '=1+1');
        $this->manager->act($id, 'finish');
    }

    /**
     * Content of an exported file.
     *
     * @param string $table Table.
     * @param string $format Format.
     * @return string
     */
    private function file(string $table, string $format): string {
        ob_start();
        // Sending the headers of a file fails in a test, which already printed something.
        @(new export($this->room, $table))->download($format);
        return ob_get_clean();
    }

    /**
     * There is one row per student.
     */
    public function test_students(): void {
        $this->lecture();
        set_config('showuseridentity', 'email');
        $export = new export($this->room, export::STUDENTS);
        $this->assertSame(
            ['name', 'email', 'answered', 'questions', 'participationpercent', 'scored', 'correct', 'correctpercent'],
            array_keys($export->columns())
        );
        $rows = iterator_to_array($export->rows(), false);
        $this->assertCount(3, $rows);
        $student = $this->students[0];
        $this->assertSame([fullname($student), $student->email, 2, 2, 100, 1, 1, 100], $rows[2]);
        $this->assertSame([0, 2, 0, 0, 0, ''], array_slice($rows[0], 2));
    }

    /**
     * There is one row per question and round, oldest first.
     */
    public function test_questions(): void {
        $this->lecture();
        $export = new export($this->room, export::QUESTIONS);
        $rows = iterator_to_array($export->rows(), false);
        $this->assertCount(count($export->columns()), $rows[0]);
        $this->assertSame(['Which?', 'Choice', 'No', 1, 1, 0, 0, 'Two', 'One: 1'], array_slice($rows[0], 1));
        $this->assertSame(['Which?', 'Choice', 'No', 2, 1, 1, 100, 'Two', 'Two: 1'], array_slice($rows[1], 1));
        $this->assertSame(['', 'Word cloud', 'No', 1, 1, '', '', '', '=1+1: 1'], array_slice($rows[2], 1));
    }

    /**
     * What people type must not run as a formula or as markup.
     */
    public function test_clean(): void {
        $row = ['=1+1', ' @x', '-2', 'a=b', -2, '<b>', '', null];
        $this->assertSame(["'=1+1", "' @x", "'-2", 'a=b', -2, '<b>', '', null], export::clean($row, false, 'csv'));
        $this->assertSame($row, export::clean($row, false, 'json'));
        $this->assertSame(['=1+1', ' @x', '-2', 'a=b', -2, '&lt;b&gt;', '', null], export::clean($row, true, 'html'));
    }

    /**
     * JSON has the same names in every language.
     *
     * @runInSeparateProcess
     */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function test_json(): void {
        $this->lecture();
        [$rows] = json_decode($this->file(export::QUESTIONS, 'json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(3, $rows);
        $this->assertSame(array_keys((new export($this->room, export::QUESTIONS))->columns()), array_keys($rows[0]));
        $this->assertSame('=1+1: 1', $rows[2]['results']);
        $this->assertSame(100, $rows[1]['correctpercent']);
    }

    /**
     * The usual formats are offered, and unknown tables are refused.
     */
    public function test_formats(): void {
        $this->create_room(['name' => 'Physics & more']);
        $this->assertEmpty(array_diff(['csv', 'excel', 'ods', 'json'], array_keys(export::formats())));
        $this->assertStringContainsString('Physics  more_students_', export::filename($this->room, 'students'));
        $this->expectException(\invalid_parameter_exception::class);
        new export($this->room, 'grades');
    }
}
