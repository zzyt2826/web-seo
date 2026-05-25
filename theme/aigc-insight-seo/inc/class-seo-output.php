<?php
class AIGC_SEO_Output {
    private $plugin;

    public function __construct($plugin) {
        $this->plugin = $plugin;
        add_action('wp_head', [$this, 'output_head'], 1);
    }

    public function output_head() {
        // 404 页面 noindex
        if (is_404()) {
            echo '<meta name="robots" content="noindex, follow">' . "\n";
        }
        $desc = $this->get_meta_description();
        if ($desc) echo '<meta name="description" content="' . esc_attr($desc) . '">' . "\n";
        $canonical = $this->get_canonical();
        if ($canonical) echo '<link rel="canonical" href="' . esc_url($canonical) . '">' . "\n";
        $site_name = $this->plugin->get_config('publisher_name', get_bloginfo('name'));
        echo '<meta property="og:site_name" content="' . esc_attr($site_name) . '">' . "\n";
        echo '<meta property="og:type" content="' . (is_single() ? 'article' : 'website') . '">' . "\n";
        echo '<meta property="og:title" content="' . esc_attr(str_replace('&#8211;', '-', wp_get_document_title())) . '">' . "\n";
        if ($desc) echo '<meta property="og:description" content="' . esc_attr($desc) . '">' . "\n";
        if ($canonical) echo '<meta property="og:url" content="' . esc_url($canonical) . '">' . "\n";
        $og_image = $this->get_og_image();
        if ($og_image) echo '<meta property="og:image" content="' . esc_url($og_image) . '">' . "\n";
        // 文章页：补全 OG 时间和标签
        if (is_single()) {
            $post_id = get_the_ID();
            echo '<meta property="article:published_time" content="' . esc_attr(get_the_date('c', $post_id)) . '">' . "
";
            echo '<meta property="article:modified_time" content="' . esc_attr(get_the_modified_date('c', $post_id)) . '">' . "
";
            $author_data = AIGC_Author_Fields::get_article_author_data($post_id);
            $author_name = $author_data['author_name'] ?? '';
            if ($author_name) echo '<meta property="article:author" content="' . esc_attr($author_name) . '">' . "
";
            $tags = get_the_tags($post_id);
            if ($tags) {
                foreach ($tags as $tag) {
                    echo '<meta property="article:tag" content="' . esc_attr($tag->name) . '">' . "
";
                }
            }
        }
        if (is_tag()) {
            $term_id = get_queried_object_id();
            $topic = $this->plugin->content->get_topic_data($term_id);
            if (!empty($topic['keywords'])) {
                echo '<meta name="keywords" content="' . esc_attr($topic['keywords']) . '">' . "
";
            }
        }
        echo $this->plugin->get_jsonld() . "
";
    }

    private function get_meta_description() {
        // 分类列表页（在 is_home 之前检测）
        $cat_slug = get_query_var('aigc_cat');
        if ($cat_slug) {
            $cat = get_category_by_slug($cat_slug);
            if ($cat) {
                $desc = category_description($cat->term_id);
                return $desc ?: $cat->name . ' - AIGC深度内容与实用工具精选';
            }
        }
        if (is_front_page() || is_home()) return get_bloginfo('description');
        if (is_single()) {
            $desc = get_post_meta(get_the_ID(), '_aigc_description', true);
            return $desc ?: wp_trim_words(get_the_excerpt(), 30, '');
        }
        if (is_tag()) {
            $topic = $this->plugin->content->get_topic_data(get_queried_object_id());
            return $topic['description'] ?? tag_description();
        }
        return '';
    }

    private function get_canonical() {
        // 分类列表页（含分页，在 is_home 之前检测）
        $cat_slug = get_query_var('aigc_cat');
        if ($cat_slug) {
            $base = $this->plugin->get_category_url($cat_slug);
            $paged = max(1, get_query_var('paged', 1));
            return $paged > 1 ? rtrim($base, '/') . '/page/' . $paged . '/' : $base;
        }
        if (is_front_page() || is_home()) return $this->plugin->get_blog_url();
        if (is_single()) return $this->plugin->get_article_url(get_the_ID());
        if (is_tag()) return $this->plugin->get_topic_url(get_queried_object_id());
        return '';
    }

    private function get_og_image() {
        // 文章页：优先特色图
        if (is_single()) {
            $thumb = get_the_post_thumbnail_url(get_the_ID(), 'full');
            if ($thumb) return $thumb;
        }
        // 百科页/分类页/首页：全局默认图
        $default = get_option('aigc_default_og_image', '');
        if ($default) return $default;
        // 最终回退
        return rtrim($this->plugin->get_config('site_url'), '/') . '/assets/default-og.jpg';
    }

    public function get_breadcrumbs() {
        $items = [['name' => '首页', 'url' => $this->plugin->get_blog_url()]];
        if (is_single()) {
            $cats = get_the_category();
            if ($cats) {
                $cat = $cats[0];
                $items[] = ['name' => $cat->name, 'url' => $this->plugin->get_category_url($cat->slug)];
            }
            $items[] = ['name' => '正文', 'url' => ''];
        } elseif (is_tag()) {
            $term = get_queried_object();
            $items[] = ['name' => $term->name, 'url' => $this->plugin->get_topic_url($term->term_id)];
        } elseif (is_page()) {
            $items[] = ['name' => get_the_title(), 'url' => ''];
        }
        return $items;
    }

    public function render_breadcrumbs() {
        $items = $this->get_breadcrumbs();
        $html = '<nav class="breadcrumb" aria-label="面包屑导航">';
        $last = count($items) - 1;
        foreach ($items as $i => $item) {
            if ($i === $last) {
                $html .= '<span class="breadcrumb-item current" aria-current="page">' . esc_html($item['name']) . '</span>';
            } else {
                $html .= '<span class="breadcrumb-item"><a href="' . esc_url($item['url']) . '">' . esc_html($item['name']) . '</a></span>';
            }
        }
        $html .= '</nav>';
        return $html;
    }
}
