<?php
// Rules for additional batch assignments. No database changes are made here.
defined('MOODLE_INTERNAL') || die();

/** Return only new assignments which would place a student in at least two batches. */
function enrol_batches_conflicts(array $selected, array $current, array $otherbatches): array {
    $conflicts = [];
    foreach ($selected as $uid) {
        if (isset($current[$uid]) || count($otherbatches[$uid] ?? []) < 1) {
            continue;
        }
        $names = $otherbatches[$uid];
        ksort($names, SORT_NUMERIC);
        $conflicts[$uid] = $names;
    }
    ksort($conflicts, SORT_NUMERIC);
    return $conflicts;
}

/** Bind confirmation to the course, target, name, selection and exact conflicts. */
function enrol_batches_confirmation(int $courseid, int $groupid, string $name, array $selected, array $conflicts): string {
    sort($selected, SORT_NUMERIC);
    return hash('sha256', serialize([$courseid, $groupid, $name, $selected, $conflicts]));
}

// Legacy group marker used only during upgrade.
function enrol_batches_is_batch($group): bool {
    return $group && preg_match('/^scbatch:[a-f0-9]{32}$/D', (string)$group->idnumber);
}
function enrol_batches_text($value): string {
    return str_replace('&emp;', '&', html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

/** Capture the exact batch details shown in a delete confirmation. */
function enrol_batches_delete_snapshot(int $courseid, $group, array $members, array $students, string $secret): array {
    $assignments = [];
    foreach ($members as $uid => $membership) {
        $assignments[(int)$uid] = true;
    }
    ksort($assignments, SORT_NUMERIC);
    $eligible = array_keys(array_intersect_key($assignments, $students));
    sort($eligible, SORT_NUMERIC);
    return [
        'count' => count($eligible),
        'total' => count($assignments),
        'token' => hash_hmac('sha256', serialize([$courseid, (int)$group->id, 
            (string)$group->name, $assignments, $eligible]), $secret),
    ];
}
