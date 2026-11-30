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
 * Event observer: applies group-specific grade rules when a user's grade changes.
 *
 * ## Supported rule types
 *
 * factor_multiplier / bonus_points ("direct" rules)
 * ─────────────────────────────────────────────────
 * The watched grade item IS the item to override.
 * When that item changes for a student in the matching group, we compute the
 * adjusted value and write it as a teacher override.
 *
 * top_n_of_m / selected_items ("pool" rules)
 * ──────────────────────────────────────────
 * The teacher defines a pool of grade items (stored in local_groupgrades_items)
 * and a target grade item (local_groupgrades.gradeitemid) where the result is written.
 * When ANY pool item changes for a student in the group we:
 *   1. Convert every counted pool grade to a fraction of its own range (0..1).
 *   2. top_n_of_m: keep only the N best fractions. selected_items: keep them all.
 *   3. Average them using the gradebook weights of the items (re-normalised to the
 *      chosen items) or, when no usable weights exist, with equal weights.
 *   4. Scale to the target item's range, clamp, and write as an override.
 *
 * For selected_items, an ungraded assignment counts as 0 once the student's personal
 * due date (overrides and extensions included) has passed and nothing was submitted.
 *
 * ## Infinite-loop prevention
 *
 * write_override() sets self::$processing = true before calling $gradegrade->update(),
 * which fires user_graded again. The re-entrancy guard at the top of user_graded()
 * returns immediately when the flag is true, breaking the cycle.
 *
 * @package   local_groupgrades
 * @copyright 2026 Talia Yohanan
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_groupgrades;

/**
 * Observes grade events and applies configured group grade rules.
 */
class observer {

    /** Rule types whose result is computed from a pool of grade items. */
    public const POOL_TYPES = ['top_n_of_m', 'selected_items'];

    /** All supported rule types. */
    public const RULE_TYPES = ['factor_multiplier', 'bonus_points', 'top_n_of_m', 'selected_items'];

    /**
     * Re-entrancy guard. True while we are writing our own grade override.
     *
     * @var bool
     */
    protected static bool $processing = false;

    /**
     * Cache of assign objects keyed by assign instance id (false = unavailable).
     *
     * @var array
     */
    protected static array $assigncache = [];

    // Public event handler.

    /**
     * Handles the \core\event\user_graded event.
     *
     * @param \core\event\user_graded $event
     * @return void
     */
    public static function user_graded(\core\event\user_graded $event): void {
        if (self::$processing) {
            return;
        }

        $gradeitemid = $event->other['itemid'] ?? null;
        $userid      = $event->relateduserid;
        $courseid    = $event->courseid;

        if (!$gradeitemid || !$userid || !$courseid) {
            return;
        }

        // Resolve user's group membership once; used by both phases.
        $usergroups   = groups_get_user_groups($courseid, $userid);
        $usergroupids = !empty($usergroups[0]) ? array_map('intval', array_values($usergroups[0])) : [];

        if (empty($usergroupids)) {
            return;
        }

        self::handle_direct_rules((int)$gradeitemid, (int)$userid, (int)$courseid, $usergroupids);
        self::handle_pool_rules((int)$gradeitemid, (int)$userid, (int)$courseid, $usergroupids);
    }

    // Backfill: apply a rule to all existing grades.

    /**
     * Applies a rule immediately to every group member.
     *
     * Called from manage.php right after a rule is saved, and from the
     * recalculation tasks. Pool rules always (re)write the target item, even if it
     * is already overridden; direct rules skip overridden grades so the factor or
     * bonus is never applied twice.
     *
     * @param \stdClass $rule  Row from local_groupgrades (all fields populated).
     */
    public static function backfill_rule(\stdClass $rule): void {
        global $CFG;

        require_once($CFG->libdir . '/gradelib.php');

        $members = groups_get_members((int)$rule->groupid, 'u.id');
        if (empty($members)) {
            return;
        }

        if (in_array($rule->rule_type, self::POOL_TYPES, true)) {
            foreach ($members as $member) {
                self::apply_pool_rule($rule, (int)$member->id);
            }
            return;
        }

        // Factor_multiplier / bonus_points.
        $gradeitem = \grade_item::fetch(['id' => (int)$rule->gradeitemid]);
        if (!$gradeitem) {
            return;
        }

        foreach ($members as $member) {
            $userid     = (int)$member->id;
            $gradegrade = \grade_grade::fetch(['itemid' => (int)$rule->gradeitemid, 'userid' => $userid]);

            if (!$gradegrade || $gradegrade->finalgrade === null || $gradegrade->is_overridden()) {
                continue;
            }

            $raw      = (float)$gradegrade->finalgrade;
            $adjusted = ($rule->rule_type === 'factor_multiplier')
                ? $raw * (float)$rule->rule_value
                : $raw + (float)$rule->rule_value;
            $adjusted = max((float)$gradeitem->grademin, min((float)$gradeitem->grademax, $adjusted));

            self::write_override($gradegrade, $adjusted);
        }
    }

