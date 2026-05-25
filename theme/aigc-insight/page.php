<?php get_header(); ?>
  <main class="about-page">
    <div class="container">
      <?php echo aigc()->render_breadcrumbs(); ?>
      <article class="about-article">
        <?php the_content(); ?>
      </article>
    </div>
  </main>
<?php get_footer(); ?>
