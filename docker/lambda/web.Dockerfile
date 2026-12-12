# Bref 3 — uma imagem para web (fpm), artisan (console) e jobs (function).
# BREF_RUNTIME é definido por função no serverless.yml.
FROM bref/php-84:3

# GD (PDF/imagens) — soap/redis/intl já vêm no runtime Bref 3 (php/conf.d/bref.ini).
COPY --from=bref/extra-gd-php-84:3 /opt /opt

WORKDIR /var/task

COPY . /var/task
