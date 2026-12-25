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

namespace mod_classpoll\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use mod_classpoll\local\analytics;
use mod_classpoll\local\branding;
use mod_classpoll\local\export;
use mod_classpoll\local\question_result;
use mod_classpoll\local\room;
use mod_classpoll\local\roster;

/**
 * Page with figures about the students and questions of a room.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class analytics_page implements renderable, templatable {
    /** @var string Participation of the students. */
    public const STUDENTS = 'students';

    /** @var string Results of the questions. */
    public const QUESTIONS = 'questions';

    /** @var int Questions on one page. */
    private const PERPAGE = 20;

    /** @var analytics Figures about the questions. */
    private readonly analytics $analytics;

    /** @var roster Participation. */
    private readonly roster $roster;

    /**
     * Constructor.
     *
     * @param room $room Room.
     * @param string $tab STUDENTS or QUESTIONS.
     * @param int $threshold Participation in percent below which students are listed.
     * @param bool $all Whether to list all students.
     * @param bool $hardest Whether questions with the fewest correct answers come first.
     * @param int $page Page, starting at 0.
     */
    public function __construct(
        /** @var room Room. */
        private readonly room $room,
        /** @var string STUDENTS or QUESTIONS. */
        private readonly string $tab = self::STUDENTS,
        /** @var int Participation in percent below which students are listed. */
        private readonly int $threshold = roster::THRESHOLD,
        /** @var bool Whether to list all students. */
        private readonly bool $all = false,
        /** @var bool Whether questions with the fewest correct answers come first. */
        private readonly bool $hardest = false,
        /** @var int Page, starting at 0. */
        private readonly int $page = 0
    ) {
        $this->analytics = new analytics($room);
        $this->roster = new roster($room);
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $summary = $this->roster->summary();
        $low = $this->roster->count_below($this->threshold);
        $students = $this->tab === self::STUDENTS;
        return [
            'style' => branding::style(),
            'figures' => $this->figures($summary, $low),
            'hasquestions' => $this->roster->total > 0,
            'limited' => $this->roster->is_limited(),
            'cmid' => (int) $this->room->cm->id,
            'exporturl' => (new \moodle_url('/mod/classpoll/export.php'))->out(false),
            'formats' => $this->formats(),
            'reporturl' => $this->file_url('report.php'),
            'roomurl' => $this->file_url('view.php'),
            'pageurl' => (new \moodle_url('/mod/classpoll/analytics.php'))->out(false),
            'studentsurl' => $this->url(['tab' => self::STUDENTS])->out(false),
            'questionsurl' => $this->url(['tab' => self::QUESTIONS])->out(false),
            'students' => $students ? $this->students($output, $this->all ? $summary['students'] : $low) : null,
            'questions' => $students ? null : $this->questions($output),
        ];
    }

    /**
     * Address of this page with its current options.
     *
     * @param array $change Options that differ.
     * @return \moodle_url
     */
    public function url(array $change = []): \moodle_url {
        return new \moodle_url('/mod/classpoll/analytics.php', $change + [
            'id' => $this->room->cm->id,
            'tab' => $this->tab,
            'threshold' => $this->threshold,
            'all' => (int) $this->all,
            'hardest' => (int) $this->hardest,
        ]);
    }

    /**
     * Figures at the top.
     *
     * @param array $summary See {@see roster::summary()}.
     * @param int $low Number of students with low participation.
     * @return array[] Each with label and value.
     */
    private function figures(array $summary, int $low): array {
        $figures = [
            ['label' => get_string('figure:questions', 'mod_classpoll'), 'value' => $this->roster->total],
            ['label' => get_string('figure:students', 'mod_classpoll'), 'value' => $summary['students']],
            ['label' => get_string('figure:participation', 'mod_classpoll'), 'value' => $summary['percent'] . '%'],
            ['label' => get_string('figure:low', 'mod_classpoll', $this->threshold), 'value' => $low],
        ];
        $gain = $this->analytics->gain();
        if ($gain['questions']) {
            $figures[] = ['label' => get_string('figure:gain', 'mod_classpoll'), 'value' => sprintf('%+d', $gain['points'])];
        }
        return $figures;
    }

    /**
     * Formats of the export.
     *
     * @return array[] Each with value and name.
     */
    private function formats(): array {
        $formats = export::formats();
        return array_map(
            fn(string $value, string $name): array => ['value' => $value, 'name' => $name],
            array_keys($formats),
            $formats
        );
    }

    /**
     * List of students.
     *
     * @param renderer_base $output Renderer.
     * @param int $count Number of students on all pages.
     * @return array
     */
    private function students(renderer_base $output, int $count): array {
        $rows = [];
        $threshold = $this->all ? null : $this->threshold;
        $nobody = $this->roster->is_limited() ? 'nostudents_groups' : 'nostudents';
        foreach ($this->roster->students($threshold, $this->page, roster::PERPAGE) as $student) {
            $rows[] = [
                'url' => (new \moodle_url('/user/view.php', [
                    'id' => $student['userid'],
                    'course' => $this->room->poll->course,
                ]))->out(false),
                'answered' => get_string('partofwhole', 'mod_classpoll', [
                    'part' => $student['attended'],
                    'whole' => $student['total'],
                ]),
                'low' => $this->roster->is_low($student['attended'], $this->threshold),
                'rightanswers' => $student['correctpercent'] === null ? '' : get_string('partofwhole_percent', 'mod_classpoll', [
                    'part' => $student['correct'],
                    'whole' => $student['scored'],
                    'percent' => $student['correctpercent'],
                ]),
            ] + $student;
        }
        return [
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'identity' => array_values($this->roster->identity()),
            'scoring' => $this->roster->scored,
            'threshold' => $this->threshold,
            'all' => $this->all,
            'nobody' => get_string($this->all ? $nobody : 'nobodybelow', 'mod_classpoll', $this->threshold),
            'paging' => $output->paging_bar($count, $this->page, roster::PERPAGE, $this->url()),
        ];
    }

    /**
     * List of questions.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    private function questions(renderer_base $output): array {
        $results = $this->hardest ? $this->analytics->hardest() : $this->analytics->questions();
        return [
            'rows' => array_map($this->question(...), array_slice($results, $this->page * self::PERPAGE, self::PERPAGE)),
            'hardest' => $this->hardest,
            'newesturl' => $this->url(['hardest' => 0])->out(false),
            'hardesturl' => $this->url(['hardest' => 1])->out(false),
            'paging' => $output->paging_bar(count($results), $this->page, self::PERPAGE, $this->url()),
        ];
    }

    /**
     * One question.
     *
     * @param question_result $result Result.
     * @return array
     */
    private function question(question_result $result): array {
        $question = $result->question;
        $solution = $question->type()->solution();
        $gain = $result->gain();
        $prompt = $question->prompt === '' ? get_string('onslide', 'mod_classpoll') : $question->prompt;
        $shown = $result->display();
        $overlay = $result->overlay();
        return [
            'prompt' => $prompt,
            'time' => userdate((int) $result->session->timestarted, get_string('strftimedatetimeshort', 'langconfig')),
            'kind' => get_string('qtype:' . $question->qtype, 'mod_classpoll'),
            'anonymous' => (bool) $result->session->anonymous,
            'rounds' => array_map(fn(array $round): string => get_string(
                $round['percent'] === null ? 'roundresult' : 'roundresult_correct',
                'mod_classpoll',
                $round
            ), $result->rounds()),
            'gain' => $gain === null ? '' : get_string('gain', 'mod_classpoll', sprintf('%+d', $gain)),
            'solution' => $solution === '' ? '' : get_string('solution', 'mod_classpoll', $solution),
            'bars' => $shown['bars'],
            'words' => $shown['words'],
            'note' => $shown['note'],
            'overlay' => $overlay,
            'hasdetails' => $shown['bars'] || $shown['words'] || $overlay,
            'detailslabel' => get_string('resultsof', 'mod_classpoll', $prompt),
        ];
    }

    /**
     * Address of another page of the room.
     *
     * @param string $file File name.
     * @return string
     */
    private function file_url(string $file): string {
        return (new \moodle_url('/mod/classpoll/' . $file, ['id' => $this->room->cm->id]))->out(false);
    }
}
