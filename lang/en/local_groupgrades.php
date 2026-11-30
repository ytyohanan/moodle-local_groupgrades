<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * English language strings for local_groupgrades.
 *
 * @package   local_groupgrades
 * @copyright 2026 Talia Yohanan
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['actions']              = 'Actions';
$string['addrule']              = 'Add rule';
$string['bonus_points']         = 'Bonus points (add to grade)';
$string['confirmdelete']        = 'Are you sure you want to delete this rule?';
$string['deleterule']           = 'Delete';
$string['factor_multiplier']    = 'Factor multiplier (multiply grade by value)';
$string['gradeitem']            = 'Target grade item';
$string['gradeitem_help']       = 'The grade item whose final grade will be overridden by this rule (e.g. Course Total). For "Top N of M" and "Selected items only" rules, this is where the calculated grade will be written.';
$string['group']                = 'Group';
$string['invalidrulevalue']     = 'Rule value must be a positive number.';
$string['invalidtopn']          = 'N must be a positive integer and cannot exceed the number of selected pool items.';
$string['manage']               = 'Manage group grade rules';
$string['managegroupgrades']    = 'Group grade rules';
$string['missingfields']        = 'Please fill in all required fields.';
$string['norules']              = 'No group grade rules have been defined yet for this course.';
$string['pluginname']           = 'Group grade rules';
$string['pool_gradeitemids']    = 'Pool grade items';
$string['pool_gradeitemids_help'] = 'Use Ctrl (or Command on Mac) to select multiple items, or Shift to select a range.

* For "Top N of M": select all the items the student can choose from (e.g. the 7 assignments).
* For "Selected items only": select only the items this group must do (e.g. assignments 2, 3 and 6).

The plugin recalculates the target grade every time one of these items changes for a student in the group.';
$string['poolitemsdetail']      = 'Top {$a->n} of: {$a->items}';
$string['privacy:metadata:core_grades'] = 'The Group Grade Rules plugin reads student grades from the Moodle grades subsystem and writes adjusted grades back as teacher overrides. It does not store personal data in its own database tables.';
$string['ruleadded']            = 'Rule added successfully.';
$string['ruledeleted']          = 'Rule deleted successfully.';
$string['ruletype']             = 'Rule type';
$string['ruletype_help']        = 'Choose how grades are adjusted for students in the selected group:

* **Factor multiplier** - the grade is multiplied by a number you choose. Example: with 1.2, a grade of 70 becomes 84.
* **Bonus points** - a fixed number of points is added to the grade. Example: with 10, a grade of 70 becomes 80.
* **Top N of M** - you pick several grade items, and only the student\'s best N grades count. Example: from 7 assignments, count only the best 5, whichever they are.
* **Selected items only** - the group does only the items you pick, and the grade is calculated from those items alone. Example: the group does only assignments 2, 3 and 6. An assignment with no grade counts as 0 only after the student\'s own due date has passed and nothing was submitted.

For the last two options, each grade is first converted to a percentage, so items with different maximum grades are compared fairly. If the items have weights in the gradebook, those weights are used; otherwise every item counts equally. The result is written to the target item.

The final grade never goes above the maximum grade of the target item.';
$string['rulevalue']            = 'Rule value';
$string['rulevalue_help']       = 'For Factor multiplier: a multiplier such as 1.5 (multiply grade by 1.5). For Bonus points: points to add (e.g. 10).';
$string['selected_items']       = 'Selected items only (average of the chosen items)';
$string['selecteditemsdetail']  = 'Selected items: {$a}';
$string['task_recalculate_all_rules'] = 'Recalculate all group grade rules';
$string['task_recalculate_overdue']   = 'Recalculate group grade rules after assignment due dates';
$string['top_n_count']          = 'Number of top grades to use (N)';
$string['top_n_count_help']     = 'How many of the highest-scoring pool items should be averaged to produce the final grade. Must be between 1 and the number of selected pool items.';
$string['top_n_of_m']           = 'Top N of M (average the N highest grades from selected items)';
