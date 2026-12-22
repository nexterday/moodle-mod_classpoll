# Live lecture poll

A Moodle activity for asking your class a question and watching the answers come in. Students scan a QR code or type a
short PIN and answer on their phones. Everything runs on your own Moodle server.

**Status:** development version 0.1.0, not ready for production.

This is a hobby project, built and maintained in spare time. Support and fixes come as time allows.

## What it does

- **One room per course.** Add the activity once and use it in every lecture.
- **Quick to join.** The projector shows a QR code and a four-character PIN. The answer page has no menus or blocks.
- **No preparation.** Ask with one click: A to D, A to E, true or false, yes or no, or a scale from 1 to 5. Type the
  question, or leave it on your slide.
- **Results when you want them.** The projector shows only the number of answers until you show the results.
- **Second rounds.** Let the class discuss, ask again and compare both rounds.
- **Anonymous if you like.** Students still get credit for taking part. Once the question ends, nobody can tell who gave
  which answer.

## Requirements

- Moodle 4.5 LTS to 5.3
- PHP 8.1 or later, as required by your Moodle version
- A shared cache such as Redis for application caches is recommended for large classes

## Installation

1. Copy the plugin to `mod/livepoll` (`public/mod/livepoll` in Moodle 5.1 and later).
2. Open **Site administration > Notifications** and follow the steps.

This plugin cannot be installed next to the *Live poll* plugin from the Moodle plugins directory. Both use the name
`mod_livepoll`.

## Short join address

Students who type instead of scanning need an address. The projector shows the full address of the join page by default.
For something shorter, let your web server redirect `/poll` to `/mod/livepoll/join.php`, then enter the short address under
**Site administration > Plugins > Activity modules > Live lecture poll**.

Apache:

```
Redirect /poll /mod/livepoll/join.php
```

Nginx:

```
location = /poll { return 302 /mod/livepoll/join.php; }
```

## Capabilities

| Capability | Default roles | Allows |
| --- | --- | --- |
| `mod/livepoll:addinstance` | Teacher, manager | Add a poll room to a course |
| `mod/livepoll:view` | Everybody in the course | Open the room |
| `mod/livepoll:vote` | Student | Answer questions |
| `mod/livepoll:control` | Non-editing teacher, teacher, manager | Ask questions and see results |

To try the student side as a teacher, switch your role to student.

## Privacy

The plugin stores answers and how many questions each student answered. No data leaves your server. For anonymous
questions no user ID or time is stored with an answer. A key links students to their answers while the question runs, so
they can change them, and is erased when it ends.

## Known limitations

- Backup, restore and course reset do not include poll rooms yet.
- Groups are not supported.
- There is no gradebook entry yet.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Report security problems as described in [SECURITY.md](SECURITY.md).

## License

GNU GPL v3 or later. Copyright 2026 [Nexterday](https://github.com/Nexterday). Use at your own risk.
