These files are the pages of the GitHub wiki. GitHub only creates the wiki repository after the first page has been made in the web interface (Wiki tab → Create the first page, save anything). After that:

    git clone https://github.com/pellle87/vmmon-watchdog.wiki.git
    cp docs/wiki/*.md vmmon-watchdog.wiki/ && rm vmmon-watchdog.wiki/README-push.md
    cd vmmon-watchdog.wiki && git add -A && git commit -m "Wiki pages" && git push
