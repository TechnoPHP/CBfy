-- Phase 01: core (non-tenant) databases and users for LOCAL DEVELOPMENT.
--
-- Run as a MySQL admin account. Passwords are NOT stored in this file.
-- From the mysql client:
--
--   SET @app_pw = '<choose a strong password>';
--   SET @mig_pw = '<choose a different strong password>';
--   SOURCE D:/Installations/Apache24/htdocs/shopify/scripts/sql/phase01_create_core_databases.sql;
--
-- Then put the same values into config/.env (git-ignored):
--   DB_PASSWORD=<@app_pw>   DB_MIGRATOR_PASSWORD=<@mig_pw>   DB_TEST_PASSWORD=<@mig_pw>
--
-- Users:
--   ecom_app       runtime user: row access (DML) only, dev core DB only
--   ecom_migrator  schema user: DDL + DML on dev core DB (migrations) and test DB (fixtures)
-- Neither user receives GRANT OPTION or any global privilege.

CREATE DATABASE IF NOT EXISTS ecommerce_core_dev  CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE DATABASE IF NOT EXISTS ecommerce_core_test CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;

SET @sql = CONCAT('CREATE USER IF NOT EXISTS ''ecom_app''@''localhost'' IDENTIFIED BY ', QUOTE(@app_pw));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = CONCAT('CREATE USER IF NOT EXISTS ''ecom_migrator''@''localhost'' IDENTIFIED BY ', QUOTE(@mig_pw));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

GRANT SELECT, INSERT, UPDATE, DELETE ON ecommerce_core_dev.* TO 'ecom_app'@'localhost';

GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES,
      CREATE VIEW, SHOW VIEW, LOCK TABLES
  ON ecommerce_core_dev.*  TO 'ecom_migrator'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES,
      CREATE VIEW, SHOW VIEW, LOCK TABLES
  ON ecommerce_core_test.* TO 'ecom_migrator'@'localhost';

SET @app_pw = NULL; SET @mig_pw = NULL; SET @sql = NULL;

SHOW GRANTS FOR 'ecom_app'@'localhost';
SHOW GRANTS FOR 'ecom_migrator'@'localhost';
