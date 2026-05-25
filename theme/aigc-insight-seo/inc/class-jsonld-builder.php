<?php
class AIGC_JsonLD_Builder {
    private $plugin;

    public function __construct($plugin) {
        $this->plugin = $plugin;
    }

    public function get_current_jsonld() {
        // 分类列表页（在 is_home 之前检测，否则 rewrite 后 is_home() 会返回 true）
        $cat_slug = get_query_var('aigc_cat');
        if ($cat_slug) return $this->build_category($cat_slug);
        if (is_front_page() || is_home()) return $this->build_homepage();
        if (is_single()) return $this->build_article(get_the_ID());
        if (is_tag()) return $this->build_topic(get_queried_object_id());
        return '';
    }

    private function build_homepage() {
        $url = $this->plugin->get_blog_url();
        $graph = $this->get_common_graph();
        $graph[] = [
            '@type'       => 'WebPage',
            '@id'         => $url . '#webpage',
            'url'         => $url,
            'name'        => $this->plugin->get_config('publisher_name', get_bloginfo('name')),
            'description' => get_bloginfo('description'),
            'inLanguage'  => 'zh-CN',
            'isPartOf'    => ['@id' => $this->get_website_id()],
            'publisher'   => ['@id' => $this->get_organization_id()],
        ];
        return $this->to_script(['@context' => 'https://schema.org', '@graph' => $this->sanitize_graph($graph)]);
    }

    private function build_article($post_id) {
        $article = $this->plugin->content->get_article_data($post_id);
        $article_url = $this->plugin->get_article_url($post_id);
        $webpage_id = $article_url . '#webpage';
        $article_id = $article_url . '#article';
        $breadcrumb_id = $article_url . '#breadcrumb';

        $headline = $article['headline'] ?? get_the_title($post_id);
        $description = $article['description'] ?? '';

        $main = [
            '@type'            => 'Article',
            '@id'              => $article_id,
            'headline'         => $headline,
            'datePublished'    => get_the_date('c', $post_id),
            'dateModified'     => get_the_modified_date('c', $post_id),
            'author'           => AIGC_Author_Fields::get_author_schema($post_id),
            'publisher'        => ['@id' => $this->get_organization_id()],
            'mainEntityOfPage' => ['@id' => $webpage_id],
            'inLanguage'       => 'zh-CN',
        ];

        if ($description) $main['description'] = $description;

        // image — Google Article 推荐属性
        $thumb = get_the_post_thumbnail_url($post_id, 'full');
        $image = $thumb ?: $this->get_default_image();
        if ($image) $main['image'] = [$image];

        if (!empty($article['citations'])) {
            $main['citation'] = array_map(function($c) {
                return ['@type' => 'CreativeWork', 'name' => $c['name'], 'url' => $c['url']];
            }, $article['citations']);
        }

        // about — 文章关联的话题实体
        $tags = get_the_tags($post_id);
        if ($tags) {
            $main['about'] = array_map(function($t) {
                return ['@type' => 'Thing', 'name' => $t->name, 'url' => $this->plugin->get_topic_url($t->term_id)];
            }, $tags);
        }

        if (!empty($article['mentions'])) {
            $main['mentions'] = $article['mentions'];
        }

        // interactionStatistic（仅有数据时输出）
        $stats = $this->build_interaction_stats($post_id, 'post');
        if ($stats) $main['interactionStatistic'] = $stats;

        // BreadcrumbList – 首页 → 分类 → 文章标题
        $bc_items = [
            ['@type' => 'ListItem', 'position' => 1, 'name' => '首页', 'item' => $this->plugin->get_blog_url()],
        ];
        $cats = get_the_category($post_id);
        if ($cats) {
            $bc_items[] = ['@type' => 'ListItem', 'position' => 2, 'name' => $cats[0]->name, 'item' => $this->plugin->get_category_url($cats[0]->slug)];
            $bc_items[] = ['@type' => 'ListItem', 'position' => 3, 'name' => $article['headline'] ?? get_the_title($post_id), 'item' => $article_url];
        } else {
            $bc_items[] = ['@type' => 'ListItem', 'position' => 2, 'name' => $article['headline'] ?? get_the_title($post_id), 'item' => $article_url];
        }
        $webpage = [
            '@type'       => 'WebPage',
            '@id'         => $webpage_id,
            'url'         => $article_url,
            'name'        => $headline,
            'description' => $description,
            'inLanguage'  => 'zh-CN',
            'isPartOf'    => ['@id' => $this->get_website_id()],
            'publisher'   => ['@id' => $this->get_organization_id()],
            'breadcrumb'  => ['@id' => $breadcrumb_id],
            'mainEntity'  => ['@id' => $article_id],
        ];

        $breadcrumb = ['@type' => 'BreadcrumbList', '@id' => $breadcrumb_id, 'itemListElement' => $bc_items];

        $graph = array_merge($this->get_common_graph(), [$webpage, $main]);
        $this->append_dynamic_modules($graph, $article, $headline);
        $graph[] = $breadcrumb;

        return $this->to_script(['@context' => 'https://schema.org', '@graph' => $this->sanitize_graph($graph)]);
    }

