<?php
defined('ABSPATH') || exit;

// Check plugin dependency
add_action('after_setup_theme', function() {
    if (!function_exists('aigc_seo')) {
        add_action('admin_notices', function() {
            echo '<div class="notice notice-error"><p>AIGC Insight 主题需要 <strong>AIGC Insight SEO</strong> 插件。请先激活插件。</p></div>';
        });
    }
});

// Theme supports
add_action('after_setup_theme', function() {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
});

// Helper
class AIGC_Theme_Fallback {
    public $content;

    public function __construct() {
        $this->content = $this;
    }

    public function get_config($key, $default = null) {
        if ($key === 'site_url') return home_url();
        if ($key === 'publisher_name') return get_bloginfo('name') ?: $default;
        return $default;
    }

    public function get_article_data($post_id) { return ['html' => '', 'headline' => get_the_title($post_id), 'author_name' => '', 'author_title' => '', 'author_achievements' => '']; }
    public function get_topic_data($term_id) { $term = get_term($term_id); return ['headline' => ($term && !is_wp_error($term)) ? $term->name : '']; }
    public function get_topic_content($term_id) { return ''; }
    public function get_jsonld() { return ''; }
    public function get_breadcrumbs() { return []; }
    public function render_breadcrumbs() { return ''; }
    public function get_related_posts($post_id, $limit = 6) { return []; }
    public function get_adjacent_post($post_id, $previous = true) { return null; }
    public function get_random_posts($exclude_id, $limit = 6) { return []; }
    public function extract_toc($html) { return []; }
    public function get_sorted_topics() { return []; }
    public function sanitize_content_html($html) { return wp_kses_post($html); }
    public function apply_outbound_link_policy($html) { return $html; }
    public function auto_link_tags($html, $post_id) { return $html; }
    public function get_category_url($slug) { return home_url('/' . trim($slug, '/') . '/'); }
    public function get_article_url($post_id) { return get_permalink($post_id); }
    public function get_topic_url($term_id) { return get_tag_link($term_id); }
    public function render_topic_icon($term_or_id, $size = 40) { return ''; }
}

function aigc() {
    if (function_exists('aigc_seo')) {
        $instance = aigc_seo();
        if ($instance) return $instance;
    }
    static $fallback = null;
    if ($fallback === null) $fallback = new AIGC_Theme_Fallback();
    return $fallback;
}

// Title filter
add_filter('document_title_parts', function($title) {
    if (is_single()) {
        $data = aigc()->get_article_data(get_the_ID());
        if (!empty($data['headline'])) $title['title'] = $data['headline'];
    } elseif (is_tag()) {
        $data = aigc()->get_topic_data(get_queried_object_id());
        if (!empty($data['headline'])) $title['title'] = $data['headline'];
    }
    return $title;
});

add_filter('document_title_separator', function() { return '-'; });

// 防止 WordPress 将 title 中的 - 转为 &#8211; (en-dash)
add_filter('document_title', function($title) {
    return str_replace('&#8211;', '-', $title);
});

// Enqueue styles/scripts
add_action('wp_enqueue_scripts', function() {
    $v = '2.3.0';
    $base = get_template_directory_uri() . '/assets/';
    wp_enqueue_style('aigc-main', $base . 'css/style.css', [], $v);

    if (is_single()) {
        wp_enqueue_style('aigc-article', $base . 'css/article.css', ['aigc-main'], $v);
    }
    if (is_tag()) {
        wp_enqueue_style('aigc-encyclopedia', $base . 'css/encyclopedia.css', ['aigc-main'], $v);
    }
    if (is_404()) {
        wp_enqueue_style('aigc-error', $base . 'css/error.css', ['aigc-main'], $v);
    }

    wp_enqueue_script('aigc-common', $base . 'js/common.js', [], $v, true);
    $aigc = function_exists('aigc') ? aigc() : null;
    $site_url = $aigc ? $aigc->get_config('site_url', home_url()) : home_url();
    $dofollow_whitelist = $aigc ? $aigc->get_config('dofollow_whitelist', '') : '';
    $dofollow_domains = array_filter(array_map('trim', explode("\n", $dofollow_whitelist)));
    wp_localize_script('aigc-common', 'aigcAjax', [
        'url' => home_url('/xhr/'),
        'nonce' => wp_create_nonce('aigc_interaction'),
        'siteHost' => wp_parse_url($site_url, PHP_URL_HOST),
        'dofollowDomains' => array_values($dofollow_domains),
    ]);
});

