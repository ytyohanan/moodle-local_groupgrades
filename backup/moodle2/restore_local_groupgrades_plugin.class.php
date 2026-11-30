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
 * Restore support for local_groupgrades: recreates the course's group grade rules.
 *
 * @package   local_groupgrades
 * @copyright 2026 Talia Yohanan
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Restores rules attached to the <course> element.
 *
 * Groups are restored before the course structure, so the group is mapped while
 * the XML is processed. Grade items are restored later (activities and gradebook),
 * so rules are collected first and written in after_restore_course(), once every
 * grade item mapping is known. Rules whose group or target item cannot be mapped
 * are skipped, as are pool items that cannot be mapped.
 */
class restore_local_groupgrades_plugin extends restore_local_plugin {

    /** @var stdClass[] Rules collected from the backup, keyed by old rule id. */
    protected $rules = [];

    /**
     * Defines the paths handled under the <course> element.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        return [
            new restore_path_element('local_groupgrades_rule', $this->get_pathfor('/rules/rule')),
            new restore_path_element('local_groupgrades_item', $this->get_pathfor('/rules/rule/items/item')),
        ];
    }

    /**
     * Collects one rule.
     *
     * @param array $data
     */
    public function process_local_groupgrades_rule($data) {
        $data = (object)$data;

        $groupid = $this->get_mappingid('group', $data->groupid);
        if (!$groupid) {
            // Group not part of this restore: the rule cannot apply.
            return;
        }

        $this->rules[(int)$data->id] = (object)[
            'groupid'        => (int)$groupid,
            'oldgradeitemid' => (int)$data->gradeitemid,
            'targetitemtype' => (string)($data->targetitemtype ?? ''),
            'rule_type'      => $data->rule_type,
            'rule_value'     => $data->rule_value,
            'timemodified'   => (int)$data->timemodified,
            'olditems'       => [],
        ];
    }

    /**
     * Collects one pool item of a rule.
     *
     * @param array $data
     */
    public function process_local_groupgrades_item($data) {
        $data   = (object)$data;
        $ruleid = (int)$data->ruleid;
        if (isset($this->rules[$ruleid])) {
            $this->rules[$ruleid]->olditems[] = (int)$data->gradeitemid;
        }
    }

    /**
     * Writes the collected rules once all grade items have been restored.
     */
    public function after_restore_course() {
        global $CFG, $DB;

        require_once($CFG->libdir . '/gradelib.php');

        $courseid = (int)$this->task->get_courseid();

        foreach ($this->rules as $rule) {
            $target = $this->map_grade_item($rule->oldgradeitemid, $rule->targetitemtype, $courseid);
            if (!$target) {
                continue;
            }

            $items = [];
            foreach ($rule->olditems as $olditemid) {
                $newitemid = $this->map_grade_item($olditemid, '', $courseid);
                if ($newitemid && $newitemid !== $target) {
                    $items[$newitemid] = $newitemid;
                }
            }

            $ispool = in_array($rule->rule_type, \local_groupgrades\observer::POOL_TYPES, true);
            if ($ispool && empty($items)) {
                continue;
            }

            // Restoring into an existing course: do not duplicate an identical rule.
            if ($this->rule_exists($courseid, $rule, $target, $items)) {
                continue;
            }

            $newruleid = $DB->insert_record('local_groupgrades', (object)[
                'courseid'     => $courseid,
                'groupid'      => $rule->groupid,
                'gradeitemid'  => $target,
                'rule_type'    => $rule->rule_type,
                'rule_value'   => $rule->rule_value,
                'timemodified' => $rule->timemodified,
            ]);

            foreach ($items as $itemid) {
                $DB->insert_record('local_groupgrades_items', (object)['ruleid' => $newruleid, 'gradeitemid' => $itemid]);
            }
        }
    }

    /**
     * Maps an old grade item id to the restored one.
     *
     * @param int    $olditemid
     * @param string $itemtype  Item type from the backup ('course' enables the course-total fallback).
     * @param int    $courseid  Restored course id.
     * @return int|null
     */
    protected function map_grade_item(int $olditemid, string $itemtype, int $courseid): ?int {
        global $DB;

        $newitemid = (int)$this->get_mappingid('grade_item', $olditemid);
        if ($newitemid && $DB->record_exists('grade_items', ['id' => $newitemid, 'courseid' => $courseid])) {
            return $newitemid;
        }

        if ($itemtype === 'course') {
            $courseitem = \grade_item::fetch_course_item($courseid);
            return $courseitem ? (int)$courseitem->id : null;
        }

        return null;
    }

    /**
     * Whether an identical rule already exists in the course.
     *
     * @param int      $courseid
     * @param stdClass $rule
     * @param int      $target
     * @param int[]    $items
     * @return bool
     */
    protected function rule_exists(int $courseid, stdClass $rule, int $target, array $items): bool {
        global $DB;

        $existing = $DB->get_records('local_groupgrades', [
            'courseid'    => $courseid,
            'groupid'     => $rule->groupid,
            'gradeitemid' => $target,
            'rule_type'   => $rule->rule_type,
        ]);

        $wanted = array_values($items);
        sort($wanted);
        foreach ($existing as $candidate) {
            if (abs((float)$candidate->rule_value - (float)$rule->rule_value) > 0.000001) {
                continue;
            }
            $have = array_map('intval', $DB->get_fieldset_select(
                'local_groupgrades_items', 'gradeitemid', 'ruleid = ?', [$candidate->id]));
            sort($have);
            if ($have === $wanted) {
                return true;
            }
        }

        return false;
    }
}
