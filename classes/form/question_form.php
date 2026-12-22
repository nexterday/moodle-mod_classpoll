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

use mod_classpoll\local\picture;
use mod_classpoll\local\question;
use mod_classpoll\local\question_type\numeric;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for a question of the deck.
 *
 * Custom data: qtype, the kind of question, question, the question to edit or null for a new one, and context, the context of the
 * room, which is only needed for pictures.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class question_form extends \moodleform {
    /** @var int Choices a new question starts with. */
    private const CHOICES = 4;

    /** @var int Choices added with one click. */
    private const MORECHOICES = 2;

    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('textarea', 'prompt', get_string('prompt', 'mod_classpoll'), ['rows' => 3, 'cols' => 60]);
        $mform->setType('prompt', PARAM_RAW_TRIMMED);
        $mform->addRule('prompt', null, 'required', null, 'client');
        $mform->addRule('prompt', get_string('maximumchars', '', question::MAXPROMPT), 'maxlength', question::MAXPROMPT, 'client');
        if ($this->_customdata['qtype'] === 'choice') {
            $this->add_choices();
        } else if ($this->_customdata['qtype'] === 'numeric') {
            $mform->addElement('text', 'value', get_string('correctnumber', 'mod_classpoll'), ['size' => 12]);
            $mform->setType('value', PARAM_RAW_TRIMMED);
            $mform->addHelpButton('value', 'correctnumber', 'mod_classpoll');
            $mform->addElement('text', 'tolerance', get_string('tolerance', 'mod_classpoll'), ['size' => 12]);
            $mform->setType('tolerance', PARAM_RAW_TRIMMED);
            $mform->setDefault('tolerance', '0');
            $mform->addHelpButton('tolerance', 'tolerance', 'mod_classpoll');
        } else if ($this->_customdata['qtype'] === 'picture') {
            $this->add_picture();
        }
        $this->add_action_buttons();
        if ($this->_customdata['question']) {
            $this->set_data($this->values($this->_customdata['question']));
        }
    }

    /**
     * Add a line per choice, with a box to mark it as correct.
     */
    private function add_choices(): void {
        $mform = $this->_form;
        $line = $mform->createElement('group', 'choice', get_string('choicelabel', 'mod_classpoll'), [
            $mform->createElement('text', 'label', get_string('choicelabel', 'mod_classpoll'), [
                'size' => 50,
                'maxlength' => question::MAXLABEL,
            ]),
            $mform->createElement('advcheckbox', 'correct', '', get_string('choicecorrect', 'mod_classpoll')),
        ], null, true);
        $this->repeat_elements(
            [$line],
            max(self::CHOICES, count($this->_customdata['question']->choices ?? [])),
            ['choice[label]' => ['type' => PARAM_RAW_TRIMMED]],
            'choicecount',
            'addchoices',
            self::MORECHOICES,
            get_string('choices_more', 'mod_classpoll'),
            true
        );
    }

    /**
     * Add the picture and its description.
     */
    private function add_picture(): void {
        $mform = $this->_form;
        $mform->addElement('filemanager', 'picture', get_string('picture', 'mod_classpoll'), null, self::picture_options());
        $mform->addRule('picture', null, 'required', null, 'client');
        $mform->addHelpButton('picture', 'picture', 'mod_classpoll');
        $mform->addElement('text', 'picturetext', get_string('picturetext', 'mod_classpoll'), [
            'size' => 60,
            'maxlength' => picture::MAXTEXT,
        ]);
        $mform->setType('picturetext', PARAM_RAW_TRIMMED);
        $mform->addRule('picturetext', null, 'required', null, 'client');
        $mform->addHelpButton('picturetext', 'picturetext', 'mod_classpoll');
    }

    /**
     * Options of the field for the picture.
     *
     * @return array
     */
    private static function picture_options(): array {
        return ['subdirs' => 0, 'maxfiles' => 1, 'accepted_types' => picture::TYPES];
    }

    /**
     * Values of the form for a question.
     *
     * @param question $question Question.
     * @return array
     */
    private function values(question $question): array {
        $values = ['prompt' => $question->prompt];
        foreach ($question->choices as $i => $choice) {
            $values['choice'][$i] = [
                'label' => $choice['label'],
                'correct' => (int) in_array($choice['key'], $question->correct, true),
            ];
        }
        if ($question->qtype === 'numeric' && $question->correct) {
            $values['value'] = $question->type()->describe(numeric::format((float) $question->correct['value']));
            $values['tolerance'] = $question->type()->describe(numeric::format((float) $question->correct['tolerance']));
        }
        if ($question->qtype === 'picture') {
            $draftid = file_get_submitted_draft_itemid('picture');
            file_prepare_draft_area(
                $draftid,
                $this->_customdata['context']->id,
                'mod_classpoll',
                picture::FILEAREA,
                $question->id,
                self::picture_options()
            );
            $values += ['picture' => $draftid, 'picturetext' => $question->picturetext];
        }
        return $values;
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (\core_text::strlen($data['prompt']) > question::MAXPROMPT) {
            $errors['prompt'] = get_string('maximumchars', '', question::MAXPROMPT);
        }
        return $errors + match ($this->_customdata['qtype']) {
            'choice' => $this->check_choices($data['choice']),
            'numeric' => $this->check_number($data['value'], $data['tolerance']),
            'picture' => $this->check_picture((int) $data['picture'], $data['picturetext']),
            default => [],
        };
    }

    /**
     * Check the choices.
     *
     * @param array[] $choices Lines of the form.
     * @return string[] Errors.
     */
    private function check_choices(array $choices): array {
        $labels = array_filter(array_column($choices, 'label'), fn(string $label): bool => $label !== '');
        if (count($labels) < 2) {
            return ['choice[0]' => get_string('error:fewchoices', 'mod_classpoll')];
        }
        if (count($labels) > question::MAXCHOICES) {
            return ['choice[0]' => get_string('import:choices', 'mod_classpoll')];
        }
        foreach ($labels as $i => $label) {
            if (\core_text::strlen($label) > question::MAXLABEL) {
                return ["choice[$i]" => get_string('maximumchars', '', question::MAXLABEL)];
            }
        }
        return [];
    }

    /**
     * Check the correct number.
     *
     * @param string $value Correct number, may be empty.
     * @param string $tolerance Accepted difference, may be empty.
     * @return string[] Errors.
     */
    private function check_number(string $value, string $tolerance): array {
        $errors = [];
        if ($value !== '' && numeric::parse($value) === null) {
            $errors['value'] = get_string('error:notanumber', 'mod_classpoll');
        }
        if ($tolerance !== '' && (numeric::parse($tolerance) ?? -1) < 0) {
            $errors['tolerance'] = get_string('error:tolerance', 'mod_classpoll');
        }
        return $errors;
    }

    /**
     * Check the picture.
     *
     * @param int $draftid Draft area of the picture.
     * @param string $text Description.
     * @return string[] Errors.
     */
    private function check_picture(int $draftid, string $text): array {
        $errors = [];
        $file = self::uploaded($draftid);
        if (!$file) {
            $errors['picture'] = get_string('required');
        } else if (!picture::is_usable($file)) {
            $errors['picture'] = get_string('error:picture', 'mod_classpoll');
        }
        if (\core_text::strlen($text) > picture::MAXTEXT) {
            $errors['picturetext'] = get_string('maximumchars', '', picture::MAXTEXT);
        }
        return $errors;
    }

    /**
     * The uploaded picture.
     *
     * @param int $draftid Draft area.
     * @return \stored_file|null Null if there is none.
     */
    private static function uploaded(int $draftid): ?\stored_file {
        global $USER;
        $context = \context_user::instance($USER->id);
        $files = get_file_storage()->get_area_files($context->id, 'user', 'draft', $draftid, 'id', false);
        return $files ? reset($files) : null;
    }

    /**
     * The question as it was entered.
     *
     * @return question|null Null if the form was not sent or has errors.
     */
    public function get_question(): ?question {
        $data = $this->get_data();
        if (!$data) {
            return null;
        }
        $qtype = $this->_customdata['qtype'];
        if ($qtype === 'choice') {
            $lines = array_values(array_filter($data->choice, fn(array $line): bool => $line['label'] !== ''));
            $correct = array_keys(array_filter(array_column($lines, 'correct')));
            return question::from_labels($data->prompt, array_column($lines, 'label'), $correct);
        }
        if ($qtype === 'picture') {
            return $this->picture_question($data);
        }
        $correct = [];
        if ($qtype === 'numeric' && $data->value !== '') {
            $correct = ['value' => numeric::parse($data->value), 'tolerance' => numeric::parse($data->tolerance) ?? 0];
        }
        return new question($qtype, $data->prompt, [], $correct);
    }

    /**
     * A question with a picture. Areas are kept as long as the picture is the same.
     *
     * @param \stdClass $data Data of the form.
     * @return question
     */
    private function picture_question(\stdClass $data): question {
        $question = $this->_customdata['question'];
        $picture = self::uploaded((int) $data->picture);
        $old = $question ? picture::file($this->_customdata['context'], $question->id) : null;
        $same = $old && $picture->get_contenthash() === $old->get_contenthash();
        return new question(
            'picture',
            $data->prompt,
            [],
            $same ? $question->correct : [],
            picturetext: $data->picturetext,
            picture: $same ? $old : $picture
        );
    }
}
