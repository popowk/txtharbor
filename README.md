# TxtHarbor · 文本港湾

轻量 PHP 留言本，兼容 162100 的 GBK 留言和字节索引。新版用 UTF-8 保存正文，保留空格、换行和特殊字符。无需独立数据库服务。

- 访客可以发布、复制、分享留言，设置访问密码和有效期。自定义时间按北京时间计算。到期后停止公开展示，管理员仍可编辑。
- 列表支持置顶、排序、分页、长文折叠和深浅主题。详情页可查看完整正文和 Markdown 原文。
- 支持常用 Markdown、表格和列对齐。原始 HTML 会转义。外部 HTTPS 图片需点击才加载，图片源站可见访问请求。
- 管理员在 `admin.php` 登录，在 `index.php?admin_run=1` 审核、回复、调整分类或删除留言。编辑与置顶保留原分享地址。

## 云端图片（v1.6）

在「站点设置 → 图片存储」选择服务，先选「仅管理员」，填写参数，点击「测试并保存」。测试会写入一张 4 × 4 的私有图片，读回后删除。测试失败保留原配置。上传默认关闭。遇到会话失效请保留当前页，在新标签页登录后回到当前页重试。v1.6.2 起，图片设置使用 JSON 请求。反向代理应保留请求正文、Content-Type、X-TxtHarbor 和登录 Cookie，禁用后台缓存。图片上传仍使用文件表单。站点需使用 HTTPS，PHP 需启用 cURL、GD 和 WebP。自 v1.6.3 起，R2 和七牛的 S3 请求由 PHP 使用 hash_hmac 生成 SigV4 签名，普通 PHP cURL 即可发送。请保持服务器时间同步。图片经 PHP 临时接收、解码、缩放并重新编码。站点不保留本地图片副本，查看时由 PHP 转发，仍消耗服务器带宽。

| 服务 | 后台参数 | 注意事项 |
|---|---|---|
| Cloudflare R2 | 账户 ID、私有桶名、R2 Access Key ID、Secret Access Key | 使用标准全球端点、对象读写权限，关闭公开域名 |
| ImageKit | ImageKit ID、Private Key | 使用默认 ik.imagekit.io 端点，密钥需支持上传、签名和删除 |
| 七牛云 | 区域、私有空间名、Access Key、Secret Key | 使用区域对应的 S3 接口，外网读取可能计费 |

