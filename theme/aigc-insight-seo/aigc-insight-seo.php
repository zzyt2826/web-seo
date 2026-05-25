<?php
/**
 * Plugin Name: AIGC Insight SEO
 * Description: AIGC深度内容平台的数据层与SEO/GEO引擎。管理内容字段、从HTML自动提取结构化数据、生成JSON-LD。
 * Version: 2.0.0
 * Author: AIGC Insight
 * Text Domain: aigc-seo
 */

defined('ABSPATH') || exit;

define('AIGC_SEO_VERSION', '2.0.0');
define('AIGC_SEO_DIR', plugin_dir_path(__FILE__));

require_once AIGC_SEO_DIR . 'inc/class-html-extractor.php';
require_once AIGC_SEO_DIR . 'inc/class-content-meta.php';
require_once AIGC_SEO_DIR . 'inc/class-author-fields.php';
require_once AIGC_SEO_DIR . 'inc/class-jsonld-builder.php';
require_once AIGC_SEO_DIR . 'inc/class-seo-output.php';
require_once AIGC_SEO_DIR . 'inc/class-interaction.php';
require_once AIGC_SEO_DIR . 'inc/class-sitemap.php';
require_once AIGC_SEO_DIR . 'inc/class-icon-library.php';
require_once AIGC_SEO_DIR . 'inc/class-security-guard.php';

/**
 * 插件主类
 */
class AIGC_SEO {

