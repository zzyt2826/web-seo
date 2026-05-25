<?php
class AIGC_Content_Meta {
    private $plugin;

    public static function get_topic_type_options() {
        return [
            'domain'  => '领域',
            'tool'    => '工具',
            'model'   => '模型',
            'concept' => '概念',
        ];
    }

    public static function get_topic_type_label($type) {
        $options = self::get_topic_type_options();
        return $options[$type] ?? $options['concept'];
    }

    public function __construct($plugin) {
        $this->plugin = $plugin;
        add_action('add_meta_boxes', [$this, 'add_meta_boxes']);
        add_action('save_post', [$this, 'save_post'], 10, 2);
        add_action('post_tag_add_form_fields', [$this, 'add_tag_fields']);
        add_action('post_tag_edit_form_fields', [$this, 'edit_tag_fields']);
        add_action('edited_post_tag', [$this, 'save_tag_fields']);
        add_action('created_post_tag', [$this, 'save_tag_fields']);

        // 禁用WordPress默认编辑器（Gutenberg和Classic）
        // 所有内容通过AIGC HTML正文 meta box 管理
        add_action('init', [$this, 'disable_default_editor']);
        add_filter('use_block_editor_for_post_type', [$this, 'disable_gutenberg'], 10, 2);
        add_action('admin_enqueue_scripts', [$this, 'meta_box_styles']);

        // Tag使用checkbox列表（替代默认的搜索输入框）
        add_action('init', [$this, 'override_tag_metabox']);

        // 发布时强制校验分类和Tag
        add_filter('wp_insert_post_data', [$this, 'validate_publish'], 10, 2);
        add_action('admin_notices', [$this, 'show_publish_errors']);
        add_action('admin_notices', [$this, 'show_extract_warnings']);

        // Tag admin page: hide unnecessary fields.
        add_action('admin_head', [$this, 'hide_tag_unnecessary_fields']);
        add_filter('manage_edit-post_tag_columns', [$this, 'add_topic_type_column']);
        add_filter('manage_post_tag_custom_column', [$this, 'render_topic_type_column'], 10, 3);
        add_action('admin_footer-edit-tags.php', [$this, 'render_topic_type_filter']);
        add_action('pre_get_terms', [$this, 'filter_topics_by_type']);
    }

    /**
     * 禁用文章的默认编辑器（Classic Editor）
     * 内容完全通过AIGC HTML正文 meta box 管理
     */
    public function disable_default_editor() {
        remove_post_type_support('post', 'editor');
    }

    /**
     * 禁用文章的Gutenberg块编辑器
     */
    public function disable_gutenberg($use_block_editor, $post_type) {
        if ($post_type === 'post') {
            return false;
        }
        return $use_block_editor;
    }

    /**
     * 将Tag的meta box从搜索输入框改为checkbox列表（类似分类选择）
     */
    public function override_tag_metabox() {
        // 修改post_tag的注册参数，使用category风格的checkbox UI
        global $wp_taxonomies;
        if (isset($wp_taxonomies['post_tag'])) {
            $wp_taxonomies['post_tag']->meta_box_cb = 'post_categories_meta_box';
            $wp_taxonomies['post_tag']->hierarchical = true;
        }
    }

    /**
     * Validate required category and tag before publishing.
     */
    public function validate_publish($data, $postarr) {
        if ($data['post_type'] !== 'post') return $data;
        if ($data['post_status'] !== 'publish') return $data;
        // 跳过自动保存和REST API批量操作
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return $data;

        $errors = [];

        // 检查分类
        $cats = isset($postarr['post_category']) ? array_filter($postarr['post_category']) : [];
        $default_cat = (int) get_option('default_category');
        $valid_cats = array_filter($cats, function($c) use ($default_cat) {
            return (int) $c !== $default_cat;
        });
        if (empty($valid_cats)) {
            $errors[] = 'category';
        }

        // 检查Tag
        // checkbox列表模式下，tag可能通过 tax_input[post_tag] 或 post_tags 传递
        $tags = [];
        if (isset($postarr['tax_input']['post_tag'])) {
            $tags = array_filter(array_map('intval', (array) $postarr['tax_input']['post_tag']));
        }
        if (empty($tags) && !empty($postarr['tags_input'])) {
            $tags = array_filter(array_map('trim', explode(',', $postarr['tags_input'])));
        }
        // 也检查文章已关联的tag（编辑已有文章时）
        if (empty($tags) && !empty($postarr['ID'])) {
            $existing_tags = wp_get_post_tags($postarr['ID'], ['fields' => 'ids']);
            if (!empty($existing_tags)) $tags = $existing_tags;
        }
        if (empty($tags)) {
            $errors[] = 'tag';
        }

        if (!empty($errors)) {
            // 降回草稿
            $data['post_status'] = 'draft';
            // 存储错误信息到 transient
            $post_id = isset($postarr['ID']) ? $postarr['ID'] : 0;
            set_transient('aigc_publish_error_' . get_current_user_id(), $errors, 30);
        }

        return $data;
    }

