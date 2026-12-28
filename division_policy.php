<?php
defined('MOODLE_INTERNAL') || die();
/** Course-scoped division membership map, independent from all batches. */
function enrol_batches_division_memberships(int $courseid): array {
    global $DB;
    return $DB->get_records_sql(
        'SELECT s.userid, s.divisionid, d.name
           FROM {enrol_batches_divstudent} s
           JOIN {enrol_batches_division} d ON d.id = s.divisionid AND d.courseid = s.courseid
          WHERE s.courseid = :courseid', ['courseid'=>$courseid]);
}
/** Students assigned to another division cannot be selected, even by a forged POST. */
function enrol_batches_division_conflicts(array $selected, array $assignments, int $target): array {
    $conflicts = [];
    foreach ($selected as $uid) {
        if (isset($assignments[$uid]) && (int)$assignments[$uid]->divisionid !== $target) {
            $conflicts[$uid] = $assignments[$uid];
        }
    }
    return $conflicts;
}
/** Render the division list on the main Div / Batch page. */
function enrol_batches_division_list(int $courseid, array $students, moodle_url $base): void {
    global $DB;
    $divisions = $DB->get_records('enrol_batches_division', ['courseid'=>$courseid], 'name ASC');
    $counts = [];
    foreach (enrol_batches_division_memberships($courseid) as $uid=>$assignment) {
        if (isset($students[$uid])) {
            $counts[$assignment->divisionid] = ($counts[$assignment->divisionid] ?? 0) + 1;
        }
    }
    ?>
    <h3 class="batch-section-heading">Divisions</h3>
    <?php if (!$divisions) { ?><div class="batch-empty">There are no divisions yet.</div><?php }
    else { ?><div class="batch-scroll"><table class="batch-table"><thead><tr><th>Division Name</th><th>Students</th><th>Action</th></tr></thead><tbody>
    <?php foreach ($divisions as $division) { ?><tr>
        <td><?=s(enrol_batches_text($division->name))?></td><td><?=$counts[$division->id] ?? 0?></td>
        <td><a class="batch-edit" href="<?=s((new moodle_url($base,['action'=>'edit','division'=>$division->id]))->out(false))?>">Edit</a>
        <a class="batch-delete" href="<?=s((new moodle_url($base,['action'=>'delete','division'=>$division->id]))->out(false))?>" aria-label="<?=s('Delete division '.enrol_batches_text($division->name))?>">Delete</a></td>
    </tr><?php } ?></tbody></table></div><?php }
}