    private static $instance = null;
    public $extractor;
    public $content;
    public $author;
    public $jsonld;
    public $seo;
    public $interaction;
    public $sitemap;
    private $config = [];

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->load_config();
        $this->extractor   = new AIGC_HTML_Extractor();
        $this->content     = new AIGC_Content_Meta($this);
        $this->author      = new AIGC_Author_Fields();
        $this->jsonld      = new AIGC_JsonLD_Builder($this);
        $this->seo         = new AIGC_SEO_Output($this);
        $this->interaction = new AIGC_Interaction();
        $this->sitemap     = new AIGC_Sitemap($this);
    }

    private function load_config() {
        $this->config = apply_filters('aigc_seo_config', [
            'site_url'            => get_option('aigc_site_url', 'https://www.aikeld.com'),
            'publisher_name'      => get_option('aigc_publisher_name', 'AIKELD'),
            'publisher_url'       => get_option('aigc_publisher_url', 'https://www.aikeld.com'),
            'dofollow_whitelist'  => get_option('aigc_dofollow_whitelist', ''),
        ]);
    }

    public function get_config($key, $default = null) {
        return $this->config[$key] ?? $default;
    }
    public function get_site_url()  { return $this->config['site_url']; }
    public function get_blog_url()  { return rtrim($this->config['site_url'], '/') . '/'; }
    public function is_dofollow($url) {
        $whitelist = $this->config['dofollow_whitelist'];
        if (empty($whitelist)) return false;
        $domains = array_filter(array_map('trim', explode("\n", $whitelist)));
        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) return false;
        foreach ($domains as $domain) {
            if ($host === $domain || substr($host, -strlen('.' . $domain)) === '.' . $domain) return true;
        }
        return false;
    }
    public function is_internal_url($url) {
        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) return true;
        $site_host = parse_url($this->config['site_url'], PHP_URL_HOST) ?: parse_url(home_url(), PHP_URL_HOST);
        return $site_host && strtolower($host) === strtolower($site_host);
    }
    public function get_outbound_rel($url, $target = '') {
        if ($this->is_internal_url($url)) return '';
        $rels = ['noopener'];
        if (!$this->is_dofollow($url)) array_unshift($rels, 'nofollow');
        return implode(' ', array_unique($rels));
    }
    public function apply_outbound_link_policy($html) {
        if (stripos($html, '<a ') === false) return $html;
        return preg_replace_callback('/<a\s+([^>]*href=["\x27][^"\x27]+["\x27][^>]*)>/i', function($matches) {
            $attrs = $matches[1];
            if (!preg_match('/href=["\x27]([^"\x27]+)["\x27]/i', $attrs, $href_match)) return $matches[0];
            $url = html_entity_decode($href_match[1], ENT_QUOTES, 'UTF-8');
            if (preg_match('/^(#|mailto:|tel:|javascript:)/i', $url)) return $matches[0];

            $target = '';
            if (preg_match('/target=["\x27]([^"\x27]+)["\x27]/i', $attrs, $target_match)) {
                $target = $target_match[1];
            }
            $is_internal = $this->is_internal_url($url);
            $rel = $this->get_outbound_rel($url, $target);

            if (!$is_internal && !preg_match('/target=["\x27][^"\x27]+["\x27]/i', $attrs)) {
                $attrs .= ' target="_blank"';
            }
            if ($rel) {
                if (preg_match('/\srel=["\x27][^"\x27]*["\x27]/i', $attrs)) {
                    $attrs = preg_replace('/\srel=["\x27][^"\x27]*["\x27]/i', ' rel="' . esc_attr($rel) . '"', $attrs);
                } else {
                    $attrs .= ' rel="' . esc_attr($rel) . '"';
                }
            } else {
                $attrs = preg_replace('/\srel=["\x27][^"\x27]*["\x27]/i', '', $attrs);
            }
            return '<a ' . $attrs . '>';
        }, $html);
    }
    public function get_publisher() {
        return ['@type' => 'Organization', 'name' => $this->config['publisher_name'], 'url' => $this->config['publisher_url']];
    }

    /**
     * 统一的分类 canonical URL 生成
     * 格式: /{slug}/
     */
    public function get_category_url($slug) {
        return rtrim($this->config['site_url'], '/') . '/' . $slug . '/';
    }

    /**
     * 统一的文章 canonical URL 生成
     * 格式: /{category_slug}/{post_id}.html
     */
    public function get_article_url($post_id) {
        static $cache = [];
        if (isset($cache[$post_id])) return $cache[$post_id];
        $site_url = rtrim($this->config['site_url'], '/');
        $cats = wp_get_post_categories($post_id, ['fields' => 'slugs']);
        $cat_slug = !empty($cats) ? $cats[0] : 'guide';
        $cache[$post_id] = $site_url . '/' . $cat_slug . '/' . $post_id . '.html';
        return $cache[$post_id];
    }

    /**
     * 统一的话题 canonical URL 生成
     * 格式: /s/{slug}/
     */
    public function get_topic_url($term_id) {
        $site_url = rtrim($this->config['site_url'], '/');
        $term = get_term($term_id, 'post_tag');
        if (!$term || is_wp_error($term)) return '';
        return $site_url . '/s/' . $term->slug . '/';
    }

    // === 公共 API ===
    public function get_article_data($post_id)                    { return $this->content->get_article_data($post_id); }
    public function get_topic_data($term_id)                      { return $this->content->get_topic_data($term_id); }
    public function get_topic_content($term_id)                   { return $this->content->get_topic_content($term_id); }
    public function get_jsonld()                                  { return $this->jsonld->get_current_jsonld(); }
    public function get_breadcrumbs()                             { return $this->seo->get_breadcrumbs(); }
    public function render_breadcrumbs()                          { return $this->seo->render_breadcrumbs(); }
    public function get_related_posts($post_id, $limit = 6)      { return $this->content->get_related_posts($post_id, $limit); }
    public function get_adjacent_post($post_id, $previous = true) { return $this->content->get_adjacent_post($post_id, $previous); }
    public function get_random_posts($exclude_id, $limit = 6)    { return $this->content->get_random_posts($exclude_id, $limit); }
    public function extract_toc($html)                            { return $this->extractor->extract_toc($html); }
    public function get_sorted_topics()                           { return $this->content->get_sorted_topics(); }

    public function sanitize_content_html($html) {
        $allowed = [
            'article' => ['class' => true, 'id' => true, 'data-description' => true, 'data-abstract' => true, 'data-keywords' => true],
            'section' => ['class' => true, 'id' => true, 'data-time' => true],
            'div' => ['class' => true, 'id' => true, 'data-name' => true, 'data-url' => true],
            'p' => ['class' => true, 'id' => true, 'data-term' => true],
            'h1' => ['class' => true, 'id' => true],
            'h2' => ['class' => true, 'id' => true],
            'h3' => ['class' => true, 'id' => true],
            'h4' => ['class' => true, 'id' => true],
            'h5' => ['class' => true, 'id' => true],
            'h6' => ['class' => true, 'id' => true],
            'ul' => ['class' => true],
            'ol' => ['class' => true],
            'li' => ['class' => true],
            'a' => ['href' => true, 'class' => true, 'id' => true, 'target' => true, 'rel' => true, 'title' => true],
            'strong' => ['class' => true],
            'b' => ['class' => true],
            'em' => ['class' => true],
            'i' => ['class' => true],
            'span' => ['class' => true, 'id' => true],
            'blockquote' => ['class' => true, 'cite' => true],
            'cite' => ['class' => true],
            'code' => ['class' => true],
            'pre' => ['class' => true],
            'table' => ['class' => true],
            'thead' => ['class' => true],
            'tbody' => ['class' => true],
            'tr' => ['class' => true],
            'th' => ['class' => true, 'scope' => true, 'colspan' => true, 'rowspan' => true],
            'td' => ['class' => true, 'colspan' => true, 'rowspan' => true],
            'figure' => ['class' => true],
            'figcaption' => ['class' => true],
            'img' => ['src' => true, 'alt' => true, 'title' => true, 'class' => true, 'width' => true, 'height' => true, 'loading' => true],
            'br' => [],
            'hr' => ['class' => true],
            'dl' => ['class' => true],
            'dt' => ['class' => true],
            'dd' => ['class' => true],
        ];
        return wp_kses($html, apply_filters('aigc_allowed_content_html', $allowed));
    }

    /**
     * 正文自动内链：将 tag 名称自动链接到对应话题页
     * 每个 tag 名称只链接第一次出现，跳过已有链接内部和标题标签内部
     */
    public function auto_link_tags($html, $post_id) {
        $tags = get_the_tags($post_id);
        if (!$tags) return $html;

        // 按名称长度倒序排列，优先匹配长词避免短词误匹配
        usort($tags, function($a, $b) { return mb_strlen($b->name) - mb_strlen($a->name); });

        foreach ($tags as $tag) {
            $name = preg_quote($tag->name, '/');
            $url = $this->get_topic_url($tag->term_id);
            if (!$url) continue;

            // 仅替换第一次出现，且不在 <a>、<h1-h6> 标签内部
            $link = '<a href="' . esc_url($url) . '" class="auto-link">' . esc_html($tag->name) . '</a>';

            // 用回调逐段处理：跳过 HTML 标签内部
            $replaced = false;
            $inside_skip = false;
            $html = preg_replace_callback(
                '/(<[^>]+>)|(' . $name . ')/iu',
                function($m) use ($link, &$replaced, &$inside_skip) {
                    // HTML 标签原样保留
                    if (!empty($m[1])) {
                        // 跟踪是否在 a/h1-h6 内部
                        if (preg_match('/<(a|h[1-6])\b/i', $m[1])) $inside_skip = true;
                        if (preg_match('/<\/(a|h[1-6])>/i', $m[1])) $inside_skip = false;
                        return $m[0];
                    }
                    // 文本匹配
                    if ($replaced || $inside_skip) return $m[0];
                    $replaced = true;
                    return $link;
                },
                $html
            );
        }

        return $html;
    }
}

