@mod @mod_classpoll @javascript @accessibility
Feature: Site settings of the class poll
  In order to make poll rooms fit my site
  As an administrator
  I need to choose colour, features and what new rooms start with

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

  Scenario: New rooms start with the settings of the site
    Given I log in as "admin"
    And I navigate to "Plugins > Activity modules > Class poll" in site administration
    And I set the following fields to these values:
      | Colour                               | #7a1f2b        |
      | Look of the projector                | High contrast  |
      | Allow a changing PIN                 | 0              |
      | Allow anonymous answers              | 0              |
      | Delete answers at the latest after   | 180 days       |
      | Clean up                             | Delete answers |
      | How long after a question ends       | 7 days         |
    And I press "Save changes"
    And I should see "Changes saved"
    And I log out
    When I am on the "BIO" "Course" page logged in as teacher
    And I turn editing mode on
    And I add a "classpoll" activity to course "BIO" section "1"
    And I expand all fieldsets
    Then the following fields match these values:
      | Clean up                       | Delete answers |
      | How long after a question ends | 7 days         |
      | "I am lost" button             | 1              |
    And I should not see "Changing PIN"
    And I should not see "Anonymous answers"
    And I should see "On this site answers are deleted 180 days after a question ends at the latest"
    And I press "Save and display"
    And I should see "Ask a question now"
    And the "[id^=clp-console]" "css_element" should meet accessibility standards with "best-practice" extra tests

  Scenario: Questions with own words are turned off
    Given the following "activities" exist:
      | activity  | name      | course | joincode |
      | classpoll | Poll room | BIO    | K7QX     |
    And the following config values are set as admin:
      | allowwords | 0       | mod_classpoll |
      | accent     | #ffd700 | mod_classpoll |
      | look       | vivid   | mod_classpoll |
    When I am on the "Poll room" "classpoll activity" page logged in as teacher
    Then I should see "Scale 1 to 5"
    And I should not see "Word cloud"
    And I should not see "Open answer"
    And I press "Yes or no"
    And I should see "Voting open"
    And I press "Show results"
    And the "[id^=clp-console]" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I log out
    And I am on the "Poll room" "classpoll activity" page logged in as student
    And I press "Yes"
    And I should see "Answer saved: Yes"
    And the "[id^=clp-responder]" "css_element" should meet accessibility standards with "best-practice" extra tests
