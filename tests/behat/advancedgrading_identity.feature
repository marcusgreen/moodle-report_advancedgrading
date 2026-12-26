@report @report_advancedgrading @report_advancedgrading_identity @javascript
Feature: Show site user identity fields in the advanced grading report
    In order to identify students in the advanced grading report
    As a teacher
    I can see the identity fields set in the site showuseridentity setting

  Background:
    Given the following config values are set as admin:
        | showuseridentity | email,department |
    And the following config values are set as admin:
        | enable_javascriptlayout | 0 | report_advancedgrading |
    And the following "users" exist:
        | username | firstname | lastname | email                | department |
        | teacher1 | Teacher   | 1        | teacher1@example.com |            |
        | student1 | Student   | 1        | student1@example.com | Physics    |
    And the following "courses" exist:
        | fullname | shortname | format |
        | Course 1 | C1        | topics |
    And the following "course enrolments" exist:
        | user     | course | role           |
        | teacher1 | C1     | editingteacher |
        | student1 | C1     | student        |
    And the following "activity" exists:
        | activity                            | assign            |
        | name                                | Test assignment 1 |
        | course                              | C1                |
        | section                             | 1                 |
        | assignsubmission_file_enabled       | 0                 |
        | assignsubmission_onlinetext_enabled | 1                 |
        | assignfeedback_comments_enabled     | 1                 |
    And I am on the "Test assignment 1" "assign activity editing" page logged in as teacher1
    And I set the following fields to these values:
        | Grading method | Marking guide |
    And I press "Save and return to course"
    And I go to "Test assignment 1" advanced grading definition page
    And I change window size to "large"
    And I set the following fields to these values:
        | Name        | Assignment 1 marking guide     |
        | Description | Marking guide test description |
    And I define the following marking guide:
        | Criterion name    | Description for students         | Description for markers         | Maximum score |
        | Guide criterion A | Guide A description for students | Guide A description for markers | 50            |
        | Guide criterion B | Guide B description for students | Guide B description for markers | 50            |
    And I press "Save marking guide and make it ready"
    And I go to "Student 1" "Test assignment 1" activity advanced grading page
    And I grade by filling the marking guide with:
        | Guide criterion A | 40 | Very good |
        | Guide criterion B | 30 | Good      |
    And I press "Save changes"
    And I complete the advanced grading form with these values:
        | Feedback comments | Well done |

  Scenario: Site identity fields are not shown when the setting is off
    When I am on the "Test assignment 1" "assign activity" page
    And I navigate to "Marking guide breakdown report" in current page administration
    Then I should see "Very good"
    And I should not see "Department"
    And I should not see "Physics"
    And I should not see "student1@example.com"

  Scenario: Site identity fields are shown when the setting is on
    Given the following config values are set as admin:
        | usesiteidentity | 1 | report_advancedgrading |
    When I am on the "Test assignment 1" "assign activity" page
    And I navigate to "Marking guide breakdown report" in current page administration
    Then I should see "Department"
    And I should see "Physics"
    And I should see "Email address"
    And I should see "student1@example.com"

  Scenario: Site identity fields are hidden without the view user identity capability
    Given the following config values are set as admin:
        | usesiteidentity | 1 | report_advancedgrading |
    And the following "permission overrides" exist:
        | capability                   | permission | role           | contextlevel | reference |
        | moodle/site:viewuseridentity | Prohibit   | editingteacher | Course       | C1        |
    When I am on the "Test assignment 1" "assign activity" page
    And I navigate to "Marking guide breakdown report" in current page administration
    Then I should see "Very good"
    And I should not see "Department"
    And I should not see "Physics"
    And I should not see "student1@example.com"
