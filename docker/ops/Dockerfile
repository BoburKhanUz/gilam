# Operations container (Phase 16): PostgreSQL backups (encrypted, copied off
# the host), restore and restore drills, media copy, database provisioning,
# disk checks and Telegram alerts. Runs cron jobs; exposes nothing.
# Build context: docker/ops. Scripts: docker/ops/bin, schedule: crontab.
FROM alpine:3.24.4

# postgresql16-client matches the server's major version (pg_dump/pg_restore).
RUN apk upgrade --no-cache \
    && apk add --no-cache postgresql16-client age rclone curl ca-certificates tzdata

COPY bin/ /usr/local/bin/
COPY crontab /etc/crontabs/root
RUN chmod 0755 /usr/local/bin/ops-* && chmod 0600 /etc/crontabs/root

# Remotes come from RCLONE_CONFIG_<NAME>_* settings; an empty file keeps rclone quiet.
RUN touch /etc/rclone.conf
ENV TZ=Asia/Tashkent RCLONE_CONFIG=/etc/rclone.conf
VOLUME ["/backups"]

ENTRYPOINT ["ops-entrypoint"]
CMD ["crond", "-f", "-l", "6"]
