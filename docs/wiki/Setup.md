# Setup

Run the watchdog on another machine than VM Monitor, at another site, a cloud VM or a Raspberry Pi. If both are in the same room and the power goes, neither will warn you.

1. In VM Monitor create an API token (Configuration → API). Read-only is enough. If you restrict the token to IP addresses, add the address the watchdog connects from, as VM Monitor sees it (behind a reverse proxy that depends on **Trusted proxies**). Leave the field empty if you are unsure.
2. Edit `docker-compose.yml`: `VMMON_URL`, `VMMON_TOKEN`, `TZ` and at least one alarm channel.

   ```yaml
   services:
     vmmon-watchdog:
       image: ghcr.io/pellle87/vmmon-watchdog:latest
       container_name: vmmon-watchdog
       restart: unless-stopped
       environment:
         VMMON_URL: "https://monitor.example.com"
         VMMON_TOKEN: "vmm_replace_with_an_api_token"
         TZ: "Europe/Stockholm"
         NTFY_URL: "https://ntfy.sh/my-secret-topic"
       volumes:
         - watchdog-data:/data
   volumes:
     watchdog-data:
   ```

3. `docker compose up -d` and `docker compose logs -f`.
4. Check the alarm channels: `docker compose exec vmmon-watchdog watchdog test`.
5. Check the connection once: `docker compose exec vmmon-watchdog watchdog check`.

The `/data` volume keeps the state (so a restart does not repeat an alarm) and `config.env` with settings changed from the command line.

## Settings

| Variable | Default | Meaning |
| --- | --- | --- |
| `VMMON_URL` | – | Address of VM Monitor |
| `VMMON_TOKEN` | – | API token |
| `WATCHDOG_NAME` | `VM Monitor` | Name in the alarm titles |
| `CHECK_INTERVAL` | `60` | Seconds between checks (at least 10) |
| `CHECK_TIMEOUT` | `10` | Seconds to wait for an answer |
| `FAIL_AFTER` | `3` | Failed checks in a row before the alarm |
| `REPEAT_MINUTES` | `60` | Reminder interval while the problem lasts (0 = never) |
| `CHECKS` | `all` | `database`, `worker`, `syslog` (or `trap`/`receiver`), `zabbix`, `disk` or `all` |
| `VERIFY_TLS` | `1` | `0` for a self-signed certificate |
| `HEARTBEAT_URL` | – | Called after every healthy check, for example a healthchecks.io check that warns if the watchdog itself stops |
