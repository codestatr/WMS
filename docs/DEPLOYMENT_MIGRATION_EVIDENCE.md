# Deployment and Migration Evidence

## Status

**Target-environment deployment evidence pending.** The repository's migration files passed a PHP syntax check. No target server deployment or database migration was run for this record, so this does not claim successful schema application or production readiness.

## Checks completed

| Date | Command | Environment | Result |
|---|---|---|---|
| 2026-11-19 | PHP 8.4.15 `-l` on every `database/migrations/*.php` file | Local workspace | PASS — all 14 migration files parsed without syntax errors |

## Deployment execution record

Complete this section for each target environment. Record the commit and sanitized command output; never include passwords, keys, or database connection strings.

| Field | Record |
|---|---|
| Application version / commit | TBD |
| Environment | TBD (development / staging / production) |
| Host and deployment time | TBD |
| PHP / MySQL or MariaDB versions | TBD |
| Backup or restore point reference | TBD |
| Operator | TBD |

### Migration evidence

Run from the deployed application directory with that environment's configured database connection:

```bash
php bin/migrate.php --status
php bin/migrate.php
php bin/migrate.php --status
```

Attach sanitized before-and-after status output. Record the number of pending and applied migrations, batch number, any warnings/errors, and the database backup reference. Do not run `--fresh` against a database containing retained data.

| Check | Result | Evidence reference |
|---|---|---|
| Pre-migration status captured | Pending | TBD |
| Database backup/restore point confirmed | Pending | TBD |
| Pending migrations applied | Pending | TBD |
| Post-migration status shows expected files as ran | Pending | TBD |
| Seed/configuration step completed if required | Pending | TBD |

### Post-deployment smoke evidence

| ID | Check | Expected result | Tester / date | Result | Evidence / defect |
|---|---|---|---|---|---|
| DEP-EV-01 | Open application health endpoint | Healthy response; no secrets in response | TBD | Pending | TBD |
| DEP-EV-02 | Sign in with a staging account | Correct tenant and role workspace loads | TBD | Pending | TBD |
| DEP-EV-03 | Exercise an authorized and denied role action | Allowed action works; forbidden action is denied | TBD | Pending | TBD |
| DEP-EV-04 | Check uploaded assets and storage permissions | Required files are accessible only through authorized application flows | TBD | Pending | TBD |
| DEP-EV-05 | Confirm installer and sensitive paths are inaccessible | Installer is removed/disabled and private source/config paths are blocked | TBD | Pending | TBD |
| DEP-EV-06 | Check logs and scheduled jobs | No exposed secrets; scheduled job status and errors are visible | TBD | Pending | TBD |

## Backup and restore evidence

**Status: Pending execution.** No backup artifact or restore drill was created for this record. Run the restore drill only in an isolated non-production environment, never over the live database or live uploads.

Capture encrypted database and application file-storage backups using the project's approved secret handling. Do not put database passwords directly in command history or this document. Example command shape (replace placeholders and use a protected MySQL option file):

```bash
mysqldump --defaults-extra-file=/secure/path/wms-client.cnf \
  --single-transaction --routines --triggers --events <database_name> \
  | gzip > <restricted-backup-path>/wms-<timestamp>.sql.gz

# Back up the application's persistent uploads/tenant storage using the
# organization's approved encrypted backup tool and retention policy.
```

Restore into a separate empty test database and isolated storage directory. Verify the archive before importing and prevent the restored environment from sending real SMS, email, payment, or webhook traffic:

```bash
gzip -t <restricted-backup-path>/wms-<timestamp>.sql.gz
gunzip -c <restricted-backup-path>/wms-<timestamp>.sql.gz \
  | mysql --defaults-extra-file=/secure/path/wms-restore.cnf <isolated_test_database>
```

| Evidence item | Record |
|---|---|
| Backup date/time and operator | TBD |
| Source environment and database identifier (no credentials) | TBD |
| Database backup artifact reference, size, and SHA-256 | TBD |
| Persistent uploads/storage backup artifact reference, size, and SHA-256 | TBD |
| Encryption and access-control confirmation | TBD |
| Retention / expiry date | TBD |
| Restore target (isolated host/database/storage path) | TBD |
| Restore start/end time and elapsed duration | TBD |
| Database integrity checks and row/sample comparisons | TBD |
| Application smoke check result after restore | TBD |
| RPO/RTO target and observed result | TBD |
| Defects / follow-up owner | TBD |

| Restore check | Expected result | Result | Evidence / defect |
|---|---|---|---|
| Archive integrity | Compressed archive verifies before import | Pending | TBD |
| Database restore | Import completes without errors into isolated database | Pending | TBD |
| File restore | Required uploads and tenant assets are present and readable by the app | Pending | TBD |
| Application smoke check | Login and agreed read-only workflows work against restored data | Pending | TBD |
| External side effects disabled | Restore drill does not contact live external providers | Pending | TBD |

## Sign-off

| Role | Name | Decision | Date / reference |
|---|---|---|---|
| Deployment operator | TBD | Pending | TBD |
| Technical lead | TBD | Pending | TBD |
| Operations owner | TBD | Pending | TBD |

See [DEPLOYMENT.md](DEPLOYMENT.md) for server setup and [TEST_PLAN.md](TEST_PLAN.md) for operational acceptance criteria.
