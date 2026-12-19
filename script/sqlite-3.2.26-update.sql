-- ----------------------------
-- Sqlite数据库升级脚本
-- 适用于PbootCMS 3.2.26
-- ----------------------------
-- 说明：ay_content 索引与新装 schema 对齐，并补建前台列表 INDEXED BY 引用的三个索引，IF EXISTS / IF NOT EXISTS 保证可重复执行。
-- ----------------------------

CREATE INDEX IF NOT EXISTS ay_content_title_index ON ay_content (title);

DROP INDEX IF EXISTS ay_content_unique;

CREATE INDEX IF NOT EXISTS ay_content_ext_contentid ON ay_content_ext (contentid);

CREATE INDEX IF NOT EXISTS ay_content_sort_scode ON ay_content_sort (scode);

CREATE INDEX IF NOT EXISTS ay_model_mcode ON ay_model (mcode);
