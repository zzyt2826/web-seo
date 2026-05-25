<?php
get_header();
$post_id = get_the_ID();
$article = aigc()->get_article_data($post_id);
$html_content = $article['html'] ?? '';
$abstract = $article['abstract'] ?? '';
$toc = aigc()->extract_toc($html_content);
$related_posts = aigc()->get_related_posts($post_id, 6);
$random_posts = aigc()->get_random_posts($post_id, 6);
$prev_post = aigc()->get_adjacent_post($post_id, true);
$next_post = aigc()->get_adjacent_post($post_id, false);
$tags = get_the_tags();
$extractor = aigc()->extractor;
?>

  <main class="article-page">
    <div class="container">
      <?php echo aigc()->render_breadcrumbs(); ?>

      <div class="article-layout">
        <article class="article-main">
          <header class="article-header">
            <h1><?php echo esc_html($article['headline'] ?? get_the_title()); ?></h1>
            <div class="article-meta">
              <time datetime="<?php echo get_the_date('Y-m-d'); ?>"><?php echo get_the_date('Y-m-d'); ?></time>
              <?php if (get_the_modified_date('Y-m-d') !== get_the_date('Y-m-d')): ?>
              <span class="update-note">（<?php echo get_the_modified_date('m-d'); ?> 更新）</span>
              <?php endif; ?>
              <span class="meta-divider">·</span>
              <span>&#128214; <?php echo number_format(AIGC_Interaction::get_views($post_id)); ?> 阅读</span>
            </div>
          </header>

          <?php if ($abstract): ?>
          <div class="article-abstract">
            <span class="abstract-label">&#128204; 本文要点</span>
            <p><?php echo esc_html($abstract); ?></p>
          </div>
          <?php endif; ?>

          <?php if (!empty($toc)): ?>
          <nav class="article-toc" aria-label="本文目录">
            <div class="article-toc-title">本文目录</div>
            <ul>
              <?php foreach ($toc as $item): ?>
              <li><a href="#<?php echo esc_attr($item['id']); ?>"><?php echo esc_html($item['text']); ?></a></li>
              <?php endforeach; ?>
            </ul>
          </nav>
          <?php endif; ?>

          <div class="article-content">
            <?php
            if ($html_content) {
                $content_html = $extractor->strip_h1($html_content);
                $content_html = aigc()->auto_link_tags($content_html, $post_id);
                $content_html = aigc()->apply_outbound_link_policy($content_html);
                echo aigc()->sanitize_content_html($content_html);
            } else {
                the_content();
            }
            ?>
          </div>

          <footer class="article-footer">
            <div class="article-tags">
              <span class="tag-label">相关专题：</span>
              <?php if ($tags): foreach ($tags as $tag): ?>
              <a href="<?php echo esc_url(aigc()->get_topic_url($tag->term_id)); ?>" class="tag-link"><?php echo esc_html($tag->name); ?></a>
              <?php endforeach; endif; ?>
            </div>
            <div class="article-actions">
              <button class="like-btn" id="likeBtn" data-id="<?php echo esc_attr($post_id); ?>" data-type="post">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                <span id="likeCount"><?php echo AIGC_Interaction::get_likes($post_id); ?></span>
              </button>
              <button class="share-btn" id="shareBtn" aria-label="分享文章">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
                <span>分享</span>
              </button>
            </div>
          </footer>

          <?php
          $author_name = $article['author_name'] ?? '';
          $author_title = $article['author_title'] ?? '';
          $author_achievements = $article['author_achievements'] ?? '';
          if ($author_name && ($author_title || $author_achievements)):
          ?>
          <div class="author-card">
            <div class="author-card-avatar"><?php echo esc_html(mb_substr($author_name, 0, 1)); ?></div>
            <div class="author-card-info">
              <div class="author-card-name">
                <?php echo esc_html($author_name); ?>
                <?php if ($author_title): ?>
                <span class="author-card-title"><?php echo esc_html($author_title); ?></span>
                <?php endif; ?>
              </div>
              <?php if ($author_achievements): ?>
              <p class="author-card-bio"><?php echo esc_html($author_achievements); ?></p>
              <?php endif; ?>
            </div>
          </div>
          <?php endif; ?>

          <nav class="article-nav">
            <?php if ($prev_post): ?>
            <a href="<?php echo esc_url(aigc()->get_article_url($prev_post->ID)); ?>" class="nav-item prev">
              <span class="nav-label">&larr; 上一篇</span>
              <span class="nav-title"><?php echo esc_html($prev_post->post_title); ?></span>
            </a>
            <?php else: ?>
            <span class="nav-item prev disabled">
              <span class="nav-label">&larr; 上一篇</span>
              <span class="nav-title">暂无更多</span>
            </span>
            <?php endif; ?>
            <?php if ($next_post): ?>
            <a href="<?php echo esc_url(aigc()->get_article_url($next_post->ID)); ?>" class="nav-item next">
              <span class="nav-label">下一篇 &rarr;</span>
              <span class="nav-title"><?php echo esc_html($next_post->post_title); ?></span>
            </a>
            <?php else: ?>
            <span class="nav-item next disabled">
              <span class="nav-label">下一篇 &rarr;</span>
              <span class="nav-title">暂无更多</span>
            </span>
            <?php endif; ?>
          </nav>

          <?php if ($related_posts): ?>
          <section class="related-section">
            <h3 class="related-section-title"><?php echo esc_html($tags ? $tags[0]->name : ''); ?> 相关内容</h3>
            <ul class="related-list">
              <?php foreach ($related_posts as $rp): ?>
              <li><a href="<?php echo esc_url(aigc()->get_article_url($rp->ID)); ?>"><span class="title"><?php echo esc_html($rp->post_title); ?></span><span class="date"><?php echo get_the_date('m-d', $rp->ID); ?></span></a></li>
              <?php endforeach; ?>
            </ul>
          </section>
          <?php endif; ?>
        </article>

        <aside class="article-sidebar">
          <?php if (!empty($toc)): ?>
          <nav class="sidebar-section">
            <h4 class="sidebar-section-title">本文目录</h4>
            <ul class="sidebar-toc">
              <?php foreach ($toc as $item): ?>
              <li><a href="#<?php echo esc_attr($item['id']); ?>" class="toc-link"><?php echo esc_html($item['text']); ?></a></li>
              <?php endforeach; ?>
            </ul>
          </nav>
          <?php endif; ?>

          <?php if ($random_posts): ?>
          <div class="sidebar-section">
            <h4 class="sidebar-section-title">推荐阅读</h4>
            <ul class="sidebar-recommend">
              <?php foreach ($random_posts as $rp): ?>
              <li><a href="<?php echo esc_url(aigc()->get_article_url($rp->ID)); ?>"><?php echo esc_html($rp->post_title); ?></a></li>
              <?php endforeach; ?>
            </ul>
          </div>
          <?php endif; ?>
        </aside>
      </div>
    </div>
  </main>

  <div class="reading-progress" id="readingProgress"></div>
  <button class="back-to-top" id="backToTop" aria-label="返回顶部">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="18 15 12 9 6 15"/></svg>
  </button>

<?php get_footer(); ?>
