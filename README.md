# TxtHarbor · 文本港湾

轻量 PHP 留言本，兼容 162100 的 GBK 留言和字节索引。新版用 UTF-8 保存正文，保留空格、换行和特殊字符。无需独立数据库服务。

- 访客可以发布、复制、分享留言，设置访问密码和有效期。自定义时间按北京时间计算。到期后停止公开展示，管理员仍可编辑。
- 列表支持置顶、排序、分页、长文折叠和深浅主题。详情页可查看完整正文和 Markdown 原文。
- 支持常用 Markdown、表格和列对齐。原始 HTML 会转义。外部 HTTPS 图片需点击才加载，图片源站可见访问请求。
- 管理员在 `admin.php` 登录，在 `index.php?admin_run=1` 审核、回复、调整分类或删除留言。编辑与置顶保留原分享地址。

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
