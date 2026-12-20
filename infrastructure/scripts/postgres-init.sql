\set ON_ERROR_STOP on
\getenv app_password DB_PASSWORD

CREATE ROLE nuzuledu LOGIN PASSWORD :'app_password';
ALTER DATABASE nuzuledu OWNER TO nuzuledu;
ALTER ROLE nuzuledu SET timezone TO 'UTC';
