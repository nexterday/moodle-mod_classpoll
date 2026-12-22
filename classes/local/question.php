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

use mod_classpoll\local\question_type\base;

/**
 * A question of a room.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class question {
    /** @var string[] Kinds of questions, in the order of the menus. */
    public const TYPES = ['choice', 'numeric', 'picture', 'wordcloud', 'text'];

    /** @var int Longest question text, in characters. */
    public const MAXPROMPT = 500;

    /** @var int Longest label of a choice, in characters. */
    public const MAXLABEL = 200;

    /** @var int Most choices a question can have. */
    public const MAXCHOICES = 10;

    /**
     * Constructor.
     *
     * @param string $qtype One of {@see self::TYPES}.
     * @param string $prompt Question text, plain text.
     * @param array[] $choices Choices, each with key and label.
     * @param array $correct Correct keys of a choice question, value and tolerance of a numeric one, areas of a picture, or empty.
     * @param int $id ID in classpoll_questions, 0 if the question has not been saved.
     * @param int $sortorder Position in the deck, 0 if it is not part of it.
     * @param string $picturetext Description of the picture, plain text.
     * @param \stored_file|null $picture Picture to save with the question. Not set when a question is loaded.
     */
    public function __construct(
        /** @var string One of {@see self::TYPES}. */
        public readonly string $qtype,
        /** @var string Question text, plain text. */
        public readonly string $prompt,
        /** @var array[] Choices, each with key and label. */
        public readonly array $choices = [],
        /** @var array Correct keys of a choice question, value and tolerance of a numeric one, areas of a picture, or empty. */
        public readonly array $correct = [],
        /** @var int ID in classpoll_questions, 0 if the question has not been saved. */
        public readonly int $id = 0,
        /** @var int Position in the deck, 0 if it is not part of it. */
        public readonly int $sortorder = 0,
        /** @var string Description of the picture, plain text. */
        public readonly string $picturetext = '',
        /** @var \stored_file|null Picture to save with the question. Not set when a question is loaded. */
        public readonly ?\stored_file $picture = null
    ) {
    }

    /**
     * Load a question.
     *
     * @param int $id ID in classpoll_questions.
     * @return self
     */
    public static function find(int $id): self {
        global $DB;
        return self::from_record($DB->get_record('classpoll_questions', ['id' => $id], '*', MUST_EXIST));
    }

    /**
     * Create a question from its record.
     *
     * @param \stdClass $record Record of classpoll_questions.
     * @return self
     */
    public static function from_record(\stdClass $record): self {
        return new self(
            $record->qtype,
            (string) $record->prompt,
            json_decode((string) $record->choices, true) ?: [],
            json_decode((string) $record->correct, true) ?: [],
            (int) $record->id,
            (int) $record->sortorder,
            (string) $record->picturetext
        );
    }

    /**
     * The same question with other correct areas.
     *
     * @param array[] $areas Areas, see {@see \mod_classpoll\local\question_type\picture}.
     * @param \stored_file|null $picture Its picture.
     * @return self
     */
    public function with_areas(array $areas, ?\stored_file $picture): self {
        return new self($this->qtype, $this->prompt, [], $areas, 0, 0, $this->picturetext, $picture);
    }

    /**
     * Build a choice question from a list of labels.
     *
     * @param string $prompt Question text.
     * @param string[] $labels Labels in their order.
     * @param int[] $correct Positions of the correct labels, starting at 0.
     * @return self
     */
    public static function from_labels(string $prompt, array $labels, array $correct): self {
        $choices = [];
        foreach (array_values($labels) as $i => $label) {
            $choices[] = ['key' => chr(ord('A') + $i), 'label' => $label];
        }
        return new self('choice', $prompt, $choices, array_map(fn(int $i): string => $choices[$i]['key'], $correct));
    }

    /**
     * Save the question as a new record.
     *
     * @param int $pollid Room.
     * @param int $sortorder Position in the deck, 0 to leave it out.
     * @return int ID of the record.
     */
    public function insert(int $pollid, int $sortorder = 0): int {
        global $DB;
        return $DB->insert_record('classpoll_questions', (object) ($this->fields() + [
            'pollid' => $pollid,
            'sortorder' => $sortorder,
            'timecreated' => \core\di::get(\core\clock::class)->time(),
        ]));
    }

    /**
     * Content of the question as columns of classpoll_questions.
     *
     * @return array Column => value.
     */
    public function fields(): array {
        return [
            'qtype' => $this->qtype,
            'prompt' => \core_text::substr(trim($this->prompt), 0, self::MAXPROMPT),
            'choices' => json_encode($this->choices),
            'correct' => $this->correct ? json_encode($this->correct) : null,
            'picturetext' => \core_text::substr(trim($this->picturetext), 0, picture::MAXTEXT),
        ];
    }

    /**
     * Rules of this kind of question.
     *
     * @return base
     * @throws \coding_exception If the kind is unknown.
     */
    public function type(): base {
        if (!in_array($this->qtype, self::TYPES, true)) {
            throw new \coding_exception('Unknown kind of question: ' . $this->qtype);
        }
        $class = '\\mod_classpoll\\local\\question_type\\' . $this->qtype;
        return new $class($this);
    }
}
