# Group Grade Rules — local_groupgrades

A Moodle local plugin that lets teachers define **group-specific grade adjustment rules**.
Designed for institutions that need to give certain student groups (e.g. IDF reservists / Miluim students) a modified grade automatically, without changing the original submission.

## Features

Four rule types are supported:

| Rule Type | What it does |
|-----------|--------------|
| **Factor Multiplier** | Multiplies the student's grade by a factor (e.g. `1.5` turns 60 into 90) |
| **Bonus Points** | Adds a fixed number of points to the grade (e.g. `+10`) |
| **Top N of M** | Averages the N best grades from a pool of M grade items (whichever they are) and writes the result to a target grade item |
| **Selected items only** | The group does only specific items (e.g. assignments 2, 3 and 6); the target grade is calculated from those items alone |

All adjustments are applied as **teacher overrides** so they are visible in the gradebook and do not silently alter the original grade record.

### How pool rules are calculated (Top N of M, Selected items only)

1. Each grade is converted to a percentage of its own maximum, so `8/10` and `80/100` both count as 80%.
2. Top N of M keeps the N highest percentages; Selected items only keeps them all.
3. **Gradebook weights are respected.** If all counted items are in the same gradebook category and that category's aggregation defines weights, those weights are used, re-normalised to the counted items only:
   - Natural → the item weight (`aggregationcoef2`)
   - Weighted mean of grades → the item weight (`aggregationcoef`)
   - Simple weighted mean → the item's maximum grade

   Otherwise (no weights, items from different categories, extra-credit items) every item counts equally.
4. The weighted percentage is scaled to the target item's range and capped at its maximum.

### Missing grades in "Selected items only"

| Situation | Counted as |
|-----------|-----------|
| Item has a grade | The grade |
| Assignment, the student's due date has not passed | Not counted |
| Assignment, due date passed, submitted but not graded yet | Not counted |
| Assignment, due date passed, nothing submitted (or only an unsent draft) | **0** |
| Assignment without online submission (offline) | Not counted until graded |
| Item without a due date (quiz, manual grade item, …) | Not counted until graded |

The student's personal due date is used: user and group overrides, relative course dates and individual extensions. For team submissions the team's submission is checked. When a late submission is graded, the real grade replaces the 0 automatically. A daily scheduled task (*Recalculate group grade rules after assignment due dates*) makes sure the 0 is applied as soon as a due date passes.

## Requirements

- Moodle 4.4 or later (tested on 4.5)
- PHP 8.1+
- Groups must be configured in the course before rules can be created

## Installation

### Option A — Upload via Moodle admin UI

1. Download the repository as a ZIP file (GitHub → **Code → Download ZIP**).
2. Log in to Moodle as administrator.
3. Go to **Site administration → Plugins → Install plugins**.
4. Upload the ZIP and follow the on-screen steps.
5. Click **Upgrade Moodle database now** when prompted.

### Option B — Manual install (server/SSH)

```bash
# Copy the plugin folder into Moodle's local directory
cp -r local_groupgrades /path/to/moodle/local/

# Visit the Moodle upgrade page to install the DB tables
# https://your-moodle-site/admin/index.php
```

### Option C — Docker (development)

```bash
docker cp local_groupgrades moodle_app:/bitnami/moodle/local/
docker exec -u daemon moodle_app /opt/bitnami/php/bin/php \
    /bitnami/moodle/admin/cli/upgrade.php --non-interactive
```

## Usage

1. Go to any course where you have **Teacher** or **Manager** role.
2. In the course navigation, click **Group Grade Rules**.
3. Click **Add Rule** and fill in:
   - **Group** — the student group to target.
   - **Rule Type** — Factor Multiplier, Bonus Points, Top N of M, or Selected items only.
   - **Target Grade Item** — the gradebook item whose final grade will be overridden.
   - **Rule Value** — the multiplier or bonus points (factor / bonus only).
   - **Pool Grade Items** *(Top N of M and Selected items only)* — hold Ctrl/Cmd to select multiple items.
   - **N** *(Top N of M only)* — how many of the best grades to use.
4. Save. The rule applies immediately to all existing grades and automatically to future grades.

### Example: Miluim bonus

| Field | Value |
|-------|-------|
| Group | Miluim students |
| Rule Type | Bonus Points |
| Target Grade Item | Course Total |
| Rule Value | 10 |

