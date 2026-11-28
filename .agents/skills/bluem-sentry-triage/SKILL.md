---
name: bluem-sentry-triage
description: Review unresolved Sentry issues for Bluem WooCommerce, trace events to the affected plugin release, and identify fixes for the next release.
---

# Bluem WooCommerce Sentry triage

Start with the requested time window and environments. The [90-day project feed](https://bluem.sentry.io/issues/?project=4506286012891136&statsPeriod=90d) uses project ID `4506286012891136`. Select `is:unresolved` and check all pages. For API queries use organization `bluem` and project `bluem-woocommerce`.

Use an authenticated read-only Sentry integration or the signed-in project feed. The Codex Sentry skill, when installed, provides a Python helper that reads `SENTRY_AUTH_TOKEN` from the local environment. Verify access with a read of an issue from the feed. The helper defaults to environment `prod`; check the actual environment tag (this project uses `production`) before interpreting an empty result. For all-environment triage, omit the environment filter in the API query or use the unfiltered browser feed. A sandbox network error and an HTTP authorization error require different remedies.

The helper's project issue-list endpoint rejects `statsPeriod=90d`. Use the 90-day browser feed for enumeration, then use its numeric issue IDs for API reads. With `SENTRY_API` pointing to the installed skill's `scripts/sentry_api.py`, these commands retrieve event IDs and a limited view of the selected event:

```sh
python3 "$SENTRY_API" --org bluem issue-events "$ISSUE_ID" --environment production --time-range 90d --limit 5 |
  jq 'map({eventID, dateCreated})'
python3 "$SENTRY_API" --org bluem --project bluem-woocommerce event-detail "$EVENT_ID" --include-entries |
  jq '{release: .release.version, functions: [.entries[] | select(.type == "exception") | .data.values[].stacktrace.frames[]?.function]}'
```

For each group, inspect the latest representative event, its release tag, timestamp, environment and relevant stack frames. Compare other events when callers or releases differ. An external WordPress frame can be called directly by Bluem, and the project can also receive errors originating in other plugins or themes. Trace the caller before assigning ownership. Match source lines against the event's release, then check the target branch, merged fixes and open PRs. Multiple warnings from one request can share a timestamp.

Report the issue link, observed impact, ownership evidence and disposition: actionable in this plugin, already addressed in source (link the change), external, or insufficient evidence. Qualify counts by time window when available. For a patch, exercise the affected WordPress hook or WooCommerce flow and follow the repository's development checks. Treat resolving Sentry groups and publishing releases as separate actions requiring user direction.

Keep credentials in local secret storage. Limit event output to the fields needed for diagnosis. Keep customer domains, filesystem paths, payloads, request parameters, credentials and raw event dumps out of the repository and public PRs.
