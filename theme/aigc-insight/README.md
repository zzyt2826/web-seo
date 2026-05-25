# AIKELD 内容站使用手册

本文档面向网站运营和内容发布人员，说明主题与插件的安装、后台配置、文章发布、百科维护和标准 HTML 写法。

---

## 1. 系统组成

本系统由两部分组成：

- `aigc-insight-seo` 插件：负责站点配置、SEO/GEO 数据提取、JSON-LD、Sitemap、Robots、后台字段、正文安全过滤和**安全守卫**（隐藏后台路径、阻断敏感入口）。
- `aigc-insight` 主题：负责首页、列表页、文章页、百科页和移动端展示。

使用方式是：AI 或人工生成一段标准 HTML，粘贴到后台正文框；系统保存时使用统一的 `extract()` 方法自动提取标题、描述、摘要、关键词、FAQ、HowTo、引用来源、定义和工具提及信息。文章和百科专题共享同一套提取规则，保证提取结果一致性。

---

## 2. 安装与启用

1. 将 `aigc-insight-seo` 放到 `wp-content/plugins/` 并启用。
2. 将 `aigc-insight` 放到 `wp-content/themes/` 并启用。
3. 进入后台 `AIGC 内容站 -> SEO 设置`，填写站点 URL、发布者名称和发布者 URL。
4. 进入后台 `AIGC 内容站 -> 系统状态`，检查必要分类是否存在；如缺少 `guide` 或 `insight`，使用一键创建。
5. 进入后台 `设置 -> 固定链接`，直接点击保存一次，刷新重写规则。

注意：请先启用插件，再启用主题。

---

## 3. 后台安全入口

插件启用后会自动生成一个 32 位随机密钥作为后台管理入口的访问凭证。

| 入口 | 原始地址 | 启用后效果 |
|------|---------|-----------|
| 后台面板 | `/wp-admin/` | **对外返回 404** |
| 登录页 | `/wp-login.php` | **对外返回 404** |
| AJAX 接口 | `/wp-admin/admin-ajax.php` | **前端改用 `/xhr/` 别名，不暴露真实路径** |
| 新登录入口 | `/tk/{密钥}/` | 唯一可用的管理员登录入口 |
| XML-RPC | `/xmlrpc.php` | **已禁用** |
| REST 用户列表 | `/wp-json/wp/v2/users` | **未登录用户无法访问** |

使用方法：
1. 插件激活后，登录入口密钥会自动生成并存储在 `aigc_admin_key` 选项中。
2. 进入 `AIGC 内容站 -> SEO 设置 -> 安全设置` 查看完整登录地址。
3. 访问 `/tk/{密钥}/` → 自动发放 5 分钟临时 Cookie → 跳转到原生 `wp-login.php` 登录页。
4. 将入口链接保存到书签，后续通过它访问后台。
5. 如需更换密钥，在安全设置中点击"重新生成"即可，旧链接立即失效。

安全机制：
- 所有入口默认对外返回 404，必须先通过 `/tk/{密钥}/` 获得网关 Cookie 才能访问登录页。
- 已登录用户（WordPress auth cookie 有效期内）不受影响，可直接访问后台。
- 登录错误提示统一为"登录信息有误"，防止攻击者通过错误信息判断用户名是否存在。
- 网关 Cookie 5 分钟后自动失效，登录成功后使用 WordPress 原生 auth cookie（14 天有效期）。

---


## 4. 后台 SEO 设置

位置：`AIGC 内容站 -> SEO 设置`