Every time a student in the "Miluim students" group receives a grade on the Course Total, 10 points are added automatically.

### Example: Top 3 of 5 assignments

| Field | Value |
|-------|-------|
| Group | All students |
| Rule Type | Top N of M |
| Pool Grade Items | Assignment 1, Assignment 2, Assignment 3, Assignment 4, Assignment 5 |
| N | 3 |
| Target Grade Item | Final Assignment Grade |

The plugin averages the 3 highest assignment scores and writes the result to "Final Assignment Grade" every time any assignment is graded.

### Example: reservists do only assignments 2, 3 and 6

| Field | Value |
|-------|-------|
| Group | Miluim students |
| Rule Type | Selected items only |
| Pool Grade Items | Assignment 2, Assignment 3, Assignment 6 |
| Target Grade Item | Course Total |

The group's Course Total is calculated from assignments 2, 3 and 6 only, using their gradebook weights.

## Important Notes

- **Overrides are permanent** until cleared manually. Once a grade is overridden by this plugin, Moodle will not recalculate it automatically if the source grade changes later (for Factor Multiplier / Bonus Points rules). Use **Top N of M** rules if you need the result to update dynamically.
- **Top N of M** and **Selected items only** rules always recalculate whenever any pool item changes, so the target stays in sync.
- **Upgrading to 1.2.0** queues a background task that recalculates all existing rules, including existing Top N of M rules, with the new percentage/weight formula (it runs on the next cron). If a rule's target item is **not out of 100**, the displayed grade will change: this fixes a scale bug where the raw 0–100 average was written into the target as-is. The student's percentage does not change. Example: target out of 400, average 90% → previously 90, now 360. See [CHANGES.md](CHANGES.md).
- A student must be a member of the group **at the time of grading** for the rule to apply.
- **Backup, restore and course duplication** keep the rules: groups, the target item and pool items are remapped to the new course. A rule is skipped if its group is not part of the restore (e.g. groups excluded), and a pool item is dropped if it was not restored. When restoring *into an existing course*, Moodle only restores course-level plugin data if **Overwrite course configuration** is enabled.
- **Course import does not copy the rules.** *Course → Import* skips course-level settings (unless the site default *Restore merge: Overwrite course configuration* is enabled by an administrator), so rules stay in the source course. This is intentional: a rule belongs to a specific group, which is usually only relevant to one course run. Recreate the rule in the target course if needed.
- Rules are applied in order; only the first matching rule per grade item is applied (for direct rules).

## File Structure

```
local/groupgrades/
├── amd/
│   ├── src/rule_form.js        # Form behaviour (show/hide fields, sync pool list)
│   └── build/                  # Built by `grunt amd`
├── backup/moodle2/
│   ├── backup_local_groupgrades_plugin.class.php   # Backs up the course's rules
│   └── restore_local_groupgrades_plugin.class.php  # Restores and remaps them
├── classes/
│   ├── form/
│   │   └── rule_form.php       # Moodle form for adding rules
│   ├── privacy/
│   │   └── provider.php        # Privacy API implementation
│   ├── task/
│   │   ├── recalculate_all_rules.php  # Adhoc task queued on upgrade
│   │   └── recalculate_overdue.php    # Daily task: apply 0 after due dates
│   └── observer.php            # Core logic: handles grade events and applies rules
├── db/
│   ├── events.php              # Registers the user_graded event observer
│   ├── install.xml             # Database schema (2 tables)
│   ├── tasks.php               # Scheduled task definition
│   └── upgrade.php             # DB upgrade steps
├── lang/
│   └── en/local_groupgrades.php  # English strings
├── lib.php                     # Navigation hook (adds link in course menu)
├── manage.php                  # Teacher management page (list + add + delete rules)
├── version.php                 # Plugin version metadata
├── CHANGES.md                  # Changelog
└── README.md
```

## Database Tables

| Table | Purpose |
|-------|---------|
| `local_groupgrades` | One row per rule (group, grade item, rule type, value) |
| `local_groupgrades_items` | Pool grade items for Top N of M and Selected items only rules (many rows per rule) |

## Bug Reports

Please open an issue on the [GitHub Issues](https://github.com/ytyohanan/moodle-local_groupgrades/issues) page.
Include your Moodle version, PHP version, and a description of the steps to reproduce the problem.

## License

This plugin is licensed under the [GNU General Public License v3 or later](https://www.gnu.org/licenses/gpl-3.0.html).
