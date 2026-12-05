# 饭卡通

校园饭卡在线补办平台：学生免注册提交申请，管理员在线审核、安排取卡，窗口核验后生成领取回执。

- 学生端：<https://106.14.208.94/>
- 管理后台：<https://106.14.208.94/admin/>

## 功能

**学生端（无需登录）**

- 填写班级、姓名、联院学号和补办理由即可提交，不需要注册或登录。
- 提交成功后生成 32 位查询码，请学生自行保存。
- 输入联院学号可查看最近一份申请的状态。
- 凭查询码可查看取卡时间、地点和回执，也可撤回、申请改期或评价。

**管理端**

- 查看和筛选申请，按姓名、学号或编号搜索。
- 审核通过或填写原因驳回，安排取卡时间与窗口。
- 处理改期、逾期未领和确认领卡，回复学生评价。

## 技术栈

- 本地演示：PHP 8.2+、SQLite（`pdo_sqlite`、`mbstring`）。
- 线上部署：Nginx、PHP 8.4、MySQL 8.x（`pdo_mysql`），HTTPS。

## 目录

```text
xkt/        网页、静态资源和 PHP 接口，Web 服务公开目录
xkt-data/  数据库访问逻辑、MySQL/SQLite 建表脚本和迁移工具，放在公开目录之外
```

## Windows 本地启动

下载 [v1.1.1 源码 ZIP](https://github.com/LiZ4486/fankatong/archive/refs/tags/v1.1.1.zip)，解压后双击项目根目录的 `start.bat`。已有项目源码时，可单独下载 [start.bat](https://github.com/LiZ4486/fankatong/releases/download/v1.1.1/start.bat)，放在与 `xkt`、`xkt-data` 同级的目录。

脚本优先调用本机小皮的 `D:\phpstudy_pro\Extensions\php\php8.2.9nts\php.exe`，也支持 PATH 中的 PHP 8.2 或更高版本。需要启用 pdo_sqlite 和 mbstring。

启动后访问 <http://127.0.0.1:8081/>，管理后台在 <http://127.0.0.1:8081/admin/>。关闭命令窗口即可停止服务。本地数据保存在 `%LOCALAPPDATA%\Fankatong\campus_card.sqlite3`，可继续使用上一版的演示记录。

## 使用 PHP 源码运行

在仓库根目录执行：

```sh
php -S 127.0.0.1:8081 -t xkt
```

打开 <http://127.0.0.1:8081/> 访问学生端，打开 <http://127.0.0.1:8081/admin/> 访问后台。首次运行会在可写的 `xkt-data` 目录创建本地演示数据库，后台登录框提供演示账号填充按钮。

## 云端部署

1. 把 `xkt/` 放到站点根目录，`xkt-data/` 放到站点根目录之外。
2. 在 `xkt-data/mysql.local.php` 写数据库连接，**不要提交到仓库**：

   ```php
   <?php
   return [
       'host' => '127.0.0.1',
       'port' => 3306,
       'database' => 'fankatong',
       'username' => '填数据库账号',
       'password' => '填数据库密码',
   ];
   ```

3. 在 Nginx 的 PHP 配置里指定公开访问地址：

   ```nginx
   fastcgi_param CARD_PUBLIC_ORIGIN https://你的域名或公网IP;
   ```

   这个值必须和浏览器地址栏完全一致（含 `https://`，结尾不要加 `/`），否则接口会返回 403。

4. 新建空库时，首次访问会自动建表。若要把已有 SQLite 数据迁到 MySQL：先备份数据库，按 `xkt-data/migrate-mysql.php` 顶部注释准备 `mysql.next.php`，再执行 `php xkt-data/migrate-mysql.php`，脚本完成切换后会生成 `mysql.local.php`。

## 数据与安全

- `.gitignore` 已排除 `mysql.*.php`、数据库文件、备份、锁文件和日志。
- 生产环境关闭演示数据，管理员密码单独设置，不要使用演示密码。
- 数据库和业务代码放在 Web 根目录之外；接口校验登录角色、数据归属和请求来源。

## 版本

当前版本：**v1.1.1**（2026-12-05）

- `v1.1.1`：改用 BAT 调用本机 PHP 启动服务。
- `v1.1.0`：新增 Windows x64 单文件本地启动程序。
- `v1.0.1`：更新部署说明，补充免登录申请、学号查进度、查询码看详情，以及 MySQL / `CARD_PUBLIC_ORIGIN` 配置。
- `v1.0.0`：首个公开版本。