| 配置项 | 用途 | 建议 |
|---|---|---|
| 站点 URL | 用于 canonical、Sitemap、JSON-LD 和站内链接 | 填写正式域名，例如 `https://www.example.com` |
| 发布者名称 | 用于 JSON-LD publisher | 填写品牌或站点名称 |
| 发布者 URL | 用于 JSON-LD publisher.url | 通常填写首页地址 |
| Dofollow 白名单 | 每行一个域名，命中后外链不加 `nofollow` | 只添加明确愿意背书的域名 |
| Robots.txt | 自定义 robots 内容 | 不熟悉时保持为空，使用系统默认规则 |
| Head 自定义代码 | 输出在 `</head>` 前 | 可放统计代码，只给可信管理员使用 |
| Footer 自定义代码 | 输出在 `</body>` 前 | 可放客服或统计脚本，只给可信管理员使用 |

出链规则：站内链接不加 `nofollow`；未命中白名单的外链统一加 `rel="nofollow noopener"`；命中白名单的外链保留 `rel="noopener"`。

---

## 5. 作者信息

位置：`用户 -> 编辑用户`

在用户资料页底部维护作者信息：

| 字段 | 用途 |
|---|---|
| 职称 | 展示作者专业身份，也用于结构化数据 |
| 所属机构 | 展示作者所属组织 |
| 个人主页 URL | 作者主页或机构介绍页 |
| 社交链接 | 每行一个 URL，可填写知乎、GitHub、LinkedIn 等 |

建议每位常用作者至少填写显示名称、职称和个人简介。

---

## 6. 分类与 URL

系统默认使用两个文章分类：

| 分类 slug | 页面 URL | 用途 |
|---|---|---|
| `guide` | `/guide/` | 教程、方法、步骤、操作指南 |
| `insight` | `/insight/` | 趋势、观察、分析、行业内容 |

文章 URL 格式为：

```text
/guide/{post_id}.html
/insight/{post_id}.html
```

发布文章时必须选择有效分类，不要使用“未分类”。

---

## 7. 百科专题管理

位置：`文章 -> 标签`

每个标签就是一个百科专题页，专题 URL 为：

```text
/s/{tag-slug}/
```

例如标签 slug 为 `ai-video`，百科页就是 `/s/ai-video/`。

### 专题字段

| 字段 | 用途 | 建议 |
|---|---|---|
| 图标 | 内置 SVG 图标 | 没有上传图标时作为兜底展示 |
| 上传图标 | 首页和百科页优先展示的图片图标 | 建议正方形 PNG/WebP，64x64 或 96x96 |
| 短描述 | 首页专题卡片说明 | 20-40 字，说明专题价值 |
| 百科类型 | 首页分组和后台筛选 | 从领域、工具、模型、概念中选择 |
| 排序权重 | 首页排序 | 数字越小越靠前 |
| 领域标签 | 发布文章时的专题校验 | 需要作为领域聚合时设为“是” |
| HTML 正文 | 百科页主体内容 | 建议包含定义、主要章节和 `<!-- ARTICLE_LIST -->` |

### 百科类型说明

| 类型 | 适用对象 |
|---|---|
| 领域 | AI 绘画、AI 视频、AI 写作等应用方向 |
| 工具 | 豆包、即梦、通义、可灵等具体产品或平台 |
| 模型 | GPT、Claude、Lora、Stable Diffusion 等模型或模型体系 |
| 概念 | 提示词、工作流、智能体、RAG 等术语和方法 |

---

## 8. 发布文章流程

位置：`文章 -> 写文章`

1. 填写或让系统从 HTML 的 `<h1>` 自动提取文章标题。
2. 选择分类：`guide` 或 `insight`。
3. 勾选至少一个标签，用于关联百科专题。
4. 选择作者。
5. 在 `AIGC 文章内容（HTML正文）` 面板粘贴标准 HTML。
6. 保存草稿或发布。
7. 查看发布前检查卡片，确认标题、描述、摘要、定义、FAQ、HowTo、引用来源等是否提取成功。

如果某些模块不存在，不一定是错误。只有内容确实包含问答、步骤、定义或引用时，才需要输出对应 HTML 模块。

---

## 9. 标准 HTML 模块

