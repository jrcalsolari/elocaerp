# Alias do runtime PHP da app (Bref 3). Preferir web.Dockerfile + BREF_RUNTIME.
FROM bref/php-84:3

COPY --from=bref/extra-gd-php-84:3 /opt /opt

WORKDIR /var/task

COPY . /var/task
