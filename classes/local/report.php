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
 * Printable report about the questions of a room.
 *
 * It is meant to be shared, so it contains no names of students.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class report {
    /** @var int Width of the labels next to the bars, in millimetres. */
    private const LABELWIDTH = 65;

    /** @var int Width of a full bar, in millimetres. */
    private const BARWIDTH = 80;

    /** @var int Largest width of a picture, in millimetres. */
    private const PICTUREWIDTH = 120;

    /** @var int Largest height of a picture, in millimetres. */
    private const PICTUREHEIGHT = 90;

    /** @var int[] Colour of the places marked in a picture. */
    private const SPOTCOLOUR = [194, 24, 91];

    /** @var int[] Colour of the bars. */
    private const COLOUR = [11, 117, 103];

    /** @var \pdf Document. */
    private readonly \pdf $pdf;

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
        require_once($CFG->libdir . '/pdflib.php');
        $this->pdf = new \pdf();
    }

    /**
     * Create the document.
     *
     * @return \pdf
     */
    public function build(): \pdf {
        $title = get_string('report', 'mod_classpoll', $this->room->plain_name());
        $this->pdf->SetTitle($title);
        $this->pdf->setPrintHeader(false);
        $this->pdf->SetMargins(15, 15, 15);
        $this->pdf->SetAutoPageBreak(true, 20);
        $this->pdf->setRTL(right_to_left());
        $this->pdf->SetFillColor(...self::COLOUR);
        $this->pdf->AddPage();
        $this->text($title, 16, true);
        $this->text(format_string($this->room->cm->get_course()->fullname, true, ['escape' => false]));
        $now = \core\di::get(\core\clock::class)->time();
        $this->text(userdate($now, get_string('strftimedatetimeshort', 'langconfig')));
        $analytics = new analytics($this->room);
        $this->overview($analytics);
        foreach (array_reverse($analytics->questions()) as $i => $result) {
            $this->question($i + 1, $result);
        }
        return $this->pdf;
    }

    /**
     * Figures about the whole room.
     *
     * @param analytics $analytics Figures.
     */
    private function overview(analytics $analytics): void {
        $roster = new roster($this->room);
        $summary = $roster->summary();
        $this->pdf->Ln(3);
        $this->figure('figure:questions', (string) count($analytics->questions()));
        $this->figure('figure:students', (string) $summary['students']);
        $this->figure('figure:participation', $summary['percent'] . '%');
        if ($roster->is_limited()) {
            $this->text(get_string('owngroups', 'mod_classpoll'));
        }
        $gain = $analytics->gain();
        if ($gain['questions']) {
            $this->figure('figure:gain', sprintf('%+d', $gain['points']));
        }
    }

    /**
     * A figure with its name.
     *
     * @param string $name Name of the string.
     * @param string $value Value.
     */
    private function figure(string $name, string $value): void {
        $this->text(get_string('labelled', 'mod_classpoll', ['label' => get_string($name, 'mod_classpoll'), 'value' => $value]));
    }

    /**
     * Result of a question.
     *
     * @param int $number Position in the report.
     * @param question_result $result Result.
     */
    private function question(int $number, question_result $result): void {
        $prompt = $result->question->prompt === '' ? get_string('onslide', 'mod_classpoll') : $result->question->prompt;
        $this->pdf->Ln(5);
        $this->make_room(40);
        $this->text($number . '. ' . $prompt, 12, true);
        $format = get_string('strftimedatetimeshort', 'langconfig');
        $kind = get_string('qtype:' . $result->question->qtype, 'mod_classpoll');
        $this->text(userdate((int) $result->session->timestarted, $format) . ' · ' . $kind, 9);
        foreach ($result->rounds() as $round) {
            $string = $round['percent'] === null ? 'roundresult' : 'roundresult_correct';
            $this->text(get_string($string, 'mod_classpoll', $round));
        }
        $solution = $result->question->type()->solution();
        if ($solution !== '') {
            $this->text(get_string('solution', 'mod_classpoll', $solution));
        }
        $this->pdf->Ln(1);
        ['bars' => $bars, 'words' => $words, 'spots' => $spots, 'areas' => $areas, 'note' => $note] = $result->display();
        foreach ($bars as $bar) {
            $this->bar($bar);
        }
        if ($words) {
            $this->text(implode(', ', array_map(fn(array $word): string => "{$word['text']} ({$word['count']})", $words)));
        }
        $picture = $result->question->qtype === 'picture' ? picture::file($this->room->context, $result->question->id) : null;
        if ($picture) {
            $this->picture($picture, $spots, $areas);
        }
        if ($note !== '') {
            $this->text($note);
        }
    }

    /**
     * A picture with the places students marked and the correct areas.
     *
     * @param \stored_file $file Picture.
     * @param array[] $spots Places as in {@see results::for_session()}.
     * @param array[] $areas Areas as in {@see results::for_session()}.
     */
    private function picture(\stored_file $file, array $spots, array $areas): void {
        $content = $file->get_content();
        [$pixelwidth, $pixelheight] = getimagesizefromstring($content);
        $scale = min(self::PICTUREWIDTH / $pixelwidth, self::PICTUREHEIGHT / $pixelheight);
        [$width, $height] = [$pixelwidth * $scale, $pixelheight * $scale];
        $this->make_room($height + 2);
        [$left, $top] = [$this->pdf->getMargins()['left'], $this->pdf->GetY()];
        // Coordinates count from the right in documents of languages that are written this way.
        $this->pdf->setRTL(false, false);
        $this->pdf->Image('@' . $content, $left, $top, $width, $height);
        $unit = question_type\picture::SCALE;
        foreach ($areas as $area) {
            $this->pdf->Rect(
                $left + $area['x'] * $width / $unit,
                $top + $area['y'] * $height / $unit,
                $area['w'] * $width / $unit,
                $area['h'] * $height / $unit,
                'D',
                ['all' => ['width' => 0.8, 'color' => self::COLOUR]]
            );
        }
        $this->pdf->SetAlpha(0.6);
        foreach ($spots as $spot) {
            $this->pdf->Circle(
                $left + $spot['x'] * $width / $unit,
                $top + $spot['y'] * $height / $unit,
                min(5, sqrt($spot['count'])),
                0,
                360,
                'F',
                [],
                self::SPOTCOLOUR
            );
        }
        $this->pdf->SetAlpha(1);
        $this->pdf->SetFillColor(...self::COLOUR);
        $this->pdf->setRTL(right_to_left(), false);
        $this->pdf->SetY($top + $height + 2);
    }

    /**
     * A bar with its label.
     *
     * @param array $bar Bar as in {@see results::for_session()}.
     */
    private function bar(array $bar): void {
        $this->pdf->SetFont(PDF_FONT_NAME_MAIN, $bar['correct'] ? 'B' : '', 10);
        $height = max(6.0, (float) $this->pdf->getStringHeight(self::LABELWIDTH, $bar['label']));
        $this->make_room($height);
        $this->pdf->MultiCell(self::LABELWIDTH, $height, $bar['label'], 0, '', false, 0);
        if ($bar['count']) {
            $this->pdf->Cell(max(0.5, self::BARWIDTH * $bar['percent'] / 100), 5, '', 0, 0, '', true);
        }
        $this->pdf->Cell(0, 5, $bar['count'] . ' (' . $bar['percent'] . '%)', 0, 0);
        $this->pdf->Ln($height + 1);
    }

    /**
     * A paragraph.
     *
     * @param string $text Plain text.
     * @param int $size Size of the font.
     * @param bool $bold Whether the text is bold.
     */
    private function text(string $text, int $size = 10, bool $bold = false): void {
        $this->pdf->SetFont(PDF_FONT_NAME_MAIN, $bold ? 'B' : '', $size);
        $this->pdf->MultiCell(0, 0, $text, 0, '', false, 1);
    }

    /**
     * Start a new page if the rest of this one is too short.
     *
     * @param float $height Height that is needed, in millimetres.
     */
    private function make_room(float $height): void {
        if ($this->pdf->GetY() + $height > $this->pdf->getPageHeight() - $this->pdf->getBreakMargin()) {
            $this->pdf->AddPage();
        }
    }
}