以下写法与系统实际提取规则一致。文章和百科专题使用同一套 `extract()` 采集逻辑。

| 模块 | HTML 写法 | 系统提取 | 说明 |
|---|---|---|---|
| 标题 | `<h1>` | headline | 每篇文章或百科建议只有一个 |
| SEO 描述 | `<article data-description="...">` | description | 建议 60-160 字 |
| 摘要 | `<article data-abstract="...">` | abstract | 用于首屏摘要和内容理解 |
| 关键词 | `<article data-keywords="...">` | keywords | 主要用于百科页 |
| 目录 | `<h2 id="xxx">` | TOC | 文章页自动生成目录 |
| 定义 | `<p class="key-definition" data-term="...">` | definitions | 适合解释概念或专题实体 |
| FAQ | `.faq-question` + `.faq-answer` | FAQPage | 问题和答案必须相邻 |
| HowTo | `.howto-section` + `.howto-step` | HowTo | 步骤使用 `li.howto-step` |
| 引用来源 | `.citation-section a` | citations | 外链会自动按白名单处理 nofollow |
| 工具卡 | `.tool-card[data-name][data-url]` | mentions | 仅作为轻量实体引用 |

---

## 10. 文章 HTML 示例

下面示例可直接粘贴到文章 HTML 正文框中：

```html
<article class="article-content" data-description="这是一段 60 到 160 字的文章描述，用于搜索结果摘要和页面结构化信息。" data-abstract="这是一段面向读者的文章摘要，说明本文解决什么问题、适合谁阅读、读完能获得什么。">
  <h1>如何用 AI 工具完成一篇高质量教程</h1>

  <p class="key-definition" data-term="AI 教程">AI 教程是围绕具体任务、步骤和注意事项组织的实用型内容，重点是帮助读者完成操作。</p>

  <h2 id="overview">适用场景</h2>
  <p>当读者需要完成明确任务时，可以使用教程型内容说明准备工作、操作步骤和常见问题。</p>

  <h2 id="steps">操作步骤</h2>
  <section class="howto-section" data-time="20">
    <h2>完成教程内容的步骤</h2>
    <ol>
      <li class="howto-step">
        <strong>确定读者目标</strong>
        <p>先明确读者要完成的任务，以及完成任务前需要具备的材料或账号。</p>
      </li>
      <li class="howto-step">
        <strong>拆分操作流程</strong>
        <p>把完整任务拆成可以执行的步骤，每一步只解决一个具体动作。</p>
      </li>
      <li class="howto-step">
        <strong>补充检查清单</strong>
        <p>在结尾给出容易出错的地方，帮助读者确认结果是否正确。</p>
      </li>
    </ol>
  </section>

  <h2 id="tools">相关工具</h2>
  <div class="tool-card" data-name="示例 AI 工具" data-url="https://example.com/">
    <p>这是一个用于演示工具卡的简短说明。</p>
  </div>

  <h2 id="faq">常见问题</h2>
  <section class="faq-section">
    <div class="faq-question">没有经验也能照着教程操作吗？</div>
    <div class="faq-answer">可以。教程内容应尽量使用清晰步骤，并说明每一步的预期结果。</div>

    <div class="faq-question">是否每篇文章都必须写 FAQ？</div>
    <div class="faq-answer">不是。只有内容中确实存在常见问题时才需要写 FAQ。</div>
  </section>

  <h2 id="sources">引用来源</h2>
  <section class="citation-section">
    <ul>
      <li><a href="https://example.com/source-1">示例来源一</a></li>
      <li><a href="https://example.com/source-2">示例来源二</a></li>
    </ul>
  </section>
</article>
```

### 文章示例说明

