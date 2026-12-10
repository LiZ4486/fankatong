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

- 本地演示：PHP 8.2+、SQLite（`pdo_sqlite`、`mbstring`）。
- 线上部署：Nginx、PHP 8.4、MySQL 8.x（`pdo_mysql`），HTTPS。

## 目录

```text
xkt/        网页、静态资源和 PHP 接口，Web 服务公开目录
xkt-data/  数据库访问逻辑、MySQL/SQLite 建表脚本和迁移工具，放在公开目录之外
```

## Windows 本地启动

从 [v1.2.0 发布页](https://github.com/LiZ4486/fankatong/releases/tag/v1.2.0) 下载 **Fankatong-v1.2.0-Windows-x64.zip**，完整解压到可写目录，再双击 `start.bat`。压缩包包含网站、建表脚本和 PHP 8.4.28；初次运行默认使用 SQLite，可在后台登录框填充演示账号。Windows 10/11 x64 如提示缺少 VCRUNTIME DLL，请安装微软 Visual C++ x64 运行库。

打开 <http://127.0.0.1:8081/> 进入学生端，或打开 <http://127.0.0.1:8081/admin/> 进入后台。关闭命令窗口即可停止服务。SQLite 演示记录保存在 `%LOCALAPPDATA%\Fankatong\campus_card.sqlite3`。

**使用独立 MySQL 服务**（可选，无需小皮）

1. 启动已有的 MySQL 5.7 或 8.x 服务。首次部署时新建专用空库（字符集 utf8mb4），导入 `xkt-data/schema.mysql.sql`。沿用已有饭卡通数据库时跳过导入。
2. 在解压目录创建 `xkt-data/mysql.local.php`，按下方「云端部署」第 2 步填写数据库地址、端口、库名、用户名和密码，给应用账号分配该库的读写权限。
3. 新库首次使用时，在项目目录的 PowerShell 执行下面命令，设置后台账号 `admin` 的初始密码，然后访问一次学生端首页。已有管理员的库可直接双击 BAT。

   ```powershell
   $env:CARD_ADMIN_PASSWORD = [Net.NetworkCredential]::new('', (Read-Host '设置本地后台密码' -AsSecureString)).Password
   try { .\start.bat } finally { Remove-Item Env:CARD_ADMIN_PASSWORD }
   ```

BAT 检测到 MySQL 配置后始终连接该库；连接失败会显示提示。切换配置不会搬迁原 SQLite 记录。直接下载 GitHub 的 Source code 包时，需要自己安装 PHP 8.2+，启用 mbstring 和对应的 PDO 数据库扩展。脚本依次查找随包 PHP、PATH 中的 PHP、本机小皮的 PHP。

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

4. 新建空库时先导入 `xkt-data/schema.mysql.sql` 并配置管理员。若要把已有 SQLite 数据迁到 MySQL：先备份数据库，按 `xkt-data/migrate-mysql.php` 顶部注释准备 `mysql.next.php`，再执行 `php xkt-data/migrate-mysql.php`，脚本完成切换后会生成 `mysql.local.php`。

## 数据与安全

- `.gitignore` 已排除 `mysql.*.php`、数据库文件、备份、锁文件和日志。
- 生产环境关闭演示数据，管理员密码单独设置，不要使用演示密码。
- 数据库和业务代码放在 Web 根目录之外；接口校验登录角色、数据归属和请求来源。

## 版本

当前版本：**v1.2.0**（2026-12-05）

- `v1.2.0`：提供免小皮便携包和本地 MySQL 启动支持。
- `v1.1.1`：改用 BAT 调用本机 PHP 启动服务。
- `v1.1.0`：新增 Windows x64 单文件本地启动程序。
- `v1.0.1`：更新部署说明，补充免登录申请、学号查进度、查询码看详情，以及 MySQL / `CARD_PUBLIC_ORIGIN` 配置。
- `v1.0.0`：首个公开版本。
