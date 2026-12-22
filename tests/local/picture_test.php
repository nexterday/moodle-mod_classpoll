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

use mod_classpoll\form\question_form;
use mod_classpoll\output\areas_page;
use mod_classpoll\room_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../room_testcase.php');

#[CoversClass(picture::class)]
#[CoversClass(question_type\picture::class)]
#[CoversClass(areas_page::class)]
#[CoversClass(question_form::class)]
/**
 * Tests for questions about a picture.
 *
 * @package    mod_classpoll
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_classpoll\local\picture
 * @covers     \mod_classpoll\local\question_type\picture
 * @covers     \mod_classpoll\output\areas_page
 * @covers     \mod_classpoll\form\question_form
 */
final class picture_test extends room_testcase {
    /** @var array Area from 10% to 30% in both directions. */
    private const AREA = ['x' => 100, 'y' => 100, 'w' => 200, 'h' => 200];

    /**
     * Upload a picture.
     *
     * @param string $content Content of the file.
     * @return \stored_file File in a draft area of the current user.
     */
    private function upload(string $content): \stored_file {
        global $USER;
        return get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => file_get_unused_draft_itemid(),
            'filepath' => '/',
            'filename' => 'upload.png',
        ], $content);
    }

    /**
     * A picture with a red left half.
     *
     * @param int $width Width.
     * @param int $height Height.
     * @param bool $jpeg Whether to make a JPEG file, otherwise PNG.
     * @return string Content of the file.
     */
    private static function image(int $width = 40, int $height = 20, bool $jpeg = false): string {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, imagecolorallocate($image, 255, 0, 0));
        ob_start();
        $jpeg ? imagejpeg($image) : imagepng($image);
        return ob_get_clean();
    }

    /**
     * Put a question with a picture and a correct area into the deck.
     *
     * @return int ID.
     */
    private function add_question(): int {
        $picture = $this->upload(self::image());
        $question = new question('picture', 'Where?', [], [self::AREA], picturetext: 'Two halves', picture: $picture);
        return (new deck($this->room))->add([$question])[0];
    }

    /**
     * Places as phones send them.
     *
     * @return array[]
     */
    public static function places(): array {
        return [
            'corner' => ['0,0', '0,0'],
            'other corner' => ['1000,1000', '1000,1000'],
            'leading zero' => ['007,20', '7,20'],
            'outside' => ['1001,5', null],
            'negative' => ['-1,5', null],
            'one number' => ['5', null],
            'text' => ['a,b', null],
            'empty' => ['', null],
        ];
    }

    /**
     * Only places inside the picture are taken.
     *
     * @dataProvider places
     * @param string $sent What the browser sent.
     * @param string|null $stored Stored answer, null if it is refused.
     */
    #[DataProvider('places')]
    public function test_clean_answer(string $sent, ?string $stored): void {
        if ($stored === null) {
            $this->expectException(\invalid_parameter_exception::class);
        }
        $this->assertSame($stored, (new question('picture', 'Q'))->type()->clean_answer($sent));
    }

    /**
     * Correct answers lie in an area, edges included.
     */
    public function test_correct(): void {
        $type = (new question('picture', 'Q', [], [self::AREA]))->type();
        $this->assertTrue($type->is_correct('100,300'));
        $this->assertFalse($type->is_correct('99,300'));
        $this->assertSame('20% from the left, 20% from the top', $type->solution());
        $survey = (new question('picture', 'Q'))->type();
        $this->assertNull($survey->is_correct('100,300'));
        $this->assertSame('', $survey->solution());
    }

    /**
     * Places close to each other become one spot. The correct areas stay secret until they are shown.
     */
    public function test_display(): void {
        $type = (new question('picture', 'Q', [], [self::AREA]))->type();
        $counts = ['200,200' => 1, '206,210' => 2, '900,900' => 1];
        $display = $type->display($counts, null, false);
        $this->assertSame([['x' => 204, 'y' => 207, 'count' => 3], ['x' => 900, 'y' => 900, 'count' => 1]], $display['spots']);
        $this->assertSame([], $display['areas']);
        $this->assertSame('Most popular: 20% from the left, 21% from the top (75% of the answers).', $display['note']);
        $display = $type->display($counts, ['200,200' => 1, '5,5' => 1], true);
        $this->assertSame([self::AREA], $display['areas']);
        $this->assertStringEndsWith('75% marked a correct area (round before: 50%).', $display['note']);
        $this->assertSame(['spots' => [], 'areas' => [], 'note' => ''], $type->display([], null, false));
    }

    /**
     * Areas are cut at the edges of the picture, tiny ones are dropped.
     */
    public function test_clean_areas(): void {
        $areas = question_type\picture::clean_areas([
            ['x' => 10, 'y' => 10, 'w' => 20, 'h' => 20],
            ['x' => 90.5, 'y' => -5, 'w' => 50, 'h' => 10],
            ['x' => 10, 'y' => 10, 'w' => 0.5, 'h' => 20],
            ['x' => null, 'y' => null, 'w' => null, 'h' => null],
        ]);
        $this->assertSame([self::AREA, ['x' => 905, 'y' => 0, 'w' => 95, 'h' => 50]], $areas);
        $many = array_fill(0, 20, ['x' => 10, 'y' => 10, 'w' => 20, 'h' => 20]);
        $this->assertCount(question_type\picture::MAXAREAS, question_type\picture::clean_areas($many));
    }

    /**
     * Large pictures are made smaller, photos turned upright.
     */
    public function test_shrink(): void {
        $this->create_room();
        picture::save($this->room->context, 1, $this->upload(self::image(3200, 800)));
        $info = getimagesizefromstring(picture::file($this->room->context, 1)->get_content());
        $this->assertSame([1600, 400], [$info[0], $info[1]]);

        // A photo with an Exif block that says: turn 90 degrees clockwise.
        $exif = "Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0";
        $jpeg = self::image(400, 200, true);
        $photo = substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);
        picture::save($this->room->context, 2, $this->upload($photo));
        $content = picture::file($this->room->context, 2)->get_content();
        $this->assertStringNotContainsString('Exif', $content);
        if (function_exists('exif_read_data')) {
            $image = imagecreatefromstring($content);
            $this->assertSame([200, 400], [imagesx($image), imagesy($image)]);
            // The red left half is on top now.
            $this->assertGreaterThan(200, imagecolorat($image, 100, 50) >> 16 & 0xFF);
            $this->assertLessThan(50, imagecolorat($image, 100, 350) >> 16 & 0xFF);
        }
    }

    /**
     * Only pictures can be used.
     */
    public function test_is_usable(): void {
        $this->create_room();
        $this->assertTrue(picture::is_usable($this->upload(self::image())));
        $this->assertTrue(picture::is_usable($this->upload(self::image(jpeg: true))));
        $this->assertFalse(picture::is_usable($this->upload('<svg xmlns="http://www.w3.org/2000/svg"></svg>')));
        // The header of a picture with 20000 x 20000 pixels.
        $header = "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . pack('NN', 20000, 20000) . "\x08\x02\0\0\0";
        $this->assertFalse(picture::is_usable($this->upload($header . pack('N', crc32(substr($header, 12))))));
    }

    /**
     * An address works for some hours, only for its own picture, and only unchanged.
     */
    public function test_address(): void {
        $this->create_room();
        $clock = $this->mock_clock_with_frozen();
        $id = $this->add_question();
        $context = $this->room->context;
        $url = picture::url(picture::file($context, $id));
        $args = array_slice(explode('/', parse_url($url, PHP_URL_PATH)), -3);
        $this->assertSame((string) $id, $args[0]);
        $this->assertNotNull(picture::from_url($context, $args));
        $this->assertNull(picture::from_url($context, [$args[0], $args[1], 'other.png']));
        $this->assertNull(picture::from_url($context, [$args[0], $args[2]]));
        $this->assertNull(picture::from_url($context, [$args[0], ($clock->time() + YEARSECS) . strstr($args[1], '-'), $args[2]]));
        $other = $this->add_question();
        $this->assertNull(picture::from_url($context, [(string) $other, $args[1], $args[2]]));
        $clock->bump(6 * HOURSECS - 1);
        $this->assertNotNull(picture::from_url($context, $args));
        $clock->bump(6 * HOURSECS + 2);
        $this->assertNull(picture::from_url($context, $args));
        $this->assertFalse(classpoll_pluginfile(null, null, $context, picture::FILEAREA, $args, false));
    }

    /**
     * From the deck to the results, without telling students the correct area.
     */
    public function test_in_class(): void {
        $this->create_room();
        $id = (int) $this->manager->ask($this->add_question())->id;
        $state = (new live_state())->get($this->room->id());
        $this->assertStringContainsString('/mod_classpoll/picture/', $state['picture']);
        $this->assertSame('Two halves', $state['picturetext']);
        $this->assertStringNotContainsString('"w"', json_encode($state));
        $this->vote(0, '200,200');
        $this->vote(1, '800,800');
        $results = results::for_session($this->manager->act($id, 'reveal'));
        $this->assertCount(2, $results['spots']);
        $this->assertSame([], $results['areas']);
        $this->assertTrue($results['solvable']);
        $session = $this->manager->act($id, 'finish');
        $results = results::for_session($session);
        $this->assertSame([self::AREA], $results['areas']);
        \core_external\external_api::clean_returnvalue(
            \mod_classpoll\external\get_results::execute_returns(),
            $results + ['lost' => 0, 'recap' => false]
        );

        $entry = (new recap($this->room))->entries((int) $this->students[0]->id)[0];
        $this->assertTrue($entry['correct']);
        $this->assertSame([['x' => 20.0, 'y' => 20.0]], $entry['overlay']['spots']);
        $this->assertSame([['x' => 10.0, 'y' => 10.0, 'w' => 20.0, 'h' => 20.0]], $entry['overlay']['areas']);
        $result = (new analytics($this->room))->questions()[0];
        $this->assertSame(50, $result->percent());
        $this->assertCount(2, $result->overlay()['spots']);
        $this->assertStringStartsWith('Most popular', $result->describe(1));
        $this->assertStringStartsWith('%PDF', (new report($this->room))->build()->Output('', 'S'));
    }

    /**
     * Every version of a question has its own picture, and pictures are deleted with their questions.
     */
    public function test_versions(): void {
        $this->create_room();
        $deck = new deck($this->room);
        $context = $this->room->context;
        $id = $this->add_question();
        $same = $deck->replace($id, $deck->get($id)->with_areas([], picture::file($context, $id)));
        $this->assertSame($id, $same);
        $this->assertSame([], $deck->get($id)->correct);
        $this->assertNotNull(picture::file($context, $id));

        $this->manager->ask($id);
        $new = $deck->replace($id, $deck->get($id)->with_areas([self::AREA], picture::file($context, $id)));
        $this->assertNotSame($id, $new);
        $this->assertSame('Two halves', $deck->get($new)->picturetext);
        $hashes = [picture::file($context, $id)->get_contenthash(), picture::file($context, $new)->get_contenthash()];
        $this->assertSame($hashes[0], $hashes[1]);

        reset::answers((int) $this->room->poll->course);
        $this->assertNull(picture::file($context, $id));
        $this->assertNotNull(picture::file($context, $new));
        $deck->remove($new);
        $this->assertNull(picture::file($context, $new));
    }

    /**
     * Send the form of a question.
     *
     * @param array $data Data.
     * @param question|null $question Question to edit.
     * @return question|null What was entered, null if there are errors.
     */
    private function send(array $data, ?question $question = null): ?question {
        question_form::mock_submit($data);
        $custom = ['qtype' => 'picture', 'question' => $question, 'context' => $this->room->context];
        return (new question_form(null, $custom))->get_question();
    }

    /**
     * The form keeps the correct areas until there is another picture.
     */
    public function test_form(): void {
        $this->create_room();
        $deck = new deck($this->room);
        $draft = fn(string $content): int => (int) $this->upload($content)->get_itemid();
        $texts = ['prompt' => 'Where?', 'picturetext' => 'Halves'];
        $this->assertNull($this->send($texts + ['picture' => file_get_unused_draft_itemid()]));
        $this->assertNull($this->send($texts + ['picture' => $draft(str_repeat('This is not a picture. ', 20))]));
        $this->assertNull($this->send(['picturetext' => str_repeat('x', 256), 'picture' => $draft(self::image())] + $texts));
        $entered = $this->send($texts + ['picture' => $draft(self::image())]);
        $id = $deck->add([$entered])[0];
        $file = picture::file($this->room->context, $id);
        $deck->replace($id, $deck->get($id)->with_areas([self::AREA], $file));

        $entered = $this->send($texts + ['picture' => $draft($file->get_content())], $deck->get($id));
        $this->assertSame([self::AREA], $entered->correct);
        $entered = $this->send($texts + ['picture' => $draft(self::image(60, 60))], $deck->get($id));
        $this->assertSame([], $entered->correct);
    }

    /**
     * The page to mark areas shows them in percent.
     */
    public function test_areas_page(): void {
        global $PAGE;
        $this->create_room();
        $question = (new deck($this->room))->get($this->add_question());
        $output = $PAGE->get_renderer('core');
        $html = $output->render_from_template(
            'mod_classpoll/areas',
            (new areas_page($this->room, $question))->export_for_template($output)
        );
        $this->assertStringContainsString('name="w[]" value="20"', $html);
        $this->assertStringContainsString('alt="Two halves"', $html);
    }
}
