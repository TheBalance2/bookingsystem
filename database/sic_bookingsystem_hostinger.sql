-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: 127.0.0.1    Database: sic_bookingsystem
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `activity_logs`
--

DROP TABLE IF EXISTS `activity_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `activity_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `actor_user_id` bigint(20) unsigned DEFAULT NULL,
  `actor_uid` varchar(64) NOT NULL,
  `actor_email` varchar(191) NOT NULL,
  `actor_name` varchar(191) NOT NULL,
  `actor_role` varchar(50) NOT NULL,
  `action` varchar(100) NOT NULL,
  `category` varchar(100) NOT NULL,
  `target_id` varchar(100) DEFAULT NULL,
  `target_label` varchar(255) DEFAULT NULL,
  `details` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`details`)),
  `month_key` char(7) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `activity_logs_actor_user_id_foreign` (`actor_user_id`),
  KEY `activity_logs_month_key_index` (`month_key`),
  KEY `activity_logs_created_at_index` (`created_at`),
  CONSTRAINT `activity_logs_actor_user_id_foreign` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `activity_logs`
--

LOCK TABLES `activity_logs` WRITE;
/*!40000 ALTER TABLE `activity_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `activity_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `booking_equipments`
--

DROP TABLE IF EXISTS `booking_equipments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `booking_equipments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `booking_id` bigint(20) unsigned NOT NULL,
  `equipment_id` bigint(20) unsigned DEFAULT NULL,
  `item_name` varchar(150) NOT NULL,
  `quantity` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `booking_equipments_booking_id_foreign` (`booking_id`),
  KEY `booking_equipments_equipment_id_foreign` (`equipment_id`),
  CONSTRAINT `booking_equipments_booking_id_foreign` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `booking_equipments_equipment_id_foreign` FOREIGN KEY (`equipment_id`) REFERENCES `equipments` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `booking_equipments`
--

LOCK TABLES `booking_equipments` WRITE;
/*!40000 ALTER TABLE `booking_equipments` DISABLE KEYS */;
/*!40000 ALTER TABLE `booking_equipments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `booking_vehicles`
--

DROP TABLE IF EXISTS `booking_vehicles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `booking_vehicles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `booking_id` bigint(20) unsigned NOT NULL,
  `vehicle_id` bigint(20) unsigned DEFAULT NULL,
  `vehicle_name` varchar(150) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `booking_vehicles_booking_id_foreign` (`booking_id`),
  KEY `booking_vehicles_vehicle_id_foreign` (`vehicle_id`),
  CONSTRAINT `booking_vehicles_booking_id_foreign` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `booking_vehicles_vehicle_id_foreign` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `booking_vehicles`
--

LOCK TABLES `booking_vehicles` WRITE;
/*!40000 ALTER TABLE `booking_vehicles` DISABLE KEYS */;
/*!40000 ALTER TABLE `booking_vehicles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bookings`
--

DROP TABLE IF EXISTS `bookings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bookings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `legacy_doc_id` varchar(100) DEFAULT NULL,
  `reference_id` varchar(60) NOT NULL,
  `user_type` enum('Internal','External') NOT NULL,
  `facility_id` bigint(20) unsigned DEFAULT NULL,
  `classroom_id` bigint(20) unsigned DEFAULT NULL,
  `department_id` bigint(20) unsigned DEFAULT NULL,
  `assigned_driver_id` bigint(20) unsigned DEFAULT NULL,
  `requester_user_id` bigint(20) unsigned DEFAULT NULL,
  `created_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `middle_initial` varchar(20) NOT NULL DEFAULT 'N/A',
  `name` varchar(255) DEFAULT NULL,
  `contact_person` varchar(255) DEFAULT NULL,
  `department` varchar(200) DEFAULT NULL,
  `parent_department` varchar(150) DEFAULT NULL,
  `college_school` varchar(200) DEFAULT NULL,
  `office_head` varchar(200) DEFAULT NULL,
  `position` varchar(150) DEFAULT NULL,
  `employee_id` varchar(100) DEFAULT NULL,
  `agency_type` varchar(150) DEFAULT NULL,
  `agency_name` varchar(200) DEFAULT NULL,
  `office_name` varchar(200) DEFAULT NULL,
  `organization` varchar(255) DEFAULT NULL,
  `contact_number` varchar(30) NOT NULL,
  `email` varchar(191) NOT NULL,
  `address` text DEFAULT NULL,
  `short_address` varchar(500) DEFAULT NULL,
  `address_details` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`address_details`)),
  `facility_name` varchar(150) DEFAULT NULL,
  `classroom_name` varchar(150) DEFAULT NULL,
  `destination` text DEFAULT NULL,
  `assigned_driver_name` varchar(150) DEFAULT NULL,
  `assigned_driver_phone` varchar(30) DEFAULT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `start_time` varchar(10) NOT NULL,
  `end_time` varchar(10) NOT NULL,
  `num_persons` int(10) unsigned NOT NULL DEFAULT 1,
  `purpose` text NOT NULL,
  `other_equipment` text DEFAULT NULL,
  `considerations` text DEFAULT NULL,
  `date_submitted` varchar(50) DEFAULT NULL,
  `status` enum('Pending','Pending Payment','Payment Under Review','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `denial_reason` text DEFAULT NULL,
  `denied_at` timestamp NULL DEFAULT NULL,
  `archived` tinyint(1) NOT NULL DEFAULT 0,
  `archived_at` timestamp NULL DEFAULT NULL,
  `archived_by` varchar(200) DEFAULT NULL,
  `archive_year` smallint(5) unsigned DEFAULT NULL,
  `has_letter_of_intent` tinyint(1) NOT NULL DEFAULT 0,
  `letter_of_intent_file_name` varchar(255) DEFAULT NULL,
  `letter_of_intent_path` varchar(500) DEFAULT NULL,
  `has_receipt` tinyint(1) NOT NULL DEFAULT 0,
  `receipt_path` varchar(500) DEFAULT NULL,
  `receipt_uploaded_at` timestamp NULL DEFAULT NULL,
  `is_special_booking` tinyint(1) NOT NULL DEFAULT 0,
  `created_by_admin` varchar(200) DEFAULT NULL,
  `pdf_form_token` longtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `bookings_reference_id_unique` (`reference_id`),
  UNIQUE KEY `bookings_legacy_doc_id_unique` (`legacy_doc_id`),
  KEY `bookings_facility_id_foreign` (`facility_id`),
  KEY `bookings_classroom_id_foreign` (`classroom_id`),
  KEY `bookings_department_id_foreign` (`department_id`),
  KEY `bookings_assigned_driver_id_foreign` (`assigned_driver_id`),
  KEY `bookings_created_by_user_id_foreign` (`created_by_user_id`),
  KEY `bookings_reference_id_email_index` (`reference_id`,`email`),
  KEY `bookings_email_index` (`email`),
  KEY `bookings_start_date_index` (`start_date`),
  KEY `bookings_end_date_index` (`end_date`),
  KEY `bookings_status_index` (`status`),
  KEY `bookings_denied_at_index` (`denied_at`),
  KEY `bookings_archived_index` (`archived`),
  KEY `bookings_requester_user_id_index` (`requester_user_id`),
  CONSTRAINT `bookings_assigned_driver_id_foreign` FOREIGN KEY (`assigned_driver_id`) REFERENCES `drivers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bookings_classroom_id_foreign` FOREIGN KEY (`classroom_id`) REFERENCES `classrooms` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bookings_created_by_user_id_foreign` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bookings_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bookings_facility_id_foreign` FOREIGN KEY (`facility_id`) REFERENCES `facilities` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bookings_requester_user_id_foreign` FOREIGN KEY (`requester_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bookings`
--

LOCK TABLES `bookings` WRITE;
/*!40000 ALTER TABLE `bookings` DISABLE KEYS */;
/*!40000 ALTER TABLE `bookings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cache`
--

DROP TABLE IF EXISTS `cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cache`
--

LOCK TABLES `cache` WRITE;
/*!40000 ALTER TABLE `cache` DISABLE KEYS */;
/*!40000 ALTER TABLE `cache` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cache_locks`
--

DROP TABLE IF EXISTS `cache_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cache_locks` (
  `key` varchar(255) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cache_locks`
--

LOCK TABLES `cache_locks` WRITE;
/*!40000 ALTER TABLE `cache_locks` DISABLE KEYS */;
/*!40000 ALTER TABLE `cache_locks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `classrooms`
--

DROP TABLE IF EXISTS `classrooms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `classrooms` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `capacity` varchar(100) DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `classrooms`
--

LOCK TABLES `classrooms` WRITE;
/*!40000 ALTER TABLE `classrooms` DISABLE KEYS */;
INSERT INTO `classrooms` VALUES (1,'Room 101','40 seats','Active',0,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(2,'Room 102','40 seats','Active',1,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(3,'Room 201','50 seats','Active',2,'2026-12-13 00:14:42','2026-12-13 00:14:42');
/*!40000 ALTER TABLE `classrooms` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `departments`
--

DROP TABLE IF EXISTS `departments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `departments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `category` varchar(100) NOT NULL,
  `name` varchar(200) NOT NULL,
  `head_name` varchar(200) DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `departments`
--

LOCK TABLES `departments` WRITE;
/*!40000 ALTER TABLE `departments` DISABLE KEYS */;
INSERT INTO `departments` VALUES (1,'College','School of Education','','Active',0,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(2,'College','School of Business Administration','','Active',1,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(3,'College','School of Office Administration','','Active',2,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(4,'College','School of Information Technology','','Active',3,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(5,'College','School of Accountancy','','Active',4,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(6,'College','School of Nursing','','Active',5,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(7,'College','School of Midwifery','','Active',6,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(8,'College','School of Arts & Sciences','','Active',7,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(9,'College','School of Engineering','','Active',8,'2026-12-13 00:14:42','2026-12-13 00:14:42');
/*!40000 ALTER TABLE `departments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `drivers`
--

DROP TABLE IF EXISTS `drivers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `drivers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `phone` varchar(30) NOT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `drivers`
--

LOCK TABLES `drivers` WRITE;
/*!40000 ALTER TABLE `drivers` DISABLE KEYS */;
INSERT INTO `drivers` VALUES (1,'Juan Dela Cruz','09171234567','Active',0,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(2,'Pedro Penduko','09189876543','Active',1,'2026-12-13 00:14:42','2026-12-13 00:14:42');
/*!40000 ALTER TABLE `drivers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `equipments`
--

DROP TABLE IF EXISTS `equipments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `equipments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `visibility` enum('both','internal','external') NOT NULL DEFAULT 'both',
  `max_qty` int(10) unsigned DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `equipments`
--

LOCK TABLES `equipments` WRITE;
/*!40000 ALTER TABLE `equipments` DISABLE KEYS */;
INSERT INTO `equipments` VALUES (1,'Tables','both',NULL,'Active',0,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(2,'Chairs','both',NULL,'Active',1,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(3,'Tools','both',NULL,'Active',2,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(4,'Computer/Laptop','both',NULL,'Active',3,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(5,'Projector','both',NULL,'Active',4,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(6,'Sound System','both',NULL,'Active',5,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(7,'Microphone','both',NULL,'Active',6,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(8,'Whiteboard','both',NULL,'Active',7,'2026-12-13 00:14:42','2026-12-13 00:14:42');
/*!40000 ALTER TABLE `equipments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `facilities`
--

DROP TABLE IF EXISTS `facilities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `facilities` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `capacity` varchar(100) DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `visibility` enum('both','internal','external') NOT NULL DEFAULT 'both',
  `amenities` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`amenities`)),
  `thumbnail_path` varchar(500) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `facilities`
--

LOCK TABLES `facilities` WRITE;
/*!40000 ALTER TABLE `facilities` DISABLE KEYS */;
INSERT INTO `facilities` VALUES (1,'Gymnasium','Full-size indoor court for sports events, P.E. classes, and large gatherings. Seats up to 500.','500 seats','Active','both','[]',NULL,0,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(2,'Chapel','Air-conditioned chapel with professional sound system. Seats 100.','100 seats','Active','both','[]',NULL,1,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(3,'Guest House/College H.E','Versatile space ideal for seminars, workshops, and medium-sized events. Capacity: 30.','30','Active','both','[]',NULL,2,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(4,'Field/Oval','Outdoor open field for sports, training, and institutional events.','—','Active','both','[]',NULL,3,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(5,'Conference Room','Professional meeting room with video conferencing equipment. Seats up to 40.','40 seats','Active','both','[]',NULL,4,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(6,'Classroom','Standard academic classrooms available for classes, review sessions, and group activities.','40 seats','Active','both','[]',NULL,5,'2026-12-13 00:14:42','2026-12-13 00:14:42');
/*!40000 ALTER TABLE `facilities` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `facility_images`
--

DROP TABLE IF EXISTS `facility_images`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `facility_images` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `facility_id` bigint(20) unsigned NOT NULL,
  `image_path` varchar(500) NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `facility_images_facility_id_foreign` (`facility_id`),
  CONSTRAINT `facility_images_facility_id_foreign` FOREIGN KEY (`facility_id`) REFERENCES `facilities` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `facility_images`
--

LOCK TABLES `facility_images` WRITE;
/*!40000 ALTER TABLE `facility_images` DISABLE KEYS */;
/*!40000 ALTER TABLE `facility_images` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `migrations`
--

DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `migrations`
--

LOCK TABLES `migrations` WRITE;
/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES (1,'0001_01_01_000000_create_users_table',1),(2,'0001_01_01_000001_create_cache_table',1),(3,'2026_12_08_000001_create_catalog_tables',1),(4,'2026_12_08_000002_create_bookings_tables',1),(5,'2026_12_08_000003_create_activity_logs_and_settings_tables',1),(6,'2026_12_10_000001_add_requester_profiles_and_booking_owner',1);
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `password_reset_tokens`
--

DROP TABLE IF EXISTS `password_reset_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `password_reset_tokens`
--

LOCK TABLES `password_reset_tokens` WRITE;
/*!40000 ALTER TABLE `password_reset_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `password_reset_tokens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `requester_profiles`
--

DROP TABLE IF EXISTS `requester_profiles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `requester_profiles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `requester_type` enum('Internal','External') NOT NULL DEFAULT 'Internal',
  `department_id` bigint(20) unsigned DEFAULT NULL,
  `department` varchar(200) DEFAULT NULL,
  `parent_department` varchar(150) DEFAULT NULL,
  `college_school` varchar(200) DEFAULT NULL,
  `office_head` varchar(200) DEFAULT NULL,
  `employee_id` varchar(100) DEFAULT NULL,
  `agency_type` varchar(150) DEFAULT NULL,
  `agency_name` varchar(200) DEFAULT NULL,
  `office_name` varchar(200) DEFAULT NULL,
  `organization` varchar(255) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `short_address` varchar(500) DEFAULT NULL,
  `address_details` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`address_details`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `requester_profiles_user_id_unique` (`user_id`),
  KEY `requester_profiles_department_id_foreign` (`department_id`),
  CONSTRAINT `requester_profiles_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `requester_profiles_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `requester_profiles`
--

LOCK TABLES `requester_profiles` WRITE;
/*!40000 ALTER TABLE `requester_profiles` DISABLE KEYS */;
INSERT INTO `requester_profiles` VALUES (1,3,'Internal',4,'School of Information Technology','College','School of Information Technology','','SIC-EMP-001',NULL,NULL,NULL,NULL,'San Isidro College Impalambong Malaybalay City Bukidnon','San Isidro College, Malaybalay City',NULL,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(2,4,'External',NULL,NULL,NULL,NULL,NULL,NULL,'Local Government Unit (LGU)','CITY GOVERNMENT OF MALAYBALAY','CITY YOUTH OFFICE','CITY GOVERNMENT OF MALAYBALAY - CITY YOUTH OFFICE','Brgy. Sumpong, Malaybalay City, Bukidnon, Region X (Northern Mindanao)','Brgy. Sumpong, Malaybalay City','{\"region\":\"Region X (Northern Mindanao)\",\"province\":\"Bukidnon\",\"city\":\"Malaybalay City\",\"barangay\":\"Sumpong\",\"street\":\"Poblacion\"}','2026-12-13 00:14:42','2026-12-13 00:14:42');
/*!40000 ALTER TABLE `requester_profiles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sessions`
--

DROP TABLE IF EXISTS `sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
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

--
-- Dumping data for table `sessions`
--

LOCK TABLES `sessions` WRITE;
/*!40000 ALTER TABLE `sessions` DISABLE KEYS */;
/*!40000 ALTER TABLE `sessions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `settings`
--

DROP TABLE IF EXISTS `settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `settings` (
  `key` varchar(64) NOT NULL,
  `value` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`value`)),
  `updated_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`key`),
  KEY `settings_updated_by_user_id_foreign` (`updated_by_user_id`),
  CONSTRAINT `settings_updated_by_user_id_foreign` FOREIGN KEY (`updated_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `settings`
--

LOCK TABLES `settings` WRITE;
/*!40000 ALTER TABLE `settings` DISABLE KEYS */;
INSERT INTO `settings` VALUES ('bookingId','{\"prefix\":\"SIC\",\"year\":\"2026\",\"nextSequence\":1}',1,'2026-12-13 00:14:42'),('signatories','{\"facilitiesInCharge\":\"\",\"comptroller\":\"\",\"generalAdminCoordinator\":\"\",\"vpAdminFinance\":\"\",\"ficContactEmail\":\"rgantalao@sic.edu.ph\"}',1,'2026-12-13 00:14:42'),('system','{\"testingMode\":true}',1,'2026-12-13 00:14:42');
/*!40000 ALTER TABLE `settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(191) NOT NULL,
  `password` varchar(255) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_initial` varchar(20) NOT NULL DEFAULT 'N/A',
  `full_name` varchar(255) NOT NULL,
  `contact_number` varchar(30) NOT NULL,
  `position` varchar(150) NOT NULL,
  `role` enum('admin','facility_incharge','requester') NOT NULL DEFAULT 'facility_incharge',
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `last_login_at` timestamp NULL DEFAULT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  KEY `users_created_by_user_id_foreign` (`created_by_user_id`),
  CONSTRAINT `users_created_by_user_id_foreign` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'admin@sic.edu.ph','$2y$12$V6pw3pCe.jZ5sBlOWWU1Pe5Nk0NmMQeWbgbt1umuOvuvtxLxpCXUu','ADMINISTRATOR','SYSTEM','N/A','ADMINISTRATOR, SYSTEM','09170000001','System Administrator','admin','Active',NULL,NULL,NULL,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(2,'fic@sic.edu.ph','$2y$12$xlJwH1ePrAuKDj/EGHonxOafQKZl1.ExVJ8fzsNtA.a.VlvIxD.E6','IN-CHARGE','FACILITY','N/A','IN-CHARGE, FACILITY','09170000002','Facility-In-Charge','facility_incharge','Active',1,NULL,NULL,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(3,'requester.internal@sic.edu.ph','$2y$12$VKq/osqTrkcGkBnQRxk0MOvC23ePTzqj7wtiwbwYkqWALWdHr4/Ui','DELA CRUZ','JUAN','N/A','DELA CRUZ, JUAN','09170000003','Faculty','requester','Active',NULL,NULL,NULL,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(4,'requester.external@example.com','$2y$12$JIyW7i9hCqOFUQ8uQQbZZulo7haOp4pBuQ.q6qoRZ4I/rq9Gu1cuy','SANTOS','MARIA','N/A','SANTOS, MARIA','09170000004','Coordinator','requester','Active',NULL,NULL,NULL,'2026-12-13 00:14:42','2026-12-13 00:14:42');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vehicles`
--

DROP TABLE IF EXISTS `vehicles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `capacity` varchar(100) DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vehicles`
--

LOCK TABLES `vehicles` WRITE;
/*!40000 ALTER TABLE `vehicles` DISABLE KEYS */;
INSERT INTO `vehicles` VALUES (1,'Toyota Grandia Van','Air-conditioned passenger van. Great for small groups.','15 seats','Active',0,'2026-12-13 00:14:42','2026-12-13 00:14:42'),(2,'KIA Utility Van','Utility van for small group trips and transport needs.','15 seats','Active',1,'2026-12-13 00:14:42','2026-12-13 00:14:42');
/*!40000 ALTER TABLE `vehicles` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-13  8:15:11
