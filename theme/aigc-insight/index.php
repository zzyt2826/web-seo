<?php
get_header();
$topics = aigc()->get_sorted_topics();
$topic_groups = [
    'domain'  => ['title' => '领域百科', 'desc' => '按应用场景理解 AI 内容方向。', 'items' => []],
    'tool'    => ['title' => '工具百科', 'desc' => '按产品和平台查找使用入口。', 'items' => []],
    'model'   => ['title' => '模型百科', 'desc' => '按基础模型和生成模型理解能力边界。', 'items' => []],
    'concept' => ['title' => '概念百科', 'desc' => '按技术、方法和术语建立知识索引。', 'items' => []],
];
foreach ($topics as $topic) {
    $type = $topic->topic_type ?? 'concept';
    if (!isset($topic_groups[$type])) $type = 'concept';
    $topic_groups[$type]['items'][] = $topic;
}
$paged = max(1, get_query_var('paged', 1));
$all_posts = new WP_Query([
    'posts_per_page' => 12,
    'paged'          => $paged,
    'orderby'        => 'date',
    'order'          => 'DESC',
    'post_status'    => 'publish',
]);
?>

  <main class="container home-page">

    <!-- ===== 百科入口 ===== -->
    <?php if ($topics): ?>
    <section class="home-topics" aria-labelledby="topics-title">
      <h2 id="topics-title" class="section-title">百科入口</h2>
      <div class="topic-groups">
        <?php foreach ($topic_groups as $group_key => $group): if (empty($group['items'])) continue; ?>
        <section class="topic-group topic-group-<?php echo esc_attr($group_key); ?>" aria-labelledby="topic-group-<?php echo esc_attr($group_key); ?>">
          <div class="topic-group-head">
            <h3 id="topic-group-<?php echo esc_attr($group_key); ?>"><?php echo esc_html($group['title']); ?></h3>
            <span><?php echo esc_html($group['desc']); ?></span>
          </div>
          <div class="topics-grid">
            <?php foreach (array_slice($group['items'], 0, 8) as $topic): ?>
            <a href="<?php echo esc_url(aigc()->get_topic_url($topic->term_id)); ?>" class="topic-card">
              <span class="topic-card-icon"><?php echo aigc()->content->render_topic_icon($topic, 32); ?></span>
              <span class="topic-card-name"><?php echo esc_html($topic->name); ?></span>
              <?php if ($topic->short_desc): ?>
              <span class="topic-card-desc"><?php echo esc_html($topic->short_desc); ?></span>
              <?php endif; ?>
              <span class="topic-card-count"><?php echo $topic->count; ?> 篇</span>
            </a>
            <?php endforeach; ?>
          </div>
        </section>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>

    <!-- ===== 最新文章 ===== -->
    <section class="home-articles" aria-labelledby="latest-articles">
      <h2 id="latest-articles" class="section-title">最新内容</h2>

      <?php if ($all_posts->have_posts()): ?>
      <div class="article-cards">
        <?php while ($all_posts->have_posts()): $all_posts->the_post();
          $pid = get_the_ID();
          $cats = get_the_category();
          $cat = !empty($cats) ? $cats[0] : null;
          $cat_slug = $cat ? $cat->slug : 'guide';
          $cat_name = $cat ? $cat->name : '指南';
          $desc = get_post_meta($pid, '_aigc_description', true);
        ?>
        <article class="article-card">
          <a href="<?php echo esc_url(aigc()->get_article_url($pid)); ?>" class="article-card-link">
            <div class="article-card-head">
              <span class="category-tag <?php echo esc_attr($cat_slug); ?>"><?php echo esc_html($cat_name); ?></span>
              <time datetime="<?php echo get_the_date('Y-m-d'); ?>"><?php echo get_the_date('Y-m-d'); ?></time>
            </div>
            <h3 class="article-card-title"><?php the_title(); ?></h3>
            <?php if ($desc): ?>
            <p class="article-card-desc"><?php echo esc_html(mb_strimwidth($desc, 0, 120, '...')); ?></p>
            <?php endif; ?>
          </a>
        </article>
        <?php endwhile; ?>
      </div>
      <?php endif; ?>

      <?php wp_reset_postdata(); ?>

      <?php if ($all_posts->max_num_pages > 1): ?>
      <nav class="pagination">
        <?php echo paginate_links([
            'total'     => $all_posts->max_num_pages,
            'current'   => $paged,
            'prev_text' => '&laquo;',
            'next_text' => '&raquo;',
        ]); ?>
      </nav>
      <?php endif; ?>
    </section>
  </main>

<?php get_footer(); ?>
