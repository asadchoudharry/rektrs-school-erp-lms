# Acceptance criteria

This hotfix checkpoint is green only when the staging migration service proceeds past `2026_07_28_030000_create_admissions_finance.php` without `Blueprint::check()` failure.

A later migration failure, if any, is a new runtime checkpoint and must be diagnosed from the first failing migration and exception. A successful image build alone is not deployment acceptance.
