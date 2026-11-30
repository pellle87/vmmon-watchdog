FROM php:8.3-cli-alpine
RUN apk add --no-cache tzdata ca-certificates \
 && adduser -D -u 10001 watchdog \
 && mkdir /data && chown watchdog /data
WORKDIR /app
COPY watchdog.php /app/
COPY src /app/src
USER watchdog
VOLUME /data
ENV TZ=UTC
HEALTHCHECK --interval=5m --timeout=15s CMD php /app/watchdog.php --once >/dev/null 2>&1 || exit 0
CMD ["php", "/app/watchdog.php"]
