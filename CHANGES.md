# Changelog — local_groupgrades

## 1.2.0 (2026-11-30)

### Added
- New rule type **Selected items only**: the group does only the items the teacher picks (e.g. assignments 2, 3 and 6) and the target grade is calculated from those items alone.
  - An ungraded assignment counts as 0 only after the student's personal due date has passed (user/group overrides, relative dates and extensions included) and nothing was submitted (team submission checked for team assignments). Submitted-but-ungraded work, offline assignments and items without a due date are not counted until graded.
- Daily scheduled task *Recalculate group grade rules after assignment due dates*, so the 0 is applied as soon as a due date passes.
- Help text for the **Rule type** field explaining every option in plain language.
- **Backup and restore support** (`backup/moodle2`): rules are included in course backups and course duplication. Groups, the target grade item and pool grade items are remapped on restore; a rule whose group is not restored is skipped, a target that is the course total falls back to the new course total, and identical rules are not duplicated when restoring into an existing course. *Course → Import* does not copy rules (Moodle skips course-level settings on import by default); recreate them in the target course if needed.

### Changed
- **Top N of M** and **Selected items only** now convert each grade to a percentage of its own maximum and respect gradebook weights (Natural, Weighted mean of grades, Simple weighted mean), re-normalised to the counted items. Without usable weights every item counts equally.
- A grade override is written only when the value actually changes (no redundant gradebook history rows).
- The form's JavaScript moved from an inline `<script>` to the AMD module `local_groupgrades/rule_form` (`amd/src/rule_form.js`), loaded with `js_call_amd()`. The grade item list is read from the rendered form instead of being embedded in a script.

### Fixed
- **Scale bug in Top N of M:** the average was written as a raw 0–100 value even when the target item has a different maximum (e.g. a Course Total out of 400 showed 100/400 for a student with 100%). The result is now scaled to the target item's range.

### Upgrade notes
- Upgrading queues a background (adhoc) task that **recalculates all existing rules**, including existing Top N of M rules, on the next cron run, so a group never mixes grades from the old and new formulas.
- **If a rule's target item is not out of 100, the displayed grade will change after the upgrade.** This is the scale fix above: the student's percentage stays the same, only the number shown on the target's scale is corrected. Example: target out of 400, top grades averaging 90% → previously 90, now 360.
- If the target item is out of 100 and the pool items are equally weighted and out of 100, grades do not change.

## 1.1.0

- Initial public release: Factor multiplier, Bonus points and Top N of M rule types.
