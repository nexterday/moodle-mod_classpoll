# Class poll

A Moodle activity for asking your class a question and watching the answers come in. Students scan a QR code or type a
short PIN and answer on their phones. Everything runs on your own Moodle server.

**Status:** development version 0.2.0, not ready for production.

This is a hobby project, built and maintained in spare time. Support and fixes come as time allows.

## What it does

- **One room per course.** Add the activity once and use it in every lecture.
- **Quick to join.** The projector shows a QR code and a four-character PIN. The answer page has no menus or blocks.
- **No preparation.** Ask with one click: A to D, A to E, true or false, yes or no, or a scale from 1 to 5. Type the
  question, or leave it on your slide.
- **Or prepare a deck.** Write questions before class, mark correct answers and ask them one after the other. Import
  multiple choice and true/false questions from the question bank.
- **Typed answers.** Ask for a number, a word for a word cloud, or a sentence.
- **Results when you want them.** The projector shows only the number of answers until you show the results.
- **Second rounds.** Let the class discuss, ask again and compare both rounds.
- **Anonymous if you like.** Students still get credit for taking part. Once the question ends, nobody can tell who gave
  which answer.

- **Something to take home.** After a question has ended, students can look up their own and the correct answer. Each room
  decides how much they see.

## Requirements

- Moodle 4.5 LTS to 5.3
- PHP 8.1 or later, as required by your Moodle version
- A shared cache such as Redis for application caches is recommended for large classes

## Installation

1. Copy the plugin to `mod/classpoll` (`public/mod/classpoll` in Moodle 5.1 and later).
2. Open **Site administration > Notifications** and follow the steps.

## Short join address

Students who type instead of scanning need an address. The projector shows the full address of the join page by default.
For something shorter, let your web server redirect `/poll` to `/mod/classpoll/join.php`, then enter the short address under
**Site administration > Plugins > Activity modules > Class poll**.

Apache:

```
Redirect /poll /mod/classpoll/join.php
```

Nginx:

```
location = /poll { return 302 /mod/classpoll/join.php; }
```

## Question deck

Open the room and choose **Edit question deck**. In class, the console offers the next question of the deck. It does not name
the question, because the class can see the projector.

- A question that was asked before is not changed when you edit it. The deck gets the new version, old results keep the old
  one.
- A question from the question bank is copied as plain text. Questions with pictures or media, with several answers to
  select, or with more than 10 choices cannot be imported. Formulas are shown as they were typed.
- Multiple choice and true/false questions are found in the question banks of the course that you may use.

## Capabilities

| Capability | Default roles | Allows |
| --- | --- | --- |
| `mod/classpoll:addinstance` | Teacher, manager | Add a poll room to a course |
| `mod/classpoll:view` | Everybody in the course | Open the room |
| `mod/classpoll:vote` | Student | Answer questions |
| `mod/classpoll:control` | Non-editing teacher, teacher, manager | Prepare and ask questions, see results |

To try the student side as a teacher, switch your role to student.

## Privacy

The plugin stores answers and how many questions each student answered. No data leaves your server. For anonymous
questions no user ID or time is stored with an answer. A key links students to their answers while the question runs, so
they can change them, and is erased when it ends.

Open answers and word clouds appear on the projector as they were typed, without names. A final count is kept with every
question. For word clouds it contains the words, for open answers only their number.

## Known limitations

- Backup, restore and course reset do not include poll rooms yet.
- Typed answers are not filtered. Whatever a student sends can appear on the projector once you show the results.
- Groups are not supported.
- There is no gradebook entry yet.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Report security problems as described in [SECURITY.md](SECURITY.md).

## License

GNU GPL v3 or later. Copyright 2026 [Nexterday](https://github.com/Nexterday). Use at your own risk.
