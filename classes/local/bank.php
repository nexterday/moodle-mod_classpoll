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

/**
 * Finds questions in the question bank that a room can use, and copies them.
 *
 * Question banks belong to the course or to one of its parents up to Moodle 4.5, and to activities of the course since
 * Moodle 5.0. Both are searched, so the version makes no difference.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class bank {
    /** @var string[] Question types that can be copied. */
    private const QTYPES = ['multichoice', 'truefalse'];

    /** @var int Questions on one page of the list. */
    public const PERPAGE = 25;

    /**
     * Constructor.
     *
     * @param room $room Room.
     */
    public function __construct(
        /** @var room Room. */
        private readonly room $room
    ) {
        global $CFG;
        require_once($CFG->libdir . '/questionlib.php');
    }

    /**
     * Categories with questions the current user may use.
     *
     * @return string[] Category ID => name with its place and number of questions.
     */
    public function categories(): array {
        global $DB;
        $course = $this->room->context->get_course_context();
        [$insql, $params] = $DB->get_in_or_equal($course->get_parent_context_ids(true), SQL_PARAMS_NAMED);
        $params['path'] = $DB->sql_like_escape($course->path) . '/%';
        $categories = $DB->get_records_sql(
            "SELECT qc.id, qc.name, qc.contextid
               FROM {question_categories} qc
               JOIN {context} ctx ON ctx.id = qc.contextid
              WHERE ctx.id $insql OR " . $DB->sql_like('ctx.path', ':path') . '
           ORDER BY ctx.depth DESC, qc.contextid, qc.sortorder, qc.name',
            $params
        );
        $names = [];
        foreach ($categories as $category) {
            $count = $this->count($category);
            if ($count) {
                $context = \context::instance_by_id((int) $category->contextid);
                $name = format_string($category->name, true, ['context' => $context]);
                $names[(int) $category->id] = $context->get_context_name(false) . ': ' . $name . " ($count)";
            }
        }
        return $names;
    }

    /**
     * Number of questions in a category.
     *
     * @param \stdClass $category Record with id and contextid.
     * @return int
     */
    public function count(\stdClass $category): int {
        global $DB;
        $query = $this->query($category);
        return $query ? $DB->count_records_sql("SELECT COUNT(q.id) $query[0]", $query[1]) : 0;
    }

    /**
     * Questions of a category.
     *
     * @param int $categoryid One of {@see self::categories()}.
     * @param int $page Page, starting at 0.
     * @return array[] Question ID => name, question (null if it cannot be used) and problem (reason, or empty).
     */
    public function questions(int $categoryid, int $page = 0): array {
        global $DB;
        $query = $this->query($this->category($categoryid));
        $names = $query ? $DB->get_records_sql_menu(
            "SELECT q.id, q.name $query[0] ORDER BY q.name, q.id",
            $query[1],
            $page * self::PERPAGE,
            self::PERPAGE
        ) : [];
        $list = [];
        foreach ($names as $id => $name) {
            $list[$id] = ['name' => $name] + $this->convert((int) $id);
        }
        return $list;
    }

    /**
     * Copy questions of a category.
     *
     * @param int $categoryid One of {@see self::categories()}.
     * @param int[] $ids Questions. Those that cannot be used or are not in the category are left out.
     * @return question[]
     */
    public function copy(int $categoryid, array $ids): array {
        global $DB;
        $query = $this->query($this->category($categoryid));
        if (!$query || !$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $found = $DB->get_fieldset_sql("SELECT q.id $query[0] AND q.id $insql ORDER BY q.name, q.id", $query[1] + $params);
        return array_values(array_filter(array_map(fn($id): ?question => $this->convert((int) $id)['question'], $found)));
    }

    /**
     * Load a category the user can see.
     *
     * @param int $id Category.
     * @return \stdClass Record with id and contextid.
     * @throws \invalid_parameter_exception If the category is out of reach for this room and user.
     */
    private function category(int $id): \stdClass {
        global $DB;
        if (!isset($this->categories()[$id])) {
            throw new \invalid_parameter_exception('Unknown question category');
        }
        return $DB->get_record('question_categories', ['id' => $id], 'id, contextid', MUST_EXIST);
    }

    /**
     * Query for the newest usable version of the questions in a category, as far as the user may use them.
     *
     * @param \stdClass $category Record with id and contextid.
     * @return array|null SQL from FROM to WHERE, and its parameters. Null if the user may use none.
     */
    private function query(\stdClass $category): ?array {
        global $DB, $USER;
        $context = \context::instance_by_id((int) $category->contextid);
        $all = has_capability('moodle/question:useall', $context);
        if (!$all && !has_capability('moodle/question:usemine', $context)) {
            return null;
        }
        [$insql, $params] = $DB->get_in_or_equal(self::QTYPES, SQL_PARAMS_NAMED);
        $sql = "FROM {question} q
                JOIN {question_versions} qv ON qv.questionid = q.id
                JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
               WHERE qbe.questioncategoryid = :category AND q.parent = 0 AND q.qtype $insql
                     AND qv.version = (SELECT MAX(v.version)
                                         FROM {question_versions} v
                                        WHERE v.questionbankentryid = qbe.id AND v.status = :ready)";
        $params += ['category' => $category->id, 'ready' => 'ready'];
        if (!$all) {
            $sql .= ' AND q.createdby = :userid';
            $params['userid'] = $USER->id;
        }
        return [$sql, $params];
    }

    /**
     * Turn a question of the question bank into a poll question.
     *
     * @param int $id Question.
     * @return array Keys: question (null if it cannot be used) and problem (reason, or empty).
     */
    private function convert(int $id): array {
        $data = \question_bank::load_question_data($id);
        $answers = array_values($data->options->answers);
        $html = array_merge([$data->questiontext], array_column($answers, 'answer'));
        $problem = self::problem($data, $html);
        if ($problem !== '') {
            return ['question' => null, 'problem' => get_string($problem, 'mod_classpoll')];
        }
        $prompt = self::plain($data->questiontext, (int) $data->questiontextformat);
        $labels = array_map(
            fn(\stdClass $answer): string => self::plain($answer->answer, (int) $answer->answerformat),
            $answers
        );
        if (in_array('', [$prompt, ...$labels], true)) {
            return ['question' => null, 'problem' => get_string('import:empty', 'mod_classpoll')];
        }
        $toolong = \core_text::strlen($prompt) > question::MAXPROMPT
            || max(array_map([\core_text::class, 'strlen'], $labels)) > question::MAXLABEL;
        if ($toolong) {
            return ['question' => null, 'problem' => get_string('import:toolong', 'mod_classpoll')];
        }
        $correct = array_keys(array_filter($answers, fn(\stdClass $answer): bool => (float) $answer->fraction > 0.999));
        return ['question' => question::from_labels($prompt, $labels, $correct), 'problem' => ''];
    }

    /**
     * Why a question cannot be used.
     *
     * @param \stdClass $data Question data.
     * @param string[] $html All texts of the question.
     * @return string Name of a string, empty if there is no problem.
     */
    private static function problem(\stdClass $data, array $html): string {
        $count = count($html) - 1;
        return match (true) {
            $data->qtype === 'multichoice' && !$data->options->single => 'import:multiple',
            $count < 2 || $count > question::MAXCHOICES => 'import:choices',
            (bool) preg_match('~@@PLUGINFILE@@|<(img|audio|video|iframe|object|svg)\b~i', implode(' ', $html)) => 'import:media',
            default => '',
        };
    }

    /**
     * Turn formatted text into one line of plain text.
     *
     * @param string $text Text.
     * @param int $format Its format.
     * @return string
     */
    private static function plain(string $text, int $format): string {
        if ($format !== (int) FORMAT_PLAIN) {
            $html = $format === (int) FORMAT_MARKDOWN ? markdown_to_html($text) : $text;
            // Without spaces, text of neighbouring paragraphs and table cells would run together.
            $html = preg_replace('~<(br|/p|/div|/li|/td|/th|/h[1-6])\b~i', ' $0', $html);
            $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return trim(preg_replace('/[\p{Cc}\p{Z}]+/u', ' ', $text));
    }
}
