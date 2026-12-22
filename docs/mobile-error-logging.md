# Mobile error logging

Laravel writes daily files under `storage/logs/laravel-YYYY-MM-DD.log` in UTC.
The admin panel shows the entries in Indian time under Activity Log → Error Logs.

## Node.js

When the backend and Laravel share this directory layout, the Node process appends
to the Laravel daily file. Both service accounts need permission to append to files
created by the other. Set `LARAVEL_LOG_DIR` on Node if the log directory is mounted
at a different path.

For separate hosts, set `LARAVEL_ERROR_URL` on Node to the Laravel HTTPS endpoint
ending in `/api/mobile/errors`. Set the same random `MOBILE_ERROR_KEY` on both
servers. Keep the key out of Flutter builds and source control. Refresh Laravel's
configuration cache if enabled and restart Node after configuration changes.
Remote delivery takes precedence over local file writes. Delivery failures go to
the Node console.

## Flutter

Deploy the Laravel route before distributing a new app build. For staging or local
testing, set `--dart-define=SCB_LARAVEL_BASE_URL=https://your-test-host` to the
Laravel address reachable from the device. The default is the production host.

Device reports contain an allowed module, error category and optional line number.
They are rate limited and unauthenticated, so treat them as unverified diagnostics.
Duplicate reports are suppressed for one minute. Delivery is best effort. Offline
events and crashes that terminate the process before delivery may be missing.
