#!/bin/bash
# Creates the database used by the "test" environment (see dbname_suffix in config/packages/doctrine.yaml).
# Development and CI only: sourced by the MySQL image entrypoint, which provides docker_process_sql.
docker_process_sql <<-SQL
	CREATE DATABASE IF NOT EXISTS \`${MYSQL_DATABASE}_test\`;
	GRANT ALL PRIVILEGES ON \`${MYSQL_DATABASE}_test\`.* TO '${MYSQL_USER}'@'%';
SQL
