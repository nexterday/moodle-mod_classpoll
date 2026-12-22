@mod @mod_classpoll @javascript @_file_upload
Feature: Questions about a picture
  In order to ask where something is
  As a lecturer
  I need students to mark a place in a picture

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
      | activity  | name      | course | joincode |
      | classpoll | Poll room | BIO    | K7QX     |

  @accessibility
  Scenario: From the picture to the review after class
    Given I am on the "Poll room" "classpoll activity" page logged in as teacher
    And I follow "Edit question deck"
    And I click on "Place in a picture" "link" in the "[data-region=clp-deck]" "css_element"
    And I set the following fields to these values:
      | Question                   | Where is the logo?  |
      | Description of the picture | A logo on white     |
    And I upload "lib/tests/fixtures/gd-logo.png" file to "Picture" filemanager
    And I press "Save changes"
    And I should see "Correct areas"
    And I press "Add an area"
    And I set the following fields to these values:
      | From the left (%) | 10 |
      | From the top (%)  | 10 |
      | Width (%)         | 80 |
      | Height (%)        | 80 |
    And the "[data-region=clp-areas]" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I press "Save changes"
    And I should see "Correct answer: 50% from the left, 50% from the top"
    And the "[data-region=clp-deck]" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I follow "Back to the poll room"
    And I click on "Ask question 1 of 1" "button" in the "[data-region=launcher]" "css_element"
    And I should see "Voting open"
    And I log out
    When I am on the "Poll room" "classpoll activity" page logged in as student
    And the "[id^=clp-responder]" "css_element" should meet accessibility standards with "best-practice" extra tests
    # Browsers click on whole pixels, so the height of the mark in this flat picture is 49% or 50%.
    And I click on "[data-region=place]" "css_element"
    Then I should see "Your mark is saved."
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as teacher
    And I should not see "Most popular"
    And I press "Show results"
    And I should see "Most popular: 50% from the left"
    And I press "Show correct answer"
    And I should see "100% marked a correct area."
    And the "[id^=clp-console]" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I press "End question"
    And I follow "Analytics"
    And I click on "Questions" "link" in the "[data-region=clp-analytics]" "css_element"
    And I click on "Results" "text" in the "Where is the logo?" "list_item"
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as student
    And I follow "Your answers"
    And I should see "Your answer: 50% from the left"
    And the "[data-region=clp-recap]" "css_element" should meet accessibility standards with "best-practice" extra tests

  Scenario: Mark a place with the keyboard
    Given I am on the "Poll room" "classpoll activity" page logged in as teacher
    And I follow "Edit question deck"
    And I click on "Place in a picture" "link" in the "[data-region=clp-deck]" "css_element"
    And I set the following fields to these values:
      | Question                   | Where is the logo? |
      | Description of the picture | A logo on white    |
    And I upload "lib/tests/fixtures/gd-logo.png" file to "Picture" filemanager
    And I press "Save changes"
    And I follow "Cancel"
    And I should not see "Correct answer"
    And I follow "Back to the poll room"
    And I click on "Ask question 1 of 1" "button" in the "[data-region=launcher]" "css_element"
    And I log out
    When I am on the "Poll room" "classpoll activity" page logged in as student
    And I click on "[data-region=place]" "css_element"
    And I should see "Your mark is saved."
    And I press the right key
    Then I should see "52% from the left"
    And I press the enter key
    And I should see "Your mark is saved."
