#!/bin/sh
# Creates the database, tables and DB user named in ../config.php.
# Run as root:  sh setup/install-db.sh
set -e
DIR=$(dirname "$0")
cfg() { php -r 'echo (require "'"$DIR"'/../config.php")["db"]["'"$1"'"];'; }
NAME=$(cfg name); USER=$(cfg user); PW=$(cfg pass)
{
	echo "CREATE DATABASE IF NOT EXISTS \`$NAME\` CHARACTER SET utf8mb4;"
	echo "USE \`$NAME\`;"
	cat "$DIR/schema.sql"
	echo "CREATE USER IF NOT EXISTS '$USER'@'localhost' IDENTIFIED BY '$PW';"
	echo "CREATE USER IF NOT EXISTS '$USER'@'127.0.0.1' IDENTIFIED BY '$PW';"
	echo "GRANT SELECT, INSERT, UPDATE ON \`$NAME\`.* TO '$USER'@'localhost', '$USER'@'127.0.0.1';"
	echo "FLUSH PRIVILEGES;"
} | mariadb -u root -p
echo "Done. Database: $NAME   Node-RED DB user: $USER   password: $PW"