- `<article>` 上的 `data-description` 会作为 SEO 描述优先使用。
- `<article>` 上的 `data-abstract` 会作为文章摘要提取。
- `<h2 id="...">` 会进入文章目录；`id` 建议使用英文、数字和短横线。
- `.howto-section` 中的 `data-time="20"` 表示约 20 分钟，系统会转为 `PT20M`。
- `.faq-question` 必须紧跟对应的 `.faq-answer`。
- `.citation-section` 内的链接会被提取为引用来源，同时前台自动处理 `nofollow`。

---

## 11. 百科 HTML 示例

下面示例可直接粘贴到标签的 HTML 正文中。**注意：百科页与文章页使用完全相同的提取规则**，支持 FAQ、HowTo、引用来源、工具卡和关键定义等全部模块：

```html
<article class="topic-content" data-description="AI 视频是使用人工智能模型生成、编辑或增强视频内容的方法和工具集合。" data-keywords="AI视频,视频生成,AI工具">
  <h1>AI 视频</h1>

  <div class="desc">
    <p>AI 视频专题聚合视频生成、视频编辑、数字人和多模态创作相关内容。</p>
  </div>

  <p class="key-definition" data-term="AI 视频">AI 视频是指使用人工智能模型生成、编辑、补帧、配音或增强视频内容的技术与应用方式。</p>

  <h2 id="what-is">什么是 AI 视频</h2>
  <p>AI 视频可以用于短视频创作、广告素材、教学演示、数字人内容和影视预演。</p>

  <h2 id="howto">入门步骤</h2>
  <section class="howto-section" data-time="30">
    <h2>AI 视频创作入门流程</h2>
    <ol>
      <li class="howto-step">
        <strong>选择视频生成工具</strong>
        <p>根据需求选择文生视频、图生视频或数字人工具。</p>
      </li>
      <li class="howto-step">
        <strong>准备提示词或素材</strong>
        <p>编写清晰的视频描述文案，或上传参考图片作为生成依据。</p>
      </li>
      <li class="howto-step">
        <strong>渲染与后期处理</strong>
        <p>等待生成后，使用内置编辑器微调配乐、字幕和转场效果。</p>
      </li>
    </ol>
  </section>

  <h2 id="tools">常见工具</h2>
  <div class="tool-card" data-name="示例视频工具" data-url="https://example.com/video-tool">
    <p>用于演示百科页工具卡的简短介绍。</p>
  </div>

  <h2 id="faq">常见问题</h2>
  <section class="faq-section">
    <div class="faq-question">AI 视频适合哪些人使用？</div>
    <div class="faq-answer">适合内容创作者、设计师、营销人员、教育从业者和需要快速生成视频素材的团队。</div>
  </section>

  <h2 id="sources">引用来源</h2>
  <section class="citation-section">
    <ul>
      <li><a href="https://example.com/video-guide">AI 视频生成权威指南</a></li>
      <li><a href="https://example.com/tool-comparison">视频工具横向评测</a></li>
    </ul>
  </section>

  <h2 id="related">相关文章</h2>
  <!-- ARTICLE_LIST -->
</article>
```

### 百科示例说明

- `<h1>` 会作为百科页名称（`headline`）提取，前台展示时避免重复显示正文里的第一个 `<h1>`。
- `data-description` 会作为百科页 SEO 描述；如果没有填写，系统会尝试读取 `<div class="desc"><p>...</p></div>`。
- `data-keywords` 可填写逗号分隔关键词。
- 百科页与文章页支持同样的结构化模块：`.howto-section` / `.faq-section` / `.citation-section` / `.key-definition` / `.tool-card`，全部由统一的 `extract()` 方法处理。
- `<!-- ARTICLE_LIST -->` 是相关文章占位符，系统自动替换为关联文章列表。
- 百科页建议至少包含一个 `.key-definition[data-term]`，帮助明确专题实体。

---

## 12. 发布前检查清单

### 文章

