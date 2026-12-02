# Troubleshooting

| Problem | What to do |
| --- | --- |
| `VMMON_URL and VMMON_TOKEN must be set` | Set both variables (or `watchdog config set VMMON_URL ...`) |
| `watchdog check` says the token is rejected | The token is wrong or disabled, or it is restricted to IP addresses and the watchdog connects from another one. HTTP 403 in the VM Monitor log shows both addresses |
| The watchdog address shown in VM Monitor is the gateway | VM Monitor sees the address through a proxy. Fix **Trusted proxies** in VM Monitor, listing only the proxy's own address |
| `watchdog test` says a channel is not set up | `watchdog channels` shows which variables it needs |
| A channel says FAILED | The text after FAILED is the answer from the service. Check the address, credentials and that the container can reach the service |
| No alarm although VM Monitor is down | `FAIL_AFTER` checks in a row must fail first (default 3 minutes). Check `docker compose logs` |
| A change made with `watchdog config set` has no effect | `watchdog config` shows where each value comes from. A value in `config.env` wins over the compose file |
| Self-signed certificate | `VERIFY_TLS=0` |
