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

#[CoversClass(word_filter::class)]
#[CoversClass(word_normaliser::class)]
#[CoversClass(question_type\wordcloud::class)]
#[CoversClass(tally::class)]
/**
 * Tests for what happens to words before they appear on the projector.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\word_filter
 * @covers     \mod_classpoll\local\word_normaliser
 * @covers     \mod_classpoll\local\question_type\wordcloud
 * @covers     \mod_classpoll\local\tally
 */
final class words_test extends room_testcase {
    /**
     * Answers in a language and what is counted.
     *
     * @return array[]
     */
    public static function clouds(): array {
        return [
            'punctuation' => ['',
                ['Photosynthesis!' => 1, 'photosynthesis' => 2, '"DNA"' => 1],
                ['photosynthesis' => 3, 'DNA' => 1]],
            'signs of a name' => ['en', ['C++' => 1, 'C#' => 1, 'C' => 1], ['C++' => 1, 'C#' => 1, 'C' => 1]],
            'only signs' => ['en', ['?!' => 1], ['?!' => 1]],
            'plural' => ['en', ['cells' => 3, 'cell' => 1, 'Photosyntheses' => 1, 'photosynthesis' => 2],
                ['cells' => 4, 'photosynthesis' => 3]],
            'other plurals' => ['en', ['theory' => 2, 'theories' => 1, 'glass' => 2, 'glasses' => 1],
                ['theory' => 3, 'glass' => 3]],
            'no singular, no change' => ['en', ['physics' => 1, 'mathematics' => 1], ['physics' => 1, 'mathematics' => 1]],
            'short words' => ['en', ['gas' => 1, 'ga' => 1], ['gas' => 1, 'ga' => 1]],
            'articles' => ['en', ['the cell' => 1, 'cell' => 2], ['cell' => 3]],
            'stop words' => ['en', ['the' => 2, 'of the' => 1, 'energy' => 1], ['' => 3, 'energy' => 1]],
            'abbreviations' => ['en', ['IT' => 1, 'A' => 1, 'it' => 1], ['IT' => 1, 'A' => 1, '' => 1]],
            'answers that matter' => ['en', ['no' => 1, 'yes' => 1, 'not sure' => 1], ['no' => 1, 'yes' => 1, 'not sure' => 1]],
            'German' => ['de_ch', ['Zelle' => 2, 'die Zellen' => 1, 'und' => 1], ['Zelle' => 3, '' => 1]],
            'French' => ['fr', ['animal' => 2, 'les animaux' => 1], ['animal' => 3]],
            'Portuguese' => ['pt_br', ['reação' => 2, 'reações' => 1], ['reação' => 3]],
            'language without rules' => ['fi', ['the' => 1, 'cells' => 1, 'cell' => 1], ['the' => 1, 'cells' => 1, 'cell' => 1]],
        ];
    }

    /**
     * Words that mean the same are counted together.
     *
     * @dataProvider clouds
     * @param string $language Language of the course.
     * @param int[] $counts Answers.
     * @param int[] $merged Expected result.
     */
    #[DataProvider('clouds')]
    public function test_clusters(string $language, array $counts, array $merged): void {
        $result = (new question('wordcloud', 'Q'))->type()->merge_counts($counts, $language);
        $this->assertEquals($merged, $result);
        $this->assertSame(array_sum($counts), array_sum($result));
    }

    /**
     * Texts and whether they are offensive.
     *
     * @return array[]
     */
    public static function texts(): array {
        return [
            'plain' => ['shit', true],
            'capitals and punctuation' => ['SHIT!!', true],
            'in a sentence' => ['this is bullshit, really', true],
            'any ending' => ['fucking', true],
            'digits' => ['sh1t', true],
            'signs' => ['$hit', true],
            'repeated letters' => ['fuuuuck', true],
            'single letters' => ['f u c k', true],
            'dots' => ['f.u.c.k', true],
            'accents' => ['enculé', true],
            'sharp s' => ['Scheiße', true],
            'added word' => ['Voldemort', true],
            'added ending' => ['frogspawn', true],
            'added phrase' => ['a Bad  Idea', true],
            'part of a name' => ['Scunthorpe', false],
            'anatomy' => ['penis', false],
            'number' => ['5417', false],
            'cone in Spanish' => ['cono', false],
            'late in French' => ['retard', false],
            'initials' => ['a b c', false],
            'empty' => ['', false],
        ];
    }

    /**
     * Offensive words are found in simple disguises, harmless words are left alone.
     *
     * @dataProvider texts
     * @param string $text Text.
     * @param bool $blocked Whether it is offensive.
     */
    #[DataProvider('texts')]
    public function test_filter(string $text, bool $blocked): void {
        $this->resetAfterTest();
        set_config('blockedwords', "voldemort\nfrog*\r\nbad idea\n\n*", 'mod_classpoll');
        $this->assertSame($blocked, (new word_filter())->blocks($text));
        set_config('filterwords', 0, 'mod_classpoll');
        $this->assertFalse((new word_filter())->blocks($text));
    }

    /**
     * Hidden answers count, but are neither shown nor kept with the question.
     */
    public function test_projector(): void {
        global $DB;
        $this->create_room([], ['lang' => 'en']);
        $id = (int) $this->manager->start('wordcloud')->id;
        foreach (['shit', 'cells', 'cell'] as $student => $word) {
            $this->vote($student, $word);
        }
        $session = $this->manager->act($id, 'finish');
        $results = results::for_session($session);
        $this->assertSame(3, $results['total']);
        $this->assertCount(1, $results['words']);
        $this->assertSame(2, $results['words'][0]['count']);
        $this->assertSame('Answers not shown: 1', $results['note']);
        $this->assertStringNotContainsString('shit', $DB->get_field('classpoll_sessions', 'tallies', ['id' => $id]));
        $this->assertStringNotContainsString(':  1', (new analytics($this->room))->questions()[0]->describe(1));

        $id = (int) $this->manager->start('text')->id;
        $this->vote(0, 'What a shit question');
        $this->vote(1, 'All clear');
        $results = results::for_session($this->manager->act($id, 'reveal'));
        $this->assertSame(['All clear'], $results['texts']);
        $this->assertSame(2, $results['total']);
        $this->assertSame('Answers not shown: 1', $results['note']);
    }
}
