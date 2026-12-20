-- Création des 7 bases de données et de l'utilisateur applicatif.
-- Ce script ne s'exécute qu'au premier démarrage du volume MySQL.
-- Les identifiants doivent rester alignés avec .env (DB_USERNAME / DB_PASSWORD).

CREATE DATABASE IF NOT EXISTS utilisateurs_db  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS marche_db        CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS catalogue_db     CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS commandes_db     CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS stock_ventes_db  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS livraison_db     CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS notifications_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Utilisateur unique des 7 services et de Liquibase.
-- mysql_native_password garantit la compatibilité du pilote JDBC embarqué par Liquibase
-- (pilote MariaDB) avec MySQL 8.0.
CREATE USER IF NOT EXISTS 'souk'@'%' IDENTIFIED WITH mysql_native_password BY 'souk_secret';
GRANT ALL PRIVILEGES ON utilisateurs_db.* TO 'souk'@'%';
GRANT ALL PRIVILEGES ON marche_db.*       TO 'souk'@'%';
GRANT ALL PRIVILEGES ON catalogue_db.*    TO 'souk'@'%';
GRANT ALL PRIVILEGES ON commandes_db.*    TO 'souk'@'%';
GRANT ALL PRIVILEGES ON stock_ventes_db.* TO 'souk'@'%';
GRANT ALL PRIVILEGES ON livraison_db.*    TO 'souk'@'%';
GRANT ALL PRIVILEGES ON notifications_db.* TO 'souk'@'%';
-- Lectures d'observabilité pour mysqld-exporter (PROCESS, REPLICATION CLIENT).
GRANT PROCESS, REPLICATION CLIENT, SELECT ON *.* TO 'souk'@'%';
FLUSH PRIVILEGES;
