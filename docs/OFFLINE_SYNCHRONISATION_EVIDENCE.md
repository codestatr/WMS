# Offline Synchronisation Evidence

## Status

**Functional offline verification pending.** No browser/device session with network interruption and recovery was executed for this record. The source-level checks below passed, but they do not prove that queued actions synchronize successfully in a real browser.

## Implementation inspected

- The field PWA stores supported task actions (`complete`, `skip`, and `problem`) in IndexedDB while offline.
- When connectivity returns, the client submits queued actions in batches to `POST /driver/sync`, including the session CSRF token.
- Successful actions are removed from the queue. Failed action results are retried and moved to the browser's `dead_letter` store after three unsuccessful attempts. A failed network request leaves the queued actions in place.
- The server checks task assignment and tenant ownership before applying each action. Queued proof images are limited to JPEG, PNG, or WebP and 2 MB after decoding.

Source references: `public/js/pwa-offline.js`, `public/sw.js`, and `app/Controllers/Driver/PwaController.php`.

## Checks executed

| Date | Command | Environment | Result |
|---|---|---|---|
| 2026-11-19 | `node --check public/js/pwa-offline.js` | Node.js v24.11.1 | PASS — JavaScript syntax valid |
| 2026-11-19 | `php -l app/Controllers/Driver/PwaController.php` | PHP CLI v8.0.30 | PASS — PHP syntax valid |
| 2026-11-19 | `php -l app/Models/CollectionTaskModel.php` | PHP CLI v8.0.30 | PASS — PHP syntax valid |

## Browser/device execution record

Fill this section after testing on each supported browser/device. Use non-production accounts and tasks; capture sanitized screenshots or logs and record the build/commit.

| ID | Scenario | Expected result | Device / browser | Tester / date | Result | Evidence / defect |
|---|---|---|---|---|---|---|
| OFF-01 | Open an assigned field task, disconnect, complete it, then reconnect | Action remains queued offline and syncs once after reconnect; server status and client queue agree | TBD | TBD | Pending | TBD |
| OFF-02 | Queue a skip with a reason while offline | Skip is retained locally and applied after reconnect | TBD | TBD | Pending | TBD |
| OFF-03 | Try to queue a skip without a reason | Client blocks the action and keeps the task available | TBD | TBD | Pending | TBD |
| OFF-04 | Queue a problem report, including an allowed proof image | Report and image sync; unsupported formats or oversized images are rejected with visible feedback | TBD | TBD | Pending | TBD |
| OFF-05 | Sync an action for a task assigned to another worker or tenant | Server rejects the action; no task data is changed | TBD | TBD | Pending | TBD |
| OFF-06 | Restore connectivity after a failed sync response | Action stays queued and can be retried; successful replay removes it | TBD | TBD | Pending | TBD |
| OFF-07 | Cause repeated action-level sync failures | After three failed action results, item moves to dead-letter storage and is observable for support | TBD | TBD | Pending | TBD |
| OFF-08 | Reload or close the PWA while actions are queued | IndexedDB retains the queue and pending count until sync succeeds | TBD | TBD | Pending | TBD |

## Acceptance and sign-off

Offline synchronization should not be marked accepted until the executed browser/device scenarios, defects, and retests are recorded.

| Role | Name | Decision | Date / signature reference |
|---|---|---|---|
| Field representative | TBD | Pending | TBD |
| QA lead | TBD | Pending | TBD |
| Product owner | TBD | Pending | TBD |

Do not include passwords, OTPs, bearer tokens, payment secrets, or unnecessary personal data in evidence. Store completed artifacts in the project-approved restricted location.
