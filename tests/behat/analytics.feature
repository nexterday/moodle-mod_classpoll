@mod @mod_classpoll @javascript
Feature: Look at participation and results
  In order to help students who drop out and to improve my questions
  As a lecturer
  I need figures about the whole course

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher  | Tina      | Teacher  |
      | student  | Sam       | Student  |
      | absent   | Ada       | Absent   |
    And the following "courses" exist:
      | fullname | shortname |
      | Biology  | BIO       |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | BIO    | editingteacher |
      | student | BIO    | student        |
      | absent  | BIO    | student        |
    And the following "activities" exist:
      | activity  | name      | course | idnumber | joincode |
      | classpoll | Poll room | BIO    | room     | K7QX     |

  @accessibility
  Scenario: From the first question to the analytics
    Given I am on the "Poll room" "classpoll activity" page logged in as teacher
    And I follow "Edit question deck"
    And I click on "Choice" "link" in the "[data-region=clp-deck]" "css_element"
    And I set the following fields to these values:
      | Question           | Is a virus alive? |
      | choice[0][label]   | Yes               |
      | choice[1][label]   | No                |
      | choice[1][correct] | 1                 |
    And I press "Save changes"
    And I follow "Back to the poll room"
    And I click on "Analytics" "link" in the "[data-region=launcher]" "css_element"
    And I should see "Figures appear here after the first question"
    And the "[data-region=clp-analytics]" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I follow "Back to the poll room"
    And I click on "Ask question 1 of 1" "button" in the "[data-region=launcher]" "css_element"
    And I should see "Voting open"
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as student
    And I click on "Yes" "button" in the "[id^=clp-responder]" "css_element"
    And I should see "Answer saved: Yes"
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as teacher
    And I press "End question"
    And I should see "Ended"
    When I navigate to "Analytics" in current page administration
    Then I should see "Ada Absent" in the "[data-region=clp-analytics]" "css_element"
    And I should see "0 of 1" in the "Ada Absent" "table_row"
    And I should see "Low" in the "Ada Absent" "table_row"
    And I should not see "Sam Student"
    And I set the field "Show" to "All students"
    And I press "Apply"
    And I should see "0 of 1 (0%)" in the "Sam Student" "table_row"
    And I should not see "Low" in the "Sam Student" "table_row"
    And the "[data-region=clp-analytics]" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I click on "Questions" "link" in the "[data-region=clp-analytics]" "css_element"
    And I should see "Round 1: 1 answered, 0% correct"
    And I should see "Correct answer: No"
    And I click on "Results" "text" in the "Is a virus alive?" "list_item"
    And I should see "Yes: 1 (100%)"
    And the "[data-region=clp-analytics]" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I follow "Fewest correct answers first"
    And I should see "Is a virus alive?"
    And following "Download report (PDF)" should download a file that:
      | Has mimetype | application/pdf |

  Scenario: Students cannot see the analytics
    Given I am on the "Poll room" "classpoll activity" page logged in as student
    Then I should not see "Analytics"
