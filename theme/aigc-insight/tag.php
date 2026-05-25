<?php
get_header();
$term = get_queried_object();
$term_id = $term->term_id;
$topic_content = aigc()->get_topic_content($term_id);
?>

<?php if (empty($topic_content)): ?>
  <main class="container topic-page">
    <?php echo aigc()->render_breadcrumbs(); ?>

    <section class="topic-hero">
      <?php $topic_data = aigc()->get_topic_data($term_id); ?>
      <div class="topic-hero-head">
        <span class="topic-hero-icon"><?php echo aigc()->content->render_topic_icon($term_id, 36); ?></span>
        <h1><?php echo !empty($topic_data['headline']) ? esc_html($topic_data['headline']) : single_tag_title('', false); ?></h1>
      </div>
      <?php if (tag_description()): ?>
      <div class="desc"><?php echo tag_description(); ?></div>
      <?php endif; ?>
      <div class="interaction-stats">
        <span class="stat-item">&#128214; <?php echo number_format(AIGC_Interaction::get_views($term_id, 'term')); ?> 阅读</span>
        <button class="like-btn" data-id="<?php echo esc_attr($term_id); ?>" data-type="term">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
          <span><?php echo AIGC_Interaction::get_likes($term_id, 'term'); ?></span>
        </button>
      </div>
    </section>

    <section class="list-section">
      <div class="list-header"><h2><?php single_tag_title(); ?> 相关内容</h2></div>
      <ul class="article-list">
        <?php if (have_posts()): while (have_posts()): the_post(); ?>
        <li><a href="<?php echo esc_url(aigc()->get_article_url(get_the_ID())); ?>"><span class="title"><?php the_title(); ?></span><span class="meta"><time><?php echo get_the_date('m-d'); ?></time></span></a></li>
        <?php endwhile; endif; ?>
      </ul>
      <?php
      $total_pages = $GLOBALS['wp_query']->max_num_pages;
      if ($total_pages > 1):
      ?>
      <nav class="pagination">
        <?php echo paginate_links(['total' => $total_pages, 'prev_text' => '&laquo;', 'next_text' => '&raquo;']); ?>
      </nav>
      <?php endif; ?>
    </section>
  </main>

<?php else: ?>
  <main class="container topic-page">
    <?php echo aigc()->render_breadcrumbs(); ?>

    <section class="topic-hero">
      <?php $topic_data = aigc()->get_topic_data($term_id); ?>
      <div class="topic-hero-head">
        <span class="topic-hero-icon"><?php echo aigc()->content->render_topic_icon($term_id, 36); ?></span>
        <h1><?php echo !empty($topic_data['headline']) ? esc_html($topic_data['headline']) : single_tag_title('', false); ?></h1>
      </div>
      <?php if (tag_description()): ?>
      <div class="desc"><?php echo tag_description(); ?></div>
      <?php endif; ?>
      <div class="interaction-stats">
        <span class="stat-item">&#128214; <?php echo number_format(AIGC_Interaction::get_views($term_id, 'term')); ?> 阅读</span>
        <button class="like-btn" data-id="<?php echo esc_attr($term_id); ?>" data-type="term">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
          <span><?php echo AIGC_Interaction::get_likes($term_id, 'term'); ?></span>
        </button>
      </div>
    </section>

    <div class="topic-content wiki-section">
      <?php
        // 移除 topic 内容中的第一个 h1，避免与页面 h1 重复
        $content = preg_replace('/<h1[^>]*>.*?<\/h1>/is', '', $topic_content, 1);
        $content = aigc()->apply_outbound_link_policy($content);
        echo aigc()->sanitize_content_html($content);
      ?>
    </div>
  </main>
<?php endif; ?>

  <div class="reading-progress" id="readingProgress"></div>
  <button class="back-to-top" id="backToTop" aria-label="返回顶部">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="18 15 12 9 6 15"/></svg>
  </button>

<?php get_footer(); ?>