    /**
     * Clears per-request caches (used by long-running tasks).
     */
    public static function reset_caches(): void {
        self::$assigncache = [];
    }

    // Direct rules (factor_multiplier / bonus_points).

    /**
     * Applies factor_multiplier or bonus_points rules where the changed grade
     * item IS the item to override.
     *
     * @param int   $gradeitemid
     * @param int   $userid
     * @param int   $courseid
     * @param array $usergroupids
     */
    protected static function handle_direct_rules(
        int $gradeitemid,
        int $userid,
        int $courseid,
        array $usergroupids
    ): void {
        global $CFG, $DB;

        [$notinsql, $notinparams] = $DB->get_in_or_equal(self::POOL_TYPES, SQL_PARAMS_NAMED, 'pt', false);
        $rules = $DB->get_records_select(
            'local_groupgrades',
            "courseid = :courseid AND gradeitemid = :gradeitemid AND rule_type $notinsql",
            ['courseid' => $courseid, 'gradeitemid' => $gradeitemid] + $notinparams
        );

        if (empty($rules)) {
            return;
        }

        // Find the first rule whose group the user belongs to.
        $matchingrule = null;
        foreach ($rules as $rule) {
            if (in_array((int)$rule->groupid, $usergroupids, true)) {
                $matchingrule = $rule;
                break;
            }
        }

        if ($matchingrule === null) {
            return;
        }

        require_once($CFG->libdir . '/gradelib.php');

        $gradeitem  = \grade_item::fetch(['id' => $gradeitemid]);
        $gradegrade = \grade_grade::fetch(['itemid' => $gradeitemid, 'userid' => $userid]);

        if (!$gradeitem || !$gradegrade || $gradegrade->finalgrade === null) {
            return;
        }

        // Skip if already overridden — avoids double-applying factor and
        // respects manual teacher overrides.
        if ($gradegrade->is_overridden()) {
            return;
        }

        $rawgrade = (float)$gradegrade->finalgrade;
        $adjusted = ($matchingrule->rule_type === 'factor_multiplier')
            ? $rawgrade * (float)$matchingrule->rule_value
            : $rawgrade + (float)$matchingrule->rule_value;

        $adjusted = max((float)$gradeitem->grademin, min((float)$gradeitem->grademax, $adjusted));

        self::write_override($gradegrade, $adjusted);
    }

    // Pool rules (top_n_of_m / selected_items).

    /**
     * Handles pool rules where the changed item is one of the pool items.
     * The result is written to the rule's target grade item (gradeitemid).
     *
     * @param int   $gradeitemid
     * @param int   $userid
     * @param int   $courseid
     * @param array $usergroupids
     */
    protected static function handle_pool_rules(
        int $gradeitemid,
        int $userid,
        int $courseid,
        array $usergroupids
    ): void {
        global $CFG, $DB;

        [$insql, $inparams] = $DB->get_in_or_equal(self::POOL_TYPES, SQL_PARAMS_NAMED, 'pt');
        $sql = "SELECT r.*
                  FROM {local_groupgrades} r
                  JOIN {local_groupgrades_items} ri ON ri.ruleid = r.id
                 WHERE ri.gradeitemid = :gradeitemid
                   AND r.courseid    = :courseid
                   AND r.rule_type   $insql
              ORDER BY r.id ASC";

        $rules = $DB->get_records_sql($sql, ['gradeitemid' => $gradeitemid, 'courseid' => $courseid] + $inparams);

        if (empty($rules)) {
            return;
        }

        require_once($CFG->libdir . '/gradelib.php');

        foreach ($rules as $rule) {
            if (!in_array((int)$rule->groupid, $usergroupids, true)) {
                continue;
            }

            self::apply_pool_rule($rule, $userid);
            // Apply only the first matching rule per group.
            break;
        }
    }