// Rewrite rules
add_action('init', function() {
    // 文章: /guide/123.html, /insight/123.html（兼容带尾斜杠）
    add_rewrite_rule('guide/([0-9]+)\.html/?$', 'index.php?p=$matches[1]', 'top');
    add_rewrite_rule('insight/([0-9]+)\.html/?$', 'index.php?p=$matches[1]', 'top');
    // 分类列表: /guide/, /insight/ + 分页
    add_rewrite_rule('guide/page/([0-9]+)/?$', 'index.php?aigc_cat=guide&paged=$matches[1]', 'top');
    add_rewrite_rule('guide/?$', 'index.php?aigc_cat=guide', 'top');
    add_rewrite_rule('insight/page/([0-9]+)/?$', 'index.php?aigc_cat=insight&paged=$matches[1]', 'top');
    add_rewrite_rule('insight/?$', 'index.php?aigc_cat=insight', 'top');
    // 话题: /s/{slug}/
    add_rewrite_rule('s/([^/]+)/?$', 'index.php?tag=$matches[1]', 'top');
});

// 禁止 WordPress 给 .html 结尾的 URL 追加尾斜杠
add_filter('redirect_canonical', function($redirect_url, $requested_url) {
    if (preg_match('/\.html\/?$/', $requested_url)) {
        // 如果是 .html/ 带斜杠访问，301 到不带斜杠的版本
        if (preg_match('/\.html\/$/', $requested_url)) {
            return preg_replace('/\.html\/$/', '.html', $requested_url);
        }
        return false; // .html 不带斜杠，不做任何跳转
    }
    return $redirect_url;
}, 10, 2);

add_filter('query_vars', function($vars) {
    $vars[] = 'aigc_cat';
    return $vars;
});

// 分类列表页模板路由
add_filter('template_include', function($template) {
    $cat_slug = get_query_var('aigc_cat');
    if ($cat_slug && in_array($cat_slug, ['guide', 'insight'])) {
        return get_template_directory() . '/category.php';
    }
    return $template;
});

// Disable WP default canonical (we output our own)
remove_action('wp_head', 'rel_canonical');

// 清理 <head> 无用标签
remove_action('wp_head', 'wp_generator');
remove_action('wp_head', 'wp_shortlink_wp_head', 10);
remove_action('wp_head', 'rest_output_link_wp_head', 10);
remove_action('wp_head', 'wp_oembed_add_discovery_links');
remove_action('wp_head', 'wp_oembed_add_host_js');
remove_action('wp_head', 'feed_links', 2);
remove_action('wp_head', 'feed_links_extra', 3);
remove_action('wp_head', 'rsd_link');
remove_action('wp_head', 'wlwmanifest_link');

// 禁用 Emoji 脚本和样式
remove_action('wp_head', 'print_emoji_detection_script', 7);
remove_action('wp_print_styles', 'print_emoji_styles');
remove_action('admin_print_scripts', 'print_emoji_detection_script');
remove_action('admin_print_styles', 'print_emoji_styles');
add_filter('emoji_svg_url', '__return_false');

// 移除古腾堡 Block Editor 注入的内联 CSS
add_action('wp_enqueue_scripts', function() {
    wp_dequeue_style('wp-block-library');
    wp_dequeue_style('wp-block-library-theme');
    wp_dequeue_style('classic-theme-styles');
    wp_dequeue_style('global-styles');
}, 100);

// 彻底移除 global-styles
remove_action('wp_enqueue_scripts', 'wp_enqueue_global_styles');
remove_action('wp_body_open', 'wp_global_styles_render_svg_filters');

// 禁用 WordPress 全局样式和 SVG 滤镜（WP 6.1+）
add_action('after_setup_theme', function() {
    remove_theme_support('core-block-patterns');
    remove_action('wp_footer', 'wp_enqueue_global_styles', 1);
});
