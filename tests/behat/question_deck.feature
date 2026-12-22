@mod @mod_classpoll @javascript
Feature: Prepare questions and look them up after class
  In order to run a lecture without typing
  As a lecturer
  I need a deck of questions that I can ask one after the other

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
      | activity  | name      | course | idnumber | joincode |
      | classpoll | Poll room | BIO    | room     | K7QX     |

  Scenario: From the deck to the review after class
    Given I am on the "Poll room" "classpoll activity" page logged in as teacher
    And I follow "Edit question deck"
    And I should see "There are no prepared questions yet."
    And I click on "Choice" "link" in the "[data-region=clp-deck]" "css_element"
    And I set the following fields to these values:
      | Question           | Is a virus alive? |
      | choice[0][label]   | Yes               |
      | choice[1][label]   | No                |
      | choice[1][correct] | 1                 |
    And I press "Save changes"
    And I should see "Correct answer: No"
    And I click on "Number" "link" in the "[data-region=clp-deck]" "css_element"
    And I set the following fields to these values:
      | Question       | How many legs does an ant have? |
      | Correct number | 6                               |
    And I press "Save changes"
    And I should see "Correct answer: 6"
    And I press "Move up: How many legs does an ant have?"
    And I follow "Back to the poll room"
    When I click on "Ask question 1 of 2" "button" in the "[data-region=launcher]" "css_element"
    Then I should see "How many legs does an ant have?"
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as student
    And I set the field "Your number" to "8"
    And I press "Send"
    And I should see "Answer saved: 8"
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as teacher
    And I press "Show results"
    And I should see "Average 8, median 8"
    And I should not see "Correct answer: 6"
    And I press "Show correct answer"
    And I should see "Correct answer: 6"
    And I press "Ask question 2 of 2"
    And I should see "Is a virus alive?"
    And I press "End question"
    And I should see "You have reached the end of the deck."
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as student
    And I follow "Your answers"
    And I should see "Your answer: 8"
    And I should see "Not correct"
    And I should see "Correct answer: 6"
    And I should not see "Is a virus alive?"

  Scenario: Edit and remove a question
    Given I am on the "Poll room" "classpoll activity" page logged in as teacher
    And I follow "Edit question deck"
    And I click on "Open answer" "link" in the "[data-region=clp-deck]" "css_element"
    And I set the field "Question" to "What was unclear?"
    And I press "Save changes"
    When I click on "Edit" "link" in the "What was unclear?" "list_item"
    And I set the field "Question" to "What is still unclear?"
    And I press "Save changes"
    Then I should see "What is still unclear?"
    And I should not see "What was unclear?"
    And I click on "Remove" "link" in the "What is still unclear?" "list_item"
    And I press "Continue"
    And I should see "There are no prepared questions yet."

  Scenario: Import from the question bank
    Given the following "activities" exist:
      | activity | name     | course | idnumber |
      | quiz     | Old quiz | BIO    | quiz     |
    And the following "question categories" exist:
      | contextlevel    | reference | name  |
      | Activity module | quiz      | Cells |
    And the following "questions" exist:
      | questioncategory | qtype       | name  | questiontext                | template    |
      | Cells            | truefalse   | Virus | A virus is a living thing.  |             |
      | Cells            | multichoice | Many  | Which of these are correct? | two_of_four |
    And I am on the "Poll room" "classpoll activity" page logged in as teacher
    And I follow "Edit question deck"
    When I follow "Import from the question bank"
    Then I should see "Allows several answers"
    And I press "Import selected questions"
    And I should see "Select at least one question."
    And I click on "Virus" "checkbox"
    And I press "Import selected questions"
    And I should see "Questions imported: 1"
    And I should see "A virus is a living thing."

  Scenario: Word cloud
    Given I am on the "Poll room" "classpoll activity" page logged in as teacher
    And I press "Word cloud"
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as student
    And I press "Send"
    And I should see "Enter an answer first."
    And I set the field "A word or short phrase" to "Evolution"
    And I press "Send"
    And I should see "Answer saved: Evolution"
    And I log out
    When I am on the "Poll room" "classpoll activity" page logged in as teacher
    Then I should not see "Evolution"
    And I press "Show results"
    And I should see "Evolution"

  @accessibility
  Scenario: The new screens can be used by everyone
    Given I am on the "Poll room" "classpoll activity" page logged in as teacher
    And I follow "Edit question deck"
    And I click on "Choice" "link" in the "[data-region=clp-deck]" "css_element"
    And I set the following fields to these values:
      | Question           | Is a virus alive? |
      | choice[0][label]   | Yes               |
      | choice[1][label]   | No                |
      | choice[1][correct] | 1                 |
    And I press "Save changes"
    And the "[data-region=clp-deck]" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I follow "Back to the poll room"
    And I click on "All prepared questions (1)" "text"
    And the "[id^=clp-console]" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I click on "Ask question 1 of 1" "button" in the "[data-region=launcher]" "css_element"
    And I press "Show correct answer"
    And I should see "Correct answer: No"
    And the "[id^=clp-console]" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I press "End question"
    And I press "Word cloud"
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as student
    And the "[id^=clp-responder]" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I set the field "A word or short phrase" to "Evolution"
    And I press "Send"
    And I should see "Answer saved: Evolution"
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as teacher
    And I press "Show results"
    And I should see "Evolution"
    And the "[id^=clp-console]" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I press "End question"
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as student
    And I follow "Your answers"
    And the "[data-region=clp-recap]" "css_element" should meet accessibility standards with "best-practice" extra tests
