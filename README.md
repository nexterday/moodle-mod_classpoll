# Class poll

Live questions in a lecture, answered on students' phones, inside Moodle.

A lecturer asks a question, and the students answer on their phones. They join by scanning a code on the projector or typing a short PIN.
The lecturer decides when the class sees the results. Participation can count in the Moodle gradebook. All data stays on your own Moodle
server.

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/figure-1-dark.svg"><img src="docs/images/figure-1-light.svg" width="100%" alt="Figure 1. Three boxes from left to right. Phones: Lea, Tom, Ines and nine more students choose an answer. Moodle server: it counts 4 for A, 7 for B, 1 for C and 0 for D, hidden for now. Projector: the question and only the number, 12 answers."></picture>

*Figure 1. The projector shows only how many have answered, until the lecturer shows the results.*

## In the lecture

- **Without preparation:** ask A to D, true or false, yes or no, or a scale from 1 to 5 with one click.
- **Prepared:** write a set of questions before class, or import multiple choice and true or false questions from Moodle.
- **Other kinds of question:** a number, a word cloud, a short text, or a place in a picture.
- **Second round:** let the class discuss, ask again and compare both rounds.
- **"I am lost" button:** the projector suggests a recap when enough students press it. It does not say who did.

Pictures of the pages are in the [reference](docs/reference.md#pictures).

## Design

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/table-design-dark.svg"><img src="docs/images/table-design-light.svg" width="100%" alt="Design decisions. Results are hidden at first, so early answers do not influence others; the lecturer needs one more click. Phones ask for news every 2 seconds, so no extra server software is needed; this makes about 150 requests per second with 300 phones. Anonymous answers lose their link to a person when the question ends, so nobody can look it up later; they cannot be graded as correct. Participation is graded separately, because taking part counts, even with a wrong answer; teachers set two grades."></picture>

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

Requires Moodle 4.5 to 5.3 and PHP 8.1 or later. Copy the plugin to `mod/classpoll` (`public/mod/classpoll` from Moodle 5.1) and open
**Site administration > Notifications**. For large classes, a shared cache such as Redis is recommended.

Then add one **Class poll** to a course and use it in every lecture.

Further reading: [reference](docs/reference.md) with settings, grades, permissions and privacy, [changes](CHANGELOG.md),
[updating](UPGRADING.md), [support](SUPPORT.md), [contributing](CONTRIBUTING.md), [security policy](SECURITY.md).

This is a hobby project. Support and fixes come as time allows.

## Colophon

| Checks on `main` | Current release | Moodle | Licence |
|:--|:--|:--|:--|
| [![Result of the latest checks](https://img.shields.io/github/actions/workflow/status/nexterday/moodle-mod_classpoll/ci.yml?branch=main&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-mod_classpoll/actions/workflows/ci.yml) | [![Latest release](https://img.shields.io/github/v/release/nexterday/moodle-mod_classpoll?include_prereleases&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-mod_classpoll/releases) | 4.5 to 5.3 | [GNU GPL v3 or later](LICENSE) |

Copyright 2026 [Nexterday](https://github.com/nexterday). Use at your own risk.
