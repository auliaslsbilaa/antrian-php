-- Instalasi baru pada database kosong. Lanjutkan dengan seed_layanan.sql.
SET NAMES utf8mb4;

CREATE TABLE `appointments` (
  `id` int NOT NULL,
  `customer_id` int NOT NULL,
  `service_type_id` int NOT NULL,
  `appointment_date` date NOT NULL,
  `appointment_time` time NOT NULL,
  `status` enum('scheduled','completed','cancelled') NOT NULL DEFAULT 'scheduled',
  `ticket_id` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `auth_rate_limits` (
  `scope` varchar(12) NOT NULL,
  `identifier_hash` char(64) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `attempts` json NOT NULL,
  `expires_at` bigint NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `customers` (
  `id` int NOT NULL,
  `name` varchar(150) NOT NULL,
  `nik_npwp` varchar(30) NOT NULL,
  `customer_type` enum('perorangan','pegawai') NOT NULL DEFAULT 'perorangan',
  `company_name` varchar(150) DEFAULT NULL,
  `job_title` varchar(100) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `gender` enum('L','P') DEFAULT NULL,
  `company_established_date` date DEFAULT NULL,
  `address_detail` text,
  `province_id` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `province_name` varchar(150) DEFAULT NULL,
  `regency_id` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `regency_name` varchar(150) DEFAULT NULL,
  `district_id` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `district_name` varchar(150) DEFAULT NULL,
  `village_id` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `village_name` varchar(150) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `messages` (
  `id` int NOT NULL,
  `ticket_id` int NOT NULL,
  `sender` enum('customer','cs') NOT NULL,
  `body` varchar(500) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `queue_counters` (
  `queue_date` date NOT NULL,
  `channel` enum('online','offline') NOT NULL,
  `next_number` int NOT NULL DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `service_categories` (
  `id` int NOT NULL,
  `name` varchar(100) NOT NULL,
  `icon` varchar(30) DEFAULT NULL,
  `sort_order` int NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `service_types` (
  `id` int NOT NULL,
  `category_id` int DEFAULT NULL,
  `name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `icon` varchar(30) DEFAULT NULL,
  `session_minutes` int DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `tickets` (
  `id` int NOT NULL,
  `queue_date` date NOT NULL,
  `ticket_code` varchar(10) NOT NULL,
  `channel` enum('online','offline') NOT NULL,
  `number` int NOT NULL,
  `customer_id` int NOT NULL,
  `service_type_id` int NOT NULL,
  `cs_id` int DEFAULT NULL,
  `loket` varchar(20) DEFAULT NULL,
  `session_minutes` int DEFAULT NULL,
  `status` enum('waiting','connecting','calling','serving','done','cancelled') NOT NULL DEFAULT 'waiting',
  `closed_by` enum('cs','auto','customer','system') DEFAULT NULL,
  `skip_count` int NOT NULL DEFAULT '0',
  `taken_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `called_at` datetime DEFAULT NULL,
  `started_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `requeued_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `ticket_documents` (
  `id` int NOT NULL,
  `ticket_id` int NOT NULL,
  `uploaded_by` enum('customer','cs') NOT NULL DEFAULT 'customer',
  `original_name` varchar(255) NOT NULL,
  `stored_name` varchar(100) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `file_size` int NOT NULL,
  `uploaded_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `users` (
  `id` int NOT NULL,
  `role` enum('admin','cs') NOT NULL,
  `name` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `cs_status` enum('available','busy','offline') NOT NULL DEFAULT 'offline',
  `status_since` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `service_mode` enum('online','offline','both') NOT NULL DEFAULT 'both',
  `loket` varchar(20) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

ALTER TABLE `appointments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `service_type_id` (`service_type_id`),
  ADD KEY `ticket_id` (`ticket_id`),
  ADD KEY `idx_appointments_slot` (`appointment_date`,`appointment_time`),
  ADD KEY `idx_appointments_customer` (`customer_id`,`appointment_date`);

ALTER TABLE `auth_rate_limits`
  ADD PRIMARY KEY (`scope`,`identifier_hash`,`ip_address`),
  ADD KEY `expires_at` (`expires_at`);

ALTER TABLE `customers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `nik_npwp` (`nik_npwp`);

ALTER TABLE `messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_messages_ticket` (`ticket_id`,`id`);

ALTER TABLE `queue_counters`
  ADD PRIMARY KEY (`queue_date`,`channel`);

ALTER TABLE `service_categories`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `service_types`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_service_types_category` (`category_id`);

ALTER TABLE `tickets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_ticket_day` (`queue_date`,`ticket_code`),
  ADD KEY `service_type_id` (`service_type_id`),
  ADD KEY `idx_tickets_queue_order` (`channel`,`status`,`requeued_at`,`taken_at`),
  ADD KEY `idx_tickets_customer` (`customer_id`,`taken_at`),
  ADD KEY `idx_tickets_cs` (`cs_id`,`status`,`completed_at`),
  ADD KEY `idx_tickets_day` (`queue_date`,`status`);

ALTER TABLE `ticket_documents`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_docs_ticket` (`ticket_id`);

ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

ALTER TABLE `appointments`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `customers`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `messages`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `service_categories`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `service_types`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `tickets`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `ticket_documents`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `users`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `appointments`
  ADD CONSTRAINT `appointments_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  ADD CONSTRAINT `appointments_ibfk_2` FOREIGN KEY (`service_type_id`) REFERENCES `service_types` (`id`),
  ADD CONSTRAINT `appointments_ibfk_3` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`);

ALTER TABLE `messages`
  ADD CONSTRAINT `messages_ibfk_1` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE;

ALTER TABLE `service_types`
  ADD CONSTRAINT `fk_service_types_category` FOREIGN KEY (`category_id`) REFERENCES `service_categories` (`id`);

ALTER TABLE `tickets`
  ADD CONSTRAINT `tickets_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  ADD CONSTRAINT `tickets_ibfk_2` FOREIGN KEY (`service_type_id`) REFERENCES `service_types` (`id`),
  ADD CONSTRAINT `tickets_ibfk_3` FOREIGN KEY (`cs_id`) REFERENCES `users` (`id`);

ALTER TABLE `ticket_documents`
  ADD CONSTRAINT `ticket_documents_ibfk_1` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE;
