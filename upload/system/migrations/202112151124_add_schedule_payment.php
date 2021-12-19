<?php
# Создаем таблицу версии
$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "dpd_magzhan_test` (
    `id` INT(10) NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(255) NULL DEFAULT NULL COLLATE 'utf8_general_ci',
    PRIMARY KEY (`id`) USING BTREE
)
COLLATE='utf8_general_ci'
ENGINE=MyISAM
;");