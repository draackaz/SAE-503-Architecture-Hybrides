#!/bin/bash

cd mqtt/
docker compose up -d

cd ../monitoring/
docker compose up -d

cd ../arcane/
docker compose up -d

cd ../nodered/
docker compose up -d

cd ../db/
docker compose up -d

echo "Waiting for MariaDB to start..."
until docker exec mariadb mysqladmin ping -u"mut" -p"mut" --silent; do
    sleep 2
done
#import last database save
if [-e save_database.sql]
then
        docker exec -i mariadb mariadb -u mut -p "mut" MUT < save_database.sql
fi

#launch database save script every two hours
SCRIPT_PATH="$(pwd)/../../db/script_sauvegarde.sh"
if [ -f "$SCRIPT_PATH" ]
then
        (crontab -l 2>/dev/null | grep -vF "$SCRIPT_PATH" ; echo "0 */2 * * * $SCRIPT_PATH") | crontab -
        echo "Crontab réussi !"
else
        echo "Crontab échoué..."
fi
