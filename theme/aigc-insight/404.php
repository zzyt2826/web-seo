<?php get_header(); ?>
  <main class="error-page">
    <div class="container">
      <div class="error-content">
        <h1 class="error-code">404</h1>
        <p class="error-message">页面未找到</p>
        <p class="error-desc">您访问的页面不存在或已被移除。</p>
        <a href="<?php echo esc_url(rtrim(aigc()->get_config('site_url'), '/') . '/'); ?>" class="error-btn">返回首页</a>
      </div>
      <?php $latest = get_posts(['posts_per_page' => 6, 'post_status' => 'publish']); if ($latest): ?>
      <section class="recommend-section">
        <h2>推荐阅读</h2>
        <ul class="recommend-list">
          <?php foreach ($latest as $p): ?>
          <li><a href="<?php echo esc_url(aigc()->get_article_url($p->ID)); ?>"><?php echo esc_html($p->post_title); ?></a></li>
          <?php endforeach; ?>
        </ul>
      </section>
      <?php endif; ?>
    </div>
  </main>
<?php get_footer(); ?>
