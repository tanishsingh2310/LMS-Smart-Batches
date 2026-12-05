<?php
require_once(__DIR__.'/../../config.php');
require_once($CFG->libdir.'/enrollib.php');
require_once(__DIR__.'/batch_policy.php');
$id = required_param('id', PARAM_INT);
$course = get_course($id);
require_login($course);
$context = context_course::instance($id);
require_capability('enrol/batches:manage', $context);
require_capability('moodle/course:viewparticipants', $context);
if ($id == SITEID || !enrol_is_enabled('batches')) { throw new moodle_exception('nopermissions','error','','Batches'); }
$base = new moodle_url('/enrol/batches/index.php', ['id'=>$id]);
$action = optional_param('action', '', PARAM_ALPHA);
$gid = optional_param('batch', 0, PARAM_INT);
$group = $gid ? $DB->get_record('enrol_batches_batch', ['id'=>$gid, 'courseid'=>$id]) : null;
if ($gid && !$group) { throw new invalid_parameter_exception('Invalid batch'); }
if (!in_array($action, ['', 'create', 'edit', 'save', 'delete', 'confirmdelete'], true) || (in_array($action, ['edit', 'delete', 'confirmdelete'], true) && !$group) || ($action === 'create' && $gid)) {
    throw new invalid_parameter_exception('Invalid action');
}
// Active course enrolments only; accept the configured institutional student role
// when assigned at system level or inherited in the course context.
function enrol_batches_students($context): array {
    global $DB;
    $users = get_enrolled_users($context, '', 0, 'u.*', 'u.id ASC', 0, 0, true);
    $role = $DB->get_record('role', ['shortname'=>'students']);
    if (!$role) { return []; }
    $contexts = array_merge([$context->id], array_map(static function($c) { return $c->id; }, $context->get_parent_contexts()));
    // Filter role assignments in this course's context chain in one query.
    list($insql, $params) = $DB->get_in_or_equal($contexts, SQL_PARAMS_NAMED, 'ctx');
    $params['roleid'] = $role->id;
    $assigned = $DB->get_records_sql('SELECT DISTINCT userid FROM {role_assignments} WHERE roleid = :roleid AND contextid '.$insql, $params);
    return array_filter($users, static function($u) use ($assigned) {
        return isset($assigned[$u->id]) && !$u->deleted && !$u->suspended && !isguestuser($u) && !is_siteadmin($u->id);
    });
}
// All displayed counts refer to currently eligible students, not other users.
$students = enrol_batches_students($context);
$confirmation = '';
$conflicts = [];

