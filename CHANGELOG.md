# Changelog

All notable changes to Smart Batches are documented in this file.

## [1.4.0]

### Added
- Independent batch management architecture.
- Dedicated database tables for batches and student assignments.
- Automatic migration of existing batch records.

### Changed
- Positioned the Batch column immediately before Last access.
- Separated batch operations from standard course group operations.

### Fixed
- Creating or modifying batches no longer creates or modifies course groups.

## [1.3.0]

### Added
- Batch deletion functionality.
- Mandatory deletion confirmation.
- Student count and batch name displayed during deletion confirmation.
- Validation of changed batch details before deletion.

## [1.2.0]

### Added
- Batch column within the Participants table.
- Display of multiple assigned batch names.
- Support for participant table pagination and filtering.

### Changed
- Confirmation is now required when assigning a student to a second or subsequent batch.

## [1.1.0]

### Added
- Dedicated batch management capability.
- Independent Teaching Staff permissions.
- Multiple-batch assignment confirmation.
- Server-side assignment validation.

### Changed
- Replaced generic member terminology with Students.

## [1.0.0]

### Added
- Initial Batches plugin implementation.
- Batches button on the Participants page.
- Batch creation and editing.
- Student selection using checkboxes.
- Search by Full Name and Enrollment No.
- Ascending and descending sorting.
- Duplicate batch name prevention.
- Custom orange and blue interface.
