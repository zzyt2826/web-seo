<?php
class AIGC_Author_Fields {

    const OPTION_KEY = 'aigc_authors';

    public function __construct() {
        // 作者信息在 作者管理 页面维护，文章编辑时从下拉列表选择
    }

    // ==================== 数据存取 ====================

    public static function get_all() {
        $raw = get_option(self::OPTION_KEY, '');
        $authors = json_decode($raw, true);
        return is_array($authors) ? $authors : [];
    }

    public static function get_by_id($author_id) {
        foreach (self::get_all() as $a) {
            if (($a['id'] ?? '') === $author_id) return $a;
        }
        return null;
    }

    public static function save_all($authors) {
        update_option(self::OPTION_KEY, wp_json_encode(array_values($authors), JSON_UNESCAPED_UNICODE));
    }

    // ==================== JSON-LD Schema ====================

    public static function get_author_schema($post_id) {
        $author_id = get_post_meta($post_id, '_aigc_author_id', true);
        if (empty($author_id)) return null;

        $author = self::get_by_id($author_id);
        if (!$author) return null;

        $schema = [
            '@type' => 'Person',
            'name'  => $author['name'],
        ];
        if (!empty($author['title']))        $schema['jobTitle']    = $author['title'];
        if (!empty($author['achievements'])) $schema['description'] = $author['achievements'];

        return $schema;
    }

    // ==================== 文章数据导出（供前台调用） ====================

    public static function get_article_author_data($post_id) {
        $author_id = get_post_meta($post_id, '_aigc_author_id', true);
        $author = $author_id ? self::get_by_id($author_id) : null;
        return [
            'author_name'         => $author['name'] ?? '',
            'author_title'        => $author['title'] ?? '',
            'author_achievements' => $author['achievements'] ?? '',
        ];
    }
}