// Read batches in this course, excluding the batch being edited.
function enrol_batches_other_batches(int $courseid, int $target): array {
    global $DB;
    $result = [];
    $records = $DB->get_recordset_sql(
        'SELECT gm.id, gm.userid, g.id AS batchid, g.name
           FROM {enrol_batches_student} gm JOIN {enrol_batches_batch} g ON g.id = gm.batchid
          WHERE g.courseid = :courseid AND g.id <> :target',
        ['courseid' => $courseid, 'target' => $target]);
    try {
        foreach ($records as $r) {
            $result[$r->userid][$r->batchid] = enrol_batches_text($r->name);
        }
    } finally {
        $records->close();
    }
    return $result;
}
$error = '';
$name = $group ? enrol_batches_text($group->name) : '';
$members = $group ? $DB->get_records('enrol_batches_student', ['batchid'=>$gid], '', 'userid') : [];
$selected = array_map('intval', array_values(array_intersect(array_keys($members), array_keys($students))));
// The delete preview is read-only. The actual deletion requires a separate POST.
if ($action === 'confirmdelete') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { throw new invalid_parameter_exception('POST required'); }
    require_sesskey();
    $submitted = required_param('confirmtoken', PARAM_ALPHANUM);
    $action = 'delete';
    $lock = \core\lock\lock_config::get_lock_factory('enrol_batches')->get_lock('course:'.$id, 10);
    if (!$lock) { $error = 'Another batch update is in progress. Please try again.'; }
    else {
        $deleted = false;
        try {
            // Re-read the batch and student count while holding the same lock used by save.
            $group = $DB->get_record('enrol_batches_batch', ['id'=>$gid, 'courseid'=>$id], '*', MUST_EXIST);
            if (!$group) { throw new \RuntimeException('Invalid batch.'); }
            $students = enrol_batches_students($context);
            $members = $DB->get_records('enrol_batches_student', ['batchid'=>$gid], '', 'userid');
            $snapshot = enrol_batches_delete_snapshot($id, $group, $members, $students, sesskey());
            if (!hash_equals($snapshot['token'], $submitted)) {
                $error = 'The batch name or student assignments have changed. Review the updated details and confirm again.';
            } else {
                $tx = $DB->start_delegated_transaction();
                try {
                    $DB->delete_records('enrol_batches_student', ['batchid'=>$gid]);
                    $DB->delete_records('enrol_batches_batch', ['id'=>$gid, 'courseid'=>$id]);
                    $tx->allow_commit();
                    $deleted = true;
                } catch (\Throwable $e) { $tx->rollback($e); }
            }
        } catch (\Throwable $e) { $error = 'Unable to delete the batch. Please return to Batches and try again.'; }
        finally { $lock->release(); }
        if ($deleted) { redirect($base, 'Batch deleted successfully.', null, \core\output\notification::NOTIFY_SUCCESS); }
    }
    // A concurrent removal must not leave a usable confirmation form.
    $group = $DB->get_record('enrol_batches_batch', ['id'=>$gid, 'courseid'=>$id]);
    if (!$group) { $action = ''; }
    else {
        $students = enrol_batches_students($context);
        $members = $DB->get_records('enrol_batches_student', ['batchid'=>$gid], '', 'userid');
    }
}
if ($action === 'save') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { throw new invalid_parameter_exception('POST required'); }
    require_sesskey();
    $name = trim(required_param('name', PARAM_TEXT));
    $selected = array_values(array_unique(array_map('intval', optional_param_array('students', [], PARAM_INT))));
    $submittedconfirmation = optional_param('confirmoverlap', '', PARAM_ALPHANUM);
    if ($name === '' || core_text::strlen($name) > 254) { $error = 'Enter a batch name of 1–254 characters.'; }
    else if (array_diff($selected, array_keys($students))) { $error = 'Some selected students are no longer eligible. Review the selection.'; }
    if (!$error) {
        $lock = \core\lock\lock_config::get_lock_factory('enrol_batches')->get_lock('course:'.$id, 10);
        if (!$lock) { $error = 'Another batch update is in progress. Please try again.'; }
        else {
            try {
                // Reload membership and eligibility after taking the lock.
                $students = enrol_batches_students($context);
                if (array_diff($selected, array_keys($students))) { throw new \RuntimeException('Student eligibility changed.'); }
                if ($gid) {
                    $group = $DB->get_record('enrol_batches_batch', ['id'=>$gid,'courseid'=>$id], '*', MUST_EXIST);
                    if (!$group) { throw new \RuntimeException('Invalid batch.'); }
                    $members = $DB->get_records('enrol_batches_student',['batchid'=>$gid],'','userid');
                }
                $duplicate = false;
                foreach ($DB->get_records('enrol_batches_batch', ['courseid'=>$id], '', 'id,name') as $other) {
                    if ((int)$other->id !== $gid && core_text::strtolower(enrol_batches_text($other->name)) === core_text::strtolower($name)) { $duplicate = true; break; }
                }
                if ($duplicate) { $error = 'A batch with this name already exists in this course.'; }
                else {
                    $conflicts = enrol_batches_conflicts($selected, $members, enrol_batches_other_batches($id, $gid));
                    if ($conflicts) {
                        $confirmation = enrol_batches_confirmation($id, $gid, $name, $selected, $conflicts);
                    }
                    // Do not write any batch or student changes until the exact conflicts are confirmed.
                    if (!$conflicts || hash_equals($confirmation, $submittedconfirmation)) {
                        $confirmation = '';
                        $conflicts = [];
                        $tx = $DB->start_delegated_transaction();
                        try {
                            if ($gid) {
                                $group->name = $name;
                                $group->timemodified = time();
                                $DB->update_record('enrol_batches_batch', $group);
                                $target = $gid;
                            } else {
                                $target = $DB->insert_record('enrol_batches_batch', (object)['courseid'=>$id,'name'=>$name,'timecreated'=>time(),'timemodified'=>time()]);
                                if (!$target) { throw new \RuntimeException('Could not create batch.'); }
                            }
                            foreach ($members as $uid=>$membership) {
                                if (!in_array((int)$uid, $selected, true)) {
                                    $DB->delete_records('enrol_batches_student', ['batchid'=>$target,'userid'=>$uid]);
                                }
                            }
                            foreach ($selected as $uid) {
                                if (!isset($members[$uid])) { $DB->insert_record('enrol_batches_student', (object)['batchid'=>$target,'userid'=>$uid]); }
                            }
                            $tx->allow_commit();
                        } catch (\Throwable $e) { $tx->rollback($e); }
                    }
                }
            } catch (\Throwable $e) { $error = 'Unable to save the batch. No changes should have been committed. Please review the selection and try again.'; }
            finally { $lock->release(); }
            if (!$error && !$confirmation) { redirect($base, 'Batch saved successfully.', null, \core\output\notification::NOTIFY_SUCCESS); }
        }
    }
    $action = $gid ? 'edit' : 'create';
}
$PAGE->set_url($base);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title('Batches');
$PAGE->set_heading($course->fullname);
$PAGE->navbar->add('Batches', $base);
$PAGE->requires->js(new moodle_url('/enrol/batches/manage.js'));
echo $OUTPUT->header();
?>
<div class="batch-panel">
<div class="batch-top"><h2><?= $action === 'edit' ? 'Edit batch' : ($action === 'create' ? 'Create batch' : ($action === 'delete' ? 'Delete batch' : 'Batches')) ?></h2>
<?php if ($action === '') { ?><a class="batch-primary" href="<?=s((new moodle_url($base,['action'=>'create']))->out(false))?>">+ Create batch</a><?php } ?></div>
<?php if ($error) { ?><div class="batch-error" role="alert"><?=s($error)?></div><?php } ?>
<?php if ($action === '') {
    $groups = $DB->get_records('enrol_batches_batch', ['courseid'=>$id], 'name ASC');
    if (!$groups) { ?><div class="batch-empty">There are no batches yet.</div><?php }
    else { ?><div class="batch-scroll"><table class="batch-table"><thead><tr><th>Batch Name</th><th>Students</th><th>Action</th></tr></thead><tbody>
    <?php foreach ($groups as $g) { ?><tr><td><?=s(enrol_batches_text($g->name))?></td><td><?=count(array_intersect_key($students, $DB->get_records('enrol_batches_student',['batchid'=>$g->id],'','userid')))?></td><td><a class="batch-edit" href="<?=s((new moodle_url($base,['action'=>'edit','batch'=>$g->id]))->out(false))?>">Edit</a> <a class="batch-delete" href="<?=s((new moodle_url($base,['action'=>'delete','batch'=>$g->id]))->out(false))?>" aria-label="<?=s('Delete batch '.enrol_batches_text($g->name))?>">Delete</a></td></tr><?php } ?></tbody></table></div><?php } ?>
    <div class="batch-actions"><a class="batch-secondary" href="<?=s((new moodle_url('/user/index.php',['id'=>$id]))->out(false))?>">Back to Participants</a></div>
<?php } else if ($action === 'delete') {
    $snapshot = enrol_batches_delete_snapshot($id, $group, $members, $students, sesskey());
    ?>
    <section class="batch-delete-warning" aria-labelledby="batch-delete-title">
        <h3 id="batch-delete-title">Confirm batch deletion</h3>
        <p>Are you sure you want to delete <strong><?=s(enrol_batches_text($group->name))?></strong>?</p>
        <dl class="batch-delete-details"><dt>Batch Name</dt><dd><?=s(enrol_batches_text($group->name))?></dd><dt>Students</dt><dd><?=$snapshot['count']?></dd></dl>
        <p>This will permanently delete the batch and remove its student assignments. Students will remain enrolled in the course and in their other batches.</p>
        <?php if ($snapshot['total'] !== $snapshot['count']) { ?><p>There are also <?=$snapshot['total'] - $snapshot['count']?> assignments that are not currently eligible active students. These will be removed as well.</p><?php } ?>
    </section>
    <form method="post" action="<?=s($base->out(false))?>">
        <input type="hidden" name="id" value="<?=$id?>">
        <input type="hidden" name="action" value="confirmdelete">
        <input type="hidden" name="batch" value="<?=$gid?>">
        <input type="hidden" name="sesskey" value="<?=s(sesskey())?>">
        <input type="hidden" name="confirmtoken" value="<?=s($snapshot['token'])?>">
        <div class="batch-actions"><a class="batch-cancel-delete" href="<?=s($base->out(false))?>">Cancel</a>
        <button type="submit" class="batch-delete">Delete batch</button></div>
    </form>
<?php } else {
    uasort($students, static function($a,$b){ return strnatcasecmp(fullname($a),fullname($b)); });
    $ineligible = array_diff(array_keys($members),array_keys($students));
    ?>
    <form method="post" action="<?=s($base->out(false))?>" id="batch-form">
        <input type="hidden" name="sesskey" value="<?=s(sesskey())?>"><input type="hidden" name="id" value="<?=$id?>"><input type="hidden" name="action" value="save"><input type="hidden" name="batch" value="<?=$gid?>">
        <label for="batch-name">Batch Name <span aria-hidden="true">*</span></label><input class="form-control batch-input" id="batch-name" name="name" required maxlength="254" value="<?=s($name)?>">
        <label for="batch-search">Select students</label><input class="form-control batch-input" type="search" id="batch-search" placeholder="Search by name or enrollment no.">
        <div class="batch-count" aria-live="polite">Total students: <?=count($students)?> | Selected: <span id="batch-selected"><?=count($selected)?></span></div>
        <?php if ($ineligible) { ?><p class="batch-note">Some previously assigned students are no longer eligible. Saving will remove their assignments from this batch only.</p><?php } ?>
        <?php if (!$students) { ?><div class="batch-empty">No active enrolled students found with the students role.</div><?php } ?>
        <div class="batch-scroll batch-picker"><table class="batch-table"><thead><tr><th><input type="checkbox" id="batch-all" aria-label="Select all visible students"></th><th><button type="button" class="batch-sort" data-sort="name">Full Name ↑</button></th><th><button type="button" class="batch-sort" data-sort="number">Enrollment No. ↕</button></th></tr></thead><tbody id="batch-rows">
        <?php foreach ($students as $u) { ?><tr data-name="<?=s(enrol_batches_text(fullname($u)))?>" data-number="<?=s($u->username)?>"><td><input type="checkbox" class="batch-student" name="students[]" value="<?=$u->id?>" aria-label="<?=s(enrol_batches_text(fullname($u)))?>" <?=in_array((int)$u->id,$selected,true)?'checked':''?>></td><td><?=s(enrol_batches_text(fullname($u)))?></td><td><?=s($u->username)?></td></tr><?php } ?>
        </tbody></table></div>
        <?php if ($confirmation && !$error) { ?>
        <section class="batch-warning" role="alert" id="batch-warning" tabindex="-1" aria-labelledby="batch-warning-title">
            <h3 id="batch-warning-title">Confirm additional batch assignments</h3>
            <p>The following students are already assigned to one or more other batches in this course. Do you want to add them to this batch also?</p>
            <ul><?php foreach ($conflicts as $uid => $names) { ?>
                <li><strong><?=s(enrol_batches_text(fullname($students[$uid])))?></strong> (<?=s($students[$uid]->username)?>): <?=s(implode(', ', $names))?></li>
            <?php } ?></ul>
            <p>No changes have been saved. Confirm to proceed or change the student selection above and save again.</p>
        </section>
        <?php } ?>
        <div class="batch-actions"><a class="batch-secondary" href="<?=s($base->out(false))?>">Cancel</a>
        <?php if ($confirmation && !$error) { ?>
            <button type="submit" class="batch-primary" id="batch-confirm" name="confirmoverlap" value="<?=s($confirmation)?>">Confirm &amp; save</button>
        <?php } else { ?>
            <button type="submit" class="batch-primary"><?=$gid?'Save changes':'Create batch'?></button>
        <?php } ?></div>
    </form>
<?php } ?></div>
<?php echo $OUTPUT->footer();
