# Regression guard

`tests/php-migration-compatibility.test.mjs` scans Laravel migration files.

In addition to the existing global-import compatibility assertion, it now fails when a migration contains the unsupported literal `$table->check(`.

Runtime acceptance still requires the Dokploy migration container to exit successfully.