    /**
     * Calculates and writes the pool-based grade for a single rule and student.
     *
     * @param \stdClass $rule   Row from local_groupgrades (rule_type in POOL_TYPES).
     * @param int       $userid The student to recalculate for.
     */
    protected static function apply_pool_rule(\stdClass $rule, int $userid): void {
        global $DB;

        $poolids = $DB->get_fieldset_select(
            'local_groupgrades_items',
            'gradeitemid',
            'ruleid = :ruleid',
            ['ruleid' => $rule->id]
        );

        if (empty($poolids)) {
            return;
        }

        // Collect the counted items with their grade as a fraction (0..1) of their range.
        $entries = [];
        foreach ($poolids as $poolid) {
            $item = \grade_item::fetch(['id' => (int)$poolid]);
            if (!$item) {
                continue;
            }
            $range = (float)$item->grademax - (float)$item->grademin;
            if ($range <= 0) {
                continue;
            }

            $grade = \grade_grade::fetch(['itemid' => (int)$item->id, 'userid' => $userid]);
            if ($grade && $grade->is_excluded()) {
                continue;
            }

            if ($grade && $grade->finalgrade !== null) {
                $fraction = ((float)$grade->finalgrade - (float)$item->grademin) / $range;
            } else if ($rule->rule_type === 'selected_items' && self::counts_as_zero($item, $userid)) {
                $fraction = 0.0;
            } else {
                continue;
            }

            $entries[] = ['item' => $item, 'fraction' => max(0.0, min(1.0, $fraction))];
        }

        if (empty($entries)) {
            return;
        }

        if ($rule->rule_type === 'top_n_of_m') {
            $n = max(1, (int)$rule->rule_value);
            usort($entries, fn($a, $b) => $b['fraction'] <=> $a['fraction']);
            $entries = array_slice($entries, 0, $n);
        }

        $weights = self::get_item_weights(array_column($entries, 'item'));
        $sum     = 0.0;
        $wsum    = 0.0;
        foreach ($entries as $i => $entry) {
            $w     = $weights === null ? 1.0 : $weights[$i];
            $sum  += $w * $entry['fraction'];
            $wsum += $w;
        }
        if ($wsum <= 0) {
            return;
        }
        $fraction = $sum / $wsum;

        $targetitem = \grade_item::fetch(['id' => (int)$rule->gradeitemid]);
        if (!$targetitem) {
            return;
        }

        $min      = (float)$targetitem->grademin;
        $max      = (float)$targetitem->grademax;
        $adjusted = max($min, min($max, $min + $fraction * ($max - $min)));

        // Fetch or create the target grade_grade record.
        $targetgrade = \grade_grade::fetch(['itemid' => (int)$rule->gradeitemid, 'userid' => $userid]);
        if (!$targetgrade) {
            $targetgrade         = new \grade_grade();
            $targetgrade->itemid = (int)$rule->gradeitemid;
            $targetgrade->userid = $userid;
            $targetgrade->insert('local_groupgrades');
        }

        // Always recalculate — even if the target is already overridden (by us).
        self::write_override($targetgrade, $adjusted);
    }

    /**
     * Returns the gradebook weights of the given items, or null when equal weights
     * should be used instead.
     *
     * Weights are used only when all items share the same parent category and that
     * category's aggregation method defines per-item weights. They are returned
     * un-normalised; the caller divides by their sum, so they become relative to
     * the chosen items only.
     *
     * @param \grade_item[] $items List (0-indexed) of grade items.
     * @return float[]|null Weights in the same order as $items, or null.
     */
    protected static function get_item_weights(array $items): ?array {
        global $CFG;

        require_once($CFG->libdir . '/gradelib.php');

        if (empty($items)) {
            return null;
        }

        $parentids = [];
        foreach ($items as $item) {
            $parentids[] = self::get_weight_parent_id($item);
        }
        $parentids = array_unique($parentids);
        if (count($parentids) !== 1 || empty($parentids[0])) {
            return null;
        }

        $category = \grade_category::fetch(['id' => (int)$parentids[0]]);
        if (!$category) {
            return null;
        }

        $weights = [];
        foreach ($items as $item) {
            switch ((int)$category->aggregation) {
                case GRADE_AGGREGATE_SUM:
                    // Natural: aggregationcoef > 0 marks extra credit; weight is aggregationcoef2.
                    if ((float)$item->aggregationcoef > 0) {
                        return null;
                    }
                    $w = (float)$item->aggregationcoef2;
                    break;
                case GRADE_AGGREGATE_WEIGHTED_MEAN:
                    $w = (float)$item->aggregationcoef;
                    break;
                case GRADE_AGGREGATE_WEIGHTED_MEAN2:
                    // Simple weighted mean: weight is the item's range; coef marks extra credit.
                    if ((float)$item->aggregationcoef > 0) {
                        return null;
                    }
                    $w = (float)$item->grademax - (float)$item->grademin;
                    break;
                default:
                    // Mean, median, min, max, mode, mean with extra credits: no weights.
                    return null;
            }
            if ($w <= 0) {
                return null;
            }
            $weights[] = $w;
        }

        return $weights;
    }

