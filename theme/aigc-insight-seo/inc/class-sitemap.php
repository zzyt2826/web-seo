<?php
class AIGC_Sitemap {
    private $plugin;

    public function __construct($plugin) {
        $this->plugin = $plugin;

        // 禁用 WordPress 默认 sitemap
        add_filter('wp_sitemaps_enabled', '__return_false');

        // 拦截 /sitemap.xml 和子 sitemap
        add_action('template_redirect', [$this, 'handle_request']);
        add_action('init', [$this, 'add_rewrite_rules']);
        add_filter('query_vars', [$this, 'add_query_vars']);
    }

    public function add_rewrite_rules() {
        add_rewrite_rule('sitemap\.xml$', 'index.php?aigc_sitemap=index', 'top');
        add_rewrite_rule('sitemap-articles\.xml$', 'index.php?aigc_sitemap=articles', 'top');
        add_rewrite_rule('sitemap-topics\.xml$', 'index.php?aigc_sitemap=topics', 'top');
        add_rewrite_rule('sitemap-categories\.xml$', 'index.php?aigc_sitemap=categories', 'top');
    }

    public function add_query_vars($vars) {
        $vars[] = 'aigc_sitemap';
        return $vars;
    }

    public function handle_request() {
        $type = get_query_var('aigc_sitemap');
        if (!$type) return;

        header('Content-Type: application/xml; charset=UTF-8');
        header('X-Robots-Tag: noindex');

        switch ($type) {
            case 'index':
                echo $this->build_index();
                break;
            case 'articles':
                echo $this->build_articles();
                break;
            case 'topics':
                echo $this->build_topics();
                break;
            case 'categories':
                echo $this->build_categories();
                break;
            default:
                status_header(404);
                echo '<?xml version="1.0" encoding="UTF-8"?><error>Not found</error>';
        }
        exit;
    }

    private function build_index() {
        $site_url = rtrim($this->plugin->get_site_url(), '/');
        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

        // 文章 sitemap
        $latest_post = get_posts(['posts_per_page' => 1, 'orderby' => 'modified', 'order' => 'DESC', 'post_status' => 'publish']);
        $xml .= '<sitemap>';
        $xml .= '<loc>' . $site_url . '/sitemap-articles.xml</loc>';
        if ($latest_post) {
            $xml .= '<lastmod>' . get_the_modified_date('c', $latest_post[0]->ID) . '</lastmod>';
        }
        $xml .= '</sitemap>' . "\n";

        // 话题 sitemap
        $xml .= '<sitemap>';
        $xml .= '<loc>' . $site_url . '/sitemap-topics.xml</loc>';
        $xml .= '</sitemap>' . "\n";

        // 分类 sitemap
        $xml .= '<sitemap>';
        $xml .= '<loc>' . $site_url . '/sitemap-categories.xml</loc>';
        $xml .= '</sitemap>' . "\n";

        $xml .= '</sitemapindex>';
        return $xml;
    }

    private function build_articles() {
        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

        // 首页
        $xml .= '<url>';
        $xml .= '<loc>' . $this->plugin->get_blog_url() . '</loc>';
        $xml .= '<changefreq>daily</changefreq>';
        $xml .= '<priority>1.0</priority>';
        $xml .= '</url>' . "\n";

        // 所有已发布文章
        $posts = get_posts([
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'orderby'        => 'date',
            'order'          => 'DESC',
        ]);

        foreach ($posts as $post) {
            $url = $this->plugin->get_article_url($post->ID);
            if (!$url) continue;
            $lastmod = get_the_modified_date('c', $post->ID);
            $xml .= '<url>';
            $xml .= '<loc>' . esc_url($url) . '</loc>';
            $xml .= '<lastmod>' . $lastmod . '</lastmod>';
            $xml .= '<changefreq>monthly</changefreq>';
            $xml .= '<priority>0.8</priority>';
            $xml .= '</url>' . "\n";
        }

        $xml .= '</urlset>';
        return $xml;
    }

    private function build_topics() {
        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

        $terms = get_terms([
            'taxonomy'   => 'post_tag',
            'hide_empty' => true,
        ]);

        if (!is_wp_error($terms)) {
            foreach ($terms as $term) {
                $html = get_term_meta($term->term_id, '_aigc_html_content', true);
                if (!trim($html)) continue;
                $url = $this->plugin->get_topic_url($term->term_id);
                if (!$url) continue;
                $lastmod = $this->get_term_lastmod($term->term_id);
                $xml .= '<url>';
                $xml .= '<loc>' . esc_url($url) . '</loc>';
                if ($lastmod) $xml .= '<lastmod>' . esc_html($lastmod) . '</lastmod>';
                $xml .= '<changefreq>weekly</changefreq>';
                $xml .= '<priority>0.7</priority>';
                $xml .= '</url>' . "\n";
            }
        }

        $xml .= '</urlset>';
        return $xml;
    }

    private function build_categories() {
        $site_url = rtrim($this->plugin->get_site_url(), '/');
        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

        $slugs = ['guide', 'insight'];
        foreach ($slugs as $slug) {
            $cat = get_category_by_slug($slug);
            if (!$cat || intval($cat->count) <= 0) continue;
            $xml .= '<url>';
            $xml .= '<loc>' . esc_url($site_url . '/' . $slug . '/') . '</loc>';
            $lastmod = $this->get_category_lastmod($cat->term_id);
            if ($lastmod) $xml .= '<lastmod>' . esc_html($lastmod) . '</lastmod>';
            $xml .= '<changefreq>daily</changefreq>';
            $xml .= '<priority>0.9</priority>';
            $xml .= '</url>' . "\n";
        }

        $xml .= '</urlset>';
        return $xml;
    }

    private function get_term_lastmod($term_id) {
        $posts = get_posts([
            'tag_id'         => $term_id,
            'posts_per_page' => 1,
            'post_status'    => 'publish',
            'orderby'        => 'modified',
            'order'          => 'DESC',
        ]);
        return $posts ? get_the_modified_date('c', $posts[0]->ID) : '';
    }

    private function get_category_lastmod($cat_id) {
        $posts = get_posts([
            'cat'            => $cat_id,
            'posts_per_page' => 1,
            'post_status'    => 'publish',
            'orderby'        => 'modified',
            'order'          => 'DESC',
        ]);
        return $posts ? get_the_modified_date('c', $posts[0]->ID) : '';
    }
}
