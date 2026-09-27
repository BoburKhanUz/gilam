#!/bin/sh
# Runs once, when the postgres volume is first initialised.
# The automated test suite uses this separate database and refuses to run
# against any database whose name does not end in "_test"
# (backend/tests/TestCase.php), so tests can never touch development data.
set -eu
psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" <<SQL
CREATE DATABASE carpet_platform_test OWNER "$POSTGRES_USER";
SQL
