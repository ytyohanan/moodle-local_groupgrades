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
 * Behaviour of the "Add rule" form.
 *
 * - Shows the pool section only for pool rule types, and the N field only for Top N of M.
 * - Removes the selected target grade item from the pool list, keeping the user's selection.
 *
 * @module     local_groupgrades/rule_form
 * @copyright  2026 Talia Yohanan
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const SELECTORS = {
    RULE_TYPE: '#id_rule_type',
    TARGET: '#id_gradeitemid',
    POOL: '#id_pool_gradeitemids',
    POOL_SECTION: '#local-groupgrades-topn-section',
    TOP_N_ROW: '#fitem_id_top_n_count',
};

const POOL_TYPES = ['top_n_of_m', 'selected_items'];

/**
 * Shows or hides the pool section and the N field for the current rule type.
 */
const syncRuleType = () => {
    const ruleType = document.querySelector(SELECTORS.RULE_TYPE);
    const section = document.querySelector(SELECTORS.POOL_SECTION);
    if (!ruleType || !section) {
        return;
    }
    section.style.display = POOL_TYPES.includes(ruleType.value) ? '' : 'none';

    const topNRow = document.querySelector(SELECTORS.TOP_N_ROW);
    if (topNRow) {
        topNRow.style.display = ruleType.value === 'top_n_of_m' ? '' : 'none';
    }
};

/**
 * Rebuilds the pool list without the currently selected target item.
 *
 * @param {Array<{value: string, text: string}>} allOptions Every grade item, in form order.
 */
const filterPool = (allOptions) => {
    const target = document.querySelector(SELECTORS.TARGET);
    const pool = document.querySelector(SELECTORS.POOL);
    if (!target || !pool) {
        return;
    }

    const selected = new Set(Array.from(pool.selectedOptions, (option) => option.value));
    const options = allOptions
        .filter((option) => option.value !== target.value)
        .map((option) => new Option(option.text, option.value, false, selected.has(option.value)));
    pool.replaceChildren(...options);
};

/**
 * Initialises the form behaviour.
 *
 * The grade item list is read from the pool select rendered by the form, so no data
 * needs to be passed from PHP.
 */
export const init = () => {
    const pool = document.querySelector(SELECTORS.POOL);
    const allOptions = pool ? Array.from(pool.options, (option) => ({value: option.value, text: option.text})) : [];

    const ruleType = document.querySelector(SELECTORS.RULE_TYPE);
    if (ruleType) {
        ruleType.addEventListener('change', syncRuleType);
    }
    const target = document.querySelector(SELECTORS.TARGET);
    if (target) {
        target.addEventListener('change', () => filterPool(allOptions));
    }

    syncRuleType();
    filterPool(allOptions);
};
