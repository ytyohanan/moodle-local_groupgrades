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
 * Backup support for local_groupgrades: stores the course's group grade rules.
 *
 * @package   local_groupgrades
 * @copyright 2026 Talia Yohanan
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Adds the course's rules (and their pool items) to the course backup.
 *
 * Rules are course configuration, not user data, so they are backed up
 * regardless of the "include users" setting.
 */
class backup_local_groupgrades_plugin extends backup_local_plugin {

    /**
     * Defines the structure attached to the <course> element.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        $plugin  = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());

        $rules = new backup_nested_element('rules');
        $rule  = new backup_nested_element('rule', ['id'], [
            'groupid', 'gradeitemid', 'targetitemtype', 'rule_type', 'rule_value', 'timemodified',
        ]);
        $items = new backup_nested_element('items');
        $item  = new backup_nested_element('item', ['id'], ['ruleid', 'gradeitemid']);

        $plugin->add_child($wrapper);
        $wrapper->add_child($rules);
        $rules->add_child($rule);
        $rule->add_child($items);
        $items->add_child($item);

        // The target item type lets restore fall back to the new course total
        // when the gradebook itself is not restored.
        $rule->set_source_sql(
            "SELECT r.id, r.groupid, r.gradeitemid, gi.itemtype AS targetitemtype,
                    r.rule_type, r.rule_value, r.timemodified
               FROM {local_groupgrades} r
          LEFT JOIN {grade_items} gi ON gi.id = r.gradeitemid
              WHERE r.courseid = ?
           ORDER BY r.id",
            [backup::VAR_COURSEID]
        );
        $item->set_source_table('local_groupgrades_items', ['ruleid' => backup::VAR_PARENTID], 'id ASC');

        // Make sure the rule's group is included in the backup.
        $rule->annotate_ids('group', 'groupid');

        return $plugin;
    }
}
