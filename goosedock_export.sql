-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: goosedock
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
-- Table structure for table `accepted_deals`
--

DROP TABLE IF EXISTS `accepted_deals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `accepted_deals` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `tender_id` int(10) unsigned NOT NULL,
  `bid_id` int(10) unsigned NOT NULL,
  `client_id` int(10) unsigned NOT NULL,
  `agency_id` int(10) unsigned NOT NULL,
  `admin_approved` tinyint(1) NOT NULL DEFAULT 0,
  `client_paid` tinyint(1) NOT NULL DEFAULT 0,
  `agency_paid` tinyint(1) NOT NULL DEFAULT 0,
  `revealed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `bid_id` (`bid_id`),
  KEY `fk_deals_tender` (`tender_id`),
  KEY `fk_deals_client` (`client_id`),
  KEY `fk_deals_agency` (`agency_id`),
  CONSTRAINT `fk_deals_agency` FOREIGN KEY (`agency_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_deals_bid` FOREIGN KEY (`bid_id`) REFERENCES `bids` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_deals_client` FOREIGN KEY (`client_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_deals_tender` FOREIGN KEY (`tender_id`) REFERENCES `tenders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `accepted_deals`
--

LOCK TABLES `accepted_deals` WRITE;
/*!40000 ALTER TABLE `accepted_deals` DISABLE KEYS */;
/*!40000 ALTER TABLE `accepted_deals` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `admin_notification_recipients`
--

DROP TABLE IF EXISTS `admin_notification_recipients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admin_notification_recipients` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `notification_id` int(10) unsigned NOT NULL,
  `client_id` int(10) unsigned NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `is_dismissed` tinyint(1) NOT NULL DEFAULT 0,
  `read_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_anr` (`notification_id`,`client_id`),
  KEY `idx_anr_client` (`client_id`,`is_read`,`is_dismissed`),
  CONSTRAINT `fk_anr_client` FOREIGN KEY (`client_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_anr_notif` FOREIGN KEY (`notification_id`) REFERENCES `admin_notifications` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admin_notification_recipients`
--

LOCK TABLES `admin_notification_recipients` WRITE;
/*!40000 ALTER TABLE `admin_notification_recipients` DISABLE KEYS */;
INSERT INTO `admin_notification_recipients` VALUES (1,1,8,1,0,'2026-06-18 18:48:17'),(2,2,8,1,0,'2026-06-18 18:48:17'),(3,2,9,0,0,NULL),(4,2,10,0,0,NULL),(5,3,8,1,0,'2026-06-18 18:48:17'),(6,4,8,1,0,'2026-06-18 18:48:17'),(7,4,9,0,0,NULL),(8,4,10,0,0,NULL),(9,5,2,0,0,NULL),(10,6,8,1,0,'2026-06-18 18:48:17'),(11,6,9,0,0,NULL),(12,6,10,0,0,NULL),(13,7,8,1,0,'2026-06-18 18:52:38');
/*!40000 ALTER TABLE `admin_notification_recipients` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `admin_notifications`
--

DROP TABLE IF EXISTS `admin_notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admin_notifications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `msg_type` enum('normal','warning','alert','success','information') NOT NULL DEFAULT 'information',
  `is_popup` tinyint(1) NOT NULL DEFAULT 1,
  `is_pinned` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('draft','sent') NOT NULL DEFAULT 'sent',
  `scheduled_at` datetime DEFAULT NULL,
  `created_by` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_adn_status` (`status`,`scheduled_at`),
  KEY `idx_adn_created_by` (`created_by`),
  CONSTRAINT `fk_adn_admin` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admin_notifications`
--

LOCK TABLES `admin_notifications` WRITE;
/*!40000 ALTER TABLE `admin_notifications` DISABLE KEYS */;
INSERT INTO `admin_notifications` VALUES (1,'ggwuwyg','guh4og4','warning',1,0,'sent',NULL,1,'2026-06-16 10:38:46'),(2,'eohfo','tbetgt893h80th3040','alert',1,0,'sent',NULL,1,'2026-06-16 11:24:22'),(3,'r4gui x9','irui3','normal',1,0,'sent',NULL,1,'2026-06-17 14:42:12'),(4,'lcmlpmeqwm','mpedmqe','warning',1,0,'sent',NULL,1,'2026-06-17 15:11:21'),(5,'g76g7iubu b7ym','un,8h78','warning',1,0,'sent',NULL,1,'2026-06-18 18:29:00'),(6,'New Feature: Agency Notification System','We\'ve launched a new notification system. You\'ll now receive success, warning, error and information alerts directly on your dashboard.','success',1,0,'sent',NULL,1,'2026-06-18 18:38:15'),(7,'pfmo3nt;io5niooi4nf','io3nfio53n','warning',1,0,'sent',NULL,1,'2026-06-18 18:52:12');
/*!40000 ALTER TABLE `admin_notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `agencies`
--

DROP TABLE IF EXISTS `agencies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `agencies` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `agency_name` varchar(200) NOT NULL,
  `license_no` varchar(100) NOT NULL,
  `psara_license_number` varchar(100) DEFAULT NULL,
  `gst_no` varchar(20) DEFAULT NULL,
  `services_offered` text DEFAULT NULL,
  `city` varchar(100) NOT NULL,
  `state` varchar(100) DEFAULT NULL,
  `rating` decimal(3,2) NOT NULL DEFAULT 3.00,
  `rating_count` int(10) unsigned NOT NULL DEFAULT 0,
  `doc_path` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `bio` text DEFAULT NULL,
  `website` varchar(300) DEFAULT NULL,
  `contact_email` varchar(191) DEFAULT NULL,
  `contact_phone` varchar(20) DEFAULT NULL,
  `whatsapp` varchar(20) DEFAULT NULL,
  `pincode` varchar(10) DEFAULT NULL,
  `coverage_areas` text DEFAULT NULL COMMENT 'Comma-separated cities/regions agency covers',
  `states_served_list` text DEFAULT NULL,
  `states_served` int(10) unsigned DEFAULT NULL COMMENT 'Number of states the agency operates in',
  `experience_years` int(10) unsigned DEFAULT NULL,
  `services_custom` text DEFAULT NULL COMMENT 'Custom service categories beyond standard list',
  `employee_count` int(10) unsigned DEFAULT NULL,
  `manpower_bucket` varchar(30) DEFAULT NULL,
  `turnover_bucket` varchar(20) DEFAULT NULL,
  `has_training_center` tinyint(1) NOT NULL DEFAULT 0,
  `has_govt_experience` tinyint(1) NOT NULL DEFAULT 0,
  `has_msme_certificate` tinyint(1) NOT NULL DEFAULT 0,
  `founded_year` year(4) DEFAULT NULL,
  `iso_certified` tinyint(1) NOT NULL DEFAULT 0,
  `iso_type` varchar(100) DEFAULT NULL,
  `iso_cert_path` varchar(500) DEFAULT NULL COMMENT 'Uploaded ISO certificate file',
  `psara_expiry` date DEFAULT NULL,
  `psara_doc_path` varchar(500) DEFAULT NULL COMMENT 'Uploaded PSARA license document',
  `logo_path` varchar(500) DEFAULT NULL COMMENT 'Agency logo upload',
  `profile_completed` tinyint(1) NOT NULL DEFAULT 0,
  `profile_updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  CONSTRAINT `fk_agencies_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `agencies`
--

LOCK TABLES `agencies` WRITE;
/*!40000 ALTER TABLE `agencies` DISABLE KEYS */;
INSERT INTO `agencies` VALUES (1,2,'SecureGuard India Pvt Ltd','PSARA/MH/2023/001',NULL,'27ABCDE1234F1Z5',NULL,'Mumbai','Maharashtra',3.00,0,NULL,'2026-06-12 10:31:42',NULL,NULL,'agency@goosedock.com','9876543210',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0,0,0,NULL,0,NULL,NULL,NULL,NULL,NULL,0,NULL);
/*!40000 ALTER TABLE `agencies` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `agency_gallery`
--

DROP TABLE IF EXISTS `agency_gallery`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `agency_gallery` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `agency_id` int(10) unsigned NOT NULL,
  `image_path` varchar(500) NOT NULL,
  `caption` varchar(300) DEFAULT NULL,
  `sort_order` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_agallery_agency` (`agency_id`),
  CONSTRAINT `fk_agallery_agency` FOREIGN KEY (`agency_id`) REFERENCES `agencies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `agency_gallery`
--

LOCK TABLES `agency_gallery` WRITE;
/*!40000 ALTER TABLE `agency_gallery` DISABLE KEYS */;
/*!40000 ALTER TABLE `agency_gallery` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `agency_ratings`
--

DROP TABLE IF EXISTS `agency_ratings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `agency_ratings` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `deal_id` int(10) unsigned NOT NULL,
  `tender_id` int(10) unsigned NOT NULL,
  `client_id` int(10) unsigned NOT NULL,
  `agency_id` int(10) unsigned NOT NULL,
  `stars` tinyint(3) unsigned NOT NULL,
  `review` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `deal_id` (`deal_id`),
  KEY `idx_rating_agency` (`agency_id`),
  KEY `fk_rating_client` (`client_id`),
  CONSTRAINT `fk_rating_agency` FOREIGN KEY (`agency_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rating_client` FOREIGN KEY (`client_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rating_deal` FOREIGN KEY (`deal_id`) REFERENCES `accepted_deals` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `agency_ratings`
--

LOCK TABLES `agency_ratings` WRITE;
/*!40000 ALTER TABLE `agency_ratings` DISABLE KEYS */;
/*!40000 ALTER TABLE `agency_ratings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `audit_log`
--

DROP TABLE IF EXISTS `audit_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `audit_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `admin_id` int(10) unsigned NOT NULL,
  `action` varchar(200) NOT NULL,
  `target_type` varchar(100) DEFAULT NULL,
  `target_id` int(10) unsigned DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `timestamp` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_audit_admin` (`admin_id`),
  KEY `idx_audit_timestamp` (`timestamp`),
  CONSTRAINT `fk_audit_admin` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `audit_log`
--

LOCK TABLES `audit_log` WRITE;
/*!40000 ALTER TABLE `audit_log` DISABLE KEYS */;
INSERT INTO `audit_log` VALUES (1,1,'change_password','user',8,'Password changed for CLIENT Reliance Industries Ltd <client@reliancesec.com> by admin #1 (GooseDock Admin)','::1','2026-06-16 11:11:26'),(2,1,'change_password','user',8,'Password changed for CLIENT Reliance Industries Ltd <client@reliancesec.com> by admin #1 (GooseDock Admin)','::1','2026-06-16 11:11:51'),(3,1,'change_password','user',8,'Password changed for CLIENT Reliance Industries Ltd <client@reliancesec.com> by admin #1 (GooseDock Admin)','::1','2026-06-16 11:27:19');
/*!40000 ALTER TABLE `audit_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bids`
--

DROP TABLE IF EXISTS `bids`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bids` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` char(16) DEFAULT NULL,
  `tender_id` int(10) unsigned NOT NULL,
  `agency_id` int(10) unsigned NOT NULL,
  `quoted_price` decimal(14,2) NOT NULL,
  `num_guards` int(10) unsigned NOT NULL DEFAULT 1,
  `start_date` date DEFAULT NULL,
  `shift_coverage` text DEFAULT NULL,
  `terms` text DEFAULT NULL,
  `gst_inclusive` tinyint(1) NOT NULL DEFAULT 0,
  `contact_preference` varchar(30) DEFAULT NULL,
  `bid_note` text DEFAULT NULL,
  `documents` varchar(500) DEFAULT NULL,
  `status` enum('submitted','shortlisted','accepted','rejected','withdrawn') NOT NULL DEFAULT 'submitted',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bid_agency_tender` (`tender_id`,`agency_id`),
  UNIQUE KEY `uq_bids_pid` (`public_id`),
  KEY `fk_bids_agency` (`agency_id`),
  KEY `idx_bids_status` (`status`),
  CONSTRAINT `fk_bids_agency` FOREIGN KEY (`agency_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bids_tender` FOREIGN KEY (`tender_id`) REFERENCES `tenders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bids`
--

LOCK TABLES `bids` WRITE;
/*!40000 ALTER TABLE `bids` DISABLE KEYS */;
INSERT INTO `bids` VALUES (1,'BID-00000001',1,2,3650000.00,46,NULL,NULL,NULL,1,NULL,'We have 8+ years of experience in similar deployments. All guards PSARA certified. GST inclusive.',NULL,'submitted','2026-06-12 10:53:02','2026-06-12 10:53:02'),(2,'BID-00000002',2,2,1150000.00,14,NULL,NULL,NULL,0,NULL,'We have 8+ years of experience in similar deployments. All guards PSARA certified. GST exclusive.',NULL,'shortlisted','2026-06-12 10:53:02','2026-06-12 10:53:02'),(3,'BID-00000003',3,2,5100000.00,64,NULL,NULL,NULL,1,NULL,'We have 8+ years of experience in similar deployments. All guards PSARA certified. GST inclusive.',NULL,'submitted','2026-06-12 10:53:02','2026-06-12 10:53:02'),(4,'BID-00000004',4,2,480000.00,6,NULL,NULL,NULL,0,NULL,'We have 8+ years of experience in similar deployments. All guards PSARA certified. GST exclusive.',NULL,'submitted','2026-06-12 10:53:02','2026-06-12 10:53:02'),(5,'BID-00000005',5,2,22000.00,14,'2026-07-12','','',1,'whatsapp',NULL,NULL,'shortlisted','2026-06-12 10:53:02','2026-06-17 12:21:25'),(6,'BID-00000006',7,2,240000.00,3,NULL,NULL,NULL,0,NULL,'We have 8+ years of experience in similar deployments. All guards PSARA certified. GST exclusive.',NULL,'rejected','2026-06-12 10:53:02','2026-06-12 10:53:02');
/*!40000 ALTER TABLE `bids` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `blogs`
--

DROP TABLE IF EXISTS `blogs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `blogs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(300) NOT NULL,
  `slug` varchar(320) NOT NULL,
  `excerpt` varchar(500) DEFAULT NULL,
  `content` longtext NOT NULL,
  `cover_image` varchar(500) DEFAULT NULL,
  `author_id` int(10) unsigned DEFAULT NULL,
  `category` varchar(80) DEFAULT 'General',
  `tags` varchar(300) DEFAULT NULL,
  `status` enum('draft','published') NOT NULL DEFAULT 'draft',
  `published_at` datetime DEFAULT NULL,
  `view_count` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `idx_blogs_status` (`status`),
  KEY `idx_blogs_published` (`published_at`),
  KEY `idx_blogs_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `blogs`
--

LOCK TABLES `blogs` WRITE;
/*!40000 ALTER TABLE `blogs` DISABLE KEYS */;
/*!40000 ALTER TABLE `blogs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `clients`
--

DROP TABLE IF EXISTS `clients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `clients` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `company_name` varchar(200) NOT NULL,
  `gst_no` varchar(20) DEFAULT NULL,
  `contact_person` varchar(150) NOT NULL,
  `aadhar_no` varchar(20) DEFAULT NULL,
  `pan_no` varchar(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `doc_path` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  CONSTRAINT `fk_clients_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `clients`
--

LOCK TABLES `clients` WRITE;
/*!40000 ALTER TABLE `clients` DISABLE KEYS */;
/*!40000 ALTER TABLE `clients` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `commissions`
--

DROP TABLE IF EXISTS `commissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `commissions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `deal_id` int(10) unsigned NOT NULL,
  `payer_type` enum('client','agency') NOT NULL,
  `payer_id` int(10) unsigned NOT NULL,
  `agency_id` int(10) unsigned DEFAULT NULL,
  `amount` decimal(14,2) NOT NULL,
  `rate_pct` decimal(5,2) NOT NULL,
  `paid_at` datetime DEFAULT NULL,
  `status` enum('pending','paid','disputed') NOT NULL DEFAULT 'pending',
  `notes` text DEFAULT NULL,
  `proof_path` varchar(500) DEFAULT NULL,
  `proof_uploaded_at` datetime DEFAULT NULL,
  `admin_note` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_commissions_deal` (`deal_id`),
  KEY `fk_commissions_payer` (`payer_id`),
  KEY `idx_commissions_status` (`status`),
  CONSTRAINT `fk_commissions_deal` FOREIGN KEY (`deal_id`) REFERENCES `accepted_deals` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_commissions_payer` FOREIGN KEY (`payer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `commissions`
--

LOCK TABLES `commissions` WRITE;
/*!40000 ALTER TABLE `commissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `commissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `email_otps`
--

DROP TABLE IF EXISTS `email_otps`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `email_otps` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(191) NOT NULL,
  `otp` varchar(10) NOT NULL,
  `purpose` varchar(50) NOT NULL DEFAULT 'verify',
  `expires_at` datetime NOT NULL,
  `used` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_email_otps_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `email_otps`
--

LOCK TABLES `email_otps` WRITE;
/*!40000 ALTER TABLE `email_otps` DISABLE KEYS */;
/*!40000 ALTER TABLE `email_otps` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `login_attempts`
--

DROP TABLE IF EXISTS `login_attempts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `login_attempts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(191) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `attempted_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_login_email_ip` (`email`,`ip_address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `login_attempts`
--

LOCK TABLES `login_attempts` WRITE;
/*!40000 ALTER TABLE `login_attempts` DISABLE KEYS */;
/*!40000 ALTER TABLE `login_attempts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notifications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `message` text NOT NULL,
  `type` enum('tender_approved','bid_received','bid_accepted','deal_approved','payment_due','other_party_paid','identity_revealed','account_verified','premium_upgraded','admin_message','vendor_payment_confirmed') NOT NULL,
  `link` varchar(500) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_notif_user_read` (`user_id`,`is_read`),
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `password_resets`
--

DROP TABLE IF EXISTS `password_resets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `password_resets` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `email` varchar(191) NOT NULL,
  `token` varchar(100) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pr_email` (`email`),
  KEY `idx_pr_token` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `password_resets`
--

LOCK TABLES `password_resets` WRITE;
/*!40000 ALTER TABLE `password_resets` DISABLE KEYS */;
/*!40000 ALTER TABLE `password_resets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payments`
--

DROP TABLE IF EXISTS `payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `payments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `type` enum('tender_overage','revision_fee','bid_pack','premium_monthly','premium_annual','backout_fine','vendor_listing','commission','other') NOT NULL DEFAULT 'other',
  `amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `status` enum('pending','confirmed','rejected') NOT NULL DEFAULT 'pending',
  `method` varchar(50) NOT NULL DEFAULT 'upi',
  `reference` varchar(200) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `payment_receipt` varchar(255) DEFAULT NULL,
  `payment_live_photo` varchar(255) DEFAULT NULL,
  `confirmed_at` datetime DEFAULT NULL,
  `confirmed_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_payments_user` (`user_id`),
  KEY `idx_payments_type` (`type`),
  KEY `idx_payments_status` (`status`),
  KEY `idx_payments_created` (`created_at`),
  CONSTRAINT `fk_payments_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payments`
--

LOCK TABLES `payments` WRITE;
/*!40000 ALTER TABLE `payments` DISABLE KEYS */;
/*!40000 ALTER TABLE `payments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `site_theme_audit_log`
--

DROP TABLE IF EXISTS `site_theme_audit_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `site_theme_audit_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `admin_id` int(10) unsigned DEFAULT NULL,
  `action` varchar(200) NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_stal_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `site_theme_audit_log`
--

LOCK TABLES `site_theme_audit_log` WRITE;
/*!40000 ALTER TABLE `site_theme_audit_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `site_theme_audit_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `site_theme_colors`
--

DROP TABLE IF EXISTS `site_theme_colors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `site_theme_colors` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `key_name` varchar(80) NOT NULL,
  `value` varchar(20) NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `key_name` (`key_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `site_theme_colors`
--

LOCK TABLES `site_theme_colors` WRITE;
/*!40000 ALTER TABLE `site_theme_colors` DISABLE KEYS */;
/*!40000 ALTER TABLE `site_theme_colors` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `status_updates`
--

DROP TABLE IF EXISTS `status_updates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `status_updates` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `admin_id` int(10) unsigned NOT NULL,
  `title` varchar(100) NOT NULL,
  `content` text NOT NULL,
  `image_url` varchar(500) DEFAULT NULL,
  `status_type` enum('announcement','update','alert','info') DEFAULT 'announcement',
  `priority` enum('low','normal','high','urgent') DEFAULT 'normal',
  `is_active` tinyint(1) DEFAULT 1,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `admin_id` (`admin_id`),
  KEY `idx_active` (`is_active`),
  KEY `idx_created` (`created_at`),
  KEY `idx_expires` (`expires_at`),
  CONSTRAINT `status_updates_ibfk_1` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `status_updates`
--

LOCK TABLES `status_updates` WRITE;
/*!40000 ALTER TABLE `status_updates` DISABLE KEYS */;
/*!40000 ALTER TABLE `status_updates` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `status_views`
--

DROP TABLE IF EXISTS `status_views`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `status_views` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `status_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `viewed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_view` (`status_id`,`user_id`),
  KEY `idx_user` (`user_id`),
  CONSTRAINT `status_views_ibfk_1` FOREIGN KEY (`status_id`) REFERENCES `status_updates` (`id`) ON DELETE CASCADE,
  CONSTRAINT `status_views_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `status_views`
--

LOCK TABLES `status_views` WRITE;
/*!40000 ALTER TABLE `status_views` DISABLE KEYS */;
/*!40000 ALTER TABLE `status_views` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tender_credit_proofs`
--

DROP TABLE IF EXISTS `tender_credit_proofs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tender_credit_proofs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `tender_id` int(10) unsigned DEFAULT NULL,
  `amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `proof_path` varchar(500) DEFAULT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `admin_note` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `uploaded_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_tcp_user` (`user_id`),
  KEY `idx_tcp_status` (`status`),
  CONSTRAINT `fk_tcp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tender_credit_proofs`
--

LOCK TABLES `tender_credit_proofs` WRITE;
/*!40000 ALTER TABLE `tender_credit_proofs` DISABLE KEYS */;
/*!40000 ALTER TABLE `tender_credit_proofs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tenders`
--

DROP TABLE IF EXISTS `tenders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tenders` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` char(16) DEFAULT NULL,
  `client_id` int(10) unsigned NOT NULL,
  `title` varchar(300) NOT NULL,
  `security_type` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `location` varchar(200) NOT NULL,
  `city` varchar(100) NOT NULL,
  `state` varchar(100) DEFAULT NULL,
  `pincode` varchar(10) DEFAULT NULL,
  `site_address` text DEFAULT NULL,
  `num_guards` int(10) unsigned NOT NULL DEFAULT 1,
  `shift_type` enum('day','night','24x7','custom') NOT NULL DEFAULT 'day',
  `duty_type` varchar(50) DEFAULT NULL,
  `duty_start_time` time DEFAULT NULL,
  `duty_end_time` time DEFAULT NULL,
  `tender_type` enum('permanent','temporary') NOT NULL DEFAULT 'permanent',
  `special_req` text DEFAULT NULL,
  `value_min` decimal(14,2) NOT NULL DEFAULT 0.00,
  `value_max` decimal(14,2) NOT NULL DEFAULT 0.00,
  `start_date` date DEFAULT NULL,
  `duration_months` int(10) unsigned DEFAULT NULL,
  `deadline` date NOT NULL,
  `deadline_datetime` datetime DEFAULT NULL,
  `payment_terms` varchar(60) DEFAULT NULL COMMENT 'When client will release payment after deal ??? immediate / net_7 / net_15 / net_30 / monthly / on_completion / custom',
  `doc_path` varchar(500) DEFAULT NULL,
  `is_high_ticket` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('pending','live','closed','accepted','rejected') NOT NULL DEFAULT 'pending',
  `admin_note` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tenders_pid` (`public_id`),
  KEY `fk_tenders_client` (`client_id`),
  KEY `idx_tenders_status` (`status`),
  KEY `idx_tenders_city` (`city`),
  KEY `idx_tenders_deadline` (`deadline`),
  KEY `idx_tenders_deadline_datetime` (`deadline_datetime`),
  CONSTRAINT `fk_tenders_client` FOREIGN KEY (`client_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tenders`
--

LOCK TABLES `tenders` WRITE;
/*!40000 ALTER TABLE `tenders` DISABLE KEYS */;
INSERT INTO `tenders` VALUES (1,'TND-00000001',8,'Corporate HQ Security — Reliance BKC','Armed & Unarmed','Professional security services required. Vendor must be PSARA certified with minimum 5 years experience. Guards must be physically fit and trained in emergency response.','Mumbai, Maharashtra','Mumbai','Maharashtra','',NULL,18,'night',NULL,NULL,NULL,'permanent',NULL,2500000.00,4200000.00,'2026-07-12',12,'2026-06-24','2026-06-24 00:00:00','Monthly',NULL,1,'live',NULL,'2026-06-12 10:53:02','2026-06-12 10:53:02'),(2,'TND-00000002',8,'Warehouse Complex Guard Service','Unarmed Security','Professional security services required. Vendor must be PSARA certified with minimum 5 years experience. Guards must be physically fit and trained in emergency response.','Navi Mumbai, Maharashtra','Navi Mumbai','Maharashtra','',NULL,8,'day',NULL,NULL,NULL,'permanent',NULL,800000.00,1400000.00,'2026-07-12',12,'2026-06-17','2026-06-17 00:00:00','Monthly',NULL,0,'live',NULL,'2026-06-12 10:53:02','2026-06-12 10:53:02'),(3,'TND-00000003',9,'Steel Plant Perimeter Security 24x7','Armed Security','Professional security services required. Vendor must be PSARA certified with minimum 5 years experience. Guards must be physically fit and trained in emergency response.','Jamshedpur, Jharkhand','Jamshedpur','Jharkhand','',NULL,30,'24x7',NULL,NULL,NULL,'permanent',NULL,3800000.00,6500000.00,'2026-07-12',12,'2026-07-07','2026-07-07 00:00:00','Monthly',NULL,1,'live',NULL,'2026-06-12 10:53:02','2026-06-12 10:53:02'),(4,'TND-00000004',9,'Guest House & Admin Block Security','Unarmed Security','Professional security services required. Vendor must be PSARA certified with minimum 5 years experience. Guards must be physically fit and trained in emergency response.','Jamshedpur, Jharkhand','Jamshedpur','Jharkhand','',NULL,4,'day',NULL,NULL,NULL,'permanent',NULL,350000.00,580000.00,'2026-07-12',12,'2026-06-14','2026-06-14 00:00:00','Monthly',NULL,0,'live',NULL,'2026-06-12 10:53:02','2026-06-12 10:53:02'),(5,'TND-00000005',10,'IT Campus Multi-Shift Security','Trained Security','Professional security services required. Vendor must be PSARA certified with minimum 5 years experience. Guards must be physically fit and trained in emergency response.','Pune, Maharashtra','Pune','Maharashtra','',NULL,14,'night',NULL,NULL,NULL,'permanent',NULL,1600000.00,2800000.00,'2026-07-12',12,'2026-06-30','2026-06-30 00:00:00','Monthly',NULL,0,'live',NULL,'2026-06-12 10:53:02','2026-06-12 10:53:02'),(6,'TND-00000006',10,'Data Centre Physical Security','Armed Security','Professional security services required. Vendor must be PSARA certified with minimum 5 years experience. Guards must be physically fit and trained in emergency response.','Pune, Maharashtra','Pune','Maharashtra','',NULL,24,'24x7',NULL,NULL,NULL,'permanent',NULL,5200000.00,8800000.00,'2026-07-12',12,'2026-07-12','2026-07-12 00:00:00','Monthly',NULL,1,'pending',NULL,'2026-06-12 10:53:02','2026-06-12 10:53:02'),(7,'TND-00000007',8,'Old Archive Facility — Night Watch','Unarmed Security','Professional security services required. Vendor must be PSARA certified with minimum 5 years experience. Guards must be physically fit and trained in emergency response.','Thane, Maharashtra','Thane','Maharashtra','',NULL,2,'day',NULL,NULL,NULL,'permanent',NULL,180000.00,290000.00,'2026-07-12',12,'2026-06-07','2026-06-07 00:00:00','Monthly',NULL,0,'closed',NULL,'2026-06-12 10:53:02','2026-06-12 10:53:02');
/*!40000 ALTER TABLE `tenders` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `upgrade_requests`
--

DROP TABLE IF EXISTS `upgrade_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `upgrade_requests` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `current_plan` enum('normal','premium') NOT NULL DEFAULT 'normal',
  `notes` text DEFAULT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_upgrade_user` (`user_id`),
  CONSTRAINT `fk_upgrade_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `upgrade_requests`
--

LOCK TABLES `upgrade_requests` WRITE;
/*!40000 ALTER TABLE `upgrade_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `upgrade_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` char(16) DEFAULT NULL,
  `agency_pin` char(16) DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `email` varchar(191) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `role` enum('client','agency','admin','vendor','manager') NOT NULL,
  `plan_type` enum('normal','premium') NOT NULL DEFAULT 'normal',
  `tender_credits` int(10) unsigned NOT NULL DEFAULT 0,
  `bid_credits` int(10) unsigned NOT NULL DEFAULT 0,
  `bids_consumed` int(11) NOT NULL DEFAULT 0,
  `premium_start_date` datetime DEFAULT NULL,
  `premium_end_date` datetime DEFAULT NULL,
  `verified` tinyint(1) NOT NULL DEFAULT 0,
  `terms_accepted` tinyint(1) NOT NULL DEFAULT 0,
  `terms_accepted_at` datetime DEFAULT NULL,
  `terms_accepted_ip` varchar(45) DEFAULT NULL,
  `terms_version` varchar(20) DEFAULT NULL,
  `digital_signature` varchar(500) DEFAULT NULL,
  `signed_at` datetime DEFAULT NULL,
  `user_agent` varchar(500) DEFAULT NULL,
  `status` enum('active','suspended','banned') NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `failed_attempts` int(11) NOT NULL DEFAULT 0,
  `lock_until` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `uq_users_pid` (`public_id`),
  UNIQUE KEY `uq_agency_pin` (`agency_pin`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'BD69BE53661711F1',NULL,'GooseDock Admin','admin@goosedock.com','$2y$12$KAPKLLElI3QmuZt5jQLCv.FA4R3kIqmXtoreTRBVwvbM89fnKeANO',NULL,'admin','premium',0,0,0,NULL,NULL,1,0,NULL,NULL,NULL,NULL,NULL,NULL,'active','2026-06-12 09:58:46','2026-06-12 15:15:10',0,NULL),(2,'R3OH1WD3T9UQFVWS','PINIM0AO5UD46DRL','Test Agency','agency@goosedock.com','$2y$12$fMBrEr4NIbCB8o6kJk0vt.OM8veED7/C2oUnlK2rM5sKa1.wOtmuG','9876543210','agency','normal',0,0,6,NULL,NULL,1,0,NULL,NULL,NULL,NULL,NULL,NULL,'active','2026-06-12 10:31:42','2026-06-18 18:02:43',0,NULL),(8,'CLT-00000001',NULL,'Reliance Industries Ltd','client@reliancesec.com','$2y$10$YmUu7M6T4NEuoS1M9D75Nuko/lRRbAK2Tic1GzMsgc.pWPwhJxzVO','9820001001','client','normal',0,0,0,NULL,NULL,1,1,'2026-06-12 10:53:02',NULL,NULL,NULL,NULL,NULL,'active','2026-06-12 10:53:02','2026-06-19 11:08:41',3,'2026-06-19 11:13:41'),(9,'CLT-00000002',NULL,'Tata Steel Jamshedpur','security@tatasteel.com','$2y$12$KAPKLLElI3QmuZt5jQLCv.FA4R3kIqmXtoreTRBVwvbM89fnKeANO','9431002002','client','normal',0,0,0,NULL,NULL,1,1,'2026-06-12 10:53:02',NULL,NULL,NULL,NULL,NULL,'active','2026-06-12 10:53:02','2026-06-12 14:15:28',0,NULL),(10,'CLT-00000003',NULL,'Infosys Pune Campus','facility@infosys.com','$2y$12$KAPKLLElI3QmuZt5jQLCv.FA4R3kIqmXtoreTRBVwvbM89fnKeANO','9922003003','client','normal',0,0,0,NULL,NULL,1,1,'2026-06-12 10:53:02',NULL,NULL,NULL,NULL,NULL,'active','2026-06-12 10:53:02','2026-06-12 14:15:28',0,NULL);
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vendor_gallery`
--

DROP TABLE IF EXISTS `vendor_gallery`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vendor_gallery` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `vendor_id` int(10) unsigned NOT NULL,
  `image_path` varchar(500) NOT NULL,
  `caption` varchar(300) DEFAULT NULL,
  `sort_order` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_vgallery_vendor` (`vendor_id`),
  CONSTRAINT `fk_vgallery_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vendor_gallery`
--

LOCK TABLES `vendor_gallery` WRITE;
/*!40000 ALTER TABLE `vendor_gallery` DISABLE KEYS */;
/*!40000 ALTER TABLE `vendor_gallery` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vendor_products`
--

DROP TABLE IF EXISTS `vendor_products`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vendor_products` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `vendor_id` int(10) unsigned NOT NULL,
  `item_type` enum('product','service') NOT NULL DEFAULT 'product',
  `name` varchar(180) NOT NULL,
  `price` varchar(80) DEFAULT NULL COMMENT 'Free-form e.g. ???1500, ???500??????2000, On Request',
  `description` text DEFAULT NULL,
  `image_path` varchar(500) DEFAULT NULL,
  `display_order` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_vp_vendor` (`vendor_id`),
  CONSTRAINT `fk_vendor_products_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vendor_products`
--

LOCK TABLES `vendor_products` WRITE;
/*!40000 ALTER TABLE `vendor_products` DISABLE KEYS */;
/*!40000 ALTER TABLE `vendor_products` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vendors`
--

DROP TABLE IF EXISTS `vendors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vendors` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `public_id` char(16) DEFAULT NULL,
  `name` varchar(200) NOT NULL,
  `category` varchar(100) NOT NULL,
  `tagline` varchar(300) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `contact_person` varchar(150) NOT NULL,
  `email` varchar(191) DEFAULT NULL,
  `phone` varchar(20) NOT NULL,
  `whatsapp` varchar(20) DEFAULT NULL,
  `website` varchar(300) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `state` varchar(100) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `pincode` varchar(10) DEFAULT NULL,
  `gst_no` varchar(20) DEFAULT NULL,
  `experience_years` int(10) unsigned DEFAULT NULL,
  `logo_path` varchar(500) DEFAULT NULL,
  `services` text DEFAULT NULL,
  `listing_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `listing_fee_paid` tinyint(1) NOT NULL DEFAULT 0,
  `listing_fee_paid_at` datetime DEFAULT NULL,
  `profile_completed` tinyint(1) NOT NULL DEFAULT 0,
  `profile_updated_at` datetime DEFAULT NULL,
  `is_featured` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vendors_pid` (`public_id`),
  KEY `idx_vendors_status` (`status`),
  KEY `idx_vendors_category` (`category`),
  KEY `idx_vendors_featured` (`is_featured`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vendors`
--

LOCK TABLES `vendors` WRITE;
/*!40000 ALTER TABLE `vendors` DISABLE KEYS */;
/*!40000 ALTER TABLE `vendors` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-06-19 11:21:16
