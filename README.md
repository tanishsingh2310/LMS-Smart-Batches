# Smart Batches

Smart Batches is an independent LMS plugin designed to simplify the creation and management of course-level student batches. It provides an intuitive interface for organising enrolled students into batches without affecting existing course groups, enrolments or user roles.

## Features

- Direct access from the course Participants page.
- Create, edit and delete batches.
- Select students from existing course enrolments.
- Search students by Full Name and Enrollment No.
- Ascending and descending student sorting.
- Individual and bulk student selection.
- Dedicated Teaching Staff permissions.
- Confirmation when assigning a student to multiple batches.
- Display existing batch names during assignment confirmation.
- Mandatory batch deletion confirmation with student count.
- Batch column integration within the Participants table.
- Batch column positioned before Last access.
- Independent batch and group management.
- Dedicated database tables for batch storage.
- Automatic migration of previously created batches.
- Responsive orange and blue user interface.
- No core file modifications.

## Installation

1. Download the latest release ZIP package.
2. Log in to the LMS as an administrator.
3. Navigate to Site administration → Plugins → Install plugins.
4. Upload the plugin ZIP package.
5. Complete the installation or upgrade.
6. Enable Batches globally under Manage enrol plugins.
7. Purge all caches.

No individual course-level enrolment method configuration is required.

## Usage

### Create a batch

1. Open the desired course.
2. Navigate to the Participants page.
3. Click Batches.
4. Click Create batch.
5. Enter the Batch Name.
6. Select the required students.
7. Click Create batch.

### Edit a batch

1. Open the Batches management page.
2. Click Edit beside the required batch.
3. Modify the batch name or student assignments.
4. Click Save changes.

### Delete a batch

1. Open the Batches management page.
2. Click Delete beside the required batch.
3. Review the batch name and student count.
4. Confirm the deletion.

Deleting a batch does not remove students from the course or their other batches.

## Multiple-Batch Assignment

When a student is already assigned to another batch within the same course, a confirmation message displays their existing batch names.

The additional assignment is completed only after confirmation.

## Permissions

The plugin introduces a dedicated capability:

`enrol/batches:manage`

Administrators can assign this capability to authorised roles, including Teaching Staff, without granting standard group management permissions.

## Student Identification

The plugin identifies students using the existing role shortname `students`.

Enrollment No. is retrieved from the student's LMS username.

## Database Architecture

| Table | Purpose |
|---|---|
| enrol_batches_batch | Stores course-level batch details |
| enrol_batches_student | Stores student assignments |

Batches operate independently of standard course groups.

## Technical Details

| Property | Value |
|---|---|
| Project name | Smart Batches |
| Component | enrol_batches |
| Version | 1.4.0 |
| Plugin type | Enrolment |
| Backend | PHP |
| Frontend | JavaScript and CSS |
| Custom database tables | 2 |
| Core modifications | None |
| Course-level configuration | Not required |

## Upgrade and Migration

When upgrading from earlier group-based versions, existing batches and student assignments are copied into the independent batch tables. Original course groups are preserved to prevent accidental data loss.

Back up the database before upgrading. Do not uninstall the previous plugin before installing an updated version.

## Known Limitations

- Native individual course backup, restore and duplication do not currently include independent batch records.
- The Participants Batch column is display-only.
- Live compatibility and database migration should be verified against the deployment environment.

## License

GNU General Public License, subject to the applicable source code licensing requirements.