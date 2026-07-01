-- ============================================================
-- Repair CRM — Database Schema
-- Tables: users, equipment_categories, equipments,
--         breakdown_types, tasks, task_views
-- ============================================================

SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;

-- -----------------------------------------------------------
-- 1. Users
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('worker', 'mechanic', 'electrician', 'kipiya', 'supervisor', 'admin') NOT NULL DEFAULT 'worker',
    `telegram_id` BIGINT DEFAULT NULL,
    `session_token` VARCHAR(128) DEFAULT NULL,
    `session_expires` DATETIME DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_session` (`session_token`),
    INDEX `idx_role` (`role`),
    INDEX `idx_telegram` (`telegram_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- 2. Equipment Categories (Групи обладнання)
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `equipment_categories` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `sort_order` INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- 3. Equipments (Конкретні машини)
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `equipments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `category_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `sort_order` INT NOT NULL DEFAULT 0,
    FOREIGN KEY (`category_id`) REFERENCES `equipment_categories`(`id`) ON DELETE CASCADE,
    INDEX `idx_category` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- 4. Breakdown Types (Типи поломок з маршрутизацією)
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `breakdown_types` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `equipment_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(200) NOT NULL,
    `required_roles` JSON NOT NULL COMMENT 'Array of roles to notify, e.g. ["electrician","kipiya"]',
    `is_custom` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = "Прочее" with free text input',
    `sort_order` INT NOT NULL DEFAULT 0,
    FOREIGN KEY (`equipment_id`) REFERENCES `equipments`(`id`) ON DELETE CASCADE,
    INDEX `idx_equipment` (`equipment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- 5. Tasks (Заявки на ремонт)
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `tasks` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `equipment_id` INT UNSIGNED NOT NULL,
    `breakdown_type_id` INT UNSIGNED NOT NULL,
    `description` TEXT DEFAULT NULL COMMENT 'Free-text description for custom breakdowns',
    `status` ENUM('created', 'in_progress', 'completed') NOT NULL DEFAULT 'created',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `accepted_at` DATETIME DEFAULT NULL,
    `completed_at` DATETIME DEFAULT NULL,
    `completion_comment` TEXT DEFAULT NULL,
    `time_spent_minutes` INT UNSIGNED DEFAULT NULL,
    `created_by` INT UNSIGNED NOT NULL COMMENT 'Worker who created the task',
    `accepted_by` INT UNSIGNED DEFAULT NULL COMMENT 'Mechanic who accepted the task',
    `escalated` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Whether escalation was sent',
    `custom_required_roles` JSON DEFAULT NULL COMMENT 'Overridden required roles if redirected',
    FOREIGN KEY (`equipment_id`) REFERENCES `equipments`(`id`),
    FOREIGN KEY (`breakdown_type_id`) REFERENCES `breakdown_types`(`id`),
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`),
    FOREIGN KEY (`accepted_by`) REFERENCES `users`(`id`),
    INDEX `idx_status` (`status`),
    INDEX `idx_created_at` (`created_at`),
    INDEX `idx_created_by` (`created_by`),
    INDEX `idx_accepted_by` (`accepted_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- 6. Task Views (Відстеження перегляду заявок)
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `task_views` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `task_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `viewed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`task_id`) REFERENCES `tasks`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `uk_task_user` (`task_id`, `user_id`),
    INDEX `idx_task` (`task_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------
-- 7. User Sessions (Сесії користувачів)
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_sessions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `token` VARCHAR(128) NOT NULL UNIQUE,
    `expires` DATETIME NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX `idx_token` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

