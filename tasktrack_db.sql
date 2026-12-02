-- MySQL dump 10.13  Distrib 5.7.33, for Win64 (x86_64)
--
-- Host: localhost    Database: tasktrack_db
-- ------------------------------------------------------
-- Server version	5.7.33

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `categories`
--

DROP TABLE IF EXISTS `categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `color_code` varchar(7) DEFAULT '#10b981',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `categories`
--

LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
INSERT INTO `categories` VALUES (1,'Pemrograman Web Lanjut','#10b981','2026-11-03 10:58:53'),(2,'Sistem Informasi','#3b82f6','2026-11-03 10:58:53'),(3,'Basis Data','#f59e0b','2026-11-03 10:58:53'),(4,'RPL','#3b82f6','2026-11-09 06:07:32'),(5,'Pemrograman Web','#3b82f6','2026-11-09 08:34:21'),(6,'SIE','#3b82f6','2026-11-09 08:34:52'),(7,'IoT','#3b82f6','2026-11-09 08:37:08'),(8,'aril jawa','#3b82f6','2026-11-24 09:31:53'),(9,'Fortnite','#3b82f6','2026-11-24 09:54:33');
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `login_attempts`
--

DROP TABLE IF EXISTS `login_attempts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `login_attempts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ip_address` varchar(45) NOT NULL,
  `email` varchar(100) NOT NULL,
  `attempted_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ip_attempt` (`ip_address`,`attempted_at`),
  KEY `idx_email_attempt` (`email`,`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `login_attempts`
--

LOCK TABLES `login_attempts` WRITE;
/*!40000 ALTER TABLE `login_attempts` DISABLE KEYS */;
/*!40000 ALTER TABLE `login_attempts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tasks`
--

DROP TABLE IF EXISTS `tasks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tasks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `category_id` int(11) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `description` text,
  `status` enum('todo','in_progress','done') DEFAULT 'todo',
  `priority` enum('low','medium','high') DEFAULT 'medium',
  `due_date` datetime DEFAULT NULL,
  `last_wa_reminder_at` timestamp NULL DEFAULT NULL,
  `last_telegram_reminder_at` timestamp NULL DEFAULT NULL,
  `lms_url` text,
  `lms_label` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `category_id` (`category_id`),
  KEY `idx_user_status` (`user_id`,`status`),
  KEY `idx_user_due` (`user_id`,`due_date`),
  CONSTRAINT `tasks_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `tasks_ibfk_2` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=32 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tasks`
--

LOCK TABLES `tasks` WRITE;
/*!40000 ALTER TABLE `tasks` DISABLE KEYS */;
INSERT INTO `tasks` VALUES (24,2,5,'Tugas OBE','','done','medium','2026-11-12',NULL,NULL,NULL,NULL,'2026-11-09 08:34:21','2026-11-18 02:04:01'),(26,2,7,'MP8','','done','medium','2026-11-12',NULL,NULL,NULL,NULL,'2026-11-09 08:37:08','2026-11-18 02:04:04'),(27,2,6,'Mp5','','done','medium','2026-11-12',NULL,NULL,NULL,NULL,'2026-11-09 08:38:15','2026-11-18 02:04:02'),(28,2,5,'df','','done','medium','2026-11-12',NULL,NULL,NULL,NULL,'2026-11-09 08:38:54','2026-11-18 02:04:03'),(29,4,4,'MP8','','todo','medium','2026-11-21',NULL,NULL,NULL,NULL,'2026-11-18 01:24:12','2026-11-18 01:24:12'),(31,2,9,'Pencari Pirate Token','Infokan le fortnite','todo','high','2026-12-01',NULL,NULL,'https://bel.ubt.ac.id/bel/','Bel UBT','2026-11-24 09:54:33','2026-11-24 09:54:33');
/*!40000 ALTER TABLE `tasks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `phone_number` varchar(20) DEFAULT NULL,
  `telegram_chat_id` varchar(60) DEFAULT NULL,
  `telegram_username` varchar(100) DEFAULT NULL,
  `telegram_notification_enabled` tinyint(1) DEFAULT '1',
  `wa_notification_enabled` tinyint(1) DEFAULT '1',
  `wa_target_type` varchar(10) DEFAULT 'personal',
  `wa_group_id` varchar(60) DEFAULT NULL,
  `wa_group_name` varchar(150) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('admin','mahasiswa','viewer') NOT NULL DEFAULT 'mahasiswa',
  `google_id` varchar(100) DEFAULT NULL,
  `avatar_url` text,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `verification_token` varchar(64) DEFAULT NULL,
  `verification_expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (2,'dzakirdzakwan9','dzakirdzakwan9@gmail.com','087811100667',NULL,NULL,1,1,'group','120363337215711278@g.us','Aku dan 4 org yg berpura pura menjual bensin subsidi','$2y$12$sAuHUUANVdwSjKMIu2fbg.prxYXLNVa6G9E6MkEhDT4XS/9gJlqbm','admin','103535459092600779559','https://lh3.googleusercontent.com/a/ACg8ocJefL7LhX6olKLAp6Wu2i8PWpzbA04FSsb9u7BRUrF8RmQCCI8H=s96-c','2026-11-10 08:54:53',NULL,NULL,'2026-11-09 05:58:43','2026-11-24 09:12:38'),(4,'muhammaddzakwan05','muhammaddzakwan05@smk.belajar.id',NULL,'123456789',NULL,1,1,'personal',NULL,NULL,'$2y$12$GCbFCukFf4PygLFmgke3yO.TMAhu0jVz7dWPGSDiVwpvDE8.EL6Nm','mahasiswa','115448093068632057868','https://lh3.googleusercontent.com/a/ACg8ocJzUfwDilBSBGvDTV5sH5qkPcX6r2-Q12xJny7k4A2YXf8mNw=s96-c','2026-11-10 08:54:53',NULL,NULL,'2026-11-09 09:37:07','2026-11-25 05:29:05'),(5,'awepopoi59','awepopoi59@gmail.com',NULL,NULL,NULL,1,1,'personal',NULL,NULL,'$2y$12$Ba1DQhsJFr5ykLzT2HRPaOx6fPXECaAyEYiX32/GK/jtK1Nnc0TyS','mahasiswa','107214952773659810014','https://lh3.googleusercontent.com/a/ACg8ocLXtEdI5nfyKsiG9ArckdJOQMrw1WF5ud60uGyV0PxrSJK3Ww=s96-c','2026-11-25 05:31:48',NULL,NULL,'2026-11-25 05:31:48','2026-11-25 05:31:48');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-11-25 13:37:47
