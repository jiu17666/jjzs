# 99助手（PHP + MySQL）

多账户登录，**全员共用同一套文本去重库**；管理员可管理用户；密码策略：≥6 位且含字母、数字、符号。

## 环境要求

- **PHP 7.4 及以上**（含 PHP 8.x），扩展：`pdo_mysql`。
- MySQL 5.7+（建议 8.0+），字符集 `utf8mb4`。

## 部署（三步）

1. **整包**放到网站目录（宝塔/小皮里「网站目录」指向能看到 `index.php`、`install.php` 的那一层；子目录部署亦可）。
2. 浏览器打开 **`/install.php`**（子目录则为 `/99助手/install.php`）。页面上会**自动生成**登录、API 等路径；在已配置域名时还可**直接点击**「安装/检测」「登录」链接。
3. 自检全绿后**创建管理员**；`storage` 会尽量自动创建，若权限项失败再按页面提示改权限。PHP ≥ 7.4 并启用 **`pdo_mysql`**。

## MySQL 连接配置（傻瓜式）

首次打开 `install.php`，按页面提示填写 MySQL 主机、端口、数据库名、账号、密码并保存。

程序会自动把配置写入 `config/database.php`，后续无需再改代码或配置环境变量。

**Apache**：`storage/`、`includes/` 已有 `.htaccess` 保护。 **Nginx**：需自行禁止直接访问 `includes`、`storage`（可参考下方示例）。

```nginx
location ^~ /你的子目录/includes/ { deny all; }
location ^~ /你的子目录/storage/  { deny all; }
```

（根目录部署时去掉路径前缀中的 `/你的子目录`。）上线后请**删除或禁止** `install.php`。

**Nginx** 若希望用 **`/子目录/api`**（无 `index.php` 后缀）访问接口，可增加：

```nginx
location = /你的子目录/api {
    rewrite ^ /你的子目录/api/ permanent;
}
location /你的子目录/api/ {
    try_files $uri /你的子目录/api/index.php?$query_string;
}
```

（`dedup.php` 仍可用，兼容旧脚本。）

## 本机一键试跑（已装 PHP 并加入 PATH）

双击 **`启动网站.bat`**，浏览器打开 `http://127.0.0.1:8080/install.php`。

或手动：

```bash
cd /d 本目录
php -S 127.0.0.1:8080 -t .
```

## HTTP API（脚本去重）

独立入口，与网页登录分离；传输时账号密码需做「2 位字母 + 明文 + 2 位字母」包裹。完整参数、示例代码见 **`API.md`**。

## 异步批量导入（网页）

工作台中的文件上传会创建导入任务（`api/import_jobs.php`），不会再同步阻塞页面。

创建任务后，需要在服务器执行 Worker 处理队列：

```bash
php worker_import.php
```

默认是循环常驻模式（无任务时按间隔休眠后继续监听）。可选参数：

```bash
php worker_import.php --sleep=2   # 常驻模式，空队列每 2 秒轮询
php worker_import.php --once      # 只处理 1 个任务后退出（用于计划任务）
```

工作台右侧支持下载“本次可入库结果 TXT”，并提供近 30 天历史结果的下载列表。

## 目录说明

- 根目录：`index.php`、`install.php`、`login.php` 等页面
- `api/`：仅脚可调用的接口（入口 **`api/`**，兼容 `api/dedup.php`）
- `includes/`：引导、数据库、鉴权（勿对外暴露）
- 数据库存储：MySQL（表会自动迁移创建）
- `storage/uploads/`：临时上传

## 安全

- 生产环境务必 **HTTPS**。
- 上传仅允许 `txt/csv/jsonl/ndjson`，临时随机文件名，导入后删除。