- 从 [R2 概览](https://dash.cloudflare.com/?to=/:account/r2/overview) 打开「账户详细信息 → API 令牌 → 管理」，为标准存储的私有桶创建仅限该桶的「对象读和写」令牌。默认桶名 txtharbor，需先在 Cloudflare 建立。粘贴含字段名的整段 S3 凭据时，浏览器识别密钥对并从标准端点提取账户 ID。也可以展开手填。普通 API Token 和语音识别密钥不能在此使用。
- 请使用独立私有空间和最小权限密钥。密钥与图片索引保存在受 PHP 退出语句保护的 data/cloud_photos.php，禁止通过 Web 直接访问 data/，勿将此文件或备份提交至仓库。密钥输入留空保留原值。
- 选择、拖入或粘贴 JPG、PNG、静态 WebP，支持多张和纯图正文。每张最多 1600 万像素，单边最多 10000 px，同时受 PHP 内存、upload_max_filesize 和 post_max_size 限制。v1.6.4 起，新上传的原文件存入同一私有云空间，同时生成长边 2048 px 以内的大图和 400 px 以内的缩略图。Markdown 中的 th: 标识仅在原留言有效。外部 HTTPS 图片仍需主动点击加载。
- 在列表或详情中点开图片，点击「下载原图」保存原始字节，保留原格式、分辨率及可能包含拍摄地点的 EXIF 等元数据。下载使用系统生成的文件名，不保留上传者的本地文件名。旧照片只能「下载大图」。下载时重新校验留言权限，受密码、审核、到期和云端读取用量限制。
- 删除留言或在编辑时去掉图片引用会停止展示并排入清理队列。待审、过期及密码保护的图片沿用原留言权限。过期留言仍可由管理员编辑，图片保留。未发布的图片默认保留 24 小时。删除后自动分批请求云端删除原图与两种预览图，失败 10 分钟后允许重试。PHP-FPM 访问列表或发布页、非 FPM 进入管理列表、打开设置页均可继续清理。低访问量站点建议定时执行 php inc/entries.php clean-photos，每次最多处理 50 张。
- 上传按北京时间分日，每个 IP 的限额跨平台共享。容量包含原图、大图、缩略图、暂存、预留和待删除文件。R2 标准存储与七牛各限 9000 MB，ImageKit 限 2700 MB。旧设置自动收紧，超限不会主动删除现有图片。
- 用量记录在 data/cloud_meter.php，备份时一并保留。从升级起按最近 32 个 UTC 日期预扣，含失败、测试及迁移。R2 写入 90 万次，读取 900 万次，达到相应上限暂停操作，删除不受影响。ImageKit 按原文件大小估算流量，限 18 GB。旧文件缺少单独大小时按 12 MiB 预扣。
- 七牛使用直连 S3，免费 CDN 回源额度不适用于此访问方式。未设置已确认的直连额度时暂停上传与读取，包括旧图。仅在确认有适用流量额度后填写，最高 9000 MB。读取 90 万次，写入和删除共 9 万次，累计 4.5 万次后暂停写入。受限的删除保留在队列。
- 上限仅约束本站可计量的操作。升级前用量、同账户其他应用、云端版本保留和服务商额外计费项均须另查。请勿启用低频存储、自动转低频或付费附加项。参阅 [R2 计费](https://developers.cloudflare.com/r2/pricing/)、[ImageKit 计费](https://imagekit.io/pricing/) 和 [七牛免费额度](https://developer.qiniu.com/account/0-freequota)。
- 切换存储时保留原密钥。需要搬迁时先备份 data/ 与云端对象，保存新服务，打开「清理与迁移」，从旧服务逐张迁移。目标文件回读通过后才切换索引，旧副本排队清理。关闭页面后可再次启动，已迁移的图片会跳过。迁移会产生云端读写及流量。
- 为兼容 v1.5 在线更新器，构建时将 inc/photos.php 和 inc/cloud.php 合入更新包的 inc/entries.php。使用源码安装时保留两个独立模块。测试替身仅在隔离副本中使用，不随更新包发布。

## 已有站点升级

1. 暂停写入，完整备份站点，尤其是 `config.php`、整个 `data/`、`__temp__/`、自定义 `inc/badword.php` 和站点图片。
2. 在 `update.php` 检查版本。在线安装需要 ZipArchive、HTTPS 出站访问、代码目录写权限和 GitHub 提供的 SHA-256 摘要。可选直连、[国内代理](https://git.wksite.cn/popowk/txtharbor)或自动切换。
3. 手动升级可从 [Releases](https://github.com/popowk/txtharbor/releases) 下载 `txtharbor-update.zip`，把包内 `txt/` 的文件覆盖至对应位置。保留站点私有文件，不要清空目录。更新包中唯一的数据目录文件为访问保护规则 `data/.htaccess`，有自定义规则时先核对。
4. 在更新中心核对组件版本，刷新旧管理页面，验证留言、密码访问和分享链接。在线更新备份只含被替换的代码，保存在服务器临时目录。

## 新安装

使用受维护的 PHP 8.x，启用 Session 和 iconv。将源码放入网站目录，复制 `config.example.php` 为 `config.php`。在本地运行 `php tools/hash_password.php`，将输出的摘要写入 `$web['password']`。示例配置没有可用的默认密码。

仅在空站点初始化。以下命令跳过已存在的文件。

```sh
mkdir -p data __temp__
test -e data/file.php || printf '<?php die(); ?>' > data/file.php
touch data/index.txt data/space.txt
```

让 PHP 进程可写入 `data/` 和 `__temp__/`。在网页中保存站点设置还需写入 `config.php`。登录前先配置 HTTPS，禁止直接访问私有目录。Apache 需允许相应的 .htaccess 规则。Nginx 在根目录部署时可使用以下规则，子目录部署请调整路径。

```nginx
location ^~ /data/ { deny all; }
location ^~ /__temp__/ { deny all; }
location ^~ /tests/ { deny all; }
location ^~ /tools/ { deny all; }
```

## 数据与隐私

| 文件 | 用途 |
| --- | --- |
| `data/file.php` | 原始标题、正文和旧版回复 |
| `data/index.txt` | 每条留言的字节位置和长度 |
| `data/space.txt` | 可复用的空闲位置 |
| `data/entry_meta.php`、`data/entry_meta_guard.php` | 编辑内容、回复、置顶、有效期、密码摘要和保护标记 |
| `config.php` | 私有站点设置和管理员密码摘要 |

恢复时使用同一份备份中的完整数据目录。单独转码或手改 `file.php` 会导致字节索引错位。删除留言会移除索引，旧内容可能留在空闲空间和历史备份中。

带 `#key=` 的分享链接含访问密码，只发给获准查看的人。请勿提交私有配置、真实数据、Cookie、日志或临时文件。反向代理需正确传递真实访客地址，避免所有用户共享每日额度。公开部署前请阅读 [安全说明](SECURITY.md)。

## 开发与打包

```sh
set -e
for test in tests/*_regression.php; do php "$test"; done
node tests/ui_regression.js
python3 tools/build_release.py
```

更新包输出到 `dist/txtharbor-update.zip`。新增运行文件时，同步核对打包脚本和在线安装白名单。发布前同步修改 `VERSION` 与所有 `TxtHarbor-build` 标记。主分支发布工作流按版本号创建 Release，已有版本不会被覆盖。

## 版权

本项目基于 162100.com 的 162100 留言本改造，保留原作者声明。仅供代码爱好者学习交流，禁止用于商业目的。
