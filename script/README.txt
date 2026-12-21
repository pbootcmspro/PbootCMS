升级脚本约定（script/<mysql|sqlite>-<版本>-update.sql）

1. MySQL 脚本逐条可重入。SQLite 脚本依赖事务与账本：同一脚本的语句和账本写入在同一个事务里提交，失败则整份回滚。
2. 已发布的脚本只在修正执行失败时改写。
3. V3.3.0 之后，3.2.x 若补发 SQL，3.3.x 须用更高的版本号再发一份。
4. 是否执行只看 ay_config.schema_version，不看程序版本。另一种数据库的脚本只随升级复制，不执行。
5. V3.3.0 起新增的 MySQL 脚本，第一条有效语句固定为 SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION';，与程序写连接一致。手工执行（phpMyAdmin、mysql 命令行）时以它开头，保证与后台一键执行的 sql_mode 相同。
