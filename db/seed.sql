-- ============================================================
-- Repair CRM — Seed Data
-- Equipment matrix from Excel file
-- ============================================================

SET NAMES utf8mb4;

-- -----------------------------------------------------------
-- Default Admin User (password: admin123)
-- -----------------------------------------------------------
INSERT INTO `users` (`name`, `username`, `password_hash`, `role`) VALUES
('Адміністратор', 'admin', '$2y$10$8KzQGJHJ3x5O1WdZvQYOduHHKP3BRqVhJqEQEqLnE0vN6P3vCjHzK', 'admin');

-- -----------------------------------------------------------
-- Equipment Categories
-- -----------------------------------------------------------
INSERT INTO `equipment_categories` (`id`, `name`, `sort_order`) VALUES
(1, 'Бізерби', 1),
(2, 'Упаковка Супів', 2),
(3, 'Тресійлер', 3),
(4, 'Термоформер', 4),
(5, 'Вакуумні масажери', 5),
(6, 'М\'ясорубка / мішалка', 6),
(7, 'Хантмен / шприц', 7);

-- -----------------------------------------------------------
-- Equipments (machines within categories)
-- -----------------------------------------------------------
-- Бізерби
INSERT INTO `equipments` (`id`, `category_id`, `name`, `sort_order`) VALUES
(1, 1, 'Супи 1', 1),
(2, 1, 'Супи 2', 2),
(3, 1, 'Грудка', 3),
(4, 1, 'Тресійлер', 4),
(5, 1, 'Маринади', 5);

-- Упаковка Супів
INSERT INTO `equipments` (`id`, `category_id`, `name`, `sort_order`) VALUES
(6, 2, 'Валдиса 45', 1),
(7, 2, 'Валдиса 55', 2);

-- Тресійлер (standalone)
INSERT INTO `equipments` (`id`, `category_id`, `name`, `sort_order`) VALUES
(8, 3, 'Тресійлер', 1);

-- Термоформер
INSERT INTO `equipments` (`id`, `category_id`, `name`, `sort_order`) VALUES
(9, 4, 'Маринади', 1),
(10, 4, 'Грудка/четверть', 2);

-- Вакуумні масажери (standalone)
INSERT INTO `equipments` (`id`, `category_id`, `name`, `sort_order`) VALUES
(11, 5, 'Вакуумні масажери', 1);

-- М'ясорубка / мішалка (standalone)
INSERT INTO `equipments` (`id`, `category_id`, `name`, `sort_order`) VALUES
(12, 6, 'М\'ясорубка / мішалка', 1);

-- Хантмен / шприц (standalone)
INSERT INTO `equipments` (`id`, `category_id`, `name`, `sort_order`) VALUES
(13, 7, 'Хантмен / шприц', 1);

-- -----------------------------------------------------------
-- Breakdown Types with routing
-- -----------------------------------------------------------

-- ========== Бізерби — Супи 1 (equipment_id=1) ==========
INSERT INTO `breakdown_types` (`equipment_id`, `name`, `required_roles`, `is_custom`, `sort_order`) VALUES
(1, 'Не запускається', '["electrician","kipiya"]', 0, 1),
(1, 'Не працюють транспортери', '["mechanic","kipiya"]', 0, 2),
(1, 'Погана печать етикетки', '["kipiya"]', 0, 3),
(1, 'Не працює тарілка', '["mechanic","electrician"]', 0, 4),
(1, 'Інше', '["mechanic","kipiya","electrician"]', 1, 5);

-- ========== Бізерби — Супи 2 (equipment_id=2) ==========
INSERT INTO `breakdown_types` (`equipment_id`, `name`, `required_roles`, `is_custom`, `sort_order`) VALUES
(2, 'Не запускається', '["electrician","kipiya"]', 0, 1),
(2, 'Не працюють транспортери', '["mechanic","kipiya"]', 0, 2),
(2, 'Погана печать етикетки', '["kipiya"]', 0, 3),
(2, 'Не працює тарілка', '["mechanic","electrician"]', 0, 4),
(2, 'Інше', '["mechanic","kipiya","electrician"]', 1, 5);

-- ========== Бізерби — Грудка (equipment_id=3) ==========
INSERT INTO `breakdown_types` (`equipment_id`, `name`, `required_roles`, `is_custom`, `sort_order`) VALUES
(3, 'Не запускається', '["electrician","kipiya"]', 0, 1),
(3, 'Не працюють транспортери', '["mechanic","kipiya"]', 0, 2),
(3, 'Погана печать етикетки', '["kipiya"]', 0, 3),
(3, 'Не працює тарілка', '["mechanic","electrician"]', 0, 4),
(3, 'Інше', '["mechanic","kipiya","electrician"]', 1, 5);

-- ========== Бізерби — Тресійлер (equipment_id=4) ==========
INSERT INTO `breakdown_types` (`equipment_id`, `name`, `required_roles`, `is_custom`, `sort_order`) VALUES
(4, 'Не запускається', '["electrician","kipiya"]', 0, 1),
(4, 'Не працюють транспортери', '["mechanic","kipiya"]', 0, 2),
(4, 'Погана печать етикетки', '["kipiya"]', 0, 3),
(4, 'Не працює тарілка', '["mechanic","electrician"]', 0, 4),
(4, 'Інше', '["mechanic","kipiya","electrician"]', 1, 5);

