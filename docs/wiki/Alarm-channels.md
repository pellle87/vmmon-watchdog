# Alarm channels

Set the variables of one or more channels. They match the notification settings in VM Monitor. The variables can be set in `docker-compose.yml` or with `watchdog config set` (see [Command line](Command-line)).

| Channel | Variables |
| --- | --- |
| E-mail | `SMTP_HOST`, `SMTP_PORT` (587), `SMTP_SECURITY` (`starttls`, `ssl`, `none`), `SMTP_USER`, `SMTP_PASS`, `MAIL_FROM`, `MAIL_FROM_NAME`, `MAIL_TO` (comma separated), `SMTP_VERIFY_TLS` |
| Telegram | `TELEGRAM_TOKEN`, `TELEGRAM_CHAT` (one or more chat IDs), optional `TELEGRAM_THREAD` |
| Webhook | `WEBHOOK_URL`, `WEBHOOK_FORMAT` (`auto`, `json`, `slack`, `discord`, `teams`), optional `WEBHOOK_HEADER_NAME` and `WEBHOOK_HEADER_VALUE` |
| Signal | `SIGNAL_URL` (signal-cli-rest-api), `SIGNAL_FROM`, `SIGNAL_TO`, optional `SIGNAL_HEADER_NAME` and `SIGNAL_HEADER_VALUE` |
| SMS | `SMS_TO` (with country code), `SMS_PRESET` (`46elks` or `twilio`) or `SMS_URL`, `SMS_METHOD`, `SMS_FORMAT`, `SMS_BODY`, `SMS_FROM`, `SMS_MAX` (300), optional `SMS_USER`, `SMS_PASS`, `SMS_HEADER_NAME`, `SMS_HEADER_VALUE` |
| ntfy | `NTFY_URL`, optional `NTFY_TOKEN` |

## SMS

With a preset only `SMS_USER`, `SMS_PASS`, `SMS_FROM` and `SMS_TO` are needed (for Twilio `SMS_USER` is the account SID and `SMS_PASS` the auth token). For another provider set `SMS_URL`, `SMS_METHOD`, `SMS_FORMAT` and `SMS_BODY` yourself. `{to}`, `{from}` and `{message}` are replaced in the URL (GET) or the body (POST).

## Webhook payload

Generic JSON has `level`, `title`, `message`, `text` and `time`. Slack, Discord and Teams get their own formats; `auto` recognises the address.
