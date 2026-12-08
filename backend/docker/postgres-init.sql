-- Runs once when the local Postgres volume is first created.
-- Separate database for PHPUnit so tests never wipe dev data.
CREATE DATABASE eneba_test OWNER eneba;