    /**
     * Returns the id of the category whose aggregation decides the item's weight.
     *
     * @param \grade_item $item
     * @return int|null
     */
    protected static function get_weight_parent_id(\grade_item $item): ?int {
        if ($item->is_course_item()) {
            return null;
        }
        if ($item->is_category_item()) {
            $own = $item->get_item_category();
            return ($own && !empty($own->parent)) ? (int)$own->parent : null;
        }
        return !empty($item->categoryid) ? (int)$item->categoryid : null;
    }

    // Due-date handling for selected_items.

    /**
     * Whether an ungraded item counts as 0 for this student.
     *
     * True only for an assignment that accepts online submissions, whose personal
     * due date (overrides and extensions included) has passed, and for which the
     * student (or their team) has not submitted anything.
     *
     * @param \grade_item $item
     * @param int         $userid
     * @return bool
     */
    protected static function counts_as_zero(\grade_item $item, int $userid): bool {
        if ($item->itemtype !== 'mod' || $item->itemmodule !== 'assign' || (int)$item->itemnumber !== 0) {
            return false;
        }

        $assign = self::get_assign((int)$item->iteminstance, (int)$item->courseid);
        if (!$assign) {
            return false;
        }

        // Offline assignments behave like items without a due date.
        if (!$assign->is_any_submission_plugin_enabled()) {
            return false;
        }

        $duedate = self::get_effective_duedate($assign, $userid);
        if ($duedate <= 0 || $duedate > time()) {
            return false;
        }

        $instance   = $assign->get_instance($userid);
        $submission = !empty($instance->teamsubmission)
            ? $assign->get_group_submission($userid, 0, false)
            : $assign->get_user_submission($userid, false);

        if ($submission && $submission->status === ASSIGN_SUBMISSION_STATUS_SUBMITTED) {
            return false;
        }

        return true;
    }

    /**
     * Returns the student's personal due date for an assignment, taking user and
     * group overrides, relative course dates and individual extensions into account.
     *
     * @param \assign $assign
     * @param int     $userid
     * @return int Unix timestamp, or 0 when there is no due date.
     */
    protected static function get_effective_duedate(\assign $assign, int $userid): int {
        $assign->update_effective_access($userid);
        $duedate = (int)$assign->get_instance($userid)->duedate;

        if ($duedate <= 0) {
            return 0;
        }

        $flags = $assign->get_user_flags($userid, false);
        if ($flags && (int)$flags->extensionduedate > $duedate) {
            $duedate = (int)$flags->extensionduedate;
        }

        return $duedate;
    }

    /**
     * Loads (and caches) the assign object for an assignment instance.
     *
     * @param int $instanceid
     * @param int $courseid
     * @return \assign|null
     */
    protected static function get_assign(int $instanceid, int $courseid): ?\assign {
        global $CFG;

        if (!array_key_exists($instanceid, self::$assigncache)) {
            require_once($CFG->dirroot . '/mod/assign/locallib.php');
            try {
                [$course, $cm] = get_course_and_cm_from_instance($instanceid, 'assign', $courseid);
                self::$assigncache[$instanceid] = new \assign(\context_module::instance($cm->id), $cm, $course);
            } catch (\Throwable $e) {
                self::$assigncache[$instanceid] = false;
            }
        }

        return self::$assigncache[$instanceid] ?: null;
    }

    // Shared helper.

    /**
     * Writes an overridden finalgrade and sets overridden = time(), unless the
     * grade is already overridden with the same value (avoids needless history rows).
     *
     * Wrapped in the re-entrancy guard so the resulting user_graded event
     * is silently ignored.
     *
     * @param \grade_grade $gradegrade The record to update.
     * @param float        $value      The adjusted grade to write.
     */
    protected static function write_override(\grade_grade $gradegrade, float $value): void {
        if ($gradegrade->is_overridden() && $gradegrade->finalgrade !== null
                && abs((float)$gradegrade->finalgrade - $value) < 0.000005) {
            return;
        }

        self::$processing = true;
        try {
            $gradegrade->finalgrade = $value;
            $gradegrade->overridden = time();
            $gradegrade->update('local_groupgrades');
        } finally {
            self::$processing = false;
        }
    }
}
