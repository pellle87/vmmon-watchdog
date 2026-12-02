# How it works

`GET /api/v1.php?r=health` with the token returns the state of the database, the worker, the trap/syslog receiver (only if enabled), the Zabbix listener (only if enabled) and free disk space (alarm below 5 %).

```json
{"status":"ok","app_version":"4.21","services":{"database":{"ok":true},"worker":{"ok":true,"age":12}}}
```

That VM Monitor answers at all (network, web server, HTTP 5xx, rejected token) is always checked.

* One alarm is sent after `FAIL_AFTER` failed checks in a row.
* A reminder is sent every `REPEAT_MINUTES` while the problem lasts, and a new message if the set of problems changes.
* A message is sent when everything is healthy again, with how long the problem lasted.
* While VM Monitor is being updated (maintenance) the checks are not counted as failures.
* The state (alarming or not, since when) is kept in `/data/state.json`.
* Each check-in is recorded in VM Monitor and shown as a dot in the dashboard toolbar.
* The container's Docker health check reports unhealthy if the main loop stops.
