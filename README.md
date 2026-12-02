# VM Monitor watchdog

A very small container that watches [VM Monitor](https://github.com/pellle87/vmmon) from another place, so you notice when the monitoring itself stops. It asks VM Monitor's API for its health at an interval and raises an alarm when VM Monitor does not answer, or when one of its services has stopped:

- the web server and the application (no answer, HTTP 5xx, or a rejected token)
- the database
- the background worker (the polling that feeds every graph and alert)
- the trap/syslog receiver (only if it is enabled)
- the Zabbix agent listener (only if it is enabled)
- free disk space (below 5 %)

It sends one alarm after `FAIL_AFTER` failed checks in a row, a reminder every `REPEAT_MINUTES`, a new message if the set of problems changes, and a message when everything is healthy again.

Requires VM Monitor 3.92 or newer (the `health` endpoint of the read API).

## Quick start

1. In VM Monitor, create an API token (Settings → API) and keep it.
2. On another machine than VM Monitor, edit `docker-compose.yml` (URL, token and at least one alarm channel) and run:

   ```
   docker compose up -d
   docker compose logs -f
   ```

3. Check the alarm channels: `docker compose exec vmmon-watchdog watchdog test` (all channels) or `watchdog test sms` (one channel)
4. Check the connection once: `docker compose exec vmmon-watchdog watchdog check`

Run it where it does not depend on VM Monitor: another site, a cloud VM, a Raspberry Pi. If both are in the same room and the power goes, neither will warn you.

## Example docker-compose.yml

```yaml
# Watchdog for VM Monitor. Put this on another machine than VM Monitor itself.
services:
  vmmon-watchdog:
    image: ghcr.io/pellle87/vmmon-watchdog:latest
    container_name: vmmon-watchdog
    restart: unless-stopped
    environment:
      VMMON_URL: "https://monitor.example.com"
      VMMON_TOKEN: "vmm_replace_with_an_api_token"
      TZ: "Europe/Stockholm"
      # Pick one or more alarm channels (all variables are described in README.md):
      # SMTP_HOST: "smtp.example.com"
      # SMTP_PORT: "587"
      # SMTP_SECURITY: "starttls"        # starttls, ssl or none
      # SMTP_USER: "user"
      # SMTP_PASS: "password"
      # MAIL_FROM: "watchdog@example.com"
      # MAIL_FROM_NAME: "VM Monitor"
      # MAIL_TO: "you@example.com,other@example.com"
      # TELEGRAM_TOKEN: "123456:ABC"
      # TELEGRAM_CHAT: "123456789,-100987654321"
      # TELEGRAM_THREAD: ""
      # WEBHOOK_URL: "https://hooks.slack.com/services/..."
      # WEBHOOK_FORMAT: "auto"           # auto, json, slack, discord, teams
      # WEBHOOK_HEADER_NAME: "X-Token"
      # WEBHOOK_HEADER_VALUE: "secret"
      # SIGNAL_URL: "http://signal-api:8080"
      # SIGNAL_FROM: "+46701234567"
      # SIGNAL_TO: "+46707654321"
      # SMS_PRESET: "46elks"             # or twilio, or set SMS_URL/SMS_METHOD/SMS_FORMAT/SMS_BODY yourself
      # SMS_USER: "api user"
      # SMS_PASS: "api password"
      # SMS_FROM: "VMMonitor"
      # SMS_TO: "+46701234567"
      # NTFY_URL: "https://ntfy.sh/my-secret-topic"
    volumes:
      - watchdog-data:/data
volumes:
  watchdog-data:
```

Without Compose: `docker run -d --name vmmon-watchdog --restart unless-stopped -e VMMON_URL=https://monitor.example.com -e VMMON_TOKEN=vmm_... -e SMTP_HOST=smtp.example.com -e MAIL_TO=you@example.com -v watchdog-data:/data ghcr.io/pellle87/vmmon-watchdog:latest`

## Settings (environment variables)

| Variable | Default | Meaning |
| --- | --- | --- |
| `VMMON_URL` | – | Address of VM Monitor, for example `https://monitor.example.com` |
| `VMMON_TOKEN` | – | API token (read only is enough) |
| `WATCHDOG_NAME` | `VM Monitor` | Name shown in the alarm titles |
| `CHECK_INTERVAL` | `60` | Seconds between checks (at least 10) |
| `CHECK_TIMEOUT` | `10` | Seconds to wait for an answer |
| `FAIL_AFTER` | `3` | Failed checks in a row before the alarm |
| `REPEAT_MINUTES` | `60` | Reminder interval while the problem lasts (0 = never) |
| `CHECKS` | `all` | What to watch, comma separated: `database`, `worker`, `syslog` (or `trap`/`receiver`), `zabbix`, `disk`, or `all`. That VM Monitor answers at all is always checked |
| `VERIFY_TLS` | `1` | Set to `0` for a self-signed certificate |
| `HEARTBEAT_URL` | – | Optional: URL that is called after every healthy check (for example a healthchecks.io check, which warns if the watchdog itself stops) |
| `TZ` | `UTC` | Time zone of the log and the messages |

### Alarm channels

Set the variables of one or more channels.

These match the notification settings in VM Monitor. Every channel is switched on by its variables; use as many as you like.

**E-mail:** `SMTP_HOST`, `SMTP_PORT` (587), `SMTP_SECURITY` (`starttls`, `ssl` or `none`), `SMTP_USER`, `SMTP_PASS`, `MAIL_FROM` (sender address), `MAIL_FROM_NAME` (sender name, default `VM Monitor`), `MAIL_TO` (several contacts, comma separated), `SMTP_VERIFY_TLS` (1).

**Telegram:** `TELEGRAM_TOKEN` (bot token from @BotFather), `TELEGRAM_CHAT` (one or more chat IDs, comma separated), optional `TELEGRAM_THREAD` (thread ID).

**Webhook:** `WEBHOOK_URL`, `WEBHOOK_FORMAT` (`auto`, `json`, `slack`, `discord` or `teams`; `auto` recognises the address), optional `WEBHOOK_HEADER_NAME` and `WEBHOOK_HEADER_VALUE` (for example a secret). Generic JSON contains `level`, `title`, `message`, `text` and `time`.

**Signal** (signal-cli-rest-api): `SIGNAL_URL` (API address), `SIGNAL_FROM` (sender number), `SIGNAL_TO` (recipients, comma separated), optional `SIGNAL_HEADER_NAME` and `SIGNAL_HEADER_VALUE`.

**SMS (REST API):** `SMS_TO` (recipients, comma separated, with country code), `SMS_URL`, `SMS_METHOD` (`GET` or `POST`), `SMS_FORMAT` (`form` or `json`, for POST), `SMS_BODY` (body template with `{to}`, `{from}` and `{message}`; in a GET request the same placeholders go in the URL), `SMS_FROM` (sender), `SMS_MAX` (max characters, 300), optional `SMS_USER` and `SMS_PASS` (Basic auth) and `SMS_HEADER_NAME` and `SMS_HEADER_VALUE`. Shortcuts that fill in the URL and body: `SMS_PRESET=46elks` or `SMS_PRESET=twilio` (Twilio: `SMS_USER` is the account SID, `SMS_PASS` the auth token).

**ntfy:** `NTFY_URL` (for example `https://ntfy.sh/my-secret-topic`), optional `NTFY_TOKEN`.

## Command line in the container

Open a shell (`docker exec -it vmmon-watchdog sh`) or prefix each command with `docker exec vmmon-watchdog`:

| Command | What it does |
| --- | --- |
| `watchdog channels` | Shows which alarm channels are set up and what the others need |
| `watchdog test` | Sends a test message through every set-up channel |
| `watchdog test sms` | Tests only one channel (`email`, `webhook`, `ntfy`, `telegram`, `signal`, `sms`); several can be named |
| `watchdog config` | Shows the settings in use (secrets masked) and where each comes from |
| `watchdog config set SMS_TO +46701234567` | Changes a setting; it is used at once, without restarting the container |
| `watchdog config set SMS_TO ""` | Switches a setting off |
| `watchdog config unset SMS_TO` | Removes the change, so the container's own value is used again |
| `watchdog check` | One check of VM Monitor (exit code 0 = healthy) |
| `watchdog help` | Lists all commands and every setting that can be changed |

Changes are saved in `/data/config.env` (in the `watchdog-data` volume, readable only by the watchdog) and win over the environment variables in `docker-compose.yml`, so they survive a restart and an image update. Only the known settings above can be set. The exit code of `watchdog test` is 0 when every tested channel worked, which makes it easy to use in scripts.

## How it works

`GET /api/v1.php?r=health` with the token returns, for example:

```json
{"status":"ok","app_version":"3.92","services":{"database":{"ok":true},"worker":{"ok":true,"age":12}}}
```

The state (are we alarming, since when) is kept in `/data/state.json`, so a restart does not send the alarm again.

## License

VM Monitor is free and open source software, licensed under the [GNU Affero General Public License v3.0](https://github.com/pellle87/vmmon/blob/main/LICENSE) (AGPL-3.0). You may use, study, modify and share it, including commercially, as long as modified versions (also when offered as a hosted service) are released under the same license with their source code. Copyright (c) 2026 Per Källström.
