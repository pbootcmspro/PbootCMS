-- ----------------------------
-- Mysql数据库升级脚本
-- 适用于PbootCMS 3.2.26
-- ----------------------------
-- 说明：
-- 1、ay_content 索引与新装 schema 对齐：补建 title 索引，删除 ay_content_unique 唯一索引。
-- 2、通过 information_schema 判存在后再执行，可安全重复执行。每条语句独立，兼容在线升级的分号切分（注释中不得出现分号）。
-- 3、补建前台列表 FORCE INDEX 引用的三个索引，表被外部工具重建等原因缺失时，列表页会整页报错。栏目、模型编码无重复值时建唯一索引，有重复值时退回普通索引。scode、mcode 用 20 字符前缀，兼容被改成 TEXT 的列。
-- ----------------------------

--
-- 索引相关项
--
--

SET @s = (SELECT IF(COUNT(*) = 0, 'CREATE INDEX ay_content_title_index ON ay_content (title)', 'SELECT 1') FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'ay_content' AND index_name = 'ay_content_title_index');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE ay_content DROP KEY ay_content_unique', 'SELECT 1') FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'ay_content' AND index_name = 'ay_content_unique');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'CREATE INDEX ay_content_ext_contentid ON ay_content_ext (contentid)', 'SELECT 1') FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'ay_content_ext' AND index_name = 'ay_content_ext_contentid');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, IF((SELECT COUNT(*) - COUNT(DISTINCT LEFT(scode, 20)) FROM ay_content_sort) = 0, 'CREATE UNIQUE INDEX ay_content_sort_scode ON ay_content_sort (scode(20))', 'CREATE INDEX ay_content_sort_scode ON ay_content_sort (scode(20))'), 'SELECT 1') FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'ay_content_sort' AND index_name = 'ay_content_sort_scode');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, IF((SELECT COUNT(*) - COUNT(DISTINCT LEFT(mcode, 20)) FROM ay_model) = 0, 'CREATE UNIQUE INDEX ay_model_mcode ON ay_model (mcode(20))', 'CREATE INDEX ay_model_mcode ON ay_model (mcode(20))'), 'SELECT 1') FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'ay_model' AND index_name = 'ay_model_mcode');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
