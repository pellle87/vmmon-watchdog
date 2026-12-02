FROM php:8.3-cli-alpine
RUN apk add --no-cache tzdata ca-certificates \
 && adduser -D -u 10001 watchdog \
 && mkdir /data && chown watchdog /data
WORKDIR /app
RUN printf '#!/bin/sh\nexec php /app/watchdog.php "$@"\n' > /usr/local/bin/watchdog && chmod 755 /usr/local/bin/watchdog
COPY watchdog.php /app/
COPY src /app/src
USER watchdog
VOLUME /data
ENV TZ=UTC
HEALTHCHECK --interval=30s --timeout=10s --start-period=20s CMD php /app/watchdog.php --health
CMD ["php", "/app/watchdog.php"]
