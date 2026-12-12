#!/bin/sh
set -eu

i=0
while [ "$i" -lt 30 ]; do
    if mc alias set local http://minio:9000 sail password \
        && mc mb --ignore-existing local/locerp \
        && mc mb --ignore-existing local/locerp-tmp
    then
        mc ilm rule add local/locerp-tmp --expire-days 1 || true
        exit 0
    fi

    i=$((i + 1))
    sleep 2
done

exit 1
