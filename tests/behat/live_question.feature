@mod @mod_classpoll @javascript
Feature: Ask a question in class
  In order to see what my class thinks
  As a lecturer
  I need students to answer on their phones while I control the projector

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher  | Tina      | Teacher  |
      | student  | Sam       | Student  |
    And the following "courses" exist:
      | fullname | shortname |
      | Biology  | BIO       |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | BIO    | editingteacher |
      | student | BIO    | student        |
    And the following "activities" exist:
      | activity | name      | course | idnumber | joincode |
      | classpoll | Poll room | BIO    | room     | K7QX     |

  Scenario: A question with a second round
    Given I am on the "Poll room" "classpoll activity" page logged in as teacher
    And I set the field "Question (leave empty if it is on your slide)" to "Is a virus alive?"
    When I press "Yes or no"
    Then I should see "Is a virus alive?"
    And I should see "Voting open"
    And I should see "Results stay hidden until you show them."
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as student
    And I should see "Is a virus alive?"
    And I press "No"
    And I should see "Answer saved: No"
    And I reload the page
    And I should see "Answer saved: No"
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as teacher
    And I press "Show results"
    And I should see "100% (1)"
    And I press "Ask again"
    And I should see "Round 2"
    And I press "Show results"
    And I should see "Round before: 100%"
    And I press "End question"
    And I should see "Ended"
    And I should see "Ask a question now"
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as student
    And I should see "Waiting for the next question"
    And I should see "You answered 1 of 1 questions so far (100%)."

  Scenario: The keyboard keeps its place on the console
    Given I am on the "Poll room" "classpoll activity" page logged in as teacher
    When I press "A B C D"
    Then the focused element is "[data-region=prompt]" "css_element"
    And I press "Pause voting"
    And the focused element is "Resume voting" "button"
    And I press "Show results"
    And the focused element is "Hide results" "button"
    And I press "End question"
    And the focused element is "Question (leave empty if it is on your slide)" "field"

  Scenario: Join with a PIN
    # Chrome covers the page with a warning after a login with a password that is known from a data leak.
    Given the following "users" exist:
      | username | firstname | lastname | password           |
      | pia      | Pia       | Pin      | Kelp-quartz-71-fen |
    And the following "course enrolments" exist:
      | user | course | role    |
      | pia  | BIO    | student |
    And I visit "/mod/classpoll/join.php"
    And I set the field "Enter the PIN shown on the projector" to "k7qx"
    When I press "Join"
    And I set the field "Username" to "pia"
    And I set the field "Password" to "Kelp-quartz-71-fen"
    And I press "Log in"
    Then I should see "Waiting for the next question"
    And I should see "Back to the course"
    And I should not see "Dashboard"
    And I should not see "Test classpoll"
    And "#sticky-footer" "css_element" should not exist
    And I visit "/mod/classpoll/join.php"
    And I set the field "Enter the PIN shown on the projector" to "2222"
    And I press "Join"
    And I should see "There is no poll room with the PIN 2222."

  Scenario: Create a room
    Given I log in as "teacher"
    When I add a classpoll activity to course "Biology" section "1" and I fill the form with:
      | Room name         | Lecture polls |
      | Anonymous answers | 1             |
    And I am on the "Lecture polls" "classpoll activity" page
    Then I should see "Answers in this room are anonymous."
    And I am on the "Biology" "classpoll index" page
    And I should see "Lecture polls" in the "region-main" "region"

  @accessibility
  Scenario: The screens can be used by everyone
    Given I am on the "Poll room" "classpoll activity" page logged in as teacher
    And the "[id^=clp-console]" "css_element" should meet accessibility standards with "best-practice" extra tests
    When I press "A B C D"
    And I press "Show results"
    And I should see "0% (0)"
    Then the "[id^=clp-console]" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I press "Light or dark"
    And the "[id^=clp-console]" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as student
    And the "[id^=clp-responder]" "css_element" should meet accessibility standards with "best-practice" extra tests
