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

3. Check the alarm channels: `docker compose exec vmmon-watchdog php watchdog.php --test`
4. Check the connection once: `docker compose exec vmmon-watchdog php watchdog.php --once`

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
      # Pick one or more alarm channels (see README.md):
      # SMTP_HOST: "smtp.example.com"
      # SMTP_USER: "user"
      # SMTP_PASS: "password"
      # MAIL_FROM: "watchdog@example.com"
      # MAIL_TO: "you@example.com"
      # WEBHOOK_URL: "https://hooks.slack.com/services/..."
      # NTFY_URL: "https://ntfy.sh/my-secret-topic"
      # TELEGRAM_TOKEN: "123456:ABC"
      # TELEGRAM_CHAT: "123456789"
    volumes:
      - watchdog-data:/data
volumes:
  watchdog-data:
```

Without Compose: `docker run -d --name vmmon-watchdog --restart unless-stopped -e VMMON_URL=https://monitor.example.com -e VMMON_TOKEN=vmm_... -e MAIL_TO=you@example.com -e SMTP_HOST=smtp.example.com -v watchdog-data:/data ghcr.io/pellle87/vmmon-watchdog:latest`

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
| `VERIFY_TLS` | `1` | Set to `0` for a self-signed certificate |
| `HEARTBEAT_URL` | – | Optional: URL that is called after every healthy check (for example a healthchecks.io check, which warns if the watchdog itself stops) |
| `TZ` | `UTC` | Time zone of the log and the messages |

### Alarm channels

Set the variables of one or more channels.

**E-mail:** `SMTP_HOST`, `SMTP_PORT` (587), `SMTP_SECURITY` (`tls` for STARTTLS, `ssl` for implicit TLS, `none`), `SMTP_USER`, `SMTP_PASS`, `MAIL_FROM`, `MAIL_TO` (comma separated), `SMTP_VERIFY_TLS` (1).

**Webhook:** `WEBHOOK_URL`. Slack, Microsoft Teams and Discord webhooks are recognised by the address and get their own format. Any other address gets JSON with `level`, `title`, `message`, `text` and `time`.

**ntfy:** `NTFY_URL` (for example `https://ntfy.sh/my-secret-topic`), optional `NTFY_TOKEN`.

**Telegram:** `TELEGRAM_TOKEN` (from @BotFather) and `TELEGRAM_CHAT` (the chat id).

**SMS:** `SMS_TO` (comma separated, with country code) and a provider:
- 46elks: `SMS_PROVIDER=46elks`, `SMS_USER`, `SMS_PASS`, `SMS_FROM`
- Twilio: `SMS_PROVIDER=twilio`, `TWILIO_SID`, `TWILIO_TOKEN`, `SMS_FROM`

## How it works

`GET /api/v1.php?r=health` with the token returns, for example:

```json
{"status":"ok","app_version":"3.92","services":{"database":{"ok":true},"worker":{"ok":true,"age":12}}}
```

The state (are we alarming, since when) is kept in `/data/state.json`, so a restart does not send the alarm again.

## Tested and not tested

The state machine, the webhook and the e-mail channel have been tested against simulated servers. The ntfy, Telegram and SMS channels, and the connection to a real VM Monitor, have not been tested yet. Try `--test` first.
