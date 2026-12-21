-- ----------------------------
-- Mysql数据库升级脚本
-- 适用于PbootCMS 3.3.0
-- ----------------------------
-- 说明：
-- 1、ay_menu.url 与 ay_role_level.level 放宽到 255 字符。权限值即菜单地址，两列须等长，否则较长的菜单地址会被静默截断。
-- 2、MODIFY 本身可重复执行，不写账本。每条语句独立，兼容在线升级的分号切分（注释中不得出现分号）。
-- 3、第一条语句把本会话的 sql_mode 设为与程序写连接一致。严格模式下 MyISAM 改列会整表复制，存量站点 ay_menu 若含零值日期会报 1292。手工执行时请保留这一条。
-- ----------------------------

SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION';

ALTER TABLE ay_menu MODIFY url varchar(255) NOT NULL COMMENT '菜单地址';

ALTER TABLE ay_role_level MODIFY level varchar(255) NOT NULL COMMENT '权限地址';
