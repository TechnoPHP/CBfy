-- Phase 02: tenant PROVISIONER account for LOCAL DEVELOPMENT and CI ONLY.
--
-- Used by `bin/cake tenant provision-dev` and the PHPUnit test-tenant setup to create
-- tenant databases (tnt_*) and their two accounts (<name>_app DML-only, <name>_mig DDL).
-- In production, tenant databases are created by the Onboarding app; this account must
-- NOT exist there.
--
-- Run as a MySQL admin account. The password is NOT stored in this file:
--
--   SET @prov_pw = '<TENANT_PROVISIONER_PASSWORD from config/.env>';
--   SOURCE D:/Installations/Apache24/htdocs/shopify/scripts/sql/phase02_create_tenant_provisioner.sql;
--
-- Privileges and why:
--   CREATE USER (global)            create/alter/drop the per-tenant accounts. NOTE: this is a
--                                   powerful privilege (it can alter any account), which is why
--                                   the account is dev/test only.
--   ALL ON `tnt\_%`.* WITH GRANT    create tnt_* databases and grant the tenant accounts their
--                                   (smaller) rights on them. No rights on any other database.

SET @sql = CONCAT('CREATE USER IF NOT EXISTS ''ecom_provisioner''@''localhost'' IDENTIFIED BY ', QUOTE(@prov_pw));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = CONCAT('ALTER USER ''ecom_provisioner''@''localhost'' IDENTIFIED BY ', QUOTE(@prov_pw));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

GRANT CREATE USER ON *.* TO 'ecom_provisioner'@'localhost';
GRANT ALL PRIVILEGES ON `tnt\_%`.* TO 'ecom_provisioner'@'localhost' WITH GRANT OPTION;

SET @prov_pw = NULL; SET @sql = NULL;

SHOW GRANTS FOR 'ecom_provisioner'@'localhost';
