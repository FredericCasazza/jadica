-- Structure de la base de l'ancienne application (F6.5), relevée sur la copie de production, sans données ni clés
-- étrangères : base de test de l'import (tests/Outillage/AncienneBase.php). Ne jamais y mettre de données réelles.
CREATE TABLE IF NOT EXISTS `configuration` (
  `id` int NOT NULL AUTO_INCREMENT,
  `env` varchar(25) COLLATE utf8mb4_unicode_ci NOT NULL,
  `session_max_idle_time` int NOT NULL,
  `recaptcha_enable` tinyint(1) NOT NULL,
  `recaptcha_site_key` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `recaptcha_secret_key` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mailer_host` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mailer_port` int DEFAULT NULL,
  `mailer_encryption` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mailer_auth_mode` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mailer_username` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mailer_password` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mailer_timeout` int DEFAULT NULL,
  `mailer_subject_prefix` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mailer_from` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `orders_retention_days` int NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `UNIQ_A5E2A5D7F34542F9` (`env`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `customer_request` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `establishment_id` int NOT NULL,
  `creation_date` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `dish` (
  `id` int NOT NULL AUTO_INCREMENT,
  `category_id` int DEFAULT NULL,
  `meal_id` int DEFAULT NULL,
  `label` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `visible` tinyint(1) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `dish_category` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(35) COLLATE utf8mb4_unicode_ci NOT NULL,
  `position` int NOT NULL,
  `dish_limit` int NOT NULL,
  `enable` tinyint(1) NOT NULL,
  `dishes` longtext COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '(DC2Type:json)',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `establishment` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `enable` tinyint(1) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `meal` (
  `id` int NOT NULL AUTO_INCREMENT,
  `period_id` int DEFAULT NULL,
  `date` date NOT NULL,
  `book_date_limit` datetime NOT NULL,
  `published` tinyint(1) NOT NULL,
  `creation_date` datetime NOT NULL,
  `modification_date` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `meal_establishment` (
  `meal_id` int NOT NULL,
  `establishement_id` int NOT NULL,
  PRIMARY KEY (`meal_id`,`establishement_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `notification` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user` int DEFAULT NULL,
  `role` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `action` varchar(75) COLLATE utf8mb4_unicode_ci NOT NULL,
  `url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `creation_date` datetime NOT NULL,
  `checked` tinyint(1) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `order_dish` (
  `dish_id` int NOT NULL,
  `order_id` int NOT NULL,
  PRIMARY KEY (`dish_id`,`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `orders` (
  `id` int NOT NULL AUTO_INCREMENT,
  `meal_id` int NOT NULL,
  `user_id` int DEFAULT NULL,
  `establishment_id` int NOT NULL,
  `comment` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `creation_date` datetime NOT NULL,
  `modification_date` datetime NOT NULL,
  `validation_date` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `period` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(25) COLLATE utf8mb4_unicode_ci NOT NULL,
  `start_time` time NOT NULL,
  `book_time_limit` int NOT NULL,
  `position` int NOT NULL,
  `enable` tinyint(1) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `user` (
  `id` int NOT NULL AUTO_INCREMENT,
  `establishment_id` int DEFAULT NULL,
  `email` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `lastname` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `firstname` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `roles` longtext COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '(DC2Type:json)',
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reinit_token` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reinit_expiration_date` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `UNIQ_8D93D649E7927C74` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
