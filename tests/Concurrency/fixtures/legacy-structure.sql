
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
DROP TABLE IF EXISTS `admin_audit_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admin_audit_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `actor_admin_id` int(10) unsigned NOT NULL,
  `actor_aid` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `action` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `module` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_type` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_id` bigint(20) unsigned NOT NULL,
  `metadata` json DEFAULT NULL,
  `ip` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_audit_entity` (`entity_type`,`entity_id`),
  KEY `idx_audit_actor` (`actor_admin_id`,`created_at`),
  KEY `idx_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `download_rejections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `download_rejections` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` int(10) unsigned NOT NULL,
  `reason` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `pool` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `module` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `resource_type` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `resource_id` bigint(20) unsigned NOT NULL,
  `variant` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `variant_id` bigint(20) unsigned DEFAULT NULL,
  `requested_url` varchar(2048) COLLATE utf8mb4_unicode_ci NOT NULL,
  `resolved_download_url` varchar(2048) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_size` bigint(20) unsigned DEFAULT NULL,
  `file_size_source` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL,
  `client_ip` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL,
  `forwarded_for` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` varchar(512) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `referer` varchar(1024) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `admin_id` int(10) unsigned DEFAULT NULL,
  `is_contextual_admin` tinyint(1) NOT NULL DEFAULT '0',
  `active_downloads` int(10) unsigned NOT NULL,
  `download_limit` int(10) unsigned NOT NULL,
  `retry_after_seconds` smallint(5) unsigned NOT NULL,
  `request_id` varchar(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_dr_created` (`created_at`),
  KEY `idx_dr_resource` (`module`,`resource_id`,`created_at`),
  KEY `idx_dr_ip` (`client_ip`,`created_at`),
  KEY `idx_dr_reason` (`reason`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `estebian`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `estebian` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` text COLLATE utf8_unicode_ci NOT NULL,
  `mobile` text COLLATE utf8_unicode_ci NOT NULL,
  `facebook` text COLLATE utf8_unicode_ci NOT NULL,
  `email` text COLLATE utf8_unicode_ci NOT NULL,
  `remarks1` text COLLATE utf8_unicode_ci NOT NULL,
  `remarks2` text COLLATE utf8_unicode_ci NOT NULL,
  `remarks3` text COLLATE utf8_unicode_ci NOT NULL,
  `remarks4` text COLLATE utf8_unicode_ci NOT NULL,
  `remarks5` text COLLATE utf8_unicode_ci NOT NULL,
  `remarks6` text COLLATE utf8_unicode_ci NOT NULL,
  `remarks7` text COLLATE utf8_unicode_ci NOT NULL,
  `remarks8` text COLLATE utf8_unicode_ci NOT NULL,
  `remarks9` text COLLATE utf8_unicode_ci NOT NULL,
  `remarks10` text COLLATE utf8_unicode_ci NOT NULL,
  `remarks11` text COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `id` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ips`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ips` (
  `startip_num` int(11) NOT NULL DEFAULT '0',
  `endip_num` int(11) NOT NULL DEFAULT '0',
  `code` varchar(15) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `country` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `khotab_category_index`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `khotab_category_index` (
  `category_id` int(11) NOT NULL,
  `khotab_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`category_id`,`khotab_id`),
  KEY `idx_khotab` (`khotab_id`),
  CONSTRAINT `fk_khotab_category` FOREIGN KEY (`khotab_id`) REFERENCES `nuke_islamic_khotab` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `kohtab_backup`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `kohtab_backup` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `converted` tinyint(4) NOT NULL DEFAULT '0',
  `backup` tinyint(1) NOT NULL DEFAULT '0',
  `title` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `notes` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `author` int(11) NOT NULL DEFAULT '0',
  `channel_id` int(11) NOT NULL,
  `description` text CHARACTER SET utf8,
  `meta_keywords` text CHARACTER SET utf8,
  `meta_description` text CHARACTER SET utf8,
  `meta_index` tinyint(1) NOT NULL DEFAULT '1',
  `meta_follow` tinyint(1) NOT NULL DEFAULT '1',
  `link` text COLLATE utf8_unicode_ci,
  `linksize` int(11) NOT NULL DEFAULT '0',
  `mobile` tinyint(1) NOT NULL DEFAULT '0',
  `pdf` int(11) NOT NULL DEFAULT '0',
  `banner` tinyint(1) NOT NULL DEFAULT '0',
  `hits` int(10) unsigned DEFAULT '0',
  `downcount` int(11) NOT NULL DEFAULT '0',
  `vedio` int(11) NOT NULL DEFAULT '0',
  `time` int(11) DEFAULT NULL,
  `ser_id` int(11) NOT NULL DEFAULT '0',
  `weight` int(11) NOT NULL DEFAULT '0',
  `comments` int(11) NOT NULL DEFAULT '0',
  `cat` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '|',
  `group_id` int(11) NOT NULL DEFAULT '0',
  `mirror` int(11) NOT NULL DEFAULT '0',
  `lastmirror` int(11) DEFAULT NULL,
  `advfile` int(11) NOT NULL DEFAULT '0',
  `down` tinyint(1) NOT NULL DEFAULT '2',
  `trial` tinyint(4) NOT NULL DEFAULT '0',
  `cd` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `newslist` tinyint(1) NOT NULL DEFAULT '1',
  `broken` int(11) NOT NULL DEFAULT '0',
  `checktime` int(11) NOT NULL DEFAULT '0',
  `online` int(11) NOT NULL DEFAULT '0',
  `fixed` tinyint(1) NOT NULL DEFAULT '0',
  `archgif` tinyint(1) NOT NULL DEFAULT '0',
  `thumbnail` text COLLATE utf8_unicode_ci,
  `hidden` tinyint(1) NOT NULL DEFAULT '0',
  `lastvisit` int(11) DEFAULT NULL,
  `frame` tinyint(1) NOT NULL DEFAULT '0',
  `gif` tinyint(1) NOT NULL DEFAULT '0',
  `build_thumb` tinyint(1) NOT NULL DEFAULT '0',
  `m_lastupdate` varchar(100) COLLATE utf8_unicode_ci DEFAULT '',
  `downloader` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `uploader` varchar(256) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `addeddate` datetime DEFAULT NULL,
  `leeched` tinyint(4) NOT NULL DEFAULT '0',
  `mp3leeched` tinyint(1) NOT NULL DEFAULT '0',
  `location_id` int(11) NOT NULL DEFAULT '0',
  `pdf_time` int(11) NOT NULL DEFAULT '0',
  `percent` int(11) NOT NULL DEFAULT '0',
  `docx` int(11) NOT NULL DEFAULT '0',
  `docx_time` int(11) NOT NULL DEFAULT '0',
  `booking` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lil_urls`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `lil_urls` (
  `id` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `url` text COLLATE utf8_unicode_ci NOT NULL,
  `date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_7amalat`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_7amalat` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `website` tinyint(4) NOT NULL DEFAULT '0' COMMENT '0 ''old'', 1 ''new''',
  `order_index` int(11) DEFAULT '0' COMMENT 'index of arrange',
  `title` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `image` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `mobile_image` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `type` varchar(50) COLLATE utf8_unicode_ci DEFAULT NULL,
  `type_id` bigint(20) DEFAULT NULL,
  `url` text COLLATE utf8_unicode_ci,
  `des` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `status` int(11) DEFAULT '1',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_addition`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_addition` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `Function` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '0',
  `Var1` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `Var2` text COLLATE utf8_unicode_ci NOT NULL,
  `Count` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_ads`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_ads` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `image_path` text COLLATE utf8_unicode_ci,
  `position` int(11) DEFAULT NULL,
  `percentage` int(11) DEFAULT '50',
  `type` tinyint(4) DEFAULT NULL,
  `ads_show_type` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT 'period',
  `required_num_view` int(11) NOT NULL DEFAULT '0',
  `show` tinyint(4) DEFAULT NULL,
  `link` text COLLATE utf8_unicode_ci,
  `startdate` date DEFAULT NULL COMMENT 'date of start',
  `enddate` date DEFAULT NULL COMMENT 'in days',
  `num_view` int(11) DEFAULT '0',
  `num_click` int(11) DEFAULT '0',
  `path_type` tinyint(1) DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_albums`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_albums` (
  `album_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `des` text COLLATE utf8_unicode_ci,
  `order` int(11) NOT NULL DEFAULT '0',
  `count` int(10) unsigned DEFAULT '0',
  `hits` int(11) NOT NULL DEFAULT '0',
  `is_compressed` int(11) NOT NULL DEFAULT '0',
  `author_id` int(11) DEFAULT '0',
  `channel_id` int(11) DEFAULT '0',
  `creation_date` int(11) DEFAULT '0',
  `last_update` int(11) DEFAULT '0',
  PRIMARY KEY (`album_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_albums_images`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_albums_images` (
  `image_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `album_id` int(11) NOT NULL,
  `title` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `url` text COLLATE utf8_unicode_ci NOT NULL,
  `order` int(11) NOT NULL DEFAULT '0',
  `hits` int(11) NOT NULL DEFAULT '0',
  `author_id` int(11) DEFAULT '0',
  `channel_id` int(11) DEFAULT '0',
  `creation_date` int(11) DEFAULT NULL,
  `last_update` int(11) DEFAULT NULL,
  PRIMARY KEY (`image_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_anasheed_advanced`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_anasheed_advanced` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `perf` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `cright` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `frate` int(11) DEFAULT NULL,
  `srate` int(11) DEFAULT NULL,
  `vres` int(11) DEFAULT NULL,
  `ares` int(11) DEFAULT NULL,
  `vstr` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `astr` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `vbit` int(11) DEFAULT NULL,
  `abit` int(11) DEFAULT NULL,
  `adur` int(11) DEFAULT NULL,
  `width` int(11) DEFAULT NULL,
  `height` int(11) DEFAULT NULL,
  `vlist` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `alist` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_anasheed_anasheed`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_anasheed_anasheed` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `converted` tinyint(1) NOT NULL DEFAULT '0',
  `backup` tinyint(1) NOT NULL DEFAULT '0',
  `title` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `notes` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `description` text CHARACTER SET utf8,
  `meta_keywords` text CHARACTER SET utf8,
  `meta_description` text CHARACTER SET utf8,
  `meta_index` tinyint(1) NOT NULL DEFAULT '1',
  `meta_follow` tinyint(1) NOT NULL DEFAULT '1',
  `link` text COLLATE utf8_unicode_ci,
  `linksize` int(11) NOT NULL DEFAULT '0',
  `frame` tinyint(1) NOT NULL DEFAULT '0',
  `anasheed_banner` tinyint(1) NOT NULL DEFAULT '0',
  `hits` int(10) unsigned DEFAULT '0',
  `downcount` int(11) NOT NULL DEFAULT '0',
  `mytime` int(11) DEFAULT NULL,
  `weight` int(11) NOT NULL DEFAULT '0',
  `comments` int(11) NOT NULL DEFAULT '0',
  `group_id` int(11) NOT NULL DEFAULT '0',
  `parent_id` int(11) NOT NULL DEFAULT '0',
  `channel_id` int(11) DEFAULT NULL,
  `author_id` int(11) DEFAULT NULL,
  `cat_id` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `down` tinyint(1) NOT NULL DEFAULT '2',
  `trial` tinyint(4) NOT NULL DEFAULT '0',
  `cd` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `broken` tinyint(1) NOT NULL DEFAULT '0',
  `vedio` tinyint(1) NOT NULL DEFAULT '0',
  `mirror` tinyint(4) NOT NULL DEFAULT '0',
  `lastmirror` int(11) NOT NULL DEFAULT '0',
  `checktime` int(11) NOT NULL DEFAULT '0',
  `online` int(11) NOT NULL DEFAULT '0',
  `fixed` tinyint(1) NOT NULL DEFAULT '0',
  `archgif` tinyint(1) NOT NULL DEFAULT '0',
  `thumbnail` text COLLATE utf8_unicode_ci,
  `hidden` tinyint(1) NOT NULL DEFAULT '0',
  `lastvisit` int(11) NOT NULL DEFAULT '0',
  `lastupdate` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `order_in_group` int(11) DEFAULT '1',
  `downloader` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `percent` int(11) NOT NULL DEFAULT '0',
  `booking` int(11) NOT NULL DEFAULT '0',
  `is_published` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_anasheed_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_anasheed_comments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `khid` int(11) DEFAULT '0',
  `uid` int(11) DEFAULT '0',
  `uname` varchar(60) COLLATE utf8_unicode_ci DEFAULT NULL,
  `mytime` int(11) NOT NULL DEFAULT '0',
  `comment` text COLLATE utf8_unicode_ci,
  `ip` varchar(15) COLLATE utf8_unicode_ci NOT NULL DEFAULT '0',
  `view` tinyint(1) NOT NULL DEFAULT '0',
  `code` varchar(5) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_anasheed_groups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_anasheed_groups` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `time` int(11) DEFAULT NULL,
  `hits` int(11) NOT NULL DEFAULT '0',
  `child` int(11) NOT NULL DEFAULT '0',
  `anasheed` int(11) NOT NULL DEFAULT '0',
  `size` int(11) NOT NULL DEFAULT '0',
  `dur` int(11) NOT NULL DEFAULT '0',
  `parent_id` int(11) DEFAULT NULL,
  `channel_id` int(11) DEFAULT NULL,
  `author_id` int(11) DEFAULT '0',
  `des` text COLLATE utf8_unicode_ci,
  `description` text CHARACTER SET utf8,
  `meta_keywords` text CHARACTER SET utf8,
  `meta_description` text CHARACTER SET utf8,
  `meta_index` tinyint(1) NOT NULL DEFAULT '1',
  `meta_follow` tinyint(1) NOT NULL DEFAULT '1',
  `module_type` varchar(100) COLLATE utf8_unicode_ci DEFAULT 'anasheed',
  `icon` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_anasheed_mirror`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_anasheed_mirror` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `backup` tinyint(1) NOT NULL DEFAULT '0',
  `khid` int(11) DEFAULT NULL,
  `title` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `link` text COLLATE utf8_unicode_ci,
  `hits` int(10) unsigned DEFAULT '0',
  `linksize` int(11) DEFAULT '0',
  `time` int(11) DEFAULT NULL,
  `down` tinyint(1) NOT NULL DEFAULT '2',
  `trial` tinyint(4) NOT NULL DEFAULT '0',
  `cd` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `backupme` tinyint(1) NOT NULL DEFAULT '0',
  `vedio` tinyint(1) NOT NULL DEFAULT '0',
  `broken` int(11) NOT NULL DEFAULT '0',
  `checktime` int(11) NOT NULL DEFAULT '0',
  `online` int(11) NOT NULL DEFAULT '0',
  `archgif` tinyint(1) NOT NULL DEFAULT '0',
  `thumbnail` text COLLATE utf8_unicode_ci,
  `hidden` tinyint(1) NOT NULL DEFAULT '0',
  `downloader` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `percent` int(11) NOT NULL DEFAULT '0',
  `booking` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_anasheed_mod`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_anasheed_mod` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `aid` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '0',
  `addgroup` tinyint(1) NOT NULL DEFAULT '0',
  `editgroup` tinyint(1) NOT NULL DEFAULT '0',
  `delgroup` tinyint(1) NOT NULL DEFAULT '0',
  `addanasheed` tinyint(1) NOT NULL DEFAULT '0',
  `editanasheed` tinyint(1) NOT NULL DEFAULT '0',
  `delanasheed` tinyint(1) NOT NULL DEFAULT '0',
  `addbanner` tinyint(1) NOT NULL DEFAULT '0',
  `addcomment` tinyint(1) NOT NULL DEFAULT '0',
  `delcomment` tinyint(1) NOT NULL DEFAULT '0',
  `addicon` tinyint(1) NOT NULL DEFAULT '0',
  `rearrange` tinyint(1) NOT NULL DEFAULT '0',
  `addmirror` tinyint(1) NOT NULL DEFAULT '0',
  `editmirror` tinyint(1) NOT NULL DEFAULT '0',
  `delmirror` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_anasheed_setting`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_anasheed_setting` (
  `Id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `theme` text COLLATE utf8_unicode_ci,
  PRIMARY KEY (`Id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_authors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_authors` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uid` int(11) NOT NULL,
  `aid` varchar(25) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `name` varchar(50) COLLATE utf8_unicode_ci DEFAULT NULL,
  `url` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `email` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `pwd` varchar(40) COLLATE utf8_unicode_ci DEFAULT NULL,
  `counter` int(11) NOT NULL DEFAULT '0',
  `radminsuper` tinyint(1) NOT NULL DEFAULT '0',
  `admlanguage` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `feed_back` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `plain` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `key` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `password` text COLLATE utf8_unicode_ci,
  `thumb` text COLLATE utf8_unicode_ci NOT NULL,
  `permissions` text COLLATE utf8_unicode_ci,
  `API` varchar(32) COLLATE utf8_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `id` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_authors_bk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_authors_bk` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uid` int(11) NOT NULL,
  `aid` varchar(25) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `name` varchar(50) COLLATE utf8_unicode_ci DEFAULT NULL,
  `url` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `email` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `pwd` varchar(40) COLLATE utf8_unicode_ci DEFAULT NULL,
  `counter` int(11) NOT NULL DEFAULT '0',
  `radminsuper` tinyint(1) NOT NULL DEFAULT '0',
  `admlanguage` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `feed_back` varchar(100) COLLATE utf8_unicode_ci NOT NULL,
  `plain` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `key` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `password` text COLLATE utf8_unicode_ci NOT NULL,
  `thumb` text COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `id` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_autonews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_autonews` (
  `anid` int(11) NOT NULL AUTO_INCREMENT,
  `catid` int(11) NOT NULL DEFAULT '0',
  `aid` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `title` varchar(80) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `time` varchar(19) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `hometext` text COLLATE utf8_unicode_ci NOT NULL,
  `bodytext` text COLLATE utf8_unicode_ci NOT NULL,
  `topic` int(11) NOT NULL DEFAULT '1',
  `informant` varchar(20) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `notes` text COLLATE utf8_unicode_ci NOT NULL,
  `ihome` int(11) NOT NULL DEFAULT '0',
  `alanguage` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `acomm` int(11) NOT NULL DEFAULT '0',
  `associated` text COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`anid`) USING BTREE,
  KEY `anid` (`anid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_backup_booking`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_backup_booking` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uid` int(11) NOT NULL,
  `itemid` int(11) NOT NULL DEFAULT '0',
  `catid` tinyint(4) NOT NULL,
  `sessionid` int(11) NOT NULL,
  `createtime` int(11) NOT NULL,
  `updatetime` int(11) NOT NULL,
  `size` text COLLATE utf8_unicode_ci NOT NULL,
  `downloaded` text COLLATE utf8_unicode_ci NOT NULL,
  `ip` varchar(32) COLLATE utf8_unicode_ci NOT NULL,
  UNIQUE KEY `id` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_backup_cds`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_backup_cds` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `cd_id` int(11) NOT NULL,
  `divid` tinyint(4) NOT NULL DEFAULT '0',
  `advanced` int(11) NOT NULL DEFAULT '0',
  `files` int(11) NOT NULL DEFAULT '0',
  `size` bigint(20) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_backup_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_backup_sessions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uid` int(11) NOT NULL,
  `itemid` int(11) NOT NULL DEFAULT '0',
  `catid` tinyint(4) NOT NULL DEFAULT '0',
  `createtime` int(11) NOT NULL,
  `updatetime` int(11) NOT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '1',
  `size` text COLLATE utf8_unicode_ci,
  `downloaded` text COLLATE utf8_unicode_ci NOT NULL,
  `count` int(11) NOT NULL DEFAULT '0',
  `speed` int(11) NOT NULL DEFAULT '0',
  `ip` varchar(32) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  UNIQUE KEY `id` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_banned_ip`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_banned_ip` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ip_address` varchar(15) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `reason` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `date` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `id` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_banner`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_banner` (
  `bid` int(11) NOT NULL AUTO_INCREMENT,
  `cid` int(11) NOT NULL DEFAULT '0',
  `name` varchar(50) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `imptotal` int(11) NOT NULL DEFAULT '0',
  `impmade` int(11) NOT NULL DEFAULT '0',
  `clicks` int(11) NOT NULL DEFAULT '0',
  `imageurl` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `clickurl` varchar(200) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `alttext` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `date` datetime DEFAULT NULL,
  `dateend` datetime DEFAULT NULL,
  `position` int(11) NOT NULL DEFAULT '0',
  `active` tinyint(1) NOT NULL DEFAULT '1',
  `ad_class` varchar(5) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `ad_code` text COLLATE utf8_unicode_ci NOT NULL,
  `ad_width` int(11) DEFAULT '0',
  `ad_height` int(11) DEFAULT '0',
  PRIMARY KEY (`bid`) USING BTREE,
  KEY `bid` (`bid`) USING BTREE,
  KEY `cid` (`cid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_banner_clients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_banner_clients` (
  `cid` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `contact` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `email` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `login` varchar(10) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `passwd` varchar(10) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `extrainfo` text COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`cid`) USING BTREE,
  KEY `cid` (`cid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_banner_plans`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_banner_plans` (
  `pid` int(11) NOT NULL AUTO_INCREMENT,
  `active` tinyint(1) NOT NULL DEFAULT '0',
  `name` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `description` text COLLATE utf8_unicode_ci NOT NULL,
  `delivery` varchar(10) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `delivery_type` varchar(25) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `price` varchar(25) COLLATE utf8_unicode_ci NOT NULL DEFAULT '0',
  `buy_links` text COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`pid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_banner_positions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_banner_positions` (
  `apid` int(11) NOT NULL AUTO_INCREMENT,
  `position_number` int(11) NOT NULL DEFAULT '0',
  `position_name` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`apid`) USING BTREE,
  KEY `position_number` (`position_number`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_banner_terms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_banner_terms` (
  `terms_body` text COLLATE utf8_unicode_ci NOT NULL,
  `country` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_banners`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_banners` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `cat` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `title1` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `url1` text COLLATE utf8_unicode_ci,
  `image1` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `title2` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `url2` text COLLATE utf8_unicode_ci,
  `image2` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `title3` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `url3` text COLLATE utf8_unicode_ci,
  `image3` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_banners_ads`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_banners_ads` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `media_id` int(11) DEFAULT '0',
  `creation_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_blocks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_blocks` (
  `bid` int(11) NOT NULL AUTO_INCREMENT,
  `bkey` varchar(15) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `title` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `content` text COLLATE utf8_unicode_ci NOT NULL,
  `url` varchar(200) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `bposition` char(1) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `weight` int(11) NOT NULL DEFAULT '1',
  `active` int(11) NOT NULL DEFAULT '1',
  `refresh` int(11) NOT NULL DEFAULT '0',
  `time` varchar(14) COLLATE utf8_unicode_ci NOT NULL DEFAULT '0',
  `blanguage` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `blockfile` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `view` int(11) NOT NULL DEFAULT '0',
  `expire` varchar(14) COLLATE utf8_unicode_ci NOT NULL DEFAULT '0',
  `action` char(1) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `subscription` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`bid`) USING BTREE,
  KEY `bid` (`bid`) USING BTREE,
  KEY `title` (`title`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_blocks_old`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_blocks_old` (
  `bid` int(11) NOT NULL AUTO_INCREMENT,
  `bkey` varchar(15) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `title` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `content` text COLLATE utf8_unicode_ci NOT NULL,
  `url` varchar(200) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `bposition` char(1) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `weight` int(11) NOT NULL DEFAULT '1',
  `active` int(11) NOT NULL DEFAULT '1',
  `refresh` int(11) NOT NULL DEFAULT '0',
  `time` varchar(14) COLLATE utf8_unicode_ci NOT NULL DEFAULT '0',
  `blanguage` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `blockfile` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `view` int(11) NOT NULL DEFAULT '0',
  `expire` varchar(14) COLLATE utf8_unicode_ci NOT NULL DEFAULT '0',
  `action` char(1) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `subscription` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`bid`) USING BTREE,
  KEY `bid` (`bid`) USING BTREE,
  KEY `title` (`title`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_brokenlinks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_brokenlinks` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `khid` int(11) NOT NULL DEFAULT '0',
  `divid` tinyint(4) NOT NULL DEFAULT '0',
  `title` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `link` text COLLATE utf8_unicode_ci NOT NULL,
  `size` int(11) NOT NULL DEFAULT '0',
  `emails` text COLLATE utf8_unicode_ci,
  `count` int(10) unsigned DEFAULT '0',
  `time` int(11) DEFAULT NULL,
  `cd` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `backupme` tinyint(1) NOT NULL DEFAULT '1',
  `confirmed` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_cat_mod`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_cat_mod` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `aid` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '0',
  `addgroup` tinyint(1) NOT NULL DEFAULT '0',
  `editgroup` tinyint(1) NOT NULL DEFAULT '0',
  `delgroup` tinyint(1) NOT NULL DEFAULT '0',
  `addanasheed` tinyint(1) NOT NULL DEFAULT '0',
  `editanasheed` tinyint(1) NOT NULL DEFAULT '0',
  `delanasheed` tinyint(1) NOT NULL DEFAULT '0',
  `addbanner` tinyint(1) NOT NULL DEFAULT '0',
  `addcomment` tinyint(1) NOT NULL DEFAULT '0',
  `delcomment` tinyint(1) NOT NULL DEFAULT '0',
  `addicon` tinyint(1) NOT NULL DEFAULT '0',
  `rearrange` tinyint(1) NOT NULL DEFAULT '0',
  `addmirror` tinyint(1) NOT NULL DEFAULT '0',
  `editmirror` tinyint(1) NOT NULL DEFAULT '0',
  `delmirror` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_cd_image_details`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_cd_image_details` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `image_cd_title` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `image_file_name` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `file_type` varchar(50) COLLATE utf8_unicode_ci DEFAULT NULL,
  `image_link` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `creation_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_cds_images`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_cds_images` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `cd_id` int(11) DEFAULT NULL,
  `image` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `creation_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_cds_links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_cds_links` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `cd_id` int(11) DEFAULT NULL,
  `link` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `creation_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_chat`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_chat` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `room` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `text` text COLLATE utf8_unicode_ci NOT NULL,
  `ip` varchar(15) COLLATE utf8_unicode_ci DEFAULT NULL,
  `del` tinyint(1) NOT NULL DEFAULT '0',
  `hits` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_cities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_cities` (
  `id` mediumint(9) NOT NULL DEFAULT '0',
  `local_id` mediumint(9) NOT NULL DEFAULT '0',
  `city` varchar(65) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `cc` char(2) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `country` varchar(35) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_comments` (
  `tid` int(11) NOT NULL AUTO_INCREMENT,
  `pid` int(11) NOT NULL DEFAULT '0',
  `sid` int(11) NOT NULL DEFAULT '0',
  `date` datetime DEFAULT NULL,
  `name` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `email` varchar(60) COLLATE utf8_unicode_ci DEFAULT NULL,
  `url` varchar(60) COLLATE utf8_unicode_ci DEFAULT NULL,
  `host_name` varchar(60) COLLATE utf8_unicode_ci DEFAULT NULL,
  `subject` varchar(85) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `comment` text COLLATE utf8_unicode_ci NOT NULL,
  `score` tinyint(4) NOT NULL DEFAULT '0',
  `reason` tinyint(4) NOT NULL DEFAULT '0',
  `last_moderation_ip` varchar(15) COLLATE utf8_unicode_ci DEFAULT '0',
  PRIMARY KEY (`tid`) USING BTREE,
  KEY `tid` (`tid`) USING BTREE,
  KEY `pid` (`pid`) USING BTREE,
  KEY `sid` (`sid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_comments_moderated`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_comments_moderated` (
  `tid` int(11) NOT NULL AUTO_INCREMENT,
  `pid` int(11) NOT NULL DEFAULT '0',
  `sid` int(11) NOT NULL DEFAULT '0',
  `date` datetime DEFAULT NULL,
  `name` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `email` varchar(60) COLLATE utf8_unicode_ci DEFAULT NULL,
  `url` varchar(60) COLLATE utf8_unicode_ci DEFAULT NULL,
  `host_name` varchar(60) COLLATE utf8_unicode_ci DEFAULT NULL,
  `subject` varchar(85) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `comment` text COLLATE utf8_unicode_ci NOT NULL,
  `score` tinyint(4) NOT NULL DEFAULT '0',
  `reason` tinyint(4) NOT NULL DEFAULT '0',
  `last_moderation_ip` varchar(15) COLLATE utf8_unicode_ci DEFAULT '0',
  PRIMARY KEY (`tid`) USING BTREE,
  KEY `tid` (`tid`) USING BTREE,
  KEY `pid` (`pid`) USING BTREE,
  KEY `sid` (`sid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_communication`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_communication` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8_unicode_ci NOT NULL,
  `tel` varchar(15) COLLATE utf8_unicode_ci NOT NULL,
  `region` varchar(100) COLLATE utf8_unicode_ci NOT NULL,
  `email` varchar(100) COLLATE utf8_unicode_ci NOT NULL,
  `facebook_page` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `age` int(11) NOT NULL,
  `job` varchar(100) COLLATE utf8_unicode_ci NOT NULL,
  `experience` text COLLATE utf8_unicode_ci NOT NULL,
  `personallity` text COLLATE utf8_unicode_ci NOT NULL,
  `city` varchar(100) COLLATE utf8_unicode_ci NOT NULL,
  `creation_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_config`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_config` (
  `sitename` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `nukeurl` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `site_logo` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `slogan` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `startdate` varchar(50) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `adminmail` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `anonpost` tinyint(1) NOT NULL DEFAULT '0',
  `Default_Theme` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `foot1` text COLLATE utf8_unicode_ci NOT NULL,
  `foot2` text COLLATE utf8_unicode_ci NOT NULL,
  `foot3` text COLLATE utf8_unicode_ci NOT NULL,
  `commentlimit` int(11) NOT NULL DEFAULT '4096',
  `anonymous` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `minpass` tinyint(1) NOT NULL DEFAULT '5',
  `pollcomm` tinyint(1) NOT NULL DEFAULT '1',
  `articlecomm` tinyint(1) NOT NULL DEFAULT '1',
  `broadcast_msg` tinyint(1) NOT NULL DEFAULT '1',
  `my_headlines` tinyint(1) NOT NULL DEFAULT '1',
  `top` int(11) NOT NULL DEFAULT '10',
  `storyhome` int(11) NOT NULL DEFAULT '10',
  `user_news` tinyint(1) NOT NULL DEFAULT '1',
  `oldnum` int(11) NOT NULL DEFAULT '30',
  `ultramode` tinyint(1) NOT NULL DEFAULT '0',
  `banners` tinyint(1) NOT NULL DEFAULT '1',
  `backend_title` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `backend_language` varchar(10) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `language` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `locale` varchar(10) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `multilingual` tinyint(1) NOT NULL DEFAULT '0',
  `useflags` tinyint(1) NOT NULL DEFAULT '0',
  `notify` tinyint(1) NOT NULL DEFAULT '0',
  `notify_email` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `notify_subject` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `notify_message` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `notify_from` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `moderate` tinyint(1) NOT NULL DEFAULT '0',
  `admingraphic` tinyint(1) NOT NULL DEFAULT '1',
  `httpref` tinyint(1) NOT NULL DEFAULT '1',
  `httprefmax` int(11) NOT NULL DEFAULT '1000',
  `CensorMode` tinyint(1) NOT NULL DEFAULT '3',
  `CensorReplace` varchar(10) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `copyright` text COLLATE utf8_unicode_ci NOT NULL,
  `Version_Num` varchar(10) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`sitename`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_confirm`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_confirm` (
  `confirm_id` char(32) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `session_id` char(32) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `code` char(6) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`session_id`,`confirm_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_contact_us`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_contact_us` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_name` varchar(150) COLLATE utf8_unicode_ci DEFAULT NULL,
  `user_email` varchar(150) COLLATE utf8_unicode_ci DEFAULT NULL,
  `subject` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `message_text` text COLLATE utf8_unicode_ci,
  `status` int(11) NOT NULL DEFAULT '0',
  `contact_cat_id` int(11) DEFAULT '0',
  `creation_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_contact_us_cats`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_contact_us_cats` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `cat_name` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `creation_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_contact_us_replies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_contact_us_replies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `mail_id` int(11) DEFAULT NULL,
  `subject` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `message` text COLLATE utf8_unicode_ci,
  `sender` varchar(250) COLLATE utf8_unicode_ci DEFAULT 'ÅÏÇÑÉ ãæÞÚ ÇáØÑíÞ Åáì Çááå',
  `creation_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_counter`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_counter` (
  `type` varchar(80) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `var` varchar(80) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `count` int(10) unsigned NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_default_picasa_album`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_default_picasa_album` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `album_id` bigint(20) DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_division_division`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_division_division` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `time` int(11) DEFAULT NULL,
  `hits` int(11) NOT NULL DEFAULT '0',
  `child` int(11) NOT NULL DEFAULT '0',
  `items` int(11) NOT NULL DEFAULT '0',
  `parent_id` int(11) DEFAULT NULL,
  `des` text COLLATE utf8_unicode_ci NOT NULL,
  `icon` tinyint(4) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_division_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_division_items` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `notes` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `linksize` int(11) NOT NULL DEFAULT '0',
  `banner` tinyint(1) NOT NULL DEFAULT '0',
  `hits` int(10) unsigned DEFAULT '0',
  `downcount` int(11) NOT NULL DEFAULT '0',
  `mytime` int(11) DEFAULT NULL,
  `weight` int(11) NOT NULL DEFAULT '0',
  `comments` int(11) NOT NULL DEFAULT '0',
  `group_id` int(11) NOT NULL DEFAULT '0',
  `parent_id` int(11) NOT NULL DEFAULT '0',
  `cat_id` tinyint(4) NOT NULL DEFAULT '0',
  `original_id` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_downloads_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_downloads_categories` (
  `cid` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(50) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `cdescription` text COLLATE utf8_unicode_ci NOT NULL,
  `parentid` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`cid`) USING BTREE,
  KEY `cid` (`cid`) USING BTREE,
  KEY `title` (`title`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_downloads_downloads`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_downloads_downloads` (
  `lid` int(11) NOT NULL AUTO_INCREMENT,
  `cid` int(11) NOT NULL DEFAULT '0',
  `sid` int(11) NOT NULL DEFAULT '0',
  `title` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `url` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `description` text COLLATE utf8_unicode_ci NOT NULL,
  `date` datetime DEFAULT NULL,
  `name` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `email` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `hits` int(11) NOT NULL DEFAULT '0',
  `submitter` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `downloadratingsummary` double(6,4) NOT NULL DEFAULT '0.0000',
  `totalvotes` int(11) NOT NULL DEFAULT '0',
  `totalcomments` int(11) NOT NULL DEFAULT '0',
  `filesize` int(11) NOT NULL DEFAULT '0',
  `version` varchar(10) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `homepage` varchar(200) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`lid`) USING BTREE,
  KEY `lid` (`lid`) USING BTREE,
  KEY `cid` (`cid`) USING BTREE,
  KEY `sid` (`sid`) USING BTREE,
  KEY `title` (`title`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_downloads_downloads_backup`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_downloads_downloads_backup` (
  `lid` int(11) NOT NULL AUTO_INCREMENT,
  `cid` int(11) NOT NULL DEFAULT '0',
  `sid` int(11) NOT NULL DEFAULT '0',
  `title` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `url` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `description` text COLLATE utf8_unicode_ci NOT NULL,
  `date` datetime DEFAULT NULL,
  `name` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `email` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `hits` int(11) NOT NULL DEFAULT '0',
  `submitter` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `downloadratingsummary` double(6,4) NOT NULL DEFAULT '0.0000',
  `totalvotes` int(11) NOT NULL DEFAULT '0',
  `totalcomments` int(11) NOT NULL DEFAULT '0',
  `filesize` int(11) NOT NULL DEFAULT '0',
  `version` varchar(10) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `homepage` varchar(200) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`lid`) USING BTREE,
  KEY `lid` (`lid`) USING BTREE,
  KEY `cid` (`cid`) USING BTREE,
  KEY `sid` (`sid`) USING BTREE,
  KEY `title` (`title`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_downloads_editorials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_downloads_editorials` (
  `downloadid` int(11) NOT NULL DEFAULT '0',
  `adminid` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `editorialtimestamp` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `editorialtext` text COLLATE utf8_unicode_ci NOT NULL,
  `editorialtitle` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`downloadid`),
  KEY `downloadid` (`downloadid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_downloads_modrequest`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_downloads_modrequest` (
  `requestid` int(11) NOT NULL AUTO_INCREMENT,
  `lid` int(11) NOT NULL DEFAULT '0',
  `cid` int(11) NOT NULL DEFAULT '0',
  `sid` int(11) NOT NULL DEFAULT '0',
  `title` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `url` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `description` text COLLATE utf8_unicode_ci NOT NULL,
  `modifysubmitter` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `brokendownload` int(11) NOT NULL DEFAULT '0',
  `name` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `email` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `filesize` int(11) NOT NULL DEFAULT '0',
  `version` varchar(10) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `homepage` varchar(200) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`requestid`) USING BTREE,
  UNIQUE KEY `requestid` (`requestid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_downloads_newdownload`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_downloads_newdownload` (
  `lid` int(11) NOT NULL AUTO_INCREMENT,
  `cid` int(11) NOT NULL DEFAULT '0',
  `sid` int(11) NOT NULL DEFAULT '0',
  `title` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `url` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `description` text COLLATE utf8_unicode_ci NOT NULL,
  `name` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `email` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `submitter` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `filesize` int(11) NOT NULL DEFAULT '0',
  `version` varchar(10) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `homepage` varchar(200) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`lid`) USING BTREE,
  KEY `lid` (`lid`) USING BTREE,
  KEY `cid` (`cid`) USING BTREE,
  KEY `sid` (`sid`) USING BTREE,
  KEY `title` (`title`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_downloads_votedata`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_downloads_votedata` (
  `ratingdbid` int(11) NOT NULL AUTO_INCREMENT,
  `ratinglid` int(11) NOT NULL DEFAULT '0',
  `ratinguser` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `rating` int(11) NOT NULL DEFAULT '0',
  `ratinghostname` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `ratingcomments` text COLLATE utf8_unicode_ci NOT NULL,
  `ratingtimestamp` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`ratingdbid`),
  KEY `ratingdbid` (`ratingdbid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_encyclopedia`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_encyclopedia` (
  `eid` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `description` text COLLATE utf8_unicode_ci NOT NULL,
  `elanguage` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `active` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`eid`) USING BTREE,
  KEY `eid` (`eid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_encyclopedia_text`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_encyclopedia_text` (
  `tid` int(11) NOT NULL AUTO_INCREMENT,
  `eid` int(11) NOT NULL DEFAULT '0',
  `title` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `text` text COLLATE utf8_unicode_ci NOT NULL,
  `counter` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`tid`) USING BTREE,
  KEY `tid` (`tid`) USING BTREE,
  KEY `eid` (`eid`) USING BTREE,
  KEY `title` (`title`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_facebook_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_facebook_data` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `option_name` text COLLATE utf8_unicode_ci,
  `option_value` text COLLATE utf8_unicode_ci,
  `creation_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_faqanswer`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_faqanswer` (
  `id` tinyint(4) NOT NULL AUTO_INCREMENT,
  `id_cat` tinyint(4) NOT NULL DEFAULT '0',
  `question` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `answer` text COLLATE utf8_unicode_ci,
  PRIMARY KEY (`id`) USING BTREE,
  KEY `id` (`id`) USING BTREE,
  KEY `id_cat` (`id_cat`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_faqcategories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_faqcategories` (
  `id_cat` tinyint(4) NOT NULL AUTO_INCREMENT,
  `categories` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `flanguage` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`id_cat`) USING BTREE,
  KEY `id_cat` (`id_cat`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_fatawa`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_fatawa` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `cat_id` int(10) unsigned NOT NULL DEFAULT '0',
  `question` text COLLATE utf8_unicode_ci,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_fatawa_clips`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_fatawa_clips` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `fatwa_id` int(10) unsigned NOT NULL DEFAULT '0',
  `url` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `sheikh_id` int(10) unsigned NOT NULL DEFAULT '0',
  `answer` text COLLATE utf8_unicode_ci,
  `weight` int(10) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_fatawa_links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_fatawa_links` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `clip_id` int(10) unsigned NOT NULL DEFAULT '0',
  `description` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `url` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `size` varchar(50) COLLATE utf8_unicode_ci DEFAULT NULL,
  `is_working` enum('1','0') COLLATE utf8_unicode_ci DEFAULT '1',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_fatawa_questions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_fatawa_questions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `topic_id` int(10) unsigned NOT NULL,
  `author_id` int(10) unsigned NOT NULL,
  `question` varchar(500) COLLATE utf8_unicode_ci NOT NULL,
  `answer` text COLLATE utf8_unicode_ci NOT NULL,
  `media_link` varchar(150) COLLATE utf8_unicode_ci NOT NULL,
  `media_size` smallint(6) NOT NULL,
  `media_type` varchar(7) COLLATE utf8_unicode_ci NOT NULL DEFAULT '' COMMENT 'video||audio',
  `created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_fatawa_topics`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_fatawa_topics` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `cat_id` int(10) unsigned NOT NULL,
  `topic` varbinary(255) NOT NULL,
  `added` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_fatwa_general_questions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_fatwa_general_questions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `question_text` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8,
  `meta_keywords` text CHARACTER SET utf8,
  `meta_description` text CHARACTER SET utf8,
  `meta_index` tinyint(1) NOT NULL DEFAULT '1',
  `meta_follow` tinyint(1) NOT NULL DEFAULT '1',
  `topic_id` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `num_view` int(11) DEFAULT '0',
  `author_id` int(11) NOT NULL DEFAULT '0',
  `channel_id` int(11) DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_fatwa_questions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_fatwa_questions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `topic_id` int(11) DEFAULT '0',
  `general_question_id` varchar(255) COLLATE utf8_unicode_ci DEFAULT '0',
  `question_text` text COLLATE utf8_unicode_ci,
  `auther_id` int(11) DEFAULT '0' COMMENT 'اسم الشيخ',
  `channel_id` int(11) DEFAULT '0',
  `answer_text` text COLLATE utf8_unicode_ci,
  `media_type` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT 'audio || video',
  `media_link` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT 'url',
  `media_size` double DEFAULT '0' COMMENT 'ai 25 MB',
  `place_of_fatwa` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `date_of_fatwa` date DEFAULT NULL,
  `db_insertion_date` date DEFAULT NULL,
  `num_view` int(11) DEFAULT '0',
  `num_download` int(11) DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_fatwa_topics`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_fatwa_topics` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `topic_name` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8,
  `meta_keywords` text CHARACTER SET utf8,
  `meta_description` text CHARACTER SET utf8,
  `meta_index` tinyint(1) NOT NULL DEFAULT '1',
  `meta_follow` tinyint(1) NOT NULL DEFAULT '1',
  `parent_id` int(11) DEFAULT '0' COMMENT 'get from tree',
  `db_insertion_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `author_id` int(11) NOT NULL DEFAULT '0',
  `channel_id` int(11) DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_fb_autopost`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_fb_autopost` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `thumb` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `url` text COLLATE utf8_unicode_ci,
  `notes` text COLLATE utf8_unicode_ci,
  `share_time` timestamp NULL DEFAULT NULL,
  `share_num` varchar(50) COLLATE utf8_unicode_ci DEFAULT 'Once',
  `_default` varchar(5) COLLATE utf8_unicode_ci DEFAULT 'yes',
  `_order` varchar(11) COLLATE utf8_unicode_ci DEFAULT NULL,
  `_status` varchar(10) COLLATE utf8_unicode_ci DEFAULT 'notsent',
  `_repeat` varchar(5) COLLATE utf8_unicode_ci DEFAULT 'no' COMMENT 'yes or no',
  `post_type` varchar(50) COLLATE utf8_unicode_ci NOT NULL DEFAULT 'url',
  `page_id` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `creation_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `source_url` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL COMMENT 'post source url',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_fb_autopost_options`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_fb_autopost_options` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `_key` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `_value` text COLLATE utf8_unicode_ci,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_gallery_albums_zipped_files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_gallery_albums_zipped_files` (
  `ID` int(11) NOT NULL AUTO_INCREMENT,
  `zip_file_uri` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `delete_time` datetime DEFAULT NULL,
  `creation_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`ID`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_governments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_governments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `parent_id` int(11) DEFAULT NULL,
  `name` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `creation_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_groups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_groups` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `description` text COLLATE utf8_unicode_ci NOT NULL,
  `points` int(11) NOT NULL DEFAULT '0',
  KEY `id` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_groups_points`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_groups_points` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `points` int(11) NOT NULL DEFAULT '0',
  KEY `id` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_headlines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_headlines` (
  `hid` int(11) NOT NULL AUTO_INCREMENT,
  `sitename` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `headlinesurl` varchar(200) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`hid`) USING BTREE,
  KEY `hid` (`hid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_hedaya_authors_images`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_hedaya_authors_images` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `author_id` int(11) DEFAULT NULL,
  `author_img` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `creation_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_hedaya_lessons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_hedaya_lessons` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ls_title` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `author_id` int(11) DEFAULT NULL,
  `ls_date` datetime DEFAULT NULL,
  `ls_room` varchar(20) COLLATE utf8_unicode_ci NOT NULL DEFAULT 'hedaya',
  `ls_desc` text COLLATE utf8_unicode_ci,
  `ls_rec_link` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `ls_inter_link` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `ls_repeat` enum('yes','no') COLLATE utf8_unicode_ci DEFAULT 'no',
  `ls_repeat_every` enum('day','week','month','year') COLLATE utf8_unicode_ci DEFAULT NULL,
  `ls_show` enum('0','1') COLLATE utf8_unicode_ci DEFAULT '1',
  `ls_expired` enum('0','1') COLLATE utf8_unicode_ci DEFAULT '0',
  `creation_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `ls_room_id` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_hedaya_waiting`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_hedaya_waiting` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `lesson_id` int(11) DEFAULT NULL,
  `write_time` datetime DEFAULT NULL,
  `written` enum('yes','no') COLLATE utf8_unicode_ci NOT NULL DEFAULT 'no',
  `creation_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_help`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_help` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `html` text COLLATE utf8_unicode_ci NOT NULL,
  `module` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `lastupdate` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_high_rank`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_high_rank` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `content` text COLLATE utf8_unicode_ci,
  `creation_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_home_files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_home_files` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `hf_title` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `hf_show` enum('yes','no') COLLATE utf8_unicode_ci NOT NULL DEFAULT 'yes',
  `hf_sound_file` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `hf_desc` text COLLATE utf8_unicode_ci,
  `hf_thumb` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `creation_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_home_files_mawad`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_home_files_mawad` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `hf_id` int(11) DEFAULT NULL,
  `m_title` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `m_link` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `creation_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_advanced`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_advanced` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `perf` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `cright` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `frate` int(11) DEFAULT NULL,
  `srate` int(11) DEFAULT NULL,
  `vres` int(11) DEFAULT NULL,
  `ares` int(11) DEFAULT NULL,
  `vstr` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `astr` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `vbit` int(11) DEFAULT NULL,
  `abit` int(11) DEFAULT NULL,
  `adur` int(11) DEFAULT NULL,
  `width` int(11) DEFAULT NULL,
  `height` int(11) DEFAULT NULL,
  `vlist` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `alist` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_advanced_m`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_advanced_m` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `perf` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `cright` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `frate` int(11) DEFAULT NULL,
  `srate` int(11) DEFAULT NULL,
  `vres` int(11) DEFAULT NULL,
  `ares` int(11) DEFAULT NULL,
  `vstr` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `astr` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `vbit` int(11) DEFAULT NULL,
  `abit` int(11) DEFAULT NULL,
  `adur` int(11) DEFAULT NULL,
  `width` int(11) DEFAULT NULL,
  `height` int(11) DEFAULT NULL,
  `vlist` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `alist` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_advfile`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_advfile` (
  `id` int(11) DEFAULT NULL,
  `code` text COLLATE utf8_unicode_ci,
  `credit` int(11) DEFAULT '0',
  `audio_url` text COLLATE utf8_unicode_ci,
  `small_thumb` tinyint(1) NOT NULL DEFAULT '0',
  `large_thumb` tinyint(1) NOT NULL DEFAULT '0',
  UNIQUE KEY `khid` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_authors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_authors` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `prename` varchar(20) COLLATE utf8_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8,
  `meta_keywords` text CHARACTER SET utf8,
  `meta_description` text CHARACTER SET utf8,
  `meta_index` tinyint(1) NOT NULL DEFAULT '1',
  `meta_follow` tinyint(1) NOT NULL DEFAULT '1',
  `audio` int(11) NOT NULL DEFAULT '0',
  `vedio` int(11) NOT NULL DEFAULT '0',
  `fatwa` int(11) NOT NULL DEFAULT '0',
  `pdf` int(11) NOT NULL DEFAULT '0',
  `des` text COLLATE utf8_unicode_ci,
  `author_image` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `block` text COLLATE utf8_unicode_ci,
  `banner` int(11) NOT NULL DEFAULT '0',
  `advfile` int(11) NOT NULL DEFAULT '0',
  `hidden` tinyint(1) NOT NULL DEFAULT '0',
  `topdownload` text COLLATE utf8_unicode_ci,
  `topnews` text COLLATE utf8_unicode_ci,
  `time` int(11) NOT NULL DEFAULT '0',
  `updatetime` int(11) NOT NULL DEFAULT '0',
  `docx` int(11) NOT NULL DEFAULT '0',
  `stats` text COLLATE utf8_unicode_ci,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_authors_location`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_authors_location` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `author_id` int(11) NOT NULL DEFAULT '0',
  `location_id` int(11) NOT NULL DEFAULT '0',
  `count` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `id` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_cat`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_cat` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `notes` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `count` int(10) unsigned DEFAULT '0',
  `time` int(11) DEFAULT NULL,
  `lastauthor` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_cat_mod`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_cat_mod` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `aid` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '0',
  `addgroup` tinyint(1) NOT NULL DEFAULT '0',
  `editgroup` tinyint(1) NOT NULL DEFAULT '0',
  `delgroup` tinyint(1) NOT NULL DEFAULT '0',
  `addanasheed` tinyint(1) NOT NULL DEFAULT '0',
  `editanasheed` tinyint(1) NOT NULL DEFAULT '0',
  `delanasheed` tinyint(1) NOT NULL DEFAULT '0',
  `addbanner` tinyint(1) NOT NULL DEFAULT '0',
  `addcomment` tinyint(1) NOT NULL DEFAULT '0',
  `delcomment` tinyint(1) NOT NULL DEFAULT '0',
  `addicon` tinyint(1) NOT NULL DEFAULT '0',
  `rearrange` tinyint(1) NOT NULL DEFAULT '0',
  `addmirror` tinyint(1) NOT NULL DEFAULT '0',
  `editmirror` tinyint(1) NOT NULL DEFAULT '0',
  `delmirror` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_comments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `khid` int(11) DEFAULT '0',
  `uid` int(11) DEFAULT '0',
  `uname` varchar(60) COLLATE utf8_unicode_ci DEFAULT NULL,
  `uemail` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `mytime` int(11) NOT NULL DEFAULT '0',
  `comment` text COLLATE utf8_unicode_ci,
  `view` tinyint(1) NOT NULL DEFAULT '0',
  `ip` varchar(15) COLLATE utf8_unicode_ci DEFAULT NULL,
  `code` varchar(5) COLLATE utf8_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_forumnews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_forumnews` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `threadid` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_groups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_groups` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8,
  `meta_keywords` text COLLATE utf8_unicode_ci,
  `meta_description` text COLLATE utf8_unicode_ci,
  `meta_index` tinyint(1) NOT NULL DEFAULT '1',
  `meta_follow` tinyint(1) NOT NULL DEFAULT '1',
  `time` int(11) DEFAULT NULL,
  `count` int(11) NOT NULL DEFAULT '0',
  `size` int(11) NOT NULL DEFAULT '0',
  `dur` int(11) NOT NULL DEFAULT '0',
  `author_id` int(11) DEFAULT NULL,
  `channel_id` int(11) NOT NULL DEFAULT '0',
  `des` text COLLATE utf8_unicode_ci,
  `cat` text COLLATE utf8_unicode_ci,
  `vedio` int(11) NOT NULL DEFAULT '0',
  `banner` int(11) NOT NULL DEFAULT '0',
  `advfile` int(11) NOT NULL DEFAULT '0',
  `hidden` tinyint(1) NOT NULL DEFAULT '0',
  `lastupdate` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_groups_location`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_groups_location` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `group_id` int(11) NOT NULL DEFAULT '0',
  `location_id` int(11) NOT NULL DEFAULT '0',
  `count` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `id` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_khotab`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_khotab` (
  `id` bigint(6) unsigned NOT NULL AUTO_INCREMENT,
  `in_storage` tinyint(1) DEFAULT '0',
  `converted` tinyint(4) NOT NULL DEFAULT '0',
  `backup` tinyint(1) NOT NULL DEFAULT '0',
  `title` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `notes` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `author` int(6) DEFAULT NULL,
  `channel_id` int(11) NOT NULL,
  `description` text CHARACTER SET utf8,
  `meta_keywords` text CHARACTER SET utf8,
  `meta_description` text CHARACTER SET utf8,
  `meta_index` tinyint(1) NOT NULL DEFAULT '1',
  `meta_follow` tinyint(1) NOT NULL DEFAULT '1',
  `link` text COLLATE utf8_unicode_ci,
  `linksize` int(11) NOT NULL DEFAULT '0',
  `mobile` tinyint(1) NOT NULL DEFAULT '0',
  `pdf` int(11) NOT NULL DEFAULT '0',
  `banner` tinyint(1) NOT NULL DEFAULT '0',
  `hits` int(6) unsigned DEFAULT '0',
  `downcount` int(9) NOT NULL DEFAULT '0',
  `vedio` int(1) NOT NULL DEFAULT '0',
  `time` int(11) DEFAULT NULL,
  `ser_id` int(6) NOT NULL DEFAULT '0',
  `weight` int(10) NOT NULL DEFAULT '0',
  `comments` int(6) NOT NULL DEFAULT '0',
  `cat` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '|',
  `group_id` int(6) NOT NULL DEFAULT '0',
  `mirror` int(4) NOT NULL DEFAULT '0',
  `lastmirror` int(11) DEFAULT NULL,
  `advfile` int(7) NOT NULL DEFAULT '0',
  `down` tinyint(1) NOT NULL DEFAULT '2',
  `trial` tinyint(4) NOT NULL DEFAULT '0',
  `cd` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `newslist` tinyint(1) NOT NULL DEFAULT '1',
  `broken` int(11) NOT NULL DEFAULT '0',
  `checktime` int(11) NOT NULL DEFAULT '0',
  `online` int(11) NOT NULL DEFAULT '0',
  `fixed` tinyint(1) NOT NULL DEFAULT '0',
  `archgif` tinyint(1) NOT NULL DEFAULT '0',
  `thumbnail` text COLLATE utf8_unicode_ci,
  `hidden` tinyint(1) NOT NULL DEFAULT '0',
  `lastvisit` int(11) DEFAULT NULL,
  `frame` tinyint(1) NOT NULL DEFAULT '0',
  `gif` tinyint(1) NOT NULL DEFAULT '0',
  `build_thumb` tinyint(1) NOT NULL DEFAULT '0',
  `m_lastupdate` varchar(100) COLLATE utf8_unicode_ci DEFAULT '',
  `downloader` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `uploader` varchar(256) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `addeddate` datetime DEFAULT NULL,
  `leeched` tinyint(4) NOT NULL DEFAULT '0',
  `location_id` int(11) NOT NULL DEFAULT '0',
  `pdf_time` int(11) NOT NULL DEFAULT '0',
  `percent` int(3) NOT NULL DEFAULT '0',
  `docx` int(11) NOT NULL DEFAULT '0',
  `docx_time` int(11) NOT NULL DEFAULT '0',
  `booking` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `idx_home_lastmirror` (`vedio`,`newslist`,`lastmirror`),
  KEY `idx_khotab_author_listing` (`author`,`vedio`,`ser_id`,`group_id`),
  KEY `idx_khotab_channel_listing` (`channel_id`,`vedio`,`ser_id`,`group_id`),
  KEY `idx_khotab_pdf` (`pdf`),
  KEY `idx_khotab_news_listing` (`vedio`,`weight`,`time`),
  KEY `idx_khotab_day_listing` (`vedio`,`time`),
  KEY `idx_khotab_location` (`location_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = latin1 */ ;
/*!50003 SET character_set_results = latin1 */ ;
/*!50003 SET collation_connection  = latin1_swedish_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER trg_khotab_after_insert
AFTER INSERT ON nuke_islamic_khotab
FOR EACH ROW
BEGIN
    CALL sync_khotab_categories(NEW.id, NEW.cat);
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = latin1 */ ;
/*!50003 SET character_set_results = latin1 */ ;
/*!50003 SET collation_connection  = latin1_swedish_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER trg_khotab_after_update
AFTER UPDATE ON nuke_islamic_khotab
FOR EACH ROW
BEGIN
    IF OLD.cat <> NEW.cat THEN
        CALL sync_khotab_categories(NEW.id, NEW.cat);
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = latin1 */ ;
/*!50003 SET character_set_results = latin1 */ ;
/*!50003 SET collation_connection  = latin1_swedish_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER trg_khotab_after_delete
AFTER DELETE ON nuke_islamic_khotab
FOR EACH ROW
BEGIN
    DELETE FROM khotab_category_index WHERE khotab_id = OLD.id;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
DROP TABLE IF EXISTS `nuke_islamic_khotab_backup`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_khotab_backup` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ref_id` bigint(20) unsigned NOT NULL,
  `converted` tinyint(3) unsigned DEFAULT NULL,
  `backup` tinyint(3) unsigned DEFAULT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `author` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `channel_id` bigint(20) unsigned DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `meta_keywords` text COLLATE utf8mb4_unicode_ci,
  `meta_description` text COLLATE utf8mb4_unicode_ci,
  `meta_index` tinyint(3) unsigned DEFAULT NULL,
  `meta_follow` tinyint(3) unsigned DEFAULT NULL,
  `link` text COLLATE utf8mb4_unicode_ci,
  `linksize` bigint(20) unsigned DEFAULT NULL,
  `mobile` tinyint(3) unsigned DEFAULT NULL,
  `pdf` smallint(6) DEFAULT '0',
  `banner` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `hits` bigint(20) unsigned DEFAULT NULL,
  `downcount` bigint(20) unsigned DEFAULT NULL,
  `vedio` tinyint(3) unsigned DEFAULT NULL,
  `time` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ser_id` bigint(20) unsigned DEFAULT NULL,
  `weight` int(11) DEFAULT NULL,
  `comments` tinyint(3) unsigned DEFAULT NULL,
  `cat` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `group_id` bigint(20) unsigned DEFAULT NULL,
  `mirror` text COLLATE utf8mb4_unicode_ci,
  `lastmirror` text COLLATE utf8mb4_unicode_ci,
  `advfile` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `down` tinyint(3) unsigned DEFAULT NULL,
  `trial` tinyint(3) unsigned DEFAULT NULL,
  `cd` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `newslist` tinyint(3) unsigned DEFAULT NULL,
  `broken` tinyint(3) unsigned DEFAULT NULL,
  `checktime` datetime DEFAULT NULL,
  `online` bigint(20) DEFAULT NULL,
  `fixed` tinyint(3) unsigned DEFAULT NULL,
  `archgif` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `thumbnail` text COLLATE utf8mb4_unicode_ci,
  `hidden` tinyint(3) unsigned DEFAULT NULL,
  `lastvisit` datetime DEFAULT NULL,
  `frame` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gif` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `build_thumb` tinyint(3) unsigned DEFAULT NULL,
  `m_lastupdate` datetime DEFAULT NULL,
  `downloader` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `uploader` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `addeddate` datetime DEFAULT NULL,
  `leeched` bigint(20) unsigned DEFAULT NULL,
  `location_id` bigint(20) unsigned DEFAULT NULL,
  `pdf_time` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `percent` int(11) DEFAULT NULL,
  `docx` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `docx_time` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `booking` bigint(20) DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nuke_islamic_khotab_backup_ref_id_unique` (`ref_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_khotab_old`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_khotab_old` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `converted` tinyint(4) NOT NULL DEFAULT '0',
  `backup` tinyint(1) NOT NULL DEFAULT '0',
  `title` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `notes` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `author` int(11) DEFAULT NULL,
  `channel_id` int(11) NOT NULL,
  `description` text CHARACTER SET utf8,
  `meta_keywords` text CHARACTER SET utf8,
  `meta_description` text CHARACTER SET utf8,
  `meta_index` tinyint(1) NOT NULL DEFAULT '1',
  `meta_follow` tinyint(1) NOT NULL DEFAULT '1',
  `link` text COLLATE utf8_unicode_ci,
  `linksize` int(11) NOT NULL DEFAULT '0',
  `mobile` tinyint(1) NOT NULL DEFAULT '0',
  `pdf` int(11) NOT NULL DEFAULT '0',
  `banner` tinyint(1) NOT NULL DEFAULT '0',
  `hits` int(10) unsigned DEFAULT '0',
  `downcount` int(11) NOT NULL DEFAULT '0',
  `vedio` int(11) NOT NULL DEFAULT '0',
  `time` int(11) DEFAULT NULL,
  `ser_id` int(11) NOT NULL DEFAULT '0',
  `weight` int(11) NOT NULL DEFAULT '0',
  `comments` int(11) NOT NULL DEFAULT '0',
  `cat` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '|',
  `group_id` int(11) NOT NULL DEFAULT '0',
  `mirror` int(11) NOT NULL DEFAULT '0',
  `lastmirror` int(11) DEFAULT NULL,
  `advfile` int(11) NOT NULL DEFAULT '0',
  `down` tinyint(1) NOT NULL DEFAULT '2',
  `trial` tinyint(4) NOT NULL DEFAULT '0',
  `cd` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `newslist` tinyint(1) NOT NULL DEFAULT '1',
  `broken` int(11) NOT NULL DEFAULT '0',
  `checktime` int(11) NOT NULL DEFAULT '0',
  `online` int(11) NOT NULL DEFAULT '0',
  `fixed` tinyint(1) NOT NULL DEFAULT '0',
  `archgif` tinyint(1) NOT NULL DEFAULT '0',
  `thumbnail` text COLLATE utf8_unicode_ci,
  `hidden` tinyint(1) NOT NULL DEFAULT '0',
  `lastvisit` int(11) DEFAULT NULL,
  `frame` tinyint(1) NOT NULL DEFAULT '0',
  `gif` tinyint(1) NOT NULL DEFAULT '0',
  `build_thumb` tinyint(1) NOT NULL DEFAULT '0',
  `m_lastupdate` varchar(100) COLLATE utf8_unicode_ci DEFAULT '',
  `downloader` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `uploader` varchar(256) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `addeddate` datetime DEFAULT NULL,
  `leeched` tinyint(4) NOT NULL DEFAULT '0',
  `location_id` int(11) NOT NULL DEFAULT '0',
  `pdf_time` int(11) NOT NULL DEFAULT '0',
  `percent` int(11) NOT NULL DEFAULT '0',
  `docx` int(11) NOT NULL DEFAULT '0',
  `docx_time` int(11) NOT NULL DEFAULT '0',
  `booking` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_locations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_locations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(256) COLLATE utf8_unicode_ci DEFAULT NULL,
  `hidden` tinyint(1) NOT NULL DEFAULT '0',
  `type` varchar(20) COLLATE utf8_unicode_ci DEFAULT NULL,
  `count` tinyint(4) DEFAULT '0',
  `des` text COLLATE utf8_unicode_ci,
  `address` text COLLATE utf8_unicode_ci,
  `activites` text COLLATE utf8_unicode_ci,
  `country` varchar(256) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `website` varchar(256) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `googlemap` text COLLATE utf8_unicode_ci,
  `lat` varchar(20) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `lng` varchar(20) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aid` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `module` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `type` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `target_id` mediumint(9) NOT NULL DEFAULT '0',
  `action` text COLLATE utf8_unicode_ci,
  `extrainfo` text COLLATE utf8_unicode_ci,
  `mytime` int(11) NOT NULL DEFAULT '0',
  `ip` varchar(15) COLLATE utf8_unicode_ci DEFAULT NULL,
  `hidden` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_mirror`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_mirror` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `backup` tinyint(1) NOT NULL DEFAULT '0',
  `khid` int(11) DEFAULT NULL,
  `comment` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `link` text COLLATE utf8_unicode_ci,
  `hits` int(10) unsigned DEFAULT '0',
  `linksize` bigint(20) DEFAULT '0',
  `time` int(11) DEFAULT NULL,
  `down` tinyint(1) NOT NULL DEFAULT '2',
  `trial` tinyint(4) NOT NULL DEFAULT '0',
  `cd` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `backupme` tinyint(1) NOT NULL DEFAULT '0',
  `vedio` tinyint(1) NOT NULL DEFAULT '0',
  `broken` int(11) NOT NULL DEFAULT '0',
  `checktime` int(11) NOT NULL DEFAULT '0',
  `online` int(11) NOT NULL DEFAULT '0',
  `archgif` tinyint(1) NOT NULL DEFAULT '0',
  `thumbnail` text COLLATE utf8_unicode_ci,
  `hidden` tinyint(1) NOT NULL DEFAULT '0',
  `downloader` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `uploader` varchar(256) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `addeddate` datetime DEFAULT NULL,
  `percent` int(11) NOT NULL DEFAULT '0',
  `booking` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE,
  KEY `idx_mirror_khid` (`khid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_mod`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_mod` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `aid` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '0',
  `audio` tinyint(1) NOT NULL DEFAULT '0',
  `vedio` tinyint(1) NOT NULL DEFAULT '0',
  `addauthor` tinyint(1) NOT NULL DEFAULT '0',
  `editauthor` tinyint(1) NOT NULL DEFAULT '0',
  `delauthor` tinyint(1) NOT NULL DEFAULT '0',
  `addgroup` tinyint(1) NOT NULL DEFAULT '0',
  `editgroup` tinyint(1) NOT NULL DEFAULT '0',
  `delgroup` tinyint(1) NOT NULL DEFAULT '0',
  `addseries` tinyint(1) NOT NULL DEFAULT '0',
  `editseries` tinyint(1) NOT NULL DEFAULT '0',
  `delseries` tinyint(1) NOT NULL DEFAULT '0',
  `addkhotab` tinyint(1) NOT NULL DEFAULT '0',
  `editkhotab` tinyint(1) NOT NULL DEFAULT '0',
  `movekhotab` tinyint(1) NOT NULL DEFAULT '0',
  `delkhotab` tinyint(1) NOT NULL DEFAULT '0',
  `addbanner` tinyint(1) NOT NULL DEFAULT '0',
  `addcomment` tinyint(1) NOT NULL DEFAULT '0',
  `delcomment` tinyint(1) NOT NULL DEFAULT '0',
  `addmirror` tinyint(1) NOT NULL DEFAULT '0',
  `delmirror` tinyint(1) NOT NULL DEFAULT '0',
  `editmirror` tinyint(1) NOT NULL DEFAULT '0',
  `AdvFile` tinyint(1) NOT NULL DEFAULT '0',
  `uploader` tinyint(1) NOT NULL DEFAULT '0',
  `downloader` tinyint(1) NOT NULL DEFAULT '0',
  `rearrange` tinyint(1) NOT NULL DEFAULT '0',
  `requestbanner` tinyint(1) NOT NULL DEFAULT '0',
  `addpdf` tinyint(1) NOT NULL DEFAULT '0',
  `add_tree` tinyint(1) NOT NULL DEFAULT '0',
  `adddocx` tinyint(1) NOT NULL DEFAULT '0',
  `deletedocx` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_moqre`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_moqre` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `prename` varchar(20) COLLATE utf8_unicode_ci DEFAULT NULL,
  `count` tinyint(4) DEFAULT NULL,
  `des` text COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_selftest`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_selftest` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uid` tinyint(4) DEFAULT '0',
  `Day` tinyint(4) DEFAULT '0',
  `Month` tinyint(4) DEFAULT '0',
  `Year` smallint(6) DEFAULT '0',
  `S1` tinyint(1) DEFAULT '0',
  `S2` tinyint(1) DEFAULT '0',
  `S3` tinyint(1) DEFAULT '0',
  `S4` tinyint(1) DEFAULT '0',
  `S5` tinyint(1) DEFAULT '0',
  `T1` tinyint(1) DEFAULT '0',
  `T2` tinyint(1) DEFAULT '0',
  `T3` tinyint(1) DEFAULT '0',
  `T4` tinyint(1) DEFAULT '0',
  `T5` tinyint(1) DEFAULT '0',
  `N1` tinyint(1) DEFAULT '0',
  `N2` tinyint(1) DEFAULT '0',
  `N3` tinyint(1) DEFAULT '0',
  `N4` tinyint(1) DEFAULT '0',
  `N5` tinyint(1) DEFAULT '0',
  `D` tinyint(1) DEFAULT '0',
  `E1` tinyint(1) DEFAULT '0',
  `E2` tinyint(1) DEFAULT '0',
  `E3` tinyint(1) DEFAULT '0',
  `E4` tinyint(1) DEFAULT '0',
  `P1` tinyint(1) DEFAULT '0',
  `P2` tinyint(1) DEFAULT '0',
  `P3` tinyint(1) DEFAULT '0',
  `Total` smallint(6) DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_series`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_series` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `old_id` int(11) DEFAULT NULL,
  `title` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8,
  `meta_keywords` text CHARACTER SET utf8,
  `meta_description` text CHARACTER SET utf8,
  `meta_index` tinyint(1) NOT NULL DEFAULT '1',
  `meta_follow` tinyint(1) NOT NULL DEFAULT '1',
  `folder` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `time` int(11) DEFAULT NULL,
  `count` int(11) NOT NULL DEFAULT '0',
  `size` int(11) NOT NULL DEFAULT '0',
  `dur` int(11) NOT NULL DEFAULT '0',
  `parent_id` int(11) DEFAULT NULL,
  `author_id` int(11) DEFAULT NULL,
  `channel_id` int(11) NOT NULL DEFAULT '0',
  `des` text COLLATE utf8_unicode_ci,
  `cat` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '|',
  `group_id` int(11) NOT NULL DEFAULT '0',
  `vedio` int(11) NOT NULL DEFAULT '0',
  `banner` int(11) NOT NULL DEFAULT '0',
  `advfile` int(11) NOT NULL DEFAULT '0',
  `hidden` tinyint(1) NOT NULL DEFAULT '0',
  `lastupdate` int(11) NOT NULL DEFAULT '0',
  `ramadan` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = latin1 */ ;
/*!50003 SET character_set_results = latin1 */ ;
/*!50003 SET collation_connection  = latin1_swedish_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER trg_series_after_insert
AFTER INSERT ON nuke_islamic_series
FOR EACH ROW
BEGIN
    CALL sync_series_categories(NEW.id, NEW.cat);
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = latin1 */ ;
/*!50003 SET character_set_results = latin1 */ ;
/*!50003 SET collation_connection  = latin1_swedish_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER trg_series_after_update
AFTER UPDATE ON nuke_islamic_series
FOR EACH ROW
BEGIN
    IF OLD.cat <> NEW.cat THEN
        CALL sync_series_categories(NEW.id, NEW.cat);
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = latin1 */ ;
/*!50003 SET character_set_results = latin1 */ ;
/*!50003 SET collation_connection  = latin1_swedish_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 */ /*!50003 TRIGGER trg_series_after_delete
AFTER DELETE ON nuke_islamic_series
FOR EACH ROW
BEGIN
    DELETE FROM series_category_index WHERE series_id = OLD.id;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
DROP TABLE IF EXISTS `nuke_islamic_series_location`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_series_location` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `series_id` int(11) NOT NULL,
  `location_id` int(11) NOT NULL,
  `count` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `id` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_setting`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_setting` (
  `Id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `option` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `value` text COLLATE utf8_unicode_ci NOT NULL,
  `edit_time` int(11) NOT NULL,
  PRIMARY KEY (`Id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_sitenews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_sitenews` (
  `Id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `text` text COLLATE utf8_unicode_ci NOT NULL,
  `URL` text COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`Id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_sorah`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_sorah` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `notes` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `author` tinyint(4) DEFAULT NULL,
  `link` text COLLATE utf8_unicode_ci,
  `hits` int(10) unsigned DEFAULT '0',
  `sid` int(11) DEFAULT NULL,
  `time` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_sorahlist`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_sorahlist` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_islamic_tv`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_islamic_tv` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_journal`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_journal` (
  `jid` int(11) NOT NULL AUTO_INCREMENT,
  `aid` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `title` varchar(80) COLLATE utf8_unicode_ci DEFAULT NULL,
  `bodytext` text COLLATE utf8_unicode_ci NOT NULL,
  `mood` varchar(48) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `pdate` varchar(48) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `ptime` varchar(48) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `status` varchar(48) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `mtime` varchar(48) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `mdate` varchar(48) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`jid`) USING BTREE,
  KEY `jid` (`jid`) USING BTREE,
  KEY `aid` (`aid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_journal_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_journal_comments` (
  `cid` int(11) NOT NULL AUTO_INCREMENT,
  `rid` varchar(48) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `aid` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `comment` text COLLATE utf8_unicode_ci NOT NULL,
  `pdate` varchar(48) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `ptime` varchar(48) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`cid`) USING BTREE,
  KEY `cid` (`cid`) USING BTREE,
  KEY `rid` (`rid`) USING BTREE,
  KEY `aid` (`aid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_journal_stats`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_journal_stats` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `joid` varchar(48) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `nop` varchar(48) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `ldp` varchar(24) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `ltp` varchar(24) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `micro` varchar(128) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`id`) USING BTREE,
  KEY `id` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_links_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_links_categories` (
  `cid` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(50) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `cdescription` text COLLATE utf8_unicode_ci NOT NULL,
  `parentid` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`cid`) USING BTREE,
  KEY `cid` (`cid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_links_links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_links_links` (
  `lid` int(11) NOT NULL AUTO_INCREMENT,
  `cid` int(11) NOT NULL DEFAULT '0',
  `sid` int(11) NOT NULL DEFAULT '0',
  `title` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `url` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `description` text COLLATE utf8_unicode_ci NOT NULL,
  `date` datetime DEFAULT NULL,
  `name` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `email` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `hits` int(11) NOT NULL DEFAULT '0',
  `submitter` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `linkratingsummary` double(6,4) NOT NULL DEFAULT '0.0000',
  `totalvotes` int(11) NOT NULL DEFAULT '0',
  `totalcomments` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`lid`) USING BTREE,
  KEY `lid` (`lid`) USING BTREE,
  KEY `cid` (`cid`) USING BTREE,
  KEY `sid` (`sid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_links_modrequest`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_links_modrequest` (
  `requestid` int(11) NOT NULL AUTO_INCREMENT,
  `lid` int(11) NOT NULL DEFAULT '0',
  `cid` int(11) NOT NULL DEFAULT '0',
  `sid` int(11) NOT NULL DEFAULT '0',
  `title` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `url` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `description` text COLLATE utf8_unicode_ci NOT NULL,
  `modifysubmitter` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `brokenlink` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`requestid`) USING BTREE,
  UNIQUE KEY `requestid` (`requestid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_links_newlink`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_links_newlink` (
  `lid` int(11) NOT NULL AUTO_INCREMENT,
  `cid` int(11) NOT NULL DEFAULT '0',
  `sid` int(11) NOT NULL DEFAULT '0',
  `title` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `url` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `description` text COLLATE utf8_unicode_ci NOT NULL,
  `name` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `email` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `submitter` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`lid`) USING BTREE,
  KEY `lid` (`lid`) USING BTREE,
  KEY `cid` (`cid`) USING BTREE,
  KEY `sid` (`sid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_links_votedata`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_links_votedata` (
  `ratingdbid` int(11) NOT NULL AUTO_INCREMENT,
  `ratinglid` int(11) NOT NULL DEFAULT '0',
  `ratinguser` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `rating` int(11) NOT NULL DEFAULT '0',
  `ratinghostname` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `ratingcomments` text COLLATE utf8_unicode_ci NOT NULL,
  `ratingtimestamp` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`ratingdbid`),
  KEY `ratingdbid` (`ratingdbid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_live`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_live` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ch_name` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `ch_script` text COLLATE utf8_unicode_ci,
  `ch_image_url` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `ch_order` int(11) DEFAULT NULL,
  `ch_status` enum('show','hide') COLLATE utf8_unicode_ci DEFAULT 'show',
  `ch_visits` int(11) DEFAULT '1',
  `creation_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_main`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_main` (
  `main_module` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_message`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_message` (
  `mid` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `content` text COLLATE utf8_unicode_ci NOT NULL,
  `date` varchar(14) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `expire` int(11) NOT NULL DEFAULT '0',
  `active` int(11) NOT NULL DEFAULT '1',
  `view` int(11) NOT NULL DEFAULT '1',
  `mlanguage` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`mid`) USING BTREE,
  UNIQUE KEY `mid` (`mid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_modules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_modules` (
  `mid` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `custom_title` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `active` int(11) NOT NULL DEFAULT '0',
  `view` int(11) NOT NULL DEFAULT '0',
  `inmenu` tinyint(1) NOT NULL DEFAULT '1',
  `mod_group` int(11) DEFAULT '0',
  `admins` text COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`mid`) USING BTREE,
  KEY `mid` (`mid`) USING BTREE,
  KEY `title` (`title`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_optimize_gain`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_optimize_gain` (
  `gain` decimal(10,3) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_options`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_options` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `option_name` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `option_value` text COLLATE utf8_unicode_ci,
  `creation_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_outer_image`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_outer_image` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `image_title` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `image_link` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `type` tinyint(4) DEFAULT '0',
  `db_creation_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_pages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_pages` (
  `pid` int(11) NOT NULL AUTO_INCREMENT,
  `cid` int(11) NOT NULL DEFAULT '0',
  `title` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `subtitle` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `active` int(11) NOT NULL DEFAULT '0',
  `page_header` text COLLATE utf8_unicode_ci NOT NULL,
  `text` text COLLATE utf8_unicode_ci NOT NULL,
  `page_footer` text COLLATE utf8_unicode_ci NOT NULL,
  `signature` text COLLATE utf8_unicode_ci NOT NULL,
  `date` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `counter` int(11) NOT NULL DEFAULT '0',
  `clanguage` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`pid`),
  KEY `pid` (`pid`),
  KEY `cid` (`cid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_pages_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_pages_categories` (
  `cid` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `description` text COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`cid`) USING BTREE,
  KEY `cid` (`cid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_poll_check`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_poll_check` (
  `ip` varchar(20) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `time` varchar(14) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `pollID` int(11) NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_poll_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_poll_data` (
  `pollID` int(11) NOT NULL DEFAULT '0',
  `optionText` char(50) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `optionCount` int(11) NOT NULL DEFAULT '0',
  `voteID` int(11) NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_poll_desc`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_poll_desc` (
  `pollID` int(11) NOT NULL AUTO_INCREMENT,
  `pollTitle` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `timeStamp` int(11) NOT NULL DEFAULT '0',
  `voters` mediumint(9) NOT NULL DEFAULT '0',
  `planguage` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `artid` int(11) NOT NULL DEFAULT '0',
  `comments` int(11) DEFAULT '0',
  PRIMARY KEY (`pollID`) USING BTREE,
  KEY `pollID` (`pollID`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_pollcomments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_pollcomments` (
  `tid` int(11) NOT NULL AUTO_INCREMENT,
  `pid` int(11) NOT NULL DEFAULT '0',
  `pollID` int(11) NOT NULL DEFAULT '0',
  `date` datetime DEFAULT NULL,
  `name` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `email` varchar(60) COLLATE utf8_unicode_ci DEFAULT NULL,
  `url` varchar(60) COLLATE utf8_unicode_ci DEFAULT NULL,
  `host_name` varchar(60) COLLATE utf8_unicode_ci DEFAULT NULL,
  `subject` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `comment` text COLLATE utf8_unicode_ci NOT NULL,
  `score` tinyint(4) NOT NULL DEFAULT '0',
  `reason` tinyint(4) NOT NULL DEFAULT '0',
  `last_moderation_ip` varchar(15) COLLATE utf8_unicode_ci DEFAULT '0',
  PRIMARY KEY (`tid`) USING BTREE,
  KEY `tid` (`tid`) USING BTREE,
  KEY `pid` (`pid`) USING BTREE,
  KEY `pollID` (`pollID`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_pollcomments_moderated`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_pollcomments_moderated` (
  `tid` int(11) NOT NULL AUTO_INCREMENT,
  `pid` int(11) NOT NULL DEFAULT '0',
  `pollID` int(11) NOT NULL DEFAULT '0',
  `date` datetime DEFAULT NULL,
  `name` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `email` varchar(60) COLLATE utf8_unicode_ci DEFAULT NULL,
  `url` varchar(60) COLLATE utf8_unicode_ci DEFAULT NULL,
  `host_name` varchar(60) COLLATE utf8_unicode_ci DEFAULT NULL,
  `subject` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `comment` text COLLATE utf8_unicode_ci NOT NULL,
  `score` tinyint(4) NOT NULL DEFAULT '0',
  `reason` tinyint(4) NOT NULL DEFAULT '0',
  `last_moderation_ip` varchar(15) COLLATE utf8_unicode_ci DEFAULT '0',
  PRIMARY KEY (`tid`) USING BTREE,
  KEY `tid` (`tid`) USING BTREE,
  KEY `pid` (`pid`) USING BTREE,
  KEY `pollID` (`pollID`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_public_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_public_messages` (
  `mid` int(11) NOT NULL AUTO_INCREMENT,
  `content` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `date` varchar(14) COLLATE utf8_unicode_ci DEFAULT NULL,
  `who` varchar(25) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`mid`) USING BTREE,
  KEY `mid` (`mid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_queue`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_queue` (
  `qid` smallint(5) unsigned NOT NULL AUTO_INCREMENT,
  `uid` mediumint(9) NOT NULL DEFAULT '0',
  `uname` varchar(40) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `subject` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `story` text COLLATE utf8_unicode_ci,
  `storyext` text COLLATE utf8_unicode_ci NOT NULL,
  `timestamp` datetime DEFAULT NULL,
  `topic` varchar(20) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `alanguage` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`qid`),
  KEY `qid` (`qid`),
  KEY `uid` (`uid`),
  KEY `uname` (`uname`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_quiz_exams`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_quiz_exams` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `semester` int(11) NOT NULL DEFAULT '0',
  `mytime` int(11) DEFAULT NULL,
  `quiz` int(11) NOT NULL DEFAULT '0',
  `members` int(11) NOT NULL DEFAULT '0',
  `des` text COLLATE utf8_unicode_ci NOT NULL,
  `open` tinyint(1) NOT NULL DEFAULT '0',
  `time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_quiz_members`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_quiz_members` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `member_name` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `member_id` int(11) NOT NULL DEFAULT '0',
  `notes` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `exam_id` int(11) NOT NULL DEFAULT '0',
  `semester_id` int(11) NOT NULL DEFAULT '0',
  `status` int(11) NOT NULL DEFAULT '0',
  `score` int(11) NOT NULL DEFAULT '0',
  `answers` text COLLATE utf8_unicode_ci NOT NULL,
  `timeup` int(11) NOT NULL DEFAULT '0',
  `all_answers` text COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `id` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_quiz_mod`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_quiz_mod` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `aid` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '0',
  `audio` tinyint(1) NOT NULL DEFAULT '0',
  `vedio` tinyint(1) NOT NULL DEFAULT '0',
  `addexam` tinyint(1) NOT NULL DEFAULT '0',
  `editexam` tinyint(1) NOT NULL DEFAULT '0',
  `delexam` tinyint(1) NOT NULL DEFAULT '0',
  `addquiz` tinyint(1) NOT NULL DEFAULT '0',
  `editquiz` tinyint(1) NOT NULL DEFAULT '0',
  `delquiz` tinyint(1) NOT NULL DEFAULT '0',
  `addbanner` tinyint(1) NOT NULL DEFAULT '0',
  `addcomment` tinyint(1) NOT NULL DEFAULT '0',
  `delcomment` tinyint(1) NOT NULL DEFAULT '0',
  `addicon` tinyint(1) NOT NULL DEFAULT '0',
  `rearrange` tinyint(1) NOT NULL DEFAULT '0',
  `addmirror` tinyint(1) NOT NULL DEFAULT '0',
  `editmirror` tinyint(1) NOT NULL DEFAULT '0',
  `delmirror` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_quiz_quiz`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_quiz_quiz` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` text COLLATE utf8_unicode_ci,
  `sel1` text COLLATE utf8_unicode_ci,
  `sel2` text COLLATE utf8_unicode_ci,
  `sel3` text COLLATE utf8_unicode_ci,
  `sel4` text COLLATE utf8_unicode_ci,
  `sel5` text COLLATE utf8_unicode_ci NOT NULL,
  `sel6` text COLLATE utf8_unicode_ci NOT NULL,
  `sel7` text COLLATE utf8_unicode_ci NOT NULL,
  `sel8` text COLLATE utf8_unicode_ci NOT NULL,
  `answer` int(11) NOT NULL DEFAULT '0',
  `mytime` int(11) DEFAULT NULL,
  `weight` int(11) NOT NULL DEFAULT '0',
  `exam_id` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_quiz_semesters`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_quiz_semesters` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `mytime` int(11) DEFAULT NULL,
  `exams` int(11) NOT NULL DEFAULT '0',
  `members` int(11) NOT NULL DEFAULT '0',
  `des` text COLLATE utf8_unicode_ci NOT NULL,
  `open` tinyint(1) NOT NULL DEFAULT '0',
  `time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_quiz_setting`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_quiz_setting` (
  `Id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `theme` text COLLATE utf8_unicode_ci,
  PRIMARY KEY (`Id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_ramadan_competition`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_ramadan_competition` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `fill_date` datetime DEFAULT NULL,
  `fill_name` varchar(255) DEFAULT NULL,
  `fill_age` varchar(100) DEFAULT NULL,
  `fill_job` varchar(255) DEFAULT NULL,
  `fill_address` text,
  `fill_type_hefz` enum('yes','no') DEFAULT 'no',
  `fill_type_hefz_level` varchar(151) DEFAULT NULL,
  `fill_type_maher` enum('yes','no') DEFAULT 'no',
  `fill_phone` varchar(100) DEFAULT NULL,
  `fill_mobile` varchar(100) DEFAULT NULL,
  `creation_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `fill_name` (`fill_name`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_referer`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_referer` (
  `rid` int(11) NOT NULL AUTO_INCREMENT,
  `url` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`rid`) USING BTREE,
  KEY `rid` (`rid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_related`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_related` (
  `rid` int(11) NOT NULL AUTO_INCREMENT,
  `tid` int(11) NOT NULL DEFAULT '0',
  `name` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `url` varchar(200) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`rid`) USING BTREE,
  KEY `rid` (`rid`) USING BTREE,
  KEY `tid` (`tid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_report_for_bad_ads`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_report_for_bad_ads` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_email` varchar(150) COLLATE utf8_unicode_ci DEFAULT NULL,
  `ads_url` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `db_creation_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_sat_beams`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_sat_beams` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `des` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `sat_id` int(10) unsigned DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_sat_channels`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_sat_channels` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `notes` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `programs` int(10) unsigned DEFAULT '0',
  `time` int(11) DEFAULT NULL,
  `freq` int(11) DEFAULT NULL,
  `srate` int(11) NOT NULL,
  `fec` varchar(5) COLLATE utf8_unicode_ci DEFAULT NULL,
  `polar` varchar(1) COLLATE utf8_unicode_ci DEFAULT NULL,
  `enc` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `beam` tinyint(4) DEFAULT NULL,
  `sat_id` int(11) DEFAULT NULL,
  `active` tinyint(1) DEFAULT NULL,
  `khotab` int(11) NOT NULL DEFAULT '0',
  `anasheed` int(11) NOT NULL DEFAULT '0',
  `streamcode` text COLLATE utf8_unicode_ci,
  `ch_visits` int(10) unsigned DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_sat_programs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_sat_programs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `des` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `items` int(10) unsigned DEFAULT '0',
  `time` int(11) DEFAULT NULL,
  `channel_id` int(11) DEFAULT NULL,
  `stime` time DEFAULT NULL,
  `etime` time DEFAULT NULL,
  `day` tinyint(1) DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_sat_sats`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_sat_sats` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `des` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `pos` varchar(4) COLLATE utf8_unicode_ci DEFAULT NULL,
  `channels` int(10) unsigned DEFAULT '0',
  `time` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_seomodules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_seomodules` (
  `name` text COLLATE utf8_unicode_ci NOT NULL,
  `use` text COLLATE utf8_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_session`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_session` (
  `uname` varchar(25) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `time` varchar(14) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `host_addr` varchar(48) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `guest` int(11) NOT NULL DEFAULT '0',
  `server` int(11) NOT NULL DEFAULT '0',
  KEY `time` (`time`) USING BTREE,
  KEY `guest` (`guest`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_stats_date`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_stats_date` (
  `year` smallint(6) NOT NULL DEFAULT '0',
  `month` tinyint(4) NOT NULL DEFAULT '0',
  `date` tinyint(4) NOT NULL DEFAULT '0',
  `hits` bigint(20) NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_stats_hour`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_stats_hour` (
  `year` smallint(6) NOT NULL DEFAULT '0',
  `month` tinyint(4) NOT NULL DEFAULT '0',
  `date` tinyint(4) NOT NULL DEFAULT '0',
  `hour` tinyint(4) NOT NULL DEFAULT '0',
  `hits` int(11) NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_stats_month`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_stats_month` (
  `year` smallint(6) NOT NULL DEFAULT '0',
  `month` tinyint(4) NOT NULL DEFAULT '0',
  `hits` bigint(20) NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_stats_year`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_stats_year` (
  `year` smallint(6) NOT NULL DEFAULT '0',
  `hits` bigint(20) NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_stories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_stories` (
  `sid` int(11) NOT NULL AUTO_INCREMENT,
  `catid` int(11) NOT NULL DEFAULT '0',
  `aid` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `title` varchar(80) COLLATE utf8_unicode_ci DEFAULT NULL,
  `time` datetime DEFAULT NULL,
  `hometext` text COLLATE utf8_unicode_ci,
  `bodytext` text COLLATE utf8_unicode_ci NOT NULL,
  `comments` int(11) DEFAULT '0',
  `counter` mediumint(8) unsigned DEFAULT NULL,
  `topic` int(11) NOT NULL DEFAULT '1',
  `informant` varchar(20) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `notes` text COLLATE utf8_unicode_ci NOT NULL,
  `ihome` int(11) NOT NULL DEFAULT '0',
  `alanguage` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `acomm` int(11) NOT NULL DEFAULT '0',
  `haspoll` int(11) NOT NULL DEFAULT '0',
  `pollID` int(11) NOT NULL DEFAULT '0',
  `score` int(11) NOT NULL DEFAULT '0',
  `ratings` int(11) NOT NULL DEFAULT '0',
  `rating_ip` varchar(15) COLLATE utf8_unicode_ci DEFAULT '0',
  `associated` text COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`sid`) USING BTREE,
  KEY `sid` (`sid`) USING BTREE,
  KEY `catid` (`catid`) USING BTREE,
  KEY `counter` (`counter`) USING BTREE,
  KEY `topic` (`topic`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_stories_cat`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_stories_cat` (
  `catid` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(20) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `counter` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`catid`) USING BTREE,
  KEY `catid` (`catid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_subscriptions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_subscriptions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `userid` int(11) DEFAULT '0',
  `subscription_expire` varchar(50) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  KEY `id` (`id`,`userid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_survey`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_survey` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(256) NOT NULL,
  `openning` text NOT NULL,
  `finish` text NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `redirect_url` varchar(256) NOT NULL,
  `users_only` tinyint(1) NOT NULL DEFAULT '0',
  `ip_restriction` tinyint(1) NOT NULL DEFAULT '0',
  `anonymous` tinyint(1) NOT NULL DEFAULT '0',
  `editors` text NOT NULL,
  `published` tinyint(1) NOT NULL DEFAULT '0',
  `groups` text NOT NULL,
  `questions` int(11) DEFAULT '0',
  `submits` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `id` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_survey_answers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_survey_answers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ip` varchar(15) NOT NULL,
  `survey_id` int(11) NOT NULL,
  `answers` text NOT NULL,
  `user_id` int(11) NOT NULL,
  `mytime` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `id` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_survey_answers_copy1`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_survey_answers_copy1` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ip` varchar(15) NOT NULL,
  `survey_id` int(11) NOT NULL,
  `answers` text NOT NULL,
  `user_id` int(11) NOT NULL,
  `mytime` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `id` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_survey_questions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_survey_questions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(256) NOT NULL,
  `survey_id` int(11) NOT NULL,
  `des` text NOT NULL,
  `required` tinyint(1) NOT NULL DEFAULT '0',
  `question_type` tinyint(1) NOT NULL DEFAULT '0',
  `question_options` text NOT NULL,
  `max_sel_num` int(11) NOT NULL,
  `weight` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `id` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_telawah_advanced`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_telawah_advanced` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `perf` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `cright` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `frate` int(11) DEFAULT NULL,
  `srate` int(11) DEFAULT NULL,
  `vres` int(11) DEFAULT NULL,
  `ares` int(11) DEFAULT NULL,
  `vstr` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `astr` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `vbit` int(11) DEFAULT NULL,
  `abit` int(11) DEFAULT NULL,
  `adur` int(11) DEFAULT NULL,
  `width` int(11) DEFAULT NULL,
  `height` int(11) DEFAULT NULL,
  `vlist` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `alist` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_telawah_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_telawah_comments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `khid` int(11) DEFAULT '0',
  `uid` int(11) DEFAULT '0',
  `date` int(11) NOT NULL DEFAULT '0',
  `comment` text COLLATE utf8_unicode_ci NOT NULL,
  `view` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_telawah_groups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_telawah_groups` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(150) COLLATE utf8_unicode_ci DEFAULT NULL,
  `time` int(11) DEFAULT NULL,
  `hits` int(11) NOT NULL DEFAULT '0',
  `child` int(11) NOT NULL DEFAULT '0',
  `telawah` int(11) NOT NULL DEFAULT '0',
  `parent_id` int(11) DEFAULT NULL,
  `des` text COLLATE utf8_unicode_ci,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_telawah_mirror`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_telawah_mirror` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `telawa_id` int(11) DEFAULT NULL,
  `comment` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `link` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `extension` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `size` int(11) DEFAULT NULL,
  `video` char(1) COLLATE utf8_unicode_ci DEFAULT '',
  `backupme` char(1) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `creation_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_telawah_mod`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_telawah_mod` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `aid` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '0',
  `addgroup` tinyint(1) NOT NULL DEFAULT '0',
  `editgroup` tinyint(1) NOT NULL DEFAULT '0',
  `delgroup` tinyint(1) NOT NULL DEFAULT '0',
  `addtelawah` tinyint(1) NOT NULL DEFAULT '0',
  `edittelawah` tinyint(1) NOT NULL DEFAULT '0',
  `deltelawah` tinyint(1) NOT NULL DEFAULT '0',
  `addbanner` tinyint(1) NOT NULL DEFAULT '0',
  `addcomment` tinyint(1) NOT NULL DEFAULT '0',
  `delcomment` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_telawah_setting`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_telawah_setting` (
  `Id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `theme` text COLLATE utf8_unicode_ci,
  PRIMARY KEY (`Id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_telawah_sorahlist`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_telawah_sorahlist` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_telawah_telawah`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_telawah_telawah` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `backup` tinyint(1) NOT NULL DEFAULT '0',
  `title` varchar(256) COLLATE utf8_unicode_ci DEFAULT NULL,
  `notes` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `link` text COLLATE utf8_unicode_ci,
  `linksize` int(11) NOT NULL DEFAULT '0',
  `banner` tinyint(1) NOT NULL DEFAULT '0',
  `hits` int(10) unsigned DEFAULT '0',
  `downcount` int(11) NOT NULL DEFAULT '0',
  `mytime` int(11) DEFAULT NULL,
  `sorah` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `comments` int(11) NOT NULL DEFAULT '0',
  `group_id` int(11) NOT NULL DEFAULT '0',
  `parent_id` int(11) NOT NULL DEFAULT '0',
  `vedio` tinyint(1) NOT NULL DEFAULT '0',
  `down` tinyint(1) NOT NULL DEFAULT '2',
  `trial` tinyint(4) NOT NULL DEFAULT '0',
  `cd` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `broken` int(11) NOT NULL DEFAULT '0',
  `checktime` int(11) NOT NULL DEFAULT '0',
  `online` int(11) NOT NULL DEFAULT '0',
  `archgif` tinyint(1) NOT NULL DEFAULT '0',
  `thumbnail` text COLLATE utf8_unicode_ci,
  `hidden` tinyint(1) NOT NULL DEFAULT '0',
  `fixed` tinyint(1) NOT NULL DEFAULT '0',
  `downloader` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `percent` int(11) NOT NULL DEFAULT '0',
  `booking` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_topics`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_topics` (
  `topicid` int(11) NOT NULL AUTO_INCREMENT,
  `topicname` varchar(20) COLLATE utf8_unicode_ci DEFAULT NULL,
  `topicimage` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `topictext` varchar(40) COLLATE utf8_unicode_ci DEFAULT NULL,
  `counter` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`topicid`) USING BTREE,
  KEY `topicid` (`topicid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_trackvisitor`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_trackvisitor` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `userid` int(11) NOT NULL,
  `ip` varchar(20) COLLATE utf8_unicode_ci NOT NULL,
  `referrals` text COLLATE utf8_unicode_ci NOT NULL,
  `url` text COLLATE utf8_unicode_ci NOT NULL,
  `vars` text COLLATE utf8_unicode_ci NOT NULL,
  `time` int(11) NOT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  KEY `uid` (`id`) USING BTREE,
  KEY `id` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_tutorials_lessons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_tutorials_lessons` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `tutorialid` int(11) DEFAULT NULL,
  `forumid` int(11) DEFAULT '0',
  `threadid` int(11) DEFAULT NULL,
  `workshop` tinyint(1) NOT NULL DEFAULT '0',
  `mytime` int(11) DEFAULT NULL,
  `members` text COLLATE utf8_unicode_ci NOT NULL,
  `locked` tinyint(1) NOT NULL DEFAULT '0',
  `attended` int(11) NOT NULL DEFAULT '0',
  `absent` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_tutorials_members`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_tutorials_members` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `membername` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `memberid` int(11) NOT NULL DEFAULT '0',
  `notes` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `tutorialid` int(11) NOT NULL DEFAULT '0',
  `attended` int(11) NOT NULL DEFAULT '0',
  `absent` int(11) NOT NULL DEFAULT '0',
  `banned` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_tutorials_tutorials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_tutorials_tutorials` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `forumid` int(11) DEFAULT '0',
  `notes` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `mytime` int(11) DEFAULT NULL,
  `members` int(11) DEFAULT '0',
  `lessons` int(11) NOT NULL DEFAULT '0',
  `usergroupid` int(11) NOT NULL DEFAULT '0',
  `usergrouptitle` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `moderator` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  `finished` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_ubanner`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_ubanner` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `banner_name` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `banner_link` varchar(250) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `banner_img` varchar(250) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `banner_fixed` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `banner_from` int(10) unsigned DEFAULT NULL,
  `banner_to` int(10) unsigned DEFAULT NULL,
  `banner_day` int(10) unsigned DEFAULT NULL,
  `banner_weight` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_uploaders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_uploaders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uid` int(11) NOT NULL,
  `username` varchar(256) COLLATE utf8_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `counter` int(11) NOT NULL DEFAULT '0',
  `last_upload` datetime NOT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `email` (`email`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_users` (
  `user_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(60) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `username` varchar(25) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `user_email` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `femail` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `user_website` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `user_avatar` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `user_regdate` varchar(20) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `user_icq` varchar(15) COLLATE utf8_unicode_ci DEFAULT NULL,
  `user_occ` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `user_from` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `user_interests` varchar(150) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `user_sig` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `user_viewemail` tinyint(4) DEFAULT NULL,
  `user_theme` int(11) DEFAULT NULL,
  `user_aim` varchar(18) COLLATE utf8_unicode_ci DEFAULT NULL,
  `user_yim` varchar(25) COLLATE utf8_unicode_ci DEFAULT NULL,
  `user_msnm` varchar(25) COLLATE utf8_unicode_ci DEFAULT NULL,
  `user_password` varchar(40) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `storynum` tinyint(4) NOT NULL DEFAULT '10',
  `umode` varchar(10) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `uorder` tinyint(1) NOT NULL DEFAULT '0',
  `thold` tinyint(1) NOT NULL DEFAULT '0',
  `noscore` tinyint(1) NOT NULL DEFAULT '0',
  `bio` tinytext COLLATE utf8_unicode_ci NOT NULL,
  `ublockon` tinyint(1) NOT NULL DEFAULT '0',
  `ublock` tinytext COLLATE utf8_unicode_ci NOT NULL,
  `theme` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `commentmax` int(11) NOT NULL DEFAULT '4096',
  `counter` int(11) NOT NULL DEFAULT '0',
  `newsletter` int(11) NOT NULL DEFAULT '0',
  `user_posts` int(11) NOT NULL DEFAULT '0',
  `user_attachsig` int(11) NOT NULL DEFAULT '0',
  `user_rank` int(11) NOT NULL DEFAULT '0',
  `user_level` int(11) NOT NULL DEFAULT '1',
  `broadcast` tinyint(1) NOT NULL DEFAULT '1',
  `popmeson` tinyint(1) NOT NULL DEFAULT '0',
  `user_active` tinyint(1) DEFAULT '1',
  `user_session_time` int(11) NOT NULL DEFAULT '0',
  `user_session_page` smallint(6) NOT NULL DEFAULT '0',
  `user_lastvisit` int(11) NOT NULL DEFAULT '0',
  `user_timezone` tinyint(4) NOT NULL DEFAULT '10',
  `user_style` tinyint(4) DEFAULT NULL,
  `user_lang` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT 'english',
  `user_dateformat` varchar(14) COLLATE utf8_unicode_ci NOT NULL DEFAULT 'D M d, Y g:i a',
  `user_new_privmsg` smallint(5) unsigned NOT NULL DEFAULT '0',
  `user_unread_privmsg` smallint(5) unsigned NOT NULL DEFAULT '0',
  `user_last_privmsg` int(11) NOT NULL DEFAULT '0',
  `user_emailtime` int(11) DEFAULT NULL,
  `user_allowhtml` tinyint(1) DEFAULT '1',
  `user_allowbbcode` tinyint(1) DEFAULT '1',
  `user_allowsmile` tinyint(1) DEFAULT '1',
  `user_allowavatar` tinyint(1) NOT NULL DEFAULT '1',
  `user_allow_pm` tinyint(1) NOT NULL DEFAULT '1',
  `user_allow_viewonline` tinyint(1) NOT NULL DEFAULT '1',
  `user_notify` tinyint(1) NOT NULL DEFAULT '0',
  `user_notify_pm` tinyint(1) NOT NULL DEFAULT '0',
  `user_popup_pm` tinyint(1) NOT NULL DEFAULT '0',
  `user_avatar_type` tinyint(4) NOT NULL DEFAULT '3',
  `user_sig_bbcode_uid` varchar(10) COLLATE utf8_unicode_ci DEFAULT NULL,
  `user_actkey` varchar(32) COLLATE utf8_unicode_ci DEFAULT NULL,
  `user_newpasswd` varchar(32) COLLATE utf8_unicode_ci DEFAULT NULL,
  `points` int(11) DEFAULT '0',
  `last_ip` varchar(15) COLLATE utf8_unicode_ci NOT NULL DEFAULT '0',
  `karma` tinyint(1) DEFAULT '0',
  `permissions` text COLLATE utf8_unicode_ci,
  PRIMARY KEY (`user_id`) USING BTREE,
  KEY `uid` (`user_id`) USING BTREE,
  KEY `uname` (`username`) USING BTREE,
  KEY `user_session_time` (`user_session_time`) USING BTREE,
  KEY `karma` (`karma`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_users_temp`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_users_temp` (
  `user_id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(25) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `user_email` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `user_password` varchar(40) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `user_regdate` varchar(20) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `check_num` varchar(50) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `time` varchar(14) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`user_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_vote`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_vote` (
  `user_id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(150) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `q1` text COLLATE utf8_unicode_ci NOT NULL,
  `q2` text COLLATE utf8_unicode_ci NOT NULL,
  `q3` text COLLATE utf8_unicode_ci NOT NULL,
  `q4` text COLLATE utf8_unicode_ci NOT NULL,
  `q5` text COLLATE utf8_unicode_ci NOT NULL,
  `q6` text COLLATE utf8_unicode_ci NOT NULL,
  `q7` text COLLATE utf8_unicode_ci NOT NULL,
  `q8` text COLLATE utf8_unicode_ci NOT NULL,
  `q9` text COLLATE utf8_unicode_ci NOT NULL,
  `q10` text COLLATE utf8_unicode_ci NOT NULL,
  `q11` text COLLATE utf8_unicode_ci NOT NULL,
  `q12` text COLLATE utf8_unicode_ci NOT NULL,
  `ip` varchar(15) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`user_id`) USING BTREE,
  KEY `uid` (`user_id`) USING BTREE,
  KEY `uname` (`username`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_w2a_cat`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_w2a_cat` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8,
  `meta_keywords` text CHARACTER SET utf8,
  `meta_description` text CHARACTER SET utf8,
  `meta_index` tinyint(1) NOT NULL DEFAULT '1',
  `meta_follow` tinyint(1) NOT NULL DEFAULT '1',
  `main_cat` int(11) NOT NULL DEFAULT '0',
  `level` int(11) DEFAULT NULL,
  `oldid` int(11) NOT NULL DEFAULT '0',
  `q_count` int(11) NOT NULL DEFAULT '0' COMMENT 'number of questions in each category',
  `serious_count` int(11) DEFAULT '0',
  `audio` tinyint(1) NOT NULL DEFAULT '0',
  `audio_count` int(11) NOT NULL DEFAULT '0',
  `video` tinyint(1) NOT NULL DEFAULT '0',
  `video_count` int(11) NOT NULL DEFAULT '0',
  `anasheed_count` int(11) DEFAULT '0',
  `recite` tinyint(1) NOT NULL DEFAULT '0',
  `lastupdate` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_w2a_cds`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_w2a_cds` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `link` text COLLATE utf8_unicode_ci NOT NULL,
  `comment` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `hits` int(11) DEFAULT '0',
  `downcount` int(11) DEFAULT '0',
  `mytime` varchar(150) COLLATE utf8_unicode_ci DEFAULT NULL,
  `group_id` int(11) DEFAULT NULL,
  `checktime` varchar(150) COLLATE utf8_unicode_ci DEFAULT NULL,
  `thumb` text COLLATE utf8_unicode_ci,
  `hidden` int(11) DEFAULT '1',
  `order_in_group` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_w2a_questionnaire`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_w2a_questionnaire` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(255) DEFAULT NULL,
  `user_age` varchar(255) DEFAULT NULL,
  `marital_status` varchar(255) DEFAULT NULL,
  `nationality` varchar(255) DEFAULT NULL,
  `sc_degree` varchar(255) DEFAULT NULL,
  `sc_specialization` text,
  `email` varchar(255) DEFAULT NULL,
  `fb` varchar(255) DEFAULT NULL,
  `department` varchar(255) DEFAULT NULL,
  `managemant_group` varchar(255) DEFAULT NULL,
  `job_degree` varchar(255) DEFAULT NULL,
  `user_manager` varchar(255) DEFAULT NULL,
  `job_start` varchar(255) DEFAULT NULL,
  `work_hours` varchar(255) DEFAULT NULL,
  `work_rate` varchar(255) DEFAULT NULL,
  `work1` varchar(255) DEFAULT NULL,
  `work2` varchar(255) DEFAULT NULL,
  `work3` varchar(255) DEFAULT NULL,
  `work4` varchar(255) DEFAULT NULL,
  `work5` varchar(255) DEFAULT NULL,
  `work6` varchar(255) DEFAULT NULL,
  `sup_work_status` varchar(255) DEFAULT NULL,
  `job_experience` text,
  `current_workfield` text,
  `supervisory_work` text,
  `job_prefer` varchar(255) DEFAULT NULL,
  `job_serve` varchar(255) DEFAULT NULL,
  `org_choose` text,
  `org_why` text,
  `user_opinion` varchar(255) DEFAULT NULL,
  `suitable_op` text,
  `course_attend` varchar(255) DEFAULT NULL,
  `courses1` text,
  `courses2` varchar(255) DEFAULT NULL,
  `courses3` varchar(255) DEFAULT NULL,
  `courses4` varchar(255) DEFAULT NULL,
  `courses5` varchar(255) DEFAULT NULL,
  `courses6` varchar(255) DEFAULT NULL,
  `job_nature` varchar(255) DEFAULT NULL,
  `job_skill` varchar(255) DEFAULT NULL,
  `job_relation` varchar(255) DEFAULT NULL,
  `job_innovation` varchar(255) DEFAULT NULL,
  `job_dev` varchar(255) DEFAULT NULL,
  `job_negotiate` varchar(255) DEFAULT NULL,
  `job_lead` varchar(255) DEFAULT NULL,
  `job_prob` varchar(255) DEFAULT NULL,
  `job_sprit` varchar(255) DEFAULT NULL,
  `job_spec` varchar(255) DEFAULT NULL,
  `job_specialty` varchar(255) DEFAULT NULL,
  `job_d3wa` varchar(255) DEFAULT NULL,
  `job_indev_d3wa` varchar(255) DEFAULT NULL,
  `job_tarbia` varchar(255) DEFAULT NULL,
  `job_child` varchar(255) DEFAULT NULL,
  `job_skills` varchar(255) DEFAULT NULL,
  `job_type_skills` varchar(255) DEFAULT NULL,
  `my_courses` text,
  `your_opinion` varchar(255) DEFAULT NULL,
  `field_like` text,
  `read_who` text,
  `hobbies` text,
  `what_hobbies` text,
  `creation_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_w2acd_advanced`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_w2acd_advanced` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `perf` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `cright` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `frate` int(11) DEFAULT NULL,
  `srate` int(11) DEFAULT NULL,
  `vres` int(11) DEFAULT NULL,
  `ares` int(11) DEFAULT NULL,
  `vstr` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `astr` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `vbit` int(11) DEFAULT NULL,
  `abit` int(11) DEFAULT NULL,
  `adur` int(11) DEFAULT NULL,
  `width` int(11) DEFAULT NULL,
  `height` int(11) DEFAULT NULL,
  `vlist` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `alist` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_w2acd_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_w2acd_comments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `khid` int(11) DEFAULT '0',
  `uid` int(11) DEFAULT '0',
  `uname` varchar(60) COLLATE utf8_unicode_ci DEFAULT NULL,
  `mytime` int(11) NOT NULL DEFAULT '0',
  `comment` text COLLATE utf8_unicode_ci NOT NULL,
  `ip` varchar(15) COLLATE utf8_unicode_ci NOT NULL DEFAULT '0',
  `view` tinyint(1) NOT NULL DEFAULT '0',
  `code` varchar(5) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_w2acd_groups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_w2acd_groups` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `time` int(11) DEFAULT NULL,
  `hits` int(11) NOT NULL DEFAULT '0',
  `child` int(11) NOT NULL DEFAULT '0',
  `w2acd` int(11) NOT NULL DEFAULT '0',
  `size` int(11) NOT NULL,
  `dur` int(11) NOT NULL,
  `parent_id` int(11) DEFAULT NULL,
  `author_id` int(11) DEFAULT '0',
  `channel_id` int(11) DEFAULT NULL,
  `des` text COLLATE utf8_unicode_ci NOT NULL,
  `module_type` varchar(100) COLLATE utf8_unicode_ci DEFAULT 'w2acd',
  `icon` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_w2acd_mirror`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_w2acd_mirror` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `khid` int(11) DEFAULT NULL,
  `comment` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `link` text COLLATE utf8_unicode_ci,
  `hits` int(10) unsigned DEFAULT '0',
  `linksize` int(11) DEFAULT '0',
  `time` int(11) DEFAULT NULL,
  `down` tinyint(1) NOT NULL DEFAULT '2',
  `trial` tinyint(4) NOT NULL DEFAULT '0',
  `cd` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `backupme` tinyint(1) NOT NULL DEFAULT '0',
  `vedio` tinyint(1) NOT NULL DEFAULT '0',
  `broken` int(11) NOT NULL DEFAULT '0',
  `checktime` int(11) NOT NULL DEFAULT '0',
  `online` int(11) NOT NULL DEFAULT '0',
  `archgif` tinyint(1) NOT NULL DEFAULT '0',
  `thumbnail` text COLLATE utf8_unicode_ci NOT NULL,
  `hidden` tinyint(1) NOT NULL DEFAULT '0',
  `downloader` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_w2acd_mod`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_w2acd_mod` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `aid` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '0',
  `addgroup` tinyint(1) NOT NULL DEFAULT '0',
  `editgroup` tinyint(1) NOT NULL DEFAULT '0',
  `delgroup` tinyint(1) NOT NULL DEFAULT '0',
  `addw2acd` tinyint(1) NOT NULL DEFAULT '0',
  `editw2acd` tinyint(1) NOT NULL DEFAULT '0',
  `delw2acd` tinyint(1) NOT NULL DEFAULT '0',
  `addbanner` tinyint(1) NOT NULL DEFAULT '0',
  `addcomment` tinyint(1) NOT NULL DEFAULT '0',
  `delcomment` tinyint(1) NOT NULL DEFAULT '0',
  `addicon` tinyint(1) NOT NULL DEFAULT '0',
  `rearrange` tinyint(1) NOT NULL DEFAULT '0',
  `addmirror` tinyint(1) NOT NULL DEFAULT '0',
  `editmirror` tinyint(1) NOT NULL DEFAULT '0',
  `delmirror` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_w2acd_setting`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_w2acd_setting` (
  `Id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `theme` text COLLATE utf8_unicode_ci,
  PRIMARY KEY (`Id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_w2acd_w2acd`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_w2acd_w2acd` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
  `notes` varchar(255) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `link` text COLLATE utf8_unicode_ci NOT NULL,
  `linksize` int(11) NOT NULL DEFAULT '0',
  `banner` tinyint(1) NOT NULL DEFAULT '0',
  `hits` int(10) unsigned DEFAULT '0',
  `downcount` int(11) NOT NULL DEFAULT '0',
  `mytime` int(11) DEFAULT NULL,
  `weight` int(11) NOT NULL DEFAULT '0',
  `comments` int(11) NOT NULL DEFAULT '0',
  `group_id` int(11) NOT NULL DEFAULT '0',
  `parent_id` int(11) NOT NULL DEFAULT '0',
  `author_id` int(11) DEFAULT '0',
  `channel_id` int(11) DEFAULT NULL,
  `down` tinyint(1) NOT NULL DEFAULT '2',
  `trial` tinyint(4) NOT NULL DEFAULT '0',
  `cd` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `broken` tinyint(1) NOT NULL DEFAULT '0',
  `vedio` tinyint(1) NOT NULL DEFAULT '0',
  `mirror` tinyint(4) NOT NULL DEFAULT '0',
  `lastmirror` int(11) NOT NULL DEFAULT '0',
  `checktime` int(11) NOT NULL DEFAULT '0',
  `online` int(11) NOT NULL DEFAULT '0',
  `fixed` tinyint(1) NOT NULL DEFAULT '0',
  `archgif` tinyint(1) NOT NULL DEFAULT '0',
  `thumbnail` text COLLATE utf8_unicode_ci NOT NULL,
  `hidden` tinyint(1) NOT NULL DEFAULT '0',
  `lastvisit` int(11) NOT NULL,
  `lastupdate` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL,
  `order_in_group` int(11) DEFAULT '1',
  `downloader` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nuke_waiting_fb`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nuke_waiting_fb` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `share_order` int(11) DEFAULT NULL,
  `title` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `image` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `link` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `note` text COLLATE utf8_unicode_ci,
  `share_time` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `share_type` varchar(20) COLLATE utf8_unicode_ci DEFAULT 'default',
  `post_type` varchar(50) COLLATE utf8_unicode_ci DEFAULT 'url',
  `period_type` varchar(20) COLLATE utf8_unicode_ci DEFAULT 'once' COMMENT 'once,daily,weekly',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci COMMENT='table for facebook posts';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `quran`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `quran` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `chapter` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `soraano` int(11) NOT NULL DEFAULT '0',
  `pageno` int(11) NOT NULL DEFAULT '0',
  `soraaname` varchar(30) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  `ayaano` int(11) NOT NULL DEFAULT '0',
  `ayaa` text COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `series_category_index`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `series_category_index` (
  `category_id` int(11) NOT NULL,
  `series_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`category_id`,`series_id`),
  KEY `idx_series` (`series_id`),
  CONSTRAINT `fk_series_category` FOREIGN KEY (`series_id`) REFERENCES `nuke_islamic_series` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `test11111`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `test11111` (
  `name` varchar(100) COLLATE utf8_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `user_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_name` varchar(100) COLLATE utf8_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`user_id`) USING BTREE,
  KEY `username` (`user_name`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `visited_ads`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `visited_ads` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `realip` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
  `ads_id` int(11) DEFAULT NULL,
  `creation_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `realip` (`realip`,`ads_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_activations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_activations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  KEY `w2a_activations_user_id_index` (`user_id`) USING BTREE,
  CONSTRAINT `w2a_activations_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `w2a_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_bank_question_answers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_bank_question_answers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `question_id` bigint(20) unsigned NOT NULL,
  `option_text` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_correct` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `w2a_bank_question_answers_question_id_index` (`question_id`),
  CONSTRAINT `w2a_bank_question_answers_question_id_foreign` FOREIGN KEY (`question_id`) REFERENCES `w2a_bank_questions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_bank_question_classifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_bank_question_classifications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `question_classification_id` bigint(20) unsigned NOT NULL,
  `question_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_bank_questions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_bank_questions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('mcq','true_false','short_answer') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'mcq',
  `difficulty` tinyint(4) NOT NULL DEFAULT '0',
  `degree` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_categories` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order` int(11) NOT NULL DEFAULT '0',
  `slug` varchar(190) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `title` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `logo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cover` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cover_mobile` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `video` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `video_screenshot` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `skill_icon` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `skill_keyword` text COLLATE utf8mb4_unicode_ci,
  `skill_description` text COLLATE utf8mb4_unicode_ci,
  `is_skill_listed` tinyint(1) NOT NULL DEFAULT '0',
  `can_subscribe` tinyint(1) NOT NULL DEFAULT '0',
  `subscription_details` text COLLATE utf8mb4_unicode_ci,
  `meta_index` tinyint(1) NOT NULL DEFAULT '1',
  `meta_follow` tinyint(1) NOT NULL DEFAULT '1',
  `meta_title` text COLLATE utf8mb4_unicode_ci,
  `meta_description` text COLLATE utf8mb4_unicode_ci,
  `meta_keywords` text COLLATE utf8mb4_unicode_ci,
  `meta_faqs` text COLLATE utf8mb4_unicode_ci,
  `views` bigint(20) NOT NULL DEFAULT '0',
  `is_featured` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `w2a_categories_slug_unique` (`slug`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_category_course_category_tab`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_category_course_category_tab` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `category_course_id` bigint(20) unsigned NOT NULL,
  `category_tab_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ccct_course_tab_unique` (`category_course_id`,`category_tab_id`),
  KEY `ccct_tab_fk` (`category_tab_id`),
  CONSTRAINT `ccct_course_fk` FOREIGN KEY (`category_course_id`) REFERENCES `w2a_category_courses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ccct_tab_fk` FOREIGN KEY (`category_tab_id`) REFERENCES `w2a_category_tabs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_category_courses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_category_courses` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order` int(11) NOT NULL DEFAULT '0',
  `slug` varchar(190) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `category_id` bigint(20) unsigned NOT NULL,
  `author_id` bigint(20) unsigned DEFAULT NULL,
  `title` text COLLATE utf8mb4_unicode_ci,
  `description` text COLLATE utf8mb4_unicode_ci,
  `image` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `course_hours` int(11) NOT NULL DEFAULT '0',
  `meta_index` tinyint(1) NOT NULL DEFAULT '1',
  `meta_follow` tinyint(1) NOT NULL DEFAULT '1',
  `meta_title` text COLLATE utf8mb4_unicode_ci,
  `meta_description` text COLLATE utf8mb4_unicode_ci,
  `meta_keywords` text COLLATE utf8mb4_unicode_ci,
  `meta_faqs` text COLLATE utf8mb4_unicode_ci,
  `views` bigint(20) NOT NULL DEFAULT '0',
  `has_stages` tinyint(1) NOT NULL DEFAULT '0',
  `has_exams` tinyint(1) NOT NULL DEFAULT '0',
  `is_featured` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `w2a_category_courses_slug_unique` (`slug`) USING BTREE,
  KEY `w2a_category_courses_category_id_foreign` (`category_id`) USING BTREE,
  KEY `w2a_category_courses_author_id_foreign` (`author_id`) USING BTREE,
  CONSTRAINT `w2a_category_courses_ibfk_1` FOREIGN KEY (`author_id`) REFERENCES `nuke_islamic_authors` (`id`) ON DELETE CASCADE,
  CONSTRAINT `w2a_category_courses_ibfk_2` FOREIGN KEY (`category_id`) REFERENCES `w2a_categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_category_series`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_category_series` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order` int(11) NOT NULL DEFAULT '0',
  `slug` varchar(190) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `category_id` bigint(20) unsigned NOT NULL,
  `category_course_id` bigint(20) unsigned DEFAULT NULL,
  `series_id` bigint(20) unsigned NOT NULL,
  `category_tab_id` bigint(20) unsigned DEFAULT NULL,
  `author_id` bigint(20) unsigned NOT NULL,
  `stage_title` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `title` text COLLATE utf8mb4_unicode_ci,
  `description` text COLLATE utf8mb4_unicode_ci,
  `image` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `video` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `video_screenshot` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `series_hours` int(11) NOT NULL DEFAULT '0',
  `meta_index` tinyint(1) NOT NULL DEFAULT '1',
  `meta_follow` tinyint(1) NOT NULL DEFAULT '1',
  `meta_title` text COLLATE utf8mb4_unicode_ci,
  `meta_description` text COLLATE utf8mb4_unicode_ci,
  `meta_keywords` text COLLATE utf8mb4_unicode_ci,
  `meta_faqs` text COLLATE utf8mb4_unicode_ci,
  `views` bigint(20) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `questions_count` tinyint(3) unsigned DEFAULT NULL,
  `hard_questions_count` tinyint(3) unsigned DEFAULT NULL,
  `medium_questions_count` tinyint(3) unsigned DEFAULT NULL,
  `easy_questions_count` tinyint(3) unsigned DEFAULT NULL,
  `success_percentage` tinyint(3) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `w2a_category_series_slug_unique` (`slug`) USING BTREE,
  KEY `w2a_category_series_category_id_foreign` (`category_id`) USING BTREE,
  KEY `w2a_category_series_category_course_id_foreign` (`category_course_id`) USING BTREE,
  KEY `w2a_category_series_series_id_foreign` (`series_id`) USING BTREE,
  KEY `w2a_category_series_author_id_foreign` (`author_id`) USING BTREE,
  KEY `w2a_category_series_category_tab_id_foreign` (`category_tab_id`),
  CONSTRAINT `w2a_category_series_category_tab_id_foreign` FOREIGN KEY (`category_tab_id`) REFERENCES `w2a_category_tabs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `w2a_category_series_ibfk_1` FOREIGN KEY (`author_id`) REFERENCES `nuke_islamic_authors` (`id`) ON DELETE CASCADE,
  CONSTRAINT `w2a_category_series_ibfk_2` FOREIGN KEY (`category_course_id`) REFERENCES `w2a_category_courses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `w2a_category_series_ibfk_3` FOREIGN KEY (`category_id`) REFERENCES `w2a_categories` (`id`) ON DELETE CASCADE,
  CONSTRAINT `w2a_category_series_ibfk_4` FOREIGN KEY (`series_id`) REFERENCES `nuke_islamic_series` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_category_series_question_classifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_category_series_question_classifications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `category_series_id` bigint(20) unsigned NOT NULL,
  `question_classification_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_category_tabs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_category_tabs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order` int(11) NOT NULL DEFAULT '0',
  `category_id` bigint(20) unsigned NOT NULL,
  `type` tinyint(4) NOT NULL,
  `title` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  KEY `w2a_category_tabs_category_id_foreign` (`category_id`) USING BTREE,
  CONSTRAINT `w2a_category_tabs_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `w2a_categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_clips`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_clips` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `type` enum('youtube','soundcloud') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'youtube',
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `link` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_contacts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_contacts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone_number` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `subject` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_email_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_email_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `date` datetime NOT NULL,
  `from` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `to` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `cc` text COLLATE utf8mb4_unicode_ci,
  `bcc` text COLLATE utf8mb4_unicode_ci,
  `subject` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `body` text COLLATE utf8mb4_unicode_ci,
  `headers` text COLLATE utf8mb4_unicode_ci,
  `attachments` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_failed_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_failed_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `connection` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `queue` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `exception` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `w2a_failed_jobs_uuid_unique` (`uuid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_logger_activity`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_logger_activity` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `description` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `details` longtext COLLATE utf8mb4_unicode_ci,
  `userType` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `userId` int(11) DEFAULT NULL,
  `route` longtext COLLATE utf8mb4_unicode_ci,
  `ipAddress` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `userAgent` text COLLATE utf8mb4_unicode_ci,
  `locale` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `referer` longtext COLLATE utf8mb4_unicode_ci,
  `methodType` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_member_exam_answers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_member_exam_answers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `member_exam_question_id` bigint(20) unsigned NOT NULL,
  `answer_text` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `selected_answer_id` bigint(20) unsigned DEFAULT NULL,
  `is_correct` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `w2a_member_exam_answers_member_exam_question_id_foreign` (`member_exam_question_id`),
  KEY `w2a_member_exam_answers_selected_answer_id_foreign` (`selected_answer_id`),
  CONSTRAINT `w2a_member_exam_answers_member_exam_question_id_foreign` FOREIGN KEY (`member_exam_question_id`) REFERENCES `w2a_member_exam_questions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `w2a_member_exam_answers_selected_answer_id_foreign` FOREIGN KEY (`selected_answer_id`) REFERENCES `w2a_bank_question_answers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_member_exam_questions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_member_exam_questions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `member_id` bigint(20) unsigned NOT NULL,
  `bank_question_id` bigint(20) unsigned NOT NULL,
  `question_title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('mcq','true_false','short_answer') COLLATE utf8mb4_unicode_ci NOT NULL,
  `difficulty` tinyint(4) NOT NULL DEFAULT '0',
  `exam_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `w2a_member_exam_questions_member_id_foreign` (`member_id`),
  KEY `w2a_member_exam_questions_bank_question_id_foreign` (`bank_question_id`),
  CONSTRAINT `w2a_member_exam_questions_bank_question_id_foreign` FOREIGN KEY (`bank_question_id`) REFERENCES `w2a_bank_questions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `w2a_member_exam_questions_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `w2a_members` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_member_exams`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_member_exams` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `member_id` bigint(20) unsigned NOT NULL,
  `category_series_id` bigint(20) unsigned NOT NULL,
  `score` int(11) DEFAULT NULL,
  `total_score` int(11) DEFAULT NULL,
  `success_percentage` int(11) DEFAULT NULL,
  `is_passed` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `w2a_member_exams_member_id_foreign` (`member_id`),
  KEY `w2a_member_exams_category_series_id_foreign` (`category_series_id`),
  CONSTRAINT `w2a_member_exams_category_series_id_foreign` FOREIGN KEY (`category_series_id`) REFERENCES `w2a_category_series` (`id`) ON DELETE CASCADE,
  CONSTRAINT `w2a_member_exams_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `w2a_members` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_member_pending_emails`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_member_pending_emails` (
  `member_id` bigint(20) unsigned NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `numbers` tinyint(4) NOT NULL DEFAULT '1',
  `callback` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `code` varchar(6) COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_request` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `w2a_member_pending_emails_email_unique` (`email`) USING BTREE,
  KEY `w2a_member_pending_emails_member_id_foreign` (`member_id`) USING BTREE,
  CONSTRAINT `w2a_member_pending_emails_ibfk_1` FOREIGN KEY (`member_id`) REFERENCES `w2a_members` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_member_resets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_member_resets` (
  `token` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `member_id` bigint(20) unsigned NOT NULL,
  `numbers` tinyint(4) NOT NULL DEFAULT '1',
  `callback` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `code` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_request` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`token`),
  KEY `w2a_member_resets_member_id_foreign` (`member_id`),
  CONSTRAINT `w2a_member_resets_ibfk_1` FOREIGN KEY (`member_id`) REFERENCES `w2a_members` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_member_socials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_member_socials` (
  `member_id` bigint(20) unsigned NOT NULL,
  `provider` tinyint(4) NOT NULL DEFAULT '0',
  `provider_id` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  UNIQUE KEY `w2a_member_socials_provider_id_unique` (`provider_id`) USING BTREE,
  KEY `w2a_member_socials_member_id_foreign` (`member_id`) USING BTREE,
  CONSTRAINT `w2a_member_socials_ibfk_1` FOREIGN KEY (`member_id`) REFERENCES `w2a_members` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_members`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_members` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `code` varchar(6) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gender` enum('ذكر','أنثى') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `birth_date` date DEFAULT NULL,
  `country` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `telegram_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `image` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mobile` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `device_type` enum('0','1','2','3') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '0',
  `device_id` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fcm` text COLLATE utf8mb4_unicode_ci,
  `allow_notifications` tinyint(1) NOT NULL DEFAULT '1',
  `last_login` datetime DEFAULT NULL,
  `status` tinyint(4) NOT NULL DEFAULT '1',
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remember_token_expire` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `w2a_members_email_unique` (`email`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_password_resets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_password_resets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  KEY `w2a_password_resets_email_index` (`email`) USING BTREE,
  KEY `w2a_password_resets_token_index` (`token`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_permission_role`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_permission_role` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `permission_id` int(10) unsigned NOT NULL,
  `role_id` int(10) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  KEY `w2a_permission_role_permission_id_index` (`permission_id`) USING BTREE,
  KEY `w2a_permission_role_role_id_index` (`role_id`) USING BTREE,
  CONSTRAINT `w2a_permission_role_ibfk_1` FOREIGN KEY (`permission_id`) REFERENCES `w2a_permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `w2a_permission_role_ibfk_2` FOREIGN KEY (`role_id`) REFERENCES `w2a_roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_permission_user`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_permission_user` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `permission_id` int(10) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  KEY `w2a_permission_user_permission_id_index` (`permission_id`) USING BTREE,
  KEY `w2a_permission_user_user_id_index` (`user_id`) USING BTREE,
  CONSTRAINT `w2a_permission_user_ibfk_1` FOREIGN KEY (`permission_id`) REFERENCES `w2a_permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `w2a_permission_user_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `w2a_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_permissions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `w2a_permissions_slug_unique` (`slug`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_personal_access_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_personal_access_tokens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tokenable_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tokenable_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `abilities` text COLLATE utf8mb4_unicode_ci,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `w2a_personal_access_tokens_token_unique` (`token`) USING BTREE,
  KEY `w2a_personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_profiles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_profiles` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `theme_id` bigint(20) unsigned DEFAULT NULL,
  `location` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bio` text COLLATE utf8mb4_unicode_ci,
  `twitter_username` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `github_username` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `avatar` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `avatar_status` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  KEY `w2a_profiles_user_id_foreign` (`user_id`) USING BTREE,
  KEY `w2a_profiles_theme_id_foreign` (`theme_id`) USING BTREE,
  CONSTRAINT `w2a_profiles_ibfk_1` FOREIGN KEY (`theme_id`) REFERENCES `w2a_themes` (`id`),
  CONSTRAINT `w2a_profiles_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `w2a_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_question_classifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_question_classifications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `short_description` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_quotes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_quotes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `type` tinyint(4) NOT NULL DEFAULT '1',
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `subtitle` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `image` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_role_user`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_role_user` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `role_id` int(10) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  KEY `w2a_role_user_role_id_index` (`role_id`) USING BTREE,
  KEY `w2a_role_user_user_id_index` (`user_id`) USING BTREE,
  CONSTRAINT `w2a_role_user_ibfk_1` FOREIGN KEY (`role_id`) REFERENCES `w2a_roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `w2a_role_user_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `w2a_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_roles` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `level` int(11) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `w2a_roles_slug_unique` (`slug`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_search_keywords`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_search_keywords` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `keyword` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `hits` bigint(20) unsigned NOT NULL DEFAULT '1',
  `last_hit` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  KEY `w2a_search_keywords_keyword_index` (`keyword`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_sliders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_sliders` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order` int(11) NOT NULL DEFAULT '0',
  `title` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `image` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mobile_image` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `has_btn` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `btn_color` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `btn_text_color` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `btn_text` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `btn_position` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `date_from` date DEFAULT NULL,
  `date_to` date DEFAULT NULL,
  `target` enum('web','mobile','both') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'both',
  `type` enum('category','course','series','subject','custom') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `category_id` bigint(20) unsigned DEFAULT NULL,
  `category_course_id` bigint(20) unsigned DEFAULT NULL,
  `category_series_id` bigint(20) unsigned DEFAULT NULL,
  `subject_id` bigint(20) unsigned DEFAULT NULL,
  `link` text COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  KEY `w2a_sliders_category_id_foreign` (`category_id`) USING BTREE,
  KEY `w2a_sliders_category_course_id_foreign` (`category_course_id`) USING BTREE,
  KEY `w2a_sliders_category_series_id_foreign` (`category_series_id`) USING BTREE,
  KEY `w2a_sliders_subject_id_foreign` (`subject_id`) USING BTREE,
  CONSTRAINT `w2a_sliders_ibfk_1` FOREIGN KEY (`category_course_id`) REFERENCES `w2a_category_courses` (`id`),
  CONSTRAINT `w2a_sliders_ibfk_2` FOREIGN KEY (`category_id`) REFERENCES `w2a_categories` (`id`),
  CONSTRAINT `w2a_sliders_ibfk_3` FOREIGN KEY (`category_series_id`) REFERENCES `w2a_category_series` (`id`),
  CONSTRAINT `w2a_sliders_ibfk_4` FOREIGN KEY (`subject_id`) REFERENCES `nuke_islamic_khotab_old` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_static_pages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_static_pages` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `subtitle` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `image` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `settings` text COLLATE utf8mb4_unicode_ci,
  `meta_title` text COLLATE utf8mb4_unicode_ci,
  `meta_description` text COLLATE utf8mb4_unicode_ci,
  `meta_keywords` text COLLATE utf8mb4_unicode_ci,
  `meta_index` tinyint(1) NOT NULL DEFAULT '1',
  `meta_follow` tinyint(1) NOT NULL DEFAULT '1',
  `meta_faqs` text COLLATE utf8mb4_unicode_ci,
  `meta_image` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `w2a_static_pages_slug_unique` (`slug`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_themes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_themes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `link` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `notes` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT '1',
  `taggable_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `taggable_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `w2a_themes_name_unique` (`name`) USING BTREE,
  UNIQUE KEY `w2a_themes_link_unique` (`link`) USING BTREE,
  KEY `w2a_themes_taggable_type_taggable_id_index` (`taggable_type`,`taggable_id`) USING BTREE,
  KEY `w2a_themes_id_index` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_top_authors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_top_authors` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `author_id` bigint(20) unsigned NOT NULL,
  `order` int(11) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_twoStepAuth`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_twoStepAuth` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `userId` bigint(20) unsigned NOT NULL,
  `authCode` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `authCount` int(11) NOT NULL,
  `authStatus` tinyint(1) NOT NULL DEFAULT '0',
  `authDate` datetime DEFAULT NULL,
  `requestDate` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  KEY `w2a_twostepauth_userid_index` (`userId`) USING BTREE,
  CONSTRAINT `w2a_twoStepAuth_ibfk_1` FOREIGN KEY (`userId`) REFERENCES `w2a_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `w2a_users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `w2a_users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `first_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `activated` tinyint(1) NOT NULL DEFAULT '0',
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `signup_ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `signup_confirmation_ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `signup_sm_ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `admin_ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `updated_ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `deleted_ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `w2a_users_email_unique` (`email`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 DROP PROCEDURE IF EXISTS `fill_khotab_category_index` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = latin1 */ ;
/*!50003 SET character_set_results = latin1 */ ;
/*!50003 SET collation_connection  = latin1_swedish_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
CREATE  PROCEDURE `fill_khotab_category_index`()
BEGIN
    DECLARE done BOOLEAN DEFAULT FALSE;
    DECLARE v_id BIGINT UNSIGNED;
    DECLARE v_cat TEXT;
    DECLARE oneCat VARCHAR(30);

    DECLARE cur CURSOR FOR
        SELECT id, cat FROM nuke_islamic_khotab
        WHERE cat IS NOT NULL AND cat <> '' AND cat <> '|';
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;

    OPEN cur;
    read_loop: LOOP
        FETCH cur INTO v_id, v_cat;
        IF done THEN
            LEAVE read_loop;
        END IF;

        SET v_cat = TRIM(BOTH '|' FROM v_cat);

        WHILE LENGTH(v_cat) > 0 DO
            IF LOCATE('|', v_cat) > 0 THEN
                SET oneCat = SUBSTRING_INDEX(v_cat, '|', 1);
                IF oneCat REGEXP '^[0-9]+$' THEN
                    INSERT IGNORE INTO khotab_category_index (category_id, khotab_id)
                    VALUES (CAST(oneCat AS UNSIGNED), v_id);
                END IF;
                SET v_cat = SUBSTRING(v_cat, LOCATE('|', v_cat) + 1);
            ELSE
                IF v_cat REGEXP '^[0-9]+$' THEN
                    INSERT IGNORE INTO khotab_category_index (category_id, khotab_id)
                    VALUES (CAST(v_cat AS UNSIGNED), v_id);
                END IF;
                SET v_cat = '';
            END IF;
        END WHILE;
    END LOOP;
    CLOSE cur;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 DROP PROCEDURE IF EXISTS `fill_series_category_index` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = latin1 */ ;
/*!50003 SET character_set_results = latin1 */ ;
/*!50003 SET collation_connection  = latin1_swedish_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
CREATE  PROCEDURE `fill_series_category_index`()
BEGIN
    DECLARE done BOOLEAN DEFAULT FALSE;
    DECLARE v_id BIGINT UNSIGNED;
    DECLARE v_cat TEXT;
    DECLARE oneCat VARCHAR(30);

    DECLARE cur CURSOR FOR
        SELECT id, cat FROM nuke_islamic_series
        WHERE cat IS NOT NULL AND cat <> '' AND cat <> '|';
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;

    OPEN cur;
    read_loop: LOOP
        FETCH cur INTO v_id, v_cat;
        IF done THEN
            LEAVE read_loop;
        END IF;

        SET v_cat = TRIM(BOTH '|' FROM v_cat);

        WHILE LENGTH(v_cat) > 0 DO
            IF LOCATE('|', v_cat) > 0 THEN
                SET oneCat = SUBSTRING_INDEX(v_cat, '|', 1);
                IF oneCat REGEXP '^[0-9]+$' THEN
                    INSERT IGNORE INTO series_category_index (category_id, series_id)
                    VALUES (CAST(oneCat AS UNSIGNED), v_id);
                END IF;
                SET v_cat = SUBSTRING(v_cat, LOCATE('|', v_cat) + 1);
            ELSE
                IF v_cat REGEXP '^[0-9]+$' THEN
                    INSERT IGNORE INTO series_category_index (category_id, series_id)
                    VALUES (CAST(v_cat AS UNSIGNED), v_id);
                END IF;
                SET v_cat = '';
            END IF;
        END WHILE;
    END LOOP;
    CLOSE cur;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sync_khotab_categories` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = latin1 */ ;
/*!50003 SET character_set_results = latin1 */ ;
/*!50003 SET collation_connection  = latin1_swedish_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
CREATE  PROCEDURE `sync_khotab_categories`(
    IN p_khotab_id BIGINT UNSIGNED,
    IN p_cat TEXT
)
proc_body: BEGIN
    DECLARE v_cat TEXT;
    DECLARE oneCat VARCHAR(20);

    DELETE FROM khotab_category_index WHERE khotab_id = p_khotab_id;

    IF p_cat IS NULL OR p_cat = '' THEN
        LEAVE proc_body;
    END IF;

    SET v_cat = TRIM(BOTH '|' FROM p_cat);

    WHILE LENGTH(v_cat) > 0 DO
        IF LOCATE('|', v_cat) > 0 THEN
            SET oneCat = SUBSTRING_INDEX(v_cat, '|', 1);
            IF oneCat REGEXP '^[0-9]+$' THEN
                INSERT IGNORE INTO khotab_category_index (category_id, khotab_id)
                VALUES (CAST(oneCat AS UNSIGNED), p_khotab_id);
            END IF;
            SET v_cat = SUBSTRING(v_cat, LOCATE('|', v_cat) + 1);
        ELSE
            IF v_cat REGEXP '^[0-9]+$' THEN
                INSERT IGNORE INTO khotab_category_index (category_id, khotab_id)
                VALUES (CAST(v_cat AS UNSIGNED), p_khotab_id);
            END IF;
            SET v_cat = '';
        END IF;
    END WHILE;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sync_series_categories` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = latin1 */ ;
/*!50003 SET character_set_results = latin1 */ ;
/*!50003 SET collation_connection  = latin1_swedish_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
CREATE  PROCEDURE `sync_series_categories`(
    IN p_series_id BIGINT UNSIGNED,
    IN p_cat TEXT
)
proc_body: BEGIN
    DECLARE v_cat TEXT;
    DECLARE oneCat VARCHAR(20);

    DELETE FROM series_category_index WHERE series_id = p_series_id;

    IF p_cat IS NULL OR p_cat = '' THEN
        LEAVE proc_body;
    END IF;

    SET v_cat = TRIM(BOTH '|' FROM p_cat);

    WHILE LENGTH(v_cat) > 0 DO
        IF LOCATE('|', v_cat) > 0 THEN
            SET oneCat = SUBSTRING_INDEX(v_cat, '|', 1);
            IF oneCat REGEXP '^[0-9]+$' THEN
                INSERT IGNORE INTO series_category_index (category_id, series_id)
                VALUES (CAST(oneCat AS UNSIGNED), p_series_id);
            END IF;
            SET v_cat = SUBSTRING(v_cat, LOCATE('|', v_cat) + 1);
        ELSE
            IF v_cat REGEXP '^[0-9]+$' THEN
                INSERT IGNORE INTO series_category_index (category_id, series_id)
                VALUES (CAST(v_cat AS UNSIGNED), p_series_id);
            END IF;
            SET v_cat = '';
        END IF;
    END WHILE;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

