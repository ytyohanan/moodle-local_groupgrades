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
 * Adhoc task: recalculates every group grade rule (queued on upgrade).
 *
 * @package   local_groupgrades
 * @copyright 2026 Talia Yohanan
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_groupgrades\task;

/**
 * Re-applies all existing rules so every group uses the current calculation.
 */
class recalculate_all_rules extends \core\task\adhoc_task {

    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_recalculate_all_rules', 'local_groupgrades');
    }

    /**
     * Runs the recalculation.
     */
    public function execute(): void {
        global $DB;

        \local_groupgrades\observer::reset_caches();

        $rules = $DB->get_records('local_groupgrades', null, 'id ASC');
        foreach ($rules as $rule) {
            mtrace("local_groupgrades: recalculating rule {$rule->id} ({$rule->rule_type})");
            \local_groupgrades\observer::backfill_rule($rule);
        }
    }
}
