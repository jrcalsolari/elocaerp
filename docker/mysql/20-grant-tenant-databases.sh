#!/usr/bin/env bash

mysql --user=root --password="${MYSQL_ROOT_PASSWORD}" <<-EOSQL
    GRANT CREATE, DROP ON *.* TO '${MYSQL_USER}'@'%';
    GRANT ALL PRIVILEGES ON \`tenant%\`.* TO '${MYSQL_USER}'@'%';
    FLUSH PRIVILEGES;
EOSQL
