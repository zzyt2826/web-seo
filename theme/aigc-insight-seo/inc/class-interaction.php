<?php
class AIGC_Interaction {

    public function __construct() {
        add_action('wp_ajax_aigc_track_view', [$this, 'track_view']);
        add_action('wp_ajax_nopriv_aigc_track_view', [$this, 'track_view']);
        add_action('wp_ajax_aigc_toggle_like', [$this, 'toggle_like']);
        add_action('wp_ajax_nopriv_aigc_toggle_like', [$this, 'toggle_like']);

        // 文章发布时自动生成基础值
        add_action('transition_post_status', [$this, 'init_base_stats'], 10, 3);
    }

    /**
     * 文章首次发布时，基于内容长度生成合理的基础互动数据
     */
    public function init_base_stats($new_status, $old_status, $post) {
        if ($new_status !== 'publish' || $old_status === 'publish') return;
        if ($post->post_type !== 'post') return;
        // 只在未设置过基础值时初始化
        if (get_post_meta($post->ID, '_aigc_base_views', true)) return;

        $html = get_post_meta($post->ID, '_aigc_html_content', true);
        $len = mb_strlen(strip_tags($html ?: $post->post_content));

        // 根据内容长度生成基础值：长文 > 短文
        $seed = crc32($post->ID . $post->post_date);
        mt_srand($seed);  // 可重复的随机数，同一篇文章总是生成相同的基础值

        if ($len > 3000) {
            $base_views = mt_rand(400, 900);
        } elseif ($len > 1500) {
            $base_views = mt_rand(200, 500);
        } else {
            $base_views = mt_rand(100, 300);
        }
        $base_likes = mt_rand(intval($base_views * 0.03), intval($base_views * 0.08));

        update_post_meta($post->ID, '_aigc_base_views', $base_views);
        update_post_meta($post->ID, '_aigc_base_likes', $base_likes);
    }

    public function track_view() {
        check_ajax_referer('aigc_interaction');
        $id = intval($_POST['id'] ?? 0);
        $type = sanitize_text_field($_POST['type'] ?? 'post');
        if (!$this->is_valid_target($id, $type)) wp_send_json_error();
        // 同一浏览器同一内容 24h 内只计一次
        $cookie_key = 'aigc_v_' . $type . '_' . $id;
        if (isset($_COOKIE[$cookie_key])) {
            $views = ($type === 'term') ? intval(get_term_meta($id, '_aigc_views', true)) : intval(get_post_meta($id, '_aigc_views', true));
            wp_send_json_success(['views' => $views]);
            return;
        }
        $this->set_interaction_cookie($cookie_key, time() + 86400);
        if ($type === 'term') {
            $views = intval(get_term_meta($id, '_aigc_views', true));
            update_term_meta($id, '_aigc_views', $views + 1);
        } else {
            $views = intval(get_post_meta($id, '_aigc_views', true));
            update_post_meta($id, '_aigc_views', $views + 1);
        }
        wp_send_json_success(['views' => $views + 1]);
    }

    public function toggle_like() {
        check_ajax_referer('aigc_interaction');
        $id = intval($_POST['id'] ?? 0);
        $type = sanitize_text_field($_POST['type'] ?? 'post');
        if (!$this->is_valid_target($id, $type)) wp_send_json_error();
        // 同一浏览器同一内容只允许点赞一次
        $cookie_key = 'aigc_l_' . $type . '_' . $id;
        if (isset($_COOKIE[$cookie_key])) {
            wp_send_json_error(['message' => 'already_liked']);
            return;
        }
        $this->set_interaction_cookie($cookie_key, time() + 86400 * 365);
        if ($type === 'term') {
            $likes = intval(get_term_meta($id, '_aigc_likes', true));
            update_term_meta($id, '_aigc_likes', $likes + 1);
        } else {
            $likes = intval(get_post_meta($id, '_aigc_likes', true));
            update_post_meta($id, '_aigc_likes', $likes + 1);
        }
        wp_send_json_success(['likes' => $likes + 1]);
    }

    /**
     * 获取阅读量（基础值 + 真实增量）
     */
    public static function get_views($id, $type = 'post') {
        if ($type === 'term') {
            return intval(get_term_meta($id, '_aigc_views', true));
        }
        $real = intval(get_post_meta($id, '_aigc_views', true));
        $base = intval(get_post_meta($id, '_aigc_base_views', true));
        return $base + $real;
    }

    /**
     * 获取点赞量（基础值 + 真实增量）
     */
    public static function get_likes($id, $type = 'post') {
        if ($type === 'term') {
            return intval(get_term_meta($id, '_aigc_likes', true));
        }
        $real = intval(get_post_meta($id, '_aigc_likes', true));
        $base = intval(get_post_meta($id, '_aigc_base_likes', true));
        return $base + $real;
    }

    private function is_valid_target($id, $type) {
        if ($type === 'term') {
            $term = get_term($id, 'post_tag');
            return $term && !is_wp_error($term);
        }

        if ($type !== 'post') return false;

        $post = get_post($id);
        return $post && $post->post_type === 'post' && $post->post_status === 'publish';
    }

    private function set_interaction_cookie($key, $expires) {
        $args = [
            'expires' => $expires,
            'path' => defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/',
            'secure' => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ];
        if (defined('COOKIE_DOMAIN') && COOKIE_DOMAIN) {
            $args['domain'] = COOKIE_DOMAIN;
        }
        setcookie($key, '1', $args);
        $_COOKIE[$key] = '1';
    }
}
