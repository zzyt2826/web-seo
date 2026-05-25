<?php
/**
 * 安全守卫 - WordPress 安全加固
 *
 * 登录入口由 Nginx auth_basic 保护（宝塔 → 网站 → 设置 → 访问限制）。
 * 本类处理 WordPress 层残余安全加固。
 */

class AIGC_Security_Guard {

    private static $instance = null;

    public static function init() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('init', [$this, 'register_rewrites'], 2);
        add_action('template_redirect', [$this, 'handle_xhr_route'], 1);

        add_filter('xmlrpc_enabled', '__return_false');
        add_filter('rest_authentication_errors', [$this, 'restrict_rest_api']);
        add_filter('login_errors', [$this, 'hide_login_errors']);
        add_filter('the_generator', '__return_empty_string');
    }

    // ==================== AJAX 入口重写 ====================

    public function register_rewrites() {
        add_rewrite_rule('xhr/?$', 'index.php?aigc_security=xhr', 'top');
    }

    public function handle_xhr_route() {
        if (get_query_var('aigc_security') === 'xhr') {
            if (!defined('DOING_AJAX')) {
                define('DOING_AJAX', true);
            }
            require ABSPATH . 'wp-admin/admin-ajax.php';
            exit;
        }
    }

    // ==================== REST API 限制 ====================

    public function restrict_rest_api($errors) {
        if (is_user_logged_in()) return $errors;

        $uri = $_SERVER['REQUEST_URI'] ?? '';
        if (preg_match('#/wp/v2/(users|posts|pages|comments|media)#i', $uri)) {
            return new \WP_Error('rest_forbidden', '访问受限。', ['status' => 401]);
        }

        return $errors;
    }

    // ==================== 登录错误隐藏 ====================

    public function hide_login_errors($error) {
        return '登录信息有误，请检查后重试。';
    }
}

// 注册自定义 query vars（/xhr/ 路由需要）
add_filter('query_vars', function($vars) {
    $vars[] = 'aigc_security';
    return $vars;
});

// 自动初始化
add_action('plugins_loaded', ['AIGC_Security_Guard', 'init'], 5);
