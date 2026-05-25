<?php defined('ABSPATH') || exit; ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="icon" type="image/svg+xml" href="<?php echo esc_url(get_template_directory_uri() . '/assets/images/favicon.svg'); ?>">
  <?php wp_head(); ?>
</head>
<body>
  <header class="site-header">
    <div class="container">
      <div class="header-inner">
        <a href="<?php echo esc_url(rtrim(aigc()->get_config('site_url'), '/') . '/'); ?>" class="site-logo" aria-label="AIGC Insight 首页">
          <span class="logo-icon" aria-hidden="true">&#9670;</span>
          <span><?php echo esc_html(aigc()->get_config('publisher_name', 'AIGC Insight')); ?></span>
        </a>
        <nav class="main-nav" aria-label="主导航"></nav>
      </div>
    </div>
  </header>
