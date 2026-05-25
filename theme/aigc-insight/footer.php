  <footer class="site-footer">
    <div class="container">
      <div class="footer-inner">
        <nav class="footer-links" aria-label="页脚导航">
          <a href="<?php echo esc_url(rtrim(aigc()->get_config('site_url'), '/') . '/sitemap.xml'); ?>" class="footer-link">网站地图</a>
        </nav>
        <div class="footer-beian">
          <a href="https://beian.miit.gov.cn/" target="_blank" rel="nofollow noopener">蜀ICP备2023026610号</a>
          <a href="https://beian.mps.gov.cn/#/query/webSearch" target="_blank" rel="nofollow noopener">川公网安备51015602001494号</a>
        </div>
      </div>
    </div>
  </footer>

  <?php wp_footer(); ?>
</body>
</html>