    private function build_topic($term_id) {
        $topic = $this->plugin->content->get_topic_data($term_id);
        $term = get_term($term_id, 'post_tag');
        if (!$term || is_wp_error($term)) return '';
        $topic_url = $this->plugin->get_topic_url($term_id);
        $topic_name = $topic['headline'] ?? $term->name;

        $main = [
            '@type'         => 'CollectionPage',
            'name'          => $topic_name,
            'url'           => $topic_url,
            'inLanguage'    => 'zh-CN',
            'isPartOf'      => ['@type' => 'WebSite', 'name' => $this->plugin->get_config('publisher_name'), 'url' => $this->plugin->get_blog_url()],
            'publisher'     => $this->plugin->get_publisher(),
        ];

        if (!empty($topic['description'])) $main['description'] = $topic['description'];

        if (!empty($topic['definitions'][0]['term']) && !empty($topic['definitions'][0]['text'])) {
            $main['mainEntity'] = [
                '@type' => 'DefinedTerm',
                'name' => $topic['definitions'][0]['term'],
                'description' => $topic['definitions'][0]['text'],
            ];
        } else {
            $main['mainEntity'] = ['@type' => 'Thing', 'name' => $topic_name];
        }

        // interactionStatistic（仅有数据时输出）
        $stats = $this->build_interaction_stats($term_id, 'term');
        if ($stats) $main['interactionStatistic'] = $stats;

        if (!empty($topic['citations'])) {
            $main['citation'] = array_map(function($c) {
                return ['@type' => 'CreativeWork', 'name' => $c['name'], 'url' => $c['url']];
            }, $topic['citations']);
        }

        if (!empty($topic['mentions'])) {
            $main['mentions'] = $topic['mentions'];
        }

        $graph = array_merge($this->get_common_graph(), [$main]);

        $articles = $this->plugin->content->get_topic_articles($term_id, 8);
        if ($articles) {
            $items = [];
            foreach ($articles as $i => $a) {
                $items[] = [
                    '@type'    => 'ListItem',
                    'position' => $i + 1,
                    'item'     => ['@type' => 'Article', 'name' => $a->post_title, 'url' => $this->plugin->get_article_url($a->ID)],
                ];
            }
            $graph[] = ['@type' => 'ItemList', 'name' => $topic_name . '相关内容', 'numberOfItems' => count($items), 'itemListElement' => $items];
        }

        $this->append_dynamic_modules($graph, $topic, $topic_name);

        $graph[] = [
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => '首页', 'item' => $this->plugin->get_blog_url()],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $term->name, 'item' => $topic_url],
            ],
        ];

        return $this->to_script(['@context' => 'https://schema.org', '@graph' => $this->sanitize_graph($graph)]);
    }

    private function build_category($cat_slug) {
        $cat = get_category_by_slug($cat_slug);
        if (!$cat) return '';
        $cat_url = $this->plugin->get_category_url($cat_slug);
        $posts = get_posts([
            'posts_per_page' => 20,
            'post_status'    => 'publish',
            'cat'            => $cat->term_id,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ]);
        $items = [];
        foreach ($posts as $i => $post) {
            $items[] = [
                '@type'    => 'ListItem',
                'position' => $i + 1,
                'item'     => ['@type' => 'Article', 'name' => $post->post_title, 'url' => $this->plugin->get_article_url($post->ID)],
            ];
        }
        $graph = array_merge($this->get_common_graph(), [
            [
                '@type'      => 'CollectionPage',
                'name'       => $cat->name,
                'url'        => $cat_url,
                'inLanguage' => 'zh-CN',
                'isPartOf'   => ['@type' => 'WebSite', 'name' => $this->plugin->get_config('publisher_name'), 'url' => $this->plugin->get_blog_url()],
                'publisher'  => $this->plugin->get_publisher(),
            ],
            [
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => '首页', 'item' => $this->plugin->get_blog_url()],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => $cat->name, 'item' => $cat_url],
                ],
            ],
        ]);
        if (!empty($items)) {
            $graph[] = [
                '@type'           => 'ItemList',
                'name'            => $cat->name . '文章列表',
                'numberOfItems'   => count($items),
                'itemListElement' => $items,
            ];
        }
        return $this->to_script(['@context' => 'https://schema.org', '@graph' => $this->sanitize_graph($graph)]);
    }

    /**
     * 统一附加从 HTML 提取的动态模组（HowTo / FAQ / DefinedTerm / mentions / citations）
     */
    private function append_dynamic_modules(&$graph, $data, $label) {
        if (!empty($data['howto'])) $graph[] = $data['howto'];
        if (!empty($data['faq'])) $graph[] = $data['faq'];
        if (!empty($data['definitions'])) {
            foreach ($data['definitions'] as $def) {
                $dt = ['@type' => 'DefinedTerm', 'name' => $def['term'], 'description' => $def['text']];
                if ($label) $dt['inDefinedTermSet'] = $label;
                $graph[] = $dt;
            }
        }
    }

    private function get_common_graph() {
        return [
            [
                '@type' => 'Organization',
                '@id'   => $this->get_organization_id(),
                'name'  => $this->plugin->get_config('publisher_name'),
                'url'   => $this->plugin->get_config('publisher_url'),
            ],
            [
                '@type'      => 'WebSite',
                '@id'        => $this->get_website_id(),
                'url'        => $this->plugin->get_blog_url(),
                'name'       => $this->plugin->get_config('publisher_name'),
                'publisher'  => ['@id' => $this->get_organization_id()],
                'inLanguage' => 'zh-CN',
            ],
        ];
    }

    private function sanitize_graph($graph) {
        $clean = [];
        foreach ($graph as $item) {
            $item = $this->remove_empty($item);
            if (!empty($item)) $clean[] = $item;
        }
        return $clean;
    }

    private function remove_empty($value) {
        if (!is_array($value)) return $value;
        $clean = [];
        foreach ($value as $key => $item) {
            $item = $this->remove_empty($item);
            if ($item === '' || $item === null || $item === []) continue;
            $clean[$key] = $item;
        }
        return $clean;
    }


    private function get_organization_id() {
        return $this->plugin->get_blog_url() . '#organization';
    }

    private function get_website_id() {
        return $this->plugin->get_blog_url() . '#website';
    }

    private function get_default_image() {
        return get_option(
            'aigc_default_og_image',
            rtrim($this->plugin->get_config('site_url'), '/') . '/assets/default-og.jpg'
        );
    }

    /**
     * 构建 interactionStatistic 数组
     */
    private function build_interaction_stats($id, $type = 'post') {
        $views = AIGC_Interaction::get_views($id, $type);
        $likes = AIGC_Interaction::get_likes($id, $type);

        $stats = [];

        if ($views > 0) {
            $stats[] = [
                '@type'               => 'InteractionCounter',
                'interactionType'     => 'https://schema.org/ReadAction',
                'userInteractionCount' => $views,
            ];
        }

        if ($likes > 0) {
            $stats[] = [
                '@type'               => 'InteractionCounter',
                'interactionType'     => 'https://schema.org/LikeAction',
                'userInteractionCount' => $likes,
            ];
        }

        return $stats;
    }

    private function to_script($data) {
        return '<script type="application/ld+json">' . "\n" . wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n</script>";
    }
}