function aigc_seo() {
    return AIGC_SEO::get_instance();
}
add_action('plugins_loaded', 'aigc_seo');

// 全局修正 tag 链接格式：/tag/{slug}/ → /s/{slug}/
add_filter('tag_link', function($link, $tag_id) {
    $term = get_term($tag_id, 'post_tag');
    if (!$term || is_wp_error($term)) return $link;
    $site_url = rtrim(get_option('aigc_site_url', 'https://www.aikeld.com'), '/');
    return $site_url . '/s/' . $term->slug . '/';
}, 10, 2);

// 全局修正文章链接格式：接管 WP 默认 permalink → /{category}/{post_id}.html
add_filter('post_link', function($link, $post) {
    return aigc_seo()->get_article_url($post->ID);
}, 10, 2);

// 后台文章列表"查看"链接修正
add_filter('post_type_link', function($link, $post) {
    if ($post->post_type === 'post') {
        return aigc_seo()->get_article_url($post->ID);
    }
    return $link;
}, 10, 2);


function aigc_seo_detect_conflicts() {
    if (!function_exists('is_plugin_active')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $known = [
        'wordpress-seo/wp-seo.php' => 'Yoast SEO',
        'wordpress-seo-premium/wp-seo-premium.php' => 'Yoast SEO Premium',
        'seo-by-rank-math/rank-math.php' => 'Rank Math SEO',
        'all-in-one-seo-pack/all_in_one_seo_pack.php' => 'All in One SEO',
        'autodescription/autodescription.php' => 'The SEO Framework',
        'slim-seo/slim-seo.php' => 'Slim SEO',
        'wp-seopress/seopress.php' => 'SEOPress',
    ];
    $active = [];
    foreach ($known as $file => $name) {
        if (is_plugin_active($file)) $active[] = $name;
    }
    return $active;
}

function aigc_seo_status_items() {
    $site_url = trim(get_option('aigc_site_url', ''));
    $theme = wp_get_theme();
    $robots = get_option('aigc_robots_txt', '');
    $permalink = get_option('permalink_structure');
    $guide = get_category_by_slug('guide');
    $insight = get_category_by_slug('insight');
    $conflicts = aigc_seo_detect_conflicts();
    $base_url = rtrim($site_url ?: home_url(), '/');
    $guide_count = $guide ? intval($guide->count) : 0;
    $insight_count = $insight ? intval($insight->count) : 0;

    return [
        ['label' => '站点 URL', 'ok' => !empty($site_url), 'value' => $site_url ?: '未配置'],
        ['label' => '当前主题', 'ok' => $theme->get_stylesheet() === 'aigc-insight', 'value' => $theme->get('Name') . ' (' . $theme->get_stylesheet() . ')'],
        ['label' => '固定链接', 'ok' => !empty($permalink), 'value' => $permalink ?: '未启用。请前往 设置→固定链接 保存一次。'],
        ['label' => '教程指南分类', 'ok' => (bool) $guide, 'value' => $guide ? '存在，' . $guide_count . ' 篇文章，URL: ' . $base_url . '/guide/' : '缺失'],
        ['label' => '资讯评测分类', 'ok' => (bool) $insight, 'value' => $insight ? '存在，' . $insight_count . ' 篇文章，URL: ' . $base_url . '/insight/' : '缺失'],
        ['label' => '站点地图', 'ok' => true, 'value' => $base_url . '/sitemap.xml'],
        ['label' => '爬虫规则', 'ok' => !($robots && preg_match('/Disallow:\s*\/\s*$/mi', $robots)), 'value' => trim($robots) ? '自定义 robots.txt' : '默认 robots.txt'],
        ['label' => 'SEO 插件冲突', 'ok' => empty($conflicts), 'value' => empty($conflicts) ? '未检测到冲突' : implode(', ', $conflicts) . '；请禁用其他插件的 title/meta/canonical/robots/sitemap/JSON-LD 输出。'],
    ];
}

function aigc_seo_content_status_items() {
    $published_posts = wp_count_posts('post')->publish ?? 0;
    $html_posts = count(get_posts(['post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_query' => [['key' => '_aigc_html_content', 'compare' => 'EXISTS']]]));
    $missing_description = count(get_posts(['post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_query' => [['key' => '_aigc_description', 'compare' => 'NOT EXISTS']]]));
    $missing_abstract = count(get_posts(['post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_query' => [['key' => '_aigc_abstract', 'compare' => 'NOT EXISTS']]]));

    $terms = get_terms(['taxonomy' => 'post_tag', 'hide_empty' => false]);
    $topic_total = is_wp_error($terms) ? 0 : count($terms);
    $type_counts = array_fill_keys(array_keys(AIGC_Content_Meta::get_topic_type_options()), 0);
    $missing_definition = 0;
    $empty_html = 0;
    $empty_topics = 0;
    if (!is_wp_error($terms)) {
        foreach ($terms as $term) {
            $type = get_term_meta($term->term_id, '_aigc_topic_type', true) ?: 'concept';
            if (!isset($type_counts[$type])) $type = 'concept';
            $type_counts[$type]++;
            $html = get_term_meta($term->term_id, '_aigc_html_content', true);
            $extracted = json_decode(get_term_meta($term->term_id, '_aigc_extracted', true), true) ?: [];
            if (!trim($html)) $empty_html++;
            if (empty($extracted['definitions'])) $missing_definition++;
            if (intval($term->count) <= 0) $empty_topics++;
        }
    }

    $type_summary = [];
    foreach (AIGC_Content_Meta::get_topic_type_options() as $key => $label) {
        $type_summary[] = $label . ' ' . intval($type_counts[$key]);
    }

    return [
        ['label' => '已发布文章', 'ok' => $published_posts > 0, 'value' => $published_posts . ' 篇'],
        ['label' => 'HTML 正文文章', 'ok' => $html_posts >= $published_posts, 'value' => $html_posts . ' 篇'],
        ['label' => '缺 SEO 描述文章', 'ok' => $missing_description === 0, 'value' => $missing_description . ' 篇'],
        ['label' => '缺摘要文章', 'ok' => $missing_abstract === 0, 'value' => $missing_abstract . ' 篇'],
        ['label' => '百科专题总数', 'ok' => $topic_total > 0, 'value' => $topic_total . ' 个'],
        ['label' => '百科类型分布', 'ok' => true, 'value' => implode('、', $type_summary)],
        ['label' => '缺核心定义专题', 'ok' => $missing_definition === 0, 'value' => $missing_definition . ' 个'],
        ['label' => '缺 HTML 正文专题', 'ok' => $empty_html === 0, 'value' => $empty_html . ' 个'],
        ['label' => '空专题', 'ok' => $empty_topics === 0, 'value' => $empty_topics . ' 个'],
    ];
}

function aigc_seo_admin_notice_conflicts() {
    if (!current_user_can('manage_options')) return;
    $conflicts = aigc_seo_detect_conflicts();
    if (empty($conflicts)) return;
    echo '<div class="notice notice-warning"><p><strong>AIGC SEO 提醒：</strong>检测到可能重复输出 SEO 数据的插件：' . esc_html(implode('、', $conflicts)) . '。本站已由 AIGC Insight SEO 接管 title、meta、canonical、JSON-LD、robots 和 sitemap，建议避免重复启用同类输出。</p></div>';
}
add_action('admin_notices', 'aigc_seo_admin_notice_conflicts');

function aigc_seo_admin_notice_robots() {
    if (!current_user_can('manage_options')) return;
    $robots = get_option('aigc_robots_txt', '');
    if ($robots && preg_match('/Disallow:\s*\/\s*$/mi', $robots)) {
        echo '<div class="notice notice-error"><p><strong>AIGC SEO 警告：</strong>当前自定义 robots.txt 包含 <code>Disallow: /</code>，可能导致整站不被抓取。</p></div>';
    }
}
add_action('admin_notices', 'aigc_seo_admin_notice_robots');

function aigc_seo_rename_tag_taxonomy() {
    global $wp_taxonomies;
    if (empty($wp_taxonomies['post_tag'])) return;
    $labels = &$wp_taxonomies['post_tag']->labels;
    $labels->name = '专题';
    $labels->singular_name = '专题';
    $labels->search_items = '搜索专题';
    $labels->popular_items = '热门专题';
    $labels->all_items = '所有专题';
    $labels->edit_item = '编辑专题';
    $labels->view_item = '查看专题';
    $labels->update_item = '更新专题';
    $labels->add_new_item = '添加新专题';
    $labels->new_item_name = '新专题名称';
    $labels->separate_items_with_commas = '用英文逗号分隔专题';
    $labels->add_or_remove_items = '添加或移除专题';
    $labels->choose_from_most_used = '从常用专题中选择';
    $labels->not_found = '未找到专题';
    $labels->menu_name = '专题';
    $labels->back_to_items = '返回专题';
}
add_action('init', 'aigc_seo_rename_tag_taxonomy', 20);


function aigc_seo_create_required_categories() {
    if (!current_user_can('manage_options')) wp_die('Forbidden');
    check_admin_referer('aigc_create_required_categories');
    if (!get_category_by_slug('guide')) {
        wp_insert_category(['cat_name' => '教程指南', 'category_nicename' => 'guide']);
    }
    if (!get_category_by_slug('insight')) {
        wp_insert_category(['cat_name' => '资讯评测', 'category_nicename' => 'insight']);
    }
    wp_safe_redirect(admin_url('admin.php?page=aigc-seo-status&created=1'));
    exit;
}
add_action('admin_post_aigc_create_required_categories', 'aigc_seo_create_required_categories');

function aigc_seo_admin_css() {
    echo '<style>.aigc-status-table .status-ok{color:#008a20;font-weight:600}.aigc-status-table .status-bad{color:#b32d2e;font-weight:600}.aigc-settings-note{max-width:900px;margin:12px 0;padding:12px 14px;background:#f6f7f7;border-left:4px solid #2271b1}.aigc-danger-note{border-left-color:#b32d2e;background:#fcf0f1}.aigc-author-fields{margin:12px 0 4px}</style>';
}
add_action('admin_head', 'aigc_seo_admin_css');

// Robots.txt 管理（后台可配置）
add_filter('robots_txt', function($output, $public) {
    $custom = get_option('aigc_robots_txt', '');
    if (!empty(trim($custom))) return $custom;
    // 默认值
    $site_url = rtrim(get_option('aigc_site_url', 'https://www.aikeld.com'), '/');
    $robots  = "User-agent: *\n";
    $robots .= "Allow: /\n";
    $robots .= "Disallow: /wp-admin/\n";
    $robots .= "Disallow: /wp-includes/\n";
    $robots .= "Disallow: /wp-json/\n";
    $robots .= "Disallow: /wp-login.php\n";
    $robots .= "Disallow: /xmlrpc.php\n";
    $robots .= "Disallow: /?p=\n";
    $robots .= "Disallow: /tag/\n";
    $robots .= "Disallow: /author/\n";
    $robots .= "Disallow: /feed/\n";
    $robots .= "\n";
    $robots .= "Sitemap: " . $site_url . "/sitemap.xml\n";
    return $robots;
}, 10, 2);

// /tag/{slug}/ → 301 到 /s/{slug}/
// /category/{slug}/ → 301 到 /{slug}/
add_action('template_redirect', function() {
    $site_url = rtrim(get_option('aigc_site_url', 'https://www.aikeld.com'), '/');
    // /tag/xxx/ 重定向
    if (is_tag() && preg_match('#^/tag/([^/]+)#', $_SERVER['REQUEST_URI'])) {
        $term = get_queried_object();
        if ($term) {
            wp_safe_redirect($site_url . '/s/' . $term->slug . '/', 301);
            exit;
        }
    }
    // /category/xxx/ 重定向到 /xxx/（分类聚合页）
    if (is_category()) {
        $term = get_queried_object();
        if ($term && in_array($term->slug, ['guide', 'insight'])) {
            wp_safe_redirect($site_url . '/' . $term->slug . '/', 301);
        } else {
            wp_safe_redirect($site_url . '/', 301);
        }
        exit;
    }
    // /author/xxx/ 重定向到首页
    if (is_author()) {
        wp_safe_redirect($site_url . '/', 301);
        exit;
    }
    // /?p=123 直接访问 → 301 到正确 canonical URL
    if (is_single() && isset($_GET['p'])) {
        $url = aigc_seo()->get_article_url(get_the_ID());
        if ($url) {
            wp_safe_redirect($url, 301);
            exit;
        }
    }
});

// 后台界面清理
add_action('admin_menu', function() {
    remove_menu_page('edit-comments.php');   // 评论
    remove_menu_page('tools.php');           // 工具
    remove_submenu_page('themes.php', 'customize.php');  // 外观→自定义
    remove_submenu_page('themes.php', 'widgets.php');    // 外观→小工具
    remove_submenu_page('themes.php', 'nav-menus.php');  // 外观→菜单
});

// 文章编辑页清理无用 meta box
add_action('admin_init', function() {
    // 禁用评论功能
    remove_post_type_support('post', 'comments');
    remove_post_type_support('post', 'trackbacks');
    remove_post_type_support('post', 'excerpt');      // 摘要（用 data-abstract 替代）
    remove_post_type_support('post', 'custom-fields'); // 自定义字段面板
    remove_post_type_support('page', 'comments');
});

add_action('do_meta_boxes', function() {
    remove_meta_box('commentstatusdiv', 'post', 'normal');  // 讨论
    remove_meta_box('commentsdiv', 'post', 'normal');       // 评论
    remove_meta_box('slugdiv', 'post', 'normal');           // 别名
}, 20);

// 仪表盘清理
add_action('wp_dashboard_setup', function() {
    remove_meta_box('dashboard_quick_press', 'dashboard', 'side');    // 快速草稿
    remove_meta_box('dashboard_primary', 'dashboard', 'side');        // WordPress 新闻
    remove_meta_box('dashboard_secondary', 'dashboard', 'side');      // 其他新闻
    remove_meta_box('dashboard_site_health', 'dashboard', 'normal');  // 站点健康
});

// 分类编辑页隐藏「描述」字段
add_action('admin_head', function() {
    $screen = get_current_screen();
    if (!$screen) return;
    if ($screen->taxonomy === 'category') {
        echo '<style>.term-description-wrap { display: none !important; }</style>';
    }
});


// 设置页面
add_action('admin_menu', function () {
    add_menu_page('AIGC 内容站', 'AIGC 内容站', 'manage_options', 'aigc-seo', 'aigc_seo_settings_page', 'dashicons-chart-area', 58);
    add_submenu_page('aigc-seo', 'SEO 设置', 'SEO 设置', 'manage_options', 'aigc-seo', 'aigc_seo_settings_page');
    add_submenu_page('aigc-seo', '系统状态', '系统状态', 'manage_options', 'aigc-seo-status', 'aigc_seo_status_page');
    add_submenu_page('aigc-seo', '作者管理', '作者管理', 'manage_options', 'aigc-seo-authors', 'aigc_seo_authors_page');
});
add_action('admin_init', function () {
    register_setting('aigc_seo_settings', 'aigc_site_url', ['sanitize_callback' => 'esc_url_raw']);
    register_setting('aigc_seo_settings', 'aigc_publisher_name', ['sanitize_callback' => 'sanitize_text_field']);
    register_setting('aigc_seo_settings', 'aigc_publisher_url', ['sanitize_callback' => 'esc_url_raw']);
    register_setting('aigc_seo_settings', 'aigc_dofollow_whitelist', ['sanitize_callback' => 'aigc_sanitize_domain_whitelist']);
    register_setting('aigc_seo_settings', 'aigc_robots_txt', ['sanitize_callback' => 'sanitize_textarea_field']);
    if (current_user_can('unfiltered_html')) {
        register_setting('aigc_seo_settings', 'aigc_head_code');
        register_setting('aigc_seo_settings', 'aigc_footer_code');
    }
});
function aigc_seo_settings_page() {
    $robots = get_option('aigc_robots_txt', '');
    $can_edit_code = current_user_can('unfiltered_html');
    ?>
    <div class="wrap">
        <h1>SEO 设置</h1>
        <div class="aigc-settings-note">本插件负责管理 canonical、meta description、robots、sitemap 和 JSON-LD 输出。请避免在其他插件中重复启用同类 SEO 输出。</div>
        <?php if ($robots && preg_match('/Disallow:\s*\/\s*$/mi', $robots)) : ?>
            <div class="aigc-settings-note aigc-danger-note"><strong>警告：</strong>当前 robots.txt 包含 <code>Disallow: /</code>，可能导致整站不被抓取。</div>
        <?php endif; ?>
        <form method="post" action="options.php">
            <?php settings_fields('aigc_seo_settings'); ?>
            <h2>基本设置</h2>
            <table class="form-table">
                <tr><th>站点 URL</th><td><input type="url" name="aigc_site_url" value="<?php echo esc_attr(get_option('aigc_site_url', 'https://www.aikeld.com')); ?>" class="regular-text"><p class="description">用于 canonical、sitemap 和 JSON-LD 中的 URL 生成。</p></td></tr>
                <tr><th>发布者名称</th><td><input type="text" name="aigc_publisher_name" value="<?php echo esc_attr(get_option('aigc_publisher_name', 'AIKELD')); ?>" class="regular-text"></td></tr>
                <tr><th>发布者 URL</th><td><input type="url" name="aigc_publisher_url" value="<?php echo esc_attr(get_option('aigc_publisher_url', 'https://www.aikeld.com')); ?>" class="regular-text"></td></tr>
            </table>
            <h2>高级设置</h2>
            <p class="description">以下设置影响抓取、外链策略和全局自定义代码，仅在必要时修改。</p>
            <table class="form-table">
                <tr><th>Dofollow 白名单</th><td><textarea name="aigc_dofollow_whitelist" rows="5" class="large-text code" placeholder="每行一个域名，例如 aikeld.com"><?php echo esc_textarea(get_option('aigc_dofollow_whitelist', '')); ?></textarea><p class="description">未命中白名单的外链将自动添加 nofollow。</p></td></tr>
                <tr><th>Robots.txt</th><td><textarea name="aigc_robots_txt" rows="10" class="large-text code" placeholder="留空使用默认规则"><?php echo esc_textarea($robots); ?></textarea><p class="description">留空则使用默认规则。除非需要主动阻止抓取，否则不要使用 Disallow: /。</p></td></tr>
                <?php if ($can_edit_code) : ?>
                    <tr><th>Head 自定义代码</th><td><textarea name="aigc_head_code" rows="5" class="large-text code" placeholder="统计代码或验证代码"><?php echo esc_textarea(get_option('aigc_head_code', '')); ?></textarea><p class="description">输出在 </head> 之前，仅使用可信代码。</p></td></tr>
                    <tr><th>Footer 自定义代码</th><td><textarea name="aigc_footer_code" rows="5" class="large-text code" placeholder="客服脚本或广告代码"><?php echo esc_textarea(get_option('aigc_footer_code', '')); ?></textarea><p class="description">输出在 </body> 之前，仅使用可信代码。</p></td></tr>
                <?php else : ?>
                    <tr><th>自定义代码</th><td><p class="description">当前用户无权编辑 Head/Footer 自定义代码。</p></td></tr>
                <?php endif; ?>
            </table>
            <h2>安全设置</h2>
            <p class="description">后台登录入口由宝塔面板的<strong>访问限制</strong>功能保护（HTTP Basic Auth）。<br>如需修改密码，请到宝塔 → 网站 → 你的站点 → 设置 → 访问限制 中管理。</p>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}

function aigc_seo_status_page() {
    $items = aigc_seo_status_items();
    $content_items = aigc_seo_content_status_items();
    $guide = get_category_by_slug('guide');
    $insight = get_category_by_slug('insight');
    $site_url = rtrim(get_option('aigc_site_url', home_url()), '/');
    $default_robots = "User-agent: *\nAllow: /\nDisallow: /wp-admin/\nDisallow: /wp-includes/\nDisallow: /wp-json/\nDisallow: /wp-login.php\nDisallow: /xmlrpc.php\nDisallow: /?p=\nDisallow: /tag/\nDisallow: /author/\nDisallow: /feed/\n\nSitemap: " . $site_url . "/sitemap.xml\n";
    ?>
    <div class="wrap">
        <h1>AIGC 系统状态</h1>
        <p>用于检查内容站运行前提和 SEO/GEO 输出边界。</p>
        <?php if (!empty($_GET['created'])) : ?>
            <div class="notice notice-success"><p>已检查并创建必要分类。</p></div>
        <?php endif; ?>
        <table class="widefat striped aigc-status-table">
            <thead><tr><th class="aigc-status-label-col">检查项</th><th class="aigc-status-state-col">状态</th><th>说明</th></tr></thead>
            <tbody>
                <?php foreach ($items as $item) : ?>
                    <tr>
                        <td><?php echo esc_html($item['label']); ?></td>
                        <td class="<?php echo $item['ok'] ? 'status-ok' : 'status-bad'; ?>"><?php echo $item['ok'] ? '正常' : '需处理'; ?></td>
                        <td><?php echo esc_html($item['value']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <h2>内容结构健康</h2>
        <table class="widefat striped aigc-status-table">
            <thead><tr><th class="aigc-status-label-col">检查项</th><th class="aigc-status-state-col">状态</th><th>说明</th></tr></thead>
            <tbody>
                <?php foreach ($content_items as $item) : ?>
                    <tr>
                        <td><?php echo esc_html($item['label']); ?></td>
                        <td class="<?php echo $item['ok'] ? 'status-ok' : 'status-bad'; ?>"><?php echo $item['ok'] ? '正常' : '需处理'; ?></td>
                        <td><?php echo esc_html($item['value']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php if (!$guide || !$insight) : ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="aigc-inline-form">
                <?php wp_nonce_field('aigc_create_required_categories'); ?>
                <input type="hidden" name="action" value="aigc_create_required_categories">
                <?php submit_button('一键创建 guide / insight 分类', 'secondary', 'submit', false); ?>
            </form>
        <?php endif; ?>

        <div class="aigc-settings-note"><strong>Sitemap：</strong><a href="<?php echo esc_url($site_url . '/sitemap.xml'); ?>" target="_blank" rel="noopener"><?php echo esc_html($site_url . '/sitemap.xml'); ?></a></div>
        <div class="aigc-settings-note"><strong>固定链接提醒：</strong>首次安装、修改分类或重写规则后，请到 <code>设置 → 固定链接</code> 点击保存一次，刷新 WordPress 重写规则。</div>
        <h2>默认 Robots 预览</h2>
        <textarea class="large-text code" rows="10" readonly><?php echo esc_textarea($default_robots); ?></textarea>
    </div>
    <?php
}

// ==================== 作者管理页面 ====================

function aigc_seo_authors_page() {
    $authors = AIGC_Author_Fields::get_all();
    ?>
    <div class="wrap">
        <h1>作者管理</h1>
        <p class="description">维护文章署名使用的作者信息。作者独立于 WordPress 用户，每个文章选择一位作者。</p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="aigc-authors-form">
            <?php wp_nonce_field('aigc_save_authors', 'aigc_authors_nonce'); ?>
            <input type="hidden" name="action" value="aigc_save_authors">
            <table class="widefat striped" id="aigc-authors-table" style="margin-bottom:12px">
                <thead>
                    <tr>
                        <th style="width:140px">名称 <span style="color:#b32d2e">*</span></th>
                        <th style="width:160px">职位 / 擅长领域</th>
                        <th>成就</th>
                        <th style="width:60px">操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($authors)): ?>
                    <tr class="aigc-no-authors"><td colspan="4" style="text-align:center;color:#999;padding:20px">暂无作者，点击下方按钮添加。</td></tr>
                    <?php else: ?>
                    <?php foreach ($authors as $i => $a): ?>
                    <tr>
                        <td><input type="text" name="authors[<?php echo $i; ?>][name]" value="<?php echo esc_attr($a['name']); ?>" class="regular-text" required></td>
                        <td><input type="text" name="authors[<?php echo $i; ?>][title]" value="<?php echo esc_attr($a['title'] ?? ''); ?>" class="regular-text"></td>
                        <td><input type="text" name="authors[<?php echo $i; ?>][achievements]" value="<?php echo esc_attr($a['achievements'] ?? ''); ?>" class="regular-text" style="width:100%"></td>
                        <td><input type="hidden" name="authors[<?php echo $i; ?>][id]" value="<?php echo esc_attr($a['id']); ?>"><button type="button" class="button aigc-delete-author">删除</button></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
            <button type="button" class="button" id="aigc-add-author">添加作者</button>
            <?php submit_button('保存', 'primary', 'submit', false); ?>
        </form>
        <p class="description" style="margin-top:8px">名称必填。保存后作者可在文章编辑页的下拉框中选择。</p>
    </div>
    <script>
    (function(){
        var table = document.getElementById('aigc-authors-table').tBodies[0];
        function reindex(){ var rows=table.querySelectorAll('tr:not(.aigc-no-authors)'); rows.forEach(function(r,i){r.querySelectorAll('input').forEach(function(inp){var n=inp.name;inp.name=n.replace(/authors\[\d+\]/, 'authors['+i+']')})}) }
        document.getElementById('aigc-add-author').addEventListener('click',function(){
            var noRow=table.querySelector('.aigc-no-authors'); if(noRow) noRow.remove();
            var idx=table.querySelectorAll('tr:not(.aigc-no-authors)').length;
            var tr=document.createElement('tr');
            tr.innerHTML='<td><input type="text" name="authors['+idx+'][name]" class="regular-text" required></td><td><input type="text" name="authors['+idx+'][title]" class="regular-text"></td><td><input type="text" name="authors['+idx+'][achievements]" class="regular-text" style="width:100%"></td><td><input type="hidden" name="authors['+idx+'][id]" value=""><button type="button" class="button aigc-delete-author">删除</button></td>';
            table.appendChild(tr);
            tr.querySelector('.aigc-delete-author').addEventListener('click',function(){ tr.remove(); reindex(); if(table.querySelectorAll('tr:not(.aigc-no-authors)').length===0) table.innerHTML='<tr class="aigc-no-authors"><td colspan="4" style="text-align:center;color:#999;padding:20px">暂无作者，点击下方按钮添加。</td></tr>' });
        });
        table.addEventListener('click',function(e){ if(e.target.classList.contains('aigc-delete-author')){ var tr=e.target.closest('tr'); tr.remove(); reindex(); if(table.querySelectorAll('tr:not(.aigc-no-authors)').length===0) table.innerHTML='<tr class="aigc-no-authors"><td colspan="4" style="text-align:center;color:#999;padding:20px">暂无作者，点击下方按钮添加。</td></tr>' } });
    })();
    </script>
    <?php
}

add_action('admin_post_aigc_save_authors', function() {
    check_admin_referer('aigc_save_authors', 'aigc_authors_nonce');
    if (!current_user_can('manage_options')) wp_die('Forbidden');

    $input = $_POST['authors'] ?? [];
    $authors = [];
    foreach ($input as $row) {
        $name = trim(sanitize_text_field($row['name'] ?? ''));
        if (empty($name)) continue;
        $id = !empty($row['id']) ? sanitize_text_field($row['id']) : wp_generate_password(12, false, false);
        $authors[] = [
            'id'           => $id,
            'name'         => $name,
            'title'        => sanitize_text_field($row['title'] ?? ''),
            'achievements' => sanitize_textarea_field($row['achievements'] ?? ''),
        ];
    }
    AIGC_Author_Fields::save_all($authors);

    wp_safe_redirect(admin_url('admin.php?page=aigc-seo-authors&saved=1'));
    exit;
});

// ==================== 自定义 Head/Footer 代码输出 ====================
add_action('wp_head', function() {
    $code = get_option('aigc_head_code', '');
    if (!empty(trim($code))) echo $code . "\n";
}, 99);
add_action('wp_footer', function() {
    $code = get_option('aigc_footer_code', '');
    if (!empty(trim($code))) echo $code . "\n";
}, 99);

// AJAX: icon preview
add_action('wp_ajax_aigc_icon_preview', function() {
    check_ajax_referer('aigc_icon_preview');
    if (!current_user_can('manage_categories')) wp_die('Forbidden');
    $key = sanitize_text_field($_GET['icon'] ?? '');
    echo AIGC_Icon_Library::get_svg($key, 32);
    wp_die();
});

function aigc_sanitize_domain_whitelist($value) {
    $lines = preg_split('/\r\n|\r|\n/', (string) $value);
    $domains = [];
    foreach ($lines as $line) {
        $domain = strtolower(trim($line));
        $domain = preg_replace('#^https?://#', '', $domain);
        $domain = preg_replace('#/.*$#', '', $domain);
        $domain = preg_replace('/[^a-z0-9.-]/', '', $domain);
        $domain = trim($domain, '.-');
        if ($domain && strpos($domain, '.') !== false) $domains[] = $domain;
    }
    return implode("\n", array_values(array_unique($domains)));
}