1. 是否只有一个 `<h1>`。
2. 是否填写 `data-description`。
3. 是否填写 `data-abstract`。
4. 主要章节的 `<h2>` 是否有稳定 `id`。
5. 是否选择 `guide` 或 `insight` 分类。
6. 是否关联至少一个标签专题。
7. 有定义时是否使用 `.key-definition[data-term]`。
8. 有步骤时是否使用 `.howto-section` 和 `.howto-step`。
9. 有问答时 `.faq-question` 和 `.faq-answer` 是否一一对应。
10. 有引用时是否放在 `.citation-section` 中。

### 百科

1. 是否选择百科类型。
2. 是否填写短描述。
3. 是否上传图标或选择内置图标。
4. 是否填写 HTML 正文。
5. 是否包含清晰定义。
6. 是否保留 `<!-- ARTICLE_LIST -->`。
7. 是否有关联文章。

---

## 13. 外链与引用规则

- AI 生成的引用来源可以直接写普通 `<a href="...">来源名称</a>`。
- 不需要让 AI 手动写 `rel`。
- 系统会自动识别站内链接和外链。
- 站内链接不会加 `nofollow`。
- 不在白名单中的外链会自动加 `rel="nofollow noopener"`。
- 在白名单中的外链会保留 `rel="noopener"`。
- 需要放开的域名，请添加到 `Dofollow 白名单`，每行一个域名，例如 `example.com`。

---

## 14. 常见问题

### 为什么保存后有些 JSON-LD 没有出现？

系统只会在 HTML 中存在对应模块时输出，例如只有写了 FAQ 问答才会输出 FAQPage，只有写了 HowTo 步骤才会输出 HowTo。

### 每篇文章都必须写 FAQ 和 HowTo 吗？

不需要。只有内容确实包含问答或步骤时才写，避免为了结构化数据而堆砌无意义模块。

### 可以让 AI 自己写 `rel="nofollow"` 吗？

不建议。AI 只需要写正常链接，系统会统一处理外链规则。

### 图片图标建议什么格式？

百科图标建议使用正方形 PNG 或 WebP，尺寸 64x64 或 96x96。SVG 是否可上传取决于 WordPress 媒体库配置。

### 修改分类或 URL 后需要做什么？

进入 `设置 -> 固定链接`，点击保存一次，刷新重写规则。

---

## 15. 整站搬迁指南

以下流程将原站的全部数据、主题插件配置和运行环境完整迁移到新站，避免逐个手工重建。

### 15.1 原站导出

**数据库导出**

在宝塔面板中：`数据库 → 对应数据库 → 备份 → 下载 SQL 文件`。或在 SSH 中执行：

```bash
mysqldump -u root -p 数据库名 > /tmp/site_backup.sql
```

**站点文件导出**

```bash
# 打包整站（含主题、插件、上传附件）
cd /www/wwwroot
tar -czf /tmp/site_files.tar.gz 原站目录名/
```

打包后下载到本地备用：
```bash
# 如果新旧站在同一台服务器，直接复制
cp -a /www/wwwroot/原站目录 /www/wwwroot/新站目录
# 跨服务器传输
scp /tmp/site_files.tar.gz root@新站IP:/tmp/
```

### 15.2 新站基础环境

在宝塔面板上完成：

1. **添加站点**：`网站 → 添加站点`，填写新域名，创建 FTP 和数据库（数据库名/用户名/密码可与原站相同，方便导入）。
2. **安装 PHP**：与原站相同版本（示例中使用 PHP 8.1）。`软件商店 → PHP 8.1 → 安装`。
3. **PHP 扩展**：确保与原站一致，至少需要 `fileinfo`、`opcache`、`redis`（如果原站使用）。
4. **伪静态规则**：`网站 → 新站点 → 伪静态`，粘贴原站的伪静态内容：
   ```nginx
   location /
   {
       try_files $uri $uri/ /index.php?$args;
   }
   rewrite /wp-admin$ $scheme://$host$uri/ permanent;
   ```

### 15.3 导入数据与文件

**导入数据库**

