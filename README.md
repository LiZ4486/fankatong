# 饭卡通

学生注册并登录后可申请补办饭卡。管理员在线审核、安排取卡，窗口核验后生成领取回执。

- [学生端](https://mikunya.cn/)
- [管理后台](https://mikunya.cn/admin/)
- [学生演示](https://mikunya.cn/demo/) · [管理员演示](https://mikunya.cn/demo/admin/)

## 功能

**学生端**

- 使用联院学号、姓名、班级和密码注册，之后用联院学号和密码登录。新注册的联院学号须为 4 至 32 位英文字母或数字。
- 提交补办申请时只填写补办理由，系统自动使用账号中的学生信息。
- 在「我的申请」查看进度、取卡安排和回执，也可撤回、申请改期或评价。
- 以前未登录提交的申请可在「我的申请」中输入原查询码关联，账号学号须与申请相符。
- 通过「在线客服」免登录咨询。机器人先回答常见问题，无法匹配时自动转人工，也可主动点击「转人工」。

**管理端**

- 查看和筛选申请，按姓名、学号或编号搜索。
- 审核通过或填写原因驳回，安排取卡时间与窗口。
- 处理改期、逾期未领和确认领卡，回复学生评价。
- 在「客服会话」处理转人工的访客留言，待回复项优先显示，客服可查看机器人与访客的前文。

## 业务流程与数据库设计

### 饭卡补办流程

从上往下看学生申请、审核、领卡和评价，左右两侧是撤回、驳回、改期和逾期处理。

![饭卡通补办业务流程图](docs/replacement-flow.png)

[下载 Visio 版（.vsdx）](docs/replacement-flow.vsdx) · [下载可编辑流程图（draw.io）](docs/replacement-flow.drawio)

### 数据库 ER 图

总览图在一页内展示阿里云 MySQL 实库的 10 张表和 9 条外键。

![饭卡通数据库 ER 总览图](docs/replacement-er-overview.png)

[总览 Visio 版（.vsdx）](docs/replacement-er-overview.vsdx) · [总览 draw.io 版](docs/replacement-er-overview.drawio)

三页详图分别说明主要字段和表之间的关系，并配有示例。

1. [申请与账号](docs/replacement-er.png) 展示注册信息存在哪里，登录会话和补办申请如何关联用户，以及学生提交和管理员审核如何留下办理记录。
2. [通知、改期与评价](docs/replacement-er-application.png) 说明旧单关联到学生账号后，通知怎样通过复合外键同步更新归属，并展示改期和评价的关系。
3. [在线客服](docs/replacement-er-support.png) 展示访客留言、机器人回复和管理员回复如何归在同一个客服会话。

[下载三页 Visio 版（.vsdx）](docs/replacement-er.vsdx) · [下载三页 draw.io 版](docs/replacement-er.drawio)

## 技术栈

- 本地与云端均使用 PHP 8.2+ 和 MySQL，PHP 需启用 `pdo_mysql` 和 `mbstring`。
- 云端使用 Nginx 提供 HTTPS。

## 目录

```text
xkt/        网页、静态资源和 PHP 接口，Web 服务公开目录
xkt-data/  数据库访问逻辑、MySQL 建表脚本及旧数据迁移工具，放在公开目录之外
```

## Windows 本地启动

1. 启动 MySQL 5.7 或 8.x。首次部署时新建专用空库（字符集 utf8mb4），导入 `xkt-data/schema.mysql.sql`。使用已有饭卡通库时，按下方的升级步骤更新表结构。
2. 在项目目录下创建 `xkt-data/mysql.local.php`，按「云端部署」第 2 步填写连接信息，并为应用账号分配该库的读写权限。
3. 已有管理员时，双击 `start.bat` 即可。若使用新库，在项目目录的 PowerShell 中执行以下命令设置 `admin` 的初始密码并启动网站。

   ```powershell
   $env:CARD_ADMIN_PASSWORD = [Net.NetworkCredential]::new('', (Read-Host '设置本地后台密码' -AsSecureString)).Password
   try { .\start.bat } finally { Remove-Item Env:CARD_ADMIN_PASSWORD }
   ```

通过 <http://127.0.0.1:8081/> 访问学生端，通过 <http://127.0.0.1:8081/admin/> 访问后台。关闭命令窗口即可停止服务。脚本依次查找项目内的便携 PHP、PATH 中的 PHP 和本机小皮的 PHP。也可以在完成 MySQL 配置后用 `php -S 127.0.0.1:8081 -t xkt` 启动。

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

4. 新建空库时先导入 `xkt-data/schema.mysql.sql`。在项目根目录用 Bash 输入初始管理员密码，创建 `admin` 账号。

   ```bash
   read -rs -p '设置初始管理员密码：' CARD_ADMIN_PASSWORD
   printf '\n'
   CARD_ADMIN_PASSWORD="$CARD_ADMIN_PASSWORD" php -r 'require "xkt-data/db.php"; (new CardDb(require "xkt-data/mysql.local.php"))->initialize(false, getenv("CARD_ADMIN_PASSWORD") ?: null);'
   unset CARD_ADMIN_PASSWORD
   ```

   已有管理员账号时可直接登录。

**单独部署演示环境**

将演示 MySQL 库的专用账号和连接配置写入 `xkt-data/mysql.demo.php`，格式与正式库相同。为演示库导入建表脚本。Nginx 将 `/demo/` 和 `/demo/admin/` 分别映射到已有的两个入口页面，并让 `/demo/api.php` 执行 `xkt/api.php`，同时传入 `CARD_DEMO_SITE=1` 和对应的 `CARD_PUBLIC_ORIGIN`。访问演示入口即可使用页面上的演示登录按钮。

**升级已有 MySQL 站点**

先备份数据库。尚无客服表时先导入 `xkt-data/upgrade-v4.mysql.sql`，再导入 `xkt-data/upgrade-v5.mysql.sql` 添加机器人消息标记和转人工状态。导入 `xkt-data/upgrade-v6.mysql.sql` 后，关联旧申请时通知会随申请归入学生账号。升级脚本可重复执行。数据库升级完成后更新网页、接口及数据库代码。

## 导入旧 SQLite 数据

旧数据可通过独立命令行工具导入到专用空 MySQL 库。停止仍在使用旧数据库的网站，准备 `xkt-data/mysql.next.php`（格式与 `mysql.local.php` 相同），再运行以下命令。工具会先备份 SQLite 数据，校验导入内容后启用目标 MySQL 配置。请在迁移用的项目副本中运行，以便保留当前站点的数据库配置。

```powershell
php xkt-data/migrate-mysql.php "$env:LOCALAPPDATA/Fankatong/campus_card.sqlite3"
```

如果旧数据库在其他位置，把命令中的路径改成实际位置。迁移命令需要 `sqlite3`、`pdo_sqlite` 和 `pdo_mysql`，网站和启动脚本只需要 MySQL 驱动。

## 数据与安全

- `.gitignore` 已排除 `mysql.*.php`、数据库文件、备份、锁文件和日志。
- 演示站点使用独立演示数据库和会话。正式站点请配置自己的管理员密码。
- 数据库和业务代码放在 Web 根目录之外；接口校验登录角色、数据归属和请求来源。

## 版本

最近发布：**v1.3.0**（2026-12-11）

- `v1.3.0`：发布 PHP + MySQL 源码版，包含学生注册与登录、在线客服、隔离演示环境和表单优化。

- `v1.2.0`：提供免小皮便携包和本地 MySQL 启动支持。
- `v1.1.1`：改用 BAT 调用本机 PHP 启动服务。
- `v1.1.0`：新增 Windows x64 单文件本地启动程序。
- `v1.0.1`：更新部署说明，补充免登录申请、学号查进度、查询码看详情，以及 MySQL / `CARD_PUBLIC_ORIGIN` 配置。
- `v1.0.0`：首个公开版本。
