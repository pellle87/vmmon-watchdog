# Command line

Version 1.5 and newer. Open a shell with `docker exec -it vmmon-watchdog sh`, or prefix each command with `docker exec vmmon-watchdog`.

| Command | What it does |
| --- | --- |
| `watchdog channels` | Which alarm channels are set up, and what the others need |
| `watchdog test` | Sends a test message through every set-up channel |
| `watchdog test sms` | Tests only the named channel(s): `email`, `webhook`, `ntfy`, `telegram`, `signal`, `sms` |
| `watchdog config` | Shows the settings in use (secrets masked) and where each comes from (`container` or `config.env`) |
| `watchdog config set KEY VALUE` | Changes a setting. It is used at once, without a restart |
| `watchdog config set KEY ""` | Switches a setting off |
| `watchdog config unset KEY` | Removes the change, so the container's own value is used again |
| `watchdog check` | One check of VM Monitor. Exit code 0 means healthy |
| `watchdog help` | Lists all commands and every setting that can be changed |

## Example

```
$ docker exec vmmon-watchdog watchdog config set SMS_PRESET 46elks
$ docker exec vmmon-watchdog watchdog config set SMS_TO +46701234567
$ docker exec vmmon-watchdog watchdog test sms
sms      sent
```

## Where changes are stored

In `/data/config.env` (readable only by the watchdog user). It wins over the environment variables in `docker-compose.yml`, survives restarts and image updates, and is read again whenever it changes. Only the settings listed on the [Setup](Setup) and [Alarm channels](Alarm-channels) pages can be set. Remove the volume to start again from the compose file.

`watchdog test` exits with 0 when every tested channel worked and 1 if one failed, and 2 if the channel is unknown or not set up, so it can be used in scripts.

Older versions: `php /app/watchdog.php --test` and `--once` still work.
