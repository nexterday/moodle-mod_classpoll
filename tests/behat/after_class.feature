@mod @mod_classpoll @javascript
Feature: Grades, completion and clean-up after class
  In order to reward students for taking part
  As a lecturer
  I need grades and completion that follow from the answers

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher  | Tina      | Teacher  |
      | student  | Sam       | Student  |
    And the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Biology  | BIO       | 1                |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | BIO    | editingteacher |
      | student | BIO    | student        |
    And the following "activities" exist:
      | activity  | name      | course | idnumber | joincode |
      | classpoll | Poll room | BIO    | room     | K7QX     |

  Scenario: Participation reaches the gradebook and completes the activity
    Given I am on the "Poll room" "classpoll activity editing" page logged in as teacher
    And I expand all fieldsets
    And I set the following fields to these values:
      | Points for participation   | 20 |
      | Points for correct answers | 10 |
      | Clean up                   | Delete answers |
      | How long after a question ends | 1 day |
      | Add requirements           | 1 |
      | completionanswersenabled   | 1 |
      | completionanswers          | 1 |
    And I press "Save and display"
    And I press "Yes or no"
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as student
    And I should see "Answer questions: 1"
    And I click on "Yes" "button" in the "[id^=clp-responder]" "css_element"
    And I should see "Answer saved: Yes"
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as teacher
    And I press "End question"
    And I should see "Ended"
    When I run all adhoc tasks
    And I am on the "Biology" "grades > Grader report > View" page
    Then the following should exist in the "user-grades" table:
      | -1-         | -3-   |
      | Sam Student | 20.00 |
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as student
    And the "Answer questions: 1" completion condition of "Poll room" is displayed as "done"
    And I log out
    And I am on the "Poll room" "classpoll activity editing" page logged in as teacher
    And I expand all fieldsets
    And the following fields match these values:
      | Points for participation   | 20 |
      | Points for correct answers | 10 |
      | Clean up                   | Delete answers |

  Scenario: Points must be possible
    Given I am on the "Poll room" "classpoll activity editing" page logged in as teacher
    And I expand all fieldsets
    And I set the field "Points for participation" to "-5"
    When I press "Save and display"
    Then I should see "Enter a whole number from 0 to 100."
