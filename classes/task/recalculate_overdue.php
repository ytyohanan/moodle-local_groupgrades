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
 * Scheduled task: recalculates "selected items" rules after an assignment due date passes.
 *
 * @package   local_groupgrades
 * @copyright 2026 Talia Yohanan
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_groupgrades\task;

/**
 * Daily task: when an assignment's due date (general, override or extension) has
 * passed since the last run, recalculate the selected_items rules that include it,
 * so a missing submission is counted as 0 on time.
 */
class recalculate_overdue extends \core\task\scheduled_task {

    /** Safety margin added before the last run time (seconds). */
    protected const MARGIN = DAYSECS;

    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_recalculate_overdue', 'local_groupgrades');
    }

    /**
     * Runs the recalculation.
     */
    public function execute(): void {
        global $DB;

        $now     = time();
        $lastrun = (int)$this->get_last_run_time();
        $since   = $lastrun > 0 ? $lastrun - self::MARGIN : 0;

        // Rules with an assignment whose general, overridden or extended due date
        // fell inside (since, now]. Courses using relative dates are always included,
        // because their due dates differ per student.
        $sql = "SELECT DISTINCT r.id
                  FROM {local_groupgrades} r
                  JOIN {course} c ON c.id = r.courseid
                  JOIN {local_groupgrades_items} ri ON ri.ruleid = r.id
                  JOIN {grade_items} gi ON gi.id = ri.gradeitemid
                       AND gi.itemtype = 'mod' AND gi.itemmodule = 'assign'
                  JOIN {assign} a ON a.id = gi.iteminstance
             LEFT JOIN {assign_overrides} ao ON ao.assignid = a.id
             LEFT JOIN {assign_user_flags} uf ON uf.assignment = a.id
                 WHERE r.rule_type = :ruletype
                   AND (c.relativedatesmode = 1
                        OR (a.duedate > :s1 AND a.duedate <= :n1)
                        OR (ao.duedate > :s2 AND ao.duedate <= :n2)
                        OR (uf.extensionduedate > :s3 AND uf.extensionduedate <= :n3))";

        $ruleids = $DB->get_fieldset_sql($sql, [
            'ruletype' => 'selected_items',
            's1' => $since, 'n1' => $now,
            's2' => $since, 'n2' => $now,
            's3' => $since, 'n3' => $now,
        ]);

        \local_groupgrades\observer::reset_caches();

        foreach ($ruleids as $ruleid) {
            $rule = $DB->get_record('local_groupgrades', ['id' => $ruleid]);
            if ($rule) {
                mtrace("local_groupgrades: recalculating rule {$rule->id}");
                \local_groupgrades\observer::backfill_rule($rule);
            }
        }
    }
}
