@mod @mod_classpoll @javascript
Feature: Tools for the lecture
  In order to keep my class with me
  As a lecturer
  I need discussions, a sign when students are lost, and control over who takes part

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | password           |
      | teacher  | Tina      | Teacher  | teacher            |
      | student  | Sam       | Student  | student            |
      | other    | Olga      | Other    | Kelp-quartz-71-fen |
    And the following "courses" exist:
      | fullname | shortname |
      | Biology  | BIO       |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | BIO    | editingteacher |
      | student | BIO    | student        |
    And the following config values are set as admin:
      | allowconference | 1 | mod_classpoll |

  Scenario: A discussion before the second round
    Given the following "activities" exist:
      | activity  | name      | course | joincode | discussion |
      | classpoll | Poll room | BIO    | K7QX     | 30         |
    And I am on the "Poll room" "classpoll activity" page logged in as teacher
    And I press "Yes or no"
    When I press "Discuss (30 secs)"
    Then I should see "Discuss with the people next to you."
    And I should see "Open the next round"
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as student
    And I should see "Voting opens again soon."
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as teacher
    And I wait "28" seconds
    And I should see "Round 2"
    And I should see "Voting open"
    And I should not see "Discuss with the people next to you."

  Scenario: A student is lost
    Given the following "activities" exist:
      | activity  | name      | course | joincode |
      | classpoll | Poll room | BIO    | K7QX     |
    And I am on the "Poll room" "classpoll activity" page logged in as student
    When I press "I am lost"
    Then I should see "Your lecturer sees how many students are lost, but not who."
    And the "I am lost" "button" should be disabled
    And I reload the page
    And the "I am lost" "button" should be disabled
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as teacher
    And I should see "Pace is fine"

  Scenario: The course page leads to a running question
    Given the following "activities" exist:
      | activity  | name      | course | joincode |
      | classpoll | Poll room | BIO    | K7QX     |
    And I am on the "BIO" "Course" page logged in as teacher
    And I should see "Standby" in the "Poll room" "activity"
    And I am on the "Poll room" "classpoll activity" page
    And I press "Yes or no"
    And I should see "Voting open"
    And I am on the "BIO" "Course" page
    And I should see "Live now" in the "Poll room" "activity"
    And I should not see "Join now"
    And I log out
    When I am on the "BIO" "Course" page logged in as student
    And I click on "Join now" "link"
    Then "Yes" "button" should exist in the "[id^=clp-responder]" "css_element"

  Scenario: The PIN on the projector is needed when it changes
    Given the following "activities" exist:
      | activity  | name      | course | joincode | rotating |
      | classpoll | Poll room | BIO    | K7QX     | 1        |
    When I am on the "Poll room" "classpoll activity" page logged in as student
    Then I should see "The PIN of this room changes all the time."
    And I should not see "Waiting for the next question"
    And I set the field "Enter the PIN shown on the projector" to "K7QX"
    And I press "Join"
    And I should see "This PIN is wrong or no longer valid."

  @accessibility
  Scenario: Visitors take part in an open room
    Given the following "activities" exist:
      | activity  | name     | course | joincode | conference |
      | classpoll | Open day | BIO    | K7QX     | 1          |
    And the following config values are set as admin:
      | forcelogin | 0 |
    And I am on the "Open day" "classpoll activity" page logged in as teacher
    And I press "Yes or no"
    And I should see "Voting open"
    And I log out
    When I visit "/mod/classpoll/join.php"
    And I set the field "Enter the PIN shown on the projector" to "K7QX"
    And I press "Join"
    And I should see "Do you have an account on this site?"
    And the "[data-region=clp-welcome]" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I click on "Take part without an account" "link"
    And I click on "Yes" "button" in the "[id^=clp-responder]" "css_element"
    Then I should see "Answer saved: Yes"
    And I press "I am lost"
    And I should see "Your lecturer sees how many students are lost, but not who."
    And I reload the page
    And I should see "Answer saved: Yes"
    And I should not see "Back to the course"
    And the "[id^=clp-responder]" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I visit "/mod/classpoll/respond.php?code=K7QX"
    And I click on "Log in" "link" in the "[data-region=clp-welcome]" "css_element"
    # Chrome covers the page with a warning after a login with a password that is known from a data leak.
    And I set the field "Username" to "other"
    And I set the field "Password" to "Kelp-quartz-71-fen"
    And I press "Log in"
    And I should see "Open day"
    And I click on "No" "button" in the "[id^=clp-responder]" "css_element"
    And I should see "Answer saved: No"

  @accessibility
  Scenario: Settings of the classroom tools
    Given I log in as "teacher"
    When I add a classpoll activity to course "Biology" section "1" and I fill the form with:
      | Room name                          | Lecture polls |
      | "I am lost" button                 | 0             |
      | Time to discuss before asking again | No timer     |
      | Changing PIN                       | 1             |
      | Open to everybody                  | 1             |
    And I am on the "Lecture polls" "classpoll activity" page
    Then I should not see "Pace is fine"
    And I press "Yes or no"
    And I should see "Ask again"
    And I should not see "Discuss ("
    And the "[id^=clp-console]" "css_element" should meet accessibility standards with "best-practice" extra tests