    public function show_publish_errors() {
        $errors = get_transient('aigc_publish_error_' . get_current_user_id());
        if (!$errors) return;
        delete_transient('aigc_publish_error_' . get_current_user_id());

        $msgs = [];
        if (in_array('category', $errors)) {
            $msgs[] = '请选择有效的文章分类，不要使用"未分类"。';
        }
        if (in_array('tag', $errors)) {
            $msgs[] = '请至少选择一个专题标签。';
        }
        echo '<div class="notice notice-error"><p><strong>发布被阻止：</strong>' . esc_html(implode(' ', $msgs)) . '</p></div>';
    }

    public function show_extract_warnings() {
        $warnings = get_transient('aigc_extract_warning_' . get_current_user_id());
        if (!$warnings) return;
        delete_transient('aigc_extract_warning_' . get_current_user_id());
        echo '<div class="notice notice-warning"><p><strong>HTML 提取警告</strong></p><ul class="aigc-warning-list">';
        foreach ($warnings as $w) {
            echo '<li>' . esc_html($w) . '</li>';
        }
        echo '</ul></div>';
    }

    /**
     * Tag管理页面隐藏无关字段（WordPress默认的"描述"字段）
     */
    public function hide_tag_unnecessary_fields() {
        $screen = get_current_screen();
        if (!$screen) return;
        if ($screen->taxonomy === 'post_tag') {
            echo '<style>
                .term-description-wrap { display: none !important; }
            </style>';
        }
    }

    public function add_topic_type_column($columns) {
        $new_columns = [];
        foreach ($columns as $key => $label) {
            $new_columns[$key] = $label;
        }
        $new_columns['aigc_topic_type'] = '百科类型';
        return $new_columns;
    }

    public function render_topic_type_column($content, $column_name, $term_id) {
        if ($column_name !== 'aigc_topic_type') return $content;
        $type = get_term_meta($term_id, '_aigc_topic_type', true) ?: 'concept';
        return esc_html(self::get_topic_type_label($type));
    }

    public function render_topic_type_filter() {
    }

