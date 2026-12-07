/*M!999999\- enable the sandbox mode */ 
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `asset`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset` (
  `asset_ID` varchar(40) NOT NULL,
  `asset_name` varchar(100) NOT NULL,
  `asset_type` varchar(50) NOT NULL,
  `asset_category` varchar(20) NOT NULL DEFAULT 'main',
  `brand` varchar(50) DEFAULT NULL,
  `asset_cost` decimal(10,2) DEFAULT NULL,
  `asset_status` enum('Baik','Bermasalah','Dalam Penyelenggaraan','Dalam Gantian','Selesai','Dilupuskan') DEFAULT 'Baik',
  `date_received` date DEFAULT NULL,
  `Staff_ID` int(11) NOT NULL,
  `asset_m_grandtotal` decimal(14,2) NOT NULL DEFAULT 0.00,
  `asset_owner` varchar(100) DEFAULT NULL,
  `asset_sub_unit` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`asset_ID`),
  KEY `Staff_ID` (`Staff_ID`),
  CONSTRAINT `asset_ibfk_1` FOREIGN KEY (`Staff_ID`) REFERENCES `staff` (`Staff_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_disposals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_disposals` (
  `asset_ID` varchar(40) NOT NULL,
  `reason` text NOT NULL,
  `disposed_at` datetime NOT NULL,
  `disposed_by` int(11) DEFAULT NULL,
  `disposed_by_name` varchar(255) NOT NULL,
  PRIMARY KEY (`asset_ID`),
  KEY `asset_disposals_disposed_by_foreign` (`disposed_by`),
  CONSTRAINT `asset_disposals_asset_id_foreign` FOREIGN KEY (`asset_ID`) REFERENCES `asset` (`asset_ID`),
  CONSTRAINT `asset_disposals_disposed_by_foreign` FOREIGN KEY (`disposed_by`) REFERENCES `staff` (`Staff_ID`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_license`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_license` (
  `asset_license_ID` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `asset_ID` varchar(40) NOT NULL,
  `License_ID` int(11) NOT NULL,
  `tarikh_pasang` date DEFAULT curdate(),
  `renew_at` datetime DEFAULT NULL,
  `amount_paid` decimal(10,2) DEFAULT NULL,
  `license_expiration_date` date DEFAULT NULL,
  PRIMARY KEY (`asset_license_ID`),
  KEY `License_ID` (`License_ID`),
  KEY `asset_license_asset_license_lookup` (`asset_ID`,`License_ID`),
  CONSTRAINT `asset_license_ibfk_1` FOREIGN KEY (`asset_ID`) REFERENCES `asset` (`asset_ID`),
  CONSTRAINT `asset_license_ibfk_2` FOREIGN KEY (`License_ID`) REFERENCES `license` (`License_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` bigint(20) NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache_locks` (
  `key` varchar(255) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `expiration` bigint(20) NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `complaint`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `complaint` (
  `c_ID` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) NOT NULL,
  `department` varchar(100) NOT NULL,
  `c_title` varchar(150) NOT NULL,
  `c_description` text NOT NULL,
  `c_date` datetime DEFAULT current_timestamp(),
  `asset_ID` varchar(40) NOT NULL,
  `c_reporter_position` varchar(100) DEFAULT NULL,
  `c_damage_date` date DEFAULT NULL,
  PRIMARY KEY (`c_ID`),
  KEY `fk_complaint_asset` (`asset_ID`),
  CONSTRAINT `fk_complaint_asset` FOREIGN KEY (`asset_ID`) REFERENCES `asset` (`asset_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `failed_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `failed_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) NOT NULL,
  `connection` varchar(255) NOT NULL,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`),
  KEY `failed_jobs_connection_queue_failed_at_index` (`connection`,`queue`,`failed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `generated_reports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `generated_reports` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `form_type` varchar(30) NOT NULL,
  `snapshot` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`snapshot`)),
  `created_by` int(10) unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `job_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `job_batches` (
  `id` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `total_jobs` int(11) NOT NULL,
  `pending_jobs` int(11) NOT NULL,
  `failed_jobs` int(11) NOT NULL,
  `failed_job_ids` longtext NOT NULL,
  `options` mediumtext DEFAULT NULL,
  `cancelled_at` int(11) DEFAULT NULL,
  `created_at` int(11) NOT NULL,
  `finished_at` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` smallint(5) unsigned NOT NULL,
  `reserved_at` int(10) unsigned DEFAULT NULL,
  `available_at` int(10) unsigned NOT NULL,
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `license`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `license` (
  `License_ID` int(11) NOT NULL AUTO_INCREMENT,
  `license_name` varchar(100) NOT NULL,
  `license_status` enum('Aktif','Tamat Tempoh') DEFAULT 'Aktif',
  `license_price` decimal(10,2) DEFAULT NULL,
  `expiration_date` date DEFAULT NULL,
  PRIMARY KEY (`License_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `maintenance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `maintenance` (
  `m_ID` int(11) NOT NULL AUTO_INCREMENT,
  `c_ID` int(11) NOT NULL,
  `m_description` text DEFAULT NULL,
  `m_cost` decimal(10,2) DEFAULT NULL,
  `m_date` date DEFAULT NULL,
  `m_status` varchar(50) NOT NULL DEFAULT 'Baru',
  `asset_ID` varchar(40) NOT NULL,
  `Staff_ID` int(11) DEFAULT NULL,
  `m_type` enum('ringan','berat') NOT NULL DEFAULT 'ringan',
  `staff_review` text DEFAULT NULL,
  `staff_review_by` int(11) DEFAULT NULL,
  `previous_m_total` decimal(14,2) DEFAULT NULL,
  `estimated_m_cost` decimal(10,2) DEFAULT NULL,
  PRIMARY KEY (`m_ID`),
  KEY `asset_ID` (`asset_ID`),
  KEY `Staff_ID` (`Staff_ID`),
  KEY `fk_maintenance_complaint` (`c_ID`),
  KEY `maintenance_staff_review_by_foreign` (`staff_review_by`),
  CONSTRAINT `fk_maintenance_complaint` FOREIGN KEY (`c_ID`) REFERENCES `complaint` (`c_ID`) ON DELETE CASCADE,
  CONSTRAINT `maintenance_ibfk_1` FOREIGN KEY (`asset_ID`) REFERENCES `asset` (`asset_ID`),
  CONSTRAINT `maintenance_ibfk_2` FOREIGN KEY (`Staff_ID`) REFERENCES `staff` (`Staff_ID`),
  CONSTRAINT `maintenance_staff_review_by_foreign` FOREIGN KEY (`staff_review_by`) REFERENCES `staff` (`Staff_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `maintenance_status_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `maintenance_status_history` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `maintenance_id` int(11) NOT NULL,
  `status_from` varchar(50) DEFAULT NULL,
  `status_to` varchar(50) NOT NULL,
  `scheduled_date_from` date DEFAULT NULL,
  `scheduled_date_to` date DEFAULT NULL,
  `Staff_ID` int(11) DEFAULT NULL,
  `changed_at` datetime NOT NULL,
  `change_type` varchar(30) DEFAULT NULL,
  `m_date_from` date DEFAULT NULL,
  `m_date_to` date DEFAULT NULL,
  `m_cost_from` decimal(10,2) DEFAULT NULL,
  `m_cost_to` decimal(10,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `maintenance_status_history_maintenance_id_changed_at_index` (`maintenance_id`,`changed_at`),
  KEY `maintenance_status_history_staff_id_foreign` (`Staff_ID`),
  CONSTRAINT `maintenance_status_history_maintenance_id_foreign` FOREIGN KEY (`maintenance_id`) REFERENCES `maintenance` (`m_ID`),
  CONSTRAINT `maintenance_status_history_staff_id_foreign` FOREIGN KEY (`Staff_ID`) REFERENCES `staff` (`Staff_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `network`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `network` (
  `network_ID` int(11) NOT NULL AUTO_INCREMENT,
  `ip_address` varchar(45) DEFAULT NULL,
  `hardware_type` varchar(100) NOT NULL,
  `hardware_status` enum('Baik','Bermasalah','Dalam Penyelenggaraan','Dalam Gantian','Selesai','Dilupuskan') DEFAULT 'Baik',
  `asset_ID` varchar(40) NOT NULL,
  `hardware_price` decimal(10,2) DEFAULT NULL,
  PRIMARY KEY (`network_ID`),
  UNIQUE KEY `asset_ID` (`asset_ID`),
  CONSTRAINT `network_ibfk_1` FOREIGN KEY (`asset_ID`) REFERENCES `asset` (`asset_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notice`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notice` (
  `Notice_ID` int(11) NOT NULL AUTO_INCREMENT,
  `Notice_name` varchar(150) NOT NULL,
  `Notice_Description` text DEFAULT NULL,
  `Notice_type` varchar(15) DEFAULT NULL,
  `Notice_date` datetime DEFAULT NULL,
  `createdBy` int(11) NOT NULL,
  PRIMARY KEY (`Notice_ID`),
  KEY `createdBy` (`createdBy`),
  CONSTRAINT `notice_ibfk_1` FOREIGN KEY (`createdBy`) REFERENCES `staff` (`Staff_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notice_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notice_attachments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `Notice_ID` int(11) NOT NULL,
  `path` varchar(255) NOT NULL,
  `original_name` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `notice_attachments_notice_id_foreign` (`Notice_ID`),
  CONSTRAINT `notice_attachments_notice_id_foreign` FOREIGN KEY (`Notice_ID`) REFERENCES `notice` (`Notice_ID`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification` (
  `Notification_ID` int(11) NOT NULL AUTO_INCREMENT,
  `Notification_title` varchar(150) DEFAULT NULL,
  `Notification_desc` varchar(255) DEFAULT NULL,
  `notification_date` datetime DEFAULT current_timestamp(),
  `asset_ID` varchar(40) DEFAULT NULL,
  `c_ID` int(11) DEFAULT NULL,
  PRIMARY KEY (`Notification_ID`),
  KEY `asset_ID` (`asset_ID`),
  KEY `fk_notification_complaint` (`c_ID`),
  CONSTRAINT `fk_notification_complaint` FOREIGN KEY (`c_ID`) REFERENCES `complaint` (`c_ID`) ON DELETE CASCADE,
  CONSTRAINT `notification_ibfk_1` FOREIGN KEY (`asset_ID`) REFERENCES `asset` (`asset_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `password_reset_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `servers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `servers` (
  `server_ID` int(11) NOT NULL AUTO_INCREMENT,
  `server_name` varchar(100) NOT NULL,
  `server_status` enum('Baik','Bermasalah','Dalam Penyelenggaraan','Dalam Gantian','Selesai','Dilupuskan') DEFAULT 'Baik',
  `receive_date` date DEFAULT NULL,
  `server_performance` enum('Baik','Sederhana','Kritikal') DEFAULT 'Baik',
  `last_update` datetime DEFAULT NULL,
  `server_OS` varchar(50) DEFAULT NULL,
  `server_cost` decimal(10,2) DEFAULT NULL,
  `asset_ID` varchar(40) NOT NULL,
  PRIMARY KEY (`server_ID`),
  UNIQUE KEY `asset_ID` (`asset_ID`),
  CONSTRAINT `servers_ibfk_1` FOREIGN KEY (`asset_ID`) REFERENCES `asset` (`asset_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `sessions` (
  `id` varchar(255) NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `payload` longtext NOT NULL,
  `last_activity` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `staff` (
  `Staff_ID` int(11) NOT NULL AUTO_INCREMENT,
  `Staff_Name` varchar(100) NOT NULL,
  `Staff_Password` varchar(80) NOT NULL,
  `Staff_Position` varchar(50) DEFAULT NULL,
  `Email` varchar(80) DEFAULT NULL,
  `PhoneNo` varchar(15) DEFAULT NULL,
  `Staff_Status` enum('Aktif','Tidak Aktif') DEFAULT 'Aktif',
  `Staff_Role` enum('Pentadbir Utama','Pentadbir','Staf') NOT NULL DEFAULT 'Staf',
  `PhoneNoNormalized` varchar(15) GENERATED ALWAYS AS (replace(replace(`PhoneNo`,' ',''),'-','')) VIRTUAL,
  PRIMARY KEY (`Staff_ID`),
  UNIQUE KEY `staff_email_unique` (`Email`),
  UNIQUE KEY `staff_phone_normalized_unique` (`PhoneNoNormalized`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_login_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `staff_login_history` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `Staff_ID` int(11) NOT NULL,
  `login_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `logout_at` timestamp NULL DEFAULT NULL,
  `logout_reason` varchar(32) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `staff_login_history_staff_id_login_at_index` (`Staff_ID`,`login_at`),
  CONSTRAINT `staff_login_history_staff_id_foreign` FOREIGN KEY (`Staff_ID`) REFERENCES `staff` (`Staff_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_notice`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `staff_notice` (
  `Staff_ID` int(11) NOT NULL,
  `Notice_ID` int(11) NOT NULL,
  `isRead` enum('Belum Dibaca','Dibaca') DEFAULT 'Belum Dibaca',
  PRIMARY KEY (`Staff_ID`,`Notice_ID`),
  KEY `Notice_ID` (`Notice_ID`),
  CONSTRAINT `staff_notice_ibfk_1` FOREIGN KEY (`Staff_ID`) REFERENCES `staff` (`Staff_ID`),
  CONSTRAINT `staff_notice_ibfk_2` FOREIGN KEY (`Notice_ID`) REFERENCES `notice` (`Notice_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_notification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `staff_notification` (
  `Staff_ID` int(11) NOT NULL,
  `Notification_ID` int(11) NOT NULL,
  `read_at` datetime DEFAULT NULL,
  PRIMARY KEY (`Staff_ID`,`Notification_ID`),
  KEY `Notification_ID` (`Notification_ID`),
  CONSTRAINT `staff_notification_ibfk_1` FOREIGN KEY (`Staff_ID`) REFERENCES `staff` (`Staff_ID`),
  CONSTRAINT `staff_notification_ibfk_2` FOREIGN KEY (`Notification_ID`) REFERENCES `notification` (`Notification_ID`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

/*M!999999\- enable the sandbox mode */ 
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (1,'0001_01_01_000000_create_users_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (2,'0001_01_01_000001_create_cache_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (3,'0001_01_01_000002_create_jobs_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (4,'2026_10_05_092935_change_notice_date_to_datetime',2);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (5,'2026_10_07_121849_drop_c_id_from_asset_table',3);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (6,'2026_10_07_122556_add_completed_status_to_asset_status_enum',4);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (7,'2026_10_07_144402_create_notice_attachments_table',5);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (8,'2026_10_07_154952_add_original_name_to_notice_attachments_table',6);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (9,'2026_10_08_090338_add_problem_and_replacement_statuses_to_asset_status_enum',7);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (10,'2026_10_08_114338_drop_license_id_foreign_key_from_notification_table',8);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (11,'2026_10_11_152826_add_scheduling_and_audit_fields_to_maintenance_table',9);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (12,'2026_10_11_153257_clarify_technician_review_audit_snapshots',10);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (13,'2026_10_11_153434_preserve_staff_references_in_maintenance_status_history',11);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (14,'2026_10_11_154931_drop_technician_review_fields',12);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (15,'2026_10_12_084516_add_asset_category_to_asset_table',13);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (18,'2026_10_15_111915_add_maintenance_type_to_maintenance_table',14);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (19,'2026_10_15_113145_rename_maintenance_type_to_m_type_and_use_ringan',15);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (20,'2026_10_15_115454_add_m_grandtotal_and_remove_scheduled_date_from_maintenance',16);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (21,'2026_10_15_125430_rename_m_grandtotal_to_asset_m_grandtotal_on_asset_table',17);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (22,'2026_10_15_141415_add_renew_at_to_asset_license_table',18);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (23,'2026_10_15_141416_require_complaint_for_maintenance_records',18);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (24,'2026_10_13_142721_change_network_hardware_type_to_string',19);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (25,'2026_10_19_114916_add_amount_paid_to_asset_license_table',19);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (26,'2026_10_19_121213_drop_amount_paid_from_asset_license_table',20);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (27,'2026_10_19_145119_add_amount_paid_to_asset_license_table',21);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (28,'2026_10_20_140727_update_server_status_enum_to_match_asset_status',22);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (29,'2026_10_21_084834_add_hardware_price_to_network_table',23);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (30,'2026_10_21_095948_sync_network_hardware_price_with_asset_cost',24);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (31,'2026_10_21_143148_add_maintenace_details_to_status_history_table',25);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (32,'2026_10_21_145419_rename_m_cost_from_column_in_maintenance_status_history_table',26);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (33,'2026_10_21_161332_expand_network_hardware_status_enum',27);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (34,'2026_10_25_090932_change_renew_at_to_datetime_on_asset_license_table',28);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (35,'2026_10_27_115711_add_staff_review_fields_to_maintenance_table',29);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (36,'2026_10_28_160840_create_staff_login_history_table',30);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (37,'2026_10_29_110947_add_logout_reason_and_activity_to_staff_login_history_table',31);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (38,'2026_10_29_113957_drop_last_activity_at_from_staff_login_history_table',32);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (39,'2026_10_29_115116_remove_auto_update_from_staff_login_history_login_at_column',33);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (40,'2026_10_29_115543_set_explicit_default_for_staff_login_history_login_at',34);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (41,'2026_11_01_085547_add_owner_and_unit_to_asset_table',35);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (42,'2026_11_01_102009_remove_obsolete_asset_statuses',36);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (43,'2026_11_10_121547_add_kew_pa_10_fields_to_complaint_and_maintenance_tables',37);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (44,'2026_11_15_115222_add_license_expiration_date_to_asset_license_table',38);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (45,'2026_11_15_115225_widen_ip_address_on_network_table',38);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (46,'2026_11_15_123516_update_server_asset_type_to_pelayan',39);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (47,'2026_11_16_121226_create_generated_reports_table',40);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (48,'2026_11_18_084238_create_asset_disposals_table',41);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (49,'2026_11_18_115501_add_role_to_staff_table',42);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (50,'2026_11_22_111807_add_unique_contact_indexes_to_staff_table',43);
