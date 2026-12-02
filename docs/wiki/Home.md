# VM Monitor watchdog wiki

A very small container that watches [VM Monitor](https://github.com/pellle87/vmmon) from another place, so you notice when the monitoring itself stops. It asks VM Monitor's health API at an interval and raises an alarm by e-mail, webhook, ntfy, Telegram, Signal or SMS when VM Monitor does not answer or one of its services has stopped.

| Page | What is in it |
| --- | --- |
| [Setup](Setup) | Create a token, start the container, first checks |
| [Alarm channels](Alarm-channels) | The settings of every channel |
| [Command line](Command-line) | Test one channel, show and change settings from a shell in the container |
| [How it works](How-it-works) | What is checked, when an alarm is sent, state |
| [Troubleshooting](Troubleshooting) | Common problems |

Source and releases: <https://github.com/pellle87/vmmon-watchdog>. Requires VM Monitor 3.92 or newer. Check-ins are visible in VM Monitor under History → Server Logs, source Watchdog (watchdog 1.3 and newer also say what was checked).
