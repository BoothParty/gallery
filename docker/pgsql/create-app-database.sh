#!/bin/sh
# Joué une seule fois, à la création du conteneur. Chaque application hébergée
# ici a sa base et son utilisateur, sans accès à celles des autres.
set -e

psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -v password="$DB_PASSWORD" <<'SQL'
create role boothparty login password :'password';
create database boothparty owner boothparty;
revoke connect on database boothparty from public;
SQL