```bash
# 先清空新数据库（全新安装会自动建表，无需此步）
mysql -u root -p 新数据库名 < /tmp/site_backup.sql
```

**导入站点文件**

如果是打包传输的：
```bash
tar -xzf /tmp/site_files.tar.gz -C /www/wwwroot/
```

**修改文件权限**（宝塔默认 www 用户）：
```bash
chown -R www:www /www/wwwroot/新站目录/
chmod -R 755 /www/wwwroot/新站目录/
```

### 15.4 修改数据库中的域名与路径

这一步至关重要——WordPress 将域名硬编码在数据库中，不替换会导致页面跳转到旧站。

**方法一：用 SQL 批量替换（推荐）**

登录 phpMyAdmin 或 MySQL 命令行，执行以下语句（将 `old-domain` 和 `new-domain` 替换为实际域名）：

```sql
UPDATE wp_options SET option_value = REPLACE(option_value, 'http://旧IP或域名', 'https://新域名') WHERE option_name IN ('siteurl', 'home');
UPDATE wp_options SET option_value = REPLACE(option_value, 'aikeld.com', '新域名') WHERE option_value LIKE '%aikeld.com%';
UPDATE wp_posts SET post_content = REPLACE(post_content, 'http://旧IP', 'https://新域名');
UPDATE wp_posts SET guid = REPLACE(guid, 'http://旧IP', 'https://新域名');
UPDATE wp_postmeta SET meta_value = REPLACE(meta_value, 'http://旧IP', 'https://新域名') WHERE meta_value LIKE '%http://旧IP%';
UPDATE wp_termmeta SET meta_value = REPLACE(meta_value, 'http://旧IP', 'https://新域名') WHERE meta_value LIKE '%http://旧IP%';
```

**方法二：使用 Better Search Replace 插件（适合无 MySQL 权限的情况）**

在新站后台安装并激活 [Better Search Replace](https://wordpress.org/plugins/better-search-replace/)，用它搜索 `旧IP/域名` 替换为 `新域名`。注意勾选 "Dry Run" 先预览无误后再执行。

### 15.5 新站配置调整

登录 WordPress 后台后：

1. `AIGC 内容站 → SEO 设置`：将 **站点 URL** 改为新域名（例如 `https://www.newdomain.com`）。
2. `设置 → 固定链接`：点击保存一次，刷新 rewrite 规则。
3. 检查 `AIGC 内容站 → 系统状态`，确认分类、Sitemap 等正常。
4. 检查 `SEO 设置 → 安全设置`，记录新的后台入口链接（基于新域名生成）。

### 15.6 补充配置

**Dofollow 白名单**

如果新域名不同，需要在 `SEO 设置 → Dofollow 白名单` 中添加新域名（不加白名单的话，站内链接会被加上 nofollow）。

**Nginx 扩展配置**

原站 `/www/server/panel/vhost/nginx/extension/` 下的站点目录中如果有自定义 `.conf`（如日志统计 `site_total.conf`），需要同步复制到新站的对应目录。

**SSL 证书**

宝塔面板中：`网站 → 新站点 → SSL → Let's Encrypt` 一键申请。证书生效后，确保 SEO 设置中的站点 URL 改为 `https://` 开头。

### 15.7 验证清单

搬迁完成后逐项检查：

- [ ] 首页能正常打开
- [ ] 文章页能正常打开，面包屑和目录正确
- [ ] 百科页能正常打开，定义和文章列表正确
- [ ] 所有 URL 跳转到新域名，无残留旧域名链接
- [ ] JSON-LD 结构化数据中 `url` 和 `@id` 全部指向新域名
- [ ] Sitemap 中 URL 为新域名
- [ ] 通过 `/tk/{密钥}/` 能正常打开登录页
- [ ] 后台文章编辑页 meta box 正常显示
- [ ] robots.txt 内容正确
- [ ] 站内搜索和分类列表页正常

