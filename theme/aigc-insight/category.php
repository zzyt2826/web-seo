<?php
get_header();
$cat_slug = get_query_var('aigc_cat');
$cat = get_category_by_slug($cat_slug);
$cat_name = $cat ? $cat->name : ucfirst($cat_slug);
$cat_descriptions = [
    'guide'   => '聚合可操作的教程、方法和流程，帮助快速完成具体 AI 使用任务。',
    'insight' => '聚合趋势观察、产品分析和行业判断，帮助理解 AI 内容生态变化。',
];
$cat_desc = $cat_descriptions[$cat_slug] ?? ($cat ? category_description($cat->term_id) : '');
$paged = max(1, get_query_var('paged', 1));
$site_url = aigc()->get_config('site_url');

$query = new WP_Query([
    'category_name'  => $cat_slug,
    'posts_per_page' => 12,
    'paged'          => $paged,
    'post_status'    => 'publish',
]);
?>

  <main class="container">
    <nav class="breadcrumb" aria-label="面包屑导航">
      <span class="breadcrumb-item"><a href="<?php echo esc_url($site_url); ?>/">首页</a></span>
      <span class="breadcrumb-item current" aria-current="page"><?php echo esc_html($cat_name); ?></span>
    </nav>

    <section class="list-section">
      <div class="list-header">
        <h1><?php echo esc_html($cat_name); ?></h1>
        <?php if ($cat_desc): ?>
        <p class="list-description"><?php echo esc_html(wp_strip_all_tags($cat_desc)); ?></p>
        <?php endif; ?>
      </div>
      <?php if ($query->have_posts()): ?>
      <ul class="article-list-compact">
        <?php while ($query->have_posts()): $query->the_post(); ?>
        <li class="compact-item">
          <a href="<?php echo esc_url(aigc()->get_article_url(get_the_ID())); ?>">
            <span class="compact-title"><?php the_title(); ?></span>
            <time class="compact-date"><?php echo get_the_date('Y-m-d'); ?></time>
          </a>
        </li>
        <?php endwhile; ?>
      </ul>
      <?php else: ?>
      <p class="no-content">暂无内容</p>
      <?php endif; ?>

      <?php if ($query->max_num_pages > 1): ?>
      <nav class="pagination">
        <?php
        echo paginate_links([
            'base'      => $site_url . '/' . $cat_slug . '/page/%#%/',
            'format'    => '',
            'total'     => $query->max_num_pages,
            'current'   => $paged,
            'prev_text' => '&laquo;',
            'next_text' => '&raquo;',
        ]);
        ?>
      </nav>
      <?php endif; ?>
    </section>
  </main>

<?php wp_reset_postdata(); get_footer(); ?>