-- ========== Бізерби — Маринади (equipment_id=5) ==========
INSERT INTO `breakdown_types` (`equipment_id`, `name`, `required_roles`, `is_custom`, `sort_order`) VALUES
(5, 'Не запускається', '["electrician","kipiya"]', 0, 1),
(5, 'Не працюють транспортери', '["mechanic","kipiya"]', 0, 2),
(5, 'Погана печать етикетки', '["kipiya"]', 0, 3),
(5, 'Не працює тарілка', '["mechanic","electrician"]', 0, 4),
(5, 'Інше', '["mechanic","kipiya","electrician"]', 1, 5);

-- ========== Упаковка Супів — Валдиса 45 (equipment_id=6) ==========
INSERT INTO `breakdown_types` (`equipment_id`, `name`, `required_roles`, `is_custom`, `sort_order`) VALUES
(6, 'Не запускається', '["electrician","kipiya"]', 0, 1),
(6, 'Неякісна упаковка лотка', '["kipiya"]', 0, 2),
(6, 'Розвертає лоток', '["kipiya"]', 0, 3),
(6, 'Збій по помилках', '["kipiya"]', 0, 4),
(6, 'Інше', '["mechanic","kipiya","electrician"]', 1, 5);

-- ========== Упаковка Супів — Валдиса 55 (equipment_id=7) ==========
INSERT INTO `breakdown_types` (`equipment_id`, `name`, `required_roles`, `is_custom`, `sort_order`) VALUES
(7, 'Не запускається', '["electrician","kipiya"]', 0, 1),
(7, 'Неякісна упаковка лотка', '["kipiya"]', 0, 2),
(7, 'Розвертає лоток', '["kipiya"]', 0, 3),
(7, 'Збій по помилках', '["kipiya"]', 0, 4),
(7, 'Інше', '["mechanic","kipiya","electrician"]', 1, 5);

-- ========== Тресійлер (equipment_id=8) ==========
INSERT INTO `breakdown_types` (`equipment_id`, `name`, `required_roles`, `is_custom`, `sort_order`) VALUES
(8, 'Не запускається', '["electrician","kipiya"]', 0, 1),
(8, 'Неякісна упаковка лотка', '["kipiya"]', 0, 2),
(8, 'Відсутній ГАЗ', '["kipiya"]', 0, 3),
(8, 'Поломка матриць/лижі', '["mechanic","kipiya"]', 0, 4),
(8, 'Збій по помилках', '["kipiya"]', 0, 5),
(8, 'Інше', '["mechanic","kipiya","electrician"]', 1, 6);

-- ========== Термоформер — Маринади (equipment_id=9) ==========
INSERT INTO `breakdown_types` (`equipment_id`, `name`, `required_roles`, `is_custom`, `sort_order`) VALUES
(9, 'Не запускається', '["electrician","kipiya"]', 0, 1),
(9, 'Не набирає температуру', '["electrician","kipiya"]', 0, 2),
(9, 'Не набирає вакуум', '["mechanic","kipiya"]', 0, 3),
(9, 'Не запаює', '["kipiya"]', 0, 4),
(9, 'Некоректний захват плівки', '["mechanic","kipiya"]', 0, 5),
(9, 'Інше', '["mechanic","kipiya","electrician"]', 1, 6);

-- ========== Термоформер — Грудка/четверть (equipment_id=10) ==========
INSERT INTO `breakdown_types` (`equipment_id`, `name`, `required_roles`, `is_custom`, `sort_order`) VALUES
(10, 'Не запускається', '["electrician","kipiya"]', 0, 1),
(10, 'Не набирає температуру', '["electrician","kipiya"]', 0, 2),
(10, 'Неякісна упаковка', '["kipiya"]', 0, 3),
(10, 'Не ріже плівку упаковки', '["mechanic","kipiya"]', 0, 4),
(10, 'Інше', '["mechanic","kipiya","electrician"]', 1, 5);

-- ========== Вакуумні масажери (equipment_id=11) ==========
INSERT INTO `breakdown_types` (`equipment_id`, `name`, `required_roles`, `is_custom`, `sort_order`) VALUES
(11, 'Не запускається', '["electrician"]', 0, 1),
(11, 'Не набирає вакуум', '["electrician","mechanic"]', 0, 2),
(11, 'Сторонні шуми', '["mechanic"]', 0, 3),
(11, 'Інше', '["mechanic","kipiya","electrician"]', 1, 4);

-- ========== М'ясорубка / мішалка (equipment_id=12) ==========
INSERT INTO `breakdown_types` (`equipment_id`, `name`, `required_roles`, `is_custom`, `sort_order`) VALUES
(12, 'Не запускається', '["electrician"]', 0, 1),
(12, 'Сторонні шуми', '["mechanic"]', 0, 2),
(12, 'Інше', '["mechanic","kipiya","electrician"]', 1, 3);

-- ========== Хантмен / шприц (equipment_id=13) ==========
INSERT INTO `breakdown_types` (`equipment_id`, `name`, `required_roles`, `is_custom`, `sort_order`) VALUES
(13, 'Не запускається', '["electrician","kipiya"]', 0, 1),
(13, 'Не працює перекрутчик', '["mechanic","kipiya"]', 0, 2),
(13, 'Не наповнює ковбасу', '["mechanic","kipiya"]', 0, 3),
(13, 'Сторонні шуми в роботі', '["mechanic"]', 0, 4),
(13, 'Інше', '["mechanic","kipiya","electrician"]', 1, 5);
