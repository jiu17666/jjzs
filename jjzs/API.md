# 99助手 HTTP API 说明

面向脚本/自动化：**去重**（与网页工作台同一套 `Dedup` 逻辑与文本库）。网页登录 `login.php` 仍为**明文**账号密码；**仅本 API** 使用下面的传输混淆。

## 入口 URL

部署在站点子目录时，前缀与网页相同（即 `BASE_URL`）。**推荐**使用目录入口（无文件名）：

```text
{BASE_URL}/api/
```

示例：

- 站点根目录：`https://example.com/api/`
- 子目录（如 `jjzs`）：`https://example.com/jjzs/api/`

无尾部斜杠的 `{BASE_URL}/api` 需在 **Nginx** 做跳转或 `try_files` 到 `api/index.php`（见 README）；**Apache** 在 `api/.htaccess` 已设 `DirectoryIndex index.php`。

兼容旧脚本：`{BASE_URL}/api/dedup.php` 仍可用。

**方法：** 仅 `POST`。

---

## 账号与密码（传输混淆）

每个字段格式：

```text
[2 位随机英文字母 a–z 或 A–Z] + 明文 + [2 位随机英文字母]
```

- 明文即你在网页登录时使用的**真实**用户名或密码（UTF-8 亦可）。
- 服务端会去掉前后各 2 位，且要求这 4 位**必须是英文大小写字母**；总长度须 **≥ 5**。
- **每次请求**前缀、后缀可重新随机，无需固定。

### Python 示例（生成传输用字段）

```python
import random
import string

def wrap_credential(plain: str) -> str:
    letters = string.ascii_letters  # a-zA-Z
    pre = "".join(random.choice(letters) for _ in range(2))
    suf = "".join(random.choice(letters) for _ in range(2))
    return pre + plain + suf

username_on_wire = wrap_credential("我的用户名")
password_on_wire = wrap_credential("MyP@ssw0rd!")
```

---

## 请求参数（`multipart/form-data` 或 `application/x-www-form-urlencoded`）

| 字段 | 必填 | 说明 |
|------|------|------|
| `username` | 是 | 混淆后的用户名 |
| `password` | 是 | 混淆后的密码 |
| `batch` | 与 `file` 二选一 | 原始多行文本（按行拆分去重） |
| `file` | 与 `batch` 二选一 | 上传文件（通常 `.txt`），内容与 `batch` 等价，**优先于** `batch` |
| `auto_append` | 否 | `1` 表示将去重后的行**写入库**（`INSERT IGNORE`）；`0` 或不传表示仅预览 |
| `format` | 否 | `plain`（默认）：响应体为去重后的行，每行一条，`text/plain`；`json`：见下文 |

---

## 成功响应

### `format=plain`（默认）

- **HTTP 200**
- **Header：** `Content-Type: text/plain; charset=UTF-8`
- **Body：** 去重后可入库的行，用换行符 `\n` 连接（与网页「可入库」列表一致）。若无行则为空 body。

### `format=json`

- **HTTP 200**
- **Header：** `Content-Type: application/json; charset=UTF-8`
- **Body 示例：**

```json
{
  "ok": true,
  "lines": ["第一行", "第二行"],
  "input_nonempty": 10,
  "existed": 2,
  "batch_dup": 1,
  "new_count": 5,
  "auto_append": true,
  "inserted_rows": 5
}
```

| 字段 | 含义 |
|------|------|
| `lines` | 去重后的行列表 |
| `input_nonempty` | 非空输入行数 |
| `existed` | 与库重复而丢弃的行数 |
| `batch_dup` | 本批内部重复而丢弃的行数 |
| `new_count` | `lines` 长度（可入库条数） |
| `auto_append` | 是否请求了入库 |
| `inserted_rows` | 实际新增入库条数（因唯一约束，可能 ≤ `new_count`） |

---

## 错误响应

| HTTP | 说明 |
|------|------|
| 400 | 混淆格式不对、未提供正文、上传失败等 |
| 401 | 账号或密码错误（已剥离混淆后校验） |
| 405 | 非 POST |
| 503 | 尚未安装（无用户） |

- **`format=json`：** body 为 `{"ok":false,"error":"代码","message":"说明"}`。
- **`format=plain`：** body 为纯文本说明。

`format` 可放在 **Query**（如 `?format=json`）或 POST 字段中，便于失败时仍返回 JSON。

---

## 活动日志（网页可见）

每次成功处理都会在 **`activity_logs`** 中记一条，与网页去重共用 **`action = dedup`**，工作台右侧「去重日志」会显示。消息前缀为 **`[API]`**，并包含与网页类似的统计文案及账号名（**库内真实用户名**，不是混淆串）。

---

## curl 示例

子目录部署时把 URL 换成你的实际地址。

**仅预览（不入库），明文响应：**

```bash
# 假设真实用户名为 admin，密码为 Secret1!，先本地生成混淆串再填入：
# 此处仅示意，请用脚本生成 zxadminab、pqSecret1!yz 这类形式

curl -sS -X POST "https://example.com/jjzs/api/" \
  -F "username=zxadminab" \
  -F "password=pqSecret1!yz" \
  -F "batch=hello
hello
world"
```

**入库 + JSON：**

```bash
curl -sS -X POST "https://example.com/jjzs/api/?format=json" \
  -F "username=zxadminab" \
  -F "password=pqSecret1!yz" \
  -F "auto_append=1" \
  -F "batch=line1
line2"
```

**上传文件：**

```bash
curl -sS -X POST "https://example.com/jjzs/api/" \
  -F "username=zxadminab" \
  -F "password=pqSecret1!yz" \
  -F "auto_append=0" \
  -F "file=@./data.txt"
```

---

## 安全提示

- 密码随请求传输，生产环境仍建议 **HTTPS** 与强密码。
- 混淆仅降低「明文口令在抓包里一眼被认出」的风险，**不能替代 HTTPS 或令牌机制**。
- 大文件请留意 PHP 的 `upload_max_filesize`、`post_max_size` 配置。
