-- Runs only when the Postgres volume is first initialised.
-- The test suite uses its own database so RefreshDatabase never touches bible_db.
CREATE DATABASE bible_testing;