    public function filter_topics_by_type($query) {
        if (!is_admin()) return;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->taxonomy !== 'post_tag') return;
        $type = sanitize_key($_GET['aigc_topic_type'] ?? '');
        if (!$type || !array_key_exists($type, self::get_topic_type_options())) return;
        $meta_query = (array) $query->query_vars['meta_query'];
        $meta_query[] = ['key' => '_aigc_topic_type', 'value' => $type];
        $query->query_vars['meta_query'] = $meta_query;
    }

    private function render_topic_image_field($term_id) {
        $icon_id = $term_id ? absint(get_term_meta($term_id, '_aigc_topic_icon_id', true)) : 0;
        $image = $icon_id ? wp_get_attachment_image($icon_id, 'thumbnail', false, ['class' => 'aigc-topic-icon-preview-img']) : '';
        ?>
        <div class="aigc-topic-icon-upload">
            <input type="hidden" name="aigc_topic_icon_id" class="aigc-topic-icon-id" value="<?php echo esc_attr($icon_id); ?>">
            <div class="aigc-topic-icon-preview"><?php echo $image ?: '<span>未上传</span>'; ?></div>
            <button type="button" class="button aigc-topic-icon-upload-btn">选择图片</button>
            <button type="button" class="button aigc-topic-icon-remove-btn" <?php echo $image ? '' : 'style="display:none"'; ?>>移除图片</button>
        </div>
        <?php
    }

    /**
     * 添加meta box样式
     */
    public function meta_box_styles() {
        $screen = get_current_screen();
        if (!$screen) return;
        $is_aigc_admin = ($screen->post_type === 'post' && $screen->base === 'post') || $screen->taxonomy === 'post_tag' || strpos($screen->id, 'aigc-seo') !== false;
        if (!$is_aigc_admin) return;
        wp_enqueue_style('aigc-seo-admin', plugins_url('../assets/css/admin.css', __FILE__), [], AIGC_SEO_VERSION);
        wp_enqueue_media();
        wp_enqueue_script('aigc-seo-admin', plugins_url('../assets/js/admin.js', __FILE__), [], AIGC_SEO_VERSION, true);
        $topic_types = [];
        foreach (self::get_topic_type_options() as $value => $label) {
            $topic_types[] = ['value' => $value, 'label' => $label];
        }
        wp_localize_script('aigc-seo-admin', 'aigcAdmin', [
            'iconPreviewNonce' => wp_create_nonce('aigc_icon_preview'),
            'topicTypes' => $topic_types,
            'currentTopicType' => sanitize_key($_GET['aigc_topic_type'] ?? ''),
        ]);
    }

    public function add_meta_boxes() {
        add_meta_box('aigc_article_meta', 'AIGC 文章内容（HTML正文）', [$this, 'render_meta_box'], 'post', 'normal', 'high');
    }

    public function render_meta_box($post) {
        wp_nonce_field('aigc_save_meta', 'aigc_meta_nonce');
        $html = get_post_meta($post->ID, '_aigc_html_content', true);
        $extracted_json = get_post_meta($post->ID, '_aigc_extracted', true);
        $extracted = $extracted_json ? json_decode($extracted_json, true) : [];
        $categories = get_the_category($post->ID);
        $topics = wp_get_post_tags($post->ID);
        $canonical = $this->plugin->get_article_url($post->ID);
        $howto_steps = !empty($extracted['howto']['step']) ? count($extracted['howto']['step']) : 0;
        $faq_count = !empty($extracted['faq']['mainEntity']) ? count($extracted['faq']['mainEntity']) : 0;
        $citation_count = !empty($extracted['citations']) ? count($extracted['citations']) : 0;
        $definition_count = !empty($extracted['definitions']) ? count($extracted['definitions']) : 0;
        $mention_count = !empty($extracted['mentions']) ? count($extracted['mentions']) : 0;
        $authors = AIGC_Author_Fields::get_all();
        $selected_author_id = get_post_meta($post->ID, '_aigc_author_id', true);
        $checks = [
            ['label' => '标题 h1', 'ok' => !empty($extracted['headline']), 'value' => !empty($extracted['headline']) ? '已提取' : '缺失'],
            ['label' => 'SEO 描述', 'ok' => !empty($extracted['description']), 'value' => !empty($extracted['description']) ? '已提取' : '缺失'],
            ['label' => '摘要', 'ok' => !empty($extracted['abstract']), 'value' => !empty($extracted['abstract']) ? '已提取' : '建议填写'],
            ['label' => '作者信息', 'ok' => !empty($selected_author_id), 'value' => !empty($selected_author_id) ? '已选择' : '未选择'],
            ['label' => '分类', 'ok' => !empty($categories), 'value' => $categories ? implode(', ', wp_list_pluck($categories, 'name')) : '未选择'],
            ['label' => '专题标签', 'ok' => !empty($topics), 'value' => $topics ? count($topics) . ' 个已选' : '未选择'],
            ['label' => '核心定义', 'ok' => $definition_count > 0, 'value' => $definition_count . ' 条'],
            ['label' => 'FAQ 问答', 'ok' => $faq_count > 0, 'value' => $faq_count . ' 条'],
            ['label' => 'HowTo 步骤', 'ok' => $howto_steps > 0, 'value' => $howto_steps . ' 步'],
            ['label' => '引用来源', 'ok' => $citation_count > 0, 'value' => $citation_count . ' 条'],
            ['label' => '工具提及', 'ok' => $mention_count > 0, 'value' => $mention_count . ' 条'],
        ];
        ?>
        <div class="aigc-meta-hint">
            <strong>使用方法：</strong>将 AI 生成的完整 HTML 粘贴到下方。系统会从可见 HTML 中自动提取 SEO/GEO 数据。<br>
            - <code>&lt;h1&gt;</code> → 提取为文章标题<br>
            - <code>&lt;article data-description="..."&gt;</code> → 提取为 SEO 描述<br>
            - <code>&lt;article data-abstract="..."&gt;</code> → 提取为文章摘要<br>
            - <code>class="howto-section"</code> → 提取为 HowTo 结构化数据（需包含有效步骤）<br>
            - <code>class="faq-question/faq-answer"</code> → 提取为 FAQPage 结构化数据<br>
            - <code>class="citation-section"</code> → 提取为引用来源数据<br>
            - <code>&lt;p class="key-definition" data-term="..."&gt;</code> → 提取为核心定义<br>
            - <code>class="tool-card" data-name="..."</code> → 提取为工具提及<br>
        </div>
        <div class="aigc-author-fields">
            <h4>文章作者</h4>
            <?php if (empty($authors)): ?>
            <p class="description">暂无作者配置，请前往 <a href="<?php echo esc_url(admin_url('admin.php?page=aigc-seo-authors')); ?>">作者管理</a> 添加作者。</p>
            <?php else: ?>
            <select name="aigc_author_id" id="aigc_author_id" style="min-width:240px">
                <option value="">-- 选择作者 --</option>
                <?php foreach ($authors as $a): ?>
                <option value="<?php echo esc_attr($a['id']); ?>" <?php selected($selected_author_id, $a['id']); ?>><?php echo esc_html($a['name'] . ($a['title'] ? ' · ' . $a['title'] : '')); ?></option>
                <?php endforeach; ?>
            </select>
            <p class="description">作者信息在 <a href="<?php echo esc_url(admin_url('admin.php?page=aigc-seo-authors')); ?>">作者管理</a> 中统一维护。</p>
            <?php endif; ?>
        </div>
        <textarea name="aigc_html_content" id="aigc_html_content" class="aigc-html-textarea" rows="25"><?php echo esc_textarea($html); ?></textarea>
        <?php if (!empty($extracted)) : ?>
        <div class="aigc-extract-preview">
            <h4>发布前检查清单</h4>
            <div class="aigc-check-grid">
                <?php foreach ($checks as $check): ?>
                <div class="aigc-check-item <?php echo $check['ok'] ? 'ok' : 'warn'; ?>">
                    <span class="aigc-check-label"><?php echo esc_html($check['label']); ?></span>
                    <span class="aigc-check-value"><?php echo esc_html($check['value']); ?></span>
                </div>
                <?php endforeach; ?>
            </div>
            <dl>
                <dt>标题</dt>
                <dd><?php echo esc_html($extracted['headline'] ?: '未提取'); ?></dd>
                <dt>描述</dt>
                <dd><?php echo esc_html($extracted['description'] ?: '未提取'); ?></dd>
                <dt>摘要</dt>
                <dd><?php echo esc_html($extracted['abstract'] ?: '未提取'); ?></dd>
                <dt>Canonical</dt>
                <dd><code><?php echo esc_html($canonical); ?></code></dd>
                <dt>分类 / 标签</dt>
                <dd>
                    分类：<?php echo esc_html($categories ? implode(', ', wp_list_pluck($categories, 'name')) : '未选择'); ?>;
                    标签：<?php echo esc_html($topics ? count($topics) . ' 个已选' : '未选择'); ?>
                </dd>
                <dt>SEO/GEO 模块</dt>
                <dd>
                    <span class="aigc-tag <?php echo $howto_steps ? 'found' : 'empty'; ?>">HowTo 步骤：<?php echo $howto_steps ?: '0'; ?></span>
                    <span class="aigc-tag <?php echo $faq_count ? 'found' : 'empty'; ?>">FAQ 问答：<?php echo $faq_count; ?></span>
                    <span class="aigc-tag <?php echo $citation_count ? 'found' : 'empty'; ?>">引用来源：<?php echo $citation_count; ?></span>
                    <span class="aigc-tag <?php echo $definition_count ? 'found' : 'empty'; ?>">核心定义：<?php echo $definition_count; ?></span>
                    <span class="aigc-tag <?php echo $mention_count ? 'found' : 'empty'; ?>">工具提及：<?php echo $mention_count; ?></span>
                </dd>
            </dl>
        </div>
        <?php endif; ?>
        <?php
    }

    public function save_post($post_id, $post) {
        if (!isset($_POST['aigc_meta_nonce']) || !wp_verify_nonce($_POST['aigc_meta_nonce'], 'aigc_save_meta')) return;
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!current_user_can('edit_post', $post_id)) return;

        // 优先使用 AIGC HTML正文 meta box 内容
        $html = '';
        if (isset($_POST['aigc_html_content'])) {
            $html = wp_unslash($_POST['aigc_html_content']);
        }

        // 如果 meta box 为空，回退使用 WordPress post_content
        if (empty(trim($html)) && !empty($post->post_content)) {
            $html = $post->post_content;
        }

        // 作者选择
        if (isset($_POST['aigc_author_id'])) update_post_meta($post_id, '_aigc_author_id', sanitize_text_field($_POST['aigc_author_id']));

        if (!empty(trim($html))) {
            update_post_meta($post_id, '_aigc_html_content', $html);
            $data = $this->plugin->extractor->extract($html);
            if (!empty($data['headline']) && empty($post->post_title)) {
                // 移除钩子避免无限循环
                remove_action('save_post', [$this, 'save_post'], 10);
                wp_update_post(['ID' => $post_id, 'post_title' => $data['headline']]);
                add_action('save_post', [$this, 'save_post'], 10, 2);
            }
            if (!empty($data['description'])) update_post_meta($post_id, '_aigc_description', $data['description']);
            if (!empty($data['abstract'])) update_post_meta($post_id, '_aigc_abstract', $data['abstract']);
            update_post_meta($post_id, '_aigc_extracted', wp_json_encode($data, JSON_UNESCAPED_UNICODE));

            // 关键字段提取失败警告
            $warnings = [];
            if (empty($data['headline'])) $warnings[] = '标题（headline）未提取到，请检查 <h1> 标签';
            if (empty($data['description'])) $warnings[] = 'SEO 描述未提取到，请检查 <article data-description="..."> 或确保有 <p> 段落';
            // 结构化数据完整性校验
            $warnings = array_merge($warnings, $this->plugin->extractor->validate_structured($html));
            if (!empty($warnings)) {
                set_transient('aigc_extract_warning_' . get_current_user_id(), $warnings, 30);
            }
        }
    }

    public function add_tag_fields() {
        $type_options = self::get_topic_type_options();
        ?>
        <?php wp_nonce_field('aigc_save_tag_meta', 'aigc_tag_meta_nonce'); ?>
        <div class="form-field"><label>图标</label><?php echo AIGC_Icon_Library::render_select('aigc_tag_icon'); ?></div>
        <div class="form-field"><label>上传图标</label><?php $this->render_topic_image_field(0); ?><p class="description">优先用于首页和百科页展示。建议正方形 PNG/WebP，64x64 或 96x96。</p></div>
        <div class="form-field"><label>短描述</label><input type="text" name="aigc_tag_short_desc" /></div>
        <div class="form-field"><label>百科类型</label><select name="aigc_topic_type"><?php foreach ($type_options as $value => $label): ?><option value="<?php echo esc_attr($value); ?>"><?php echo esc_html($label); ?></option><?php endforeach; ?></select><p class="description">用于首页分组和站内推荐，不改变 /s/xx/ 链接。</p></div>
        <div class="form-field"><label>排序权重</label><input type="number" name="aigc_tag_weight" value="100" /></div>
        <div class="form-field"><label>领域标签</label><select name="aigc_tag_is_domain"><option value="0">否</option><option value="1">是</option></select><p class="description">领域标签在发布文章时必选。</p></div>
        <div class="form-field"><label>HTML正文（百科）</label><textarea name="aigc_tag_html" rows="10" class="large-text code"></textarea></div>
        <?php
    }

    public function edit_tag_fields($term) {
        $icon = get_term_meta($term->term_id, '_aigc_icon', true);
        $desc = get_term_meta($term->term_id, '_aigc_short_desc', true);
        $topic_type = get_term_meta($term->term_id, '_aigc_topic_type', true) ?: 'concept';
        $type_options = self::get_topic_type_options();
        $weight = get_term_meta($term->term_id, '_aigc_weight', true) ?: 100;
        $is_domain = get_term_meta($term->term_id, '_aigc_is_domain', true);
        $html = get_term_meta($term->term_id, '_aigc_html_content', true);
        ?>
        <?php wp_nonce_field('aigc_save_tag_meta', 'aigc_tag_meta_nonce'); ?>
        <tr class="form-field"><th>图标</th><td><?php echo AIGC_Icon_Library::render_select('aigc_tag_icon', $icon); ?></td></tr>
        <tr class="form-field"><th>上传图标</th><td><?php $this->render_topic_image_field($term->term_id); ?><p class="description">优先用于首页和百科页展示。未上传时回退到内置 SVG 图标。</p></td></tr>
        <tr class="form-field"><th>短描述</th><td><input type="text" name="aigc_tag_short_desc" value="<?php echo esc_attr($desc); ?>" /></td></tr>
        <tr class="form-field"><th>百科类型</th><td><select name="aigc_topic_type"><?php foreach ($type_options as $value => $label): ?><option value="<?php echo esc_attr($value); ?>" <?php selected($topic_type, $value); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select><p class="description">用于首页分组和站内推荐，不改变 /s/xx/ 链接。</p></td></tr>
        <tr class="form-field"><th>排序权重</th><td><input type="number" name="aigc_tag_weight" value="<?php echo esc_attr($weight); ?>" /></td></tr>
        <tr class="form-field"><th>领域标签</th><td><select name="aigc_tag_is_domain"><option value="0" <?php selected($is_domain, '0'); ?>>否</option><option value="1" <?php selected($is_domain, '1'); ?>>是</option></select><p class="description">领域标签在发布文章时必选。</p></td></tr>
        <tr class="form-field"><th>HTML正文（百科）</th><td><textarea name="aigc_tag_html" rows="10" class="large-text code"><?php echo esc_textarea($html); ?></textarea></td></tr>
        <?php
    }

    public function save_tag_fields($term_id) {
        if (!isset($_POST['aigc_tag_meta_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['aigc_tag_meta_nonce'])), 'aigc_save_tag_meta')) return;
        if (!current_user_can('manage_categories')) return;

        if (isset($_POST['aigc_tag_icon'])) {
            $icon_key = sanitize_text_field($_POST['aigc_tag_icon']);
            $valid = AIGC_Icon_Library::get_icons();
            if (isset($valid[$icon_key])) {
                update_term_meta($term_id, '_aigc_icon', $icon_key);
            } else {
                update_term_meta($term_id, '_aigc_icon', '');
            }
        }
        if (isset($_POST['aigc_topic_icon_id'])) update_term_meta($term_id, '_aigc_topic_icon_id', absint($_POST['aigc_topic_icon_id']));
        if (isset($_POST['aigc_tag_short_desc'])) update_term_meta($term_id, '_aigc_short_desc', sanitize_text_field($_POST['aigc_tag_short_desc']));
        if (isset($_POST['aigc_topic_type'])) {
            $topic_type = sanitize_key($_POST['aigc_topic_type']);
            if (!array_key_exists($topic_type, self::get_topic_type_options())) $topic_type = 'concept';
            update_term_meta($term_id, '_aigc_topic_type', $topic_type);
        }
        if (isset($_POST['aigc_tag_weight'])) update_term_meta($term_id, '_aigc_weight', intval($_POST['aigc_tag_weight']));
        if (isset($_POST['aigc_tag_is_domain'])) update_term_meta($term_id, '_aigc_is_domain', intval($_POST['aigc_tag_is_domain']));
        if (isset($_POST['aigc_tag_html'])) {
            $html = wp_unslash($_POST['aigc_tag_html']);
            update_term_meta($term_id, '_aigc_html_content', $html);
            $data = [];
            $warnings = [];
            if (!empty(trim($html))) {
                $data = $this->plugin->extractor->extract($html);
                update_term_meta($term_id, '_aigc_extracted', wp_json_encode($data, JSON_UNESCAPED_UNICODE));
                $warnings = $this->plugin->extractor->validate_structured($html);
            }
            $topic_type = get_term_meta($term_id, '_aigc_topic_type', true);
            $short_desc = get_term_meta($term_id, '_aigc_short_desc', true);
            $term = get_term($term_id, 'post_tag');
            $article_count = ($term && !is_wp_error($term)) ? intval($term->count) : 0;
            if (!$topic_type || !array_key_exists($topic_type, self::get_topic_type_options())) {
                $warnings[] = '百科类型缺失或无效。';
            }
            if (!trim($short_desc)) {
                $warnings[] = '短描述缺失。';
            }
            if (!trim($html)) {
                $warnings[] = '百科 HTML 正文缺失。';
            }
            if (empty($data['definitions'])) {
                $warnings[] = '百科页缺少核心定义，请在 HTML 中添加 .key-definition[data-term]。';
            }
            if ($article_count <= 0) {
                $warnings[] = '该专题暂无关联文章。';
            }
            if ($warnings) {
                set_transient('aigc_extract_warning_' . get_current_user_id(), $warnings, 30);
            }
        }
    }

    public function get_article_data($post_id) {
        $extracted = json_decode(get_post_meta($post_id, '_aigc_extracted', true), true) ?: [];
        return array_merge(['post_id' => $post_id, 'type' => 'Article', 'html' => get_post_meta($post_id, '_aigc_html_content', true), 'description' => get_post_meta($post_id, '_aigc_description', true), 'abstract' => get_post_meta($post_id, '_aigc_abstract', true)], AIGC_Author_Fields::get_article_author_data($post_id), $extracted);
    }

    public function get_topic_data($term_id) {
        $extracted = json_decode(get_term_meta($term_id, '_aigc_extracted', true), true) ?: [];
        $topic_type = get_term_meta($term_id, '_aigc_topic_type', true) ?: 'concept';
        return array_merge(['term_id' => $term_id, 'icon' => get_term_meta($term_id, '_aigc_icon', true), 'icon_id' => absint(get_term_meta($term_id, '_aigc_topic_icon_id', true)), 'short_desc' => get_term_meta($term_id, '_aigc_short_desc', true), 'topic_type' => $topic_type, 'topic_type_label' => self::get_topic_type_label($topic_type), 'weight' => get_term_meta($term_id, '_aigc_weight', true) ?: 100, 'html' => get_term_meta($term_id, '_aigc_html_content', true)], $extracted);
    }

    public function get_topic_content($term_id) {
        $html = get_term_meta($term_id, '_aigc_html_content', true);
        if (empty($html)) return '';
        $term = get_term($term_id, 'post_tag');
        $articles = get_posts(['tag_id' => $term_id, 'posts_per_page' => 8, 'orderby' => 'date', 'order' => 'DESC', 'post_status' => 'publish']);
        $term_name = ($term && !is_wp_error($term)) ? $term->name : '';
        $list = '<section class="list-section"><div class="list-header"><h2>' . esc_html($term_name) . ' 相关内容</h2></div><ul class="article-list">';
        foreach ($articles as $a) {
            $list .= '<li><a href="' . esc_url($this->plugin->get_article_url($a->ID)) . '"><span class="title">' . esc_html($a->post_title) . '</span><span class="meta"><time>' . esc_html(get_the_date('m-d', $a->ID)) . '</time></span></a></li>';
        }
        $list .= '</ul></section>';
        if (strpos($html, '<!-- ARTICLE_LIST -->') !== false) {
            $html = str_replace('<!-- ARTICLE_LIST -->', $list, $html);
        } else {
            $html .= $list;
        }
        return $html;
    }

    public function render_topic_icon($term_or_id, $size = 40) {
        $term_id = is_object($term_or_id) ? $term_or_id->term_id : absint($term_or_id);
        $term_name = is_object($term_or_id) ? $term_or_id->name : '';
        if (!$term_name && $term_id) {
            $term = get_term($term_id, 'post_tag');
            if ($term && !is_wp_error($term)) $term_name = $term->name;
        }
        $icon_id = is_object($term_or_id) && isset($term_or_id->icon_id) ? absint($term_or_id->icon_id) : absint(get_term_meta($term_id, '_aigc_topic_icon_id', true));
        if ($icon_id) {
            $image = wp_get_attachment_image($icon_id, 'thumbnail', false, ['class' => 'topic-icon-img', 'alt' => $term_name ? $term_name . ' 图标' : '百科图标']);
            if ($image) return $image;
        }
        $icon = is_object($term_or_id) && isset($term_or_id->icon) ? $term_or_id->icon : get_term_meta($term_id, '_aigc_icon', true);
        $svg = AIGC_Icon_Library::get_svg($icon, $size);
        if ($svg) return $svg;
        return AIGC_Icon_Library::get_svg('book', $size);
    }

    public function get_related_posts($post_id, $limit = 6) {
        $tags = wp_get_post_tags($post_id, ['fields' => 'ids']);
        if (empty($tags)) return [];
        $args = ['post__not_in' => [$post_id], 'posts_per_page' => $limit, 'orderby' => 'date', 'order' => 'DESC', 'post_status' => 'publish', 'tax_query' => [['taxonomy' => 'post_tag', 'field' => 'term_id', 'terms' => $tags]]];
        return get_posts($args);
    }

    public function get_adjacent_post($post_id, $previous = true) {
        $post = get_post($post_id);
        if (!$post) return null;
        $tags = wp_get_post_tags($post_id, ['fields' => 'ids']);
        if (empty($tags)) return null;
        $cmp = $previous ? 'before' : 'after';
        $ord = $previous ? 'DESC' : 'ASC';
        $args = ['post__not_in' => [$post_id], 'posts_per_page' => 1, 'post_status' => 'publish', 'orderby' => 'date', 'order' => $ord, 'date_query' => [[$cmp => $post->post_date, 'inclusive' => false]], 'tax_query' => [['taxonomy' => 'post_tag', 'field' => 'term_id', 'terms' => $tags]]];
        $r = get_posts($args);
        return $r ? $r[0] : null;
    }

    public function get_random_posts($exclude_id, $limit = 6) {
        return get_posts(['post__not_in' => [$exclude_id], 'posts_per_page' => $limit, 'orderby' => 'rand', 'post_status' => 'publish']);
    }

    public function get_sorted_topics() {
        $terms = get_terms(['taxonomy' => 'post_tag', 'hide_empty' => false]);
        if (is_wp_error($terms) || empty($terms)) return [];
        // 一次性预热所有 term 的 meta 缓存，避免 N*4 次查询
        update_meta_cache('term', wp_list_pluck($terms, 'term_id'));
        $topics = [];
        foreach ($terms as $t) {
            $t->icon = get_term_meta($t->term_id, '_aigc_icon', true);
            $t->icon_id = absint(get_term_meta($t->term_id, '_aigc_topic_icon_id', true));
            $t->short_desc = get_term_meta($t->term_id, '_aigc_short_desc', true);
            $t->topic_type = get_term_meta($t->term_id, '_aigc_topic_type', true) ?: 'concept';
            $t->topic_type_label = self::get_topic_type_label($t->topic_type);
            $t->weight = intval(get_term_meta($t->term_id, '_aigc_weight', true) ?: 100);
            $t->is_domain = intval(get_term_meta($t->term_id, '_aigc_is_domain', true));
            $topics[] = $t;
        }
        usort($topics, function($a, $b) { return $a->weight - $b->weight; });
        return $topics;
    }

    public function get_topic_articles($term_id, $limit = 8) {
        return get_posts(['tag_id' => $term_id, 'posts_per_page' => $limit, 'orderby' => 'date', 'order' => 'DESC', 'post_status' => 'publish']);
    }
}
