# Class poll

Live questions in a lecture, answered on students' phones, inside Moodle.

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/overview-dark.svg"><img src="docs/images/overview-light.svg" width="100%" alt="With a show of hands, everybody sees how the others vote. With Class poll, students answer on their phones and the projector shows only the number of answers. The results stay hidden until the lecturer shows them."></picture>

A lecturer adds one **Class poll** to a Moodle course and uses it in every lecture. Students join by scanning a code on the projector or
typing a short PIN. All data stays on your own Moodle server.

## In the lecture hall: what happens when ...

Five cases, always with a phone on the left and the projector on the right. Names, PINs and numbers are examples.

### ... many answers are wrong?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-1-dark.svg"><img src="docs/images/scene-1-light.svg" width="100%" alt="Three steps. In the first round only 4 of 12 students choose B, the right answer. The lecturer pauses voting, and a clock runs while the students discuss. In the second round 9 of 12 choose B."></picture>

**Lecturer:** chooses *Discuss*. The next round opens when the time is up. Both rounds stay visible in the analytics.

### ... a phone loses the network?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-2-dark.svg"><img src="docs/images/scene-2-light.svg" width="100%" alt="Three steps. A phone loses the network, and says that the answer was not saved. It tries to connect again by itself. When the network is back, the student taps once more and the answer is saved."></picture>

**Student:** taps again. This works as long as the question is running. **Lecturer:** waits a moment before ending a question.

### ... students are lost, and nobody says so?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-3-dark.svg"><img src="docs/images/scene-3-light.svg" width="100%" alt="Three steps. A student does not follow and presses the button I am lost on the phone. When enough students do so, the projector shows: Recap wanted, 3. It names nobody. The lecturer explains the step again."></picture>

**Lecturer:** decides about the recap. The projector suggests one when at least two students and 15% of the class pressed the button within
three minutes.

### ... an answer has to stay anonymous?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-4-dark.svg"><img src="docs/images/scene-4-light.svg" width="100%" alt="Three steps. While an anonymous question runs, a key links the phone and the answer, so the student can change it. When the question ends, Moodle erases the key. Afterwards only the counts are left: A 4, B 7, C 1."></picture>

**Lecturer:** switches on *Anonymous answers* in the settings of the room. Taking part still counts, but these answers cannot be graded as
correct.

### ... the PIN is passed on to somebody outside?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-5-dark.svg"><img src="docs/images/scene-5-light.svg" width="100%" alt="Three steps. A student sends the PIN K7RM 4X to a friend who is not in the room. Two characters on the projector change every 15 seconds. The friend types the old PIN and is refused."></picture>

**Lecturer:** switches on *Changing PIN*. An old PIN is accepted for 30 more seconds. Somebody in the room can still send a fresh one at
once, so this makes cheating harder and does not rule it out.

## What you can ask

- **Without preparation:** A to D, true or false, yes or no, or a scale from 1 to 5, with one click.
- **Prepared:** your own set of questions, or multiple choice and true or false questions from Moodle.
- **Other kinds:** a number, a word cloud, a short text, or a place in a picture.

Pictures of the pages are in the [reference](docs/reference.md#pictures).

## Scope

- Everybody in the room gets the same question, also in courses with separate groups.
- The filter for offensive words cannot catch everything. Word clouds and open answers can be switched off.
- Questions about a picture need sight. Offer another way to take part where needed.
- Rooms can be opened to people without an account. Somebody can then answer more than once, so do not use them for real votes.

## Evidence

Version 1.0.3 passes 250 unit tests on Moodle 4.5, 5.0 and 5.3, and 24 browser scenarios in Chrome. In a trial, 288 votes were sent while
a question was ending. Message, result and stored votes agreed for all of them.

With 100 simulated students on one laptop, a new question reached half of them within 1.1 seconds. The last one had it after 2.8 seconds.
Version 1.0.1 was tried on an iPhone and an Android phone, in the browser and in the Moodle App.

Not tested in this version: a real lecture with more than 100 people, and MySQL. The [test plan](docs/TEST_PLAN.md) describes how to repeat
the tests.

## Operation

Requires Moodle 4.5 to 5.3 and PHP 8.1 or later.

1. Copy the plugin to `mod/classpoll` (`public/mod/classpoll` from Moodle 5.1).
2. Open **Site administration > Notifications**.
3. Add a **Class poll** to a course and open it on the projector.
4. Join with your own phone and ask a question. As a teacher, switch your role to student first.

For large classes, a shared cache such as Redis is recommended.

| You want to | Page |
|:--|:--|
| Prepare questions, also about a picture | [Question deck](docs/reference.md#question-deck) |
| Give points for taking part or for correct answers | [Grades and completion](docs/reference.md#grades-and-completion) |
| See who takes part, and download results | [Analytics and export](docs/reference.md#analytics-and-export) |
| Set up the site, or delete answers after class | [Site settings](docs/reference.md#site-settings), [clean-up](docs/reference.md#clean-up-after-class) |
| Check permissions and stored data | [Capabilities](docs/reference.md#capabilities), [privacy](docs/reference.md#privacy) |
| Know why it is built this way | [Design decisions](docs/reference.md#design-decisions) |

See also the [changes](CHANGELOG.md), [updating](UPGRADING.md), [support](SUPPORT.md), [contributing](CONTRIBUTING.md) and the
[security policy](SECURITY.md).

This is a hobby project. Support and fixes come as time allows.

## Colophon

| Checks on `main` | Current release | Moodle | Licence |
|:--|:--|:--|:--|
| [![Result of the latest checks](https://img.shields.io/github/actions/workflow/status/nexterday/moodle-mod_classpoll/ci.yml?branch=main&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-mod_classpoll/actions/workflows/ci.yml) | [![Latest release](https://img.shields.io/github/v/release/nexterday/moodle-mod_classpoll?include_prereleases&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-mod_classpoll/releases) | 4.5 to 5.3 | [GNU GPL v3 or later](LICENSE) |

Copyright 2026 [Nexterday](https://github.com/nexterday). Use at your own risk.
